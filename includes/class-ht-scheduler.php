<?php
defined('ABSPATH') || exit;

/**
 * Tournament-wide schedule generation.
 *
 * Unlike the per-group generators in HT_Database (one group, one hall,
 * back-to-back slots), this plans every age category, group and hall together.
 * Halls, teams and their rest periods are competing resources, so the result is
 * collision-free by construction rather than flagged as a clash afterwards.
 *
 * The algorithm is greedy list scheduling: order all matches, then place each
 * one in the earliest feasible hall/time. That is not provably optimal, but it
 * is predictable, fast and easy to reason about at tournament scale (a few
 * hundred matches at most) — and an organiser can always adjust single rows.
 */
class HT_Scheduler {

    /**
     * Plans the whole tournament.
     *
     * @param array $opts  keep_results: leave finished matches untouched (default true)
     * @return array       placed, unplaced[], warnings[]
     */
    public static function generate_tournament(int $tournament_id, array $opts = []): array {
        return self::run($tournament_id, 0, $opts);
    }

    /**
     * Re-plans a single age category and leaves every other match where it is.
     *
     * For the everyday case of "a team joined, the mode changed": only this
     * category's matches are rebuilt, while the halls stay blocked by whatever
     * runs in parallel. Afterwards the whole tournament is renumbered, so the
     * numbers are contiguous and in clock order again.
     *
     * @return array  placed, unplaced[], warnings[]
     */
    public static function generate_age_category(int $tournament_id, int $age_category_id, array $opts = []): array {
        if ($age_category_id <= 0) {
            return ['placed' => 0, 'unplaced' => [], 'warnings' => ['Keine Altersklasse angegeben.']];
        }
        return self::run($tournament_id, $age_category_id, $opts);
    }

    /**
     * The planner itself. `$only_ac` of 0 means the whole tournament; anything
     * else restricts both the clearing and the planning to that age category.
     */
    private static function run(int $tournament_id, int $only_ac, array $opts): array {
        global $wpdb;

        $keep_results = $opts['keep_results'] ?? true;

        $tournament = HT_Database::get_tournament($tournament_id);
        if (!$tournament) {
            return ['placed' => 0, 'unplaced' => [], 'warnings' => ['Turnier nicht gefunden.']];
        }

        $venues = HT_Database::get_venues($tournament_id);
        if (empty($venues)) {
            return ['placed' => 0, 'unplaced' => [], 'warnings' => [
                'Es ist keine Halle angelegt. Bitte zuerst unter „Hallen“ mindestens eine Halle erfassen.',
            ]];
        }

        $venue_by_id = [];
        foreach ($venues as $v) $venue_by_id[(int)$v['id']] = $v;

        $t_start    = self::time_or($tournament['time_start'], '09:00');
        $t_end      = self::time_or($tournament['time_end'],   '22:00');

        $default_date = $tournament['date_start'] ?: date('Y-m-d');

        $warnings = [];
        self::check_play_dates($tournament_id, $tournament, $warnings);
        $jobs = self::collect_jobs($tournament_id, $tournament, array_keys($venue_by_id), $default_date, $t_start, $t_end, $warnings, $only_ac, $keep_results);

        if (empty($jobs)) {
            return ['placed' => 0, 'unplaced' => [], 'warnings' => array_merge($warnings, [
                $only_ac
                    ? 'Für diese Altersklasse gibt es nichts zu planen. Sind der Gruppe Teams zugewiesen?'
                    : 'Keine planbaren Spiele gefunden. Sind den Gruppen Teams zugewiesen?',
            ])];
        }

        self::clear_matches($tournament_id, $keep_results, $warnings, $only_ac);

        // Round-major order: every age category advances through the day together
        // instead of the first one claiming all the early slots.
        usort($jobs, fn($a, $b) => [$a['round'], $a['ac_sort'], $a['ac_id'], $a['seq']]
                              <=> [$b['round'], $b['ac_sort'], $b['ac_id'], $b['seq']]);

        $base_no = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(MAX(match_number),0) FROM {$wpdb->prefix}ht_matches WHERE tournament_id = %d",
            $tournament_id
        ));

        // Occupancy is tracked as real intervals rather than a "next free" pointer.
        // A pointer can only move forward, which would make a hall unusable in the
        // morning as soon as any age category booked it for the afternoon.
        //
        // It starts from whatever survived the clearing — the other age categories
        // when only one is being re-planned, and the finished matches when results
        // are kept. Without that seed the planner would happily book a hall that is
        // already taken.
        $state = self::seed_state($tournament_id, $tournament);

        // Age categories that share a joint award ceremony have their final
        // round held back, so the whole block can start from one common time
        // instead of being scattered across the afternoon.
        $sync_block = [];
        $regular    = [];
        foreach ($jobs as $job) {
            $is_block = !empty($job['sync_finals'])
                     && in_array($job['phase'], ['final', '3rd_place', '5th_place', '7th_place'], true);
            if ($is_block) $sync_block[] = $job; else $regular[] = $job;
        }

        $ordered = array_merge($regular, self::apply_sync_floor($sync_block, $venue_by_id, $state));

        $run = self::place_all($ordered, $venue_by_id, $state);

        // The rest wish may only cost breathing room, never a match: holding a
        // match back by a turn can push the last one out of a window that was
        // already full, and a group where two teams never meet is worse than a
        // tight schedule. So when the wish costs anything, plan again without it
        // and keep that instead.
        $has_target = false;
        foreach ($ordered as $job) {
            if ((int)($job['rest_target'] ?? 0) > 0) { $has_target = true; break; }
        }

        if ($has_target) {
            $plain_jobs = $ordered;
            foreach ($plain_jobs as &$j) $j['rest_target'] = 0;
            unset($j);

            $plain = self::place_all($plain_jobs, $venue_by_id, $state);

            // Two ways the wish can backfire, and both must be caught: it can
            // push the last match out of a full window, and where it cannot be
            // met at all its fallback can end up **tighter** than plain planning.
            $lost   = count($run['unplaced']) > count($plain['unplaced']);
            $denser = count($run['unplaced']) === count($plain['unplaced'])
                   && $run['back'] > $plain['back'];

            if ($lost || $denser) {
                $warnings[] = $lost
                    ? sprintf('Der Pausenwunsch wurde verworfen: Mit ihm hätten %d statt %d Spiele '
                        . 'nicht in das Zeitfenster gepasst. Ein dichter Spielplan ist besser als '
                        . 'eine Gruppe, in der zwei Mannschaften nie aufeinandertreffen.',
                        count($run['unplaced']), count($plain['unplaced']))
                    : 'Der Pausenwunsch wurde verworfen: In diesem Zeitfenster lässt er sich nicht '
                        . 'einlösen, und der Plan wäre dadurch sogar enger geworden. Mehr Pause gibt '
                        . 'es hier nur über ein längeres Zeitfenster, kürzere Spielzeit oder eine '
                        . 'kleinere Gruppe.';
                $run = $plain;
            }
        }

        $state      = $run['state'];
        $placements = $run['placements'];
        $unplaced   = $run['unplaced'];
        $fallbacks  = $run['fallbacks'];
        $tight      = $run['tight'];

        $numbers = self::number_jobs($placements, $unplaced, $base_no);
        foreach ($placements as $p) self::persist($p['job'], $p['slot'], $numbers);
        $placed = count($placements);

        // The new matches were numbered above their neighbours; this pulls the
        // whole tournament back into one contiguous run in clock order.
        self::renumber($tournament_id);

        if ($only_ac) {
            $ac_name = $jobs[0]['ac_name'] ?? '';
            $warnings[] = sprintf(
                'Nur „%s“ wurde neu geplant; alle anderen Spiele sind unverändert geblieben und '
                . 'haben ihre Hallenzeiten behalten. Die Spielnummern des gesamten Turniers wurden '
                . 'anschließend neu und fortlaufend vergeben.',
                $ac_name
            );
            $warnings[] = sprintf(
                'Die Schiedsrichter-Einteilung von „%s“ ist mit den alten Spielen entfallen. '
                . 'Im Reiter „Schiedsrichter“ erneut zuweisen – mit gesetztem Haken '
                . '„Bereits gesetzte Schiris behalten“ bleiben die übrigen Altersklassen unberührt.',
                $ac_name
            );
            if (!empty($jobs[0]['sync_finals'])) {
                $warnings[] = sprintf(
                    'Achtung: „%s“ ist für eine gemeinsame Siegerehrung markiert. Der gemeinsame '
                    . 'Block richtet sich beim Einzellauf nur nach dieser Altersklasse – für einen '
                    . 'sauber ausgerichteten Block bitte den Gesamtspielplan erzeugen.',
                    $ac_name
                );
            }
        }

        foreach ($fallbacks as $f) {
            $warnings[] = sprintf(
                'Altersklasse „%s“: Für %s war in der vorgesehenen Halle kein Zeitfenster frei – '
                . 'das Spiel liegt jetzt in „%s“. Prüfen Sie die Hallenzuweisung der Endrunde '
                . 'oder verlängern Sie das Zeitfenster.',
                $f['ac'], self::phase_label($f['phase']), $f['venue']
            );
        }

        foreach ($tight as $ac_name => $t) {
            $total = count(array_filter($jobs, fn($j) => $j['ac_name'] === $ac_name));
            $wish  = 0;
            foreach ($jobs as $j) {
                if ($j['ac_name'] === $ac_name) { $wish = (int)$j['rest_target']; break; }
            }
            $warnings[] = sprintf(
                'Altersklasse „%s“: %d von %d Spielen liegen unter dem Pausenwunsch von %d min '
                . '(kürzeste Pause %d min). Der Wunsch ist keine Bedingung – die Spiele wurden '
                . 'trotzdem geplant. Mehr Luft gibt es nur über ein längeres Zeitfenster, ein '
                . 'weiteres Feld, kürzere Spielzeit oder weniger Teams je Gruppe.',
                $ac_name, $t['n'], $total, $wish, $t['min']
            );
        }

        foreach (self::summarise_unplaced($unplaced, $jobs, (bool)$only_ac) as $w) $warnings[] = $w;

        return ['placed' => $placed, 'unplaced' => $unplaced, 'warnings' => $warnings];
    }

    // -------------------------------------------------------------------------
    // Job collection
    // -------------------------------------------------------------------------

    /**
     * Builds the flat list of matches to place, enriched with everything the
     * placement step needs: duration, allowed halls, day, and time window.
     */
    private static function collect_jobs(int $tournament_id, array $tournament, array $all_vids, string $default_date, string $t_start, string $t_end, array &$warnings, int $only_ac = 0, bool $keep_results = true): array {
        $jobs = [];

        foreach (HT_Database::get_age_categories($tournament_id) as $ac) {
            $ac_id = (int)$ac['id'];
            if ($only_ac && $ac_id !== $only_ac) continue;

            // No explicit hall assignment means "any hall" – that keeps existing
            // tournaments working without anyone having to fill in the new field.
            $ac_venues = HT_Database::get_age_category_venue_ids($ac_id);
            $allowed   = array_values(array_intersect($ac_venues ?: $all_vids, $all_vids));
            if (empty($allowed)) {
                $warnings[] = sprintf(
                    'Altersklasse „%s“: keine gültige Halle zugewiesen – alle Hallen werden verwendet.',
                    $ac['name']
                );
                $allowed = $all_vids;
            }

            // Knockout matches can override the hall, and the final can override
            // it again — the showpiece belongs in the hall with the seats.
            $phase_venues = HT_Database::get_age_category_phase_venues($ac_id);

            $duration   = HT_Database::match_duration($ac);
            $changeover = HT_Database::changeover_for($ac, $tournament);
            $date     = $ac['play_date'] ?: $default_date;
            $win_from = self::time_or($ac['window_start'] ?? '', $t_start);
            $win_to   = self::time_or($ac['window_end']   ?? '', $t_end);

            $mode = $ac['mode'] ?? 'group';

            // Parallel fields drift apart because team rest pushes each field by a
            // different amount. Snapping throw-offs to a grid keeps them in step.
            $grid = !empty($ac['sync_start'])
                ? $duration + $changeover
                : 0;

            $common = [
                'ac_id'         => $ac_id,
                'ac_name'       => $ac['name'],
                'ac_sort'       => (int)$ac['sort_order'],
                'tournament_id' => $tournament_id,
                'duration'      => $duration,
                'changeover'    => $changeover,
                'min_rest'      => (int)($ac['min_rest_minutes'] ?? 0),
                'rest_target'   => (int)($ac['rest_target_minutes'] ?? 0),
                'date'          => $date,
                'win_from'      => $win_from,
                'win_to'        => $win_to,
                'grid'          => $grid,
                'sync_finals'   => !empty($ac['sync_finals']),
            ];

            $group_keys = [];

            foreach (HT_Database::get_groups_by_age_category($ac_id) as $group) {
                $gid = (int)$group['id'];

                $structure = $mode === 'ko'
                    ? HT_Database::build_ko_structure($gid)
                    : HT_Database::build_round_robin_pairs($gid);

                // With results kept, a pairing that has already been played must
                // not be planned again – the kept match *is* that pairing. Round
                // robins only: a knockout bracket references its matches by
                // position, and dropping one would cut the path to the final.
                $played = ($keep_results && $mode !== 'ko') ? HT_Database::played_pairs($gid) : [];

                foreach ($structure as $s) {
                    if ($played && isset($played[HT_Database::pair_key((int)$s['home_team_id'], (int)$s['away_team_id'])])) {
                        continue;
                    }
                    $key          = $gid . ':' . $s['seq'];
                    $group_keys[] = $key;
                    $jobs[] = array_merge($s, $common, [
                        'venue_levels' => HT_Database::venue_levels_for_phase(
                            $s['phase'], $phase_venues, $allowed, $all_vids
                        ),
                        // Unique across groups – seq alone is only unique per group.
                        'key'         => $key,
                        'prereq_keys' => array_map(fn($p) => $gid . ':' . $p, $s['prereq']),
                        'not_before_key' => isset($s['not_before']) ? $gid . ':' . $s['not_before'] : '',
                        'key_prefix'  => $gid . ':',
                        'group_id'    => $gid,
                    ]);
                }
            }

            // "Group phase + KO" also needs its final round. Those matches belong
            // to no group (they must not affect any group table), so they carry a
            // prefix of their own and wait for every group match of this category.
            if ($mode === 'group_ko') {
                $prefix = 'ko' . $ac_id . ':';
                foreach (HT_Database::build_group_ko_finals($ac_id) as $s) {
                    $jobs[] = array_merge($s, $common, [
                        'venue_levels' => HT_Database::venue_levels_for_phase(
                            $s['phase'], $phase_venues, $allowed, $all_vids
                        ),
                        'key'         => $prefix . $s['seq'],
                        'prereq_keys' => array_merge(
                            $group_keys,
                            array_map(fn($p) => $prefix . $p, $s['prereq'])
                        ),
                        'not_before_key' => isset($s['not_before']) ? $prefix . $s['not_before'] : '',
                        'key_prefix'  => $prefix,
                        'group_id'    => null,
                    ]);
                }
            }
        }
        return $jobs;
    }

    // -------------------------------------------------------------------------
    // Placement
    // -------------------------------------------------------------------------

    /**
     * Earliest feasible hall and time for one match, or null when it does not fit.
     *
     * Among the halls that can start within one match length of the overall
     * earliest option, the least-used one wins. Weighting team hall visits
     * highest is what spreads teams across halls (and thus across caterings)
     * without stretching the schedule.
     */
    private static function find_slot(array $job, array $venue_by_id, array $state): ?array {
        $date     = $job['date'];
        $dur_s    = $job['duration'] * 60;
        $win_from = strtotime("$date {$job['win_from']}");
        $win_to   = strtotime("$date {$job['win_to']}");

        // A window ending before it starts means the day wraps past midnight;
        // treat it as running to the end of the day instead of rejecting silently.
        if ($win_to <= $win_from) $win_to = strtotime("$date 23:59");

        $home = (int)($job['home_team_id'] ?? 0);
        $away = (int)($job['away_team_id'] ?? 0);

        // Earlier rounds must finish first (KO progression).
        //
        // The gap is the team's minimum rest, not merely the changeover: whoever
        // qualifies out of a prerequisite match has just played, and since the
        // participants are still placeholders they never appear in `team_busy`,
        // so nothing else would enforce their rest.
        $after     = $win_from;
        $prereq_gap = max((int)$job['changeover'], (int)$job['min_rest']) * 60;
        foreach ($job['prereq_keys'] as $pk) {
            if (isset($state['job_end'][$pk])) {
                $after = max($after, $state['job_end'][$pk] + $prereq_gap);
            }
        }

        // Floor from a synchronised final round.
        if (!empty($job['floor'])) $after = max($after, (int)$job['floor']);

        // The final may start together with the third-place match, never before.
        if (!empty($job['not_before_key']) && isset($state['job_start'][$job['not_before_key']])) {
            $after = max($after, $state['job_start'][$job['not_before_key']]);
        }

        $team_busy = array_merge(
            $home ? ($state['team_busy'][$date][$home] ?? []) : [],
            $away ? ($state['team_busy'][$date][$away] ?? []) : []
        );

        foreach ($job['venue_levels'] as $level => $level_vids) {
            $slot = self::find_slot_in($job, $level_vids, $venue_by_id, $state, (int)$job['changeover'], $after, $team_busy, $win_from, $win_to, $dur_s, $date);
            if ($slot !== null) return $slot + ['level' => $level];
        }
        return null;
    }

    /** Earliest slot within one preference level, or null. */
    private static function find_slot_in(array $job, array $level_vids, array $venue_by_id, array $state, int $changeover, int $after, array $team_busy, int $win_from, int $win_to, int $dur_s, string $date): ?array {
        $home = (int)($job['home_team_id'] ?? 0);
        $away = (int)($job['away_team_id'] ?? 0);

        // A team never gets less than the changeover between its own matches:
        // without that floor a minimum rest of 0 lets one walk straight off one
        // field and onto the other.
        $hard   = max((int)$job['min_rest'], $changeover);
        $target = (int)($job['rest_target'] ?? 0);

        $collect = function (int $rest, int $limit) use ($level_vids, $venue_by_id, $job, $state,
                                                         $date, $after, $team_busy, $win_to,
                                                         $win_from, $dur_s, $changeover): array {
            $out = [];
            foreach ($level_vids as $vid) {
                $venue = $venue_by_id[$vid] ?? null;
                if (!$venue) continue;

                $v_from = strtotime("$date " . self::time_or($venue['time_start'], $job['win_from']));
                $v_to   = strtotime("$date " . self::time_or($venue['time_end'],   $job['win_to']));
                if ($v_to <= $v_from) $v_to = strtotime("$date 23:59");

                $starts = self::feasible_starts(
                    max($after, $v_from),
                    min($win_to, $v_to),
                    $dur_s,
                    $state['venue_busy'][$date][$vid] ?? [],
                    $team_busy,
                    $changeover,
                    $rest,
                    (int)($job['grid'] ?? 0) * 60,
                    $win_from,                  // grid origin: the category's own start
                    $limit
                );
                foreach ($starts as $start) $out[] = ['venue_id' => $vid, 'start' => $start];
            }
            return $out;
        };

        // The wish is tried **as if it were a hard rest** first: the earliest slot
        // where both teams actually get the break. Scoring alone was too weak —
        // it trades one team's long break against another's missing one, and a
        // run of four back-to-back matches survives it. Asking for the real thing
        // and only then falling back is what breaks such a run up: the slot this
        // match leaves behind is filled by a pairing that has rested.
        $candidates = [];
        if ($target > $hard) $candidates = $collect($target, 1);

        // Fallback: the wish cannot be met here, so take the best of what is left.
        if (empty($candidates)) $candidates = $collect($hard, $target > $hard ? 4 : 1);

        if (empty($candidates)) return null;

        $earliest = min(array_column($candidates, 'start'));

        // How far a match may be held back for the sake of a breather: one turn
        // of the field. More than that and the day stretches instead of shifting,
        // and in a tight window the tail falls out of the time slot.
        $slack = $dur_s + $changeover * 60;

        $best = null;
        $best_score = null;
        foreach ($candidates as $c) {
            if ($c['start'] > $earliest + $slack) continue;   // keep the day tight

            $vid   = $c['venue_id'];
            $score = 10 * (($state['venue_team'][$home][$vid] ?? 0) + ($state['venue_team'][$away][$vid] ?? 0))
                   +  1 * ($state['venue_ac'][$job['ac_id']][$vid] ?? 0)
                   + ($c['start'] - $earliest) / 300;

            // Scored on the team that comes off **worst**, not on the sum: a slot
            // that gives one team a long break and the other none must not win.
            if ($target > $hard) {
                $score += self::rest_shortfall($home, $away, $date, $c['start'], $target, $state) / 5;
            }

            if ($best_score === null || $score < $best_score) {
                $best_score = $score;
                $best       = $c;
            }
        }

        return $best;
    }

    /**
     * The shorter of the two teams' breaks before this throw-off, or null when
     * neither has played yet.
     */
    private static function shortest_team_gap(array $job, int $start, array $state): ?int {
        $out = null;
        foreach ([(int)($job['home_team_id'] ?? 0), (int)($job['away_team_id'] ?? 0)] as $team_id) {
            if (!$team_id) continue;

            $last = null;
            foreach ($state['team_busy'][$job['date']][$team_id] ?? [] as $iv) {
                if ($iv[1] > $start) continue;
                if ($last === null || $iv[1] > $last) $last = $iv[1];
            }
            if ($last === null) continue;

            $gap = (int)(($start - $last) / 60);
            $out = $out === null ? $gap : min($out, $gap);
        }
        return $out;
    }

    /**
     * Minutes the **worse-off** of the two teams falls short of the wished-for
     * break. A team that has not played yet is not short of anything.
     *
     * Summing the two was tried and is wrong: it lets a slot win that gives one
     * team a comfortable break while the other gets none, which is exactly the
     * complaint the wish is meant to answer.
     */
    private static function rest_shortfall(int $home, int $away, string $date, int $start, int $target, array $state): int {
        $worst = 0;
        foreach ([$home, $away] as $team_id) {
            if (!$team_id) continue;

            $last = null;
            foreach ($state['team_busy'][$date][$team_id] ?? [] as $iv) {
                if ($iv[1] > $start) continue;
                if ($last === null || $iv[1] > $last) $last = $iv[1];
            }
            if ($last === null) continue;

            $gap = (int)(($start - $last) / 60);
            if ($gap < $target) $worst = max($worst, $target - $gap);
        }
        return $worst;
    }

    /**
     * Earliest start in [$lo, $hi) that fits $dur without clashing with the hall
     * or either team, or null when no such gap exists.
     *
     * Only a handful of instants can ever be the earliest fit: the window start
     * and the moment each blocking interval releases. Testing those in order
     * finds the earliest gap and lets later age categories reuse a hall that is
     * still free earlier in the day.
     */
    private static function earliest_fit(int $lo, int $hi, int $dur, array $venue_busy, array $team_busy, int $changeover, int $min_rest, int $grid = 0, int $grid_origin = 0): ?int {
        $starts = self::feasible_starts($lo, $hi, $dur, $venue_busy, $team_busy, $changeover, $min_rest, $grid, $grid_origin, 1);
        return $starts[0] ?? null;
    }

    /**
     * The first $limit feasible starts, earliest first.
     *
     * The planner used to take the single earliest one, which packs every team
     * as tightly as the minimum rest allows. Offering a few alternatives lets
     * find_slot_in() trade a little delay for a longer breather — see the rest
     * wish there.
     *
     * The candidate instants are the window start and the moment each blocking
     * interval releases — but **only those is not enough** for the alternatives:
     * once the field is free for the rest of the day there are no further
     * releases, so the list would collapse to the single earliest start and the
     * rest wish could never take effect. So when more than one start is asked
     * for, the turns of the field after the earliest one are offered as well.
     */
    private static function feasible_starts(int $lo, int $hi, int $dur, array $venue_busy, array $team_busy, int $changeover, int $min_rest, int $grid, int $grid_origin, int $limit): array {
        if ($lo + $dur > $hi) return [];

        $marks = [$lo];
        foreach ($venue_busy as $iv) $marks[] = $iv[1] + max($changeover, (int)($iv[2] ?? 0)) * 60;
        foreach ($team_busy  as $iv) $marks[] = $iv[1] + $min_rest * 60;

        // Round every candidate up to the next grid point so parallel fields of
        // the same category throw off together instead of drifting apart.
        if ($grid > 0) {
            $marks = array_map(function ($m) use ($grid, $grid_origin) {
                if ($m <= $grid_origin) return $grid_origin;
                return $grid_origin + (int)ceil(($m - $grid_origin) / $grid) * $grid;
            }, $marks);
        }

        $marks = array_filter($marks, fn($m) => $m >= $lo);
        $marks = array_values(array_unique($marks));
        sort($marks);

        $fits = function (int $t) use ($dur, $hi, $venue_busy, $team_busy, $changeover, $min_rest): bool {
            if ($t + $dur > $hi) return false;
            if (self::clashes($t, $t + $dur, $venue_busy, $changeover)) return false;
            if (self::clashes($t, $t + $dur, $team_busy,  $min_rest))   return false;
            return true;
        };

        $first = null;
        foreach ($marks as $t) {
            if ($t + $dur > $hi) break;   // sorted, so nothing later fits either
            if ($fits($t)) { $first = $t; break; }
        }
        if ($first === null) return [];
        if ($limit <= 1)     return [$first];

        // One turn of the field is the natural step for an alternative slot.
        $step = $dur + $changeover * 60;
        foreach (range(1, $limit - 1) as $k) $marks[] = $first + $k * $step;

        if ($grid > 0) {
            $marks = array_map(function ($m) use ($grid, $grid_origin) {
                if ($m <= $grid_origin) return $grid_origin;
                return $grid_origin + (int)ceil(($m - $grid_origin) / $grid) * $grid;
            }, $marks);
        }

        $marks = array_values(array_unique(array_filter($marks, fn($m) => $m >= $first)));
        sort($marks);

        $out = [];
        foreach ($marks as $t) {
            if ($t + $dur > $hi) break;
            if (!$fits($t)) continue;
            $out[] = $t;
            if (count($out) >= $limit) break;
        }
        return $out;
    }

    /** True when [$start,$end) violates any interval, keeping $pad_min minutes clear. */
    private static function clashes(int $start, int $end, array $intervals, int $pad_min): bool {
        foreach ($intervals as $iv) {
            // An interval may demand a longer gap than the incoming match does –
            // two age categories sharing a hall use the larger changeover.
            $pad = max($pad_min, (int)($iv[2] ?? 0)) * 60;
            if ($start < $iv[1] + $pad && $end + $pad > $iv[0]) return true;
        }
        return false;
    }

    /** Marks hall, teams and the job itself as occupied. */
    private static function book(array $job, array $slot, array &$state): void {
        $date = $job['date'];
        $vid  = $slot['venue_id'];
        $end  = $slot['start'] + $job['duration'] * 60;

        $state['venue_busy'][$date][$vid][] = [$slot['start'], $end, (int)$job['changeover']];
        $state['job_start'][$job['key']]    = $slot['start'];
        $state['job_end'][$job['key']]      = $end;
        $state['venue_ac'][$job['ac_id']][$vid] = ($state['venue_ac'][$job['ac_id']][$vid] ?? 0) + 1;

        foreach ([(int)($job['home_team_id'] ?? 0), (int)($job['away_team_id'] ?? 0)] as $tid) {
            if (!$tid) continue;
            $state['team_busy'][$date][$tid][] = [$slot['start'], $end];
            $state['venue_team'][$tid][$vid]   = ($state['venue_team'][$tid][$vid] ?? 0) + 1;
        }
    }

    /**
     * Places every job into a copy of the given state.
     *
     * Separated out so the whole placement can simply be run twice — once with
     * the rest wish and once without — and the better outcome kept. `$state` is
     * taken by value on purpose: each pass starts from the same seed.
     *
     * @return array placements[], unplaced[], fallbacks[], tight[], state
     */
    private static function place_all(array $ordered, array $venue_by_id, array $state): array {
        $placements = [];
        $unplaced   = [];
        $fallbacks  = [];
        $tight      = [];   // ac_name => ['n' => int, 'min' => minutes] – rest wish missed
        $back        = 0;   // team gaps no longer than the changeover, across the whole run

        foreach ($ordered as $job) {
            $slot = self::find_slot($job, $venue_by_id, $state);

            if ($slot === null) {
                $unplaced[] = $job;
                continue;
            }

            // Measured before booking, while the gap is still the one this
            // decision was made on.
            $gap    = self::shortest_team_gap($job, $slot['start'], $state);
            $target = (int)($job['rest_target'] ?? 0);

            if ($gap !== null && $gap <= (int)$job['changeover']) $back++;

            if ($target > 0 && $gap !== null && $gap < $target) {
                $n = $job['ac_name'];
                $tight[$n]['n']   = ($tight[$n]['n'] ?? 0) + 1;
                $tight[$n]['min'] = min($tight[$n]['min'] ?? PHP_INT_MAX, $gap);
            }

            // Persisting waits until every throw-off is known – see number_jobs().
            self::book($job, $slot, $state);
            $placements[] = ['job' => $job, 'slot' => $slot];

            if (!empty($slot['level'])) {
                $fallbacks[$job['ac_name'] . '|' . $job['phase']] = [
                    'ac'    => $job['ac_name'],
                    'phase' => $job['phase'],
                    'venue' => $venue_by_id[$slot['venue_id']]['name'] ?? '?',
                ];
            }
        }

        return [
            'placements' => $placements,
            'unplaced'   => $unplaced,
            'fallbacks'  => $fallbacks,
            'tight'      => $tight,
            'back'       => $back,
            'state'      => $state,
        ];
    }

    /**
     * Builds the occupancy state from the matches that are already scheduled.
     *
     * This is what makes a partial re-plan possible at all: the halls stay
     * blocked by whatever runs in parallel, so a single age category can be
     * rebuilt into the gaps that are actually free. On a full re-plan with
     * "keep finished matches" it does the same job for those — without it the
     * planner would book a hall that a played match still occupies.
     */
    private static function seed_state(int $tournament_id, array $tournament): array {
        global $wpdb;

        $state = [
            'venue_busy'  => [],   // [date][venue_id] => [[start, end, changeover], ...]
            'team_busy'   => [],   // [date][team_id]  => [[start, end], ...]
            'job_start'   => [],   // [key]            => timestamp (for "not before")
            'job_end'     => [],   // [key]            => timestamp (for prerequisites)
            'venue_ac'    => [],   // [ac_id][venue_id]   => count
            'venue_team'  => [],   // [team_id][venue_id] => count
        ];

        $rows = $wpdb->get_results($wpdb->prepare("
            SELECT m.age_category_id, m.venue_id, m.scheduled_date, m.scheduled_time,
                   m.home_team_id, m.away_team_id,
                   ac.halves, ac.game_duration, ac.break_duration, ac.changeover_duration
            FROM {$wpdb->prefix}ht_matches m
            JOIN {$wpdb->prefix}ht_age_categories ac ON ac.id = m.age_category_id
            WHERE m.tournament_id  = %d
              AND m.scheduled_date IS NOT NULL
              AND m.scheduled_time IS NOT NULL
        ", $tournament_id), ARRAY_A) ?: [];

        foreach ($rows as $r) {
            $date  = $r['scheduled_date'];
            $start = strtotime("$date {$r['scheduled_time']}");
            if (!$start) continue;

            $end   = $start + HT_Database::match_duration($r) * 60;
            $vid   = (int)$r['venue_id'];
            $ac_id = (int)$r['age_category_id'];

            if ($vid) {
                // The stored changeover travels with the interval, so clashes()
                // can demand the longer gap of the two categories sharing a hall.
                $state['venue_busy'][$date][$vid][] = [$start, $end, HT_Database::changeover_for($r, $tournament)];
                $state['venue_ac'][$ac_id][$vid]    = ($state['venue_ac'][$ac_id][$vid] ?? 0) + 1;
            }

            foreach ([(int)$r['home_team_id'], (int)$r['away_team_id']] as $team_id) {
                if (!$team_id) continue;
                $state['team_busy'][$date][$team_id][] = [$start, $end];
                if ($vid) $state['venue_team'][$team_id][$vid] = ($state['venue_team'][$team_id][$vid] ?? 0) + 1;
            }
        }

        return $state;
    }

    /**
     * Renumbers every match of a tournament, in clock order, starting at 1.
     *
     * Needed whenever part of the schedule is rebuilt: the new matches are
     * numbered above the existing ones, which leaves a sequence that jumps. This
     * pulls it back together — same order the full planner produces, so a partial
     * re-plan is indistinguishable from a complete one afterwards.
     *
     * Progression references are rewritten in the same pass. The display text is
     * **regenerated from the source**, not patched in place: `match:47:loser` is
     * the authority, "Verlierer Sp. 47" only its rendering, and deriving one from
     * the other is what keeps them from drifting apart.
     *
     * @return int number of matches renumbered
     */
    public static function renumber(int $tournament_id): int {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare("
            SELECT m.id, m.match_number, m.scheduled_date, m.scheduled_time,
                   m.age_category_id, m.home_source, m.away_source,
                   m.home_placeholder, m.away_placeholder,
                   ac.sort_order AS ac_sort
            FROM {$wpdb->prefix}ht_matches m
            LEFT JOIN {$wpdb->prefix}ht_age_categories ac ON ac.id = m.age_category_id
            WHERE m.tournament_id = %d
        ", $tournament_id), ARRAY_A) ?: [];

        if (empty($rows)) return 0;

        // Same order the planner numbers by. Matches without a slot go last
        // rather than claiming the front, keeping their relative order.
        usort($rows, function (array $a, array $b) {
            $key = static fn(array $r) => [
                (empty($r['scheduled_date']) || empty($r['scheduled_time'])) ? 1 : 0,
                (string)($r['scheduled_date'] ?? ''),
                (string)($r['scheduled_time'] ?? ''),
                (int)$r['ac_sort'],
                (int)$r['age_category_id'],
                (int)$r['match_number'],
            ];
            return $key($a) <=> $key($b);
        });

        $map = [];
        foreach ($rows as $i => $r) $map[(int)$r['match_number']] = $i + 1;

        foreach ($rows as $i => $r) {
            $fields = ['match_number' => $i + 1];

            foreach (['home' => 'home_source', 'away' => 'away_source'] as $side => $col) {
                [$source, $label] = self::renumber_reference(
                    (string)($r[$col] ?? ''),
                    (string)($r[$side . '_placeholder'] ?? ''),
                    $map
                );
                $fields[$col]                  = $source;
                $fields[$side . '_placeholder'] = $label;
            }

            $wpdb->update("{$wpdb->prefix}ht_matches", $fields, ['id' => (int)$r['id']]);
        }

        return count($rows);
    }

    /**
     * Points one progression reference at the new numbering.
     *
     * `group:<id>:<rank>` carries no match number and is left alone. An unknown
     * number is left alone too — rewriting it would turn a visibly broken
     * reference into an invisibly wrong one.
     *
     * @return array [source, placeholder]
     */
    private static function renumber_reference(string $source, string $placeholder, array $map): array {
        if (!preg_match('/^match:(\d+):(winner|loser)$/', $source, $m)) {
            // Matches generated before 1.3.1 carry the reference only in the
            // display text. Leaving that stale would strand advance_ko_winner()'s
            // label fallback, so patch the number in place there.
            // The trailing boundary matters: without it "Sp. 5" would also
            // match inside "Sp. 51" and rewrite the wrong number.
            if ($source === '' && preg_match('/\bSp\. (\d+)\b/', $placeholder, $old)) {
                $n = (int)$old[1];
                if (isset($map[$n])) {
                    $placeholder = preg_replace('/\bSp\. ' . $n . '\b/', 'Sp. ' . (int)$map[$n], $placeholder, 1);
                }
            }
            return [$source, $placeholder];
        }

        $old = (int)$m[1];
        if (!isset($map[$old])) return [$source, $placeholder];

        $new = (int)$map[$old];
        return [
            'match:' . $new . ':' . $m[2],
            ($m[2] === 'loser' ? 'Verlierer' : 'Sieger') . ' Sp. ' . $new,
        ];
    }

    /**
     * Assigns match numbers once every throw-off is fixed.
     *
     * Numbers are what the hall calls out and what the score sheets are sorted
     * by, so they follow the clock: earliest first, and among matches thrown off
     * at the same minute the age category that is displayed first. Ties inside
     * one category fall back to build order, which keeps a placement chain in
     * its own order (Platz 7 before Platz 5 before Platz 3 before dem Finale).
     *
     * This has to happen *after* placement, not before: the planner may fill a
     * morning gap with a match it looked at late, and numbering by job order
     * would then jump back and forth across the day — and across days, once an
     * age category plays on Friday and the next round on Saturday.
     *
     * Unplaced jobs are numbered too, after all placed ones. They are never
     * written, but a placeholder pointing at one still resolves to *something*
     * rather than silently going blank, and because their numbers sit above the
     * whole schedule the visible sequence stays free of gaps.
     */
    private static function number_jobs(array $placements, array $unplaced, int $base_no): array {
        usort($placements, fn($a, $b) =>
            [$a['slot']['start'], $a['job']['ac_sort'], $a['job']['ac_id'], $a['job']['seq']]
        <=> [$b['slot']['start'], $b['job']['ac_sort'], $b['job']['ac_id'], $b['job']['seq']]);

        $numbers = [];
        $n = $base_no;
        foreach ($placements as $p) $numbers[$p['job']['key']] = ++$n;
        foreach ($unplaced   as $j) $numbers[$j['key']]        = ++$n;
        return $numbers;
    }

    private static function persist(array $job, array $slot, array $numbers): void {
        // References are keyed per group (or per finals block), so resolve them
        // against the tournament-wide numbering using the job's own prefix.
        $prefix = $job['key_prefix'] ?? '';
        [$home_ph, $home_src] = HT_Database::resolve_side($job['home_from'] ?? null, $job['home_group'] ?? null, $numbers, $prefix);
        [$away_ph, $away_src] = HT_Database::resolve_side($job['away_from'] ?? null, $job['away_group'] ?? null, $numbers, $prefix);

        HT_Database::save_match([
            'tournament_id'    => $job['tournament_id'],
            'age_category_id'  => $job['ac_id'],
            'group_id'         => $job['group_id'],
            'phase'            => $job['phase'],
            'round'            => $job['round'],
            'match_number'     => $numbers[$job['key']],
            'match_label'      => $job['match_label'],
            'home_team_id'     => $job['home_team_id'],
            'away_team_id'     => $job['away_team_id'],
            'home_placeholder' => $home_ph,
            'away_placeholder' => $away_ph,
            'home_source'      => $home_src,
            'away_source'      => $away_src,
            'venue_id'         => $slot['venue_id'],
            'scheduled_date'   => $job['date'],
            'scheduled_time'   => date('H:i', $slot['start']),
        ]);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Age categories on different days never compete for the same hall, so a
     * mistyped play date silently produces a schedule that looks double-booked
     * but is not. Flag anything outside the tournament's own date range, and
     * name the days the plan actually spans.
     */
    private static function check_play_dates(int $tournament_id, array $tournament, array &$warnings): void {
        $from = $tournament['date_start'] ?: '';
        $to   = $tournament['date_end'] ?: $from;

        $dates = [];
        foreach (HT_Database::get_age_categories($tournament_id) as $ac) {
            $date = $ac['play_date'] ?: $from;
            if (!$date) continue;
            $dates[$date][] = $ac['name'];

            if ($from && ($date < $from || ($to && $date > $to))) {
                $warnings[] = sprintf(
                    'Altersklasse „%s“ ist auf den %s gelegt – das liegt außerhalb des Turnierzeitraums (%s bis %s). '
                    . 'Spielt sie an einem anderen Tag, konkurriert sie nicht um dieselben Hallen. '
                    . 'Bitte den Spieltag im Reiter „Altersklassen“ prüfen.',
                    $ac['name'],
                    date_i18n('d.m.Y', strtotime($date)),
                    date_i18n('d.m.Y', strtotime($from)),
                    date_i18n('d.m.Y', strtotime($to ?: $from))
                );
            }
        }

        if (count($dates) > 1) {
            $parts = [];
            foreach ($dates as $date => $names) {
                $parts[] = date_i18n('d.m.Y', strtotime($date)) . ': ' . implode(', ', $names);
            }
            $warnings[] = 'Der Spielplan verteilt sich auf ' . count($dates) . ' Spieltage – '
                        . implode(' | ', $parts)
                        . '. Hallen werden nur innerhalb desselben Tages gegeneinander geprüft.';
        }
    }

    private static function clear_matches(int $tournament_id, bool $keep_results, array &$warnings, int $only_ac = 0): void {
        global $wpdb;

        // Restricting every statement to one age category is what turns the full
        // re-plan into a partial one; everything else about it stays identical.
        $scope = $only_ac ? $wpdb->prepare(' AND age_category_id = %d', $only_ac) : '';

        // Hand-made matches carry their own flag (1.15.0): they may sit in a
        // group now, so "no group" no longer identifies them. The planner
        // rebuilds groups from their pairings and cannot tell a replacement from
        // an extra match, so it removes them and says so.
        $manual = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}ht_matches
             WHERE tournament_id = %d AND is_manual = 1"
            . ($keep_results ? " AND status = 'scheduled'" : '') . $scope,
            $tournament_id
        ));
        if ($manual > 0) {
            $warnings[] = sprintf(
                '%d manuell angelegte Spiele wurden entfernt. Der Planer baut die Gruppen aus ihren '
                . 'Paarungen neu auf und kann nicht erkennen, ob ein Spiel Ersatz oder Zusatz war – '
                . 'bitte bei Bedarf im Spielplan neu anlegen.',
                $manual
            );
        }

        if ($keep_results) {
            $kept = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}ht_matches
                 WHERE tournament_id = %d AND status = 'finished'" . $scope,
                $tournament_id
            ));
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}ht_matches
                 WHERE tournament_id = %d AND status = 'scheduled'" . $scope,
                $tournament_id
            ));
            if ($kept > 0) {
                // Group pairings that were played are skipped in collect_jobs();
                // a knockout tree is rebuilt whole, so its kept matches can repeat.
                $kept_ko = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}ht_matches
                     WHERE tournament_id = %d AND status = 'finished' AND phase <> 'group'" . $scope,
                    $tournament_id
                ));
                $warnings[] = sprintf(
                    '%d bereits gespielte Spiele wurden beibehalten; ihre Gruppenpaarungen werden nicht noch einmal angesetzt.%s',
                    $kept,
                    $kept_ko > 0
                        ? sprintf(' Darunter sind %d Spiele aus KO- oder Endrunde – deren Baum wird neu aufgebaut, '
                            . 'doppelte Begegnungen dort bitte im Spielplan löschen.', $kept_ko)
                        : ''
                );
            }
        } else {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}ht_matches WHERE tournament_id = %d" . $scope,
                $tournament_id
            ));
        }
    }

    /** Groups unplaced matches per age category so the message stays readable. */
    private static function summarise_unplaced(array $unplaced, array $all_jobs, bool $partial = false): array {
        if (empty($unplaced)) return [];

        $per_ac      = [];
        $group_phase = [];
        foreach ($unplaced as $job) {
            $per_ac[$job['ac_name']] = ($per_ac[$job['ac_name']] ?? 0) + 1;
            if (($job['phase'] ?? '') === 'group') $group_phase[$job['ac_name']] = true;
        }

        // Demand against capacity, so the message says why instead of just that.
        $stats = [];
        foreach ($all_jobs as $job) {
            $n = $job['ac_name'];
            if (!isset($stats[$n])) {
                $halls = end($job['venue_levels']) ?: [];
                $stats[$n] = [
                    'matches'  => 0,
                    'slot'     => (int)$job['duration'] + (int)$job['changeover'],
                    'halls'    => max(1, count($halls)),
                    'window'   => max(0, (int)round(
                        (strtotime($job['win_to']) - strtotime($job['win_from'])) / 60
                    )),
                ];
            }
            $stats[$n]['matches']++;
        }

        $out = [];
        foreach ($per_ac as $name => $count) {
            $s        = $stats[$name] ?? null;
            $detail   = '';
            if ($s && $s['window'] > 0) {
                $need = $s['matches'] * $s['slot'];
                $have = $s['window'] * $s['halls'];
                $detail = sprintf(
                    ' Rechnung: %d Spiele × %d min (Spielzeit + Umstellungspause) = %d min Bedarf, '
                    . 'verfügbar sind %d min (%d min Zeitfenster × %d Halle%s) = %d min.',
                    $s['matches'], $s['slot'], $need,
                    $have, $s['window'], $s['halls'], $s['halls'] === 1 ? '' : 'n', $have
                );
            }

            // On a partial run the arithmetic above is the theoretical maximum;
            // the halls are additionally occupied by everything that stays put.
            $shared = $partial
                ? ' Beim Einzellauf steht davon nur zur Verfügung, was die anderen Altersklassen '
                  . 'übrig lassen – für die volle Rechnung den Gesamtspielplan erzeugen.'
                : '';

            $out[] = sprintf(
                '%d Spiel(e) der Altersklasse „%s“ passen nicht in das verfügbare Zeitfenster.%s%s '
                . 'Abhilfe: Zeitfenster verlängern, weitere Halle zuweisen, Spielzeit verkürzen '
                . 'oder die Mindestpause je Team senken.',
                $count, $name, $detail, $shared
            );

            // A group phase that is missing matches is not merely shorter – the
            // teams that never meet make the table itself unfair.
            if (!empty($group_phase[$name])) {
                $out[] = sprintf(
                    'Achtung „%s“: Dadurch treffen einige Mannschaften nie aufeinander, '
                    . 'die Gruppentabelle ist dann nicht mehr vergleichbar. Besser die Gruppe '
                    . 'verkleinern oder die Spielzeit kürzen, als Paarungen ausfallen zu lassen.',
                    $name
                );
            }
        }
        return $out;
    }

    /**
     * Pulls a synchronised final round together.
     *
     * Each match is asked for its natural earliest start first; the latest of
     * those becomes the floor for the whole block on that day. Matches sharing a
     * hall still queue up behind one another, but the block no longer spreads
     * across the afternoon — which is what makes one joint ceremony possible.
     */
    private static function apply_sync_floor(array $block, array $venue_by_id, array $state): array {
        if (empty($block)) return [];

        // Grouped by day AND time window, not by day alone: a tournament day is
        // often split into a morning and an afternoon block, and each of them
        // gets its own ceremony. Keying on the date alone would drag the
        // morning finals into the evening.
        $key = static fn(array $job): string =>
            $job['date'] . '|' . $job['win_from'] . '|' . $job['win_to'];

        // Every match of the block waits for the latest of their own earliest
        // possible starts, so the block sets off together. Within the block the
        // halls decide the order — forcing all third-place matches ahead of all
        // finals would leave a hall idle, so that is left to the hall
        // assignment per age category.
        $floor = [];
        foreach ($block as $job) {
            $slot = self::find_slot($job, $venue_by_id, $state);
            if ($slot === null) continue;
            $k = $key($job);
            $floor[$k] = max($floor[$k] ?? 0, $slot['start']);
        }

        foreach ($block as &$job) {
            $k = $key($job);
            if (isset($floor[$k])) $job['floor'] = $floor[$k];
        }
        unset($job);

        return $block;
    }

    /** Readable phase name for report messages. */
    private static function phase_label(string $phase): string {
        return match ($phase) {
            'final'        => 'das Finale',
            '3rd_place'    => 'das Spiel um Platz 3',
            '5th_place'    => 'das Spiel um Platz 5',
            '7th_place'    => 'das Spiel um Platz 7',
            'semifinal'    => 'ein Halbfinale',
            'quarterfinal' => 'ein Viertelfinale',
            'ko'           => 'ein KO-Spiel',
            default        => 'ein Spiel',
        };
    }

    /** Returns HH:MM, falling back when the column is empty or NULL. */
    private static function time_or(?string $value, string $fallback): string {
        $value = trim((string)$value);
        if ($value === '' || $value === '00:00:00') return $fallback;
        return substr($value, 0, 5);
    }
}
