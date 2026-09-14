<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'basic'): ?>
    <div class="ht-tab-content">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('ht_save_tournament'); ?>
            <input type="hidden" name="action" value="ht_save_tournament">
            <?php if ($tid): ?><input type="hidden" name="id" value="<?php echo $tid; ?>"><?php endif; ?>
            <table class="form-table">
                <tr>
                    <th><label for="ht-name">Turniername *</label></th>
                    <td><input id="ht-name" name="name" type="text" class="regular-text" required
                               value="<?php echo esc_attr($tournament['name'] ?? ''); ?>"></td>
                </tr>
                <tr>
                    <th><label for="ht-desc">Beschreibung</label></th>
                    <td><textarea id="ht-desc" name="description" rows="3" class="large-text"><?php echo esc_textarea($tournament['description'] ?? ''); ?></textarea></td>
                </tr>
                <tr>
                    <th>Datum</th>
                    <td>
                        <label>Von&nbsp;
                            <input name="date_start" type="date" value="<?php echo esc_attr($tournament['date_start'] ?? ''); ?>">
                        </label>
                        &nbsp;
                        <label>Bis&nbsp;
                            <input name="date_end" type="date" value="<?php echo esc_attr($tournament['date_end'] ?? ''); ?>">
                        </label>
                    </td>
                </tr>
                <tr>
                    <th>Turnierzeit</th>
                    <td>
                        <label>Beginn&nbsp;
                            <input name="time_start" type="time" value="<?php echo esc_attr($tournament['time_start'] ?? ''); ?>">
                        </label>
                        &nbsp;
                        <label>Ende&nbsp;
                            <input name="time_end" type="time" value="<?php echo esc_attr($tournament['time_end'] ?? ''); ?>">
                        </label>
                        <p class="description">Gibt den geplanten Rahmen des Turniertags an.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ht-changeover">Umstellungspause</label></th>
                    <td>
                        <input id="ht-changeover" name="changeover_duration" type="number" min="0" max="60"
                               value="<?php echo (int)($tournament['changeover_duration'] ?? 10); ?>" class="small-text">
                        &nbsp;Minuten
                        <p class="description">Zeit zwischen zwei Spielen für den Mannschaftswechsel auf dem Feld. Wird beim automatischen Spielplan berücksichtigt.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ht-ref-rest">Pausenwunsch Schiedsrichter</label></th>
                    <td>
                        <input id="ht-ref-rest" name="referee_rest_minutes" type="number" min="0" max="240"
                               value="<?php echo (int)($tournament['referee_rest_minutes'] ?? 0); ?>" class="small-text">
                        &nbsp;Minuten
                        <p class="description">Pause zwischen zwei Einsätzen desselben Schiedsrichters. Ein <strong>Wunsch</strong>: Die Zuweisung bevorzugt ausgeruhte Schiris, besetzt das Spiel aber auch dann, wenn es nicht reicht – und nennt im Bericht Spiel und Person. 0 = egal.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ht-tiebreak">Wertung bei Punktgleichheit</label></th>
                    <td>
                        <?php $ht_tb = HT_Standings::normalise($tournament['tiebreak'] ?? null); ?>
                        <select id="ht-tiebreak" name="tiebreak">
                            <option value="head_to_head" <?php selected($ht_tb, 'head_to_head'); ?>>
                                Direkter Vergleich, dann Tordifferenz
                            </option>
                            <option value="goal_diff" <?php selected($ht_tb, 'goal_diff'); ?>>
                                Tordifferenz, dann direkter Vergleich
                            </option>
                        </select>
                        <p class="description">
                            Punkte entscheiden immer zuerst. Diese Einstellung legt fest, was bei
                            <strong>gleicher Punktzahl</strong> folgt. Sie gilt für alle Altersklassen
                            des Turniers und steht als Hinweis über jeder Tabelle im Frontend.
                            <br>
                            Stehen <strong>drei oder mehr</strong> Mannschaften gleich, entscheidet
                            beim direkten Vergleich eine Tabelle nur aus deren Spielen untereinander
                            (Punkte, dann Differenz, dann Tore) &ndash; sonst wäre „A schlägt B,
                            B schlägt C, C schlägt A“ nicht auflösbar. Solange nicht alle
                            Beteiligten gegeneinander gespielt haben, zählt die Tordifferenz.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ht-status">Status</label></th>
                    <td>
                        <select id="ht-status" name="status">
                            <option value="draft"    <?php selected($tournament['status'] ?? 'draft', 'draft'); ?>>Entwurf</option>
                            <option value="active"   <?php selected($tournament['status'] ?? '', 'active'); ?>>Aktiv</option>
                            <option value="finished" <?php selected($tournament['status'] ?? '', 'finished'); ?>>Abgeschlossen</option>
                        </select>
                    </td>
                </tr>
            </table>
            <?php submit_button($is_new ? 'Turnier erstellen' : 'Speichern'); ?>
        </form>

        <?php if ($tid): ?>
        <div class="ht-shortcode-box">
            <strong>Shortcodes für das Frontend:</strong><br>
            <code>[ht_turnier id="<?php echo $tid; ?>"]</code> – Vollständige Turnierübersicht<br>
            <code>[ht_spielplan id="<?php echo $tid; ?>"]</code> – Spielplan<br>
            <code>[ht_ergebnisse id="<?php echo $tid; ?>"]</code> – Ergebnisse<br>
            <code>[ht_tabelle id="<?php echo $tid; ?>"]</code> – Tabellen<br>
            <code>[ht_ablaufplan id="<?php echo $tid; ?>"]</code> – Ablaufplan: alle Spiele chronologisch, über alle Hallen und Altersklassen<br>
            <br>
            <strong>Mit Altersklassen-Filter:</strong><br>
            <code>[ht_spielplan id="<?php echo $tid; ?>" altersklasse="A-Jugend"]</code><br>
            <code>[ht_tabelle id="<?php echo $tid; ?>" altersklasse="B-Jugend"]</code><br>
            <br>
            <strong>Ablaufplan eingrenzen – für den Aushang in einer Halle:</strong><br>
            <code>[ht_ablaufplan id="<?php echo $tid; ?>" halle="<?php echo esc_attr($venues[0]['name'] ?? 'Hallenname'); ?>"]</code><br>
            <code>[ht_ablaufplan id="<?php echo $tid; ?>" datum="<?php echo esc_attr($tournament['date_start'] ?? '2026-09-05'); ?>"]</code>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
