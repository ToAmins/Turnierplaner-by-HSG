<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'age_categories'): ?>
    <div class="ht-tab-content">
        <h2>Altersklassen</h2>

        <?php if (!empty($age_categories)): ?>
        <table class="wp-list-table widefat striped ht-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Modus</th>
                    <th>Spielzeit</th>
                    <th>Hallen</th>
                    <th>Zeitfenster</th>
                    <th>Pause Team</th>
                    <th>Schiris</th>
                    <th>Takt</th>
                    <th>Endrunde</th>
                    <th>Platzierung</th>
                    <th>Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($age_categories as $ac):
                    $ac_venue_ids   = HT_Database::get_age_category_venue_ids((int)$ac['id']);
                    $ac_phase_venues = HT_Database::get_age_category_phase_venues((int)$ac['id']);
                    $ht_phase_names = static function (array $ids) use ($venues): string {
                        $out = [];
                        foreach ($venues as $v) {
                            if (in_array((int)$v['id'], $ids, true)) $out[] = $v['name'];
                        }
                        return implode(', ', $out);
                    };
                    $ac_venue_names = [];
                    foreach ($venues as $v) {
                        if (in_array((int)$v['id'], $ac_venue_ids, true)) $ac_venue_names[] = $v['name'];
                    }
                ?>
                <tr>
                    <td><strong><?php echo esc_html($ac['name']); ?></strong>
                        <br><small class="ht-pending">Reihenfolge <?php echo (int)$ac['sort_order']; ?></small></td>
                    <td><?php echo esc_html($modes[$ac['mode']] ?? $ac['mode']); ?></td>
                    <td><?php echo (int)($ac['halves'] ?? 2); ?>&times;<?php echo (int)$ac['game_duration']; ?>&nbsp;min
                        <br><small class="ht-pending">+<?php echo (int)$ac['break_duration']; ?> min HZ-Pause</small></td>
                    <td>
                        <?php if ($ac_venue_names): ?>
                            <?php echo esc_html(implode(', ', $ac_venue_names)); ?>
                        <?php else: ?>
                            <span class="ht-pending">alle</span>
                        <?php endif; ?>
                        <?php foreach (['ko' => 'KO', 'final' => 'Finale', '3rd_place' => 'Platz 3', '5th_place' => 'Platz 5', '7th_place' => 'Platz 7'] as $pk => $plabel):
                            $pn = $ht_phase_names($ac_phase_venues[$pk] ?? []);
                            if ($pn === '') continue; ?>
                            <br><small class="ht-phase-hint"><?php echo esc_html($plabel . ': ' . $pn); ?></small>
                        <?php endforeach; ?>
                    </td>
                    <td>
                        <?php if (!empty($ac['window_start']) || !empty($ac['window_end'])): ?>
                            <?php echo esc_html(substr($ac['window_start'] ?? '', 0, 5) ?: '—'); ?>
                            – <?php echo esc_html(substr($ac['window_end'] ?? '', 0, 5) ?: '—'); ?>
                        <?php else: ?>
                            <span class="ht-pending">Turnierzeit</span>
                        <?php endif; ?>
                        <?php if (!empty($ac['play_date'])): ?>
                            <br><small><?php echo esc_html(date_i18n('d.m.Y', strtotime($ac['play_date']))); ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?php echo (int)($ac['min_rest_minutes'] ?? 0); ?>&nbsp;min
                        <?php if ((int)($ac['rest_target_minutes'] ?? 0) > 0): ?>
                            <br><small class="ht-phase-hint">Wunsch <?php echo (int)$ac['rest_target_minutes']; ?> min</small>
                        <?php endif; ?>
                        <br><small class="<?php echo ($ac['changeover_duration'] ?? null) === null ? 'ht-pending' : 'ht-phase-hint'; ?>">
                            Umstellung <?php echo ($ac['changeover_duration'] ?? null) === null
                                ? 'global' : (int)$ac['changeover_duration'] . ' min'; ?>
                        </small>
                    </td>
                    <td>
                        <?php echo match ((int)($ac['referee_count'] ?? 0)) {
                            1 => 'Einzel',
                            2 => 'Gespann',
                            default => '<span class="ht-pending">keine</span>',
                        }; ?>
                    </td>
                    <td><?php echo !empty($ac['sync_start']) ? 'Ja' : '–'; ?></td>
                    <td><?php echo !empty($ac['sync_finals']) ? 'gemeinsam' : '–'; ?></td>
                    <td>
                        <?php
                        $ht_pl = [];
                        if (!empty($ac['has_third_place'])) $ht_pl[] = 'Platz 3';
                        if (!empty($ac['has_fifth_place']))   $ht_pl[] = 'Platz 5';
                        if (!empty($ac['has_seventh_place'])) $ht_pl[] = 'Platz 7';
                        echo $ht_pl ? esc_html(implode(', ', $ht_pl)) : '–';
                        ?>
                    </td>
                    <td>
                        <button class="button button-small ht-edit-ac"
                                data-id="<?php echo (int)$ac['id']; ?>"
                                data-name="<?php echo esc_attr($ac['name']); ?>"
                                data-mode="<?php echo esc_attr($ac['mode']); ?>"
                                data-halves="<?php echo (int)($ac['halves'] ?? 2); ?>"
                                data-game="<?php echo (int)$ac['game_duration']; ?>"
                                data-break="<?php echo (int)$ac['break_duration']; ?>"
                                data-sort="<?php echo (int)$ac['sort_order']; ?>"
                                data-third-place="<?php echo !empty($ac['has_third_place']) ? 1 : 0; ?>"
                                data-fifth-place="<?php echo !empty($ac['has_fifth_place']) ? 1 : 0; ?>"
                                data-seventh-place="<?php echo !empty($ac['has_seventh_place']) ? 1 : 0; ?>"
                                data-venues-seventh="<?php echo esc_attr(implode(',', $ac_phase_venues['7th_place'] ?? [])); ?>"
                                data-venues-fifth="<?php echo esc_attr(implode(',', $ac_phase_venues['5th_place'] ?? [])); ?>"
                                data-referees="<?php echo (int)($ac['referee_count'] ?? 0); ?>"
                                data-rest="<?php echo (int)($ac['min_rest_minutes'] ?? 0); ?>"
                                data-rest-target="<?php echo (int)($ac['rest_target_minutes'] ?? 0); ?>"
                                data-changeover="<?php echo ($ac['changeover_duration'] ?? null) === null ? '' : (int)$ac['changeover_duration']; ?>"
                                data-window-start="<?php echo esc_attr(substr($ac['window_start'] ?? '', 0, 5)); ?>"
                                data-window-end="<?php echo esc_attr(substr($ac['window_end'] ?? '', 0, 5)); ?>"
                                data-play-date="<?php echo esc_attr($ac['play_date'] ?? ''); ?>"
                                data-sync="<?php echo !empty($ac['sync_start']) ? 1 : 0; ?>"
                                data-sync-finals="<?php echo !empty($ac['sync_finals']) ? 1 : 0; ?>"
                                data-ko-format="<?php echo esc_attr($ac['ko_format'] ?? 'cross'); ?>"
                                data-venues="<?php echo esc_attr(implode(',', $ac_venue_ids)); ?>"
                                data-venues-ko="<?php echo esc_attr(implode(',', $ac_phase_venues['ko'] ?? [])); ?>"
                                data-venues-final="<?php echo esc_attr(implode(',', $ac_phase_venues['final'] ?? [])); ?>"
                                data-venues-third="<?php echo esc_attr(implode(',', $ac_phase_venues['3rd_place'] ?? [])); ?>">
                            Bearbeiten
                        </button>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
                              onsubmit="return confirm('Altersklasse und alle zugehörigen Daten wirklich löschen?')">
                            <?php wp_nonce_field('ht_delete_age_category'); ?>
                            <input type="hidden" name="action" value="ht_delete_age_category">
                            <input type="hidden" name="id" value="<?php echo (int)$ac['id']; ?>">
                            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                            <button type="submit" class="button button-small">Löschen</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <h3 id="ht-ac-form-title">Neue Altersklasse</h3>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ht-ac-form">
            <?php wp_nonce_field('ht_save_age_category'); ?>
            <input type="hidden" name="action" value="ht_save_age_category">
            <input type="hidden" name="id" value="" id="ht-ac-id">
            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
            <table class="form-table">
                <tr>
                    <th><label>Name *</label></th>
                    <td><input name="name" id="ht-ac-name" type="text" class="regular-text" required
                               placeholder="z.B. A-Jugend männlich"></td>
                </tr>
                <tr>
                    <th><label>Modus</label></th>
                    <td>
                        <select name="mode" id="ht-ac-mode">
                            <?php foreach ($modes as $val => $label): ?>
                                <option value="<?php echo esc_attr($val); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th>Endrunde</th>
                    <td>
                        <select name="ko_format" id="ht-ac-ko-format">
                            <option value="cross">Überkreuz-Halbfinale (Sieger A – Zweiter B)</option>
                            <option value="final">Direktes Finale (Sieger A – Sieger B)</option>
                            <option value="none">Keine Endrunde</option>
                        </select>
                        <p class="description">
                            Nur bei „Gruppenphase + KO-Finale“: legt fest, wie aus den Gruppentabellen die
                            Endrunde gebildet wird. Die Endspiele werden mit Platzhaltern wie
                            <em>Sieger Gruppe A</em> erzeugt und füllen sich automatisch, sobald die Gruppe
                            durchgespielt ist.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th>Platzierungsspiele</th>
                    <td>
                        <label>
                            <input type="checkbox" name="has_third_place" id="ht-ac-third-place" value="1">
                            Spiel um Platz 3 erzeugen
                        </label><br>
                        <label>
                            <input type="checkbox" name="has_fifth_place" id="ht-ac-fifth-place" value="1">
                            Spiel um Platz 5 erzeugen
                        </label><br>
                        <label>
                            <input type="checkbox" name="has_seventh_place" id="ht-ac-seventh-place" value="1">
                            Spiel um Platz 7 erzeugen
                        </label>
                        <p class="description">
                            Platz 3 gilt für KO-Runden und für die Endrunde bei „Gruppenphase + KO-Finale“.
                            <strong>Platz 5 und Platz 7</strong> nur bei „Gruppenphase + KO-Finale“.
                            Bei zwei Gruppen spielen Dritter A gegen Dritter B beziehungsweise Vierter A
                            gegen Vierter B; bei nur einer Gruppe Fünfter gegen Sechster beziehungsweise
                            Siebter gegen Achter. Mit allen drei Haken spielt in einem Achterfeld jedes
                            Team seinen Platz aus. Reicht die Teamzahl nicht, wird das Spiel übersprungen.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th>Gemeinsame Siegerehrung</th>
                    <td>
                        <label>
                            <input type="checkbox" name="sync_finals" id="ht-ac-sync-finals" value="1">
                            Endrunde mit anderen Altersklassen zusammenlegen
                        </label>
                        <p class="description">
                            Finale und Spiel um Platz 3 werden erst geplant, wenn alle markierten
                            Altersklassen <strong>desselben Zeitfensters</strong> so weit sind – der Block
                            startet dann gemeinsam, sodass eine gemeinsame Siegerehrung möglich ist.
                            Maßgeblich sind Spieltag und Zeitfenster: Ein in Vor- und Nachmittag geteilter
                            Turniertag ergibt damit automatisch zwei getrennte Blöcke. Altersklassen, die
                            zusammen geehrt werden sollen, brauchen also dasselbe Zeitfenster.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th>Anwurfzeiten takten</th>
                    <td>
                        <label>
                            <input type="checkbox" name="sync_start" id="ht-ac-sync" value="1">
                            Alle Felder gleichzeitig anwerfen lassen
                        </label>
                        <p class="description">
                            Sinnvoll, wenn eine Altersklasse auf mehreren Feldern derselben Halle spielt:
                            Die Anwurfzeiten werden auf ein festes Raster gelegt, damit die Felder parallel
                            starten statt im Tagesverlauf auseinanderzulaufen. Das Raster ergibt sich aus
                            Spielzeit + Umstellungspause.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label>Anzahl Halbzeiten</label></th>
                    <td>
                        <select name="halves" id="ht-ac-halves">
                            <option value="1">1 Halbzeit (Turniermodus)</option>
                            <option value="2" selected>2 Halbzeiten (regulär)</option>
                        </select>
                        <p class="description">Bei Turnieren wird häufig nur eine Halbzeit gespielt.</p>
                    </td>
                </tr>
                <tr>
                    <th><label>Spielzeit pro Halbzeit (min)</label></th>
                    <td><input name="game_duration" id="ht-ac-game" type="number" min="1" max="60" value="20" class="small-text"></td>
                </tr>
                <tr>
                    <th><label>Halbzeitpause (min)</label></th>
                    <td><input name="break_duration" id="ht-ac-break" type="number" min="0" max="30" value="5" class="small-text">
                        <p class="description">Nur relevant bei 2 Halbzeiten.</p>
                    </td>
                </tr>
                <tr>
                    <th><label>Anzeigereihenfolge</label></th>
                    <td>
                        <input name="sort_order" id="ht-ac-sort" type="number" min="0" value="0" class="small-text">
                        <p class="description">Niedrigere Zahl = wird zuerst angezeigt. Beispiel: A-Jugend = 1, B-Jugend = 2.</p>
                    </td>
                </tr>
                <tr>
                    <th>Hallen</th>
                    <td>
                        <?php if (empty($venues)): ?>
                            <p class="description">Bitte zuerst unter „Hallen“ mindestens eine Halle anlegen.</p>
                        <?php else: ?>
                            <?php /* Unchecked boxes submit nothing, so this marker guarantees the
                                      key is always present – otherwise clearing every hall would
                                      silently keep the previous assignment. */ ?>
                            <input type="hidden" name="venue_ids[]" value="">
                            <div class="ht-checkbox-list" id="ht-ac-venues">
                                <?php foreach ($venues as $v): ?>
                                <label>
                                    <input type="checkbox" name="venue_ids[]" value="<?php echo (int)$v['id']; ?>">
                                    <?php echo esc_html($v['name']); ?>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="description">
                                Mehrfachauswahl möglich – der Gesamtspielplan verteilt die Spiele dann über alle
                                gewählten Hallen und wechselt bewusst durch. <strong>Keine Auswahl = alle Hallen erlaubt.</strong>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if (!empty($venues)): ?>
                <tr>
                    <th>Hallen der Endrunde</th>
                    <td>
                        <?php
                        $ht_phase_rows = [
                            'ko'        => ['KO-Runden allgemein', 'Gilt für Viertel- und Halbfinale sowie alle übrigen KO-Spiele.'],
                            'final'     => ['Finale',              'Überschreibt die Zeile darüber – hier die Halle mit den Zuschauerplätzen.'],
                            '3rd_place' => ['Spiel um Platz 3',    'Überschreibt die Zeile darüber – hier reicht die kleinere Halle.'],
                            '5th_place' => ['Spiel um Platz 5',    'Überschreibt die Zeile darüber – ebenfalls meist die kleinere Halle.'],
                            '7th_place' => ['Spiel um Platz 7',    'Überschreibt die Zeile darüber.'],
                        ];
                        foreach ($ht_phase_rows as $ht_key => $ht_meta): ?>
                        <div class="ht-phase-venue-row">
                            <span class="ht-phase-venue-label"><?php echo esc_html($ht_meta[0]); ?></span>
                            <?php /* Marker so that clearing every box actually clears the assignment. */ ?>
                            <input type="hidden" name="phase_venue_ids[<?php echo esc_attr($ht_key); ?>][]" value="">
                            <div class="ht-checkbox-list ht-ac-phase-venues" data-phase="<?php echo esc_attr($ht_key); ?>">
                                <?php foreach ($venues as $v): ?>
                                <label>
                                    <input type="checkbox" name="phase_venue_ids[<?php echo esc_attr($ht_key); ?>][]"
                                           value="<?php echo (int)$v['id']; ?>">
                                    <?php echo esc_html($v['name']); ?>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="description"><?php echo esc_html($ht_meta[1]); ?></p>
                        </div>
                        <?php endforeach; ?>
                        <p class="description">
                            Leer lassen, wenn die Endrunde dieselben Hallen nutzen soll wie die Gruppenphase.
                            Die Reihenfolge der Vorrangregel lautet: <em>Finale</em> beziehungsweise
                            <em>Spiel um Platz 3</em> vor <em>KO-Runden allgemein</em> vor der Hallenliste oben.
                        </p>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th>Zeitfenster</th>
                    <td>
                        <label>Von&nbsp;<input name="window_start" id="ht-ac-window-start" type="time"></label>
                        &nbsp;
                        <label>Bis&nbsp;<input name="window_end" id="ht-ac-window-end" type="time"></label>
                        <p class="description">
                            Zeitraum, in dem diese Altersklasse spielt. Leer lassen für die gesamte Turnierzeit.
                            Über versetzte Fenster laufen mehrere Altersklassen sauber nacheinander.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label>Spieltag</label></th>
                    <td>
                        <input name="play_date" id="ht-ac-play-date" type="date">
                        <p class="description">Nur bei mehrtägigen Turnieren nötig. Leer = erster Turniertag.</p>
                    </td>
                </tr>
                <tr>
                    <th><label>Umstellungspause</label></th>
                    <td>
                        <input name="changeover_duration" id="ht-ac-changeover" type="number"
                               min="0" max="60" class="small-text" placeholder="global">
                        &nbsp;Minuten
                        <p class="description">
                            Nur ausfüllen, wenn diese Altersklasse von der turnierweiten
                            Umstellungspause abweichen soll – etwa eine F-Jugend, die separat auf
                            eigenen Feldern spielt und mit 5 Minuten auskommt.
                            <strong>Leer = Wert aus den Grunddaten.</strong>
                            Teilen sich zwei Altersklassen eine Halle, gilt dort die längere der beiden.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label>Mindestpause je Team</label></th>
                    <td>
                        <input name="min_rest_minutes" id="ht-ac-rest" type="number" min="0" max="240" value="0" class="small-text">
                        &nbsp;Minuten
                        <p class="description">
                            <strong>Bedingung.</strong> So viel Pause bekommt eine Mannschaft zwischen zwei
                            eigenen Spielen garantiert. Wird sie zu hoch gesetzt, passen irgendwann nicht
                            mehr alle Spiele ins Zeitfenster.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label>Pausenwunsch je Team</label></th>
                    <td>
                        <input name="rest_target_minutes" id="ht-ac-rest-target" type="number" min="0" max="240" value="0" class="small-text">
                        &nbsp;Minuten &nbsp;<span class="ht-pending">0 = aus</span>
                        <p class="description">
                            <strong>Wunsch, keine Bedingung.</strong> Der Planer sucht die früheste Zeit,
                            zu der <em>beide</em> Mannschaften diese Pause wirklich bekommen. Gibt es sie
                            nicht, nimmt er die beste erreichbare &ndash; ein Spiel fällt deswegen nie aus.
                            Der freigewordene Platz wird von einer Paarung gefüllt, die schon pausiert hat;
                            genau das bricht Serien wie „viermal hintereinander“ auf.
                            <br>
                            Guter Startwert: <strong>eine Feldrunde</strong>, also Spielzeit +
                            Umstellungspause (bei 10 + 10 min also 30). Ein deutlich höherer Wert bringt
                            oft weniger, weil er sich nirgends mehr einlösen lässt &ndash; dann wird er
                            verworfen und der Bericht sagt es.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label>Schiedsrichter pro Spiel</label></th>
                    <td>
                        <select name="referee_count" id="ht-ac-referees">
                            <option value="0">Keine Schiedsrichter-Planung</option>
                            <option value="1">1 – Einzelschiedsrichter</option>
                            <option value="2">2 – Gespann</option>
                        </select>
                        <p class="description">Steuert, ob die automatische Schiri-Zuweisung Einzelschiris oder Gespanne einsetzt.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button('Altersklasse speichern', 'primary', 'submit', false); ?>
            <button type="button" class="button" id="ht-ac-reset">Zurücksetzen</button>
            <p class="description">Eine Standardgruppe "Gruppe A" wird automatisch angelegt.</p>
        </form>
    </div>
    <?php endif; ?>
