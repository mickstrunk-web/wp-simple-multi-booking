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
    const a = new Date(startStr + 'T00:00:00').getTime();
    const b = new Date(endStr   + 'T00:00:00').getTime();
    return Math.round((b - a) / ONE_DAY);
  }
  function isWeekend(dateStr) {
    const d = new Date(dateStr + 'T00:00:00');
    const wd = d.getDay(); // 0=So,6=Sa
    return wd === 0 || wd === 6;
  }
  function monthAdd(year, month, delta){
    const d = new Date(year, month-1, 1);
    d.setMonth(d.getMonth()+delta);
    return { year: d.getFullYear(), month: d.getMonth()+1 };
  }
  async function fetchJSON(url){
    const res = await fetch(url.toString(), { cache:'no-store', credentials:'same-origin' });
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
    const url = new URL(restBase + '/bookings', window.location.origin);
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
    const url = new URL(restBase + '/global-blocks', window.location.origin);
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
    // booked/outlet blocken [start, end)
    // request blockt [start, end] (inkl.)
    (bookings||[]).forEach(b=>{
      if(!b.start_date || !b.end_date) return;
      const inclusiveEnd = (b.status === 'request');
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

  function renderMonthInto(root, cfg, target, year, month, bookings, globals, navHandlers){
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

    // Disabled-Daten für diesen Monat
    const disabledDates = buildDisabledDates(bookings, globals, gridStart, gridEnd);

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
        elDay.title = (elDay.title ? elDay.title+' · ' : '') + (cfg.i18n && cfg.i18n.global || 'Global gesperrt');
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
    target.appendChild(wrap);

    // Navigation an erste/letzte Kachel binden
    if (navHandlers) {
      if (navHandlers.onPrev) btnPrev.addEventListener('click', navHandlers.onPrev);
      if (navHandlers.onNext) btnNext.addEventListener('click', navHandlers.onNext);
    }
    return disabledDates; // für späteres Union
  }

  function renderMonths(root, cfg, baseYear, baseMonth, packs){
    const body = root.querySelector('.wsmb-front-body');
    body.innerHTML = '';
    const multi = document.createElement('div');
    multi.className = 'wsmb-multi';
    body.appendChild(multi);

    // Navigation-Handler verschieben Basis-Monat +/-1
    const onPrev = ()=> {
      const d = monthAdd(baseYear, baseMonth, -1);
      load(root, cfg, d.year, d.month);
    };
    const onNext = ()=> {
      const d = monthAdd(baseYear, baseMonth, +1);
      load(root, cfg, d.year, d.month);
    };

    const disabledUnion = new Set();
    packs.forEach((pk, i)=>{
      const nav = (i===0) ? { onPrev, onNext } : { onPrev, onNext }; // beide steuerbar
      const set = renderMonthInto(root, cfg, multi, pk.year, pk.month, pk.bookings, pk.globals, nav);
      set.forEach(v=>disabledUnion.add(v));
    });

    // Union-Set am Root speichern (damit Panel beide Monate kennt)
    root.__wsmbDisabledDates = disabledUnion;

    // Panel initialisieren
    initBookingPanel(root, cfg);
  }

  function renderSingle(root, cfg, year, month, bookings, globals){
    const body = root.querySelector('.wsmb-front-body');
    body.innerHTML = '';

    const container = document.createElement('div');
    body.appendChild(container);

    const onPrev = ()=> {
      const d = monthAdd(year, month, -1);
      load(root, cfg, d.year, d.month);
    };
    const onNext = ()=> {
      const d = monthAdd(year, month, +1);
      load(root, cfg, d.year, d.month);
    };

    const first = renderMonthInto(root, cfg, container, year, month, bookings, globals, {onPrev, onNext});

    // Für Single-Ansicht reicht disabled dieses Monats
    root.__wsmbDisabledDates = first;
    initBookingPanel(root, cfg);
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
      const diff = daysBetween(s, e);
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
          const res = await postJSON(url, cfg.restNonce, {
            calendar_id: cfg.calendarId,
            start_date: v.start,
            end_date: v.end,
            status: 'request'
          });
          const newId = res && res.id ? res.id : null;
          // Redirect in Step-Flow falls konfiguriert
          if (cfg.wizardUrl && newId) {
            const u = new URL(cfg.wizardUrl, window.location.origin);
            u.searchParams.set('r', String(newId));
            u.searchParams.set('step', '2'); // direkt zur Übersicht
            // Kalender-ID evtl. mitgeben, falls deine Step-Seite sie nutzt
            if (cfg.calendarId) u.searchParams.set('cal', String(cfg.calendarId));
            window.location.href = u.toString();
            return;
          }
          showOk('Anfrage gespeichert.');
        } catch (e) {
          showErr(e.message || 'Fehler beim Speichern.');
        } finally {
          btn.disabled = false;
        }
      });
    }
  }

  async function load(root, cfg, year, month){
    const body = root.querySelector('.wsmb-front-body');
    body.textContent = (cfg.i18n && cfg.i18n.loading) ? cfg.i18n.loading : 'Lade…';
    try{
      const months = Math.max(1, Math.min(2, cfg.months || 1));
      if (months === 1) {
        const [bookings, globals] = await Promise.all([
          fetchBookings(cfg.restUrl, cfg.calendarId, year, month, cfg.overflowDays),
          fetchGlobal(cfg.restUrl, year, month, cfg.overflowDays)
        ]);
        renderSingle(root, cfg, year, month, bookings, globals);
      } else {
        // zwei Monate: base + next
        const m0 = { year, month };
        const m1 = monthAdd(year, month, +1);
        const jobs = [m0, m1].map(m=>Promise.all([
          fetchBookings(cfg.restUrl, cfg.calendarId, m.year, m.month, cfg.overflowDays),
          fetchGlobal(cfg.restUrl, m.year, m.month, cfg.overflowDays)
        ]));
        const res = await Promise.all(jobs);
        const packs = res.map((pair, i)=> {
          const mm = i===0 ? m0 : m1;
          return { year: mm.year, month: mm.month, bookings: pair[0], globals: pair[1] };
        });
        renderMonths(root, cfg, year, month, packs);
      }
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