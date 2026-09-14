<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'referees'): ?>
    <?php
    $ht_short = $tid ? HT_Referees::short_names($tid) : [];

    // How often each referee already appears in the current schedule.
    $ht_load = [];
    foreach ($matches as $ht_m) {
        foreach ([(int)($ht_m['referee_1_id'] ?? 0), (int)($ht_m['referee_2_id'] ?? 0)] as $ht_r) {
            if ($ht_r) $ht_load[$ht_r] = ($ht_load[$ht_r] ?? 0) + 1;
        }
    }

    $ht_ac_names = [];
    foreach ($age_categories as $ht_ac) $ht_ac_names[(int)$ht_ac['id']] = $ht_ac['name'];

    // Availability of one referee, keyed by day, for the edit button.
    $ht_avail_of = static function (int $rid) use ($referee_avail): array {
        $out = [];
        foreach ($referee_avail[$rid] ?? [] as $row) {
            $out[$row['date']] = [
                'from' => substr((string)$row['from'], 0, 5),
                'to'   => substr((string)$row['to'],   0, 5),
            ];
        }
        return $out;
    };

    $ht_rest = (int)($tournament['referee_rest_minutes'] ?? 0);
    ?>
    <div class="ht-tab-content">
        <h2>Schiedsrichter</h2>
        <p class="description">
            Die Zuteilung läuft <strong>nach</strong> dem Spielplan und verschiebt keine Anwurfzeit –
            sie entscheidet nur, wer pfeift. Sie lässt sich beliebig oft wiederholen.
        </p>

        <div class="ht-plan-panel">
            <div class="ht-plan-head">
                <strong>Schiedsrichter zuweisen</strong>
                <span class="ht-plan-sub">
                    Verteilt alle Spiele, deren Altersklasse Schiris vorsieht – ohne Doppeleinsatz,
                    mit wechselnden Mannschaften und gleichmäßiger Auslastung.
                </span>
            </div>
            <div class="ht-plan-body">
                <label class="ht-plan-opt">
                    <input type="checkbox" class="ht-ref-keep" checked>
                    Bereits gesetzte Schiris behalten
                </label>
                <button class="button button-primary ht-assign-referees" data-tournament-id="<?php echo $tid; ?>">
                    Schiedsrichter zuweisen
                </button>
                <span class="ht-plan-status"></span>
            </div>
            <div class="ht-plan-report" style="display:none"></div>

            <?php
            $ht_report = $tid ? get_option('ht_last_referee_report_' . $tid) : null;
            if (is_array($ht_report)):
            ?>
            <div class="ht-plan-report ht-plan-report-stored">
                <p class="ht-plan-line">
                    <strong>Letzte Zuteilung
                        <?php echo esc_html(date_i18n('d.m.Y H:i', strtotime($ht_report['time'] ?? 'now'))); ?>:</strong>
                    <?php echo (int)($ht_report['assigned'] ?? 0); ?> Spiele besetzt<?php
                        if (!empty($ht_report['unassigned'])) {
                            echo ', <span class="ht-plan-warn">' . (int)$ht_report['unassigned'] . ' offen</span>';
                        }
                    ?>.
                </p>
                <?php foreach ((array)($ht_report['warnings'] ?? []) as $ht_w): ?>
                    <p class="ht-plan-line ht-plan-warn"><?php echo esc_html($ht_w); ?></p>
                <?php endforeach; ?>
                <?php foreach ((array)($ht_report['notes'] ?? []) as $ht_n): ?>
                    <p class="ht-plan-line"><?php echo esc_html($ht_n); ?></p>
                <?php endforeach; ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:6px">
                    <?php wp_nonce_field('ht_dismiss_referee_report'); ?>
                    <input type="hidden" name="action" value="ht_dismiss_referee_report">
                    <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                    <button type="submit" class="button button-small">Bericht ausblenden</button>
                </form>
            </div>
            <?php endif; ?>

            <p class="description" style="margin:6px 0 0">
                Pausenwunsch aktuell <strong><?php echo $ht_rest; ?>&nbsp;min</strong>
                (<a href="<?php echo esc_url(admin_url("admin.php?page=ht-tournament-new&id=$tid&tab=basic")); ?>">Grunddaten</a>).
                Der Wunsch wird bevorzugt, aber nicht erzwungen: Lässt er sich nicht einhalten, wird trotzdem
                besetzt und der Bericht nennt Spiel und Person.
                <br>
                Ob eine Altersklasse einzeln oder im Gespann gepfiffen wird, steht unter
                <a href="<?php echo esc_url(admin_url("admin.php?page=ht-tournament-new&id=$tid&tab=age_categories")); ?>">Altersklassen</a>
                („Schiris pro Spiel“).
            </p>
        </div>

        <?php if (!empty($referees)): ?>
        <table class="wp-list-table widefat striped ht-table">
            <thead><tr>
                <th>Name</th>
                <th>Verein</th>
                <th>Gespann</th>
                <th>Altersklassen</th>
                <th>Verfügbar</th>
                <th>Einsätze</th>
                <th>Aktionen</th>
            </tr></thead>
            <tbody>
                <?php foreach ($referees as $r):
                    $rid       = (int)$r['id'];
                    $r_acs     = $referee_acs[$rid] ?? [];
                    $r_avail   = $ht_avail_of($rid);
                    $partner   = null;
                    if (!empty($r['crew_id'])) {
                        foreach ($referees as $other) {
                            if ((int)$other['id'] !== $rid && (int)($other['crew_id'] ?? 0) === (int)$r['crew_id']) {
                                $partner = $other;
                                break;
                            }
                        }
                    }
                ?>
                <tr>
                    <td>
                        <strong><?php echo esc_html($ht_short[$rid] ?? $r['name']); ?></strong>
                        <?php if (trim((string)$r['name']) !== ($ht_short[$rid] ?? '')): ?>
                            <br><small class="ht-pending"><?php echo esc_html($r['name']); ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $r['club'] ? esc_html($r['club']) : '<span class="ht-pending">—</span>'; ?></td>
                    <td>
                        <?php if ($partner): ?>
                            mit <strong><?php echo esc_html($ht_short[(int)$partner['id']] ?? $partner['name']); ?></strong>
                        <?php else: ?>
                            <span class="ht-pending">Einzelschiri</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r_acs):
                            $names = [];
                            foreach ($r_acs as $acid) if (isset($ht_ac_names[$acid])) $names[] = $ht_ac_names[$acid];
                            echo esc_html(implode(', ', $names));
                        else: ?>
                            <span class="ht-plan-warn">keine – wird nie eingeteilt</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (empty($r_avail)): ?>
                            <span class="ht-pending">ganztägig</span>
                        <?php else: foreach ($r_avail as $d => $w): ?>
                            <div><small>
                                <?php echo esc_html(date_i18n('d.m.', strtotime($d))); ?>
                                <?php echo ($w['from'] || $w['to'])
                                    ? esc_html(($w['from'] ?: '—') . '–' . ($w['to'] ?: '—'))
                                    : 'ganztägig'; ?>
                            </small></div>
                        <?php endforeach; endif; ?>
                    </td>
                    <td><?php echo (int)($ht_load[$rid] ?? 0); ?></td>
                    <td>
                        <button class="button button-small ht-edit-referee"
                                data-id="<?php echo $rid; ?>"
                                data-first="<?php echo esc_attr($r['first_name'] ?? ''); ?>"
                                data-last="<?php echo esc_attr($r['last_name'] ?? ''); ?>"
                                data-club="<?php echo esc_attr($r['club'] ?? ''); ?>"
                                data-note="<?php echo esc_attr($r['note'] ?? ''); ?>"
                                data-partner="<?php echo $partner ? (int)$partner['id'] : 0; ?>"
                                data-acs="<?php echo esc_attr(implode(',', $r_acs)); ?>"
                                data-avail="<?php echo esc_attr(wp_json_encode($r_avail)); ?>">
                            Bearbeiten
                        </button>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
                              onsubmit="return confirm('Schiedsrichter wirklich löschen? Bereits gesetzte Einteilungen werden entfernt.')">
                            <?php wp_nonce_field('ht_delete_referee'); ?>
                            <input type="hidden" name="action" value="ht_delete_referee">
                            <input type="hidden" name="id" value="<?php echo $rid; ?>">
                            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                            <button type="submit" class="button button-small ht-danger-btn">Löschen</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin:10px 0">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                  onsubmit="return confirm('Alle Schiri-Einteilungen des Turniers entfernen? Die Personen bleiben erhalten.')">
                <?php wp_nonce_field('ht_clear_referees'); ?>
                <input type="hidden" name="action" value="ht_clear_referees">
                <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                <button type="submit" class="button button-small ht-danger-btn">Alle Einteilungen leeren</button>
            </form>
        </div>
        <?php else: ?>
        <p>Noch keine Schiedsrichter angelegt.</p>
        <?php endif; ?>

        <h3 id="ht-referee-form-title">Neuer Schiedsrichter</h3>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ht-referee-form">
            <?php wp_nonce_field('ht_save_referee'); ?>
            <input type="hidden" name="action" value="ht_save_referee">
            <input type="hidden" name="id" value="" id="ht-ref-id">
            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
            <table class="form-table">
                <tr>
                    <th><label>Name *</label></th>
                    <td>
                        <input name="first_name" id="ht-ref-first" type="text" placeholder="Vorname" class="regular-text" style="max-width:180px">
                        <input name="last_name"  id="ht-ref-last"  type="text" placeholder="Nachname" class="regular-text" style="max-width:180px" required>
                        <p class="description">
                            Im Spielplan erscheint nur der Nachname. Gibt es ihn im Turnier zweimal,
                            wird bei beiden der Vorname mitgeschrieben.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label>Verein</label></th>
                    <td><input name="club" id="ht-ref-club" type="text" class="regular-text"></td>
                </tr>
                <tr>
                    <th><label>Gespannpartner</label></th>
                    <td>
                        <select name="partner_id" id="ht-ref-partner">
                            <option value="0">– Einzelschiri –</option>
                            <?php foreach ($referees as $r): ?>
                                <option value="<?php echo (int)$r['id']; ?>" class="ht-ref-opt" data-id="<?php echo (int)$r['id']; ?>">
                                    <?php echo esc_html($r['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">
                            Fester Partner: Die beiden werden in Altersklassen mit „Gespann“ immer zusammen
                            eingeteilt und nie getrennt. War der Gewählte vorher mit jemand anderem im Gespann,
                            wird das alte Gespann aufgelöst.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th>Altersklassen *</th>
                    <td>
                        <?php if (empty($age_categories)): ?>
                            <span class="ht-pending">Zuerst Altersklassen anlegen.</span>
                        <?php else: foreach ($age_categories as $ac): ?>
                            <label class="ht-inline-check">
                                <input type="checkbox" name="age_category_ids[]" class="ht-ref-ac"
                                       value="<?php echo (int)$ac['id']; ?>">
                                <?php echo esc_html($ac['name']); ?>
                                <?php if ((int)($ac['referee_count'] ?? 0) === 0): ?>
                                    <small class="ht-pending">(keine Schiris)</small>
                                <?php endif; ?>
                            </label>
                        <?php endforeach; endif; ?>
                        <p class="description">
                            Nur freigegebene Altersklassen werden zugeteilt. Mehrfachauswahl ist ausdrücklich
                            vorgesehen – ein Doppeleinsatz zur gleichen Zeit ist dabei ausgeschlossen.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th>Verfügbarkeit</th>
                    <td>
                        <?php if (empty($tournament_days)): ?>
                            <span class="ht-pending">Erst Turnierdatum in den Grunddaten setzen.</span>
                        <?php else: ?>
                            <table class="ht-avail-table">
                                <?php foreach ($tournament_days as $day): ?>
                                <tr>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="avail_day[<?php echo esc_attr($day); ?>]"
                                                   class="ht-avail-day" value="1" checked
                                                   data-day="<?php echo esc_attr($day); ?>">
                                            <strong><?php echo esc_html(date_i18n('D, d.m.Y', strtotime($day))); ?></strong>
                                        </label>
                                    </td>
                                    <td>
                                        von <input type="time" name="avail_from[<?php echo esc_attr($day); ?>]"
                                                   class="ht-avail-from" data-day="<?php echo esc_attr($day); ?>">
                                        bis <input type="time" name="avail_to[<?php echo esc_attr($day); ?>]"
                                                   class="ht-avail-to" data-day="<?php echo esc_attr($day); ?>">
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </table>
                            <p class="description">
                                Haken weg = an diesem Tag nicht da. Haken gesetzt und Zeiten leer = ganztägig.
                                Ein Spiel wird nur zugeteilt, wenn es <strong>vollständig</strong> in das Fenster passt.
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th><label>Notiz</label></th>
                    <td><textarea name="note" id="ht-ref-note" rows="2" class="regular-text"></textarea></td>
                </tr>
            </table>
            <?php submit_button('Schiedsrichter speichern', 'primary', 'submit', false); ?>
            <button type="button" class="button" id="ht-referee-reset">Zurücksetzen</button>
        </form>
    </div>
    <?php endif; ?>
