<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'service'): ?>
    <?php
    $ht_tokens   = HT_Results_Service::get_tokens($tid);
    $ht_page_id  = (int)get_option('ht_service_page_id', 0);
    $ht_page_ok  = $ht_page_id && get_post_status($ht_page_id) === 'publish';
    ?>
    <div class="ht-tab-content">
        <h2>Ergebnisdienst</h2>
        <p class="description">
            Ergebnisse am Turniertag eintragen, <strong>ohne dass sich jemand in WordPress anmeldet</strong>.
            Jeder Link führt auf eine schlichte Handy-Seite, die nur die Spiele der zugeordneten Halle zeigt
            und ausschließlich Tore schreiben kann – kein Löschen, kein Verschieben, kein Zugriff auf andere Turniere.
        </p>

        <?php if (!$ht_page_ok): ?>
        <div class="notice notice-warning inline">
            <p>
                <strong>Noch keine Seite hinterlegt.</strong> Legen Sie eine WordPress-Seite an, setzen Sie dort
                den Shortcode <code>[ht_ergebnisdienst]</code> ein und wählen Sie sie unten aus. Erst dann
                funktionieren die Links.
            </p>
        </div>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ht-svc-pagepick">
            <?php wp_nonce_field('ht_save_service_page'); ?>
            <input type="hidden" name="action" value="ht_save_service_page">
            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
            <label for="ht-svc-page"><strong>Seite mit dem Shortcode:</strong></label>
            <?php
            wp_dropdown_pages([
                'name'              => 'service_page_id',
                'id'                => 'ht-svc-page',
                'selected'          => $ht_page_id,
                'show_option_none'  => '– keine gewählt –',
                'option_none_value' => 0,
            ]);
            ?>
            <button type="submit" class="button">Seite merken</button>
        </form>

        <h3>Links</h3>
        <?php if (empty($ht_tokens)): ?>
            <p>Noch keine Links angelegt.</p>
        <?php else: ?>
        <table class="wp-list-table widefat striped ht-table">
            <thead><tr>
                <th>Bezeichnung</th>
                <th>Halle</th>
                <th>PIN</th>
                <th>Link</th>
                <th>Zuletzt genutzt</th>
                <th style="width:220px">Aktionen</th>
            </tr></thead>
            <tbody>
                <?php foreach ($ht_tokens as $ht_t):
                    $ht_url = HT_Results_Service::entry_url($ht_t['token']); ?>
                <tr class="<?php echo empty($ht_t['active']) ? 'ht-token-off' : ''; ?>">
                    <td><strong><?php echo esc_html($ht_t['label'] ?: 'Ergebnisdienst'); ?></strong>
                        <?php if (empty($ht_t['active'])): ?>
                            <br><small class="ht-token-badge">gesperrt</small>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $ht_t['venue_name']
                            ? esc_html($ht_t['venue_name'])
                            : '<span class="ht-pending">alle Hallen</span>'; ?></td>
                    <td><?php echo $ht_t['pin'] !== ''
                            ? '<code>' . esc_html($ht_t['pin']) . '</code>'
                            : '<span class="ht-pending">ohne</span>'; ?></td>
                    <td>
                        <input type="text" class="ht-token-url" readonly
                               value="<?php echo esc_attr($ht_url); ?>"
                               onclick="this.select()">
                    </td>
                    <td>
                        <?php echo $ht_t['last_used_at']
                            ? esc_html(date_i18n('d.m. H:i', strtotime($ht_t['last_used_at'])))
                            : '<span class="ht-pending">nie</span>'; ?>
                    </td>
                    <td>
                        <a class="button button-small" target="_blank" rel="noopener"
                           href="<?php echo esc_url(add_query_arg(
                               ['page' => 'ht-tournament-new', 'id' => $tid, 'tab' => 'service',
                                'aushang' => (int)$ht_t['id']], admin_url('admin.php'))); ?>">Aushang</a>
                        <?php
                        $ht_acts = [
                            'ht_regen_token'  => ['Neuer Link', 'Der bisherige Link wird sofort ungültig. Fortfahren?'],
                            'ht_toggle_token' => [empty($ht_t['active']) ? 'Freigeben' : 'Sperren', ''],
                            'ht_delete_token' => ['Löschen', 'Link endgültig löschen?'],
                        ];
                        foreach ($ht_acts as $ht_a => $ht_meta): ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
                              <?php if ($ht_meta[1]): ?>onsubmit="return confirm('<?php echo esc_js($ht_meta[1]); ?>')"<?php endif; ?>>
                            <?php wp_nonce_field($ht_a); ?>
                            <input type="hidden" name="action" value="<?php echo esc_attr($ht_a); ?>">
                            <input type="hidden" name="id" value="<?php echo (int)$ht_t['id']; ?>">
                            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                            <button type="submit" class="button button-small<?php echo $ht_a === 'ht_delete_token' ? ' ht-danger-btn' : ''; ?>">
                                <?php echo esc_html($ht_meta[0]); ?>
                            </button>
                        </form>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <h3>Neuen Link anlegen</h3>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('ht_create_token'); ?>
            <input type="hidden" name="action" value="ht_create_token">
            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
            <table class="form-table">
                <tr>
                    <th><label>Bezeichnung</label></th>
                    <td><input name="label" type="text" class="regular-text"
                               placeholder="z.B. Kampfgericht Kreissporthalle">
                        <p class="description">Erscheint oben auf der Handy-Seite und im Protokoll.</p></td>
                </tr>
                <tr>
                    <th><label>Halle</label></th>
                    <td>
                        <select name="venue_id">
                            <option value="0">Alle Hallen (für die Turnierleitung)</option>
                            <?php foreach ($venues as $ht_v): ?>
                                <option value="<?php echo (int)$ht_v['id']; ?>"><?php echo esc_html($ht_v['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">
                            Ein Link je Halle hält die Liste kurz und begrenzt den Schaden, falls ein Link
                            weitergegeben wird.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label>PIN (optional)</label></th>
                    <td>
                        <input name="pin" type="text" inputmode="numeric" pattern="[0-9]*"
                               maxlength="8" class="small-text" placeholder="z.B. 4711">
                        <p class="description">
                            Nur Ziffern. Wird einmal je Gerät abgefragt und gilt dann bis zum Tagesende.
                            Sinnvoll, falls der Link auch außerhalb der Halle kursieren könnte.
                        </p>
                    </td>
                </tr>
            </table>
            <?php submit_button('Link anlegen', 'primary', 'submit', false); ?>
        </form>

        <?php
        // ---- Aushang zum Ausdrucken ----
        $ht_print = isset($_GET['aushang']) ? (int)$_GET['aushang'] : 0;
        if ($ht_print):
            foreach ($ht_tokens as $ht_t) {
                if ((int)$ht_t['id'] !== $ht_print) continue;
                $ht_url = HT_Results_Service::entry_url($ht_t['token']); ?>
        <div class="ht-aushang">
            <h2>Ergebnisdienst</h2>
            <p class="ht-aushang-scope"><?php echo esc_html($ht_t['label'] ?: 'Ergebnisdienst'); ?>
                <?php if ($ht_t['venue_name']): ?>&middot; <?php echo esc_html($ht_t['venue_name']); ?><?php endif; ?>
            </p>
            <ol class="ht-aushang-steps">
                <li>Diese Adresse im Handy-Browser öffnen:</li>
            </ol>
            <p class="ht-aushang-url"><?php echo esc_html($ht_url); ?></p>
            <?php if ($ht_t['pin'] !== ''): ?>
                <p class="ht-aushang-pin">PIN: <strong><?php echo esc_html($ht_t['pin']); ?></strong></p>
            <?php endif; ?>
            <ol class="ht-aushang-steps" start="2">
                <li>Spiel in der Liste suchen – oben stehen die offenen.</li>
                <li>Tore eintragen, <strong>Weiter</strong>, Ergebnis prüfen, <strong>Eintragen</strong>.</li>
            </ol>
            <p class="ht-aushang-foot">
                Bei Problemen: Turnierleitung ansprechen. Ein falsch eingetragenes Ergebnis lässt sich
                jederzeit korrigieren – einfach dasselbe Spiel erneut eintragen.
            </p>
            <p class="ht-aushang-qr">Platz für den QR-Code</p>
        </div>
        <p class="description" style="margin-top:8px">
            Zum Ausdrucken: Strg&nbsp;+&nbsp;P. Für einen QR-Code die Adresse oben in einen
            QR-Generator Ihrer Wahl geben und das Bild in das Feld kleben.
        </p>
        <?php break; }
        endif; ?>

        <?php $ht_log = HT_Results_Service::get_log($tid, 40); ?>
        <h3>Protokoll <small style="font-weight:normal">(letzte <?php echo count($ht_log); ?> Eingaben)</small></h3>
        <?php if (empty($ht_log)): ?>
            <p class="description">Noch keine Eingaben über den Ergebnisdienst.</p>
        <?php else: ?>
        <table class="wp-list-table widefat striped ht-table">
            <thead><tr>
                <th style="width:130px">Zeitpunkt</th>
                <th>Eingetragen von</th>
                <th>Spiel</th>
                <th style="width:80px">Ergebnis</th>
            </tr></thead>
            <tbody>
                <?php foreach ($ht_log as $ht_l): ?>
                <tr>
                    <td><?php echo esc_html(date_i18n('d.m. H:i', strtotime($ht_l['entered_at']))); ?></td>
                    <td><?php echo esc_html($ht_l['token_label'] ?: '–'); ?></td>
                    <td>Nr. <?php echo (int)$ht_l['match_number']; ?>
                        &middot; <?php echo esc_html(($ht_l['home_name'] ?? '?') . ' – ' . ($ht_l['away_name'] ?? '?')); ?></td>
                    <td><strong><?php echo (int)$ht_l['home_score']; ?>:<?php echo (int)$ht_l['away_score']; ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
