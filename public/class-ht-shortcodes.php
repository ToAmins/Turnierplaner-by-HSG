<?php
defined('ABSPATH') || exit;

/**
 * Frontend shortcodes.
 *
 * [ht_turnier    id="1"]
 * [ht_spielplan  id="1" altersklasse="A-Jugend" sortierung="ab"]
 * [ht_ergebnisse id="1" altersklasse="B-Jugend" sortierung="ab"]
 * [ht_tabelle    id="1" altersklasse="A-Jugend"]
 * [ht_ablaufplan id="1" datum="2026-09-05" halle="Kreissporthalle"]
 *
 * `altersklasse` accepts the age-category name (case-insensitive); `ac_id="3"`
 * filters by ID instead. `sortierung="ab"` lists matches by descending number.
 */
class HT_Shortcodes {

    public function __construct() {
        add_shortcode('ht_turnier',    [$this, 'sc_turnier']);
        add_shortcode('ht_spielplan',  [$this, 'sc_spielplan']);
        add_shortcode('ht_ergebnisse', [$this, 'sc_ergebnisse']);
        add_shortcode('ht_tabelle',    [$this, 'sc_tabelle']);
        add_shortcode('ht_ablaufplan', [$this, 'sc_ablaufplan']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_styles']);
    }

    public function enqueue_styles(): void {
        wp_enqueue_style('ht-frontend', HT_PLUGIN_URL . 'public/css/ht-frontend.css', [], HT_VERSION);
    }

    // -------------------------------------------------------------------------
    // Shortcode: Full tournament overview
    // -------------------------------------------------------------------------
    public function sc_turnier(array $atts): string {
        $atts = shortcode_atts(['id' => 0, 'altersklasse' => '', 'ac_id' => 0], $atts, 'ht_turnier');
        $tid  = (int)$atts['id'];
        if (!$tid) return $this->error('Kein Turnier angegeben (id="…").');

        $tournament = HT_Database::get_tournament($tid);
        if (!$tournament) return $this->error('Turnier nicht gefunden.');

        $age_categories = $this->filter_age_categories(
            HT_Database::get_age_categories($tid),
            $atts['altersklasse'],
            (int)$atts['ac_id']
        );

        ob_start();
        echo '<div class="ht-tournament">';
        echo '<h2 class="ht-tournament-title">' . esc_html($tournament['name']) . '</h2>';
        echo $this->revision_banner($tournament);
        if ($tournament['description']) {
            echo '<p class="ht-tournament-desc">' . esc_html($tournament['description']) . '</p>';
        }

        foreach ($age_categories as $ac) {
            echo '<section class="ht-age-category">';
            echo '<h3 class="ht-ac-title">' . esc_html($ac['name']) . '</h3>';
            echo '<p class="ht-ac-meta">' . esc_html($this->ac_meta_line($ac)) . '</p>';

            // Standings
            $by_group = HT_Standings::get_age_category_standings((int)$ac['id']);
            foreach ($by_group as $entry) {
                echo $this->render_standings_table($entry['group'], $entry['standings'], $tournament['tiebreak'] ?? '');
            }

            // Schedule
            $matches = HT_Database::get_matches($tid, (int)$ac['id']);
            if (!empty($matches)) {
                echo $this->render_schedule_table($matches, false, !empty($tournament['revision_active']));
            }
            echo '</section>';
        }

        echo '</div>';
        return ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // Shortcode: Schedule
    // -------------------------------------------------------------------------
    public function sc_spielplan(array $atts): string {
        $atts = shortcode_atts(['id' => 0, 'altersklasse' => '', 'ac_id' => 0, 'sortierung' => 'auf'], $atts, 'ht_spielplan');
        $tid  = (int)$atts['id'];
        if (!$tid) return $this->error('Kein Turnier angegeben.');

        $tournament = HT_Database::get_tournament($tid);
        if (!$tournament) return $this->error('Turnier nicht gefunden.');

        $age_categories = $this->filter_age_categories(
            HT_Database::get_age_categories($tid),
            $atts['altersklasse'],
            (int)$atts['ac_id']
        );

        $html = '<div class="ht-schedule">';
        $html .= '<h2>' . esc_html($tournament['name']) . ' – Spielplan</h2>';
        $html .= $this->revision_banner($tournament);

        foreach ($age_categories as $ac) {
            $matches = HT_Database::get_matches($tid, (int)$ac['id']);
            if (empty($matches)) continue;
            $matches = $this->sort_matches($matches, $atts['sortierung']);
            $html .= '<h3>' . esc_html($ac['name']) . '</h3>';
            $html .= $this->render_schedule_table($matches, false, !empty($tournament['revision_active']));
        }

        $html .= '</div>';
        return $html;
    }

    // -------------------------------------------------------------------------
    // Shortcode: Results (finished only)
    // -------------------------------------------------------------------------
    public function sc_ergebnisse(array $atts): string {
        $atts = shortcode_atts(['id' => 0, 'altersklasse' => '', 'ac_id' => 0, 'sortierung' => 'auf'], $atts, 'ht_ergebnisse');
        $tid  = (int)$atts['id'];
        if (!$tid) return $this->error('Kein Turnier angegeben.');

        $tournament = HT_Database::get_tournament($tid);
        if (!$tournament) return $this->error('Turnier nicht gefunden.');

        $age_categories = $this->filter_age_categories(
            HT_Database::get_age_categories($tid),
            $atts['altersklasse'],
            (int)$atts['ac_id']
        );

        $html  = '<div class="ht-results">';
        $html .= '<h2>' . esc_html($tournament['name']) . ' – Ergebnisse</h2>';
        $any   = false;

        foreach ($age_categories as $ac) {
            $all      = HT_Database::get_matches($tid, (int)$ac['id']);
            $finished = array_filter($all, fn($m) => $m['status'] === 'finished');
            if (empty($finished)) continue;
            $any   = true;
            $html .= '<h3>' . esc_html($ac['name']) . '</h3>';
            $finished = $this->sort_matches(array_values($finished), $atts['sortierung']);
            $html .= $this->render_schedule_table($finished, true);
        }

        if (!$any) $html .= '<p>Noch keine Ergebnisse vorhanden.</p>';
        $html .= '</div>';
        return $html;
    }

    // -------------------------------------------------------------------------
    // Shortcode: Standings tables only
    // -------------------------------------------------------------------------
    public function sc_tabelle(array $atts): string {
        $atts = shortcode_atts(['id' => 0, 'altersklasse' => '', 'ac_id' => 0], $atts, 'ht_tabelle');
        $tid  = (int)$atts['id'];
        if (!$tid) return $this->error('Kein Turnier angegeben.');

        $tournament = HT_Database::get_tournament($tid);
        if (!$tournament) return $this->error('Turnier nicht gefunden.');

        $age_categories = $this->filter_age_categories(
            HT_Database::get_age_categories($tid),
            $atts['altersklasse'],
            (int)$atts['ac_id']
        );

        $html  = '<div class="ht-standings">';
        $html .= '<h2>' . esc_html($tournament['name']) . ' – Tabellen</h2>';

        foreach ($age_categories as $ac) {
            $by_group = HT_Standings::get_age_category_standings((int)$ac['id']);
            if (empty($by_group)) continue;
            $html .= '<h3>' . esc_html($ac['name']) . '</h3>';
            foreach ($by_group as $entry) {
                $html .= $this->render_standings_table($entry['group'], $entry['standings'], $tournament['tiebreak'] ?? '');
            }
        }

        $html .= '</div>';
        return $html;
    }

    // -------------------------------------------------------------------------
    // Shortcode: Chronological running order across every hall and age category
    // -------------------------------------------------------------------------

    /**
     * One list, everything in it, in the order it actually happens.
     *
     * The per-category schedule answers "when does my team play"; this answers
     * "what happens next in this hall", which is the question at the scorer's
     * table and on the wall. The age category therefore travels with every row.
     */
    public function sc_ablaufplan(array $atts): string {
        $atts = shortcode_atts([
            'id'         => 0,
            'datum'      => '',
            'halle'      => '',
            'venue_id'   => 0,
            'sortierung' => 'auf',
        ], $atts, 'ht_ablaufplan');

        $tid = (int)$atts['id'];
        if (!$tid) return $this->error('Kein Turnier angegeben (id="…").');

        $tournament = HT_Database::get_tournament($tid);
        if (!$tournament) return $this->error('Turnier nicht gefunden.');

        $matches = HT_Database::get_matches($tid);
        $matches = $this->filter_by_day($matches, (string)$atts['datum']);
        $matches = $this->filter_by_venue($matches, (string)$atts['halle'], (int)$atts['venue_id']);

        $html  = '<div class="ht-runsheet">';
        $html .= '<h2>' . esc_html($tournament['name']) . ' – Ablaufplan</h2>';
        $html .= $this->revision_banner($tournament);

        if (empty($matches)) {
            return $html . '<p>Für diese Auswahl sind keine Spiele angesetzt.</p></div>';
        }

        $desc = in_array(strtolower(trim((string)$atts['sortierung'])), ['ab', 'desc', 'absteigend'], true);

        // Matches without a date cannot be sorted into the day – they get their
        // own block at the end instead of silently claiming the first slot.
        $dated = $undated = [];
        foreach ($matches as $m) {
            if (!empty($m['scheduled_date']) && !empty($m['scheduled_time'])) $dated[] = $m;
            else $undated[] = $m;
        }

        usort($dated, function ($a, $b) use ($desc) {
            $cmp = [$a['scheduled_date'], $a['scheduled_time'], (int)$a['match_number']]
               <=> [$b['scheduled_date'], $b['scheduled_time'], (int)$b['match_number']];
            return $desc ? -$cmp : $cmp;
        });

        $by_day = [];
        foreach ($dated as $m) $by_day[$m['scheduled_date']][] = $m;

        $show_refs = $this->has_referees($matches);
        $revision  = !empty($tournament['revision_active']);
        $short     = $show_refs ? HT_Referees::short_names($tid) : [];
        $multiday  = count($by_day) > 1;

        foreach ($by_day as $day => $rows) {
            if ($multiday) {
                $html .= '<h3 class="ht-runsheet-day">' . esc_html(date_i18n('l, j. F Y', strtotime($day))) . '</h3>';
            }
            $html .= $this->render_runsheet_table($rows, $show_refs, $short, $revision);
        }

        if ($undated) {
            $html .= '<h3 class="ht-runsheet-day">Noch ohne Termin</h3>';
            $html .= $this->render_runsheet_table($undated, $show_refs, $short, $revision);
        }

        $html .= '</div>';
        return $html;
    }

    /** Keeps only matches on one day. An empty date keeps everything. */
    private function filter_by_day(array $matches, string $date): array {
        $date = trim($date);
        if ($date === '') return $matches;

        $wanted = date('Y-m-d', strtotime($date));
        return array_values(array_filter($matches, fn($m) => ($m['scheduled_date'] ?? '') === $wanted));
    }

    /** Keeps only matches in one hall, addressed by name (case-insensitive) or id. */
    private function filter_by_venue(array $matches, string $name, int $venue_id): array {
        if ($venue_id > 0) {
            return array_values(array_filter($matches, fn($m) => (int)($m['venue_id'] ?? 0) === $venue_id));
        }
        $name = trim($name);
        if ($name === '') return $matches;

        $lower = mb_strtolower($name);
        return array_values(array_filter($matches, fn($m) => mb_strtolower((string)($m['venue_name'] ?? '')) === $lower));
    }

    private function has_referees(array $matches): bool {
        foreach ($matches as $m) {
            if (!empty($m['referee_1_id']) || !empty($m['referee_2_id'])) return true;
        }
        return false;
    }

    private function render_runsheet_table(array $matches, bool $show_refs, array $short, bool $revision = false): string {
        ob_start();
        echo '<div class="ht-table-scroll">';
        echo '<table class="ht-schedule-table ht-runsheet-table">';
        echo '<thead><tr>';
        echo '<th class="ht-match-no">Nr.</th>';
        echo '<th>Zeit</th>';
        echo '<th class="ht-ac-col">Altersklasse</th>';
        echo '<th>Runde</th>';
        echo '<th class="ht-team-col">Heim</th>';
        echo '<th class="ht-result-col">Erg.</th>';
        echo '<th class="ht-team-col">Gast</th>';
        echo '<th>Halle</th>';
        if ($show_refs) echo '<th class="ht-ref-col">Schiri</th>';
        echo '</tr></thead><tbody>';

        foreach ($matches as $m) {
            $home = $m['home_team_name'] ?: ($m['home_placeholder'] ?: '');
            $away = $m['away_team_name'] ?: ($m['away_placeholder'] ?: '');
            $ph_h = empty($m['home_team_name']) && !empty($m['home_placeholder']);
            $ph_a = empty($m['away_team_name']) && !empty($m['away_placeholder']);

            $result = $m['status'] === 'finished'
                ? '<strong>' . (int)$m['home_score'] . ' : ' . (int)$m['away_score'] . '</strong>'
                : '<span class="ht-pending">–</span>';

            $round = !empty($m['match_label'])
                ? '<strong>' . esc_html($m['match_label']) . '</strong>'
                : esc_html($m['group_name'] ?: $this->phase_label($m['phase']));

            echo $this->row_open($m, $revision);
            echo '<td class="ht-match-no">' . (int)$m['match_number'] . '</td>';
            echo '<td class="ht-time-col">' . ($m['scheduled_time'] ? esc_html(substr($m['scheduled_time'], 0, 5)) : '—') . '</td>';
            echo '<td class="ht-ac-col"><span class="ht-ac-badge">' . esc_html($m['age_category_name'] ?? '—') . '</span></td>';
            echo '<td>' . $round . '</td>';
            echo '<td class="ht-team-col">' . ($home ? ($ph_h ? '<em>' . esc_html($home) . '</em>' : esc_html($home)) : '—') . '</td>';
            echo '<td class="ht-result-col">' . $result . '</td>';
            echo '<td class="ht-team-col">' . ($away ? ($ph_a ? '<em>' . esc_html($away) . '</em>' : esc_html($away)) : '—') . '</td>';
            echo '<td>' . esc_html($m['venue_name'] ?? '—') . '</td>';
            if ($show_refs) {
                $label = HT_Referees::label_for_match($m, $short);
                echo '<td class="ht-ref-col">' . ($label !== '' ? esc_html($label) : '<span class="ht-pending">—</span>') . '</td>';
            }
            echo '</tr>';
        }

        echo '</tbody></table></div>';
        return ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** Filter age categories by name or ID. Returns all if no filter given. */
    private function filter_age_categories(array $all, string $name, int $id): array {
        if ($id > 0) {
            return array_values(array_filter($all, fn($ac) => (int)$ac['id'] === $id));
        }
        if ($name !== '') {
            $lower = mb_strtolower($name);
            return array_values(array_filter($all, fn($ac) => mb_strtolower($ac['name']) === $lower));
        }
        return $all;
    }

    private function render_standings_table(array $group, array $standings, string $tiebreak = ''): string {
        if (empty($standings)) return '';

        ob_start();
        echo '<div class="ht-group-standings">';
        echo '<h4 class="ht-group-title">' . esc_html($group['name']) . '</h4>';
        echo '<p class="ht-tiebreak-note">' . esc_html(HT_Standings::tiebreak_note($tiebreak)) . '</p>';
        echo '<div class="ht-table-scroll">';
        echo '<table class="ht-standings-table">';
        echo '<thead><tr>';
        echo '<th class="ht-pos">#</th>';
        echo '<th class="ht-team-col">Team</th>';
        echo '<th title="Gespielt">Sp</th>';
        echo '<th title="Siege">S</th>';
        echo '<th title="Unentschieden">U</th>';
        echo '<th title="Niederlagen">N</th>';
        echo '<th title="Tore">Tore</th>';
        echo '<th title="Tordifferenz">+/-</th>';
        echo '<th class="ht-pts" title="Punkte">Pkt</th>';
        echo '</tr></thead><tbody>';

        foreach ($standings as $i => $row) {
            $pos = $i + 1;
            $cls = $pos === 1 ? ' class="ht-rank-1"' : ($pos === 2 ? ' class="ht-rank-2"' : ($pos === 3 ? ' class="ht-rank-3"' : ''));
            $logo = !empty($row['logo_id'])
                ? '<img src="' . esc_url(wp_get_attachment_image_url((int)$row['logo_id'], [24, 24])) . '" class="ht-team-logo" alt="">'
                : '';
            echo "<tr$cls>";
            echo '<td class="ht-pos">' . $pos . '</td>';
            echo '<td class="ht-team-col">' . $logo . esc_html($row['team_name']) . '</td>';
            echo '<td>' . (int)$row['played'] . '</td>';
            echo '<td>' . (int)$row['won'] . '</td>';
            echo '<td>' . (int)$row['drawn'] . '</td>';
            echo '<td>' . (int)$row['lost'] . '</td>';
            echo '<td>' . (int)$row['goals_for'] . ':' . (int)$row['goals_against'] . '</td>';
            echo '<td>' . ($row['goal_diff'] > 0 ? '+' : '') . (int)$row['goal_diff'] . '</td>';
            echo '<td class="ht-pts"><strong>' . (int)$row['points'] . '</strong></td>';
            echo '</tr>';
        }

        echo '</tbody></table></div></div>';
        return ob_get_clean();
    }

    /**
     * Renders one schedule table.
     *
     * The referee column only appears when somebody is actually assigned –
     * a tournament that plans no referees should look exactly as it did before.
     */
    private function render_schedule_table(array $matches, bool $finished_only, bool $revision = false): string {
        $short     = [];
        $show_refs = false;
        foreach ($matches as $m) {
            if (!empty($m['referee_1_id']) || !empty($m['referee_2_id'])) { $show_refs = true; break; }
        }
        if ($show_refs) {
            $first = reset($matches);
            $short = HT_Referees::short_names((int)$first['tournament_id']);
        }

        ob_start();
        echo '<div class="ht-table-scroll">';
        echo '<table class="ht-schedule-table">';
        echo '<thead><tr>';
        echo '<th class="ht-match-no">Nr.</th>';
        echo '<th>Datum</th><th>Zeit</th><th>Runde</th>';
        echo '<th class="ht-team-col">Heim</th>';
        echo '<th class="ht-result-col">Erg.</th>';
        echo '<th class="ht-team-col">Gast</th>';
        echo '<th>Halle</th>';
        if ($show_refs) echo '<th class="ht-ref-col">Schiri</th>';
        echo '</tr></thead><tbody>';

        foreach ($matches as $m) {
            if ($finished_only && $m['status'] !== 'finished') continue;

            $home_name = $m['home_team_name']
                ?? ($m['home_placeholder'] ? $m['home_placeholder'] : null);
            $away_name = $m['away_team_name']
                ?? ($m['away_placeholder'] ? $m['away_placeholder'] : null);

            $home_logo = !empty($m['home_logo_id'])
                ? '<img src="' . esc_url(wp_get_attachment_image_url((int)$m['home_logo_id'], [20, 20])) . '" class="ht-team-logo" alt="">'
                : '';
            $away_logo = !empty($m['away_logo_id'])
                ? '<img src="' . esc_url(wp_get_attachment_image_url((int)$m['away_logo_id'], [20, 20])) . '" class="ht-team-logo" alt="">'
                : '';

            $is_ph_home = empty($m['home_team_name']) && !empty($m['home_placeholder']);
            $is_ph_away = empty($m['away_team_name']) && !empty($m['away_placeholder']);

            $result = $m['status'] === 'finished'
                ? '<strong>' . (int)$m['home_score'] . ' : ' . (int)$m['away_score'] . '</strong>'
                : '<span class="ht-pending">–</span>';

            // Show match_label if set (KO rounds), otherwise group name or phase label
            $round_cell = !empty($m['match_label'])
                ? '<strong>' . esc_html($m['match_label']) . '</strong>'
                : esc_html($m['group_name'] ?: $this->phase_label($m['phase']));

            echo $this->row_open($m, $revision);
            echo '<td class="ht-match-no">' . (int)$m['match_number'] . '</td>';
            echo '<td>' . ($m['scheduled_date'] ? esc_html(date_i18n('d.m.Y', strtotime($m['scheduled_date']))) : '—') . '</td>';
            echo '<td>' . ($m['scheduled_time'] ? esc_html(substr($m['scheduled_time'], 0, 5)) : '—') . '</td>';
            echo '<td>' . $round_cell . '</td>';
            echo '<td class="ht-team-col">' . $home_logo . ($home_name ? ($is_ph_home ? '<em>'.esc_html($home_name).'</em>' : esc_html($home_name)) : '—') . '</td>';
            echo '<td class="ht-result-col">' . $result . '</td>';
            echo '<td class="ht-team-col">' . $away_logo . ($away_name ? ($is_ph_away ? '<em>'.esc_html($away_name).'</em>' : esc_html($away_name)) : '—') . '</td>';
            echo '<td>' . esc_html($m['venue_name'] ?? '—') . '</td>';
            if ($show_refs) {
                // Surname only, and nothing more: the full name used to sit in a
                // title attribute, which published every referee's first name —
                // youth referees included — on a page anyone can read.
                $label = HT_Referees::label_for_match($m, $short);
                echo '<td class="ht-ref-col">' . ($label !== ''
                    ? esc_html($label)
                    : '<span class="ht-pending">—</span>') . '</td>';
            }
            echo '</tr>';
        }

        echo '</tbody></table></div>';
        return ob_get_clean();
    }

    /** The "schedule under revision" banner, or '' while it is off. */
    private function revision_banner(array $tournament): string {
        if (empty($tournament['revision_active'])) return '';
        return '<div class="ht-revision-banner" role="status">'
             . '<strong>Der Spielplan wird gerade überarbeitet.</strong> '
             . esc_html(HT_Database::revision_note($tournament))
             . '</div>';
    }

    /**
     * Opening <tr> of a schedule row.
     *
     * While the schedule is being revised, open matches are flagged; played
     * ones are not – their time can no longer change, and marking them too
     * would dilute the warning to the point of being ignored.
     */
    private function row_open(array $m, bool $revision): string {
        $done  = $m['status'] === 'finished';
        $class = $done ? 'ht-match-finished' : 'ht-match-scheduled';
        if ($revision && !$done) {
            return '<tr class="' . $class . ' ht-under-revision" title="Termin kann sich noch ändern">';
        }
        return '<tr class="' . $class . '">';
    }

    private function error(string $msg): string {
        return '<p class="ht-error">' . esc_html($msg) . '</p>';
    }

    private function mode_label(string $mode): string {
        return match ($mode) {
            'group'    => 'Gruppenphase',
            'ko'       => 'KO-Runden',
            'group_ko' => 'Gruppenphase + KO',
            default    => $mode,
        };
    }

    /**
     * Orders matches by number. Descending puts the latest games on top, which
     * is what you want on a screen in the hall once the day is under way.
     * Accepts "ab"/"desc" for descending; anything else keeps ascending order.
     */
    private function sort_matches(array $matches, string $direction): array {
        $desc = in_array(strtolower(trim($direction)), ['ab', 'desc', 'absteigend'], true);

        usort($matches, function ($a, $b) use ($desc) {
            $cmp = (int)$a['match_number'] <=> (int)$b['match_number'];
            return $desc ? -$cmp : $cmp;
        });
        return $matches;
    }

    /**
     * Mode and playing time of an age category.
     *
     * The half-time break is only worth printing when it actually happens:
     * a single half, or a break of zero minutes, has none.
     */
    private function ac_meta_line(array $ac): string {
        $halves = (int)($ac['halves'] ?? 2);
        $break  = (int)($ac['break_duration'] ?? 0);

        $line = sprintf(
            'Modus: %s · %d×%d min',
            $this->mode_label($ac['mode']),
            $halves,
            (int)$ac['game_duration']
        );

        if ($halves > 1 && $break > 0) {
            $line .= sprintf(' · %d min Halbzeitpause', $break);
        }
        return $line;
    }

    private function phase_label(string $phase): string {
        return match ($phase) {
            'group'       => 'Gruppenphase',
            'ko'          => 'KO-Runde',
            'quarterfinal'=> 'Viertelfinale',
            'semifinal'   => 'Halbfinale',
            'final'       => 'Finale',
            '3rd_place'   => 'Spiel um Platz 3',
            '5th_place'   => 'Spiel um Platz 5',
            '7th_place'   => 'Spiel um Platz 7',
            default       => $phase,
        };
    }
}
