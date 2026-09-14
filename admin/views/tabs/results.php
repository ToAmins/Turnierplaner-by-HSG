<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'results'): ?>
    <div class="ht-tab-content">
        <h2>Ergebnisse eintragen</h2>
        <p class="description">
            Ergebnis eingeben und auf <strong>Speichern</strong> klicken – kein Seitenreload nötig.<br>
            <strong>Zurücksetzen</strong> stellt ein Spiel wieder auf ungespielt und nimmt dabei auch die
            Teams zurück, die aus diesem Ergebnis in die Endrunde gerückt sind.
        </p>

        <?php if (empty($matches)): ?>
            <p>Noch keine Spiele vorhanden.</p>
        <?php else:
            $by_ac = [];
            foreach ($matches as $m) $by_ac[$m['age_category_name']][] = $m;
            foreach ($by_ac as $ac_name => $ac_matches):
        ?>
        <?php
        $ht_ac_id    = (int)($ac_matches[0]['age_category_id'] ?? 0);
        $ht_finished = count(array_filter($ac_matches, fn($x) => $x['status'] === 'finished'));
        ?>
        <div class="ht-schedule-ac-header">
            <h3><?php echo esc_html($ac_name); ?>
                <small>(<?php echo $ht_finished; ?> von <?php echo count($ac_matches); ?> gespielt)</small>
            </h3>
            <?php if ($ht_finished > 0): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                  onsubmit="return confirm('Alle <?php echo $ht_finished; ?> Ergebnisse von «<?php echo esc_js($ac_name); ?>» zurücksetzen? Die Spiele bleiben erhalten und stehen danach wieder auf ungespielt.')">
                <?php wp_nonce_field('ht_reset_results_by_ac'); ?>
                <input type="hidden" name="action" value="ht_reset_results_by_ac">
                <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                <input type="hidden" name="age_category_id" value="<?php echo $ht_ac_id; ?>">
                <button type="submit" class="button button-small ht-danger-btn">
                    Alle Ergebnisse zurücksetzen
                </button>
            </form>
            <?php endif; ?>
        </div>
        <table class="wp-list-table widefat striped ht-table ht-results-table">
            <thead><tr>
                <th style="width:40px">Nr.</th>
                <th style="width:80px">Zeit</th>
                <th style="width:110px">Bezeichnung</th>
                <th>Heim</th>
                <th class="ht-score-col">Ergebnis</th>
                <th>Gast</th>
                <th>Halle</th>
                <th style="width:120px">Aktion</th>
            </tr></thead>
            <tbody>
                <?php foreach ($ac_matches as $m): ?>
                <tr class="<?php echo $m['status'] === 'finished' ? 'ht-finished' : ''; ?>">
                    <td><?php echo (int)$m['match_number']; ?></td>
                    <td><?php echo $m['scheduled_time'] ? esc_html(substr($m['scheduled_time'],0,5)) : '—'; ?></td>
                    <td><?php echo $m['match_label'] ? esc_html($m['match_label']) : esc_html($m['group_name'] ?: $m['phase']); ?></td>
                    <td><?php echo $m['home_team_name'] ? esc_html($m['home_team_name']) : '<em>'.esc_html($m['home_placeholder'] ?? '—').'</em>'; ?></td>
                    <td class="ht-score-col">
                        <input type="number" class="ht-score-input ht-home-score" min="0" max="99"
                               value="<?php echo $m['home_score'] !== null ? (int)$m['home_score'] : ''; ?>"
                               data-match-id="<?php echo (int)$m['id']; ?>">
                        <span class="ht-score-sep">:</span>
                        <input type="number" class="ht-score-input ht-away-score" min="0" max="99"
                               value="<?php echo $m['away_score'] !== null ? (int)$m['away_score'] : ''; ?>">
                    </td>
                    <td><?php echo $m['away_team_name'] ? esc_html($m['away_team_name']) : '<em>'.esc_html($m['away_placeholder'] ?? '—').'</em>'; ?></td>
                    <td><?php echo esc_html($m['venue_name'] ?? '—'); ?></td>
                    <td>
                        <button class="button button-small ht-save-result" data-match-id="<?php echo (int)$m['id']; ?>">
                            Speichern
                        </button>
                        <?php if ($m['status'] === 'finished'): ?>
                        <button class="button button-small ht-reset-result" data-match-id="<?php echo (int)$m['id']; ?>"
                                title="Spiel wieder auf ungespielt setzen">
                            Zurücksetzen
                        </button>
                        <?php endif; ?>
                        <span class="ht-save-status"></span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endforeach; endif; ?>
    </div>
    <?php endif; ?>

