<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class TaxMeta {
    public static function init() {
        add_action('init', [__CLASS__, 'register_hooks']);
    }

    public static function register_hooks() {
        // Standard: Taxonomie "fahrradtyp". Per Filter erweiterbar.
        $taxes = apply_filters('wsmb_calendar_taxonomies', ['fahrradtyp']);
        foreach ($taxes as $tax) {
            add_action($tax . '_edit_form_fields', [__CLASS__, 'edit_field'], 10, 2);
            add_action('edited_' . $tax, [__CLASS__, 'save_field'], 10, 2);
        }
    }

    public static function edit_field(\WP_Term $term, $taxonomy) {
        $field = AdminMeta::META_KEY; // 'wsmb_calendar_id'
        $current = (int)get_term_meta($term->term_id, $field, true);

        // Kalender laden
        $calendars = [];
        if (class_exists('\\WSMB\\DB')) {
            try {
                $calendars = \WSMB\DB::get_calendars([
                    'active' => 1,
                    'page' => 1,
                    'per_page' => 500,
                    'search' => ''
                ]);
            } catch (\Throwable $e) { /* noop */ }
        }

        wp_nonce_field('wsmb_tax_meta_'.$taxonomy, 'wsmb_tax_meta_nonce_'.$taxonomy);
        ?>
        <tr class="form-field">
            <th scope="row"><label for="wsmb_tax_calendar_select"><?php esc_html_e('Verknüpfter Kalender (Standard für diesen Typ)', 'wsmb'); ?></label></th>
            <td>
                <select name="<?php echo esc_attr($field); ?>" id="wsmb_tax_calendar_select">
                    <option value="0"><?php esc_html_e('— Kein Kalender —', 'wsmb'); ?></option>
                    <?php
                    if (is_array($calendars)) {
                        foreach ($calendars as $cal) {
                            $id = (int)($cal['id'] ?? 0);
                            $name = esc_html($cal['name'] ?? ('Kalender #'.$id));
                            printf(
                                '<option value="%d"%s>%s</option>',
                                $id,
                                selected($current, $id, false),
                                $name
                            );
                        }
                    }
                    ?>
                </select>
                <p class="description">
                    <?php esc_html_e('Wird verwendet, wenn beim einzelnen Rad kein Kalender gesetzt ist. Bikes können das hier gesetzte Standard-Mapping überschreiben.', 'wsmb'); ?>
                </p>
            </td>
        </tr>
        <?php
    }

    public static function save_field($term_id, $tt_id) {
        $taxonomy = isset($_POST['taxonomy']) ? sanitize_key($_POST['taxonomy']) : '';
        if (!$taxonomy) return;
        $nonce_key = 'wsmb_tax_meta_nonce_' . $taxonomy;
        if (!isset($_POST[$nonce_key]) || !wp_verify_nonce($_POST[$nonce_key], 'wsmb_tax_meta_'.$taxonomy)) return;

        $field = AdminMeta::META_KEY;
        $val = isset($_POST[$field]) ? (int)$_POST[$field] : 0;

        if ($val > 0) {
            update_term_meta($term_id, $field, $val);
        } else {
            delete_term_meta($term_id, $field);
        }
    }
}