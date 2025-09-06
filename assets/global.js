document.addEventListener('DOMContentLoaded', () => {
  if (typeof wsmbGlobal === 'undefined') return;

  const el = {
    cont: document.getElementById('wsmbg-container'),
    month: document.getElementById('wsmbg-month'),
    year: document.getElementById('wsmbg-year'),
    refresh: document.getElementById('wsmbg-refresh'),
    blockMonth: document.getElementById('wsmbg-block-month'),
    clearMonth: document.getElementById('wsmbg-clear-month'),
    modal: document.getElementById('wsmbg-modal'),
    label: document.getElementById('wsmbg-label'),
    save: document.getElementById('wsmbg-save'),
    cancel: document.getElementById('wsmbg-cancel'),
  };

  const monthNames = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
  let selection = null;

  function fillSelectors() {
    el.month.innerHTML = '';
    for (let m=1;m<=12;m++){
      const opt = document.createElement('option');
      opt.value = String(m);
      opt.textContent = monthNames[m-1];
      if (m === Number(wsmbGlobal.month)) opt.selected = true;
      el.month.appendChild(opt);
    }
    el.year.innerHTML = '';
    const yNow = Number(wsmbGlobal.year);
    for (let y=yNow-1;y<=yNow+2;y++){
      const opt = document.createElement('option');
      opt.value = String(y);
      opt.textContent = String(y);
      if (y===yNow) opt.selected = true;
      el.year.appendChild(opt);
    }
  }

  function y() { return Number(el.year.value); }
  function m() { return Number(el.month.value); }

  function ymStartEnd(year, month) {
    const start = `${year}-${String(month).padStart(2,'0')}-01`;
    const endDate = new Date(year, month, 0);
    const end = `${endDate.getFullYear()}-${String(endDate.getMonth()+1).padStart(2,'0')}-${String(endDate.getDate()).padStart(2,'0')}`;
    return { start, end };
  }

  async function apiGetGlobal(start, end) {
    const url = new URL(wsmbGlobal.restUrl + '/global-blocks');
    url.searchParams.set('start', start);
    url.searchParams.set('end', end);
    url.searchParams.set('_', String(Date.now()));
    const res = await fetch(url.toString(), { cache:'no-store' });
    if (!res.ok) throw new Error('Global-Blocks laden fehlgeschlagen');
    return await res.json();
  }
  async function apiCreateGlobal(start, end, label) {
    const res = await fetch(wsmbGlobal.restUrl + '/global-blocks', {
      method: 'POST',
      headers: { 'X-WP-Nonce': wsmbGlobal.nonce, 'Content-Type': 'application/json' },
      body: JSON.stringify({ start_date:start, end_date:end, label:label||'' })
    });
    if (!res.ok) throw new Error(await res.text() || 'Erstellen fehlgeschlagen');
    return await res.json();
  }
  async function apiDeleteGlobal(id) {
    const res = await fetch(wsmbGlobal.restUrl + '/global-blocks/' + id, {
      method: 'DELETE',
      headers: { 'X-WP-Nonce': wsmbGlobal.nonce }
    });
    if (!res.ok) throw new Error(await res.text() || 'Löschen fehlgeschlagen');
    return await res.json();
  }
  async function apiBulkDelete(start, end) {
    const res = await fetch(wsmbGlobal.restUrl + '/global-blocks/bulk-delete', {
      method: 'POST',
      headers: { 'X-WP-Nonce': wsmbGlobal.nonce, 'Content-Type': 'application/json' },
      body: JSON.stringify({ start, end })
    });
    if (!res.ok) throw new Error(await res.text() || 'Bulk-Delete fehlgeschlagen');
    return await res.json();
  }

  function dayToDate(year, month, d) {
    return `${year}-${String(month).padStart(2,'0')}-${String(d).padStart(2,'0')}`;
  }

  function render(globalBlocks) {
    const year = y(), month = m();
    el.cont.innerHTML = '';
    const first = new Date(year, month-1, 1);
    const daysInMonth = new Date(year, month, 0).getDate();
    let wday = first.getDay(); wday = (wday===0) ? 7 : wday;

    const blocked = new Set();
    (globalBlocks || []).forEach(b => {
      const s = new Date(b.start_date + 'T00:00:00');
      const e = new Date(b.end_date + 'T00:00:00');
      const mStart = new Date(year, month-1, 1);
      const mEnd = new Date(year, month-1, daysInMonth);
      const S = s < mStart ? mStart : s;
      const E = e > mEnd ? mEnd : e;
      for (let d=S.getDate(); d<=E.getDate(); d++) blocked.add(d);
    });

    const grid = document.createElement('div');
    grid.className = 'wsmb-month';
    const header = document.createElement('div');
    header.className = 'wsmb-month-header';
    header.textContent = `${monthNames[month-1]} ${year}`;
    grid.appendChild(header);

    const wd = document.createElement('div');
    wd.className = 'wsmb-weekdays';
    ['Mo','Di','Mi','Do','Fr','Sa','So'].forEach(t => {
      const c = document.createElement('div');
      c.className = 'wsmb-wd';
      c.textContent = t;
      wd.appendChild(c);
    });
    grid.appendChild(wd);

    const days = document.createElement('div');
    days.className = 'wsmb-days';
    for (let i=1;i<wday;i++){
      const e = document.createElement('div');
      e.className = 'wsmb-day empty';
      days.appendChild(e);
    }

    let isDown=false, a=null, b=null;
    function updateSel() {
      const min=Math.min(a,b), max=Math.max(a,b);
      days.querySelectorAll('.wsmb-day').forEach(el => {
        const d = Number(el.dataset.day||0);
        if (d>=min && d<=max) el.classList.add('wsmb-selecting'); else el.classList.remove('wsmb-selecting');
      });
    }
    function clearSel(){
      days.querySelectorAll('.wsmb-day.wsmb-selecting').forEach(el=>el.classList.remove('wsmb-selecting'));
    }

    for (let d=1; d<=daysInMonth; d++){
      const elDay = document.createElement('div');
      elDay.className = 'wsmb-day';
      elDay.dataset.day = String(d);

      const dow = ((wday - 1 + (d - 1)) % 7) + 1;
      if (dow===6 || dow===7) elDay.classList.add('weekend');

      if (blocked.has(d)) elDay.classList.add('global-block');

      const sp = document.createElement('span'); sp.textContent = String(d);
      elDay.appendChild(sp);
      days.appendChild(elDay);

      elDay.addEventListener('mousedown', (ev) => {
        isDown = true; a = d; b = d; updateSel(); ev.preventDefault();
      });
      elDay.addEventListener('mouseenter', () => {
        if (!isDown) return; b = d; updateSel();
      });
      elDay.addEventListener('mouseup', () => {
        if (!isDown) return;
        isDown = false;
        const s = Math.min(a,b), e = Math.max(a,b);
        clearSel();
        selection = { start: dayToDate(year, month, s), end: dayToDate(year, month, e) };
        openModal();
      });
    }

    document.addEventListener('mouseup', () => {
      if (!isDown) return;
      isDown = false;
      if (a && b) {
        const s = Math.min(a,b), e = Math.max(a,b);
        clearSel();
        selection = { start: dayToDate(year, month, s), end: dayToDate(year, month, e) };
        openModal();
      }
    }, { passive:true });

    grid.appendChild(days);

    const list = document.createElement('div');
    list.style.marginTop = '12px';
    list.innerHTML = '<h2>Bestehende globale Sperren in diesem Monat</h2>';
    const ul = document.createElement('ul');
    (globalBlocks || []).forEach(b => {
      const li = document.createElement('li');
      const label = b.label ? ` (${b.label})` : '';
      li.textContent = `${b.start_date} – ${b.end_date}${label} `;
      const del = document.createElement('button');
      del.className = 'button button-small';
      del.textContent = 'Löschen';
      del.addEventListener('click', async () => {
        if (!confirm('Diesen globalen Zeitraum löschen?')) return;
        await apiDeleteGlobal(b.id);
        refresh();
      });
      li.appendChild(del);
      ul.appendChild(li);
    });
    list.appendChild(ul);

    el.cont.appendChild(grid);
    el.cont.appendChild(list);
  }

  function openModal(){ el.label.value=''; el.modal.hidden=false; }
  function closeModal(){ el.modal.hidden=true; }

  async function refresh(){
    el.cont.innerHTML = '<p>Lade…</p>';
    const { start, end } = ymStartEnd(y(), m());
    const blocks = await apiGetGlobal(start, end);
    render(blocks);
  }

  el.save.addEventListener('click', async () => {
    if (!selection) return;
    try { await apiCreateGlobal(selection.start, selection.end, el.label.value.trim()); closeModal(); await refresh(); }
    catch(e){ alert(e.message || 'Fehler beim Speichern.'); }
  });
  el.cancel.addEventListener('click', closeModal);

  el.refresh.addEventListener('click', refresh);
  el.month.addEventListener('change', refresh);
  el.year.addEventListener('change', refresh);

  el.blockMonth.addEventListener('click', async () => {
    const { start, end } = ymStartEnd(y(), m());
    const label = prompt('Bezeichnung (optional, z.B. „Betriebsurlaub“):','');
    try { await apiCreateGlobal(start, end, label || ''); await refresh(); }
    catch(e){ alert(e.message || 'Fehler beim Sperren.'); }
  });

  el.clearMonth.addEventListener('click', async () => {
    if (!confirm('Alle globalen Sperren in diesem Monat löschen?')) return;
    const { start, end } = ymStartEnd(y(), m());
    try { await apiBulkDelete(start, end); await refresh(); }
    catch(e){ alert(e.message || 'Fehler beim Entsperren.'); }
  });

  fillSelectors();
  refresh();
});