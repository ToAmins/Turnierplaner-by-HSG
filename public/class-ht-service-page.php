<?php
defined('ABSPATH') || exit;

/**
 * Public results-entry page: [ht_ergebnisdienst]
 *
 * Deliberately a plain HTML form with no JavaScript. Sports halls have poor
 * mobile coverage, and a form that posts and reloads either works or shows an
 * error — unlike a script that silently hangs on a flaky connection.
 *
 * Flow: token check → optional PIN → match list → confirmation → saved.
 * The confirmation step exists because entering "12:3" instead of "1:23" on a
 * phone keyboard is easy and the correction is not.
 */
class HT_Service_Page {

    /** Shown when a goal field was left empty or holds something else. */
    private const SCORE_HINT = 'Bitte beide Torzahlen eintragen – nur Ziffern.';

    public function __construct() {
        add_shortcode('ht_ergebnisdienst', [$this, 'render']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(): void {
        wp_register_style('ht-service', HT_PLUGIN_URL . 'public/css/ht-service.css', [], HT_VERSION);
    }

    public function render($atts = []): string {
        wp_enqueue_style('ht-service');

        $reason = '';
        $token  = HT_Results_Service::find_token((string)($_REQUEST['t'] ?? ''), $reason);
        if (!$token) {
            [$title, $body] = $this->dead_link($reason);
            return $this->shell($title, $body);
        }

        $tournament = HT_Database::get_tournament((int)$token['tournament_id']);
        if (!$tournament) {
            return $this->shell('Turnier nicht gefunden', '<p>Bitte bei der Turnierleitung melden.</p>');
        }

        // ---- PIN -----------------------------------------------------------
        if (!HT_Results_Service::pin_ok($token)) {
            return $this->pin_form($token, $tournament);
        }

        // ---- Actions -------------------------------------------------------
        $notice = '';
        $action = sanitize_key($_POST['ht_action'] ?? '');

        if ($action === 'confirm') {
            return $this->confirm_form($token, $tournament);
        }

        if ($action === 'save') {
            $match_id = (int)($_POST['match_id'] ?? 0);
            $home     = $this->score('home_score');
            $away     = $this->score('away_score');

            if ($home === null || $away === null) {
                $notice = $this->note('bad', self::SCORE_HINT);
            } else {
                $error  = HT_Results_Service::save_score($token, $match_id, $home, $away);
                $notice = $error === ''
                    ? $this->note('ok', 'Ergebnis gespeichert: <strong>' . esc_html("$home : $away") . '</strong>')
                    : $this->note('bad', esc_html($error));
            }
        }

        return $this->list_view($token, $tournament, $notice);
    }

    // -------------------------------------------------------------------------
    // Views
    // -------------------------------------------------------------------------

    private function pin_form(array $token, array $tournament): string {
        $notice = '';

        if (sanitize_key($_POST['ht_action'] ?? '') === 'pin') {
            $given = preg_replace('/\D/', '', (string)($_POST['pin'] ?? ''));
            $error = HT_Results_Service::check_pin($token, $given);
            if ($error === '') {
                // Valid for the rest of the day on this device only.
                setcookie(
                    HT_Results_Service::pin_cookie_name($token),
                    HT_Results_Service::pin_proof($token),
                    ['expires' => time() + 14 * HOUR_IN_SECONDS, 'path' => '/',
                     'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']
                );
                // Reload so the cookie is present on the next request.
                return $this->shell(
                    'Angemeldet',
                    '<p>PIN akzeptiert.</p><p><a class="ht-svc-btn" href="'
                    . esc_url(HT_Results_Service::entry_url($token['token'])) . '">Weiter zu den Spielen</a></p>'
                );
            }
            $notice = $this->note('bad', esc_html($error));
        }

        $body = $notice . '<form method="post" class="ht-svc-pin">'
              . $this->hidden($token)
              . '<input type="hidden" name="ht_action" value="pin">'
              . '<label for="ht-pin">PIN eingeben</label>'
              . '<input id="ht-pin" name="pin" type="text" inputmode="numeric" pattern="[0-9]*" '
              . 'autocomplete="off" required>'
              . '<button type="submit" class="ht-svc-btn">Weiter</button>'
              . '</form>';

        return $this->shell(esc_html($tournament['name']), $body, $token);
    }

    private function confirm_form(array $token, array $tournament): string {
        $match_id = (int)($_POST['match_id'] ?? 0);
        $home     = $this->score('home_score');
        $away     = $this->score('away_score');

        $match = HT_Results_Service::get_match_for($token, $match_id);
        if (!$match || $home === null || $away === null) {
            return $this->list_view($token, $tournament, $this->note('bad', self::SCORE_HINT));
        }

        $winner = $home === $away
            ? 'Unentschieden'
            : 'Sieg für ' . ($home > $away ? $match['home_team_name'] : $match['away_team_name']);

        $body = '<div class="ht-svc-confirm">'
              . '<p class="ht-svc-confirm-lead">Bitte prüfen:</p>'
              . '<p class="ht-svc-pairing">' . esc_html($match['home_team_name'])
              . ' <span class="ht-svc-vs">gegen</span> ' . esc_html($match['away_team_name']) . '</p>'
              . '<p class="ht-svc-score">' . esc_html("$home : $away") . '</p>'
              . '<p class="ht-svc-winner">' . esc_html($winner) . '</p>'
              . '<form method="post">'
              . $this->hidden($token)
              . '<input type="hidden" name="ht_action" value="save">'
              . '<input type="hidden" name="match_id" value="' . (int)$match_id . '">'
              . '<input type="hidden" name="home_score" value="' . (int)$home . '">'
              . '<input type="hidden" name="away_score" value="' . (int)$away . '">'
              . '<button type="submit" class="ht-svc-btn ht-svc-btn-go">Eintragen</button>'
              . '</form>'
              . '<p><a class="ht-svc-back" href="'
              . esc_url(HT_Results_Service::entry_url($token['token'])) . '">Zurück ohne Speichern</a></p>'
              . '</div>';

        return $this->shell(esc_html($tournament['name']), $body, $token);
    }

    private function list_view(array $token, array $tournament, string $notice): string {
        $matches = HT_Results_Service::matches_for($token);

        if (empty($matches)) {
            return $this->shell(esc_html($tournament['name']),
                $notice . '<p class="ht-svc-empty">Zurzeit ist kein Spiel zur Eingabe offen. '
                . 'Spiele erscheinen hier, sobald ihre Anwurfzeit erreicht ist.</p>', $token);
        }

        $open = array_filter($matches, fn($m) => $m['status'] !== 'finished');
        $done = array_filter($matches, fn($m) => $m['status'] === 'finished');

        $body = $notice;

        if ($open) {
            $body .= '<h2 class="ht-svc-h">Offen</h2>';
            foreach ($open as $m) $body .= $this->match_card($token, $m, false);
        }
        if ($done) {
            $body .= '<h2 class="ht-svc-h ht-svc-h-done">Bereits eingetragen</h2>'
                   . '<p class="ht-svc-hint">Eine Korrektur überschreibt das bisherige Ergebnis.</p>';
            foreach (array_slice($done, 0, 12) as $m) $body .= $this->match_card($token, $m, true);
        }

        return $this->shell(esc_html($tournament['name']), $body, $token);
    }

    private function match_card(array $token, array $m, bool $done): string {
        $label = $m['match_label'] ?: ($m['group_name'] ?: '');
        $time  = $m['scheduled_time'] ? substr($m['scheduled_time'], 0, 5) : '';

        $meta = '<span class="ht-svc-no">Nr. ' . (int)$m['match_number'] . '</span>'
              . ($time  ? '<span class="ht-svc-time">' . esc_html($time) . '</span>' : '')
              . ($label ? '<span class="ht-svc-tag">' . esc_html($label) . '</span>' : '')
              . '<span class="ht-svc-ac">' . esc_html($m['age_category_name']) . '</span>';

        $current = $done ? ' value="' . (int)$m['home_score'] . '"' : '';
        $currenA = $done ? ' value="' . (int)$m['away_score'] . '"' : '';

        return '<form method="post" class="ht-svc-card' . ($done ? ' is-done' : '') . '">'
             . $this->hidden($token)
             . '<input type="hidden" name="ht_action" value="confirm">'
             . '<input type="hidden" name="match_id" value="' . (int)$m['id'] . '">'
             . '<div class="ht-svc-meta">' . $meta . '</div>'
             . '<div class="ht-svc-teams">'
             . '<span class="ht-svc-team">' . esc_html($m['home_team_name']) . '</span>'
             . '<span class="ht-svc-team">' . esc_html($m['away_team_name']) . '</span>'
             . '</div>'
             . '<div class="ht-svc-entry">'
             . '<input name="home_score" type="text" inputmode="numeric" pattern="[0-9]*" '
             . 'maxlength="3" aria-label="Tore Heim"' . $current . '>'
             . '<span class="ht-svc-colon">:</span>'
             . '<input name="away_score" type="text" inputmode="numeric" pattern="[0-9]*" '
             . 'maxlength="3" aria-label="Tore Gast"' . $currenA . '>'
             . '<button type="submit" class="ht-svc-btn">' . ($done ? 'Ändern' : 'Weiter') . '</button>'
             . '</div>'
             . '</form>';
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * A goal count from the form, or null when the field was empty or holds
     * something that is not a number.
     *
     * `(int)''` is 0, so an empty field used to sail through as a typed zero:
     * the confirmation showed "0 : 0" and saving it looked like a deliberate
     * entry. An unsubmitted result must stay unsubmitted.
     */
    private function score(string $key): ?int {
        $raw = trim((string)($_POST[$key] ?? ''));
        if ($raw === '' || !ctype_digit($raw)) return null;
        return (int)$raw;
    }

    /** Title and text for a link that does not (or no longer) work. */
    private function dead_link(string $reason): array {
        if ($reason === 'expired') {
            return ['Turnier beendet',
                '<p>Dieses Turnier ist vorbei – der Ergebnis-Link gilt nur bis '
                . HT_Results_Service::VALID_DAYS_AFTER_END . ' Tage danach.</p>'
                . '<p>Korrekturen trägt die Turnierleitung jetzt direkt in WordPress ein.</p>'];
        }
        if ($reason === 'blocked') {
            return ['Link gesperrt',
                '<p>Dieser Ergebnis-Link wurde von der Turnierleitung gesperrt. '
                . 'Bitte dort melden.</p>'];
        }
        return ['Link ungültig',
            '<p>Dieser Ergebnis-Link ist nicht (mehr) gültig. Bitte bei der Turnierleitung melden.</p>'];
    }

    private function hidden(array $token): string {
        return '<input type="hidden" name="t" value="' . esc_attr($token['token']) . '">';
    }

    private function note(string $kind, string $html): string {
        return '<p class="ht-svc-note ht-svc-note-' . esc_attr($kind) . '">' . $html . '</p>';
    }

    private function shell(string $title, string $body, ?array $token = null): string {
        $scope = '';
        if ($token) {
            $scope = '<p class="ht-svc-scope">'
                   . esc_html($token['label'] !== '' ? $token['label'] : 'Ergebnisdienst')
                   . '</p>';
        }
        return '<div class="ht-svc">'
             . '<header class="ht-svc-head"><h1>' . $title . '</h1>' . $scope . '</header>'
             . $body
             . '</div>';
    }
}
