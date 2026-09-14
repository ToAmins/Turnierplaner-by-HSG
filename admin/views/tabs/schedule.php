<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'schedule'): ?>
    <?php
    // Collisions are computed once per page load and reused per row below.
    $collisions     = $tid ? HT_Database::get_collisions($tid) : ['venue' => [], 'team' => [], 'referee' => [], 'all' => []];
    $collision_ids  = $collisions['all'];
    $collision_set  = array_flip($collision_ids);
    $has_collisions = !empty($collision_ids);
    $ht_short       = $tid ? HT_Referees::short_names($tid) : [];
    ?>
    <div class="ht-tab-content">
        <h2>Spielplan</h2>

        <?php $ht_rev = !empty($tournament['revision_active']); ?>
        <div class="ht-revision-panel<?php echo $ht_rev ? ' is-active' : ''; ?>">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('ht_set_revision'); ?>
                <input type="hidden" name="action" value="ht_set_revision">
                <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                <input type="hidden" name="return_tab" value="schedule">
                <label class="ht-revision-toggle">
                    <input type="checkbox" name="revision_active" value="1" <?php checked($ht_rev); ?>>
                    <strong>Spielplan wird gerade überarbeitet</strong>
                </label>
                <input type="text" name="revision_note" class="regular-text" maxlength="255"
                       value="<?php echo esc_attr($tournament['revision_note'] ?? ''); ?>"
                       placeholder="Eigener Hinweistext (optional)">
                <button type="submit" class="button<?php echo $ht_rev ? '' : ' button-primary'; ?>">Übernehmen</button>
                <p class="description">
                    Solange der Haken gesetzt ist, steht über jedem Spielplan im Frontend ein Hinweis, und
                    alle noch <strong>nicht gespielten</strong> Spiele sind rot markiert. Gespielte bleiben
                    normal &ndash; an ihnen ändert sich nichts mehr. Ohne eigenen Text erscheint:
                    „<?php echo esc_html(HT_Database::revision_note([])); ?>“
                </p>
            </form>
        </div>

        <div class="ht-plan-panel">
            <div class="ht-plan-head">
                <strong>Gesamtspielplan generieren</strong>
                <span class="ht-plan-sub">Plant alle Altersklassen, Gruppen und Hallen gemeinsam – kollisionsfrei und mit Hallenwechsel.</span>
            </div>
            <div class="ht-plan-body">
                <label class="ht-plan-opt">
                    <input type="checkbox" class="ht-plan-keep" checked>
                    Bereits gespielte Spiele behalten
                </label>
                <button class="button button-primary ht-plan-tournament" data-tournament-id="<?php echo $tid; ?>">
                    Gesamtspielplan generieren
                </button>
                <span class="ht-plan-status"></span>
            </div>
            <div class="ht-plan-report" style="display:none"></div>

            <?php
            // The AJAX report vanishes on reload, so the last run is kept and
            // shown until it is dismissed.
            $ht_report = $tid ? get_option('ht_last_plan_report_' . $tid) : null;
            if (is_array($ht_report) && !empty($ht_report['warnings'])):
            ?>
            <div class="ht-plan-report ht-plan-report-stored">
                <p class="ht-plan-line">
                    <strong>Letzte Planung
                        <?php echo esc_html(date_i18n('d.m.Y H:i', strtotime($ht_report['time'] ?? 'now'))); ?>:</strong>
                    <?php echo (int)($ht_report['placed'] ?? 0); ?> Spiele geplant<?php
                        if (!empty($ht_report['unplaced'])) {
                            echo ', <span class="ht-plan-warn">' . (int)$ht_report['unplaced'] . ' nicht platziert</span>';
                        }
                    ?>.
                </p>
                <?php foreach ((array)$ht_report['warnings'] as $ht_w): ?>
                    <p class="ht-plan-line"><?php echo esc_html($ht_w); ?></p>
                <?php endforeach; ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:6px">
                    <?php wp_nonce_field('ht_dismiss_plan_report'); ?>
                    <input type="hidden" name="action" value="ht_dismiss_plan_report">
                    <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                    <button type="submit" class="button button-small">Bericht ausblenden</button>
                </form>
            </div>
            <?php endif; ?>
            <p class="description" style="margin:6px 0 0">
                Ersetzt den kompletten Spielplan des Turniers. Voraussetzung: Teams sind den Gruppen zugewiesen
                (Reiter „Gruppen“) und es ist mindestens eine Halle angelegt.
                Einzelne Gruppen lassen sich weiterhin unter „Gruppen“ separat generieren.
            </p>
        </div>

        <p class="description">
            <strong>Bearbeiten</strong> = Zeit, Teams, Gruppe, Bezeichnung, Halle oder Schiri einer Zeile ändern.<br>
            <strong>Kaskade</strong> = alle nachfolgenden Spiele der Altersklasse zeitlich mitverschieben.<br>
            <strong>Spielplan leeren</strong> = alle Spiele einer Altersklasse löschen (inkl. bereits eingetragener Ergebnisse).<br>
            <strong>Nur diese Altersklasse neu planen</strong> = Paarungen dieser Altersklasse neu bilden und
            in die Lücken legen, die die übrigen Altersklassen frei lassen. Deren Spiele bleiben auf ihrer Zeit
            und in ihrer Halle. Danach werden die Spielnummern des gesamten Turniers wieder fortlaufend vergeben.
        </p>

        <?php if ($has_collisions): ?>
        <div class="notice notice-error inline ht-collision-notice">
            <p><strong>⚠ Terminkonflikt erkannt!</strong> Die betroffenen Zeilen sind <span class="ht-collision-badge">rot</span> markiert.</p>
            <ul style="margin:4px 0 8px 18px;list-style:disc">
                <?php if ($collisions['venue']): ?>
                    <li><strong><?php echo count($collisions['venue']); ?></strong> Spiel(e) belegen dieselbe Halle zur gleichen Zeit.</li>
                <?php endif; ?>
                <?php if ($collisions['team']): ?>
                    <li><strong><?php echo count($collisions['team']); ?></strong> Spiel(e) setzen dieselbe Mannschaft gleichzeitig ein.</li>
                <?php endif; ?>
                <?php if ($collisions['referee']): ?>
                    <li><strong><?php echo count($collisions['referee']); ?></strong> Spiel(e) setzen denselben Schiedsrichter gleichzeitig ein.</li>
                <?php endif; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if (empty($matches)): ?>
            <p>Noch keine Spiele vorhanden. Nutzen Sie oben den <strong>Gesamtspielplan</strong> oder generieren Sie einzelne Gruppen unter „Gruppen“.</p>
        <?php else:
            // Group by age category; preserve AC sort order
            $by_ac_id = [];
            foreach ($matches as $m) $by_ac_id[(int)$m['age_category_id']][] = $m;
            foreach ($age_categories as $ac):
                if (!isset($by_ac_id[(int)$ac['id']])) continue;
                $ac_matches = $by_ac_id[(int)$ac['id']];
        ?>
        <div class="ht-schedule-ac-block">
            <div class="ht-schedule-ac-header">
                <h3><?php echo esc_html($ac['name']); ?>
                    <small>(<?php echo count($ac_matches); ?> Spiele)</small>
                </h3>
                <div class="ht-ac-actions">
                    <label class="ht-plan-opt" title="Spiele mit Ergebnis bleiben unangetastet">
                        <input type="checkbox" class="ht-replan-keep" checked> Gespielte behalten
                    </label>
                    <button class="button button-small button-primary ht-replan-ac"
                            data-tournament-id="<?php echo $tid; ?>"
                            data-ac-id="<?php echo (int)$ac['id']; ?>"
                            data-ac-name="<?php echo esc_attr($ac['name']); ?>">
                        Nur diese Altersklasse neu planen
                    </button>
                    <span class="ht-replan-status"></span>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                          onsubmit="return confirm('Alle Spiele von «<?php echo esc_js($ac['name']); ?>» wirklich löschen? Bereits eingetragene Ergebnisse gehen verloren.')">
                        <?php wp_nonce_field('ht_delete_matches_by_ac'); ?>
                        <input type="hidden" name="action" value="ht_delete_matches_by_ac">
                        <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                        <input type="hidden" name="age_category_id" value="<?php echo (int)$ac['id']; ?>">
                        <button type="submit" class="button button-small ht-danger-btn">
                            Spielplan dieser Altersklasse leeren
                        </button>
                    </form>
                </div>
            </div>

            <table class="wp-list-table widefat striped ht-table ht-schedule-edit-table">
                <thead><tr>
                    <th style="width:36px">Nr.</th>
                    <th style="width:96px">Datum</th>
                    <th style="width:62px">Zeit</th>
                    <th style="width:90px">Gruppe</th>
                    <th style="width:110px">Bezeichnung</th>
                    <th>Heim</th>
                    <th style="width:52px">Erg.</th>
                    <th>Gast</th>
                    <th style="width:100px">Halle</th>
                    <th style="width:120px">Schiri</th>
                    <th style="width:180px">Aktion</th>
                </tr></thead>
                <tbody>
                    <?php
                    $ht_need = (int)($ac['referee_count'] ?? 0);
                    foreach ($ac_matches as $m):
                        $is_collision = isset($collision_set[(int)$m['id']]);
                        $ht_ref_label = HT_Referees::label_for_match($m, $ht_short);
                        $row_class    = implode(' ', array_filter([
                            'ht-match-row',
                            $m['status'] === 'finished' ? 'ht-row-finished' : '',
                            $is_collision ? 'ht-has-collision' : '',
                        ]));
                    ?>
                    <tr class="<?php echo esc_attr($row_class); ?>"
                        data-match-id="<?php echo (int)$m['id']; ?>"
                        data-date="<?php echo esc_attr($m['scheduled_date'] ?? ''); ?>"
                        data-time="<?php echo esc_attr($m['scheduled_time'] ? substr($m['scheduled_time'],0,5) : ''); ?>"
                        data-home-id="<?php echo (int)($m['home_team_id'] ?? 0); ?>"
                        data-away-id="<?php echo (int)($m['away_team_id'] ?? 0); ?>"
                        data-venue-id="<?php echo (int)($m['venue_id'] ?? 0); ?>"
                        data-label="<?php echo esc_attr($m['match_label'] ?? ''); ?>"
                        data-ref-need="<?php echo $ht_need; ?>"
                        data-ref1-id="<?php echo (int)($m['referee_1_id'] ?? 0); ?>"
                        data-ref2-id="<?php echo (int)($m['referee_2_id'] ?? 0); ?>"
                        data-group-id="<?php echo (int)($m['group_id'] ?? 0); ?>"
                        data-phase="<?php echo esc_attr($m['phase'] ?? 'group'); ?>"
                        data-ac-id="<?php echo (int)$m['age_category_id']; ?>">
                        <td class="ht-d ht-d-no">
                            <?php echo (int)$m['match_number']; ?>
                            <?php if ($is_collision):
                                $kinds = [];
                                if (in_array((int)$m['id'], $collisions['venue'], true))   $kinds[] = 'Halle doppelt belegt';
                                if (in_array((int)$m['id'], $collisions['team'], true))    $kinds[] = 'Mannschaft spielt gleichzeitig woanders';
                                if (in_array((int)$m['id'], $collisions['referee'], true)) $kinds[] = 'Schiedsrichter doppelt eingeteilt';
                            ?>
                            <span class="ht-collision-icon" title="<?php echo esc_attr(implode(' · ', $kinds)); ?>">⚠</span>
                            <?php endif; ?>
                        </td>
                        <td class="ht-d ht-d-date"><?php echo $m['scheduled_date'] ? esc_html(date_i18n('d.m.Y', strtotime($m['scheduled_date']))) : '—'; ?></td>
                        <td class="ht-d ht-d-time"><?php echo $m['scheduled_time'] ? esc_html(substr($m['scheduled_time'],0,5)) : '—'; ?></td>
                        <td class="ht-d ht-d-group"><?php
                            if (!empty($m['group_name'])) {
                                echo esc_html($m['group_name']);
                                if (!empty($m['is_manual'])) echo ' <small class="ht-pending">manuell</small>';
                            } elseif (!empty($m['is_manual'])) {
                                echo '<span class="ht-plan-warn" title="Zählt in keiner Tabelle – über „Bearbeiten“ eine Gruppe zuweisen">manuell, ohne Gruppe</span>';
                            } else {
                                echo esc_html($m['phase']);
                            }
                        ?></td>
                        <td class="ht-d ht-d-label"><?php echo $m['match_label'] ? esc_html($m['match_label']) : '<span class="ht-pending">—</span>'; ?></td>
                        <td class="ht-d ht-d-home"><?php echo $m['home_team_name'] ? esc_html($m['home_team_name']) : ($m['home_placeholder'] ? '<em>'.esc_html($m['home_placeholder']).'</em>' : '<span class="ht-tbd">—</span>'); ?></td>
                        <td class="ht-d ht-d-score">
                            <?php echo $m['status'] === 'finished'
                                ? '<strong>'.esc_html($m['home_score'].':'.$m['away_score']).'</strong>'
                                : '<span class="ht-pending">–</span>'; ?>
                        </td>
                        <td class="ht-d ht-d-away"><?php echo $m['away_team_name'] ? esc_html($m['away_team_name']) : ($m['away_placeholder'] ? '<em>'.esc_html($m['away_placeholder']).'</em>' : '<span class="ht-tbd">—</span>'); ?></td>
                        <td class="ht-d ht-d-venue"><?php echo esc_html($m['venue_name'] ?? '—'); ?></td>
                        <td class="ht-d ht-d-ref"><?php
                            if ($ht_need < 1) {
                                echo '<span class="ht-pending">—</span>';
                            } elseif ($ht_ref_label !== '') {
                                echo esc_html($ht_ref_label);
                            } else {
                                echo '<span class="ht-plan-warn">offen</span>';
                            }
                        ?></td>
                        <td>
                            <span class="ht-display-mode">
                                <button class="button button-small ht-edit-match-btn">Bearbeiten</button>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
                                      onsubmit="return confirm('Spiel Nr. <?php echo (int)$m['match_number']; ?> wirklich löschen?')">
                                    <?php wp_nonce_field('ht_delete_match'); ?>
                                    <input type="hidden" name="action" value="ht_delete_match">
                                    <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
                                    <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                                    <button type="submit" class="button button-small ht-danger-btn">Löschen</button>
                                </form>
                            </span>
                            <span class="ht-edit-mode" style="display:none">
                                <button class="button button-small button-primary ht-save-match-inline">Speichern</button>
                                <label class="ht-cascade-label" title="Alle nachfolgenden Spiele dieser Altersklasse zeitlich mitverschieben">
                                    <input type="checkbox" class="ht-cascade-chk"> Kaskade
                                </label>
                                <button class="button button-small ht-cancel-edit-btn">&#x2715;</button>
                            </span>
                            <span class="ht-save-status"></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>

        <p style="margin-top:4px">
            <a href="<?php echo esc_url(admin_url("admin.php?page=ht-tournament-new&id=$tid&tab=results")); ?>" class="button">
                → Zum Ergebnisse-Tab
            </a>
        </p>
        <?php endif; ?>

        <h3 id="ht-manual-form">Spiel manuell hinzufügen</h3>
        <p class="description">
            Für Nachholspiele, Ersatzbegegnungen oder zusätzliche Spiele im laufenden Turnier. Mit einer
            <strong>Gruppe</strong> zählt das Spiel in deren Tabelle &ndash; dann müssen beide Teams zu dieser
            Gruppe gehören, sonst wird es abgelehnt. Ohne Gruppe erscheint es nur im Spielplan.
            Die Spielnummer ist die nächste freie; schon gedruckte Nummern bleiben, wie sie sind.
        </p>
        <?php
        // Which groups each team belongs to, so the form only offers teams that
        // would actually count in the chosen group.
        $ht_team_groups = [];
        foreach ($groups as $ht_g) {
            foreach (HT_Database::get_group_teams((int)$ht_g['id']) as $ht_gt) {
                $ht_team_groups[(int)$ht_gt['id']][] = (int)$ht_g['id'];
            }
        }
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('ht_save_match'); ?>
            <input type="hidden" name="action" value="ht_save_match">
            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
            <table class="form-table">
                <tr>
                    <th><label for="ht-man-ac">Altersklasse *</label></th>
                    <td>
                        <select name="age_category_id" id="ht-man-ac" required>
                            <option value="">– Bitte wählen –</option>
                            <?php foreach ($age_categories as $ac): ?>
                                <option value="<?php echo (int)$ac['id']; ?>"><?php echo esc_html($ac['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="ht-man-group">Gruppe</label></th>
                    <td>
                        <select name="group_id" id="ht-man-group">
                            <option value="">– ohne Gruppe (zählt in keiner Tabelle) –</option>
                            <?php foreach ($groups as $ht_g): ?>
                                <option value="<?php echo (int)$ht_g['id']; ?>" data-ac="<?php echo (int)$ht_g['age_category_id']; ?>">
                                    <?php echo esc_html($ht_g['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">Nur mit Gruppe fließt das Ergebnis in die Tabelle ein.</p>
                    </td>
                </tr>
                <?php foreach (['home_team_id' => 'Heimteam', 'away_team_id' => 'Gastteam'] as $ht_field => $ht_label): ?>
                <tr>
                    <th><label><?php echo esc_html($ht_label); ?></label></th>
                    <td>
                        <select name="<?php echo esc_attr($ht_field); ?>" class="ht-man-team">
                            <option value="">– Bitte wählen –</option>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?php echo (int)$team['id']; ?>"
                                        data-ac="<?php echo (int)$team['age_category_id']; ?>"
                                        data-groups="<?php echo esc_attr(implode(',', $ht_team_groups[(int)$team['id']] ?? [])); ?>">
                                    [<?php echo esc_html($team['age_category_name']); ?>] <?php echo esc_html($team['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr>
                    <th><label>Halle</label></th>
                    <td>
                        <select name="venue_id">
                            <option value="">– keine –</option>
                            <?php foreach ($venues as $v): ?>
                                <option value="<?php echo (int)$v['id']; ?>"><?php echo esc_html($v['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label>Datum / Uhrzeit</label></th>
                    <td>
                        <input type="date" name="scheduled_date" value="<?php echo esc_attr($tournament['date_start'] ?? ''); ?>">
                        <input type="time" name="scheduled_time">
                    </td>
                </tr>
                <tr>
                    <th><label>Bezeichnung</label></th>
                    <td><input type="text" name="match_label" class="regular-text" placeholder="z.B. Nachholspiel"></td>
                </tr>
            </table>
            <?php submit_button('Spiel hinzufügen'); ?>
        </form>
    </div>
    <?php endif; ?>
