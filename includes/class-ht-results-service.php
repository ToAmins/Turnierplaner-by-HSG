<?php
defined('ABSPATH') || exit;

/**
 * Token-secured results entry for the tournament day.
 *
 * The point is not that the link stays secret — printed QR codes never do. The
 * point is that a token can do exactly one thing: write the score of a match
 * that belongs to its own tournament, its own hall, and has already started.
 * A leaked link can therefore produce wrong scores (visible, revertable) and
 * nothing else. No WordPress account is involved, so nobody has to leave an
 * admin session open on a laptop in the hall.
 */
class HT_Results_Service {

    /** How early a match may be entered, relative to its throw-off. */
    private const EARLY_TOLERANCE_MIN = 30;

    /** Entries allowed per token per hour. */
    private const RATE_LIMIT = 120;

    // -------------------------------------------------------------------------
    // Tokens
    // -------------------------------------------------------------------------

    public static function get_tokens(int $tournament_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT t.*, v.name AS venue_name
             FROM {$wpdb->prefix}ht_result_tokens t
             LEFT JOIN {$wpdb->prefix}ht_venues v ON v.id = t.venue_id
             WHERE t.tournament_id = %d
             ORDER BY t.venue_id IS NULL DESC, v.sort_order, t.id",
            $tournament_id
        ), ARRAY_A) ?: [];
    }

    /** Looks a token up by its secret value. Returns null when unusable. */
    public static function find_token(string $token): ?array {
        global $wpdb;

        $token = trim($token);
        if ($token === '' || !preg_match('/^[a-f0-9]{16,64}$/i', $token)) return null;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_result_tokens WHERE token = %s",
            $token
        ), ARRAY_A);

        if (!$row || empty($row['active'])) return null;
        return $row;
    }

    public static function create_token(int $tournament_id, string $label, ?int $venue_id, string $pin = ''): int {
        global $wpdb;

        $wpdb->insert("{$wpdb->prefix}ht_result_tokens", [
            'tournament_id' => $tournament_id,
            'token'         => bin2hex(random_bytes(16)),
            'label'         => sanitize_text_field($label),
            'venue_id'      => $venue_id ?: null,
            'pin'           => preg_replace('/\D/', '', $pin),
            'active'        => 1,
            'created_at'    => current_time('mysql'),
        ]);
        return (int)$wpdb->insert_id;
    }

    /** Issues a fresh secret for an existing token – the old link dies at once. */
    public static function regenerate_token(int $id): void {
        global $wpdb;
        $wpdb->update("{$wpdb->prefix}ht_result_tokens",
            ['token' => bin2hex(random_bytes(16))], ['id' => $id]);
    }

    public static function set_active(int $id, bool $active): void {
        global $wpdb;
        $wpdb->update("{$wpdb->prefix}ht_result_tokens",
            ['active' => $active ? 1 : 0], ['id' => $id]);
    }

    public static function delete_token(int $id): void {
        global $wpdb;
        $wpdb->delete("{$wpdb->prefix}ht_result_tokens", ['id' => $id]);
    }

    /** Public URL of the entry page, built from the configured page. */
    public static function entry_url(string $token): string {
        $page = (int)get_option('ht_service_page_id', 0);
        $base = $page ? get_permalink($page) : home_url('/');
        return add_query_arg('t', $token, $base ?: home_url('/'));
    }

    // -------------------------------------------------------------------------
    // PIN
    // -------------------------------------------------------------------------

    public static function pin_cookie_name(array $token): string {
        return 'ht_svc_' . (int)$token['id'];
    }

    /** Value proving the PIN was entered. Tied to the current secret and salt. */
    public static function pin_proof(array $token): string {
        return hash_hmac('sha256', $token['token'] . '|' . $token['pin'], wp_salt('auth'));
    }

    public static function pin_ok(array $token): bool {
        if ($token['pin'] === '') return true;

        $given = $_COOKIE[self::pin_cookie_name($token)] ?? '';
        return is_string($given) && hash_equals(self::pin_proof($token), $given);
    }

    // -------------------------------------------------------------------------
    // Matches
    // -------------------------------------------------------------------------

    /**
     * Matches this token may enter: its tournament, its hall, and already under
     * way. Unplayed ones first, so the next job is always at the top.
     */
    public static function matches_for(array $token): array {
        $all = HT_Database::get_matches((int)$token['tournament_id']);
        $now = current_time('timestamp');
        $out = [];

        foreach ($all as $m) {
            if (!empty($token['venue_id']) && (int)$m['venue_id'] !== (int)$token['venue_id']) continue;
            if (empty($m['scheduled_date'])) continue;
            if (empty($m['home_team_id']) || empty($m['away_team_id'])) continue;   // still a placeholder

            if (!self::is_open($m, $now)) continue;
            $out[] = $m;
        }

        usort($out, function ($a, $b) {
            $fa = $a['status'] === 'finished' ? 1 : 0;
            $fb = $b['status'] === 'finished' ? 1 : 0;
            return [$fa, $a['scheduled_date'], $a['scheduled_time']]
               <=> [$fb, $b['scheduled_date'], $b['scheduled_time']];
        });
        return $out;
    }

    /** A match is enterable once it has (almost) started; finished ones stay open for corrections. */
    private static function is_open(array $m, int $now): bool {
        $start = strtotime($m['scheduled_date'] . ' ' . ($m['scheduled_time'] ?: '00:00'));
        if ($start === false) return false;
        return $start - self::EARLY_TOLERANCE_MIN * 60 <= $now;
    }

    /** Single match, re-checked against the token. Null when not permitted. */
    public static function get_match_for(array $token, int $match_id): ?array {
        foreach (self::matches_for($token) as $m) {
            if ((int)$m['id'] === $match_id) return $m;
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // Saving
    // -------------------------------------------------------------------------

    /**
     * Writes a score. Re-validates the match against the token, so a forged
     * match id from the form cannot reach another hall or tournament.
     *
     * @return string '' on success, otherwise a message for the user.
     */
    public static function save_score(array $token, int $match_id, int $home, int $away): string {
        global $wpdb;

        if (!self::rate_ok($token)) {
            return 'Zu viele Eingaben in kurzer Zeit. Bitte in einer Minute erneut versuchen.';
        }

        $match = self::get_match_for($token, $match_id);
        if (!$match) {
            return 'Dieses Spiel kann über diesen Link nicht eingetragen werden.';
        }
        if ($home < 0 || $away < 0 || $home > 199 || $away > 199) {
            return 'Bitte gültige Torzahlen eingeben.';
        }

        HT_Database::save_match(array_merge($match, [
            'home_score' => $home,
            'away_score' => $away,
        ]));
        HT_Database::advance_ko_winner($match_id);

        $wpdb->insert("{$wpdb->prefix}ht_result_log", [
            'tournament_id' => (int)$token['tournament_id'],
            'token_id'      => (int)$token['id'],
            'match_id'      => $match_id,
            'home_score'    => $home,
            'away_score'    => $away,
            'entered_at'    => current_time('mysql'),
        ]);
        $wpdb->update("{$wpdb->prefix}ht_result_tokens",
            ['last_used_at' => current_time('mysql')], ['id' => (int)$token['id']]);

        return '';
    }

    private static function rate_ok(array $token): bool {
        $key   = 'ht_svc_rate_' . (int)$token['id'];
        $count = (int)get_transient($key);
        if ($count >= self::RATE_LIMIT) return false;
        set_transient($key, $count + 1, HOUR_IN_SECONDS);
        return true;
    }

    /** Recent entries of a tournament, newest first. */
    public static function get_log(int $tournament_id, int $limit = 60): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, t.label AS token_label,
                    m.match_number, m.scheduled_time,
                    ht.name AS home_name, at.name AS away_name
             FROM {$wpdb->prefix}ht_result_log l
             LEFT JOIN {$wpdb->prefix}ht_result_tokens t ON t.id = l.token_id
             LEFT JOIN {$wpdb->prefix}ht_matches m       ON m.id = l.match_id
             LEFT JOIN {$wpdb->prefix}ht_teams ht        ON ht.id = m.home_team_id
             LEFT JOIN {$wpdb->prefix}ht_teams at        ON at.id = m.away_team_id
             WHERE l.tournament_id = %d
             ORDER BY l.entered_at DESC, l.id DESC
             LIMIT %d",
            $tournament_id, $limit
        ), ARRAY_A) ?: [];
    }
}
