<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'teams'): ?>
    <div class="ht-tab-content">
        <h2>Teams</h2>

        <?php if (empty($age_categories)): ?>
            <div class="notice notice-warning inline"><p>Bitte zuerst Altersklassen anlegen.</p></div>
        <?php else: ?>
            <?php if (!empty($teams)):
                $teams_by_ac = [];
                foreach ($teams as $t) $teams_by_ac[(int)$t['age_category_id']][] = $t;
            ?>
            <?php foreach ($age_categories as $ac):
                $ac_teams = $teams_by_ac[(int)$ac['id']] ?? [];
            ?>
            <h3><?php echo esc_html($ac['name']); ?></h3>
            <?php if (!empty($ac_teams)): ?>
            <table class="wp-list-table widefat fixed striped ht-table">
                <thead><tr>
                    <th style="width:60px">Logo</th>
                    <th>Name</th>
                    <th>Aktionen</th>
                </tr></thead>
                <tbody>
                    <?php foreach ($ac_teams as $team): ?>
                    <tr>
                        <td>
                            <?php if (!empty($team['logo_id']) && $url = wp_get_attachment_image_url((int)$team['logo_id'], [40, 40])): ?>
                                <img src="<?php echo esc_url($url); ?>" style="max-width:40px;max-height:40px;border-radius:3px">
                            <?php else: ?>
                                <span class="ht-no-logo">–</span>
                            <?php endif; ?>
                        </td>
                        <td><strong><?php echo esc_html($team['name']); ?></strong></td>
                        <td>
                            <button class="button button-small ht-edit-team"
                                    data-id="<?php echo (int)$team['id']; ?>"
                                    data-name="<?php echo esc_attr($team['name']); ?>"
                                    data-acid="<?php echo (int)$team['age_category_id']; ?>"
                                    data-logo-id="<?php echo (int)($team['logo_id'] ?? 0); ?>"
                                    data-logo-url="<?php echo $team['logo_id'] ? esc_url(wp_get_attachment_image_url((int)$team['logo_id'], [60,60])) : ''; ?>">
                                Bearbeiten
                            </button>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
                                  onsubmit="return confirm('Team wirklich löschen?')">
                                <?php wp_nonce_field('ht_delete_team'); ?>
                                <input type="hidden" name="action" value="ht_delete_team">
                                <input type="hidden" name="id" value="<?php echo (int)$team['id']; ?>">
                                <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                                <button type="submit" class="button button-small">Löschen</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            <?php endforeach; ?>
            <?php endif; ?>

            <h3 id="ht-team-form-title">Neues Team</h3>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ht-team-form">
                <?php wp_nonce_field('ht_save_team'); ?>
                <input type="hidden" name="action" value="ht_save_team">
                <input type="hidden" name="id" value="" id="ht-team-id">
                <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                <input type="hidden" name="logo_id" id="ht-team-logo-id" value="">
                <table class="form-table">
                    <tr>
                        <th><label>Altersklasse *</label></th>
                        <td>
                            <select name="age_category_id" id="ht-team-acid" required>
                                <option value="">– Bitte wählen –</option>
                                <?php foreach ($age_categories as $ac): ?>
                                    <option value="<?php echo (int)$ac['id']; ?>"><?php echo esc_html($ac['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label>Teamname *</label></th>
                        <td><input name="name" id="ht-team-name" type="text" class="regular-text" required
                                   placeholder="z.B. TSV Musterstadt"></td>
                    </tr>
                    <tr>
                        <th>Team-Logo</th>
                        <td>
                            <div class="ht-logo-uploader">
                                <img id="ht-team-logo-preview" src="" alt=""
                                     style="max-width:80px;max-height:80px;display:none;border-radius:4px;margin-bottom:6px;display:block">
                                <button type="button" class="button" id="ht-upload-logo">Logo hochladen / auswählen</button>
                                <button type="button" class="button" id="ht-remove-logo" style="display:none">Logo entfernen</button>
                            </div>
                            <p class="description">Wird im Spielplan und der Tabelle angezeigt (JPG, PNG, SVG).</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Team speichern', 'primary', 'submit', false); ?>
                <button type="button" class="button" id="ht-team-reset">Zurücksetzen</button>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
