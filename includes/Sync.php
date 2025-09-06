<?php
namespace WSMB;

if (!defined('ABSPATH')) exit;

class Sync {

    public static function post_type() {
        // Erlaubt Anpassung per Filter, Default = 'leihraeder'
        return apply_filters('wsmb_sync_post_type', 'leihraeder');
    }

    public static function article_meta_key() {
        // Erlaubt Anpassung per Filter, Default = 'artikelnummer'
        return apply_filters('wsmb_article_number_meta_key', 'artikelnummer');
    }

    public static function boot() {
        $pt = self::post_type();

        // Initialer Vollabgleich einmalig nach Aktivierung
        add_action('admin_init', [self::class, 'maybe_initial_sync']);

        // Laufende Synchronisation
        add_action("save_post_{$pt}", [self::class, 'on_save'], 20, 3);
        add_action('trashed_post', [self::class, 'on_trashed']);
        add_action('untrashed_post', [self::class, 'on_untrashed']);
        add_action('before_delete_post', [self::class, 'on_before_delete']);
    }

    public static function maybe_initial_sync() {
        if (!get_option('wsmb_initial_sync_needed')) return;
        if (!post_type_exists(self::post_type())) return;

        $stats = self::run_full_sync(false);
        // Flag entfernen, damit nicht jedes Mal neu läuft
        delete_option('wsmb_initial_sync_needed');
    }

    public static function on_save($post_id, $post, $update) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($post_id)) return;
        if ($post->post_type !== self::post_type()) return;

        $cal = DB::get_calendar_by_external('post', $post_id);

        $name = get_the_title($post_id);
        $slug = self::compute_slug_for_post($post_id, $post);
        $active = ($post->post_status === 'trash') ? 0 : 1;

        if ($cal) {
            $upd = [];
            if ($cal['name'] !== $name) $upd['name'] = $name;
            if ($slug && $cal['slug'] !== $slug) {
                $upd['slug'] = self::unique_slug($slug, (int)$cal['id']);
            }
            if ((int)$cal['active'] !== $active) $upd['active'] = $active;
            if ($upd) DB::update_calendar((int)$cal['id'], $upd);
        } else {
            $slugUnique = self::unique_slug($slug ?: sanitize_title($name));
            DB::create_calendar($name, $slugUnique, '#0ea5e9', 'post', $post_id);
        }
    }

    public static function on_trashed($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== self::post_type()) return;
        $cal = DB::get_calendar_by_external('post', $post_id);
        if ($cal) DB::update_calendar((int)$cal['id'], ['active' => 0]);
    }

    public static function on_untrashed($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== self::post_type()) return;
        $cal = DB::get_calendar_by_external('post', $post_id);
        if ($cal) DB::update_calendar((int)$cal['id'], ['active' => 1]);
    }

    public static function on_before_delete($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== self::post_type()) return;
        $cal = DB::get_calendar_by_external('post', $post_id);
        if (!$cal) return;

        $delete = apply_filters('wsmb_delete_calendar_on_post_delete', false, $post_id, $cal);
        if ($delete) {
            DB::delete_calendar((int)$cal['id']); // Buchungen werden via FK (falls vorhanden) oder ON DELETE CASCADE-Logik gelöscht
        } else {
            DB::update_calendar((int)$cal['id'], ['active' => 0]);
        }
    }

    public static function ensure_calendar_for_post($post_id) {
        $cal = DB::get_calendar_by_external('post', $post_id);
        if ($cal) return (int)$cal['id'];
        $post = get_post($post_id);
        if (!$post) return 0;
        $name = get_the_title($post_id);
        $slug = self::unique_slug(self::compute_slug_for_post($post_id, $post) ?: sanitize_title($name));
        return (int) DB::create_calendar($name, $slug, '#0ea5e9', 'post', $post_id);
    }

    // NEU: Vollabgleich manuell/anstoßbar
    // Gibt Stats zurück: ['total'=>..., 'created'=>..., 'existing'=>..., 'reactivated'=>...]
    public static function run_full_sync($force = true) {
        $pt = self::post_type();
        if (!post_type_exists($pt)) return ['total' => 0, 'created' => 0, 'existing' => 0, 'reactivated' => 0];

        $posts = get_posts([
            'post_type'      => $pt,
            'post_status'    => ['publish','draft','pending','private','future','trash'],
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ]);

        $created = 0;
        $existing = 0;
        $reactivated = 0;

        foreach ($posts as $pid) {
            $cal = DB::get_calendar_by_external('post', $pid);
            if ($cal) {
                $existing++;
                // Optional: bei manuellem Sync wieder aktivieren, wenn der Post nicht im Papierkorb ist
                $p = get_post($pid);
                if ($p && $p->post_status !== 'trash' && (int)$cal['active'] === 0) {
                    DB::update_calendar((int)$cal['id'], ['active' => 1]);
                    $reactivated++;
                }
                // Namen/Slug nachziehen
                $name = get_the_title($pid);
                $slug = self::compute_slug_for_post($pid, $p);
                $upd = [];
                if ($name && $cal['name'] !== $name) $upd['name'] = $name;
                if ($slug && $cal['slug'] !== $slug) $upd['slug'] = self::unique_slug($slug, (int)$cal['id']);
                if ($upd) DB::update_calendar((int)$cal['id'], $upd);
            } else {
                $name = get_the_title($pid);
                $slug = self::unique_slug(self::compute_slug_for_post($pid, get_post($pid)) ?: sanitize_title($name));
                $newId = DB::create_calendar($name, $slug, '#0ea5e9', 'post', $pid);
                if ($newId) $created++;
            }
        }

        return [
            'total'       => count($posts),
            'created'     => $created,
            'existing'    => $existing,
            'reactivated' => $reactivated,
        ];
    }

    private static function compute_slug_for_post($post_id, $post = null) {
        if (!$post) $post = get_post($post_id);
        $title = $post ? $post->post_title : '';
        $metaKey = self::article_meta_key();
        $metaSku = $metaKey ? get_post_meta($post_id, $metaKey, true) : '';

        if (!empty($metaSku)) {
            $slug = sanitize_title($metaSku);
            if ($slug) return $slug;
        }

        // Versuche SKU/Artikelnummer aus Titel zu extrahieren
        $candidates = [];

        // Muster: "Art. 12345", "Artikel 12345", "SKU ABC-123", "Nr. 9876", "#1234"
        if (preg_match('/(?:Art\.?|Artikel|SKU|Nr\.?|#)\s*[:#\-]?\s*([A-Za-z0-9\-_.\/]+)\b/u', $title, $m)) {
            $candidates[] = $m[1];
        }
        // Muster in Klammern: "(12345)" oder "(SKU ABC-123)"
        if (preg_match('/\((?:SKU|Art\.?|Artikel)?\s*([A-Za-z0-9\-_.\/]{3,})\)/u', $title, $m)) {
            $candidates[] = $m[1];
        }
        // Letztes Wort, wenn es wie eine Artikelnummer aussieht (>=3 Zeichen, alphanum + -_.)
        if (preg_match('/([A-Za-z0-9][A-Za-z0-9\-_.\/]{2,})$/u', $title, $m)) {
            $candidates[] = $m[1];
        }

        foreach ($candidates as $cand) {
            $slug = sanitize_title($cand);
            if ($slug) return $slug;
        }

        // Fallback: Postname
        return sanitize_title($post ? ($post->post_name ?: $title) : $title);
    }

    private static function unique_slug($base, $ignore_calendar_id = 0) {
        $slug = sanitize_title($base);
        if (!$slug) $slug = 'kalender';
        $try = $slug;
        $i = 2;
        while (true) {
            $existing = DB::get_calendar_by_slug($try);
            if (!$existing) return $try;
            if ($ignore_calendar_id && (int)$existing['id'] === (int)$ignore_calendar_id) return $try;
            $try = $slug . '-' . $i;
            $i++;
            if ($i > 200) {
                $try = $slug . '-' . uniqid();
                if (!DB::slug_exists($try)) return $try;
            }
        }
    }
}