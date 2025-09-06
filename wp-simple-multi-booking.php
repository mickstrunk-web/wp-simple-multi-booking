<?php
/**
 * Plugin Name:       WS Multi Booking
 * Description:       Einfache Multi-Kalender-Belegungsverwaltung mit Drag&Drop-Markierung im Backend und read-only Frontend-Shortcodes.
 * Version:           0.4.2
 * Author:            Copilot
 * Text Domain:       wsmb
 */

if (!defined('ABSPATH')) exit;

define('WSMB_PLUGIN_FILE', __FILE__);
define('WSMB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WSMB_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WSMB_DB_VERSION', '1.1');

function wsmb_admin_notice($msg) {
    add_action('admin_notices', function() use ($msg) {
        echo '<div class="notice notice-error"><p><strong>WS Multi Booking:</strong> ' . esc_html($msg) . '</p></div>';
    });
}

/**
 * Try multiple candidate paths (case variants), require the first that exists.
 * Returns true if a file was loaded and (optionally) the class exists.
 */
function wsmb_try_require_any(array $candidates, $class_to_check = '') {
    foreach ($candidates as $rel) {
        $full = WSMB_PLUGIN_DIR . ltrim($rel, '/');
        if (file_exists($full)) {
            require_once $full;
            if ($class_to_check && !class_exists($class_to_check)) {
                wsmb_admin_notice(sprintf('Klasse %s wurde nicht gefunden (geladen aus: %s). Bitte Dateiinhalte/Namespace prüfen.', $class_to_check, $rel));
                return false;
            }
            return true;
        }
    }
    wsmb_admin_notice('Fehlende Datei. Versucht: ' . implode(', ', $candidates) . ' – bitte Plugin-Dateien vollständig hochladen.');
    return false;
}

// Load core files safely (try both cases)
$ok = true;
$ok = wsmb_try_require_any(['includes/DB.php','includes/db.php'], '\\WSMB\\DB') && $ok;
$ok = wsmb_try_require_any(['includes/Admin.php','includes/admin.php'], '\\WSMB\\Admin') && $ok;
$ok = wsmb_try_require_any(['includes/Api.php','includes/api.php'], '\\WSMB\\Api') && $ok;
$ok = wsmb_try_require_any(['includes/Shortcodes.php','includes/shortcodes.php'], '\\WSMB\\Shortcodes') && $ok;
/** NEU: GlobalBlocks laden (Oberkalender) */
$ok = wsmb_try_require_any(['includes/Global.php','includes/global.php'], '\\WSMB\\GlobalBlocks') && $ok;
/** NEU: AdminMeta (Kalender-Feld am Bike/Produkt) */
$ok = wsmb_try_require_any(['includes/AdminMeta.php','includes/adminmeta.php'], '\\WSMB\\AdminMeta') && $ok;
/** NEU: Frontend (Shortcode-Ausgabe) */
$ok = wsmb_try_require_any(['includes/Frontend.php','includes/frontend.php'], '\\WSMB\\Frontend') && $ok;
/** NEU: Utils (Kalender-Auflösung) */
$ok = wsmb_try_require_any(['includes/Utils.php','includes/utils.php'], '\\WSMB\\Utils') && $ok;
/** NEU: TaxMeta (Kalender an Taxonomie fahrradtyp) */
$ok = wsmb_try_require_any(['includes/TaxMeta.php','includes/taxmeta.php'], '\\WSMB\\TaxMeta') && $ok;

// Sync is optional
$sync_loaded = wsmb_try_require_any(['includes/Sync.php','includes/sync.php'], '\\WSMB\\Sync');

if ($ok) {
    register_activation_hook(__FILE__, function() {
        if (class_exists('\\WSMB\\DB')) {
            \WSMB\DB::create_tables();
            add_option('wsmb_db_version', WSMB_DB_VERSION);
            if (class_exists('\\WSMB\\Sync')) {
                add_option('wsmb_initial_sync_needed', 1, false);
            }
        } else {
            wsmb_admin_notice('DB-Klasse fehlt – Tabellen konnten nicht angelegt werden.');
        }
    });

    add_action('plugins_loaded', function() {
        $installed_ver = get_option('wsmb_db_version');
        if ($installed_ver !== WSMB_DB_VERSION && class_exists('\\WSMB\\DB')) {
            \WSMB\DB::create_tables();
            update_option('wsmb_db_version', WSMB_DB_VERSION);
        }
    });

    if (class_exists('\\WSMB\\Shortcodes')) {
        add_action('init', ['\\WSMB\\Shortcodes', 'register_shortcodes']);
    }
    if (class_exists('\\WSMB\\Api')) {
        add_action('rest_api_init', ['\\WSMB\\Api', 'register_routes']);
    }
    if (class_exists('\\WSMB\\Admin')) {
        add_action('admin_menu', ['\\WSMB\\Admin', 'register_menu']);
        add_action('admin_enqueue_scripts', ['\\WSMB\\Admin', 'enqueue_assets']);
    }
    /** NEU: GlobalBlocks booten (legt Tabelle an) */
    if (class_exists('\\WSMB\\GlobalBlocks')) {
        add_action('plugins_loaded', ['\\WSMB\\GlobalBlocks', 'boot']);
    }
    /** NEU: AdminMeta/Frontend/TaxMeta initialisieren */
    if (class_exists('\\WSMB\\AdminMeta')) {
        \WSMB\AdminMeta::init();
    }
    if (class_exists('\\WSMB\\Frontend')) {
        \WSMB\Frontend::init();
    }
    if (class_exists('\\WSMB\\TaxMeta')) {
        \WSMB\TaxMeta::init();
    }

    if ($sync_loaded && class_exists('\\WSMB\\Sync')) {
        add_action('init', ['\\WSMB\\Sync', 'boot'], 20);
    }
}