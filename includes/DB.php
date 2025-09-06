<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class DB {
    public static function calendars_table() {
        global $wpdb;
        return $wpdb->prefix . 'wsmb_calendars';
    }
    public static function bookings_table() {
        global $wpdb;
        return $wpdb->prefix . 'wsmb_bookings';
    }

    public static function create_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $cal = self::calendars_table();
        $bok = self::bookings_table();

        $sql_cal = "CREATE TABLE $cal (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            slug VARCHAR(191) NOT NULL,
            color VARCHAR(20) DEFAULT '#0ea5e9',
            active TINYINT(1) DEFAULT 1,
            external_type VARCHAR(50) NULL,
            external_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug),
            UNIQUE KEY ext_unique (external_type, external_id)
        ) $charset_collate;";

        $sql_bok = "CREATE TABLE $bok (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            calendar_id BIGINT UNSIGNED NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'booked',
            note TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY calendar_id (calendar_id),
            KEY date_span (start_date, end_date)
        ) $charset_collate;";

        dbDelta($sql_cal);
        dbDelta($sql_bok);
    }

    public static function get_calendars($args = []) {
        global $wpdb;
        $table = self::calendars_table();

        $where = 'WHERE 1=1';
        $params = [];

        if (isset($args['search']) && $args['search'] !== '') {
            $where .= " AND (name LIKE %s OR slug LIKE %s)";
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $params[] = $like;
            $params[] = $like;
        }
        if (isset($args['active'])) {
            $where .= " AND active = %d";
            $params[] = (int)$args['active'];
        }

        $order = " ORDER BY name ASC";
        $limit = "";
        if (!empty($args['per_page'])) {
            $page = max(1, (int)($args['page'] ?? 1));
            $per = min(500, max(1, (int)$args['per_page']));
            $offset = ($page - 1) * $per;
            $limit = $wpdb->prepare(" LIMIT %d OFFSET %d", $per, $offset);
        }

        $sql = "SELECT * FROM $table $where $order $limit";
        if (!empty($params)) {
            $sql = $wpdb->prepare($sql, ...$params);
        }
        return $wpdb->get_results($sql, ARRAY_A);
    }

    public static function count_calendars($args = []) {
        global $wpdb;
        $table = self::calendars_table();
        $where = 'WHERE 1=1';
        $params = [];
        if (isset($args['search']) && $args['search'] !== '') {
            $where .= " AND (name LIKE %s OR slug LIKE %s)";
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $params[] = $like;
            $params[] = $like;
        }
        if (isset($args['active'])) {
            $where .= " AND active = %d";
            $params[] = (int)$args['active'];
        }
        $sql = "SELECT COUNT(*) FROM $table $where";
        if (!empty($params)) {
            $sql = $wpdb->prepare($sql, ...$params);
        }
        return (int)$wpdb->get_var($sql);
    }

    public static function get_calendar_by_external($external_type, $external_id) {
        global $wpdb;
        $table = self::calendars_table();
        $sql = $wpdb->prepare("SELECT * FROM $table WHERE external_type = %s AND external_id = %d LIMIT 1",
            sanitize_key($external_type), (int)$external_id);
        return $wpdb->get_row($sql, ARRAY_A);
    }

    public static function get_calendar_by_slug($slug) {
        global $wpdb;
        $table = self::calendars_table();
        $sql = $wpdb->prepare("SELECT * FROM $table WHERE slug = %s LIMIT 1", sanitize_title($slug));
        return $wpdb->get_row($sql, ARRAY_A);
    }

    public static function slug_exists($slug) {
        return (bool) self::get_calendar_by_slug($slug);
    }

    public static function create_calendar($name, $slug = '', $color = '#0ea5e9', $external_type = null, $external_id = null) {
        global $wpdb;
        $table = self::calendars_table();
        if (!$slug) {
            $slug = sanitize_title($name);
        }
        $data = [
            'name' => sanitize_text_field($name),
            'slug' => sanitize_title($slug),
            'color' => sanitize_hex_color($color) ?: '#0ea5e9',
            'active' => 1,
        ];
        if ($external_type !== null && $external_id !== null) {
            $data['external_type'] = sanitize_key($external_type);
            $data['external_id'] = (int)$external_id;
        }
        $ok = $wpdb->insert($table, $data);
        if ($ok === false) return false;
        return (int)$wpdb->insert_id;
    }

    public static function update_calendar($id, $data) {
        global $wpdb;
        $table = self::calendars_table();
        $upd = [];
        if (isset($data['name'])) $upd['name'] = sanitize_text_field($data['name']);
        if (isset($data['slug'])) $upd['slug'] = sanitize_title($data['slug']);
        if (isset($data['color'])) $upd['color'] = sanitize_hex_color($data['color']) ?: '#0ea5e9';
        if (isset($data['active'])) $upd['active'] = (int)$data['active'];
        if (isset($data['external_type'])) $upd['external_type'] = sanitize_key($data['external_type']);
        if (isset($data['external_id'])) $upd['external_id'] = (int)$data['external_id'];
        if (!$upd) return false;
        return $wpdb->update($table, $upd, ['id' => (int)$id]) !== false;
    }

    public static function delete_calendar($id) {
        global $wpdb;
        $table = self::calendars_table();
        return $wpdb->delete($table, ['id' => (int)$id]) !== false;
    }

    public static function get_bookings($calendar_id, $start_date, $end_date) {
        global $wpdb;
        $table = self::bookings_table();
        $sql = $wpdb->prepare(
            "SELECT * FROM $table WHERE calendar_id = %d AND NOT (end_date < %s OR start_date > %s) ORDER BY start_date ASC",
            (int)$calendar_id, $start_date, $end_date
        );
        return $wpdb->get_results($sql, ARRAY_A);
    }

    public static function get_bookings_multi($calendar_ids, $start_date, $end_date) {
        global $wpdb;
        if (empty($calendar_ids)) return [];
        $table = self::bookings_table();
        $ids = implode(',', array_map('intval', $calendar_ids));
        $sql = $wpdb->prepare(
            "SELECT * FROM $table WHERE calendar_id IN ($ids) AND NOT (end_date < %s OR start_date > %s) ORDER BY calendar_id, start_date",
            $start_date, $end_date
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        $grouped = [];
        foreach ($rows as $r) {
            $grouped[$r['calendar_id']][] = $r;
        }
        return $grouped;
    }

    public static function create_booking($calendar_id, $start_date, $end_date, $status = 'booked', $note = '') {
        global $wpdb;
        $calendar_id = (int)$calendar_id;
        if ($end_date < $start_date) {
            [$start_date, $end_date] = [$end_date, $start_date];
        }
        $table = self::bookings_table();

        // Adjacent-Day erlaubt: echte Überschneidung vermeiden
        $overlap = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table
             WHERE calendar_id = %d
               AND NOT (end_date <= %s OR start_date >= %s)",
            $calendar_id, $start_date, $end_date
        ));
        if ($overlap > 0) {
            return new \WP_Error('wsmb_overlap', 'Der gewählte Zeitraum überschneidet sich mit einer bestehenden Buchung/Blockierung.', ['status' => 409]);
        }

        // Status inkl. 'request' zulassen
        $status = in_array($status, ['booked','outlet','request'], true) ? $status : 'request';

        $ok = $wpdb->insert($table, [
            'calendar_id' => $calendar_id,
            'start_date'  => $start_date,
            'end_date'    => $end_date,
            'status'      => $status,
            'note'        => $note ? sanitize_textarea_field($note) : null,
        ]);
        if ($ok === false) {
            return new \WP_Error('wsmb_insert_failed', 'Buchung konnte nicht gespeichert werden.', ['status' => 500]);
        }
        return (int)$wpdb->insert_id;
    }

    public static function delete_booking($id) {
        global $wpdb;
        $table = self::bookings_table();
        return $wpdb->delete($table, ['id' => (int)$id]) !== false;
    }
}