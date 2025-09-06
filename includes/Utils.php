<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class Utils {
    /**
     * Ermittelt den Kalender für einen Beitrag:
     * 1) Post-Meta
     * 2) Term-Meta (fahrradtyp – bevorzugt der Familien-Term, sonst tiefster/irgendein Term)
     * 3) Option wsmb_default_calendar_id
     */
    public static function resolve_calendar_id($post_id) {
        // 1) Direkt am Beitrag?
        $cid = (int)get_post_meta($post_id, AdminMeta::META_KEY, true);
        if ($cid > 0) return $cid;

        // 2) Über Taxonomien (Standard: fahrradtyp – per Filter erweiterbar)
        $taxes = apply_filters('wsmb_calendar_taxonomies', ['fahrradtyp']);
        foreach ($taxes as $tax) {
            if (!taxonomy_exists($tax)) continue;
            $terms = wp_get_post_terms($post_id, $tax);
            if (is_wp_error($terms) || empty($terms)) continue;

            // Tiefsten Term finden, dann dessen Parent (Familie) bevorzugen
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
                $cid = (int)get_term_meta($display->term_id, AdminMeta::META_KEY, true);
                if ($cid > 0) return $cid;
            }

            // Falls am bevorzugten Term nichts war: alle Terms der Reihe nach prüfen
            foreach ($terms as $t) {
                $cid = (int)get_term_meta($t->term_id, AdminMeta::META_KEY, true);
                if ($cid > 0) return $cid;
            }
        }

        // 3) Globaler Fallback
        $default = (int)get_option('wsmb_default_calendar_id', 0);
        return $default > 0 ? $default : 0;
    }
}