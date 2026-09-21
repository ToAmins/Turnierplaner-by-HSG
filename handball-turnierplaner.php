<?php
/**
 * Plugin Name: Handball Turnierplaner
 * Plugin URI:  https://github.com/ToAmins/Turnierplaner-by-HSG
 * Description: Verwaltung und Anzeige von Handballturnieren mit Gruppenphase, KO-Runden und Ergebnispflege.
 * Version:     1.15.1
 * Author:      Tom Kaminski (HSG Annen-Ruedinghausen)
 * Author URI:  https://github.com/ToAmins
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: handball-turnierplaner
 */

defined('ABSPATH') || exit;

define('HT_VERSION',    '1.15.1');
define('HT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('HT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('HT_PLUGIN_FILE', __FILE__);

require_once HT_PLUGIN_DIR . 'includes/class-ht-database.php';
require_once HT_PLUGIN_DIR . 'includes/class-ht-standings.php';
require_once HT_PLUGIN_DIR . 'includes/class-ht-scheduler.php';
require_once HT_PLUGIN_DIR . 'includes/class-ht-referees.php';
require_once HT_PLUGIN_DIR . 'includes/class-ht-backup.php';
require_once HT_PLUGIN_DIR . 'includes/class-ht-results-service.php';

register_activation_hook(__FILE__, ['HT_Database', 'install']);

// Spendenlink, nur in der Plugin-Liste im Backend - im Frontend hat er nichts zu suchen.
add_filter('plugin_row_meta', function ($links, $file) {
    if (is_array($links) && $file === plugin_basename(HT_PLUGIN_FILE)) {
        $links[] = '<a href="https://paypal.me/kaminskitom" target="_blank" rel="noopener noreferrer">'
            . esc_html__('Entwicklung unterstützen', 'handball-turnierplaner') . '</a>';
    }
    return $links;
}, 10, 2);

// Run install on every version bump so new columns are added automatically.
add_action('plugins_loaded', function () {
    if (get_option('ht_db_version') !== HT_VERSION) {
        HT_Database::install();
    }

    require_once HT_PLUGIN_DIR . 'public/class-ht-shortcodes.php';
    new HT_Shortcodes();

    require_once HT_PLUGIN_DIR . 'public/class-ht-service-page.php';
    new HT_Service_Page();

    if (is_admin()) {
        require_once HT_PLUGIN_DIR . 'admin/class-ht-admin.php';
        new HT_Admin();
    }
});
