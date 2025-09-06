<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class GlobalBlocks {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'wsmb_global_blocks';
    }

    public static function boot() {
        add_action('plugins_loaded', [__CLASS__, 'ensure_table']);
    }

    public static function ensure_table() {
        global $wpdb;
        $table = self::table();
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            label VARCHAR(190) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY start_date (start_date),
            KEY end_date (end_date)
        ) {$charset_collate};";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function normalize_range($start, $end) {
        try {
            $s = new \DateTimeImmutable($start);
            $e = new \DateTimeImmutable($end);
        } catch (\Exception $e) {
            return [null, null];
        }
        if ($e < $s) { $tmp = $s; $s = $e; $e = $tmp; }
        return [$s->format('Y-m-d'), $e->format('Y-m-d')];
    }

    public static function create($start, $end, $label = '') {
        global $wpdb;
        [$s, $e] = self::normalize_range($start, $end);
        if (!$s || !$e) return false;
        return $wpdb->insert(self::table(), [
            'start_date' => $s,
            'end_date'   => $e,
            'label'      => $label,
        ], ['%s','%s','%s']) ? (int)$wpdb->insert_id : false;
    }

    public static function delete($id) {
        global $wpdb;
        return $wpdb->delete(self::table(), ['id' => (int)$id], ['%d']) !== false;
    }

    public static function delete_in_range($start, $end) {
        global $wpdb;
        [$s, $e] = self::normalize_range($start, $end);
        if (!$s || !$e) return 0;
        $table = self::table();
        return $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE NOT (end_date < %s OR start_date > %s)",
            $s, $e
        ));
    }

    public static function has_between($start, $end) {
        global $wpdb;
        [$s, $e] = self::normalize_range($start, $end);
        if (!$s || !$e) return true;
        $table = self::table();
        $cnt = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE NOT (end_date < %s OR start_date > %s)",
            $s, $e
        ));
        return $cnt > 0;
    }

    public static function get($start, $end) {
        global $wpdb;
        [$s, $e] = self::normalize_range($start, $end);
        if (!$s || !$e) return [];
        $table = self::table();
        return $wpdb->get_results($wpdb->prepare(
            "SELECT id, start_date, end_date, label FROM {$table}
             WHERE NOT (end_date < %s OR start_date > %s)
             ORDER BY start_date ASC",
            $s, $e
        ), ARRAY_A) ?: [];
    }
}