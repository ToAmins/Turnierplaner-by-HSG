<?php defined('ABSPATH') || exit; ?>
<div class="wrap ht-wrap">
    <h1 class="wp-heading-inline"><?php _e('Turniere', 'handball-turnierplaner'); ?></h1>
    <a href="<?php echo esc_url(admin_url('admin.php?page=ht-tournament-new')); ?>" class="page-title-action">
        <?php _e('Neues Turnier', 'handball-turnierplaner'); ?>
    </a>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="notice notice-success is-dismissible"><p><?php _e('Turnier gelöscht.', 'handball-turnierplaner'); ?></p></div>
    <?php endif; ?>
    <?php
    $ht_flash = get_transient('ht_flash_' . get_current_user_id());
    if (is_array($ht_flash)):
        delete_transient('ht_flash_' . get_current_user_id()); ?>
        <div class="notice notice-<?php echo esc_attr(in_array($ht_flash['type'], ['error', 'success', 'warning'], true) ? $ht_flash['type'] : 'info'); ?> is-dismissible">
            <p><?php echo esc_html($ht_flash['message']); ?></p>
        </div>
    <?php endif; ?>

    <?php if (empty($tournaments)): ?>
        <p><?php _e('Noch keine Turniere vorhanden. Erstellen Sie jetzt Ihr erstes Turnier.', 'handball-turnierplaner'); ?></p>
    <?php else: ?>
        <table class="wp-list-table widefat fixed striped ht-table">
            <thead>
                <tr>
                    <th><?php _e('Name', 'handball-turnierplaner'); ?></th>
                    <th><?php _e('Zeitraum', 'handball-turnierplaner'); ?></th>
                    <th><?php _e('Status', 'handball-turnierplaner'); ?></th>
                    <th><?php _e('Aktionen', 'handball-turnierplaner'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tournaments as $t): ?>
                    <tr>
                        <td>
                            <strong>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=ht-tournament-new&id=' . $t['id'])); ?>">
                                    <?php echo esc_html($t['name']); ?>
                                </a>
                            </strong>
                        </td>
                        <td>
                            <?php echo esc_html($t['date_start'] ? date_i18n(get_option('date_format'), strtotime($t['date_start'])) : '—'); ?>
                            <?php if ($t['date_end'] && $t['date_end'] !== $t['date_start']): ?>
                                – <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($t['date_end']))); ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $statuses = [
                                'draft'    => __('Entwurf', 'handball-turnierplaner'),
                                'active'   => __('Aktiv', 'handball-turnierplaner'),
                                'finished' => __('Abgeschlossen', 'handball-turnierplaner'),
                            ];
                            echo esc_html($statuses[$t['status']] ?? $t['status']);
                            ?>
                        </td>
                        <td>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=ht-tournament-new&id=' . $t['id'])); ?>">
                                <?php _e('Bearbeiten', 'handball-turnierplaner'); ?>
                            </a>
                            &nbsp;|&nbsp;
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
                                  onsubmit="return confirm('<?php esc_attr_e('Turnier wirklich löschen? Alle Daten gehen verloren!', 'handball-turnierplaner'); ?>')">
                                <?php wp_nonce_field('ht_delete_tournament'); ?>
                                <input type="hidden" name="action" value="ht_delete_tournament">
                                <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                                <button type="submit" class="button-link" style="color:#b32d2e">
                                    <?php _e('Löschen', 'handball-turnierplaner'); ?>
                                </button>
                            </form>
                            &nbsp;|&nbsp;
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
                                <?php wp_nonce_field('ht_export_tournament'); ?>
                                <input type="hidden" name="action" value="ht_export_tournament">
                                <input type="hidden" name="tournament_id" value="<?php echo (int)$t['id']; ?>">
                                <button type="submit" class="button-link"><?php _e('Sichern', 'handball-turnierplaner'); ?></button>
                            </form>
                            &nbsp;|&nbsp;
                            <span class="ht-shortcode-hint" title="Shortcode kopieren">
                                [ht_turnier id="<?php echo (int)$t['id']; ?>"]
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="ht-plan-panel" style="margin-top:24px;max-width:760px">
        <div class="ht-plan-head">
            <strong>Sicherung einspielen</strong>
            <span class="ht-plan-sub">
                Legt aus einer <code>.json</code>-Sicherung ein <em>neues</em> Turnier an. Bestehende
                Turniere bleiben unangetastet – auch das, aus dem die Datei stammt.
            </span>
        </div>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
              enctype="multipart/form-data" class="ht-plan-body" style="flex-wrap:wrap;gap:10px">
            <?php wp_nonce_field('ht_import_tournament'); ?>
            <input type="hidden" name="action" value="ht_import_tournament">
            <input type="file" name="backup" accept="application/json,.json" required>
            <input type="text" name="new_name" class="regular-text" style="max-width:260px"
                   placeholder="Name des neuen Turniers (optional)">
            <button type="submit" class="button button-primary">Einspielen</button>
        </form>
        <p class="description" style="margin:6px 0 0">
            Ohne eigenen Namen heißt die Kopie wie das Original mit angehängtem Zeitstempel.
            Die Links des Ergebnisdienstes sind absichtlich nicht Teil der Sicherung und werden im
            neuen Turnier neu erzeugt.
        </p>
    </div>
</div>
