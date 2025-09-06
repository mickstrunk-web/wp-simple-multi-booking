<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class Admin {
    public static function register_menu() {
        add_menu_page(
            __('Multi Booking', 'wsmb'),
            __('Multi Booking', 'wsmb'),
            'manage_options',
            'wsmb',
            array(__CLASS__, 'render_page'),
            'dashicons-calendar-alt',
            26
        );

        // NEU: Submenu für Vollabgleich
        add_submenu_page(
            'wsmb',
            __('Kalender Sync', 'wsmb'),
            __('Kalender Sync', 'wsmb'),
            'manage_options',
            'wsmb-sync',
            array(__CLASS__, 'render_sync_page')
        );

        // NEU: Oberkalender (globale Sperren/Feiertage)
        add_submenu_page(
            'wsmb',
            __('Oberkalender', 'wsmb'),
            __('Oberkalender', 'wsmb'),
            'manage_options',
            'wsmb-global',
            array(__CLASS__, 'render_global_page')
        );
    }

    public static function enqueue_assets($hook) {
        // Hauptseite: Tabellen-/Kalender-UI
        if ($hook === 'toplevel_page_wsmb') {
            wp_enqueue_style('wsmb-admin', WSMB_PLUGIN_URL . 'assets/admin.css', array(), '0.4.2');
            wp_enqueue_script('wsmb-admin', WSMB_PLUGIN_URL . 'assets/admin.js', array(), '0.4.2', true);

            $now = current_time('timestamp');
            $month = (int)gmdate('n', $now);
            $year  = (int)gmdate('Y', $now);

            wp_localize_script('wsmb-admin', 'wsmbSettings', array(
                'restUrl' => esc_url_raw(rest_url('wsmb/v1')),
                'nonce'   => wp_create_nonce('wp_rest'),
                'month'   => $month,
                'year'    => $year,
                'perPage' => 200,
                'i18n'    => array(
                    'addCalendar' => __('Kalender hinzufügen', 'wsmb'),
                    'calendarName' => __('Kalendername', 'wsmb'),
                    'status' => __('Status', 'wsmb'),
                    'booked' => __('Gebucht', 'wsmb'),
                    'blocked' => __('Blockiert', 'wsmb'),
                    'note' => __('Notiz (optional)', 'wsmb'),
                    'save' => __('Speichern', 'wsmb'),
                    'cancel' => __('Abbrechen', 'wsmb'),
                    'overlap' => __('Zeitraum überschneidet sich', 'wsmb'),
                )
            ));
        }

        // NEU: Assets für Unterseite "Oberkalender"
        // Hinweis: Der Hook-Suffix für Submenüs eines eigenen Top-Menüs lautet in der Regel "{$parent}_page_{$slug}".
        // Für parent_slug 'wsmb' und slug 'wsmb-global' ist das typischerweise 'wsmb_page_wsmb-global'.
        if ($hook === 'wsmb_page_wsmb-global' || strpos($hook, '_page_wsmb-global') !== false) {
            // gleiche Admin-Styles nutzen
            wp_enqueue_style('wsmb-admin', WSMB_PLUGIN_URL . 'assets/admin.css', array(), '0.4.2');
            // global.js nur auf dieser Seite laden
            wp_enqueue_script('wsmb-global', WSMB_PLUGIN_URL . 'assets/global.js', array(), '0.4.2', true);

            $now = current_time('timestamp');
            $month = (int)gmdate('n', $now);
            $year  = (int)gmdate('Y', $now);

            wp_localize_script('wsmb-global', 'wsmbGlobal', array(
                'restUrl' => esc_url_raw(rest_url('wsmb/v1')),
                'nonce'   => wp_create_nonce('wp_rest'),
                'month'   => $month,
                'year'    => $year,
            ));
        }
    }

    public static function render_page() {
        include WSMB_PLUGIN_DIR . 'templates/admin-page.php';
    }

    // NEU: Sync-Seite
    public static function render_sync_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Keine Berechtigung.', 'wsmb'));
        }

        $result = null;
        if (isset($_POST['wsmb_do_sync'])) {
            check_admin_referer('wsmb_sync_now');
            if (class_exists(__NAMESPACE__.'\\Sync')) {
                $result = \WSMB\Sync::run_full_sync(true);
                // Falls das alte Initial-Flag existiert, entfernen
                delete_option('wsmb_initial_sync_needed');
                echo '<div class="notice notice-success"><p>'
                    . esc_html(sprintf('Sync abgeschlossen. %d gesamt, %d neu, %d vorhanden, %d reaktiviert.',
                        $result['total'], $result['created'], $result['existing'], $result['reactivated']))
                    . '</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Sync-Klasse nicht verfügbar.</p></div>';
            }
        }

        echo '<div class="wrap"><h1>Kalender Sync</h1>';
        echo '<p>Führt einen Vollabgleich aller Leihräder (CPT: <code>' . esc_html(\WSMB\Sync::post_type()) . '</code>) mit den Kalendern durch.</p>';
        echo '<form method="post">';
        wp_nonce_field('wsmb_sync_now');
        submit_button('Jetzt synchronisieren', 'primary', 'wsmb_do_sync');
        echo '</form>';

        if (is_array($result)) {
            echo '<h2>Ergebnis</h2>';
            echo '<ul>';
            echo '<li>Gesamt: ' . intval($result['total']) . '</li>';
            echo '<li>Neu angelegt: ' . intval($result['created']) . '</li>';
            echo '<li>Bereits vorhanden: ' . intval($result['existing']) . '</li>';
            echo '<li>Reaktiviert: ' . intval($result['reactivated']) . '</li>';
            echo '</ul>';
        }

        echo '</div>';
    }

    // NEU: Render für Oberkalender (lädt das Template)
    public static function render_global_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Keine Berechtigung.', 'wsmb'));
        }
        include WSMB_PLUGIN_DIR . 'templates/global-page.php';
    }
}