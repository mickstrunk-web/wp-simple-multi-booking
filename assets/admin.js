document.addEventListener('DOMContentLoaded', () => {
  if (typeof wsmbSettings === 'undefined') return;

  const elTable = document.getElementById('wsmb-table');
  const selMonth = document.getElementById('wsmb-month');
  const selYear = document.getElementById('wsmb-year');
  const btnRefresh = document.getElementById('wsmb-refresh');
  const inputSearch = document.getElementById('wsmb-search');
  const btnAdd = document.getElementById('wsmb-add');
  const inputNewName = document.getElementById('wsmb-new-name');

  // Modal
  const modal = document.getElementById('wsmb-modal');
  const btnSave = document.getElementById('wsmb-save');
  const btnCancel = document.getElementById('wsmb-cancel');
  const selStatus = document.getElementById('wsmb-status');
  const taNote = document.getElementById('wsmb-note');
  let modalState = null; // {calendarId, start, end, onDone, bookingId?}

  const monthNames = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
  const OVERFLOW_DAYS = 10;
  const ONE_DAY = 24 * 60 * 60 * 1000;

  function fillSelectors() {
    selMonth.innerHTML = '';
    for (let m = 1; m <= 12; m++) {
      const opt = document.createElement('option');
      opt.value = String(m);
      opt.textContent = monthNames[m - 1];
      if (m === Number(wsmbSettings.month)) opt.selected = true;
      selMonth.appendChild(opt);
    }
    selYear.innerHTML = '';
    const yNow = Number(wsmbSettings.year);
    for (let y = yNow - 1; y <= yNow + 2; y++) {
      const opt = document.createElement('option');
      opt.value = String(y);
      opt.textContent = String(y);
      if (y === yNow) opt.selected = true;
      selYear.appendChild(opt);
    }
  }

  async function fetchCalendars(search = '') {
    const url = new URL(wsmbSettings.restUrl + '/calendars');
    url.searchParams.set('active', '1');
    url.searchParams.set('page', '1');
    url.searchParams.set('per_page', String(wsmbSettings.perPage || 200));
    if (search) url.searchParams.set('search', search);
    url.searchParams.set('_', String(Date.now())); // cache buster
    const res = await fetch(url.toString(), {
      headers: { 'X-WP-Nonce': wsmbSettings.nonce, 'Cache-Control': 'no-cache' },
      cache: 'no-store'
    });
    if (!res.ok) throw new Error('Kalender laden fehlgeschlagen');
    return await res.json();
  }

  async function fetchBookings(calendarId, year, month, overflowDays = OVERFLOW_DAYS) {
    const first = new Date(year, month - 1, 1);
    const daysInMonth = new Date(year, month, 0).getDate();
    const endDate = new Date(year, month - 1, daysInMonth + overflowDays);
    const startStr = `${first.getFullYear()}-${String(first.getMonth()+1).padStart(2,'0')}-${String(first.getDate()).padStart(2,'0')}`;
    const endStr = `${endDate.getFullYear()}-${String(endDate.getMonth()+1).padStart(2,'0')}-${String(endDate.getDate()).padStart(2,'0')}`;

    const url = new URL(wsmbSettings.restUrl + '/bookings');
    url.searchParams.set('calendar_id', String(calendarId));
    url.searchParams.set('start', startStr);
    url.searchParams.set('end', endStr);
    url.searchParams.set('_', String(Date.now())); // cache buster
    const res = await fetch(url.toString(), {
      headers: { 'Cache-Control': 'no-cache' },
      cache: 'no-store'
    });
    if (!res.ok) throw new Error('Buchungen laden fehlgeschlagen');
    return await res.json();
  }

  // Globale Sperren (inkl. Overflow) laden
  async function fetchGlobalBlocks(year, month, overflowDays = OVERFLOW_DAYS) {
    const first = new Date(year, month - 1, 1);
    const daysInMonth = new Date(year, month, 0).getDate();
    const endDate = new Date(year, month - 1, daysInMonth + overflowDays);
    const startStr = `${first.getFullYear()}-${String(first.getMonth()+1).padStart(2,'0')}-${String(first.getDate()).padStart(2,'0')}`;
    const endStr = `${endDate.getFullYear()}-${String(endDate.getMonth()+1).padStart(2,'0')}-${String(endDate.getDate()).padStart(2,'0')}`;

    const url = new URL(wsmbSettings.restUrl + '/global-blocks');
    url.searchParams.set('start', startStr);
    url.searchParams.set('end', endStr);
    url.searchParams.set('_', String(Date.now()));
    const res = await fetch(url.toString(), { cache: 'no-store' });
    if (!res.ok) throw new Error('Global-Blocks laden fehlgeschlagen');
    return await res.json();
  }

  // Baue Set der global gesperrten Tages-INDIZES relativ zum Monatsanfang (inkl. Overflow)
  function buildGlobalSet(year, month, totalDays, blocks) {
    const set = new Set();
    const gridStart = new Date(year, month - 1, 1);
    const gridEnd = new Date(year, month - 1, totalDays);
    (blocks || []).forEach(b => {
      const s = new Date(b.start_date + 'T00:00:00');
      const e = new Date(b.end_date + 'T00:00:00');
      const S = s > gridStart ? s : gridStart;
      const E = e < gridEnd ? e : gridEnd;
      for (let t = new Date(S); t <= E; t = new Date(t.getTime() + ONE_DAY)) {
        const idx = Math.floor((t - gridStart) / ONE_DAY) + 1; // 1-basiert
        set.add(idx);
      }
    });
    return set;
  }

  async function createBooking(calendarId, startDate, endDate, status, note) {
    const res = await fetch(wsmbSettings.restUrl + '/bookings', {
      method: 'POST',
      headers: {
        'X-WP-Nonce': wsmbSettings.nonce,
        'Content-Type': 'application/json',
        'Cache-Control': 'no-cache'
      },
      cache: 'no-store',
      body: JSON.stringify({
        calendar_id: calendarId,
        start_date: startDate,
        end_date: endDate,
        status: status || 'booked',
        note: note || ''
      })
    });
    if (!res.ok) {
      const txt = await res.text();
      throw new Error(txt || 'Buchung konnte nicht gespeichert werden.');
    }
    return await res.json();
  }

  async function updateBooking(id, payload) {
    const res = await fetch(wsmbSettings.restUrl + '/bookings/' + id, {
      method: 'PUT',
      headers: {
        'X-WP-Nonce': wsmbSettings.nonce,
        'Content-Type': 'application/json',
        'Cache-Control': 'no-cache'
      },
      cache: 'no-store',
      body: JSON.stringify(payload || {})
    });
    if (!res.ok) {
      const txt = await res.text();
      throw new Error(txt || 'Buchung konnte nicht aktualisiert werden.');
    }
    return await res.json();
  }

  async function deleteBooking(id) {
    const res = await fetch(wsmbSettings.restUrl + '/bookings/' + id, {
      method: 'DELETE',
      headers: { 'X-WP-Nonce': wsmbSettings.nonce, 'Cache-Control': 'no-cache' },
      cache: 'no-store'
    });
    if (!res.ok) {
      const txt = await res.text();
      throw new Error(txt || 'Buchung konnte nicht gelöscht werden.');
    }
    return await res.json();
  }

  function statusLabel(s) {
    if (s === 'outlet') return 'Outlet';
    if (s === 'free') return 'Frei';
    if (s === 'blocked') return 'Blockiert';
    return 'Gebucht';
  }

  function renderMonthGrid(year, month, bookings, color, globalBlocks, overflowDays = OVERFLOW_DAYS) {
    const first = new Date(year, month - 1, 1);
    const daysInMonth = new Date(year, month, 0).getDate();
    const totalDays = daysInMonth + (overflowDays || 0);

    const globalSet = buildGlobalSet(year, month, totalDays, globalBlocks || []);

    // Mappe Tagesindex (1..totalDays) -> Buchung
    const bookedByDay = {};
    const gridStart = new Date(year, month - 1, 1);
    const gridEnd = new Date(year, month - 1, totalDays);
    (bookings || []).forEach(b => {
      if (!b.start_date || !b.end_date) return;
      const sd = new Date(b.start_date + 'T00:00:00');
      const ed = new Date(b.end_date + 'T00:00:00');
      const S = sd > gridStart ? sd : gridStart;
      const E = ed < gridEnd ? ed : gridEnd;
      for (let t = new Date(S); t <= E; t = new Date(t.getTime() + ONE_DAY)) {
        const idx = Math.floor((t - gridStart) / ONE_DAY) + 1; // 1-basiert
        bookedByDay[idx] = { status: b.status || 'booked', id: b.id };
      }
    });

    const wrap = document.createElement('div');
    wrap.className = 'wsmb-month';
    const header = document.createElement('div');
    header.className = 'wsmb-month-header';
    header.textContent = `${monthNames[month-1]} ${year}`;
    wrap.appendChild(header);

    const weekdays = document.createElement('div');
    weekdays.className = 'wsmb-weekdays';
    ['Mo','Di','Mi','Do','Fr','Sa','So'].forEach(w => {
      const wd = document.createElement('div');
      wd.className = 'wsmb-wd';
      wd.textContent = w;
      weekdays.appendChild(wd);
    });
    wrap.appendChild(weekdays);

    const days = document.createElement('div');
    days.className = 'wsmb-days';

    // Leere Felder vor Monatsstart (Mo=1..So=7)
    let wday = first.getDay(); // 0=So..6=Sa
    wday = (wday === 0) ? 7 : wday; // 1..7 (Mo=1)
    for (let i = 1; i < wday; i++) {
      const empty = document.createElement('div');
      empty.className = 'wsmb-day empty';
      days.appendChild(empty);
    }

    // Tage 1..daysInMonth + Overflow
    for (let idx = 1; idx <= totalDays; idx++) {
      const curDate = new Date(year, month - 1, idx);
      const isOverflow = idx > daysInMonth;
      const label = curDate.getDate();
      const dow = curDate.getDay(); // 0=So,6=Sa
      const isWeekend = (dow === 0 || dow === 6);
      const info = bookedByDay[idx];

      const el = document.createElement('div');
      el.className = 'wsmb-day';
      el.dataset.day = String(idx);
      if (isWeekend) {
        el.classList.add('weekend');
        el.title = 'Wochenende (Start/Ende nicht erlaubt)';
      }
      if (isOverflow) {
        el.classList.add('next-month');
        el.title = (el.title ? el.title + ' · ' : '') + 'Folgemonat';
      }
      if (info) {
        el.classList.add('status-' + info.status);
        el.dataset.bookingId = String(info.id);
        el.title = statusLabel(info.status);
        if ((info.status || 'booked') === 'booked') {
          el.style.backgroundColor = '#ff6600';
          el.style.color = '#fff';
        }
      }
      if (globalSet.has(idx)) {
        el.classList.add('global-block');
        el.title = (el.title ? el.title + ' · ' : '') + 'Global gesperrt';
      }

      const sp = document.createElement('span');
      sp.textContent = String(label);
      el.appendChild(sp);
      days.appendChild(el);
    }
    wrap.appendChild(days);

    return wrap;
  }

  // ——— Modal-Modus-Helfer: "free" nur im Edit-Modus erlauben ———
  function setStatusMode(isEdit) {
    const optFree = selStatus?.querySelector('option[value="free"]');
    if (optFree) optFree.disabled = !isEdit;
  }

  function openModal(calendarId, startDate, endDate, onDone, opts) {
    modalState = { calendarId, start: startDate, end: endDate, onDone, bookingId: opts?.bookingId || null };
    setStatusMode(!!modalState.bookingId);
    selStatus.value = opts?.status || 'booked';
    taNote.value = opts?.note || '';
    modal.hidden = false;
  }

  function closeModal() {
    modal.hidden = true;
    modalState = null;
  }

  btnCancel?.addEventListener('click', closeModal);

  btnSave?.addEventListener('click', async () => {
    if (!modalState) return;
    btnSave.disabled = true;
    const current = { ...modalState };
    try {
      // Edit-Modus (existierende Buchung)
      if (current.bookingId) {
        const chosen = selStatus.value;
        if (chosen === 'free') {
          await deleteBooking(current.bookingId);
        } else {
          await updateBooking(current.bookingId, { status: chosen, note: taNote.value });
        }
      } else {
        // Neu anlegen – "free" hier verhindern
        if (selStatus.value === 'free') {
          alert('Zum Freigeben bitte eine bestehende Buchung anklicken und dann den Status auf "Frei" setzen.');
          btnSave.disabled = false;
          return;
        }
        await createBooking(current.calendarId, current.start, current.end, selStatus.value, taNote.value);
      }
      closeModal();
      if (typeof current.onDone === 'function') current.onDone();
    } catch (e) {
      alert(e.message || 'Fehler beim Speichern.');
    } finally {
      btnSave.disabled = false;
    }
  });

  function bindSelection(cardEl, calendar, meta, rerender) {
    const { year, month } = meta;
    let isDown = false;
    let startDay = null;
    let endDay = null;

    function dayToDate(d) {
      const dt = new Date(year, month - 1, d); // Overflow handled by Date()
      const yyyy = dt.getFullYear();
      const mm = String(dt.getMonth() + 1).padStart(2, '0');
      const dd = String(dt.getDate()).padStart(2, '0');
      return `${yyyy}-${mm}-${dd}`;
    }
    function isWeekendEl(el) {
      return el.classList.contains('weekend');
    }
    function isGlobalEl(el) {
      return el.classList.contains('global-block');
    }
    function isGlobalDay(card, d) {
      const el = card.querySelector(`.wsmb-day[data-day="${d}"]`);
      return !!(el && isGlobalEl(el));
    }
    // NEU: Prüfe, ob der Bereich vollständig innerhalb EINER Buchung liegt
    function getUniqueBookingIdInRange(card, a, b) {
      const min = Math.min(a, b);
      const max = Math.max(a, b);
      let id = null;
      for (let d = min; d <= max; d++) {
        const el = card.querySelector(`.wsmb-day[data-day="${d}"]`);
        if (!el) return null;
        const bid = el.dataset.bookingId;
        if (!bid) return null;
        if (id === null) id = bid;
        else if (id !== bid) return null; // mehrere IDs -> kein einheitlicher Bereich
      }
      return id;
    }
    function getStatusForBookingId(card, bid) {
      const el = card.querySelector(`.wsmb-day[data-booking-id="${bid}"]`);
      if (!el) return 'booked';
      const cls = Array.from(el.classList).find(c => c.startsWith('status-'));
      return cls ? cls.replace('status-', '') : 'booked';
    }

    // Klick: bestehende Buchung öffnen (Bearbeiten)
    cardEl.querySelectorAll('.wsmb-day').forEach(dayEl => {
      if (dayEl.classList.contains('empty')) return;

      dayEl.addEventListener('click', async (ev) => {
        const bid = dayEl.dataset.bookingId;
        if (ev.altKey && bid) {
          // Alt/Option: direkt löschen
          if (!confirm('Diese Buchung löschen?')) return;
          try {
            await deleteBooking(bid);
            rerender();
          } catch (e) {
            alert(e.message || 'Löschen fehlgeschlagen');
          }
          return;
        }
        if (bid) {
          // Edit: gesamten Bereich (zusammenhängende Tage mit gleicher ID) ermitteln
          const els = Array.from(cardEl.querySelectorAll(`.wsmb-day[data-booking-id="${bid}"]`));
          const days = els.map(e => Number(e.dataset.day)).sort((a,b)=>a-b);
          const a = days[0], b = days[days.length-1];
          const status = getStatusForBookingId(cardEl, bid);
          openModal(calendar.id, dayToDate(a), dayToDate(b), rerender, { bookingId: bid, status });
          return;
        }
      });

      dayEl.addEventListener('mousedown', (ev) => {
        if (ev.altKey) return;
        if (isWeekendEl(dayEl) || isGlobalEl(dayEl)) return; // Start nicht erlaubt
        isDown = true;
        startDay = Number(dayEl.dataset.day);
        endDay = startDay;
        updateSelection(cardEl, startDay, endDay);
        ev.preventDefault();
      });

      dayEl.addEventListener('mouseenter', () => {
        if (!isDown) return;
        // Über Wochenenden und global gesperrte Tage darf gezogen werden
        endDay = Number(dayEl.dataset.day);
        updateSelection(cardEl, startDay, endDay);
      });

      dayEl.addEventListener('mouseup', () => {
        if (!isDown) return;
        if (isWeekendEl(dayEl)) {
          isDown = false;
          clearSelection(cardEl);
          alert('Start/Ende dürfen nicht am Wochenende liegen.');
          return;
        }
        if (isGlobalEl(dayEl)) {
          isDown = false;
          clearSelection(cardEl);
          alert('Start/Ende dürfen nicht auf global gesperrten Tagen liegen.');
          return;
        }
        isDown = false;
        const a = Math.min(startDay, endDay || startDay);
        const b = Math.max(startDay, endDay || startDay);
        const startIsWE = cardEl.querySelector(`.wsmb-day[data-day="${a}"]`)?.classList.contains('weekend');
        const endIsWE   = cardEl.querySelector(`.wsmb-day[data-day="${b}"]`)?.classList.contains('weekend');
        if (startIsWE || endIsWE) {
          clearSelection(cardEl);
          alert('Start/Ende dürfen nicht am Wochenende liegen.');
          return;
        }
        if (isGlobalDay(cardEl, a) || isGlobalDay(cardEl, b)) {
          clearSelection(cardEl);
          alert('Start/Ende dürfen nicht auf global gesperrten Tagen liegen.');
          return;
        }
        // NEU: Wenn Bereich vollständig innerhalb EINER Buchung -> Edit-Modus
        const bidInRange = getUniqueBookingIdInRange(cardEl, a, b);
        if (bidInRange) {
          const status = getStatusForBookingId(cardEl, bidInRange);
          openModal(calendar.id, dayToDate(a), dayToDate(b), rerender, { bookingId: bidInRange, status });
        } else {
          openModal(calendar.id, dayToDate(a), dayToDate(b), rerender);
        }
        clearSelection(cardEl);
      });
    });

    // Falls außerhalb losgelassen wird: gleiche Regeln
    const onDocUp = () => {
      if (!isDown) return;
      isDown = false;
      if (startDay) {
        const a = Math.min(startDay, endDay || startDay);
        const b = Math.max(startDay, endDay || startDay);
        const aEl = cardEl.querySelector(`.wsmb-day[data-day="${a}"]`);
        const bEl = cardEl.querySelector(`.wsmb-day[data-day="${b}"]`);
        if (aEl?.classList.contains('weekend') || bEl?.classList.contains('weekend')) {
          clearSelection(cardEl);
          alert('Start/Ende dürfen nicht am Wochenende liegen.');
          return;
        }
        if (aEl?.classList.contains('global-block') || bEl?.classList.contains('global-block')) {
          clearSelection(cardEl);
          alert('Start/Ende dürfen nicht auf global gesperrten Tagen liegen.');
          return;
        }
        // NEU: Bereich auf eine einheitliche Buchung prüfen
        const bidInRange = (typeof a === 'number' && typeof b === 'number') ? getUniqueBookingIdInRange(cardEl, a, b) : null;
        if (bidInRange) {
          const status = getStatusForBookingId(cardEl, bidInRange);
          openModal(calendar.id, dayToDate(a), dayToDate(b), rerender, { bookingId: bidInRange, status });
        } else {
          openModal(calendar.id, dayToDate(a), dayToDate(b), rerender);
        }
      }
      clearSelection(cardEl);
    };
    cardEl.__wsmbDocUpBound || (document.addEventListener('mouseup', onDocUp, { passive: true }), cardEl.__wsmbDocUpBound = true);
  }

  function updateSelection(cardEl, a, b) {
    const min = Math.min(a, b);
    const max = Math.max(a, b);
    cardEl.querySelectorAll('.wsmb-day').forEach(el => {
      const d = Number(el.dataset.day || 0);
      if (d >= min && d <= max) {
        el.classList.add('wsmb-selecting');
      } else {
        el.classList.remove('wsmb-selecting');
      }
    });
  }
  function clearSelection(cardEl) {
    cardEl.querySelectorAll('.wsmb-day.wsmb-selecting').forEach(el => el.classList.remove('wsmb-selecting'));
  }

  function makeCard(cal) {
    const card = document.createElement('div');
    card.className = 'wsmb-card';
    const h = document.createElement('h2');
    h.textContent = cal.name || 'Kalender';
    card.appendChild(h);
    const container = document.createElement('div');
    container.className = 'wsmb-card-body';
    container.textContent = 'Lade…';
    card.appendChild(container);
    return { card, container };
  }

  async function render() {
    elTable.innerHTML = '<p>Lade Daten…</p>';
    const y = Number(selYear.value);
    const m = Number(selMonth.value);
    const search = (inputSearch.value || '').trim();

    let calendars = [];
    try {
      calendars = await fetchCalendars(search);
    } catch (e) {
      elTable.innerHTML = '<div class="notice notice-error"><p>Fehler beim Laden der Kalender.</p></div>';
      return;
    }
    if (!Array.isArray(calendars) || calendars.length === 0) {
      elTable.innerHTML = '<p>Keine Kalender gefunden.</p>';
      return;
    }

    // Global-Blocks einmal pro Monat (inkl. Overflow) laden
    let gblocks = [];
    try {
      const yCur = Number(selYear.value), mCur = Number(selMonth.value);
      gblocks = await fetchGlobalBlocks(yCur, mCur, OVERFLOW_DAYS);
    } catch (e) {
      gblocks = [];
    }

    const grid = document.createElement('div');
    grid.className = 'wsmb-overview-grid';

    for (const cal of calendars) {
      const { card, container } = makeCard(cal);
      grid.appendChild(card);

      const rerenderCard = async () => {
        container.textContent = 'Lade…';
        try {
          const yCur = Number(selYear.value), mCur = Number(selMonth.value);
          const bookings = await fetchBookings(cal.id, yCur, mCur, OVERFLOW_DAYS);
          const monthGrid = renderMonthGrid(yCur, mCur, bookings, cal.color, gblocks, OVERFLOW_DAYS);
          container.innerHTML = '';
          container.appendChild(monthGrid);
          bindSelection(card, cal, { year: yCur, month: mCur }, () => rerenderCard());
        } catch (e) {
          container.textContent = 'Fehler beim Laden';
        }
      };

      await rerenderCard();
    }

    elTable.innerHTML = '';
    elTable.appendChild(grid);
  }

  async function addCalendar() {
    const name = (inputNewName.value || '').trim();
    if (!name) return;
    const res = await fetch(wsmbSettings.restUrl + '/calendars', {
      method: 'POST',
      headers: {
        'X-WP-Nonce': wsmbSettings.nonce,
        'Content-Type': 'application/json',
        'Cache-Control': 'no-cache'
      },
      cache: 'no-store',
      body: JSON.stringify({ name })
    });
    inputNewName.value = '';
    if (!res.ok) {
      alert('Kalender konnte nicht erstellt werden.');
      return;
    }
    render();
  }

  fillSelectors();
  render();

  btnRefresh?.addEventListener('click', render);
  selMonth?.addEventListener('change', render);
  selYear?.addEventListener('change', render);
  inputSearch?.addEventListener('input', () => {
    clearTimeout(window.__wsmb_t);
    window.__wsmb_t = setTimeout(render, 300);
  });
  btnAdd?.addEventListener('click', addCalendar);
});