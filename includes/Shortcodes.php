<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class Shortcodes {
    public static function register_shortcodes() {
        add_shortcode('wsmb_calendar', array(self::class, 'calendar_shortcode'));
        add_shortcode('wsmb_overview', array(self::class, 'overview_shortcode'));
        // Neu: Kalender direkt für ein Leihrad-Post
        add_shortcode('wsmb_bike_calendar', array(self::class, 'bike_calendar_shortcode'));
    }

    public static function calendar_shortcode($atts) {
        $atts = shortcode_atts(array(
            'id' => 0,
            'month' => date('n'),
            'year' => date('Y'),
            'months' => 1,
            'title' => '1',
        ), $atts, 'wsmb_calendar');

        $id = (int)$atts['id'];
        if (!$id) return '';

        $month = (int)$atts['month'];
        $year  = (int)$atts['year'];
        $months = max(1, min(12, (int)$atts['months']));

        global $wpdb;
        $cal_table = DB::calendars_table();
        $cal = $wpdb->get_row($wpdb->prepare("SELECT * FROM $cal_table WHERE id = %d AND active = 1", $id), ARRAY_A);
        if (!$cal) return '';

        ob_start();
        if ($atts['title'] === '1') {
            echo '<h3 class="wsmb-title">'.esc_html($cal['name']).'</h3>';
        }
        echo '<div class="wsmb-frontend">';
        for ($i = 0; $i < $months; $i++) {
            $m = $month + $i;
            $y = $year + floor(($m - 1)/12);
            $m = (($m - 1) % 12) + 1;

            $start = sprintf('%04d-%02d-01', $y, $m);
            $end   = date('Y-m-t', strtotime($start));
            $bookings = DB::get_bookings($id, $start, $end);

            echo self::render_month_grid($y, $m, $bookings, $cal['color']);
        }
        echo '</div>';
        wp_enqueue_style('wsmb-frontend', WSMB_PLUGIN_URL . 'assets/frontend.css', array(), '0.1.0');
        return ob_get_clean();
    }

    public static function bike_calendar_shortcode($atts) {
        $atts = shortcode_atts(array(
            'post_id' => 0,
            'month' => date('n'),
            'year' => date('Y'),
            'months' => 1,
            'title' => '1',
        ), $atts, 'wsmb_bike_calendar');

        $post_id = (int)$atts['post_id'];
        if (!$post_id && is_singular() && get_post_type(get_the_ID()) === (class_exists(__NAMESPACE__.'\\Sync') ? Sync::post_type() : 'leihraeder')) {
            $post_id = get_the_ID();
        }
        if (!$post_id) return '';

        // Sicherstellen, dass ein Kalender existiert
        $calId = 0;
        $cal = DB::get_calendar_by_external('post', $post_id);
        if ($cal) {
            $calId = (int)$cal['id'];
        } else {
            // Fallback, falls Sync nicht geladen ist: Kalender on-the-fly anlegen
            if (class_exists(__NAMESPACE__.'\\Sync')) {
                $calId = Sync::ensure_calendar_for_post($post_id);
            } else {
                $name = get_the_title($post_id);
                $slug = sanitize_title(get_post_meta($post_id, 'artikelnummer', true));
                if (!$slug) $slug = sanitize_title(get_post_field('post_name', $post_id));
                if (!$slug) $slug = 'leihrad-' . $post_id;
                // Um Kollisionen zu vermeiden, hänge sicherheitshalber die ID an
                $slug = $slug . '-' . $post_id;
                $newId = DB::create_calendar($name ? $name : ('Leihrad ' . $post_id), $slug, '#0ea5e9', 'post', $post_id);
                if ($newId) $calId = (int)$newId;
            }
        }
        if (!$calId) return '';

        // Reuse calendar shortcode rendering
        return self::calendar_shortcode(array(
            'id' => $calId,
            'month' => $atts['month'],
            'year' => $atts['year'],
            'months' => $atts['months'],
            'title' => $atts['title'],
        ));
    }

    public static function overview_shortcode($atts) {
        $atts = shortcode_atts(array(
            'month' => date('n'),
            'year' => date('Y'),
            'per_row' => 3,
            'limit' => 150,
        ), $atts, 'wsmb_overview');

        $month = (int)$atts['month'];
        $year  = (int)$atts['year'];
        $limit = (int)$atts['limit'];
        $per_row = max(1, (int)$atts['per_row']);

        $cals = DB::get_calendars(array('active' => 1, 'per_page' => $limit, 'page' => 1));

        if (empty($cals)) {
            return '<div class="wsmb-overview-grid"></div>';
        }

        $ids = array_map(function($c) { return (int)$c['id']; }, $cals);
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end   = date('Y-m-t', strtotime($start));
        $bookings_map = DB::get_bookings_multi($ids, $start, $end);

        ob_start();
        echo '<div class="wsmb-overview-grid" style="display:grid;grid-template-columns:repeat('.$per_row.',1fr);gap:16px;">';
        foreach ($cals as $cal) {
            echo '<div class="wsmb-card">';
            echo '<h4>'.esc_html($cal['name']).'</h4>';
            $calId = isset($cal['id']) ? (int)$cal['id'] : 0;
            $bookings = ($calId && isset($bookings_map[$calId])) ? $bookings_map[$calId] : array();
            echo self::render_month_grid($year, $month, $bookings, isset($cal['color']) ? $cal['color'] : '#0ea5e9');
            echo '</div>';
        }
        echo '</div>';
        wp_enqueue_style('wsmb-frontend', WSMB_PLUGIN_URL . 'assets/frontend.css', array(), '0.1.0');
        return ob_get_clean();
    }

    private static function render_month_grid($year, $month, $bookings, $color) {
        $first = strtotime(sprintf('%04d-%02d-01', $year, $month));
        $days = (int)date('t', $first);
        $wday = (int)date('N', $first); // 1=Mon..7=Sun
        $booked_days = array();
        if (is_array($bookings)) {
            foreach ($bookings as $b) {
                if (!isset($b['start_date']) || !isset($b['end_date'])) continue;
                $sd = max(strtotime($b['start_date']), $first);
                $ed = min(strtotime($b['end_date']), strtotime(date('Y-m-t', $first)));
                for ($d = (int)date('j', $sd); $d <= (int)date('j', $ed); $d++) {
                    $booked_days[$d] = isset($b['status']) ? $b['status'] : 'booked'; // 'booked' or 'blocked'
                }
            }
        }
        $html = '<div class="wsmb-month">';
        $html .= '<div class="wsmb-month-header">'.esc_html(date_i18n('F Y', $first)).'</div>';
        $html .= '<div class="wsmb-weekdays">';
        $weekdays = array('Mo','Di','Mi','Do','Fr','Sa','So');
        foreach ($weekdays as $wd) $html .= '<div class="wsmb-wd">'.esc_html($wd).'</div>';
        $html .= '</div><div class="wsmb-days">';
        for ($i = 1; $i < $wday; $i++) $html .= '<div class="wsmb-day empty"></div>';
        for ($d = 1; $d <= $days; $d++) {
            $status = isset($booked_days[$d]) ? $booked_days[$d] : '';
            $class = $status ? ' booked-'.$status : '';
            $style = '';
            if ($status) $style = ' style="--wsmb-color: '.esc_attr($color).';"';
            $html .= '<div class="wsmb-day'.$class.'"'.$style.'><span>'.$d.'</span></div>';
        }
        $html .= '</div></div>';
        return $html;
    }
}