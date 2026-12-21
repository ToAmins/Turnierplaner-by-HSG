<?php
defined('ABSPATH') || exit;

class HT_Admin {

    public function __construct() {
        add_action('admin_menu',            [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        // AJAX
        add_action('wp_ajax_ht_save_result',        [$this, 'ajax_save_result']);
        add_action('wp_ajax_ht_save_match_inline',  [$this, 'ajax_save_match_inline']);
        add_action('wp_ajax_ht_generate_schedule',  [$this, 'ajax_generate_schedule']);
        add_action('wp_ajax_ht_plan_tournament',    [$this, 'ajax_plan_tournament']);
        add_action('wp_ajax_ht_replan_age_category', [$this, 'ajax_replan_age_category']);
        add_action('wp_ajax_ht_reset_result',       [$this, 'ajax_reset_result']);
        add_action('wp_ajax_ht_assign_referees',    [$this, 'ajax_assign_referees']);

        // Form actions
        add_action('admin_post_ht_save_tournament',     [$this, 'handle_save_tournament']);
        add_action('admin_post_ht_delete_tournament',   [$this, 'handle_delete_tournament']);
        add_action('admin_post_ht_save_age_category',   [$this, 'handle_save_age_category']);
        add_action('admin_post_ht_delete_age_category', [$this, 'handle_delete_age_category']);
        add_action('admin_post_ht_save_venue',          [$this, 'handle_save_venue']);
        add_action('admin_post_ht_delete_venue',        [$this, 'handle_delete_venue']);
        add_action('admin_post_ht_save_team',           [$this, 'handle_save_team']);
        add_action('admin_post_ht_delete_team',         [$this, 'handle_delete_team']);
        add_action('admin_post_ht_save_group',          [$this, 'handle_save_group']);
        add_action('admin_post_ht_delete_group',        [$this, 'handle_delete_group']);
        add_action('admin_post_ht_save_group_teams',    [$this, 'handle_save_group_teams']);
        add_action('admin_post_ht_save_match',              [$this, 'handle_save_match']);
        add_action('admin_post_ht_delete_match',            [$this, 'handle_delete_match']);
        add_action('admin_post_ht_delete_matches_by_ac',    [$this, 'handle_delete_matches_by_ac']);
        add_action('admin_post_ht_dismiss_plan_report',     [$this, 'handle_dismiss_plan_report']);
        add_action('admin_post_ht_reset_results_by_ac',     [$this, 'handle_reset_results_by_ac']);
        add_action('admin_post_ht_create_token',            [$this, 'handle_create_token']);
        add_action('admin_post_ht_regen_token',             [$this, 'handle_regen_token']);
        add_action('admin_post_ht_set_pin',                 [$this, 'handle_set_pin']);
        add_action('admin_post_ht_toggle_token',            [$this, 'handle_toggle_token']);
        add_action('admin_post_ht_delete_token',            [$this, 'handle_delete_token']);
        add_action('admin_post_ht_save_service_page',       [$this, 'handle_save_service_page']);
        add_action('admin_post_ht_save_referee',            [$this, 'handle_save_referee']);
        add_action('admin_post_ht_delete_referee',          [$this, 'handle_delete_referee']);
        add_action('admin_post_ht_clear_referees',          [$this, 'handle_clear_referees']);
        add_action('admin_post_ht_dismiss_referee_report',  [$this, 'handle_dismiss_referee_report']);
        add_action('admin_post_ht_export_tournament',       [$this, 'handle_export_tournament']);
        add_action('admin_post_ht_import_tournament',       [$this, 'handle_import_tournament']);
        add_action('admin_post_ht_set_revision',            [$this, 'handle_set_revision']);
    }

    // -------------------------------------------------------------------------
    // Menu
    // -------------------------------------------------------------------------

    public function register_menu(): void {
        add_menu_page(
            __('Turnierplaner', 'handball-turnierplaner'),
            __('Turnierplaner', 'handball-turnierplaner'),
            'manage_options',
            'ht-tournaments',
            [$this, 'page_tournaments'],
            'dashicons-groups',
            30
        );
        add_submenu_page('ht-tournaments', __('Turniere', 'handball-turnierplaner'),     __('Turniere', 'handball-turnierplaner'),     'manage_options', 'ht-tournaments',     [$this, 'page_tournaments']);
        add_submenu_page('ht-tournaments', __('Neu erstellen', 'handball-turnierplaner'), __('Neu erstellen', 'handball-turnierplaner'), 'manage_options', 'ht-tournament-new', [$this, 'page_tournament_edit']);
    }

    public function enqueue_assets(string $hook): void {
        if (strpos($hook, 'ht-') === false) return;

        wp_enqueue_style('ht-admin', HT_PLUGIN_URL . 'admin/css/ht-admin.css', [], HT_VERSION);
        wp_enqueue_script('ht-admin', HT_PLUGIN_URL . 'admin/js/ht-admin.js', ['jquery'], HT_VERSION, true);

        $tid      = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $teams    = [];
        $venues   = [];
        $referees = [];
        $groups_js = [];
        if ($tid) {
            wp_enqueue_media(); // for logo uploader

            // The inline editor offers a group only within the row's category.
            foreach (HT_Database::get_groups($tid) as $g) {
                $groups_js[] = ['id' => (int)$g['id'], 'name' => $g['name'], 'ac_id' => (int)$g['age_category_id']];
            }
            $raw_teams  = HT_Database::get_teams($tid);
            $raw_venues = HT_Database::get_venues($tid);
            $teams  = array_map(fn($t) => ['id' => (int)$t['id'], 'name' => $t['name'], 'ac_id' => (int)$t['age_category_id']], $raw_teams);
            $venues = array_map(fn($v) => ['id' => (int)$v['id'], 'name' => $v['name']], $raw_venues);

            // The inline editor offers only referees cleared for the row's category.
            $short   = HT_Referees::short_names($tid);
            $ref_acs = HT_Database::get_referee_age_category_map($tid);
            foreach (HT_Database::get_referees($tid) as $r) {
                $rid = (int)$r['id'];
                $referees[] = [
                    'id'   => $rid,
                    'name' => $short[$rid] ?? $r['name'],
                    'acs'  => array_values($ref_acs[$rid] ?? []),
                ];
            }
        }

        wp_localize_script('ht-admin', 'htAdmin', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('ht_admin_nonce'),
            'teams'   => $teams,
            'venues'  => $venues,
            'referees'=> $referees,
            'groups'  => $groups_js,
            'i18n'    => [
                'selectTeam'  => __('– Team wählen –', 'handball-turnierplaner'),
                'selectVenue' => __('– Halle –', 'handball-turnierplaner'),
                'selectRef'   => __('– Schiri –', 'handball-turnierplaner'),
                'saved'       => __('Gespeichert', 'handball-turnierplaner'),
                'error'       => __('Fehler', 'handball-turnierplaner'),
                'cancel'      => __('Abbrechen', 'handball-turnierplaner'),
                'logoSelect'  => __('Logo auswählen', 'handball-turnierplaner'),
                'logoUse'     => __('Dieses Logo verwenden', 'handball-turnierplaner'),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Pages
    // -------------------------------------------------------------------------

    public function page_tournaments(): void {
        $tournaments = HT_Database::get_tournaments();
        include HT_PLUGIN_DIR . 'admin/views/tournament-list.php';
    }

    public function page_tournament_edit(): void {
        $id         = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $tournament = $id ? HT_Database::get_tournament($id) : null;
        $tab        = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'basic';

        $age_categories  = [];
        $venues          = [];
        $teams           = [];
        $groups          = [];
        $matches         = [];
        $referees        = [];
        $referee_acs     = [];
        $referee_avail   = [];
        $tournament_days = [];

        if ($id) {
            $age_categories  = HT_Database::get_age_categories($id);
            $venues          = HT_Database::get_venues($id);
            $teams           = HT_Database::get_teams($id);
            $groups          = HT_Database::get_groups($id);
            $matches         = HT_Database::get_matches($id);
            $referees        = HT_Database::get_referees($id);
            $referee_acs     = HT_Database::get_referee_age_category_map($id);
            $referee_avail   = HT_Database::get_referee_availability_map($id);
            $tournament_days = self::tournament_days($tournament);
        }

        include HT_PLUGIN_DIR . 'admin/views/tournament-edit.php';
    }

    // -------------------------------------------------------------------------
    // AJAX – Result saving
    // -------------------------------------------------------------------------

    public function ajax_save_result(): void {
        check_ajax_referer('ht_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

        $match_id   = (int)($_POST['match_id'] ?? 0);
        $home_score = $_POST['home_score'] ?? '';
        $away_score = $_POST['away_score'] ?? '';

        if (!$match_id) wp_send_json_error('Invalid match');
        $match = HT_Database::get_match($match_id);
        if (!$match) wp_send_json_error('Match not found');

        HT_Database::save_match(array_merge($match, [
            'home_score' => $home_score,
            'away_score' => $away_score,
        ]));

        HT_Database::advance_ko_winner($match_id);

        wp_send_json_success(['message' => __('Ergebnis gespeichert', 'handball-turnierplaner')]);
    }

    /** Puts a single match back to "not played". */
    public function ajax_reset_result(): void {
        check_ajax_referer('ht_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

        $match_id = (int)($_POST['match_id'] ?? 0);
        if (!$match_id) wp_send_json_error('Invalid match');
        if (!HT_Database::get_match($match_id)) wp_send_json_error('Match not found');

        HT_Database::reset_match_result($match_id);
        wp_send_json_success(['message' => __('Ergebnis zurückgesetzt', 'handball-turnierplaner')]);
    }

    // -------------------------------------------------------------------------
    // AJAX – Inline match editing (schedule tab)
    // -------------------------------------------------------------------------

    public function ajax_save_match_inline(): void {
        check_ajax_referer('ht_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

        $match_id = (int)($_POST['match_id'] ?? 0);
        $cascade  = !empty($_POST['cascade']);

        $match = HT_Database::get_match($match_id);
        if (!$match) wp_send_json_error('Match not found');

        $old_date = $match['scheduled_date'] ?? '';
        $old_time = $match['scheduled_time'] ? substr($match['scheduled_time'], 0, 5) : '';
        $new_date = sanitize_text_field($_POST['scheduled_date'] ?? '');
        $new_time = sanitize_text_field($_POST['scheduled_time'] ?? '');

        $updated = array_merge($match, [
            'home_team_id'  => !empty($_POST['home_team_id']) ? (int)$_POST['home_team_id'] : null,
            'away_team_id'  => !empty($_POST['away_team_id']) ? (int)$_POST['away_team_id'] : null,
            'venue_id'      => !empty($_POST['venue_id'])     ? (int)$_POST['venue_id']     : null,
            'scheduled_date'=> $new_date,
            'scheduled_time'=> $new_time,
            'match_label'   => sanitize_text_field($_POST['match_label'] ?? ($match['match_label'] ?? '')),
            'referee_1_id'  => !empty($_POST['referee_1_id']) ? (int)$_POST['referee_1_id'] : null,
            'referee_2_id'  => !empty($_POST['referee_2_id']) ? (int)$_POST['referee_2_id'] : null,
        ]);

        // A group can only be set on group-phase matches – a final belongs to
        // none. It is checked only when group or teams actually change, so a
        // plain time shift during the tournament is never blocked by it.
        $group_changed = false;
        if (!empty($_POST['group_edit']) && ($match['phase'] ?? 'group') === 'group') {
            $new_gid = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
            $group_changed = (int)$new_gid !== (int)($match['group_id'] ?? 0);
            $updated['group_id'] = $new_gid;
        }
        $teams_changed = (int)$updated['home_team_id'] !== (int)($match['home_team_id'] ?? 0)
                      || (int)$updated['away_team_id'] !== (int)($match['away_team_id'] ?? 0);

        if (!empty($updated['group_id']) && ($group_changed || $teams_changed)) {
            $problem = HT_Database::group_mismatch(
                (int)$updated['group_id'], (int)$match['tournament_id'], (int)$match['age_category_id'],
                (int)$updated['home_team_id'], (int)$updated['away_team_id']
            );
            if ($problem !== '') wp_send_json_error($problem);
        }

        HT_Database::save_match($updated);

        // Moving a played match into or out of a group changes that table –
        // and with it whoever the finals are waiting for.
        if ($group_changed) HT_Database::advance_group_positions((int)$match['age_category_id']);

        if ($cascade && $old_date && $old_time && $new_date && $new_time) {
            $old_ts = strtotime("$old_date $old_time");
            $new_ts = strtotime("$new_date $new_time");
            $delta  = (int)(($new_ts - $old_ts) / 60);
            if ($delta !== 0) {
                HT_Database::cascade_time_update(
                    $match_id,
                    (int)$match['age_category_id'],
                    $old_date, $old_time,
                    $delta
                );
            }
        }

        // Check for collisions after saving and include count in response
        $collision_ids = HT_Database::get_collision_ids((int)$match['tournament_id']);
        wp_send_json_success([
            'message'       => __('Gespeichert', 'handball-turnierplaner'),
            'collision_ids' => $collision_ids,
        ]);
    }

    // -------------------------------------------------------------------------
    // AJAX – Schedule generation
    // -------------------------------------------------------------------------

    public function ajax_generate_schedule(): void {
        check_ajax_referer('ht_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

        $group_id   = (int)($_POST['group_id'] ?? 0);
        $date       = sanitize_text_field($_POST['date'] ?? '');
        $start_time = sanitize_text_field($_POST['start_time'] ?? '09:00');
        $venue_id   = (int)($_POST['venue_id'] ?? 0);

        $group = HT_Database::get_group($group_id);
        if (!$group) wp_send_json_error('Gruppe nicht gefunden');

        $ac = HT_Database::get_age_category((int)$group['age_category_id']);

        if ($ac && $ac['mode'] === 'ko') {
            $count = HT_Database::generate_ko_bracket($group_id, $date, $start_time, $venue_id);
        } else {
            $count = HT_Database::generate_group_schedule($group_id, $date, $start_time, $venue_id);
        }

        wp_send_json_success([
            'count'   => $count,
            'message' => sprintf(_n('%d Spiel erstellt', '%d Spiele erstellt', $count, 'handball-turnierplaner'), $count),
        ]);
    }

    // -------------------------------------------------------------------------
    // AJAX – Tournament-wide planning (all age categories and halls at once)
    // -------------------------------------------------------------------------

    public function ajax_plan_tournament(): void {
        check_ajax_referer('ht_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

        $tid = (int)($_POST['tournament_id'] ?? 0);
        if (!$tid) wp_send_json_error('Kein Turnier angegeben');

        $result = HT_Scheduler::generate_tournament($tid, [
            // Unchecked means "wipe everything", which also discards results –
            // the UI asks for confirmation before sending that.
            'keep_results' => !empty($_POST['keep_results']),
        ]);

        $collisions = HT_Database::get_collisions($tid);

        // Keep the report so it survives the page reload that follows.
        update_option('ht_last_plan_report_' . $tid, [
            'time'       => current_time('mysql'),
            'placed'     => $result['placed'],
            'unplaced'   => count($result['unplaced']),
            'warnings'   => $result['warnings'],
        ], false);

        wp_send_json_success([
            'placed'     => $result['placed'],
            'unplaced'   => count($result['unplaced']),
            'warnings'   => $result['warnings'],
            'collisions' => count($collisions['all']),
            'message'    => sprintf(
                _n('%d Spiel geplant', '%d Spiele geplant', $result['placed'], 'handball-turnierplaner'),
                $result['placed']
            ),
        ]);
    }

    // -------------------------------------------------------------------------
    // AJAX – Referee assignment
    // -------------------------------------------------------------------------

    public function ajax_assign_referees(): void {
        check_ajax_referer('ht_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

        $tid = (int)($_POST['tournament_id'] ?? 0);
        if (!$tid) wp_send_json_error('Kein Turnier angegeben');

        $result = HT_Referees::auto_assign($tid, [
            'keep_existing' => !empty($_POST['keep_existing']),
        ]);

        // Survives the reload that follows, like the schedule report.
        update_option('ht_last_referee_report_' . $tid, [
            'time'       => current_time('mysql'),
            'assigned'   => $result['assigned'],
            'unassigned' => $result['unassigned'],
            'warnings'   => $result['warnings'],
            'notes'      => $result['notes'],
        ], false);

        wp_send_json_success(array_merge($result, [
            'message' => sprintf(
                _n('%d Spiel besetzt', '%d Spiele besetzt', $result['assigned'], 'handball-turnierplaner'),
                $result['assigned']
            ),
        ]));
    }

    /**
     * Re-plans one age category, leaving every other match untouched.
     *
     * Shares the report slot with the full planner: the schedule tab shows one
     * "last run" box, and which of the two buttons filled it does not matter.
     */
    public function ajax_replan_age_category(): void {
        check_ajax_referer('ht_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

        $tid   = (int)($_POST['tournament_id'] ?? 0);
        $ac_id = (int)($_POST['age_category_id'] ?? 0);
        if (!$tid || !$ac_id) wp_send_json_error('Keine Altersklasse angegeben');

        $result = HT_Scheduler::generate_age_category($tid, $ac_id, [
            'keep_results' => !empty($_POST['keep_results']),
        ]);

        $collisions = HT_Database::get_collisions($tid);

        update_option('ht_last_plan_report_' . $tid, [
            'time'     => current_time('mysql'),
            'placed'   => $result['placed'],
            'unplaced' => count($result['unplaced']),
            'warnings' => $result['warnings'],
        ], false);

        wp_send_json_success([
            'placed'     => $result['placed'],
            'unplaced'   => count($result['unplaced']),
            'warnings'   => $result['warnings'],
            'collisions' => count($collisions['all']),
            'message'    => sprintf(
                _n('%d Spiel neu geplant', '%d Spiele neu geplant', $result['placed'], 'handball-turnierplaner'),
                $result['placed']
            ),
        ]);
    }

    // -------------------------------------------------------------------------
    // Form Handlers – Sicherung
    // -------------------------------------------------------------------------

    /** Streams the tournament as a JSON download. */
    public function handle_export_tournament(): void {
        $this->check_nonce('ht_export_tournament');

        $data = HT_Backup::export((int)($_POST['tournament_id'] ?? 0));
        if (!$data) wp_die(__('Turnier nicht gefunden.', 'handball-turnierplaner'));

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . HT_Backup::filename($data) . '"');
        echo wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Reads an uploaded backup and writes it back as a new tournament. */
    public function handle_import_tournament(): void {
        $this->check_nonce('ht_import_tournament');

        $back = admin_url('admin.php?page=ht-tournaments');
        $fail = function (string $msg) use ($back): void {
            $this->flash('error', 'Einspielen fehlgeschlagen. ' . $msg);
            wp_redirect($back);
            exit;
        };

        $file = $_FILES['backup'] ?? null;
        $code = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($code !== UPLOAD_ERR_OK) {
            // A file over the server limit arrives as an error, not as a small
            // file – saying "keine Datei" there would send the wrong search.
            $fail(match ($code) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
                    'Die Datei ist größer, als der Server erlaubt (' . ini_get('upload_max_filesize') . ').',
                UPLOAD_ERR_PARTIAL   => 'Der Upload wurde abgebrochen. Bitte erneut versuchen.',
                UPLOAD_ERR_NO_FILE   => 'Es wurde keine Datei ausgewählt.',
                default              => 'Der Upload ist fehlgeschlagen (Code ' . $code . ').',
            });
        }
        // The only trustworthy proof that this really is an upload of this request.
        if (!is_uploaded_file($file['tmp_name'])) {
            $fail('Die Datei konnte nicht gelesen werden.');
        }
        if ((int)$file['size'] > 25 * 1024 * 1024) {
            $fail('Die Datei ist größer als 25 MB und wurde abgelehnt.');
        }

        $raw  = file_get_contents($file['tmp_name']);
        $data = $raw ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            $fail('Die Datei ist keine gültige Turnier-Sicherung (kein lesbares JSON).');
        }

        $result = HT_Backup::import($data, sanitize_text_field($_POST['new_name'] ?? ''));
        if (!empty($result['error'])) {
            $fail($result['error']);
        }

        wp_redirect(admin_url(sprintf(
            'admin.php?page=ht-tournament-new&id=%d&tab=basic&imported=%d',
            $result['tournament_id'], (int)$result['skipped']
        )));
        exit;
    }

    // -------------------------------------------------------------------------
    // Form Handlers – Referees
    // -------------------------------------------------------------------------

    public function handle_save_referee(): void {
        $this->check_nonce('ht_save_referee');
        $tid = (int)$_POST['tournament_id'];

        $rid = HT_Database::save_referee($_POST);

        HT_Database::set_referee_age_categories($rid, (array)($_POST['age_category_ids'] ?? []));
        HT_Database::set_referee_partner($rid, (int)($_POST['partner_id'] ?? 0));

        // One row per ticked day; an unticked day simply has none, which is what
        // "not available that day" means to the assignment.
        $rows = [];
        foreach ((array)($_POST['avail_day'] ?? []) as $date => $_on) {
            $date = sanitize_text_field((string)$date);
            $rows[] = [
                'date' => $date,
                'from' => sanitize_text_field($_POST['avail_from'][$date] ?? ''),
                'to'   => sanitize_text_field($_POST['avail_to'][$date]   ?? ''),
            ];
        }

        // An empty list is the legacy "no entry = available throughout" fallback,
        // so unticking every day would mean the exact opposite of what it looks
        // like. Keep the previous windows and say so rather than invert them.
        $days = self::tournament_days(HT_Database::get_tournament($tid));
        if (empty($rows) && !empty($days)) {
            $this->redirect('ht-tournament-new', $tid, 'referees', 'noavail=1');
        }

        HT_Database::set_referee_availability($rid, $rows);

        $this->redirect('ht-tournament-new', $tid, 'referees');
    }

    public function handle_delete_referee(): void {
        $this->check_nonce('ht_delete_referee');
        HT_Database::delete_referee((int)$_POST['id']);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'referees', 'deleted=1');
    }

    public function handle_clear_referees(): void {
        $this->check_nonce('ht_clear_referees');
        $tid = (int)$_POST['tournament_id'];
        HT_Database::clear_match_referees($tid);
        delete_option('ht_last_referee_report_' . $tid);
        $this->redirect('ht-tournament-new', $tid, 'referees', 'deleted=1');
    }

    public function handle_dismiss_referee_report(): void {
        $this->check_nonce('ht_dismiss_referee_report');
        $tid = (int)$_POST['tournament_id'];
        delete_option('ht_last_referee_report_' . $tid);
        $this->redirect('ht-tournament-new', $tid, 'referees', 'dismissed=1');
    }

    // -------------------------------------------------------------------------
    // Form Handlers
    // -------------------------------------------------------------------------

    /** Every calendar day of the tournament, for the availability editor. */
    public static function tournament_days(?array $tournament): array {
        if (!$tournament || empty($tournament['date_start'])) return [];
        $start = $tournament['date_start'];
        $end   = $tournament['date_end'] ?: $start;
        if ($end < $start) $end = $start;

        $days = [];
        for ($d = $start; $d <= $end && count($days) < 31; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            $days[] = $d;
        }
        return $days;
    }

    private function check_nonce(string $action): void {
        if (!check_admin_referer($action) || !current_user_can('manage_options')) {
            wp_die(__('Sicherheitsüberprüfung fehlgeschlagen.', 'handball-turnierplaner'));
        }
    }

    private function redirect(string $page, int $tid, string $tab = 'basic', string $extra = 'saved=1'): void {
        $url = admin_url("admin.php?page=$page&id=$tid&tab=$tab&$extra");
        wp_redirect($url);
        exit;
    }

    public function handle_save_tournament(): void {
        $this->check_nonce('ht_save_tournament');
        $id = HT_Database::save_tournament($_POST);
        $this->redirect('ht-tournament-new', $id);
    }

    public function handle_delete_tournament(): void {
        $this->check_nonce('ht_delete_tournament');
        HT_Database::delete_tournament((int)$_POST['id']);
        wp_redirect(admin_url('admin.php?page=ht-tournaments&deleted=1'));
        exit;
    }

    public function handle_save_age_category(): void {
        $this->check_nonce('ht_save_age_category');
        $tid   = (int)$_POST['tournament_id'];
        $ac_id = HT_Database::save_age_category($_POST);

        // Auto-create default group if this is a new age category with no groups yet
        if (empty($_POST['id'])) {
            $existing = HT_Database::get_groups_by_age_category($ac_id);
            if (empty($existing)) {
                HT_Database::save_group([
                    'tournament_id'   => $tid,
                    'age_category_id' => $ac_id,
                    'name'            => 'Gruppe A',
                    'phase'           => 'group',
                    'sort_order'      => 0,
                ]);
            }
        }

        $this->redirect('ht-tournament-new', $tid, 'age_categories');
    }

    public function handle_delete_age_category(): void {
        $this->check_nonce('ht_delete_age_category');
        HT_Database::delete_age_category((int)$_POST['id']);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'age_categories', 'deleted=1');
    }

    public function handle_save_venue(): void {
        $this->check_nonce('ht_save_venue');
        HT_Database::save_venue($_POST);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'venues');
    }

    public function handle_delete_venue(): void {
        $this->check_nonce('ht_delete_venue');
        HT_Database::delete_venue((int)$_POST['id']);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'venues', 'deleted=1');
    }

    public function handle_save_team(): void {
        $this->check_nonce('ht_save_team');
        HT_Database::save_team($_POST);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'teams');
    }

    public function handle_delete_team(): void {
        $this->check_nonce('ht_delete_team');
        HT_Database::delete_team((int)$_POST['id']);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'teams', 'deleted=1');
    }

    public function handle_save_group(): void {
        $this->check_nonce('ht_save_group');
        HT_Database::save_group($_POST);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'groups');
    }

    public function handle_delete_group(): void {
        $this->check_nonce('ht_delete_group');
        HT_Database::delete_group((int)$_POST['id']);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'groups', 'deleted=1');
    }

    public function handle_save_group_teams(): void {
        $this->check_nonce('ht_save_group_teams');
        $team_ids = array_map('intval', (array)($_POST['team_ids'] ?? []));
        HT_Database::set_group_teams((int)$_POST['group_id'], $team_ids);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'groups');
    }

    /**
     * Adds a match by hand – typically during a running tournament.
     *
     * With a group it counts in that group's table, which only works when both
     * teams belong to the group; otherwise it is refused with the reason rather
     * than saved as a match that silently does not count. The number is the
     * next free one: renumbering mid-tournament would invalidate every sheet
     * already printed.
     */
    public function handle_save_match(): void {
        $this->check_nonce('ht_save_match');

        $tid   = (int)$_POST['tournament_id'];
        $ac_id = (int)($_POST['age_category_id'] ?? 0);
        $gid   = (int)($_POST['group_id'] ?? 0);
        $home  = (int)($_POST['home_team_id'] ?? 0);
        $away  = (int)($_POST['away_team_id'] ?? 0);

        if ($gid) {
            $problem = HT_Database::group_mismatch($gid, $tid, $ac_id, $home, $away);
            if ($problem !== '') {
                $this->flash('error', 'Spiel nicht angelegt: ' . $problem);
                $this->redirect('ht-tournament-new', $tid, 'schedule', 'manual=0#ht-manual-form');
            }
        }

        $data = wp_unslash($_POST);
        $data['phase']        = 'group';
        $data['group_id']     = $gid ?: null;
        $data['is_manual']    = 1;
        $data['match_number'] = HT_Database::next_match_number($tid);
        $mid = HT_Database::save_match($data);

        $this->flash('success', sprintf(
            'Spiel Nr. %d angelegt%s.',
            (int)$data['match_number'],
            $gid ? ' – es zählt in der Gruppentabelle' : ' (ohne Gruppe, zählt in keiner Tabelle)'
        ));
        $this->redirect('ht-tournament-new', $tid, 'schedule', 'manual=' . $mid);
    }

    /** Switches the public "schedule under revision" notice. */
    public function handle_set_revision(): void {
        $this->check_nonce('ht_set_revision');

        $tid    = (int)$_POST['tournament_id'];
        $active = !empty($_POST['revision_active']);
        HT_Database::set_revision($tid, $active, (string)wp_unslash($_POST['revision_note'] ?? ''));

        $this->flash('success', $active
            ? 'Überarbeitungs-Hinweis ist eingeschaltet. Das Frontend zeigt ihn über jedem Spielplan.'
            : 'Überarbeitungs-Hinweis beendet – das Frontend zeigt den Spielplan wieder normal.');

        $tab = sanitize_key($_POST['return_tab'] ?? 'schedule') ?: 'schedule';
        $this->redirect('ht-tournament-new', $tid, $tab, 'revision=' . ($active ? 1 : 0));
    }

    /**
     * One-shot admin message for the next page load, per user.
     *
     * Kept in a short-lived transient rather than the URL, so no text ever
     * travels through a link that could be crafted to display something else.
     */
    private function flash(string $type, string $message): void {
        set_transient('ht_flash_' . get_current_user_id(), ['type' => $type, 'message' => $message], 120);
    }

    public function handle_delete_match(): void {
        $this->check_nonce('ht_delete_match');
        HT_Database::delete_match((int)$_POST['id']);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'schedule', 'deleted=1');
    }

    public function handle_dismiss_plan_report(): void {
        $this->check_nonce('ht_dismiss_plan_report');
        $tid = (int)$_POST['tournament_id'];
        delete_option('ht_last_plan_report_' . $tid);
        $this->redirect('ht-tournament-new', $tid, 'schedule', 'dismissed=1');
    }

    // ---- Ergebnisdienst -----------------------------------------------------

    public function handle_create_token(): void {
        $this->check_nonce('ht_create_token');
        $tid = (int)$_POST['tournament_id'];
        $pin = (string)($_POST['pin'] ?? '');

        $problem = HT_Results_Service::pin_problem($pin);
        if ($problem !== '') {
            $this->flash('error', $problem . ' Der Link wurde nicht angelegt.');
            $this->redirect('ht-tournament-new', $tid, 'service', 'pin=short');
        }

        HT_Results_Service::create_token(
            $tid,
            sanitize_text_field($_POST['label'] ?? ''),
            !empty($_POST['venue_id']) ? (int)$_POST['venue_id'] : null,
            $pin
        );
        $this->redirect('ht-tournament-new', $tid, 'service');
    }

    public function handle_set_pin(): void {
        $this->check_nonce('ht_set_pin');
        $tid = (int)$_POST['tournament_id'];

        $problem = HT_Results_Service::set_pin((int)$_POST['id'], (string)($_POST['pin'] ?? ''));
        $this->flash(
            $problem !== '' ? 'error' : 'success',
            $problem !== ''
                ? $problem . ' Die bisherige PIN gilt weiter.'
                : 'PIN geändert. Geräte, die bisher angemeldet waren, fragen sie beim nächsten Aufruf neu ab.'
        );
        $this->redirect('ht-tournament-new', $tid, 'service', 'pin=set');
    }

    public function handle_regen_token(): void {
        $this->check_nonce('ht_regen_token');
        HT_Results_Service::regenerate_token((int)$_POST['id']);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'service');
    }

    public function handle_toggle_token(): void {
        $this->check_nonce('ht_toggle_token');
        global $wpdb;
        $id  = (int)$_POST['id'];
        $now = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT active FROM {$wpdb->prefix}ht_result_tokens WHERE id = %d", $id));
        HT_Results_Service::set_active($id, !$now);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'service');
    }

    public function handle_delete_token(): void {
        $this->check_nonce('ht_delete_token');
        HT_Results_Service::delete_token((int)$_POST['id']);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'service', 'deleted=1');
    }

    public function handle_save_service_page(): void {
        $this->check_nonce('ht_save_service_page');
        update_option('ht_service_page_id', (int)($_POST['service_page_id'] ?? 0), false);
        $this->redirect('ht-tournament-new', (int)$_POST['tournament_id'], 'service');
    }

    public function handle_reset_results_by_ac(): void {
        $this->check_nonce('ht_reset_results_by_ac');
        $tid   = (int)$_POST['tournament_id'];
        $ac_id = (int)$_POST['age_category_id'];
        HT_Database::reset_results_by_ac($tid, $ac_id);
        $this->redirect('ht-tournament-new', $tid, 'results', 'reset=1');
    }

    public function handle_delete_matches_by_ac(): void {
        $this->check_nonce('ht_delete_matches_by_ac');
        $tid   = (int)$_POST['tournament_id'];
        $ac_id = (int)$_POST['age_category_id'];
        HT_Database::delete_matches_by_ac($tid, $ac_id);
        $this->redirect('ht-tournament-new', $tid, 'schedule', 'deleted=1');
    }
}
