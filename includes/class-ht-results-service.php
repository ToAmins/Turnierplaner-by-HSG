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

    /** Entries allowed per token per clock hour. */
    private const RATE_LIMIT = 120;

    /** Wrong PINs allowed per token within one lockout window. */
    private const PIN_MAX_FAILS = 10;

    /** Length of the PIN lockout window in minutes. */
    private const PIN_WINDOW_MIN = 15;

    /** Shortest PIN that may be stored. */
    public const PIN_MIN_LEN = 6;

    /** Days a link keeps working after the tournament's last day. */
    public const VALID_DAYS_AFTER_END = 2;

    // -------------------------------------------------------------------------
    // Validity
    // -------------------------------------------------------------------------

    /**
     * Last day on which a link of this tournament still works: the final match
     * day plus a short grace period for corrections that only surface the
     * morning after. A tournament without dates never expires — there is
     * nothing to count from.
     */
    public static function expires_on(array $tournament): ?string {
        $last = !empty($tournament['date_end'])
            ? $tournament['date_end']
            : (string)($tournament['date_start'] ?? '');
        if ($last === '') return null;

        $ts = strtotime($last . ' +' . self::VALID_DAYS_AFTER_END . ' days');
        return $ts ? date('Y-m-d', $ts) : null;
    }

    /** True once that grace period has passed. */
    public static function expired(array $token): bool {
        $tournament = HT_Database::get_tournament((int)$token['tournament_id']);
        if (!$tournament) return false;

        $until = self::expires_on($tournament);
        return $until !== null && current_time('Y-m-d') > $until;
    }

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

    /**
     * Looks a token up by its secret value. Returns null when unusable, and
     * sets $reason to 'unknown', 'blocked' or 'expired' — the public page says
     * something different for each, and this is the one place that knows which
     * applies without asking the database twice.
     *
     * Every caller that ignores $reason is still safe: an unusable token is
     * null here, whatever the reason.
     */
    public static function find_token(string $token, ?string &$reason = null): ?array {
        global $wpdb;
        $reason = 'unknown';

        $token = trim($token);
        if ($token === '' || !preg_match('/^[a-f0-9]{16,64}$/i', $token)) return null;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_result_tokens WHERE token = %s",
            $token
        ), ARRAY_A);

        if (!$row) return null;
        if (empty($row['active'])) { $reason = 'blocked'; return null; }
        if (self::expired($row))   { $reason = 'expired'; return null; }

        $reason = '';
        return $row;
    }

    /** Creates a link. Returns 0 — and writes nothing — when the PIN is too short. */
    public static function create_token(int $tournament_id, string $label, ?int $venue_id, string $pin = ''): int {
        global $wpdb;

        if (self::pin_problem($pin) !== '') return 0;   // judged before stripping
        $pin = preg_replace('/\D/', '', $pin);

        $wpdb->insert("{$wpdb->prefix}ht_result_tokens", [
            'tournament_id' => $tournament_id,
            'token'         => bin2hex(random_bytes(16)),
            'label'         => sanitize_text_field($label),
            'venue_id'      => $venue_id ?: null,
            'pin'           => $pin,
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

    /**
     * Says why a PIN may not be stored, '' when it is fine. No PIN at all stays
     * allowed — a link for a hall nobody can reach does not need one.
     *
     * The minimum length is what makes the attempt limit below hold. That limit
     * reads a transient and writes it back as two steps, so requests arriving
     * together can slip past it; a PIN wide enough that guessing is hopeless
     * even then is cheaper and more reliable than locking the counter.
     */
    public static function pin_problem(string $pin): string {
        $raw    = trim($pin);
        $digits = preg_replace('/\D/', '', $raw);

        if ($raw === '') return '';
        if ($digits === '') {
            // Not just pedantry: stripping would turn "Hallo" into no PIN at all,
            // and the link would go out believing it is protected.
            return 'Die PIN darf nur aus Ziffern bestehen.';
        }
        if (strlen($digits) < self::PIN_MIN_LEN) {
            return 'Die PIN braucht mindestens ' . self::PIN_MIN_LEN . ' Ziffern.';
        }
        return '';
    }

    /** True for a stored PIN that would no longer be accepted today. */
    public static function pin_weak(array $token): bool {
        return (string)$token['pin'] !== '' && self::pin_problem((string)$token['pin']) !== '';
    }

    /**
     * Sets or clears the PIN of an existing link, keeping the link itself.
     * Returns '' on success.
     *
     * Every device that already passed the old PIN is logged out by this: the
     * cookie proves `token|pin`, so changing the PIN invalidates it.
     */
    public static function set_pin(int $id, string $pin): string {
        global $wpdb;

        $problem = self::pin_problem($pin);
        if ($problem !== '') return $problem;

        $digits = preg_replace('/\D/', '', trim($pin));
        $wpdb->update("{$wpdb->prefix}ht_result_tokens", ['pin' => $digits], ['id' => $id]);
        return '';
    }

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

    /**
     * Checks a typed PIN and counts wrong attempts per token in fixed windows.
     *
     * Counted per token, not per device: the service stores no IP addresses
     * (see the class comment). The cost is that someone holding the link can
     * lock out new logins for one window - devices that already carry the PIN
     * cookie keep working, and that is every device at the scorer's table.
     *
     * @return string '' when the PIN is correct, otherwise a message for the user.
     */
    public static function check_pin(array $token, string $given): string {
        $key   = self::window_key('ht_svc_pinfail_', $token, self::PIN_WINDOW_MIN);
        $fails = (int)get_transient($key);

        if ($fails >= self::PIN_MAX_FAILS) {
            return 'Zu viele falsche PIN-Eingaben. Ab '
                . self::window_end(self::PIN_WINDOW_MIN)
                . ' Uhr ist wieder eine Eingabe möglich – oder bitte bei der Turnierleitung melden.';
        }
        if ($given !== '' && hash_equals($token['pin'], $given)) {
            return '';
        }

        set_transient($key, $fails + 1, self::PIN_WINDOW_MIN * MINUTE_IN_SECONDS);
        return 'PIN falsch.';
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
            return 'Über diesen Link wurden in dieser Stunde schon ' . self::RATE_LIMIT
                . ' Ergebnisse eingetragen. Ab ' . self::window_end(60)
                . ' Uhr geht es weiter – bei Bedarf bitte bei der Turnierleitung melden.';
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

    /**
     * Fixed clock-hour window. The key carries the window, so the count starts
     * fresh every hour. A single key re-set on each entry would push its own
     * expiry forward and keep a busy hall locked long after the limit was hit.
     */
    private static function rate_ok(array $token): bool {
        $key   = self::window_key('ht_svc_rate_', $token, 60);
        $count = (int)get_transient($key);
        if ($count >= self::RATE_LIMIT) return false;
        set_transient($key, $count + 1, HOUR_IN_SECONDS);
        return true;
    }

    /** Transient key for the current fixed window of $minutes. */
    private static function window_key(string $prefix, array $token, int $minutes): string {
        $slot = intdiv(time(), $minutes * MINUTE_IN_SECONDS);
        return $prefix . (int)$token['id'] . '_' . $slot;
    }

    /** Local wall-clock time ("14:15") at which the current window ends. */
    private static function window_end(int $minutes): string {
        $len = $minutes * MINUTE_IN_SECONDS;
        return wp_date('H:i', (intdiv(time(), $len) + 1) * $len);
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
