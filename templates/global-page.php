<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap wsmb-admin">
  <h1>Oberkalender (Feiertage / globale Sperren)</h1>

  <p>Hier gesperrte Tage/Zeiträume gelten für alle Kalender. An global gesperrten Tagen sind Buchungen nicht möglich.</p>

  <div class="wsmb-controls">
    <div class="wsmb-left">
      <label>Monat: <select id="wsmbg-month"></select></label>
      <label>Jahr: <select id="wsmbg-year"></select></label>
      <button id="wsmbg-refresh" class="button">Aktualisieren</button>
    </div>
    <div class="wsmb-right">
      <button id="wsmbg-block-month" class="button button-secondary">Diesen Monat komplett sperren</button>
      <button id="wsmbg-clear-month" class="button">Monat entsperren (alle globalen Sperren löschen)</button>
    </div>
  </div>

  <div id="wsmbg-container" class="wsmb-table-container"></div>

  <div id="wsmbg-modal" class="wsmb-modal" hidden>
    <div class="wsmb-modal-content">
      <h3>Globalen Zeitraum sperren</h3>
      <div>
        <label>Bezeichnung:
          <input id="wsmbg-label" type="text" placeholder="z.B. Feiertag, Betriebsurlaub" style="width:100%">
        </label>
      </div>
      <div class="wsmb-modal-actions">
        <button id="wsmbg-cancel" class="button">Abbrechen</button>
        <button id="wsmbg-save" class="button button-primary">Speichern</button>
      </div>
    </div>
  </div>
</div>