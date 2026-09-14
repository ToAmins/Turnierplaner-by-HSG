<?php
defined('ABSPATH') || exit;

/**
 * Referee assignment.
 *
 * Runs as a separate pass *after* the schedule stands: the times are fixed, and
 * this only decides who officiates. That separation is deliberate — an organiser
 * moves single matches around all day, and re-running the assignment must never
 * shift a throw-off.
 *
 * The unit that gets assigned is either a crew of two (age categories set to
 * "Gespann") or a single person ("Einzel"). Occupancy is tracked **per person**,
 * never per unit: the same referee may officiate in a crew in one age category
 * and alone in another, and only a per-person view catches the resulting clash.
 *
 * Hard rules — an assignment violating one is never made:
 *   1. every member is cleared for the age category
 *   2. every member is available on that day at that time
 *   3. no member is already officiating an overlapping match
 *
 * The rest period is explicitly a *wish*, not a rule. If it cannot be met the
 * match still gets referees and the report names who is short of a break — an
 * unmanned match is worse for a tournament than a tired pair.
 */
class HT_Referees {

    /** Scoring weights, lower total wins. Load dominates; variety breaks ties. */
    private const W_LOAD     = 100;  // per assignment already held
    private const W_TEAM     = 40;   // per assignment already held with one of these two teams
    private const W_HALL     = 8;    // per assignment already held in this hall
    private const W_REST     = 250;  // flat, when the rest wish is missed
    private const W_REST_MIN = 3;    // on top, per minute short

    /**
     * Assigns referees to every scheduled match of a tournament.
     *
     * @param array $opts  keep_existing: leave matches that already have referees (default true)
     * @return array       assigned, unassigned, warnings[], notes[]
     */
    public static function auto_assign(int $tournament_id, array $opts = []): array {
        $keep_existing = $opts['keep_existing'] ?? true;

        $tournament = HT_Database::get_tournament($tournament_id);
        if (!$tournament) {
            return self::result(0, 0, ['Turnier nicht gefunden.'], []);
        }

        $referees = HT_Database::get_referees($tournament_id);
        if (empty($referees)) {
            return self::result(0, 0, [
                'Es ist kein Schiedsrichter angelegt. Bitte zuerst im Reiter „Schiedsrichter“ Personen erfassen.',
            ], []);
        }

        $rest_wish = (int)($tournament['referee_rest_minutes'] ?? 0);

        $ac_by_id = [];
        foreach (HT_Database::get_age_categories($tournament_id) as $ac) {
            $ac_by_id[(int)$ac['id']] = $ac;
        }

        $ref_by_id = [];
        $crew_members = [];
        foreach ($referees as $r) {
            $ref_by_id[(int)$r['id']] = $r;
            if (!empty($r['crew_id'])) $crew_members[(int)$r['crew_id']][] = (int)$r['id'];
        }

        $eligible = HT_Database::get_referee_age_category_map($tournament_id);
        $avail    = HT_Database::get_referee_availability_map($tournament_id);
        $short    = self::short_names($tournament_id);

        $notes    = [];
        $warnings = [];

        foreach ($referees as $r) {
            if (empty($eligible[(int)$r['id']])) {
                $notes[] = sprintf('%s ist für keine Altersklasse freigegeben und wird nicht eingeteilt.',
                    $short[(int)$r['id']] ?? $r['name']);
            }
        }

        // ---- Matches to work on ------------------------------------------------

        $matches = HT_Database::get_matches($tournament_id);
        $jobs    = [];
        $undated = 0;

        foreach ($matches as $m) {
            $ac_id = (int)$m['age_category_id'];
            $ac    = $ac_by_id[$ac_id] ?? null;
            if (!$ac) continue;

            $need = (int)($ac['referee_count'] ?? 0);
            if ($need < 1) continue;   // age category officiates without a plan

            if (empty($m['scheduled_date']) || empty($m['scheduled_time'])) {
                $undated++;
                continue;
            }

            $start = self::secs($m['scheduled_time']) ?? 0;
            $jobs[] = [
                'id'       => (int)$m['id'],
                'number'   => (int)$m['match_number'],
                'ac_id'    => $ac_id,
                'ac_name'  => $ac['name'],
                'need'     => $need,
                'date'     => $m['scheduled_date'],
                'start'    => $start,
                'end'      => $start + HT_Database::match_duration($ac) * 60,
                'venue_id' => (int)($m['venue_id'] ?? 0),
                'teams'    => array_values(array_filter([(int)($m['home_team_id'] ?? 0), (int)($m['away_team_id'] ?? 0)])),
                'ref_1'    => (int)($m['referee_1_id'] ?? 0),
                'ref_2'    => (int)($m['referee_2_id'] ?? 0),
            ];
        }

        if ($undated > 0) {
            $notes[] = sprintf('%d Spiel(e) haben noch keinen Termin und wurden übersprungen.', $undated);
        }
        if (empty($jobs)) {
            return self::result(0, 0, array_merge($warnings, [
                'Keine besetzbaren Spiele gefunden. Steht der Spielplan und ist bei den Altersklassen „Schiris pro Spiel“ gesetzt?',
            ]), $notes);
        }

        if (!$keep_existing) {
            HT_Database::clear_match_referees($tournament_id);
            foreach ($jobs as &$j) { $j['ref_1'] = 0; $j['ref_2'] = 0; }
            unset($j);
        }

        // ---- Units per age category -------------------------------------------

        $units_for_ac = [];
        foreach ($ac_by_id as $ac_id => $ac) {
            $need = (int)($ac['referee_count'] ?? 0);
            if ($need < 1) continue;
            $units_for_ac[$ac_id] = self::units_for($ac_id, $need, $referees, $crew_members, $eligible);
        }

        // ---- Order: chronological, scarcest age category first -----------------
        // Two matches at the same minute compete for the same people. Serving the
        // age category with the fewest cleared units first stops a category with
        // plenty of choice from taking the only pair another one could have used.
        usort($jobs, function (array $a, array $b) use ($units_for_ac) {
            return [$a['date'], $a['start'], count($units_for_ac[$a['ac_id']] ?? []), $a['number']]
               <=> [$b['date'], $b['start'], count($units_for_ac[$b['ac_id']] ?? []), $b['number']];
        });

        // ---- Seed the state with whatever is already set -----------------------

        $state = ['busy' => [], 'load' => [], 'team' => [], 'hall' => []];
        $assigned = 0;

        foreach ($jobs as $job) {
            $set = array_values(array_filter([$job['ref_1'], $job['ref_2']]));
            if ($set) {
                self::book($set, $job, $state);
                $assigned++;
            }
        }

        // ---- Place the rest ----------------------------------------------------

        $open   = [];   // ac_id => count, for the report
        $reason = [];   // ac_id => reason of the first failure

        foreach ($jobs as $job) {
            if ($job['ref_1'] || $job['ref_2']) continue;   // kept from a previous run

            $units = $units_for_ac[$job['ac_id']] ?? [];
            if (empty($units)) {
                $open[$job['ac_id']] = ($open[$job['ac_id']] ?? 0) + 1;
                $reason[$job['ac_id']] ??= $job['need'] > 1
                    ? 'kein vollständiges Gespann ist für sie freigegeben'
                    : 'kein Schiedsrichter ist für sie freigegeben';
                continue;
            }

            $best = null;
            foreach ($units as $unit) {
                if (!self::unit_free($unit, $job, $avail, $state)) continue;
                $cost = self::cost($unit, $job, $rest_wish, $state);
                if ($best === null || $cost < $best['cost']
                    || ($cost === $best['cost'] && $unit[0] < $best['unit'][0])) {
                    $best = ['unit' => $unit, 'cost' => $cost];
                }
            }

            if ($best === null) {
                $open[$job['ac_id']] = ($open[$job['ac_id']] ?? 0) + 1;
                $reason[$job['ac_id']] ??= 'alle freigegebenen Schiedsrichter sind zu dieser Zeit im Einsatz oder nicht verfügbar';
                continue;
            }

            $unit = $best['unit'];
            HT_Database::set_match_referees($job['id'], $unit[0], $unit[1] ?? null);

            // Report the rest wish *before* booking, while the gap is still the
            // one this decision was made on.
            foreach (self::rest_complaints($unit, $job, $rest_wish, $state, $short) as $w) {
                $warnings[] = $w;
            }

            self::book($unit, $job, $state);
            $assigned++;
        }

        foreach ($open as $ac_id => $count) {
            $warnings[] = sprintf('%d Spiel(e) der Altersklasse „%s“ konnten nicht besetzt werden – %s.',
                $count, $ac_by_id[$ac_id]['name'] ?? '?', $reason[$ac_id] ?? 'kein passender Schiedsrichter frei');
        }

        foreach ($ac_by_id as $ac) {
            if ((int)($ac['referee_count'] ?? 0) < 1) {
                $notes[] = sprintf('„%s“ ist auf „keine Schiris“ gestellt und wurde übersprungen.', $ac['name']);
            }
        }

        return self::result($assigned, array_sum($open), $warnings, $notes);
    }

    // -------------------------------------------------------------------------
    // Units
    // -------------------------------------------------------------------------

    /**
     * The officiating units available to one age category.
     *
     * With "Gespann" only complete crews qualify — a partner who is not cleared
     * for the category takes the whole pair out, because splitting a fixed crew
     * is exactly what the organiser said should not happen.
     *
     * @return array list of [referee_id] or [referee_id, referee_id]
     */
    public static function units_for(int $ac_id, int $need, array $referees, array $crew_members, array $eligible): array {
        $ok = fn(int $rid): bool => in_array($ac_id, $eligible[$rid] ?? [], true);

        if ($need > 1) {
            $units = [];
            foreach ($crew_members as $members) {
                if (count($members) !== 2) continue;
                if (!$ok($members[0]) || !$ok($members[1])) continue;
                sort($members);
                $units[] = $members;
            }
            return $units;
        }

        $units = [];
        foreach ($referees as $r) {
            if ($ok((int)$r['id'])) $units[] = [(int)$r['id']];
        }
        return $units;
    }

    /** Hard rules 2 and 3: everyone in the unit is available and nobody is busy. */
    private static function unit_free(array $unit, array $job, array $avail, array $state): bool {
        foreach ($unit as $rid) {
            if (!self::available($rid, $job['date'], $job['start'], $job['end'], $avail)) return false;
            foreach ($state['busy'][$job['date']][$rid] ?? [] as $iv) {
                if ($job['start'] < $iv[1] && $job['end'] > $iv[0]) return false;
            }
        }
        return true;
    }

    /**
     * Availability of one person.
     *
     * No rows at all means available throughout. Once any row exists the list is
     * exhaustive — a day without a row is a day off.
     */
    private static function available(int $rid, string $date, int $start, int $end, array $avail): bool {
        $rows = $avail[$rid] ?? [];
        if (empty($rows)) return true;

        foreach ($rows as $row) {
            if ($row['date'] !== $date) continue;
            $from = self::secs($row['from']) ?? 0;
            $to   = self::secs($row['to'])   ?? 24 * 3600;
            if ($start >= $from && $end <= $to) return true;
        }
        return false;
    }

    // -------------------------------------------------------------------------
    // Scoring
    // -------------------------------------------------------------------------

    private static function cost(array $unit, array $job, int $rest_wish, array $state): int {
        $cost = 0;

        foreach ($unit as $rid) {
            $cost += self::W_LOAD * ($state['load'][$rid] ?? 0);
            $cost += self::W_HALL * ($state['hall'][$rid][$job['venue_id']] ?? 0);

            foreach ($job['teams'] as $team_id) {
                $cost += self::W_TEAM * ($state['team'][$rid][$team_id] ?? 0);
            }

            [$gap, $same_hall] = self::last_gap($rid, $job, $state);
            if ($gap !== null && $rest_wish > 0 && $gap < $rest_wish) {
                $cost += self::W_REST + ($rest_wish - $gap) * self::W_REST_MIN;
                // Travelling between halls on top of a short break is worse still.
                if (!$same_hall) $cost += self::W_REST;
            }
        }
        return $cost;
    }

    /**
     * Minutes since this person's last match that day, and whether it was in the
     * same hall. Returns [null, true] when they have not officiated yet.
     */
    private static function last_gap(int $rid, array $job, array $state): array {
        $best = null;
        $hall = 0;
        foreach ($state['busy'][$job['date']][$rid] ?? [] as $iv) {
            if ($iv[1] > $job['start']) continue;
            if ($best === null || $iv[1] > $best) { $best = $iv[1]; $hall = (int)($iv[2] ?? 0); }
        }
        if ($best === null) return [null, true];
        return [(int)(($job['start'] - $best) / 60), $hall === (int)$job['venue_id']];
    }

    /** Names whoever ends up short of the wished-for break. */
    private static function rest_complaints(array $unit, array $job, int $rest_wish, array $state, array $short): array {
        if ($rest_wish <= 0) return [];

        $out = [];
        foreach ($unit as $rid) {
            [$gap, $same_hall] = self::last_gap($rid, $job, $state);
            if ($gap === null || $gap >= $rest_wish) continue;

            $out[] = sprintf('Spiel %d (%s, %s): %s hat nur %d statt %d min Pause%s.',
                $job['number'],
                self::hm($job['start']),
                $job['ac_name'],
                $short[$rid] ?? ('#' . $rid),
                $gap,
                $rest_wish,
                $same_hall ? '' : ' und wechselt dabei die Halle'
            );
        }
        return $out;
    }

    /** Marks the unit busy and updates the counters the scoring reads. */
    private static function book(array $unit, array $job, array &$state): void {
        foreach ($unit as $rid) {
            $state['busy'][$job['date']][$rid][] = [$job['start'], $job['end'], $job['venue_id']];
            $state['load'][$rid] = ($state['load'][$rid] ?? 0) + 1;
            $state['hall'][$rid][$job['venue_id']] = ($state['hall'][$rid][$job['venue_id']] ?? 0) + 1;
            foreach ($job['teams'] as $team_id) {
                $state['team'][$rid][$team_id] = ($state['team'][$rid][$team_id] ?? 0) + 1;
            }
        }
    }

    // -------------------------------------------------------------------------
    // Display names
    // -------------------------------------------------------------------------

    /**
     * [referee_id => display name] for one tournament.
     *
     * The surname alone is what fits in a schedule column and what everyone in
     * the hall actually uses. Only when two referees of the same tournament
     * share a surname does the first name come along, and then for both of them
     * — a column showing "Müller" and "Anna Müller" would read as two different
     * kinds of person rather than two people to tell apart.
     */
    public static function short_names(int $tournament_id): array {
        static $cache = [];
        if (isset($cache[$tournament_id])) return $cache[$tournament_id];

        $parts  = [];
        $counts = [];

        foreach (HT_Database::get_referees($tournament_id) as $r) {
            [$first, $last] = self::split_name($r);
            $parts[(int)$r['id']] = [$first, $last];
            $key = mb_strtolower($last);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $out = [];
        foreach ($parts as $id => [$first, $last]) {
            $ambiguous = ($counts[mb_strtolower($last)] ?? 0) > 1;
            $out[$id]  = ($ambiguous && $first !== '') ? "$first $last" : $last;
        }

        $cache[$tournament_id] = $out;
        return $out;
    }

    /**
     * First and last name of a referee row.
     *
     * Rows written before the name was split only carry `name`; there the last
     * whitespace-separated token is the surname, which is right for "Anna Müller"
     * and for "Anna von Muller" alike.
     */
    public static function split_name(array $r): array {
        $first = trim((string)($r['first_name'] ?? ''));
        $last  = trim((string)($r['last_name']  ?? ''));
        if ($last !== '') return [$first, $last];

        $full = trim((string)($r['name'] ?? ''));
        if ($full === '') return ['', '?'];

        $bits = preg_split('/\s+/', $full);
        $last = array_pop($bits);
        return [implode(' ', $bits), $last];
    }

    /**
     * The schedule cell for one match: surnames of everyone officiating it,
     * separated by a slash. Empty when nobody is assigned.
     */
    public static function label_for_match(array $match, array $short): string {
        $names = [];
        foreach ([(int)($match['referee_1_id'] ?? 0), (int)($match['referee_2_id'] ?? 0)] as $rid) {
            if ($rid && isset($short[$rid])) $names[] = $short[$rid];
        }
        return implode(' / ', $names);
    }

    // -------------------------------------------------------------------------
    // Small helpers
    // -------------------------------------------------------------------------

    private static function result(int $assigned, int $unassigned, array $warnings, array $notes): array {
        return [
            'assigned'   => $assigned,
            'unassigned' => $unassigned,
            'warnings'   => array_values($warnings),
            'notes'      => array_values($notes),
        ];
    }

    /** "13:45[:00]" to seconds of day, without dragging a timezone into it. */
    private static function secs(?string $value): ?int {
        $value = trim((string)$value);
        if ($value === '') return null;
        $p = array_map('intval', explode(':', $value));
        return ($p[0] ?? 0) * 3600 + ($p[1] ?? 0) * 60 + ($p[2] ?? 0);
    }

    private static function hm(int $secs): string {
        return sprintf('%02d:%02d', intdiv($secs, 3600), intdiv($secs % 3600, 60));
    }
}
