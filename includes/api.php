<?php
namespace WSMB;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

if (!defined('ABSPATH')) exit;

class Api {
    public static function register_routes() {
        // Kalender
        register_rest_route('wsmb/v1', '/calendars', array(
            array(
                'methods' => 'GET',
                'callback' => array(__CLASS__, 'get_calendars'),
                'permission_callback' => function() { return current_user_can('manage_options'); }
            ),
            array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'create_calendar'),
                'permission_callback' => function() { return current_user_can('manage_options'); }
            ),
        ));
        register_rest_route('wsmb/v1', '/calendars/(?P<id>\d+)', array(
            array(
                'methods' => 'PUT',
                'callback' => array(__CLASS__, 'update_calendar'),
                'permission_callback' => function() { return current_user_can('manage_options'); }
            ),
            array(
                'methods' => 'DELETE',
                'callback' => array(__CLASS__, 'delete_calendar'),
                'permission_callback' => function() { return current_user_can('manage_options'); }
            ),
        ));

        // Buchungen
        register_rest_route('wsmb/v1', '/bookings', array(
            array(
                'methods' => 'GET',
                'callback' => array(__CLASS__, 'get_bookings'),
                'permission_callback' => '__return_true'
            ),
            array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'create_booking'),
                // Eingeloggte Nutzer dürfen Anfragen anlegen
                'permission_callback' => function() { return current_user_can('read'); }
            ),
        ));
        register_rest_route('wsmb/v1', '/bookings/(?P<id>\d+)', array(
            array(
                'methods' => 'PUT',
                'callback' => array(__CLASS__, 'update_booking'),
                'permission_callback' => function() { return current_user_can('read'); }
            ),
            array(
                'methods' => 'DELETE',
                'callback' => array(__CLASS__, 'delete_booking'),
                'permission_callback' => function() { return current_user_can('read'); }
            ),
        ));

        // Globale Sperren (Oberkalender)
        register_rest_route('wsmb/v1', '/global-blocks', array(
            array(
                'methods' => 'GET',
                'callback' => array(__CLASS__, 'get_global_blocks'),
                'permission_callback' => '__return_true'
            ),
            array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'create_global_block'),
                'permission_callback' => function() { return current_user_can('manage_options'); }
            ),
        ));
        register_rest_route('wsmb/v1', '/global-blocks/(?P<id>\d+)', array(
            array(
                'methods' => 'DELETE',
                'callback' => array(__CLASS__, 'delete_global_block'),
                'permission_callback' => function() { return current_user_can('manage_options'); }
            ),
        ));
        register_rest_route('wsmb/v1', '/global-blocks/bulk-delete', array(
            array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'bulk_delete_global_blocks'),
                'permission_callback' => function() { return current_user_can('manage_options'); }
            ),
        ));
    }

    public static function get_calendars(WP_REST_Request $req) {
        $args = array(
            'search'   => $req->get_param('search') ?: '',
            'active'   => $req->get_param('active') !== null ? (int)$req->get_param('active') : null,
            'page'     => (int)($req->get_param('page') ?: 1),
            'per_page' => (int)($req->get_param('per_page') ?: 200),
        );
        $items = DB::get_calendars($args);
        $total = DB::count_calendars($args);
        $res = new WP_REST_Response($items, 200);
        $res->header('X-Total-Count', $total);
        return $res;
    }

    public static function create_calendar(WP_REST_Request $req) {
        $name = $req->get_param('name');
        $slug = $req->get_param('slug') ?: '';
        $color = $req->get_param('color') ?: '#0ea5e9';
        if (!$name) return new WP_Error('wsmb_invalid', 'Name ist erforderlich.', array('status' => 400));
        $id = DB::create_calendar($name, $slug, $color);
        if (!$id) return new WP_Error('wsmb_create_failed', 'Kalender konnte nicht erstellt werden.', array('status' => 500));
        return array('id' => $id);
    }

    public static function update_calendar(WP_REST_Request $req) {
        $id = (int)$req['id'];
        $ok = DB::update_calendar($id, $req->get_json_params() ?: $req->get_params());
        if ($ok === false) return new WP_Error('wsmb_update_failed', 'Update fehlgeschlagen.', array('status' => 400));
        return array('success' => true);
    }

    public static function delete_calendar(WP_REST_Request $req) {
        $id = (int)$req['id'];
        $ok = DB::delete_calendar($id);
        if ($ok === false) return new WP_Error('wsmb_delete_failed', 'Löschen fehlgeschlagen.', array('status' => 400));
        return array('success' => true);
    }

    public static function get_bookings(WP_REST_Request $req) {
        $calendar_id = (int)$req->get_param('calendar_id');
        $start = $req->get_param('start');
        $end   = $req->get_param('end');
        if (!$calendar_id || !$start || !$end) {
            return new WP_Error('wsmb_invalid', 'calendar_id, start, end sind erforderlich.', array('status' => 400));
        }
        return DB::get_bookings($calendar_id, $start, $end);
    }

    public static function create_booking(WP_REST_Request $req) {
        $p = $req->get_json_params() ?: $req->get_params();

        // Akzeptiere sowohl start_date/end_date als auch start/end
        $cal   = isset($p['calendar_id']) ? (int)$p['calendar_id'] : 0;
        $start = isset($p['start_date']) ? $p['start_date'] : (isset($p['start']) ? $p['start'] : null);
        $end   = isset($p['end_date'])   ? $p['end_date']   : (isset($p['end'])   ? $p['end']   : null);
        $status = isset($p['status']) ? $p['status'] : 'booked';
        $note   = isset($p['note']) ? $p['note'] : '';

        if (!$cal || !$start || !$end) {
            return new WP_Error('wsmb_invalid', 'calendar_id, start_date/end_date (oder start/end) sind erforderlich.', array('status' => 400));
        }

        // Wochenenden: Drüberbuchen erlaubt, ABER Start/Ende nicht auf Sa/So
        if (self::is_weekend_date($start) || self::is_weekend_date($end)) {
            return new WP_Error('wsmb_weekend_boundary', 'Start- oder Enddatum liegt auf einem Wochenende.', array('status' => 400));
        }

        // Globale Sperren: nur Start/Ende blockieren, Drüberbuchen zulassen
        if (class_exists('\\WSMB\\GlobalBlocks')) {
            \WSMB\GlobalBlocks::ensure_table();
            $startBlocked = count(\WSMB\GlobalBlocks::get($start, $start)) > 0;
            $endBlocked   = count(\WSMB\GlobalBlocks::get($end, $end)) > 0;
            if ($startBlocked || $endBlocked) {
                return new WP_Error('wsmb_global_block_boundary', 'Start- oder Enddatum fällt auf global gesperrten Tag.', array('status' => 400));
            }
        }

        // Status whitelisten – inkl. 'request' für vorläufige Anfragen
        $allowed = array('booked','outlet','request');
        if (!in_array($status, $allowed, true)) {
            $status = 'request'; // Default: Anfrage
        }

        $id = DB::create_booking($cal, $start, $end, $status, $note);
        if (is_wp_error($id)) return $id;
        return array('id' => $id);
    }

    public static function update_booking(WP_REST_Request $req) {
        $id = (int)$req['id'];
        $p = $req->get_json_params() ?: $req->get_params();
        if (!$id) return new WP_Error('wsmb_invalid', 'Buchungs-ID ist erforderlich.', array('status' => 400));

        $status = isset($p['status']) ? $p['status'] : null;
        $note   = array_key_exists('note', $p) ? sanitize_text_field($p['note']) : null;

        if ($status === 'free') {
            // "Frei kennzeichnen" = Buchung entfernen
            $ok = DB::delete_booking($id);
            if ($ok === false) return new WP_Error('wsmb_delete_failed', 'Löschen fehlgeschlagen.', array('status' => 400));
            return array('deleted' => true);
        }

        if ($status && !in_array($status, array('booked','outlet','request'), true)) {
            return new WP_Error('wsmb_invalid', 'Ungültiger Status.', array('status' => 400));
        }

        // Update nur von Status/Note (keine Datumsänderung hier)
        if (method_exists('\\WSMB\\DB', 'update_booking')) {
            $data = array();
            if ($status !== null) $data['status'] = $status;
            if ($note !== null)   $data['note']   = $note;
            if (!$data) return new WP_Error('wsmb_invalid', 'Keine Änderungen übermittelt.', array('status' => 400));
            $ok = DB::update_booking($id, $data);
            if ($ok === false) return new WP_Error('wsmb_update_failed', 'Update fehlgeschlagen.', array('status' => 400));
            return array('success' => true);
        }

        return new WP_Error('wsmb_not_supported', 'Update wird in dieser Version nicht unterstützt. Bitte löschen und neu anlegen.', array('status' => 501));
    }

    public static function delete_booking(WP_REST_Request $req) {
        $id = (int)$req['id'];
        $ok = DB::delete_booking($id);
        if ($ok === false) return new WP_Error('wsmb_delete_failed', 'Löschen fehlgeschlagen.', array('status' => 400));
        return array('success' => true);
    }

    // Global blocks API
    public static function get_global_blocks(WP_REST_Request $req) {
        $start = $req->get_param('start');
        $end   = $req->get_param('end');
        if (!$start || !$end) {
            return new WP_Error('wsmb_invalid', 'start und end sind erforderlich.', array('status' => 400));
        }
        if (!class_exists('\\WSMB\\GlobalBlocks')) {
            return new WP_Error('wsmb_missing', 'GlobalBlocks ist nicht verfügbar.', array('status' => 500));
        }
        \WSMB\GlobalBlocks::ensure_table();
        return \WSMB\GlobalBlocks::get($start, $end);
    }

    public static function create_global_block(WP_REST_Request $req) {
        $p = $req->get_json_params() ?: $req->get_params();
        $start = isset($p['start_date']) ? $p['start_date'] : null;
        $end   = isset($p['end_date']) ? $p['end_date'] : null;
        $label = isset($p['label']) ? sanitize_text_field($p['label']) : '';
        if (!$start || !$end) {
            return new WP_Error('wsmb_invalid', 'start_date und end_date sind erforderlich.', array('status' => 400));
        }
        if (!class_exists('\\WSMB\\GlobalBlocks')) {
            return new WP_Error('wsmb_missing', 'GlobalBlocks ist nicht verfügbar.', array('status' => 500));
        }
        \WSMB\GlobalBlocks::ensure_table();
        $id = \WSMB\GlobalBlocks::create($start, $end, $label);
        if (!$id) return new WP_Error('wsmb_create_failed', 'Globaler Block konnte nicht erstellt werden.', array('status' => 500));
        return array('id' => $id);
    }

    public static function delete_global_block(WP_REST_Request $req) {
        $id = (int)$req['id'];
        if (!class_exists('\\WSMB\\GlobalBlocks')) {
            return new WP_Error('wsmb_missing', 'GlobalBlocks ist nicht verfügbar.', array('status' => 500));
        }
        \WSMB\GlobalBlocks::ensure_table();
        $ok = \WSMB\GlobalBlocks::delete($id);
        if (!$ok) return new WP_Error('wsmb_delete_failed', 'Löschen fehlgeschlagen.', array('status' => 400));
        return array('success' => true);
    }

    public static function bulk_delete_global_blocks(WP_REST_Request $req) {
        $p = $req->get_json_params() ?: $req->get_params();
        $start = isset($p['start']) ? $p['start'] : null;
        $end   = isset($p['end']) ? $p['end'] : null;
        if (!$start || !$end) {
            return new WP_Error('wsmb_invalid', 'start und end sind erforderlich.', array('status' => 400));
        }
        if (!class_exists('\\WSMB\\GlobalBlocks')) {
            return new WP_Error('wsmb_missing', 'GlobalBlocks ist nicht verfügbar.', array('status' => 500));
        }
        \WSMB\GlobalBlocks::ensure_table();
        $cnt = \WSMB\GlobalBlocks::delete_in_range($start, $end);
        return array('deleted' => (int)$cnt);
    }

    // Hilfsfunktionen
    private static function is_weekend_date($date) {
        try {
            $dt = new \DateTimeImmutable($date);
        } catch (\Exception $ex) {
            return true;
        }
        $dow = (int)$dt->format('N'); // 1=Mo..7=So
        return ($dow === 6 || $dow === 7);
    }
}