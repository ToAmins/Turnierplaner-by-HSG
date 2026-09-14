<?php
defined('ABSPATH') || exit;

$is_new = empty($tournament);
$tid    = $is_new ? 0 : (int)$tournament['id'];
$tab    = $tab ?? 'basic';

$tab_labels = [
    'basic'          => 'Grunddaten',
    'age_categories' => 'Altersklassen',
    'venues'         => 'Hallen',
    'teams'          => 'Teams',
    'groups'         => 'Gruppen',
    'schedule'       => 'Spielplan',
    'referees'       => 'Schiedsrichter',
    'results'        => 'Ergebnisse',
    'service'        => 'Ergebnisdienst',
    'backup'         => 'Sicherung',
];

$modes = [
    'group'    => 'Gruppenphase (Jeder gegen Jeden)',
    'ko'       => 'KO-Runden (Ausscheidung)',
    'group_ko' => 'Gruppenphase + KO-Finale',
];
?>
<div class="wrap ht-wrap">
    <h1><?php echo $is_new ? 'Neues Turnier erstellen' : esc_html($tournament['name']); ?></h1>

    <?php
    $ht_flash = get_transient('ht_flash_' . get_current_user_id());
    if (is_array($ht_flash)):
        delete_transient('ht_flash_' . get_current_user_id()); ?>
        <div class="notice notice-<?php echo esc_attr(in_array($ht_flash['type'], ['error', 'success', 'warning'], true) ? $ht_flash['type'] : 'info'); ?> is-dismissible">
            <p><?php echo esc_html($ht_flash['message']); ?></p>
        </div>
    <?php endif; ?>

    <?php if (!$is_new && !empty($tournament['revision_active'])): ?>
        <div class="notice notice-warning ht-revision-notice">
            <p>
                <strong>Überarbeitungs-Hinweis ist aktiv.</strong>
                Besucher sehen über jedem Spielplan „<?php echo esc_html(HT_Database::revision_note($tournament)); ?>“,
                und alle noch nicht gespielten Spiele sind rot markiert.
            </p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:0 0 8px">
                <?php wp_nonce_field('ht_set_revision'); ?>
                <input type="hidden" name="action" value="ht_set_revision">
                <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                <input type="hidden" name="revision_active" value="0">
                <input type="hidden" name="revision_note" value="<?php echo esc_attr($tournament['revision_note'] ?? ''); ?>">
                <input type="hidden" name="return_tab" value="<?php echo esc_attr($tab); ?>">
                <button type="submit" class="button button-primary">Überarbeitung beenden</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['saved'])): ?>
        <div class="notice notice-success is-dismissible"><p>Gespeichert.</p></div>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
        <div class="notice notice-success is-dismissible"><p>Gelöscht.</p></div>
    <?php endif; ?>
    <?php if (isset($_GET['imported'])): ?>
        <div class="notice notice-success is-dismissible"><p>
            <strong>Sicherung eingespielt.</strong> Dieses Turnier ist eine eigenständige Kopie –
            das ursprüngliche bleibt unberührt.
            <?php if ((int)$_GET['imported'] > 0): ?>
                <br><?php echo (int)$_GET['imported']; ?> Datensätze wurden übersprungen, weil sie auf
                etwas verwiesen, das die Datei nicht enthielt.
            <?php endif; ?>
            <br>Die Links des <strong>Ergebnisdienstes</strong> sind bewusst nicht mitgesichert und
            müssen neu erzeugt werden.
        </p></div>
    <?php endif; ?>
    <?php if (isset($_GET['noavail'])): ?>
        <div class="notice notice-warning is-dismissible"><p>
            Es war kein Tag angehakt. Name, Verein, Gespann und Altersklassen wurden gespeichert,
            die <strong>Verfügbarkeit blieb unverändert</strong> – sonst würde „an keinem Tag da“
            als „immer da“ gelesen. Wer gar nicht kann, bekommt besser keine Altersklasse.
        </p></div>
    <?php endif; ?>
    <?php if (isset($_GET['reset'])): ?>
        <div class="notice notice-success is-dismissible"><p>Ergebnisse zurückgesetzt. Die Spiele stehen wieder auf ungespielt.</p></div>
    <?php endif; ?>

    <?php if (!$is_new): ?>
    <nav class="ht-tabs nav-tab-wrapper">
        <?php foreach ($tab_labels as $t => $label): ?>
            <a href="<?php echo esc_url(admin_url("admin.php?page=ht-tournament-new&id=$tid&tab=$t")); ?>"
               class="nav-tab <?php echo $tab === $t ? 'nav-tab-active' : ''; ?>">
                <?php echo esc_html($label); ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>


    <?php
    // Each tab lives in its own partial under admin/views/tabs/.
    // They share the variables prepared by HT_Admin::page_tournament_edit().
    $ht_tab_file = HT_PLUGIN_DIR . 'admin/views/tabs/' . str_replace('_', '-', $tab) . '.php';
    if (is_readable($ht_tab_file)) {
        include $ht_tab_file;
    } else {
        echo '<div class="notice notice-error inline"><p>Unbekannter Reiter.</p></div>';
    }
    ?>

</div>
