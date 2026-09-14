<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'venues'): ?>
    <div class="ht-tab-content">
        <h2>Hallen / Spielorte</h2>
        <p class="description">
            Jede Fläche, die <strong>parallel</strong> bespielt wird, gehört als eigene Halle angelegt –
            bei zwei Feldern in einer Dreifachhalle also „Halle Nord Feld 1“ und „Halle Nord Feld 2“.
            Nur so kann der Spielplan Doppelbelegungen vermeiden.
        </p>

        <?php if (!empty($venues)): ?>
        <table class="wp-list-table widefat striped ht-table">
            <thead><tr>
                <th>Reihenfolge</th>
                <th>Name</th>
                <th>Öffnungszeit</th>
                <th>Adresse</th>
                <th>Aktionen</th>
            </tr></thead>
            <tbody>
                <?php foreach ($venues as $v): ?>
                <tr>
                    <td><?php echo (int)($v['sort_order'] ?? 0); ?></td>
                    <td><strong><?php echo esc_html($v['name']); ?></strong></td>
                    <td>
                        <?php if (!empty($v['time_start']) || !empty($v['time_end'])): ?>
                            <?php echo esc_html(substr($v['time_start'] ?? '', 0, 5) ?: '—'); ?>
                            – <?php echo esc_html(substr($v['time_end'] ?? '', 0, 5) ?: '—'); ?>
                        <?php else: ?>
                            <span class="ht-pending">Turnierzeit</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo esc_html($v['address']); ?></td>
                    <td>
                        <button class="button button-small ht-edit-venue"
                                data-id="<?php echo (int)$v['id']; ?>"
                                data-name="<?php echo esc_attr($v['name']); ?>"
                                data-address="<?php echo esc_attr($v['address']); ?>"
                                data-start="<?php echo esc_attr(substr($v['time_start'] ?? '', 0, 5)); ?>"
                                data-end="<?php echo esc_attr(substr($v['time_end'] ?? '', 0, 5)); ?>"
                                data-sort="<?php echo (int)($v['sort_order'] ?? 0); ?>">
                            Bearbeiten
                        </button>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"
                              onsubmit="return confirm('Halle wirklich löschen?')">
                            <?php wp_nonce_field('ht_delete_venue'); ?>
                            <input type="hidden" name="action" value="ht_delete_venue">
                            <input type="hidden" name="id" value="<?php echo (int)$v['id']; ?>">
                            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                            <button type="submit" class="button button-small">Löschen</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <h3 id="ht-venue-form-title">Neue Halle</h3>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ht-venue-form">
            <?php wp_nonce_field('ht_save_venue'); ?>
            <input type="hidden" name="action" value="ht_save_venue">
            <input type="hidden" name="id" value="" id="ht-venue-id">
            <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
            <table class="form-table">
                <tr>
                    <th><label>Name *</label></th>
                    <td><input name="name" id="ht-venue-name" type="text" class="regular-text" required
                               placeholder="z.B. Sporthalle Mitte"></td>
                </tr>
                <tr>
                    <th>Öffnungszeit</th>
                    <td>
                        <label>Von&nbsp;<input name="time_start" id="ht-venue-start" type="time"></label>
                        &nbsp;
                        <label>Bis&nbsp;<input name="time_end" id="ht-venue-end" type="time"></label>
                        <p class="description">
                            Leer lassen, wenn die Halle über die gesamte Turnierzeit verfügbar ist.
                            Der Gesamtspielplan plant niemals außerhalb dieses Fensters.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label>Reihenfolge</label></th>
                    <td>
                        <input name="sort_order" id="ht-venue-sort" type="number" min="0" value="0" class="small-text">
                        <p class="description">Bestimmt die Spaltenreihenfolge im Gesamtablaufplan.</p>
                    </td>
                </tr>
                <tr>
                    <th><label>Adresse</label></th>
                    <td><textarea name="address" id="ht-venue-address" rows="2" class="regular-text"></textarea></td>
                </tr>
            </table>
            <?php submit_button('Halle speichern', 'primary', 'submit', false); ?>
            <button type="button" class="button" id="ht-venue-reset">Zurücksetzen</button>
        </form>
    </div>
    <?php endif; ?>
