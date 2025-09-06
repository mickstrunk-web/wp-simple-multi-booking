<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class Frontend {
    public static function init() {
        add_action('wp_enqueue_scripts', [__CLASS__, 'register_assets']);
        add_shortcode('wsmb_calendar', [__CLASS__, 'shortcode']);
        add_shortcode('wsmb_cal', [__CLASS__, 'shortcode']); // Alias
        add_shortcode('wsmb_ping', function(){ return 'WSMB OK'; });
    }

    public static function register_assets() {
        // Stelle sicher, dass WSMB_PLUGIN_FILE auf dein Plugin-Hauptfile zeigt (Konstante).
        $base_dir = plugin_dir_path(WSMB_PLUGIN_FILE);
        $base_url = plugin_dir_url(WSMB_PLUGIN_FILE);

        $css_rel = 'assets/frontend.css';
        $js_rel  = 'assets/frontend.js';

        // Cache-Busting über filemtime
        $css_ver = file_exists($base_dir . $css_rel) ? filemtime($base_dir . $css_rel) : '1.3.1';
        $js_ver  = file_exists($base_dir . $js_rel)  ? filemtime($base_dir . $js_rel)  : '1.3.1';

        wp_register_style('wsmb-frontend', $base_url . $css_rel, [], $css_ver);
        // im Head laden (letztes Argument false), damit Themes ohne wp_footer() nicht blocken
        wp_register_script('wsmb-frontend', $base_url . $js_rel, [], $js_ver, false);
    }

    public static function shortcode($atts = []) {
        $atts = shortcode_atts([
            'id' => 0,
            'overflow_days' => 10,
            'start_month' => date('n'),
            'start_year' => date('Y'),
            'months' => 1,           // NEU: 1 oder 2 Monate anzeigen
            'readonly' => '1',       // '0' = Bedien-UI (Abholung/Rückgabe + Buchen) anzeigen
            'min_days' => 2,
            'max_days' => 7,
            'wizard_url' => '',      // NEU: Redirect-URL nach „Buchen“ (Step-Seite)
            'debug' => '0'
        ], $atts, 'wsmb_calendar');

        $calendar_id = (int)$atts['id'];
        $debug = ($atts['debug'] === '1');

        if ($calendar_id <= 0) {
            $post_id = get_the_ID();
            if ($post_id && class_exists('\\WSMB\\Utils')) {
                $calendar_id = \WSMB\Utils::resolve_calendar_id($post_id);
            } elseif ($post_id && class_exists('\\WSMB\\AdminMeta')) {
                $calendar_id = (int)get_post_meta($post_id, AdminMeta::META_KEY, true);
            }
        }

        if ($calendar_id <= 0) {
            $msg = 'Kein Kalender verknüpft.';
            if ($debug) { $msg .= ' (resolve=0)'; }
            return '<div class="wsmb-frontend-error">'.$msg.'</div>';
        }

        wp_enqueue_style('wsmb-frontend');
        wp_enqueue_script('wsmb-frontend');

        $cfg = [
            'restUrl' => esc_url_raw(rest_url('wsmb/v1')),
            'restNonce' => wp_create_nonce('wp_rest'),
            'calendarId' => $calendar_id,
            'overflowDays' => max(0, (int)$atts['overflow_days']),
            'startMonth' => max(1, min(12, (int)$atts['start_month'])),
            'startYear' => max(1970, min(2099, (int)$atts['start_year'])),
            'months' => max(1, min(2, (int)$atts['months'])), // 1 oder 2
            'readonly' => $atts['readonly'] !== '0',
            'wizardUrl' => esc_url_raw($atts['wizard_url']),
            'constraints' => [
                'minDays' => max(1, (int)$atts['min_days']),
                'maxDays' => max(1, (int)$atts['max_days']),
            ],
            'i18n' => [
                'months' => ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'],
                'weekdays_short' => ['Mo','Di','Mi','Do','Fr','Sa','So'],
                'weekend' => 'Wochenende',
                'global' => 'Global gesperrt',
                'booked' => 'Gebucht',
                'outlet' => 'Blockiert',
                'request' => 'Anfrage',
                'free' => 'Frei',
                'nextMonth' => 'Folgemonat',
                'loading' => 'Lade…',
                'pickup' => 'Abholung',
                'return' => 'Rückgabe',
                'bookNow' => 'Buchen',
                'rangeHint' => 'Bitte Zeitraum wählen (2–7 Tage).',
            ]
        ];

        $id_attr = 'wsmb-frontend-' . uniqid('', true);
        $inline = 'window.__WSMB_FRONTEND__ = window.__WSMB_FRONTEND__ || {}; window.__WSMB_FRONTEND__['
            . json_encode($id_attr) . '] = ' . wp_json_encode($cfg) . ';';
        wp_add_inline_script('wsmb-frontend', $inline, 'before');

        ob_start();
        if ($debug) {
            echo '<!-- WSMB calendarId=' . (int)$calendar_id
               . ' months=' . (int)$cfg['months']
               . ' min=' . (int)$cfg['constraints']['minDays']
               . ' max=' . (int)$cfg['constraints']['maxDays'] . ' -->';
        }
        ?>
        <div id="<?php echo esc_attr($id_attr); ?>" class="wsmb-frontend" data-calendar-id="<?php echo (int)$calendar_id; ?>">
            <div class="wsmb-front-body"><?php echo esc_html($cfg['i18n']['loading']); ?></div>

            <?php if ($atts['readonly'] === '0'): ?>
            <!-- Buchungs-Panel sichtbar, weil readonly="0" -->
            <div class="wsmb-booking-panel" aria-live="polite">
                <div class="wsmb-booking-row">
                    <label>
                        <?php echo esc_html($cfg['i18n']['pickup']); ?>
                        <input type="date" class="wsmb-pickup" />
                    </label>
                    <label>
                        <?php echo esc_html($cfg['i18n']['return']); ?>
                        <input type="date" class="wsmb-return" />
                    </label>
                    <button type="button" class="wsmb-book-btn"><?php echo esc_html($cfg['i18n']['bookNow']); ?></button>
                </div>
                <div class="wsmb-booking-hint"><?php echo esc_html($cfg['i18n']['rangeHint']); ?></div>
                <div class="wsmb-booking-error" role="alert" style="display:none"></div>
                <div class="wsmb-booking-ok" role="status" style="display:none"></div>
            </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}