(function(){
  const ONE_DAY = 24*60*60*1000;

  function fmtDate(d){
    const y=d.getFullYear(), m=String(d.getMonth()+1).padStart(2,'0'), dd=String(d.getDate()).padStart(2,'0');
    return `${y}-${m}-${dd}`;
  }
  function addDays(dateStr, n) {
    const d = new Date(dateStr + 'T00:00:00');
    d.setDate(d.getDate() + n);
    return fmtDate(d);
  }
  function daysBetween(startStr, endStr) {
    // [start, end) -> Montag->Montag = 7
    const a = new Date(startStr + 'T00:00:00').getTime();
    const b = new Date(endStr   + 'T00:00:00').getTime();
    return Math.round((b - a) / ONE_DAY);
  }
  function isWeekend(dateStr) {
    const d = new Date(dateStr + 'T00:00:00');
    const wd = d.getDay(); // 0=So,6=Sa
    return wd === 0 || wd === 6;
  }
  async function fetchJSON(url){
    const res = await fetch(url.toString(), { cache:'no-store' });
    if(!res.ok) throw new Error('Network');
    return await res.json();
  }
  async function postJSON(url, nonce, body) {
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        ...(nonce ? {'X-WP-Nonce': nonce} : {})
      },
      credentials: 'same-origin',
      body: JSON.stringify(body)
    });
    let data = null;
    try { data = await res.json(); } catch(e){}
    if (!res.ok) {
      const msg = (data && (data.message || data.code)) ? (data.message || data.code) : ('HTTP ' + res.status);
      const err = new Error(msg);
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  }

  async function fetchBookings(restBase, calendarId, year, month, overflowDays){
    const first = new Date(year, month-1, 1);
    const dim = new Date(year, month, 0).getDate();
    const end = new Date(year, month-1, dim + (overflowDays||0));
    const url = new URL(restBase + '/bookings');
    url.searchParams.set('calendar_id', String(calendarId));
    url.searchParams.set('start', fmtDate(first));
    url.searchParams.set('end', fmtDate(end));
    url.searchParams.set('_', String(Date.now()));
    return await fetchJSON(url);
  }
  async function fetchGlobal(restBase, year, month, overflowDays){
    const first = new Date(year, month-1, 1);
    const dim = new Date(year, month, 0).getDate();
    const end = new Date(year, month-1, dim + (overflowDays||0));
    const url = new URL(restBase + '/global-blocks');
    url.searchParams.set('start', fmtDate(first));
    url.searchParams.set('end', fmtDate(end));
    url.searchParams.set('_', String(Date.now()));
    return await fetchJSON(url);
  }

  function buildGlobalSet(year, month, totalDays, blocks){
    const set = new Set();
    const gridStart = new Date(year, month-1, 1);
    const gridEnd = new Date(year, month-1, totalDays);
    (blocks||[]).forEach(b=>{
      const s = new Date(b.start_date+'T00:00:00');
      const e = new Date(b.end_date+'T00:00:00');
      const S = s>gridStart ? s : gridStart;
      const E = e<gridEnd ? e : gridEnd;
      for(let t=new Date(S); t<=E; t=new Date(t.getTime()+ONE_DAY)){
        const idx = Math.floor((t-gridStart)/ONE_DAY)+1;
        set.add(idx);
      }
    });
    return set;
  }

  function buildDisabledDates(bookings, globals, gridStart, gridEnd) {
    const disabled = new Set();
    // Buchungen:
    // - booked/outlet blocken [start, end) (Back-to-back bleibt möglich)
    // - request blockt [start, end] (inkl.) als "Soft-Hold" für andere
    (bookings||[]).forEach(b=>{
      if(!b.start_date || !b.end_date) return;
      const inclusiveEnd = (b.status === 'request'); // Anfrage blockt Ende inkl.
      let s = new Date(b.start_date+'T00:00:00');
      let e = new Date(b.end_date+'T00:00:00');
      if (s < gridStart) s = new Date(gridStart);
      if (e > gridEnd) e = new Date(gridEnd);
      if (inclusiveEnd) {
        for (let t=new Date(s); t<=e; t=new Date(t.getTime()+ONE_DAY)) {
          disabled.add(fmtDate(t));
        }
      } else {
        for (let t=new Date(s); t<e; t=new Date(t.getTime()+ONE_DAY)) {
          disabled.add(fmtDate(t));
        }
      }
    });
    // Global-Blocks: inklusiv blocken -> [start, end]
    (globals||[]).forEach(g=>{
      if(!g.start_date || !g.end_date) return;
      let s = new Date(g.start_date+'T00:00:00');
      let e = new Date(g.end_date+'T00:00:00');
      if (s < gridStart) s = new Date(gridStart);
      if (e > gridEnd) e = new Date(gridEnd);
      for (let t=new Date(s); t<=e; t=new Date(t.getTime()+ONE_DAY)) {
        disabled.add(fmtDate(t));
      }
    });
    return disabled;
  }

  function anyDisabledInRange(startStr, endStr, disabledSet) {
    // prüft [start, end) — innerer blockierter Tag verhindert Buchung
    for (let d = startStr; d < endStr; d = addDays(d, 1)) {
      if (disabledSet.has(d)) return true;
    }
    return false;
  }
  function nextFree(dateStr, disabledSet, maxHops = 365) {
    let cur = dateStr;
    for (let i=0; i<maxHops; i++) {
      if (!disabledSet.has(cur)) return cur;
      cur = addDays(cur, 1);
    }
    return dateStr;
  }

  function statusLabel(cfg, s){
    if (s==='outlet') return (cfg.i18n && cfg.i18n.outlet) || 'Blockiert';
    if (s==='free') return (cfg.i18n && cfg.i18n.free) || 'Frei';
    if (s==='request') return (cfg.i18n && cfg.i18n.request) || 'Anfrage';
    return (cfg.i18n && cfg.i18n.booked) || 'Gebucht';
  }

  function renderMonth(el, cfg, year, month, bookings, globals){
    const body = el.querySelector('.wsmb-front-body');
    body.innerHTML = '';

    const wrap = document.createElement('div');
    wrap.className = 'wsmb-month';

    const header = document.createElement('div');
    header.className = 'wsmb-month-header';

    const btnPrev = document.createElement('button');
    btnPrev.type = 'button';
    btnPrev.className = 'wsmb-nav-btn prev';
    btnPrev.textContent = '‹';
    const title = document.createElement('div');
    title.className = 'wsmb-month-title';
    title.textContent = `${cfg.i18n.months[month-1]} ${year}`;
    const btnNext = document.createElement('button');
    btnNext.type = 'button';
    btnNext.className = 'wsmb-nav-btn next';
    btnNext.textContent = '›';

    header.appendChild(btnPrev);
    header.appendChild(title);
    header.appendChild(btnNext);
    wrap.appendChild(header);

    const wds = document.createElement('div');
    wds.className = 'wsmb-weekdays';
    cfg.i18n.weekdays_short.forEach(w=>{
      const d=document.createElement('div'); d.className='wsmb-wd'; d.textContent=w; wds.appendChild(d);
    });
    wrap.appendChild(wds);

    const days = document.createElement('div');
    days.className = 'wsmb-days';

    const first = new Date(year, month-1, 1);
    const dim = new Date(year, month, 0).getDate();
    const totalDays = dim + (cfg.overflowDays||0);

    let wday = first.getDay(); // 0=So..6=Sa
    wday = (wday===0) ? 7 : wday; // 1..7
    for(let i=1;i<wday;i++){
      const empty = document.createElement('div');
      empty.className='wsmb-day empty';
      days.appendChild(empty);
    }

    // Map Bookings to day indices
    const bookedByDay = {};
    const gridStart = new Date(year, month-1, 1);
    const gridEnd = new Date(year, month-1, totalDays);

    (bookings||[]).forEach(b=>{
      if(!b.start_date || !b.end_date) return;
      const sd = new Date(b.start_date+'T00:00:00');
      const ed = new Date(b.end_date+'T00:00:00');
      const S = sd>gridStart ? sd : gridStart;
      const E = ed<gridEnd ? ed : gridEnd;

      const inclusivePaint = (b.status === 'request'); // Anfrage: Ende MIT einfärben
      for(let t=new Date(S); inclusivePaint ? (t<=E) : (t<E); t=new Date(t.getTime()+ONE_DAY)){
        const idx = Math.floor((t-gridStart)/ONE_DAY)+1;
        bookedByDay[idx] = { status:b.status||'booked', id:b.id };
      }
    });

    const disabledDates = buildDisabledDates(bookings, globals, gridStart, gridEnd);
    el.__wsmbDisabledDates = disabledDates;

    const globalSet = buildGlobalSet(year, month, totalDays, globals||[]);

    for(let idx=1; idx<=totalDays; idx++){
      const cur = new Date(year, month-1, idx);
      const label = cur.getDate();
      const isOverflow = idx>dim;
      const dow = cur.getDay();
      const isWE = (dow===0 || dow===6);
      const curStr = fmtDate(cur);

      const elDay = document.createElement('div');
      elDay.className = 'wsmb-day';
      elDay.dataset.day = String(idx);

      if (isWE) {
        elDay.classList.add('weekend');
        elDay.title = cfg.i18n.weekend;
      }
      if (isOverflow) {
        elDay.classList.add('next-month');
      }

      const info = bookedByDay[idx];
      if (info) {
        elDay.classList.add('status-' + info.status);
        elDay.dataset.bookingId = String(info.id);
        elDay.title = statusLabel(cfg, info.status);
      }
      if (globalSet.has(idx)) {
        elDay.classList.add('global-block');
        elDay.title = (elDay.title ? elDay.title+' · ' : '') + cfg.i18n.global;
      }
      if (disabledDates.has(curStr)) {
        elDay.classList.add('disabled');
        elDay.setAttribute('aria-disabled','true');
        elDay.title = (elDay.title ? elDay.title+' · ' : '') + 'Nicht wählbar';
      }

      const sp = document.createElement('span');
      sp.textContent = String(label);
      elDay.appendChild(sp);
      days.appendChild(elDay);
    }

    wrap.appendChild(days);
    body.appendChild(wrap);

    // Navigation
    btnPrev.addEventListener('click', ()=>{
      const d = new Date(year, month-1, 1);
      d.setMonth(d.getMonth()-1);
      load(el, cfg, d.getFullYear(), d.getMonth()+1);
    });
    btnNext.addEventListener('click', ()=>{
      const d = new Date(year, month-1, 1);
      d.setMonth(d.getMonth()+1);
      load(el, cfg, d.getFullYear(), d.getMonth()+1);
    });

    // Buchungs-Panel initialisieren/nachladen
    initBookingPanel(el, cfg);
  }

  function initBookingPanel(root, cfg) {
    const panel = root.querySelector('.wsmb-booking-panel');
    if (!panel) return;

    const pickup = panel.querySelector('.wsmb-pickup');
    const ret = panel.querySelector('.wsmb-return');
    const btn = panel.querySelector('.wsmb-book-btn');
    const hint = panel.querySelector('.wsmb-booking-hint') || { textContent: '' };
    const errBox = panel.querySelector('.wsmb-booking-error');
    const okBox = panel.querySelector('.wsmb-booking-ok');

    const minDays = (cfg.constraints && cfg.constraints.minDays) ? cfg.constraints.minDays : 2;
    const maxDays = (cfg.constraints && cfg.constraints.maxDays) ? cfg.constraints.maxDays : 7;

    const today = fmtDate(new Date());
    if (pickup) pickup.min = today;
    if (ret) ret.min = addDays(today, minDays);

    function clearMsg() {
      if (errBox) { errBox.style.display='none'; errBox.textContent=''; }
      if (okBox)  { okBox.style.display='none';  okBox.textContent=''; }
    }
    function showErr(msg) {
      if (errBox) { errBox.textContent = msg; errBox.style.display='block'; }
      if (okBox)  { okBox.style.display='none'; }
    }
    function showOk(msg) {
      if (okBox)  { okBox.textContent = msg; okBox.style.display='block'; }
      if (errBox) { errBox.style.display='none'; }
    }

    function onPickupChange() {
      clearMsg();
      if (!pickup.value) {
        if (ret){ ret.value = ''; ret.min = addDays(today, minDays); ret.max = ''; }
        return;
      }
      const disabled = root.__wsmbDisabledDates || new Set();
      let s = pickup.value;

      // Start auf nächste freie verschieben, falls WE/disabled
      if (isWeekend(s) || disabled.has(s)) {
        const next = nextFree(s, disabled);
        if (next !== s) {
          pickup.value = next;
          s = next;
        } else {
          showErr('Startdatum ist nicht wählbar.');
          pickup.value = '';
          return;
        }
      }

      const minReturn = addDays(s, minDays);
      const maxReturn = addDays(s, maxDays);
      if (ret) {
        ret.min = minReturn;
        ret.max = maxReturn;
        if (ret.value) {
          const d = daysBetween(s, ret.value);
          if (d < minDays || d > maxDays) {
            ret.value = '';
          } else if (anyDisabledInRange(s, ret.value, disabled) || isWeekend(ret.value) || disabled.has(ret.value)) {
            ret.value = '';
          }
        }
      }

      hint.textContent = `Bitte Zeitraum wählen (${minDays}–${maxDays} Tage).`;
    }

    function validate() {
      clearMsg();
      if (!pickup || !ret) return null;
      const s = pickup.value;
      const e = ret.value;
      const disabled = root.__wsmbDisabledDates || new Set();
      if (!s || !e) {
        showErr('Bitte Abholung und Rückgabe wählen.');
        return null;
      }
      if (isWeekend(s) || isWeekend(e) || disabled.has(s) || disabled.has(e)) {
        showErr('Start- oder Enddatum ist nicht wählbar.');
        return null;
      }
      const diff = daysBetween(s, e); // [s, e)
      if (diff < minDays || diff > maxDays) {
        showErr(`Der Zeitraum muss zwischen ${minDays} und ${maxDays} Tagen liegen.`);
        return null;
      }
      if (anyDisabledInRange(s, e, disabled)) {
        showErr('Der gewählte Zeitraum enthält belegte/gesperrte Tage.');
        return null;
      }
      return { start: s, end: e };
    }

    if (pickup) {
      pickup.addEventListener('change', onPickupChange);
      onPickupChange();
    }

    if (btn) {
      btn.addEventListener('click', async () => {
        const v = validate();
        if (!v) return;
        btn.disabled = true;
        clearMsg();
        try {
          const url = (cfg.restUrl || '').replace(/\/$/, '') + '/bookings';
          await postJSON(url, cfg.restNonce, {
            calendar_id: cfg.calendarId,
            start_date: v.start,
            end_date: v.end,
            status: 'request' // vorläufige Buchung
          });
          showOk('Anfrage gespeichert.');
          const d = new Date(v.start + 'T00:00:00');
          load(root, cfg, d.getFullYear(), d.getMonth()+1);
        } catch (e) {
          showErr(e.message || 'Fehler beim Speichern.');
        } finally {
          btn.disabled = false;
        }
      });
    }
  }

  async function load(el, cfg, year, month){
    const body = el.querySelector('.wsmb-front-body');
    body.textContent = (cfg.i18n && cfg.i18n.loading) ? cfg.i18n.loading : 'Lade…';
    try{
      const [bookings, globals] = await Promise.all([
        fetchBookings(cfg.restUrl, cfg.calendarId, year, month, cfg.overflowDays),
        fetchGlobal(cfg.restUrl, year, month, cfg.overflowDays)
      ]);
      renderMonth(el, cfg, year, month, bookings, globals);
    }catch(e){
      body.textContent = 'Fehler beim Laden';
    }
  }

  function boot(){
    const all = document.querySelectorAll('.wsmb-frontend');
    all.forEach(root=>{
      const id = root.id;
      const cfg = (window.__WSMB_FRONTEND__||{})[id];
      if(!cfg) return;
      load(root, cfg, cfg.startYear, cfg.startMonth);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();