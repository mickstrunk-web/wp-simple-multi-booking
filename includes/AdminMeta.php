<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class AdminMeta {
    const META_KEY = 'wsmb_calendar_id';

    public static function init() {
        if (is_admin()) {
            add_action('add_meta_boxes', [__CLASS__, 'add_meta_box']);
            add_action('save_post', [__CLASS__, 'save_meta'], 10, 2);
        }
    }

    public static function get_target_post_types() {
        // Woo "product", optional "bike", dein CPT "leihraeder"; Fallback: "post"
        $pts = [];
        if (post_type_exists('product'))    $pts[] = 'product';
        if (post_type_exists('bike'))       $pts[] = 'bike';
        if (post_type_exists('leihraeder')) $pts[] = 'leihraeder';
        if (empty($pts)) $pts = ['post'];
        return apply_filters('wsmb_calendar_post_types', $pts);
    }

    public static function add_meta_box() {
        foreach (self::get_target_post_types() as $pt) {
            add_meta_box(
                'wsmb_calendar_meta',
                __('Verknüpfter Kalender', 'wsmb'),
                [__CLASS__, 'render_meta_box'],
                $pt,
                'side',
                'default'
            );
        }
    }

    public static function render_meta_box(\WP_Post $post) {
        wp_nonce_field('wsmb_calendar_meta', 'wsmb_calendar_meta_nonce');
        $current = (int)get_post_meta($post->ID, self::META_KEY, true);

        // Kalender laden
        $cals = [];
        if (class_exists('\\WSMB\\DB')) {
            try {
                $cals = \WSMB\DB::get_calendars([
                    'active' => 1,
                    'page' => 1,
                    'per_page' => 500,
                    'search' => ''
                ]);
            } catch (\Throwable $e) { /* noop */ }
        }

        // Hinweis, falls Typ-Standard existiert
        $inherited = 0;
        if ($current <= 0 && class_exists('\\WSMB\\Utils')) {
            // Versuche nur den Typ-Standard zu lesen, ohne globalen Fallback
            $taxes = apply_filters('wsmb_calendar_taxonomies', ['fahrradtyp']);
            foreach ($taxes as $tax) {
                if (!taxonomy_exists($tax)) continue;
                $terms = wp_get_post_terms($post->ID, $tax);
                if (is_wp_error($terms) || empty($terms)) continue;
                $deepest = null; $maxDepth = -1;
                foreach ($terms as $t) {
                    $anc = get_ancestors($t->term_id, $tax);
                    $depth = is_array($anc) ? count($anc) : 0;
                    if ($depth > $maxDepth) { $maxDepth = $depth; $deepest = $t; }
                }
                $display = $deepest;
                if ($deepest && $deepest->parent) {
                    $parent = get_term($deepest->parent, $tax);
                    if ($parent && !is_wp_error($parent)) $display = $parent;
                }
                if ($display) {
                    $inherited = (int)get_term_meta($display->term_id, self::META_KEY, true);
                }
                if ($inherited > 0) break;
            }
        }
        ?>
        <p><label for="wsmb_calendar_select"><?php _e('Kalender wählen, der diesem Bike/Produkt zugeordnet ist.', 'wsmb'); ?></label></p>
        <select id="wsmb_calendar_select" name="wsmb_calendar_id" style="width:100%;">
            <option value="0"><?php _e('— Kein Kalender (vom Typ erben) —', 'wsmb'); ?></option>
            <?php
            if (is_array($cals)) {
                foreach ($cals as $cal) {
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
        <?php if ($current <= 0 && $inherited > 0): ?>
            <p class="description"><?php echo esc_html(sprintf(__('Aktuell wird der Kalender #%d vom Fahrradtyp geerbt.', 'wsmb'), $inherited)); ?></p>
        <?php else: ?>
            <p class="description"><?php esc_html_e('Lässt du die Auswahl leer, wird (falls gesetzt) der Standard-Kalender des Fahrradtyps verwendet.', 'wsmb'); ?></p>
        <?php endif; ?>
        <?php
    }

    public static function save_meta($post_id, $post) {
        if (!isset($_POST['wsmb_calendar_meta_nonce']) || !wp_verify_nonce($_POST['wsmb_calendar_meta_nonce'], 'wsmb_calendar_meta')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;

        $val = isset($_POST['wsmb_calendar_id']) ? (int)$_POST['wsmb_calendar_id'] : 0;
        if ($val > 0) {
            update_post_meta($post_id, self::META_KEY, $val);
        } else {
            delete_post_meta($post_id, self::META_KEY);
        }
    }
}