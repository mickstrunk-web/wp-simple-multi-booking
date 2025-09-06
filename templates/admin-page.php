<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap wsmb-admin">
  <h1>Multi Booking</h1>

  <div class="wsmb-controls">
    <div class="wsmb-left">
      <label>
        Monat:
        <select id="wsmb-month"></select>
      </label>
      <label>
        Jahr:
        <select id="wsmb-year"></select>
      </label>
      <button id="wsmb-refresh" class="button">Aktualisieren</button>
    </div>
    <div class="wsmb-right">
      <input type="text" id="wsmb-search" placeholder="Kalender suchen..." />
      <input type="text" id="wsmb-new-name" placeholder="Neuen Kalendername eingeben..." />
      <button id="wsmb-add" class="button button-primary">Kalender hinzufügen</button>
    </div>
  </div>

  <div id="wsmb-table" class="wsmb-table-container"></div>

  <div id="wsmb-modal" class="wsmb-modal" hidden>
    <div class="wsmb-modal-content">
      <h3>Buchung anlegen</h3>
      <div class="wsmb-modal-body">
        <div>
          <label>Status:
            <select id="wsmb-status">
              <option value="booked">Gebucht</option>
              <option value="outlet">Outlet</option>
              <option value="free">Frei</option>
            </select>
          </label>
        </div>
        <div>
          <label>Notiz:
            <textarea id="wsmb-note" rows="3" placeholder="optional"></textarea>
          </label>
        </div>
      </div>
      <div class="wsmb-modal-actions">
        <button id="wsmb-cancel" class="button">Abbrechen</button>
        <button id="wsmb-save" class="button button-primary">Speichern</button>
      </div>
    </div>
  </div>
</div>