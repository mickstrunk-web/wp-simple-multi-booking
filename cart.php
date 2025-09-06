<?php
/*
Template Name: Anfrage (Cart) – v6.1.5
*/
get_header();

$calendar_id = isset($_GET['cal']) ? (int) $_GET['cal'] : 0;
$request_id  = isset($_GET['r'])   ? (int) $_GET['r']   : 0;
$step        = isset($_GET['step']) ? (int) $_GET['step'] : 1;
$bike_id     = isset($_GET['bike']) ? (int) $_GET['bike'] : 0;

// Konfiguration fürs JS
$rest_url   = esc_url_raw( rest_url('wsmb/v1') );
$rest_nonce = wp_create_nonce('wp_rest');

// Back-Link für Step 1: zur konkreten Leihrad-Seite, Fallback zur Übersicht
$back_url_bike = $bike_id ? get_permalink($bike_id) : get_post_type_archive_link('leihraeder');

// Wizard-URL: Bike-ID anhängen, damit sie beim Redirect (Step 1 -> Step 2) erhalten bleibt
$wizard_url = get_permalink();
if ($bike_id) {
  $wizard_url = add_query_arg(['bike' => $bike_id], $wizard_url);
}

// Basis-URL für Fallback-Navigation (cal/bike/r erhalten)
$base_url_args = [];
if ($calendar_id) $base_url_args['cal'] = $calendar_id;
if ($bike_id)     $base_url_args['bike'] = $bike_id;
if ($request_id)  $base_url_args['r'] = $request_id;
$base_url = add_query_arg($base_url_args, get_permalink());
$prev_url = add_query_arg(['step' => max(1, $step-1)], $base_url);
$next_url = add_query_arg(['step' => $step+1], $base_url);
?>
<div class="cart-container" style="max-width:1100px;margin:28px auto;padding:0 16px;">
  <h1>Anfrage</h1>

  <?php if ($calendar_id <= 0 && $step === 1): ?>
    <div class="wsmb-frontend-error" style="max-width:800px;margin:24px 0;">
      Fehlende Kalender-ID (?cal=). Bitte über den Produktbutton kommen.
    </div>
  <?php endif; ?>

  <ol class="cart-steps" style="display:flex;gap:12px;flex-wrap:wrap;padding-left:18px;">
    <li<?php if($step===1) echo ' style="font-weight:700"'; ?>>Schritt 1: Zeitraum wählen</li>
    <li<?php if($step===2) echo ' style="font-weight:700"'; ?>>Schritt 2: E-Mail</li>
    <li<?php if($step===3) echo ' style="font-weight:700"'; ?>>Schritt 3: Name</li>
    <li<?php if($step===4) echo ' style="font-weight:700"'; ?>>Schritt 4: Kartennummer</li>
    <li<?php if($step===5) echo ' style="font-weight:700"'; ?>>Schritt 5: Standort</li>
    <li<?php if($step===6) echo ' style="font-weight:700"'; ?>>Schritt 6: Übersicht</li>
    <li<?php if($step===7) echo ' style="font-weight:700"'; ?>>Schritt 7: Anfrage stellen</li>
  </ol>

  <?php if ($step === 1): ?>
    <p>Bitte wähle deinen Abhol- und Rückgabezeitraum. Nach „Buchen“ wird die Anfrage für dich vorgemerkt.</p>
    <?php
      echo do_shortcode(sprintf(
        '[wsmb_cal id="%d" months="2" readonly="0" overflow_days="0" wizard_url="%s" min_days="2" max_days="7"]',
        $calendar_id,
        esc_url($wizard_url)
      ));
    ?>
    <div class="cart-nav" style="margin-top:16px;display:flex;gap:12px;flex-wrap:wrap;">
      <a class="leihraeder-step-btn" href="<?php echo esc_url($back_url_bike); ?>">&laquo; Zurück zum Rad</a>
    </div>

  <?php elseif ($step === 2): ?>
    <div class="cart-form">
      <label style="display:block;margin:12px 0;">
        E-Mail-Adresse
        <input type="email" id="cart-email" class="cart-input" style="display:block;width:360px;max-width:96%;padding:10px;border:1px solid #d1d5db;border-radius:6px;" placeholder="name@beispiel.de" />
      </label>
      <div id="cart-error" style="display:none;color:#b91c1c;font-weight:600;"></div>
    </div>
    <div class="cart-nav" style="display:flex;gap:12px;margin-top:16px;">
      <a class="leihraeder-step-btn" id="btn-back" role="button" href="<?php echo esc_url($prev_url); ?>">Zurück</a>
      <a class="leihraeder-step-btn" id="btn-next" role="button" href="<?php echo esc_url($next_url); ?>">Weiter</a>
    </div>

  <?php elseif ($step === 3): ?>
    <div class="cart-form">
      <div style="display:flex;gap:16px;flex-wrap:wrap;">
        <label style="display:block;margin:12px 0;flex:1;min-width:240px;">
          Vorname
          <input type="text" id="cart-fname" class="cart-input" style="display:block;width:100%;max-width:100%;padding:10px;border:1px solid #d1d5db;border-radius:6px;" />
        </label>
        <label style="display:block;margin:12px 0;flex:1;min-width:240px;">
          Nachname
          <input type="text" id="cart-lname" class="cart-input" style="display:block;width:100%;max-width:100%;padding:10px;border:1px solid #d1d5db;border-radius:6px;" />
        </label>
      </div>
      <div id="cart-error" style="display:none;color:#b91c1c;font-weight:600;"></div>
    </div>
    <div class="cart-nav" style="display:flex;gap:12px;margin-top:16px;">
      <a class="leihraeder-step-btn" id="btn-back" role="button" href="<?php echo esc_url($prev_url); ?>">Zurück</a>
      <a class="leihraeder-step-btn" id="btn-next" role="button" href="<?php echo esc_url($next_url); ?>">Weiter</a>
    </div>

  <?php elseif ($step === 4): ?>
    <div class="cart-form">
      <label style="display:block;margin:12px 0;">
        Kartennummer (4 Ziffern)
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="4" id="cart-card4" class="cart-input" style="display:block;width:160px;max-width:60%;padding:10px;border:1px solid #d1d5db;border-radius:6px;" placeholder="1234" />
      </label>
      <div id="cart-error" style="display:none;color:#b91c1c;font-weight:600;"></div>
    </div>
    <div class="cart-nav" style="display:flex;gap:12px;margin-top:16px;">
      <a class="leihraeder-step-btn" id="btn-back" role="button" href="<?php echo esc_url($prev_url); ?>">Zurück</a>
      <a class="leihraeder-step-btn" id="btn-next" role="button" href="<?php echo esc_url($next_url); ?>">Weiter</a>
    </div>

  <?php elseif ($step === 5): ?>
    <div class="cart-form">
      <label style="display:block;margin:12px 0;">
        Standort
        <select id="cart-location" class="cart-input" style="display:block;width:360px;max-width:96%;padding:10px;border:1px solid #d1d5db;border-radius:6px;">
          <option value="">Bitte auswählen …</option>
          <option value="HOME">HOME</option>
          <option value="HQ">HQ</option>
          <option value="ETL">ETL</option>
          <option value="MONTABAUR">MONTABAUR</option>
          <option value="FACTORY">FACTORY</option>
          <option value="WAREHOUSE">WAREHOUSE</option>
          <option value="EXTERN">EXTERN</option>
        </select>
      </label>
      <div id="cart-location-extern-wrap" style="display:none;margin:8px 0 0 0;">
        <label style="display:block;">
          Bitte trage deinen Standort ein (z. B. München, Amsterdam …)
          <input type="text" id="cart-location-extern" class="cart-input" style="display:block;width:420px;max-width:96%;padding:10px;border:1px solid #d1d5db;border-radius:6px;" placeholder="z. B. München, Amsterdam …" />
        </label>
      </div>
      <div id="cart-error" style="display:none;color:#b91c1c;font-weight:600;margin-top:8px;"></div>
    </div>
    <div class="cart-nav" style="display:flex;gap:12px;margin-top:16px;">
      <a class="leihraeder-step-btn" id="btn-back" role="button" href="<?php echo esc_url($prev_url); ?>">Zurück</a>
      <a class="leihraeder-step-btn" id="btn-next" role="button" href="<?php echo esc_url($next_url); ?>">Weiter</a>
    </div>

  <?php elseif ($step === 6): ?>
    <div id="cart-summary" style="margin:12px 0;line-height:1.6;">
      Lade Zusammenfassung…
    </div>
    <div class="cart-nav" style="display:flex;gap:12px;margin-top:16px;">
      <a class="leihraeder-step-btn" id="btn-back" role="button" href="<?php echo esc_url($prev_url); ?>">Zurück</a>
      <a class="leihraeder-step-btn" id="btn-next" role="button" href="<?php echo esc_url($next_url); ?>">Weiter</a>
    </div>

  <?php elseif ($step === 7): ?>
    <div class="cart-cf7-wrap" style="margin:12px 0;">
      <?php echo do_shortcode('[contact-form-7 id="91" title="Leihrad Anfrage"]'); ?>
    </div>
    <div class="cart-nav" style="display:flex;gap:12px;margin-top:16px;">
      <a class="leihraeder-step-btn" id="btn-back" role="button" href="<?php echo esc_url($prev_url); ?>">Zurück</a>
    </div>
    <div id="cart-success" style="display:none;color:#065f46;font-weight:700;margin-top:12px;">
      Vielen Dank! Deine Anfrage wurde übermittelt.
    </div>
  <?php endif; ?>
</div>

<noscript>
  <p style="color:#b91c1c;font-weight:600;">Hinweis: JavaScript ist deaktiviert. Das EXTERN-Zusatzfeld wird dann nicht automatisch ein-/ausgeblendet; bitte den Ort in das Feld eintragen, falls sichtbar.</p>
</noscript>

<script>
window.WSMB_CART_CFG = {
  restUrl: "<?php echo $rest_url; ?>",
  restNonce: "<?php echo esc_js($rest_nonce); ?>",
  calId: <?php echo (int)$calendar_id; ?>,
  reqId: <?php echo (int)$request_id; ?>,
  step: <?php echo (int)$step; ?>,
  pageUrl: "<?php echo esc_url( get_permalink() ); ?>",
  bikeId: <?php echo (int)$bike_id; ?>
};
</script>

<script>
// Inline-Skript v6.1.5 + Auto-Discovery der REST-Route + Timeout + Fallback
(function(){
  const cfg = window.WSMB_CART_CFG || {};
  const $ = id => document.getElementById(id);
  const qs = new URLSearchParams(location.search);
  document.documentElement.classList.add('js');

  function toggleExtern(){
    const sel = $('cart-location');
    const wrap = $('cart-location-extern-wrap');
    if (!wrap) return;
    const v = (sel && sel.value ? sel.value : '').toUpperCase();
    wrap.style.display = v === 'EXTERN' ? 'block' : 'none';
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', toggleExtern);
  } else {
    toggleExtern();
  }
  document.addEventListener('change', function(e){
    if (e.target && e.target.id === 'cart-location') toggleExtern();
  }, false);
  setTimeout(toggleExtern, 0);
  setTimeout(toggleExtern, 200);

  // Block "Weiter" bei EXTERN ohne Eingabe
  document.addEventListener('click', function(e){
    const next = e.target && e.target.closest && e.target.closest('#btn-next');
    if (!next) return;
    const sel = $('cart-location');
    if (!sel) return;
    const v = (sel.value || '').toUpperCase();
    if (v === 'EXTERN') {
      const ext = $('cart-location-extern');
      const val = ext ? ext.value.trim() : '';
      if (!val) {
        e.preventDefault();
        const err = $('cart-error');
        if (err) { err.textContent = 'Bitte deinen externen Standort eintragen.'; err.style.display = 'block'; }
      }
    }
  }, false);

  // ---------- Zusammenfassung: robust laden ----------

  // kleines Fetch mit Timeout
  async function fetchWithTimeout(url, opts={}, ms=2500){
    const ctrl = new AbortController();
    const t = setTimeout(()=>ctrl.abort(), ms);
    try { return await fetch(url, { ...opts, signal: ctrl.signal }); }
    finally { clearTimeout(t); }
  }

  function sameOrigin(u){
    try { return new URL(u).origin === location.origin; } catch(_){ return false; }
  }

  // REST-Route automatisch aus dem Namespace-Index ermitteln
  let discoveredPaths = null; // Array<string>
  async function discoverRoutes(){
    if (discoveredPaths) return discoveredPaths;
    const base = (cfg.restUrl||'').replace(/\/$/,'');
    if (!base || !sameOrigin(base)) { discoveredPaths = []; return discoveredPaths; }
    try {
      const res = await fetchWithTimeout(base, { credentials:'same-origin', headers:{ 'X-WP-Nonce': cfg.restNonce || '' }}, 2500);
      if (!res.ok) { discoveredPaths = []; return discoveredPaths; }
      const json = await res.json();
      const routes = (json && json.routes) ? json.routes : null;
      const out = [];
      if (routes && typeof routes === 'object') {
        for (const k of Object.keys(routes)) {
          // k z. B. "/wsmb/v1/booking/(?P<id>\d+)"
          const def = routes[k] || {};
          const hasGet = (def.methods && ((Array.isArray(def.methods) && def.methods.includes('GET')) || def.methods.GET));
          const hasId = /\(\?P<id>/.test(k);
          if (hasGet && hasId) {
            // relative Pfad erzeugen, Platzhalter bleibt vorerst drin
            let rel = k.replace(/^\/wsmb\/v1/, '');
            if (!rel.startsWith('/')) rel = '/' + rel;
            out.push(rel);
          }
        }
      }
      // Fallback-Kandidaten hinten anhängen
      out.push('/bookings/(?P<id>\\d+)', '/booking/(?P<id>\\d+)', '/requests/(?P<id>\\d+)', '/request/(?P<id>\\d+)');
      discoveredPaths = Array.from(new Set(out));
    } catch(_){
      discoveredPaths = ['/bookings/(?P<id>\\d+)', '/booking/(?P<id>\\d+)', '/requests/(?P<id>\\d+)', '/request/(?P<id>\\d+)'];
    }
    return discoveredPaths;
  }

  function buildUrlFromPattern(base, pattern, id){
    // ersetzt alle (?P<...>...)-Platzhalter mit der ID
    let path = pattern.replace(/\(\?P<[^>]+>[^)]+\)/g, encodeURIComponent(String(id)));
    return base.replace(/\/$/,'') + path;
  }

  async function getBookingAny(id){
    const base = (cfg.restUrl||'').replace(/\/$/,'');
    if (!base || !sameOrigin(base)) return { ok:false, error:'skip_rest_cross_origin' };

    const paths = await discoverRoutes();
    let lastErr = '';
    for (const p of paths) {
      const url = buildUrlFromPattern(base, p, id);
      try {
        const res = await fetchWithTimeout(url, {
          credentials:'same-origin',
          cache:'no-store',
          headers: { 'X-WP-Nonce': cfg.restNonce || '' }
        }, 2500);
        if (res && res.ok) {
          const json = await res.json();
          return { ok:true, data:json, endpoint:p };
        } else if (res) {
          const txt = await res.text().catch(()=> '');
          lastErr = `HTTP ${res.status} @ ${p}${txt ? ' ' + txt : ''}`;
        }
      } catch (e) {
        lastErr = (e && e.name === 'AbortError') ? 'timeout' : (e && e.message) ? e.message : 'fetch error';
      }
    }
    return { ok:false, error:lastErr || 'no route' };
  }

  // Zeitraum evtl. auch aus der URL ziehen (falls mitgegeben)
  function getDatesFromUrl(){
    const candidates = [
      [qs.get('start_date'), qs.get('end_date')],
      [qs.get('start'), qs.get('end')],
      [qs.get('from'), qs.get('to')],
      [qs.get('s'), qs.get('e')],
      [qs.get('pickup'), qs.get('return')]
    ];
    for (const [s,e] of candidates) {
      if (s && e) return { start:String(s), end:String(e) };
    }
    return { start:'', end:'' };
  }

  function renderSummary(note, start, end, errMsg){
    const box = $('cart-summary');
    if (!box) return;
    const parts = [];
    parts.push('<div><strong>Zeitraum:</strong> ' + (start && end ? (start + ' bis ' + end) : ('konnte nicht geladen werden' + (errMsg ? ' (' + errMsg + ')' : ''))) + '</div>');
    if (note.email) parts.push('<div><strong>E-Mail:</strong> ' + note.email + '</div>');
    if (note.fname || note.lname) parts.push('<div><strong>Name:</strong> ' + (note.fname||'') + ' ' + (note.lname||'') + '</div>');
    if (note.card4) parts.push('<div><strong>Kartennummer:</strong> ' + note.card4 + '</div>');
    if (note.location) {
      if (String(note.location).toUpperCase() === 'EXTERN' && note.location_extern) {
        parts.push('<div><strong>Standort:</strong> EXTERN — ' + note.location_extern + '</div>');
      } else {
        parts.push('<div><strong>Standort:</strong> ' + note.location + '</div>');
      }
    }
    if (!start || !end) {
      parts.push('<div style="color:#b91c1c;margin-top:6px;">Hinweis: Zeitraum konnte nicht von der Anfrage geladen werden. Bitte in Schritt 1/2 prüfen.</div>');
    }
    box.innerHTML = parts.join('');
  }

  async function loadSummary(){
    const box = $('cart-summary');
    if (!box) return;

    const reqId = parseInt(cfg.reqId || 0, 10) || 0;
    const storeKey = reqId ? ('wsmb_cart_' + reqId) : 'wsmb_cart_tmp';

    // lokal erfasste Daten (E-Mail, Name, etc.)
    let note = {};
    try { note = JSON.parse(sessionStorage.getItem(storeKey) || '{}'); } catch(_){}

    // 1) REST versuchen (mit Auto-Discovery)
    let start = '', end = '', errMsg = '';
    if (reqId) {
      try {
        const r = await getBookingAny(reqId);
        if (r.ok) {
          start = r.data.start_date || r.data.start || '';
          end   = r.data.end_date   || r.data.end   || '';
        } else {
          errMsg = r.error || 'Unbekannter Fehler';
        }
      } catch (e) {
        errMsg = (e && e.message) ? e.message : 'REST Fehler';
      }
    } else {
      errMsg = 'Anfrage-ID fehlt';
    }

    // 2) Fallback: URL-Parameter
    if (!start || !end) {
      const fromUrl = getDatesFromUrl();
      start = start || fromUrl.start;
      end   = end   || fromUrl.end;
    }

    renderSummary(note, start, end, errMsg);
  }

  // Safety-Guard: falls irgendwas hängt, nach 3s trotzdem Fallback rendern
  let rendered = false;
  const guard = setTimeout(() => {
    if (rendered) return;
    try {
      const box = $('cart-summary');
      if (!box) return;
      const reqId = parseInt(cfg.reqId || 0, 10) || 0;
      const storeKey = reqId ? ('wsmb_cart_' + reqId) : 'wsmb_cart_tmp';
      let note = {};
      try { note = JSON.parse(sessionStorage.getItem(storeKey) || '{}'); } catch(_){}
      const u = getDatesFromUrl();
      renderSummary(note, u.start || '', u.end || '', 'timeout');
    } finally {
      rendered = true;
    }
  }, 3000);

  (async function(){
    try { await loadSummary(); }
    finally { clearTimeout(guard); rendered = true; }
  })();
})();
</script>
<?php
// cart.js laden – erst Child-Theme, sonst Parent-Theme, mit Cache-Busting
$child_js_path = get_stylesheet_directory() . '/assets/cart.js';
$child_js_url  = get_stylesheet_directory_uri() . '/assets/cart.js';
$parent_js_url = get_template_directory_uri()   . '/assets/cart.js';

$js_url = file_exists($child_js_path) ? $child_js_url : $parent_js_url;
$ver    = file_exists($child_js_path) ? @filemtime($child_js_path) : time(); // cache-busting

wp_enqueue_script('wsmb-cart', $js_url, [], $ver ?: '6.1.5', true);

get_footer();