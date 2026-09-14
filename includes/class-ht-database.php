<?php
defined('ABSPATH') || exit;

/**
 * Handles database table creation and all CRUD operations.
 */
class HT_Database {

    // -------------------------------------------------------------------------
    // Installation (additive – safe to run on updates)
    // -------------------------------------------------------------------------

    public static function install(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta("CREATE TABLE {$wpdb->prefix}ht_tournaments (
            id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name                  VARCHAR(255) NOT NULL,
            description           TEXT,
            date_start            DATE,
            date_end              DATE,
            time_start            TIME,
            time_end              TIME,
            changeover_duration   INT UNSIGNED NOT NULL DEFAULT 10,
            referee_rest_minutes  INT UNSIGNED NOT NULL DEFAULT 0,
            tiebreak              VARCHAR(20)  NOT NULL DEFAULT 'head_to_head',
            revision_active       TINYINT UNSIGNED NOT NULL DEFAULT 0,
            revision_note         VARCHAR(255) NOT NULL DEFAULT '',
            status                VARCHAR(20)  NOT NULL DEFAULT 'draft',
            created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $charset;");

        dbDelta("CREATE TABLE {$wpdb->prefix}ht_age_categories (
            id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id     INT UNSIGNED NOT NULL,
            name              VARCHAR(100) NOT NULL,
            mode              VARCHAR(20)  NOT NULL DEFAULT 'group',
            halves            TINYINT      NOT NULL DEFAULT 2,
            game_duration     INT UNSIGNED NOT NULL DEFAULT 20,
            break_duration    INT UNSIGNED NOT NULL DEFAULT 5,
            sort_order        INT UNSIGNED NOT NULL DEFAULT 0,
            has_third_place   TINYINT UNSIGNED NOT NULL DEFAULT 0,
            referee_count     TINYINT UNSIGNED NOT NULL DEFAULT 0,
            min_rest_minutes  INT UNSIGNED NOT NULL DEFAULT 0,
            rest_target_minutes INT UNSIGNED NOT NULL DEFAULT 0,
            window_start      TIME,
            window_end        TIME,
            play_date         DATE,
            sync_start        TINYINT UNSIGNED NOT NULL DEFAULT 0,
            ko_format         VARCHAR(20) NOT NULL DEFAULT 'cross',
            sync_finals       TINYINT UNSIGNED NOT NULL DEFAULT 0,
            has_fifth_place   TINYINT UNSIGNED NOT NULL DEFAULT 0,
            has_seventh_place TINYINT UNSIGNED NOT NULL DEFAULT 0,
            changeover_duration INT UNSIGNED NULL DEFAULT NULL
        ) $charset;");

        dbDelta("CREATE TABLE {$wpdb->prefix}ht_venues (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id INT UNSIGNED NOT NULL,
            name          VARCHAR(255) NOT NULL,
            address       TEXT,
            time_start    TIME,
            time_end      TIME,
            sort_order    INT UNSIGNED NOT NULL DEFAULT 0
        ) $charset;");

        // Which halls an age category may use. No rows = all halls allowed.
        dbDelta("CREATE TABLE {$wpdb->prefix}ht_age_category_venues (
            id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            age_category_id INT UNSIGNED NOT NULL,
            venue_id        INT UNSIGNED NOT NULL
        ) $charset;");

        // Hall overrides for individual phases – the final belongs in the big
        // hall, the third-place match in the smaller one. No rows for a phase
        // means it falls back to the age category's own hall list.
        dbDelta("CREATE TABLE {$wpdb->prefix}ht_age_category_phase_venues (
            id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            age_category_id INT UNSIGNED NOT NULL,
            phase_key       VARCHAR(20) NOT NULL,
            venue_id        INT UNSIGNED NOT NULL
        ) $charset;");

        dbDelta("CREATE TABLE {$wpdb->prefix}ht_teams (
            id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id    INT UNSIGNED NOT NULL,
            age_category_id  INT UNSIGNED NOT NULL,
            name             VARCHAR(255) NOT NULL,
            short_name       VARCHAR(20)  NOT NULL DEFAULT '',
            logo_id          BIGINT UNSIGNED NULL
        ) $charset;");

        dbDelta("CREATE TABLE {$wpdb->prefix}ht_groups (
            id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id    INT UNSIGNED NOT NULL,
            age_category_id  INT UNSIGNED NOT NULL,
            name             VARCHAR(100) NOT NULL,
            phase            VARCHAR(20)  NOT NULL DEFAULT 'group',
            sort_order       INT UNSIGNED NOT NULL DEFAULT 0
        ) $charset;");

        dbDelta("CREATE TABLE {$wpdb->prefix}ht_group_teams (
            id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            group_id INT UNSIGNED NOT NULL,
            team_id  INT UNSIGNED NOT NULL
        ) $charset;");

        dbDelta("CREATE TABLE {$wpdb->prefix}ht_matches (
            id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id     INT UNSIGNED NOT NULL,
            age_category_id   INT UNSIGNED NOT NULL,
            group_id          INT UNSIGNED,
            phase             VARCHAR(20)  NOT NULL DEFAULT 'group',
            round             INT UNSIGNED NOT NULL DEFAULT 1,
            match_number      INT UNSIGNED NOT NULL DEFAULT 0,
            match_label       VARCHAR(100) NOT NULL DEFAULT '',
            home_team_id      INT UNSIGNED,
            away_team_id      INT UNSIGNED,
            home_placeholder  VARCHAR(100),
            away_placeholder  VARCHAR(100),
            home_source       VARCHAR(50) NOT NULL DEFAULT '',
            away_source       VARCHAR(50) NOT NULL DEFAULT '',
            venue_id          INT UNSIGNED,
            scheduled_date    DATE,
            scheduled_time    TIME,
            home_score        INT,
            away_score        INT,
            referee_1_id      INT UNSIGNED,
            referee_2_id      INT UNSIGNED,
            status            VARCHAR(20) NOT NULL DEFAULT 'scheduled',
            is_manual         TINYINT UNSIGNED NOT NULL DEFAULT 0,
            notes             TEXT
        ) $charset;");

        // ---- Referees -------------------------------------------------------
        // A crew is the fixed officiating pair. Two referees sharing a crew_id
        // are permanent partners; a crew with one member is a solo referee.
        dbDelta("CREATE TABLE {$wpdb->prefix}ht_referee_crews (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id INT UNSIGNED NOT NULL,
            name          VARCHAR(150) NOT NULL,
            sort_order    INT UNSIGNED NOT NULL DEFAULT 0
        ) $charset;");

        dbDelta("CREATE TABLE {$wpdb->prefix}ht_referees (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id INT UNSIGNED NOT NULL,
            crew_id       INT UNSIGNED,
            name          VARCHAR(150) NOT NULL,
            first_name    VARCHAR(100) NOT NULL DEFAULT '',
            last_name     VARCHAR(100) NOT NULL DEFAULT '',
            club          VARCHAR(150) NOT NULL DEFAULT '',
            note          TEXT
        ) $charset;");

        // Which age categories a referee may officiate.
        dbDelta("CREATE TABLE {$wpdb->prefix}ht_referee_age_categories (
            id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            referee_id      INT UNSIGNED NOT NULL,
            age_category_id INT UNSIGNED NOT NULL
        ) $charset;");

        // Availability per day. No rows for a referee = available all day.
        dbDelta("CREATE TABLE {$wpdb->prefix}ht_referee_availability (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            referee_id INT UNSIGNED NOT NULL,
            avail_date DATE,
            time_from  TIME,
            time_to    TIME
        ) $charset;");

        // ---- Results service ------------------------------------------------
        // One token per hall (or one covering all halls). Knows nothing but how
        // to write scores, so a leaked link cannot damage anything else.
        dbDelta("CREATE TABLE {$wpdb->prefix}ht_result_tokens (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id INT UNSIGNED NOT NULL,
            token         VARCHAR(64)  NOT NULL,
            label         VARCHAR(150) NOT NULL DEFAULT '',
            venue_id      INT UNSIGNED NULL,
            pin           VARCHAR(20)  NOT NULL DEFAULT '',
            active        TINYINT UNSIGNED NOT NULL DEFAULT 1,
            created_at    DATETIME NULL,
            last_used_at  DATETIME NULL,
            KEY token (token)
        ) $charset;");

        // Audit trail: which token entered which score when. No IP is stored –
        // the token already says which scorer's table it came from.
        dbDelta("CREATE TABLE {$wpdb->prefix}ht_result_log (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tournament_id INT UNSIGNED NOT NULL,
            token_id      INT UNSIGNED NOT NULL,
            match_id      INT UNSIGNED NOT NULL,
            home_score    INT,
            away_score    INT,
            entered_at    DATETIME NULL,
            KEY tournament_id (tournament_id)
        ) $charset;");

        // Before 1.15.0 a hand-made match was recognisable only by having no
        // group while sitting in the group phase. Since it may now be given a
        // group, it needs its own flag – set it once for the existing ones.
        $wpdb->query("UPDATE {$wpdb->prefix}ht_matches
                      SET is_manual = 1
                      WHERE group_id IS NULL AND phase = 'group' AND is_manual = 0");

        update_option('ht_db_version', HT_VERSION);
    }

    // -------------------------------------------------------------------------
    // Tournaments
    // -------------------------------------------------------------------------

    public static function get_tournaments(): array {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}ht_tournaments ORDER BY date_start DESC, id DESC",
            ARRAY_A
        ) ?: [];
    }

    public static function get_tournament(int $id): ?array {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_tournaments WHERE id = %d", $id
        ), ARRAY_A) ?: null;
    }

    public static function save_tournament(array $data): int {
        global $wpdb;
        $fields = [
            'name'                => sanitize_text_field($data['name'] ?? ''),
            'description'         => sanitize_textarea_field($data['description'] ?? ''),
            'date_start'          => sanitize_text_field($data['date_start'] ?? ''),
            'date_end'            => sanitize_text_field($data['date_end'] ?? ''),
            'time_start'          => sanitize_text_field($data['time_start'] ?? ''),
            'time_end'            => sanitize_text_field($data['time_end'] ?? ''),
            'changeover_duration'  => (int)($data['changeover_duration'] ?? 10),
            'referee_rest_minutes' => (int)($data['referee_rest_minutes'] ?? 0),
            'tiebreak'             => HT_Standings::normalise($data['tiebreak'] ?? null),
            'status'               => sanitize_key($data['status'] ?? 'draft'),
        ];
        if (!empty($data['id'])) {
            $wpdb->update("{$wpdb->prefix}ht_tournaments", $fields, ['id' => (int)$data['id']]);
            return (int)$data['id'];
        }
        $wpdb->insert("{$wpdb->prefix}ht_tournaments", $fields);
        return (int)$wpdb->insert_id;
    }

    public static function delete_tournament(int $id): void {
        global $wpdb;
        foreach (self::get_age_categories($id) as $ac) {
            self::delete_age_category((int)$ac['id']);
        }
        foreach (self::get_venues($id) as $v) {
            $wpdb->delete("{$wpdb->prefix}ht_venues", ['id' => (int)$v['id']]);
        }
        foreach (self::get_referees($id) as $r) {
            self::delete_referee((int)$r['id']);
        }
        $wpdb->delete("{$wpdb->prefix}ht_referee_crews", ['tournament_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_tournaments", ['id' => $id]);
    }

    // -------------------------------------------------------------------------
    // Age Categories
    // -------------------------------------------------------------------------

    public static function get_age_categories(int $tournament_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_age_categories WHERE tournament_id = %d ORDER BY sort_order, id",
            $tournament_id
        ), ARRAY_A) ?: [];
    }

    public static function get_age_category(int $id): ?array {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_age_categories WHERE id = %d", $id
        ), ARRAY_A) ?: null;
    }

    public static function save_age_category(array $data): int {
        global $wpdb;
        $fields = [
            'tournament_id'   => (int)$data['tournament_id'],
            'name'            => sanitize_text_field($data['name'] ?? ''),
            'mode'            => sanitize_key($data['mode'] ?? 'group'),
            'halves'          => (int)($data['halves'] ?? 2),
            'game_duration'   => (int)($data['game_duration'] ?? 20),
            'break_duration'  => (int)($data['break_duration'] ?? 5),
            'sort_order'       => (int)($data['sort_order'] ?? 0),
            'has_third_place'  => !empty($data['has_third_place']) ? 1 : 0,
            'has_fifth_place'  => !empty($data['has_fifth_place']) ? 1 : 0,
            'has_seventh_place'=> !empty($data['has_seventh_place']) ? 1 : 0,
            // Empty means "inherit the tournament-wide value".
            'changeover_duration' => ($data['changeover_duration'] ?? '') === ''
                ? null : max(0, (int)$data['changeover_duration']),
            'referee_count'    => max(0, min(2, (int)($data['referee_count'] ?? 0))),
            'min_rest_minutes' => (int)($data['min_rest_minutes'] ?? 0),
            'rest_target_minutes' => max(0, (int)($data['rest_target_minutes'] ?? 0)),
            'window_start'     => sanitize_text_field($data['window_start'] ?? ''),
            'window_end'       => sanitize_text_field($data['window_end'] ?? ''),
            'play_date'        => sanitize_text_field($data['play_date'] ?? ''),
            'sync_start'       => !empty($data['sync_start']) ? 1 : 0,
            'ko_format'        => sanitize_key($data['ko_format'] ?? 'cross'),
            'sync_finals'      => !empty($data['sync_finals']) ? 1 : 0,
        ];
        // Empty date/time columns must be NULL, not '' – MySQL strict mode rejects ''.
        foreach (['window_start', 'window_end', 'play_date'] as $k) {
            if ($fields[$k] === '') $fields[$k] = null;
        }

        if (!empty($data['id'])) {
            $wpdb->update("{$wpdb->prefix}ht_age_categories", $fields, ['id' => (int)$data['id']]);
            $ac_id = (int)$data['id'];
        } else {
            $wpdb->insert("{$wpdb->prefix}ht_age_categories", $fields);
            $ac_id = (int)$wpdb->insert_id;
        }

        // Allowed venues – only touched when the form actually submitted the field,
        // so other callers (e.g. programmatic saves) don't wipe the assignment.
        if (isset($data['venue_ids'])) {
            self::set_age_category_venues($ac_id, array_map('intval', (array)$data['venue_ids']));
        }
        if (isset($data['phase_venue_ids'])) {
            $map = [];
            foreach ((array)$data['phase_venue_ids'] as $phase_key => $ids) {
                $map[sanitize_key($phase_key)] = array_map('intval', (array)$ids);
            }
            self::set_age_category_phase_venues($ac_id, $map);
        }
        return $ac_id;
    }

    /** Halls an age category may use. Empty result = no restriction (all halls). */
    public static function get_age_category_venue_ids(int $age_category_id): array {
        global $wpdb;
        return array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT venue_id FROM {$wpdb->prefix}ht_age_category_venues WHERE age_category_id = %d",
            $age_category_id
        )) ?: []);
    }

    public static function set_age_category_venues(int $age_category_id, array $venue_ids): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_age_category_venues", ['age_category_id' => $age_category_id]);
        foreach (array_unique(array_filter($venue_ids)) as $vid) {
            $wpdb->insert("{$wpdb->prefix}ht_age_category_venues", [
                'age_category_id' => $age_category_id,
                'venue_id'        => (int)$vid,
            ]);
        }
    }

    /**
     * Phase keys that can carry their own hall assignment.
     * 'ko' stands for the knockout stage as a whole; 'final' and '3rd_place'
     * override it, so the final can use a bigger hall than the small final.
     */
    public const PHASE_VENUE_KEYS = ['ko', 'final', '3rd_place', '5th_place', '7th_place'];

    /** Hall overrides per phase: ['ko' => [ids], 'final' => [ids], ...]. */
    public static function get_age_category_phase_venues(int $age_category_id): array {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT phase_key, venue_id FROM {$wpdb->prefix}ht_age_category_phase_venues
             WHERE age_category_id = %d",
            $age_category_id
        ), ARRAY_A) ?: [];

        $out = array_fill_keys(self::PHASE_VENUE_KEYS, []);
        foreach ($rows as $r) {
            $key = $r['phase_key'];
            if (!isset($out[$key])) $out[$key] = [];
            $out[$key][] = (int)$r['venue_id'];
        }
        return $out;
    }

    /** $map: ['ko' => [ids], 'final' => [ids], '3rd_place' => [ids]]. */
    public static function set_age_category_phase_venues(int $age_category_id, array $map): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_age_category_phase_venues", ['age_category_id' => $age_category_id]);

        foreach ($map as $phase_key => $venue_ids) {
            if (!in_array($phase_key, self::PHASE_VENUE_KEYS, true)) continue;
            foreach (array_unique(array_filter((array)$venue_ids)) as $vid) {
                $wpdb->insert("{$wpdb->prefix}ht_age_category_phase_venues", [
                    'age_category_id' => $age_category_id,
                    'phase_key'       => $phase_key,
                    'venue_id'        => (int)$vid,
                ]);
            }
        }
    }

    /**
     * Halls a match of the given phase may use, as preference levels ordered
     * most specific first: phase override → knockout override → age category →
     * every hall.
     *
     * The levels stay separate on purpose. A hall assigned to the final is a
     * wish, not a reason to drop the match: if nothing fits there the scheduler
     * moves down a level and says so, rather than leaving the match unplayed.
     * Each level is returned only once, so a fallback always widens the choice.
     *
     * The chain ends at the age category's own hall list — that one is a
     * deliberate restriction, not a preference. Spilling into a hall the
     * organiser never assigned is worse than reporting the match as unplaceable,
     * so there is no "any hall" level below it. ($ac_venues already carries
     * every hall when the age category has no assignment at all.)
     */
    public static function venue_levels_for_phase(string $phase, array $phase_venues, array $ac_venues, array $all_vids): array {
        $chain = [];

        if (in_array($phase, ['final', '3rd_place', '5th_place', '7th_place'], true)) {
            $chain[] = $phase_venues[$phase] ?? [];
        }
        if (in_array($phase, ['ko', 'quarterfinal', 'semifinal', 'final', '3rd_place', '5th_place', '7th_place'], true)) {
            $chain[] = $phase_venues['ko'] ?? [];
        }
        $chain[] = $ac_venues;

        $levels = [];
        $seen   = [];
        foreach ($chain as $candidate) {
            $valid = array_values(array_intersect($candidate, $all_vids));
            if (empty($valid)) continue;

            $key = implode(',', $valid);
            if (isset($seen[$key])) continue;   // same set as a previous level
            $seen[$key] = true;
            $levels[]   = $valid;
        }

        return $levels ?: [$all_vids];
    }

    public static function delete_age_category(int $id): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_matches", ['age_category_id' => $id]);
        foreach (self::get_groups_by_age_category($id) as $g) {
            self::delete_group((int)$g['id']);
        }
        $wpdb->delete("{$wpdb->prefix}ht_teams", ['age_category_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_age_category_venues", ['age_category_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_age_category_phase_venues", ['age_category_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_referee_age_categories", ['age_category_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_age_categories", ['id' => $id]);
    }

    // -------------------------------------------------------------------------
    // Venues
    // -------------------------------------------------------------------------

    public static function get_venues(int $tournament_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_venues WHERE tournament_id = %d ORDER BY sort_order, name",
            $tournament_id
        ), ARRAY_A) ?: [];
    }

    public static function get_venue(int $id): ?array {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_venues WHERE id = %d", $id
        ), ARRAY_A) ?: null;
    }

    public static function save_venue(array $data): int {
        global $wpdb;
        $fields = [
            'tournament_id' => (int)$data['tournament_id'],
            'name'          => sanitize_text_field($data['name'] ?? ''),
            'address'       => sanitize_textarea_field($data['address'] ?? ''),
            'time_start'    => sanitize_text_field($data['time_start'] ?? '') ?: null,
            'time_end'      => sanitize_text_field($data['time_end'] ?? '') ?: null,
            'sort_order'    => (int)($data['sort_order'] ?? 0),
        ];
        if (!empty($data['id'])) {
            $wpdb->update("{$wpdb->prefix}ht_venues", $fields, ['id' => (int)$data['id']]);
            return (int)$data['id'];
        }
        $wpdb->insert("{$wpdb->prefix}ht_venues", $fields);
        return (int)$wpdb->insert_id;
    }

    public static function delete_venue(int $id): void {
        global $wpdb;
        $wpdb->update("{$wpdb->prefix}ht_matches", ['venue_id' => null], ['venue_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_age_category_venues", ['venue_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_age_category_phase_venues", ['venue_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_venues", ['id' => $id]);
    }

    // -------------------------------------------------------------------------
    // Teams
    // -------------------------------------------------------------------------

    public static function get_teams(int $tournament_id, int $age_category_id = 0): array {
        global $wpdb;
        if ($age_category_id) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}ht_teams WHERE tournament_id = %d AND age_category_id = %d ORDER BY name",
                $tournament_id, $age_category_id
            ), ARRAY_A) ?: [];
        }
        return $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, ac.name AS age_category_name
             FROM {$wpdb->prefix}ht_teams t
             JOIN {$wpdb->prefix}ht_age_categories ac ON ac.id = t.age_category_id
             WHERE t.tournament_id = %d ORDER BY ac.sort_order, t.name",
            $tournament_id
        ), ARRAY_A) ?: [];
    }

    public static function get_team(int $id): ?array {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_teams WHERE id = %d", $id
        ), ARRAY_A) ?: null;
    }

    public static function save_team(array $data): int {
        global $wpdb;
        $fields = [
            'tournament_id'   => (int)$data['tournament_id'],
            'age_category_id' => (int)$data['age_category_id'],
            'name'            => sanitize_text_field($data['name'] ?? ''),
            'short_name'      => sanitize_text_field($data['short_name'] ?? ''),
            'logo_id'         => !empty($data['logo_id']) ? (int)$data['logo_id'] : null,
        ];
        if (!empty($data['id'])) {
            $wpdb->update("{$wpdb->prefix}ht_teams", $fields, ['id' => (int)$data['id']]);
            return (int)$data['id'];
        }
        $wpdb->insert("{$wpdb->prefix}ht_teams", $fields);
        return (int)$wpdb->insert_id;
    }

    public static function delete_team(int $id): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_group_teams", ['team_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_teams", ['id' => $id]);
    }

    // -------------------------------------------------------------------------
    // Groups
    // -------------------------------------------------------------------------

    public static function get_groups(int $tournament_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT g.*, ac.name AS age_category_name
             FROM {$wpdb->prefix}ht_groups g
             JOIN {$wpdb->prefix}ht_age_categories ac ON ac.id = g.age_category_id
             WHERE g.tournament_id = %d ORDER BY ac.sort_order, g.sort_order, g.id",
            $tournament_id
        ), ARRAY_A) ?: [];
    }

    public static function get_groups_by_age_category(int $age_category_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_groups WHERE age_category_id = %d ORDER BY sort_order, id",
            $age_category_id
        ), ARRAY_A) ?: [];
    }

    public static function get_group(int $id): ?array {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_groups WHERE id = %d", $id
        ), ARRAY_A) ?: null;
    }

    public static function save_group(array $data): int {
        global $wpdb;
        $fields = [
            'tournament_id'   => (int)$data['tournament_id'],
            'age_category_id' => (int)$data['age_category_id'],
            'name'            => sanitize_text_field($data['name'] ?? ''),
            'phase'           => sanitize_key($data['phase'] ?? 'group'),
            'sort_order'      => (int)($data['sort_order'] ?? 0),
        ];
        if (!empty($data['id'])) {
            $wpdb->update("{$wpdb->prefix}ht_groups", $fields, ['id' => (int)$data['id']]);
            return (int)$data['id'];
        }
        $wpdb->insert("{$wpdb->prefix}ht_groups", $fields);
        return (int)$wpdb->insert_id;
    }

    public static function delete_group(int $id): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_group_teams", ['group_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_matches", ['group_id' => $id]);
        $wpdb->delete("{$wpdb->prefix}ht_groups", ['id' => $id]);
    }

    public static function get_group_teams(int $group_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT t.* FROM {$wpdb->prefix}ht_teams t
             JOIN {$wpdb->prefix}ht_group_teams gt ON gt.team_id = t.id
             WHERE gt.group_id = %d ORDER BY t.name",
            $group_id
        ), ARRAY_A) ?: [];
    }

    public static function set_group_teams(int $group_id, array $team_ids): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_group_teams", ['group_id' => $group_id]);
        foreach ($team_ids as $tid) {
            $wpdb->insert("{$wpdb->prefix}ht_group_teams", [
                'group_id' => $group_id,
                'team_id'  => (int)$tid,
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Referees
    // -------------------------------------------------------------------------

    /**
     * All referees of a tournament.
     *
     * `crew_id` models the fixed partnership: two referees sharing one are
     * permanent partners, and a referee without a crew only ever officiates
     * alone. `name` stays in sync with first/last name so the joins in
     * get_matches() keep working for rows written before the split.
     */
    public static function get_referees(int $tournament_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("
            SELECT r.*, c.name AS crew_name
            FROM {$wpdb->prefix}ht_referees r
            LEFT JOIN {$wpdb->prefix}ht_referee_crews c ON c.id = r.crew_id
            WHERE r.tournament_id = %d
            ORDER BY r.last_name, r.first_name, r.name, r.id
        ", $tournament_id), ARRAY_A) ?: [];
    }

    public static function get_referee(int $id): ?array {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_referees WHERE id = %d", $id
        ), ARRAY_A) ?: null;
    }

    public static function save_referee(array $data): int {
        global $wpdb;

        $first = sanitize_text_field($data['first_name'] ?? '');
        $last  = sanitize_text_field($data['last_name']  ?? '');

        $fields = [
            'tournament_id' => (int)$data['tournament_id'],
            'first_name'    => $first,
            'last_name'     => $last,
            'name'          => trim("$first $last"),
            'club'          => sanitize_text_field($data['club'] ?? ''),
            'note'          => sanitize_textarea_field($data['note'] ?? ''),
        ];

        if (!empty($data['id'])) {
            $wpdb->update("{$wpdb->prefix}ht_referees", $fields, ['id' => (int)$data['id']]);
            return (int)$data['id'];
        }
        $wpdb->insert("{$wpdb->prefix}ht_referees", $fields);
        return (int)$wpdb->insert_id;
    }

    public static function delete_referee(int $id): void {
        global $wpdb;
        $p = $wpdb->prefix;

        self::set_referee_partner($id, 0);   // also tidies up an orphaned crew

        $wpdb->delete("{$p}ht_referee_age_categories", ['referee_id' => $id]);
        $wpdb->delete("{$p}ht_referee_availability",   ['referee_id' => $id]);
        $wpdb->query($wpdb->prepare("UPDATE {$p}ht_matches SET referee_1_id = NULL WHERE referee_1_id = %d", $id));
        $wpdb->query($wpdb->prepare("UPDATE {$p}ht_matches SET referee_2_id = NULL WHERE referee_2_id = %d", $id));
        $wpdb->delete("{$p}ht_referees", ['id' => $id]);
    }

    /**
     * Sets (or clears) the fixed partner of a referee.
     *
     * The crew table is an implementation detail of "these two always officiate
     * together" — the UI only ever asks for a partner. Both sides leave their
     * previous crew first, and a crew left with a single member is dissolved so
     * no half-empty pairs accumulate.
     */
    public static function set_referee_partner(int $referee_id, int $partner_id): void {
        global $wpdb;
        $p = $wpdb->prefix;

        $ref = self::get_referee($referee_id);
        if (!$ref) return;

        $leave = static function (int $rid) use ($wpdb, $p): void {
            $row  = $wpdb->get_row($wpdb->prepare("SELECT crew_id FROM {$p}ht_referees WHERE id = %d", $rid), ARRAY_A);
            $crew = (int)($row['crew_id'] ?? 0);
            if (!$crew) return;

            $wpdb->update("{$p}ht_referees", ['crew_id' => null], ['id' => $rid]);

            $rest = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}ht_referees WHERE crew_id = %d", $crew));
            if (count($rest) < 2) {
                foreach ($rest as $left) {
                    $wpdb->update("{$p}ht_referees", ['crew_id' => null], ['id' => (int)$left]);
                }
                $wpdb->delete("{$p}ht_referee_crews", ['id' => $crew]);
            }
        };

        $leave($referee_id);
        if (!$partner_id || $partner_id === $referee_id) return;

        $partner = self::get_referee($partner_id);
        if (!$partner || (int)$partner['tournament_id'] !== (int)$ref['tournament_id']) return;

        $leave($partner_id);

        $label = trim(($ref['last_name'] ?: $ref['name']) . ' / ' . ($partner['last_name'] ?: $partner['name']));
        $wpdb->insert("{$p}ht_referee_crews", [
            'tournament_id' => (int)$ref['tournament_id'],
            'name'          => $label,
            'sort_order'    => 0,
        ]);
        $crew_id = (int)$wpdb->insert_id;

        $wpdb->update("{$p}ht_referees", ['crew_id' => $crew_id], ['id' => $referee_id]);
        $wpdb->update("{$p}ht_referees", ['crew_id' => $crew_id], ['id' => $partner_id]);
    }

    /** Age categories a referee is cleared for. */
    public static function get_referee_age_category_ids(int $referee_id): array {
        global $wpdb;
        return array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT age_category_id FROM {$wpdb->prefix}ht_referee_age_categories WHERE referee_id = %d",
            $referee_id
        )) ?: []);
    }

    public static function set_referee_age_categories(int $referee_id, array $ac_ids): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_referee_age_categories", ['referee_id' => $referee_id]);
        foreach (array_unique(array_map('intval', $ac_ids)) as $ac_id) {
            if ($ac_id <= 0) continue;
            $wpdb->insert("{$wpdb->prefix}ht_referee_age_categories", [
                'referee_id'      => $referee_id,
                'age_category_id' => $ac_id,
            ]);
        }
    }

    /** [referee_id => [age_category_id, ...]] for a whole tournament in one query. */
    public static function get_referee_age_category_map(int $tournament_id): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare("
            SELECT rac.referee_id, rac.age_category_id
            FROM {$wpdb->prefix}ht_referee_age_categories rac
            JOIN {$wpdb->prefix}ht_referees r ON r.id = rac.referee_id
            WHERE r.tournament_id = %d
        ", $tournament_id), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $r) $out[(int)$r['referee_id']][] = (int)$r['age_category_id'];
        return $out;
    }

    /**
     * Availability windows of one referee.
     *
     * **No rows at all means available throughout** — that is the fallback for
     * referees entered before the availability editor existed, and the default
     * for a new one. Once a single row exists the list is exhaustive: a day
     * without a row is a day off. A row with empty times covers the whole day.
     */
    public static function get_referee_availability(int $referee_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_referee_availability WHERE referee_id = %d ORDER BY avail_date, time_from",
            $referee_id
        ), ARRAY_A) ?: [];
    }

    /** @param array $rows list of ['date' => 'Y-m-d', 'from' => 'H:i'|'', 'to' => 'H:i'|''] */
    public static function set_referee_availability(int $referee_id, array $rows): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_referee_availability", ['referee_id' => $referee_id]);
        foreach ($rows as $row) {
            $date = sanitize_text_field($row['date'] ?? '');
            if ($date === '') continue;
            $wpdb->insert("{$wpdb->prefix}ht_referee_availability", [
                'referee_id' => $referee_id,
                'avail_date' => $date,
                'time_from'  => sanitize_text_field($row['from'] ?? '') ?: null,
                'time_to'    => sanitize_text_field($row['to']   ?? '') ?: null,
            ]);
        }
    }

    /** [referee_id => [['date','from','to'], ...]] for a whole tournament in one query. */
    public static function get_referee_availability_map(int $tournament_id): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare("
            SELECT a.referee_id, a.avail_date, a.time_from, a.time_to
            FROM {$wpdb->prefix}ht_referee_availability a
            JOIN {$wpdb->prefix}ht_referees r ON r.id = a.referee_id
            WHERE r.tournament_id = %d
        ", $tournament_id), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['referee_id']][] = [
                'date' => $r['avail_date'],
                'from' => $r['time_from'],
                'to'   => $r['time_to'],
            ];
        }
        return $out;
    }

    /** Writes just the officiating pair, leaving score and status untouched. */
    public static function set_match_referees(int $match_id, ?int $r1, ?int $r2): void {
        global $wpdb;
        $wpdb->update("{$wpdb->prefix}ht_matches", [
            'referee_1_id' => $r1 ?: null,
            'referee_2_id' => $r2 ?: null,
        ], ['id' => $match_id]);
    }

    /** Clears every officiating assignment of a tournament. */
    public static function clear_match_referees(int $tournament_id): void {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET referee_1_id = NULL, referee_2_id = NULL WHERE tournament_id = %d",
            $tournament_id
        ));
    }

    // -------------------------------------------------------------------------
    // Matches
    // -------------------------------------------------------------------------

    public static function get_matches(int $tournament_id, int $age_category_id = 0): array {
        global $wpdb;
        $where = $age_category_id
            ? $wpdb->prepare("WHERE m.tournament_id = %d AND m.age_category_id = %d", $tournament_id, $age_category_id)
            : $wpdb->prepare("WHERE m.tournament_id = %d", $tournament_id);

        return $wpdb->get_results("
            SELECT m.*,
                   ht.name  AS home_team_name,  ht.short_name AS home_short,  ht.logo_id AS home_logo_id,
                   at.name  AS away_team_name,  at.short_name AS away_short,  at.logo_id AS away_logo_id,
                   v.name   AS venue_name,      v.sort_order  AS venue_sort,
                   g.name   AS group_name,
                   ac.name  AS age_category_name, ac.sort_order AS ac_sort,
                   r1.name  AS referee_1_name,
                   r2.name  AS referee_2_name
            FROM {$wpdb->prefix}ht_matches m
            LEFT JOIN {$wpdb->prefix}ht_teams ht  ON ht.id = m.home_team_id
            LEFT JOIN {$wpdb->prefix}ht_teams at  ON at.id = m.away_team_id
            LEFT JOIN {$wpdb->prefix}ht_venues v  ON v.id  = m.venue_id
            LEFT JOIN {$wpdb->prefix}ht_groups g  ON g.id  = m.group_id
            LEFT JOIN {$wpdb->prefix}ht_age_categories ac ON ac.id = m.age_category_id
            LEFT JOIN {$wpdb->prefix}ht_referees r1 ON r1.id = m.referee_1_id
            LEFT JOIN {$wpdb->prefix}ht_referees r2 ON r2.id = m.referee_2_id
            $where
            ORDER BY m.scheduled_date, m.scheduled_time, m.match_number
        ", ARRAY_A) ?: [];
    }

    public static function get_match(int $id): ?array {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_matches WHERE id = %d", $id
        ), ARRAY_A) ?: null;
    }

    public static function save_match(array $data): int {
        global $wpdb;
        $fields = [
            'tournament_id'   => (int)$data['tournament_id'],
            'age_category_id' => (int)$data['age_category_id'],
            'group_id'        => !empty($data['group_id']) ? (int)$data['group_id'] : null,
            'phase'           => sanitize_key($data['phase'] ?? 'group'),
            'round'           => (int)($data['round'] ?? 1),
            'match_number'    => (int)($data['match_number'] ?? 0),
            'match_label'     => sanitize_text_field($data['match_label'] ?? ''),
            'home_team_id'    => !empty($data['home_team_id']) ? (int)$data['home_team_id'] : null,
            'away_team_id'    => !empty($data['away_team_id']) ? (int)$data['away_team_id'] : null,
            'home_placeholder'=> sanitize_text_field($data['home_placeholder'] ?? ''),
            'away_placeholder'=> sanitize_text_field($data['away_placeholder'] ?? ''),
            'home_source'     => sanitize_text_field($data['home_source'] ?? ''),
            'away_source'     => sanitize_text_field($data['away_source'] ?? ''),
            'venue_id'        => !empty($data['venue_id'])     ? (int)$data['venue_id']     : null,
            'referee_1_id'    => !empty($data['referee_1_id']) ? (int)$data['referee_1_id'] : null,
            'referee_2_id'    => !empty($data['referee_2_id']) ? (int)$data['referee_2_id'] : null,
            'scheduled_date'  => sanitize_text_field($data['scheduled_date'] ?? '') ?: null,
            'scheduled_time'  => sanitize_text_field($data['scheduled_time'] ?? '') ?: null,
            'status'          => sanitize_key($data['status'] ?? 'scheduled'),
            'notes'           => sanitize_textarea_field($data['notes'] ?? ''),
        ];
        // Only touched when given: an update built from a partial array must not
        // quietly turn a hand-made match into a generated one.
        if (array_key_exists('is_manual', $data)) {
            $fields['is_manual'] = !empty($data['is_manual']) ? 1 : 0;
        }
        if (isset($data['home_score']) && $data['home_score'] !== '') {
            $fields['home_score'] = (int)$data['home_score'];
            $fields['away_score'] = (int)$data['away_score'];
            $fields['status']     = 'finished';
        }
        if (!empty($data['id'])) {
            $wpdb->update("{$wpdb->prefix}ht_matches", $fields, ['id' => (int)$data['id']]);
            return (int)$data['id'];
        }
        $wpdb->insert("{$wpdb->prefix}ht_matches", $fields);
        return (int)$wpdb->insert_id;
    }

    /** Next free match number – for matches added by hand. */
    public static function next_match_number(int $tournament_id): int {
        global $wpdb;
        return 1 + (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(MAX(match_number),0) FROM {$wpdb->prefix}ht_matches WHERE tournament_id = %d",
            $tournament_id
        ));
    }

    /**
     * Why a match could not count in a group, or '' when it can.
     *
     * The standings only take matches whose two teams both belong to the group.
     * A group assignment that fails this would look right in the schedule and
     * still not count – the very problem the assignment is meant to solve – so
     * it is refused with a reason instead.
     */
    public static function group_mismatch(int $group_id, int $tournament_id, int $ac_id, int $home_id, int $away_id): string {
        $group = self::get_group($group_id);
        if (!$group || (int)$group['tournament_id'] !== $tournament_id) {
            return 'Die Gruppe gehört nicht zu diesem Turnier.';
        }
        if ((int)$group['age_category_id'] !== $ac_id) {
            return sprintf('„%s“ gehört zu einer anderen Altersklasse.', $group['name']);
        }
        if (!$home_id || !$away_id) {
            return 'Für ein Gruppenspiel werden beide Mannschaften gebraucht.';
        }
        if ($home_id === $away_id) {
            return 'Heim- und Gastmannschaft sind identisch.';
        }

        $members = array_map(fn($t) => (int)$t['id'], self::get_group_teams($group_id));
        $outside = [];
        foreach ([$home_id, $away_id] as $team_id) {
            if (!in_array($team_id, $members, true)) {
                $team      = self::get_team($team_id);
                $outside[] = $team['name'] ?? ('#' . $team_id);
            }
        }
        if ($outside) {
            return sprintf(
                '%s %s nicht in „%s“ – das Spiel würde in der Tabelle nicht zählen. '
                . 'Teams unter „Gruppen“ zuweisen oder das Spiel ohne Gruppe anlegen.',
                implode(' und ', $outside), count($outside) === 1 ? 'ist' : 'sind', $group['name']
            );
        }
        return '';
    }

    /** Switches the public "schedule under revision" notice on or off. */
    public static function set_revision(int $tournament_id, bool $active, string $note): void {
        global $wpdb;
        $wpdb->update("{$wpdb->prefix}ht_tournaments", [
            'revision_active' => $active ? 1 : 0,
            'revision_note'   => mb_substr(sanitize_text_field($note), 0, 255),
        ], ['id' => $tournament_id]);
    }

    /** The sentence under the revision banner: the organiser's own, or a sensible default. */
    public static function revision_note(array $tournament): string {
        $note = trim((string)($tournament['revision_note'] ?? ''));
        return $note !== ''
            ? $note
            : 'Zeiten und Hallen der rot markierten Spiele können sich noch ändern – '
              . 'bitte kurz vor dem Anwurf noch einmal nachsehen.';
    }

    /** Order-independent key of a pairing: A–B and B–A are the same encounter. */
    public static function pair_key(int $a, int $b): string {
        return min($a, $b) . '-' . max($a, $b);
    }

    /** Pairings of a group that already have a result, as a set of pair keys. */
    public static function played_pairs(int $group_id): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT home_team_id, away_team_id FROM {$wpdb->prefix}ht_matches
             WHERE group_id = %d AND status = 'finished'
               AND home_team_id IS NOT NULL AND away_team_id IS NOT NULL",
            $group_id
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $r) $out[self::pair_key((int)$r['home_team_id'], (int)$r['away_team_id'])] = true;
        return $out;
    }

    public static function delete_match(int $id): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_matches", ['id' => $id]);
    }

    /** Deletes all matches of an age category (used to clear/regenerate a schedule). */
    public static function delete_matches_by_ac(int $tournament_id, int $age_category_id): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_matches", [
            'tournament_id'   => $tournament_id,
            'age_category_id' => $age_category_id,
        ]);
    }

    /**
     * Finds every match that clashes with another one, grouped by cause:
     *
     *   venue    – same hall, same day, overlapping time
     *   team     – a team playing two matches at once
     *   referee  – a referee officiating two matches at once
     *
     * Returns ['venue' => [ids], 'team' => [ids], 'referee' => [ids], 'all' => [ids]].
     *
     * Unlike the venue check, the team and referee checks need the respective ids
     * to be set; the venue check deliberately does not require teams, so KO
     * matches that still carry placeholders are covered too.
     */
    public static function get_collisions(int $tournament_id): array {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.id, m.venue_id, m.scheduled_date, m.scheduled_time,
                    m.home_team_id, m.away_team_id, m.referee_1_id, m.referee_2_id,
                    ac.halves, ac.game_duration, ac.break_duration
             FROM {$wpdb->prefix}ht_matches m
             JOIN {$wpdb->prefix}ht_age_categories ac ON ac.id = m.age_category_id
             WHERE m.tournament_id  = %d
               AND m.scheduled_date IS NOT NULL
               AND m.scheduled_time IS NOT NULL",
            $tournament_id
        ), ARRAY_A) ?: [];

        // Pre-compute the occupied interval once per match.
        foreach ($rows as &$r) {
            $r['_start'] = strtotime($r['scheduled_time']);
            $r['_end']   = $r['_start'] + self::match_duration($r) * 60;
        }
        unset($r);

        $out = ['venue' => [], 'team' => [], 'referee' => []];
        $n   = count($rows);

        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $a = $rows[$i];
                $b = $rows[$j];

                if ($a['scheduled_date'] !== $b['scheduled_date']) continue;
                if ($a['_start'] >= $b['_end'] || $a['_end'] <= $b['_start']) continue;

                $hit = function (string $kind) use (&$out, $a, $b): void {
                    $out[$kind][] = (int)$a['id'];
                    $out[$kind][] = (int)$b['id'];
                };

                if ($a['venue_id'] && $b['venue_id'] && (int)$a['venue_id'] === (int)$b['venue_id']) {
                    $hit('venue');
                }

                $teams_a = array_filter([(int)$a['home_team_id'], (int)$a['away_team_id']]);
                $teams_b = array_filter([(int)$b['home_team_id'], (int)$b['away_team_id']]);
                if (array_intersect($teams_a, $teams_b)) {
                    $hit('team');
                }

                $refs_a = array_filter([(int)$a['referee_1_id'], (int)$a['referee_2_id']]);
                $refs_b = array_filter([(int)$b['referee_1_id'], (int)$b['referee_2_id']]);
                if (array_intersect($refs_a, $refs_b)) {
                    $hit('referee');
                }
            }
        }

        foreach ($out as $k => $ids) $out[$k] = array_values(array_unique($ids));
        $out['all'] = array_values(array_unique(array_merge($out['venue'], $out['team'], $out['referee'])));
        return $out;
    }

    /** Flat list of all clashing match ids, regardless of cause. */
    public static function get_collision_ids(int $tournament_id): array {
        return self::get_collisions($tournament_id)['all'];
    }

    /**
     * Shifts all matches in the same age category that come after $after_datetime
     * by $delta_minutes. Skips the match that was just edited ($skip_id).
     */
    public static function cascade_time_update(int $skip_id, int $age_category_id, string $after_date, string $after_time, int $delta_minutes): void {
        global $wpdb;

        $matches = $wpdb->get_results($wpdb->prepare(
            "SELECT id, scheduled_date, scheduled_time FROM {$wpdb->prefix}ht_matches
             WHERE age_category_id = %d AND id != %d
               AND scheduled_date IS NOT NULL AND scheduled_time IS NOT NULL
               AND (
                   scheduled_date > %s
                   OR (scheduled_date = %s AND scheduled_time > %s)
               )
             ORDER BY scheduled_date, scheduled_time",
            $age_category_id, $skip_id, $after_date, $after_date, $after_time
        ), ARRAY_A);

        foreach ($matches as $m) {
            $ts = strtotime("{$m['scheduled_date']} {$m['scheduled_time']}") + $delta_minutes * 60;
            $wpdb->update("{$wpdb->prefix}ht_matches", [
                'scheduled_date' => date('Y-m-d', $ts),
                'scheduled_time' => date('H:i:s', $ts),
            ], ['id' => (int)$m['id']]);
        }
    }

    // -------------------------------------------------------------------------
    // Pairing builders – structure only, no dates/times/venues.
    // Shared by the per-group generators below and by HT_Scheduler.
    // -------------------------------------------------------------------------

    /**
     * Round-robin pairings for a group.
     *
     * Each job: seq, round, phase, match_label, home_team_id, away_team_id,
     *           home_from, away_from (always null here), prereq (always []).
     */
    public static function build_round_robin_pairs(int $group_id): array {
        $teams = self::get_group_teams($group_id);
        if (count($teams) < 2) return [];

        $team_ids = array_column($teams, 'id');
        $n        = count($team_ids);
        if ($n % 2 !== 0) { $team_ids[] = 0; $n++; }   // bye slot

        $jobs   = [];
        $seq    = 0;
        $rounds = $n - 1;

        for ($r = 0; $r < $rounds; $r++) {
            for ($m = 0; $m < $n / 2; $m++) {
                $home = $team_ids[$m];
                $away = $team_ids[$n - 1 - $m];
                if ($home === 0 || $away === 0) continue;   // bye – no match

                $jobs[] = [
                    'seq'          => $seq++,
                    'round'        => $r + 1,
                    'phase'        => 'group',
                    'match_label'  => '',
                    'home_team_id' => (int)$home,
                    'away_team_id' => (int)$away,
                    'home_from'    => null,
                    'away_from'    => null,
                    'prereq'       => [],
                ];
            }
            $last = array_pop($team_ids);
            array_splice($team_ids, 1, 0, [$last]);
        }
        return $jobs;
    }

    /**
     * Full single-elimination bracket for a group, including later rounds.
     *
     * Later rounds reference earlier ones by `seq` rather than by match number,
     * because match numbers are only known once the jobs are persisted.
     * home_from / away_from = ['seq' => int, 'type' => 'winner'|'loser'].
     */
    public static function build_ko_structure(int $group_id): array {
        $group = self::get_group($group_id);
        if (!$group) return [];

        $teams = self::get_group_teams($group_id);
        if (count($teams) < 2) return [];

        $ac              = self::get_age_category((int)$group['age_category_id']);
        $has_third_place = !empty($ac['has_third_place']);

        // Pad to the next power of two with byes.
        $seeds = array_column($teams, 'id');
        $size  = (int)pow(2, ceil(log(max(count($seeds), 2), 2)));
        while (count($seeds) < $size) $seeds[] = 0;

        $slots = array_map(
            fn($id) => $id > 0 ? ['type' => 'team', 'id' => (int)$id] : ['type' => 'bye'],
            $seeds
        );

        $jobs          = [];
        $seq           = 0;
        $round         = 1;
        $semifinal_seq = [];

        while (count($slots) > 1) {
            $next_slots  = [];
            $phase       = self::ko_phase_label(count($slots));
            $match_label = self::ko_match_label($phase);

            foreach (array_chunk($slots, 2) as $pair) {
                [$h, $a] = $pair;

                if ($h['type'] === 'bye' && $a['type'] === 'bye') continue;
                if ($h['type'] === 'bye') { $next_slots[] = $a; continue; }
                if ($a['type'] === 'bye') { $next_slots[] = $h; continue; }

                $prereq = [];
                if ($h['type'] === 'ref') $prereq[] = $h['seq'];
                if ($a['type'] === 'ref') $prereq[] = $a['seq'];

                $jobs[] = [
                    'seq'          => $seq,
                    'round'        => $round,
                    'phase'        => $phase,
                    'match_label'  => $match_label,
                    'home_team_id' => $h['type'] === 'team' ? $h['id'] : null,
                    'away_team_id' => $a['type'] === 'team' ? $a['id'] : null,
                    'home_from'    => $h['type'] === 'ref' ? ['seq' => $h['seq'], 'type' => 'winner'] : null,
                    'away_from'    => $a['type'] === 'ref' ? ['seq' => $a['seq'], 'type' => 'winner'] : null,
                    'prereq'       => $prereq,
                ];

                if ($phase === 'semifinal') $semifinal_seq[] = $seq;

                $next_slots[] = ['type' => 'ref', 'seq' => $seq];
                $seq++;
            }

            // The third-place match sits between the semifinals and the final so
            // the scheduler gives it the earlier slot, as is customary.
            if ($has_third_place && $phase === 'semifinal' && count($semifinal_seq) === 2) {
                $jobs[] = [
                    'seq'          => $seq,
                    'round'        => $round + 1,
                    'phase'        => '3rd_place',
                    'match_label'  => 'Spiel um Platz 3',
                    'home_team_id' => null,
                    'away_team_id' => null,
                    'home_from'    => ['seq' => $semifinal_seq[0], 'type' => 'loser'],
                    'away_from'    => ['seq' => $semifinal_seq[1], 'type' => 'loser'],
                    'prereq'       => $semifinal_seq,
                ];
                $seq++;
            }

            $slots = $next_slots;
            $round++;
        }

        // Sort by round so the third-place match is numbered before the final.
        usort($jobs, fn($x, $y) => [$x['round'], $x['seq']] <=> [$y['round'], $y['seq']]);
        return self::order_placement_matches($jobs);
    }

    /**
     * Resolves one side of a job into [display label, machine-readable source].
     *
     * The source is what lets results flow into later rounds automatically even
     * after somebody renames the label by hand:
     *   match:<match_number>:winner|loser   – progression inside a KO bracket
     *   group:<group_id>:<rank>             – a place in a group table
     */
    public static function resolve_side(?array $from, ?array $group_from, array $numbers, string $key_prefix = ''): array {
        if ($group_from) {
            $words = [1 => 'Sieger', 2 => 'Zweiter', 3 => 'Dritter', 4 => 'Vierter'];
            $word  = $words[$group_from['rank']] ?? ($group_from['rank'] . '.');
            return [
                $word . ' ' . $group_from['group_name'],
                'group:' . (int)$group_from['group_id'] . ':' . (int)$group_from['rank'],
            ];
        }

        if ($from) {
            $key = $key_prefix . $from['seq'];
            if (!isset($numbers[$key])) return ['', ''];
            $no   = $numbers[$key];
            $word = $from['type'] === 'loser' ? 'Verlierer' : 'Sieger';
            return [$word . ' Sp. ' . $no, 'match:' . $no . ':' . $from['type']];
        }

        return ['', ''];
    }

    /**
     * Final round for the "group phase + KO" mode, expressed as placeholders that
     * point at group table positions. Without this the mode produced the group
     * phase only and the finals had to be entered by hand.
     */
    public static function build_group_ko_finals(int $age_category_id): array {
        $ac = self::get_age_category($age_category_id);
        if (!$ac) return [];

        $format = $ac['ko_format'] ?? 'cross';
        if ($format === 'none') return [];

        $groups = self::get_groups_by_age_category($age_category_id);
        $groups = array_values(array_filter($groups, fn($g) => count(self::get_group_teams((int)$g['id'])) >= 2));
        if (empty($groups)) return [];

        // How many teams each group actually has – a placement match may only be
        // built when every group involved really has a team in that position.
        $size = [];
        foreach ($groups as $i => $g) $size[$i] = count(self::get_group_teams((int)$g['id']));

        $third = !empty($ac['has_third_place']);
        $fifth   = !empty($ac['has_fifth_place']);
        $seventh = !empty($ac['has_seventh_place']);

        $at = fn(int $i, int $rank) => [
            'group_id'   => (int)$groups[$i]['id'],
            'group_name' => $groups[$i]['name'],
            'rank'       => $rank,
        ];
        $has = fn(int $i, int $rank) => ($size[$i] ?? 0) >= $rank;

        $jobs = [];
        $seq  = 0;
        $add  = function (int $round, string $phase, string $label,
                          $home, $away, array $prereq = []) use (&$jobs, &$seq): void {
            $jobs[] = [
                'seq'          => $seq++,
                'round'        => $round,
                'phase'        => $phase,
                'match_label'  => $label,
                'home_team_id' => null,
                'away_team_id' => null,
                'home_from'    => is_array($home) && isset($home['seq'])  ? $home : null,
                'away_from'    => is_array($away) && isset($away['seq'])  ? $away : null,
                'home_group'   => is_array($home) && isset($home['rank']) ? $home : null,
                'away_group'   => is_array($away) && isset($away['rank']) ? $away : null,
                'prereq'       => $prereq,
            ];
        };

        // Round numbers start high so the finals always sort after the group phase.
        $R = 90;

        // Built from the lowest placement upwards, so the fifth-place match gets
        // the lowest match number and the earliest slot and the final closes the
        // day. A final before the smaller placement matches would be unusual.
        if (count($groups) === 1) {
            if ($seventh && $has(0, 8)) $add($R, '7th_place', 'Spiel um Platz 7', $at(0, 7), $at(0, 8));
            if ($fifth   && $has(0, 6)) $add($R, '5th_place', 'Spiel um Platz 5', $at(0, 5), $at(0, 6));
            if ($third && $has(0, 4)) $add($R, '3rd_place', 'Spiel um Platz 3', $at(0, 3), $at(0, 4));
            $add($R, 'final', 'Finale', $at(0, 1), $at(0, 2));
            return self::order_placement_matches($jobs);
        }

        // Two or more groups: placements are decided across the group tables.
        if ($seventh && $has(0, 4) && $has(1, 4)) {
            $add($R, '7th_place', 'Spiel um Platz 7', $at(0, 4), $at(1, 4));
        }
        if ($fifth && $has(0, 3) && $has(1, 3)) {
            $add($R, '5th_place', 'Spiel um Platz 5', $at(0, 3), $at(1, 3));
        }

        if ($format === 'final') {
            if ($third) $add($R, '3rd_place', 'Spiel um Platz 3', $at(0, 2), $at(1, 2));
            $add($R, 'final', 'Finale', $at(0, 1), $at(1, 1));
            return self::order_placement_matches($jobs);
        }

        // 'cross' – the classic crossed semifinals: winner A vs runner-up B.
        // The fifth-place match needs no semifinal, so it may run alongside them.
        $sf1 = $seq;
        $add($R, 'semifinal', 'Halbfinale', $at(0, 1), $at(1, 2));
        $sf2 = $seq;
        $add($R, 'semifinal', 'Halbfinale', $at(1, 1), $at(0, 2));

        if ($third) {
            $add($R + 1, '3rd_place', 'Spiel um Platz 3',
                 ['seq' => $sf1, 'type' => 'loser'], ['seq' => $sf2, 'type' => 'loser'], [$sf1, $sf2]);
        }
        $add($R + 1, 'final', 'Finale',
             ['seq' => $sf1, 'type' => 'winner'], ['seq' => $sf2, 'type' => 'winner'], [$sf1, $sf2]);

        return self::order_placement_matches($jobs);
    }

    /**
     * Chains the placement matches by rank: seventh, fifth, third, then the
     * final. Each may throw off together with the one below it, never earlier.
     *
     * Build order alone is not enough — the scheduler places every match in the
     * earliest free slot of its own hall, so a final in a different hall could
     * otherwise overtake the smaller placement matches.
     */
    private static function order_placement_matches(array $jobs): array {
        $previous = null;

        foreach (['7th_place', '5th_place', '3rd_place', 'final'] as $phase) {
            $seq = null;
            foreach ($jobs as $job) {
                if ($job['phase'] === $phase) { $seq = $job['seq']; break; }
            }
            if ($seq === null) continue;   // this placement match was not built

            if ($previous !== null) {
                foreach ($jobs as &$job) {
                    if ($job['phase'] === $phase) $job['not_before'] = $previous;
                }
                unset($job);
            }
            $previous = $seq;
        }

        return $jobs;
    }

    /**
     * Changeover gap for an age category: its own value when set, otherwise the
     * tournament-wide default. A hall shared by two categories uses the larger
     * of the two — that is resolved by the scheduler, not here.
     */
    public static function changeover_for(array $ac, array $tournament): int {
        $own = $ac['changeover_duration'] ?? null;
        if ($own !== null && $own !== '') return max(0, (int)$own);
        return (int)($tournament['changeover_duration'] ?? 10);
    }

    /** Court occupancy in minutes, excluding the changeover gap between matches. */
    public static function match_duration(array $ac): int {
        return (int)($ac['halves'] ?? 2) * (int)($ac['game_duration'] ?? 20)
             + (int)($ac['break_duration'] ?? 5);
    }

    // -------------------------------------------------------------------------
    // Per-group generation (simple case: one group, one hall, back-to-back slots)
    // -------------------------------------------------------------------------

    public static function generate_group_schedule(int $group_id, string $date = '', string $start_time = '09:00', int $venue_id = 0): int {
        // Played matches survive a regeneration (see persist_jobs_sequentially),
        // so their pairings must not come back as a second, unplayed copy.
        $played = self::played_pairs($group_id);
        $pairs  = array_values(array_filter(
            self::build_round_robin_pairs($group_id),
            fn($p) => !isset($played[self::pair_key((int)$p['home_team_id'], (int)$p['away_team_id'])])
        ));
        return self::persist_jobs_sequentially($group_id, $pairs, $date, $start_time, $venue_id);
    }

    public static function generate_ko_bracket(int $group_id, string $date = '', string $start_time = '09:00', int $venue_id = 0): int {
        return self::persist_jobs_sequentially(
            $group_id, self::build_ko_structure($group_id), $date, $start_time, $venue_id
        );
    }

    /**
     * Writes jobs into one hall back-to-back from $start_time.
     * Used by the per-group buttons; HT_Scheduler does its own placement.
     */
    private static function persist_jobs_sequentially(int $group_id, array $jobs, string $date, string $start_time, int $venue_id): int {
        global $wpdb;
        if (empty($jobs)) return 0;

        $group = self::get_group($group_id);
        if (!$group) return 0;

        $tournament_id = (int)$group['tournament_id'];
        $ac            = self::get_age_category((int)$group['age_category_id']);
        $tournament    = self::get_tournament($tournament_id);
        $slot_min      = self::match_duration($ac) + self::changeover_for($ac, $tournament);

        // Only unplayed matches are replaced – results must survive a regeneration.
        $wpdb->delete("{$wpdb->prefix}ht_matches", ['group_id' => $group_id, 'status' => 'scheduled']);

        $match_no = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(MAX(match_number),0) FROM {$wpdb->prefix}ht_matches WHERE tournament_id = %d",
            $tournament_id
        ));

        // Match numbers must be known before placeholders can reference them.
        $numbers = [];
        foreach ($jobs as $i => $job) $numbers[$job['seq']] = $match_no + $i + 1;

        $created = 0;
        foreach ($jobs as $i => $job) {
            [$home_ph, $home_src] = self::resolve_side($job['home_from'] ?? null, $job['home_group'] ?? null, $numbers);
            [$away_ph, $away_src] = self::resolve_side($job['away_from'] ?? null, $job['away_group'] ?? null, $numbers);

            self::save_match([
                'tournament_id'    => $tournament_id,
                'age_category_id'  => (int)$group['age_category_id'],
                'group_id'         => $group_id,
                'phase'            => $job['phase'],
                'round'            => $job['round'],
                'match_number'     => $numbers[$job['seq']],
                'match_label'      => $job['match_label'],
                'home_team_id'     => $job['home_team_id'],
                'away_team_id'     => $job['away_team_id'],
                'home_placeholder' => $home_ph,
                'away_placeholder' => $away_ph,
                'home_source'      => $home_src,
                'away_source'      => $away_src,
                'venue_id'         => $venue_id ?: null,
                'scheduled_date'   => $date,
                'scheduled_time'   => ($date && $start_time)
                    ? date('H:i', strtotime($start_time) + $i * $slot_min * 60)
                    : '',
            ]);
            $created++;
        }
        return $created;
    }

    /**
     * When a result is saved for a KO match, fill in the winner/loser team_id
     * for any subsequent matches that reference this match via placeholder.
     * Placeholders are kept intact so result changes correctly re-trigger advancement.
     */
    public static function advance_ko_winner(int $match_id): void {
        global $wpdb;

        $match = self::get_match($match_id);
        if (!$match) return;

        $tournament_id = (int)$match['tournament_id'];
        $ac_id         = (int)$match['age_category_id'];

        // --- 1. Bracket progression: winner/loser of THIS match -------------
        if ($match['home_score'] !== null && $match['away_score'] !== null) {
            $home_id = (int)$match['home_team_id'];
            $away_id = (int)$match['away_team_id'];

            if ($home_id && $away_id) {
                $home_wins = (int)$match['home_score'] >= (int)$match['away_score'];
                $match_no  = (int)$match['match_number'];

                self::fill_by_source($ac_id, "match:$match_no:winner", $home_wins ? $home_id : $away_id);
                self::fill_by_source($ac_id, "match:$match_no:loser",  $home_wins ? $away_id : $home_id);

                // Matches created before v1.3.1 carry no source column, so fall
                // back to the label they were generated with.
                self::fill_by_label($ac_id, "Sieger Sp. $match_no",    $home_wins ? $home_id : $away_id);
                self::fill_by_label($ac_id, "Verlierer Sp. $match_no", $home_wins ? $away_id : $home_id);
            }
        }

        // --- 2. Group tables: a finished group match can decide a final slot -
        self::advance_group_positions($ac_id);
    }

    /**
     * Fills every finals slot that refers to a group position, as soon as that
     * group has played all of its matches. Runs after each result so the finals
     * fill themselves the moment a group is decided.
     */
    public static function advance_group_positions(int $age_category_id): void {
        global $wpdb;

        foreach (self::get_groups_by_age_category($age_category_id) as $group) {
            $gid = (int)$group['id'];

            $open = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}ht_matches
                 WHERE group_id = %d AND status <> 'finished'",
                $gid
            ));

            $standings = HT_Standings::get_group_standings($gid);

            // An undecided group must also take its qualifiers back out, so
            // resetting a result does not leave a stale team in the final.
            if ($open > 0) {
                for ($rank = 1; $rank <= max(4, count($standings)); $rank++) {
                    self::clear_by_source($age_category_id, "group:$gid:$rank");
                }
                continue;
            }

            foreach ($standings as $i => $row) {
                $rank = $i + 1;
                self::fill_by_source($age_category_id, "group:$gid:$rank", (int)$row['team_id']);
            }
        }
    }

    /**
     * Clears a result and puts the match back to "not played".
     *
     * Anything that was derived from this result is withdrawn as well: teams
     * that advanced out of this match, and — when the group is no longer
     * complete — the finals slots that were filled from its table.
     */
    public static function reset_match_result(int $match_id): void {
        global $wpdb;

        $match = self::get_match($match_id);
        if (!$match) return;

        $wpdb->update("{$wpdb->prefix}ht_matches", [
            'home_score' => null,
            'away_score' => null,
            'status'     => 'scheduled',
        ], ['id' => $match_id]);

        $ac_id    = (int)$match['age_category_id'];
        $match_no = (int)$match['match_number'];

        // Withdraw the winner/loser that moved on from here.
        self::clear_by_source($ac_id, "match:$match_no:winner");
        self::clear_by_source($ac_id, "match:$match_no:loser");
        self::clear_by_label($ac_id, "Sieger Sp. $match_no");
        self::clear_by_label($ac_id, "Verlierer Sp. $match_no");

        // Re-evaluate the group tables: fills what is still decided, clears
        // what no longer is.
        self::advance_group_positions($ac_id);
    }

    /** Clears every result of an age category. Returns the number of matches reset. */
    public static function reset_results_by_ac(int $tournament_id, int $age_category_id): int {
        global $wpdb;

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}ht_matches
             WHERE tournament_id = %d AND age_category_id = %d AND status = 'finished'",
            $tournament_id, $age_category_id
        )) ?: [];

        foreach ($ids as $id) self::reset_match_result((int)$id);
        return count($ids);
    }

    /** Empties every slot of this age category that carries the given source. */
    private static function clear_by_source(int $age_category_id, string $source): void {
        global $wpdb;
        if ($source === '') return;

        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET home_team_id = NULL
             WHERE age_category_id = %d AND home_source = %s",
            $age_category_id, $source
        ));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET away_team_id = NULL
             WHERE age_category_id = %d AND away_source = %s",
            $age_category_id, $source
        ));
    }

    /** Legacy counterpart for matches generated before the source column existed. */
    private static function clear_by_label(int $age_category_id, string $label): void {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET home_team_id = NULL
             WHERE age_category_id = %d AND home_placeholder = %s AND home_source = ''",
            $age_category_id, $label
        ));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET away_team_id = NULL
             WHERE age_category_id = %d AND away_placeholder = %s AND away_source = ''",
            $age_category_id, $label
        ));
    }

    /** Writes $team_id into every slot of this age category with the given source. */
    private static function fill_by_source(int $age_category_id, string $source, int $team_id): void {
        global $wpdb;
        if (!$team_id || $source === '') return;

        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET home_team_id = %d
             WHERE age_category_id = %d AND home_source = %s",
            $team_id, $age_category_id, $source
        ));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET away_team_id = %d
             WHERE age_category_id = %d AND away_source = %s",
            $team_id, $age_category_id, $source
        ));
    }

    /** Legacy path for matches generated before the source column existed. */
    private static function fill_by_label(int $age_category_id, string $label, int $team_id): void {
        global $wpdb;
        if (!$team_id) return;

        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET home_team_id = %d
             WHERE age_category_id = %d AND home_placeholder = %s AND home_source = ''",
            $team_id, $age_category_id, $label
        ));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}ht_matches SET away_team_id = %d
             WHERE age_category_id = %d AND away_placeholder = %s AND away_source = ''",
            $team_id, $age_category_id, $label
        ));
    }

    /** Maps phase key to human-readable German label for KO matches. */
    private static function ko_match_label(string $phase): string {
        return match ($phase) {
            'final'        => 'Finale',
            'semifinal'    => 'Halbfinale',
            'quarterfinal' => 'Viertelfinale',
            '3rd_place'    => 'Spiel um Platz 3',
            '5th_place'    => 'Spiel um Platz 5',
            '7th_place'    => 'Spiel um Platz 7',
            default        => '',
        };
    }

    /** Maps number-of-slots to a readable phase key. */
    private static function ko_phase_label(int $slots): string {
        return match ($slots) {
            2  => 'final',
            4  => 'semifinal',
            8  => 'quarterfinal',
            default => 'ko',
        };
    }
}
