<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'groups'): ?>
    <div class="ht-tab-content">
        <h2>Gruppen &amp; Spielplan-Generierung</h2>

        <?php if (empty($age_categories)): ?>
            <div class="notice notice-warning inline"><p>Bitte zuerst Altersklassen und Teams anlegen.</p></div>
        <?php else: ?>
            <?php foreach ($age_categories as $ac):
                $ac_groups  = array_filter($groups ?? [], fn($g) => (int)$g['age_category_id'] === (int)$ac['id']);
                $is_ko_mode = in_array($ac['mode'], ['ko', 'group_ko'], true);
            ?>
            <h3>
                <?php echo esc_html($ac['name']); ?>
                <span class="ht-mode-badge ht-mode-<?php echo esc_attr($ac['mode']); ?>">
                    <?php echo esc_html($modes[$ac['mode']] ?? $ac['mode']); ?>
                </span>
            </h3>

            <?php if ($is_ko_mode && $ac['mode'] !== 'group_ko'): ?>
            <div class="notice notice-info inline" style="margin:0 0 12px">
                <p>KO-Modus: Der Spielplan wird als Ausscheidungsturnier (Bracket) generiert. Teams werden nach Setzliste (Reihenfolge der Zuweisung) eingesetzt. Zukünftige Runden werden als Platzhalter angelegt.</p>
            </div>
            <?php endif; ?>

            <?php foreach ($ac_groups as $g):
                $g_teams    = HT_Database::get_group_teams((int)$g['id']);
                $ac_teams   = HT_Database::get_teams($tid, (int)$ac['id']);
                $g_team_ids = array_column($g_teams, 'id');
            ?>
            <div class="ht-group-card">
                <div class="ht-group-card-header">
                    <strong><?php echo esc_html($g['name']); ?></strong>
                    <small><?php echo count($g_teams); ?> Teams zugewiesen</small>
                </div>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ht-group-teams-form">
                    <?php wp_nonce_field('ht_save_group_teams'); ?>
                    <input type="hidden" name="action" value="ht_save_group_teams">
                    <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                    <input type="hidden" name="group_id" value="<?php echo (int)$g['id']; ?>">
                    <div class="ht-checkbox-list">
                        <?php foreach ($ac_teams as $team): ?>
                        <label>
                            <input type="checkbox" name="team_ids[]" value="<?php echo (int)$team['id']; ?>"
                                   <?php checked(in_array($team['id'], $g_team_ids)); ?>>
                            <?php echo esc_html($team['name']); ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="button button-small">Teams zuweisen speichern</button>
                </form>

                <?php
                // Count distinct teams that appear in the existing schedule for this group.
                // UNION avoids double-counting teams that appear in both home and away columns.
                global $wpdb;
                $scheduled_team_count = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT team_id) FROM (
                         SELECT home_team_id AS team_id
                           FROM {$wpdb->prefix}ht_matches
                          WHERE group_id = %d AND home_team_id IS NOT NULL
                         UNION
                         SELECT away_team_id AS team_id
                           FROM {$wpdb->prefix}ht_matches
                          WHERE group_id = %d AND away_team_id IS NOT NULL
                     ) AS t",
                    $g['id'], $g['id']
                ));
                // Show warning only when a schedule exists AND team count changed since generation
                $schedule_outdated = $scheduled_team_count > 0 && count($g_teams) !== $scheduled_team_count;
                ?>
                <?php if (count($g_teams) >= 2): ?>
                <?php if ($schedule_outdated): ?>
                <div class="notice notice-warning inline ht-schedule-outdated">
                    <p>
                        ⚠ <strong>Spielplan veraltet:</strong>
                        Aktuell <?php echo count($g_teams); ?> Teams zugewiesen, aber der bestehende Spielplan wurde für eine andere Teamzahl generiert.
                        Bitte Spielplan neu generieren (vorhandene Spiele werden dabei ersetzt).
                    </p>
                </div>
                <?php endif; ?>
                <div class="ht-schedule-gen">
                    <span class="ht-gen-label">
                        Spielplan generieren
                        <span class="ht-gen-team-count">(<?php echo count($g_teams); ?> Teams zugewiesen)</span>:
                    </span>
                    <input type="date" class="ht-gen-date" placeholder="Datum">
                    <input type="time" class="ht-gen-time" value="<?php echo esc_attr($tournament['time_start'] ?? '09:00'); ?>" placeholder="09:00">
                    <select class="ht-gen-venue">
                        <option value="">– Halle –</option>
                        <?php foreach ($venues as $v): ?>
                            <option value="<?php echo (int)$v['id']; ?>"><?php echo esc_html($v['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="button button-primary button-small ht-gen-schedule"
                            data-group-id="<?php echo (int)$g['id']; ?>">
                        Spielplan generieren
                    </button>
                    <span class="ht-gen-result"></span>
                </div>
                <p class="description" style="margin:4px 0 0">
                    Tipp: Erst alle Teams oben per Checkbox zuweisen &amp; speichern, dann den Spielplan generieren. Ein erneutes Generieren ersetzt den bestehenden Spielplan.
                </p>
                <?php else: ?>
                <p class="description">Mindestens 2 Teams zuweisen um den Spielplan zu generieren.</p>
                <?php endif; ?>

                <div style="margin-top:8px">
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
                          onsubmit="return confirm('Gruppe und alle zugehörigen Spiele löschen?')">
                        <?php wp_nonce_field('ht_delete_group'); ?>
                        <input type="hidden" name="action" value="ht_delete_group">
                        <input type="hidden" name="id" value="<?php echo (int)$g['id']; ?>">
                        <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                        <button type="submit" class="button button-small">Gruppe löschen</button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ht-inline-form">
                <?php wp_nonce_field('ht_save_group'); ?>
                <input type="hidden" name="action" value="ht_save_group">
                <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                <input type="hidden" name="age_category_id" value="<?php echo (int)$ac['id']; ?>">
                <input type="hidden" name="phase" value="group">
                <input name="name" type="text" class="regular-text" required
                       placeholder="Gruppenname, z.B. Gruppe B">
                <button type="submit" class="button">Weitere Gruppe hinzufügen</button>
            </form>
            <hr>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
