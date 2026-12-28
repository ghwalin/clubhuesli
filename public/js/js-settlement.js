/**
 * «J+S Abschluss»: the J+S coordination and the admin check the courses of an offer, download the files for the NDS,
 * close the offer and open it again.
 *
 * @typedef {import('./js-offers.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { showAttendanceBox } from './attendance-box.js';

/**
 * Lets the browser save a file.
 *
 * @param {Blob} blob Content.
 * @param {string} name File name.
 */
function download(blob, name) {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `${name.replace(/[^\p{L}\p{N}]+/gu, '_')}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(link.href), 10000);
}

/**
 * Shows the settlement of an offer.
 *
 * @param {Context} ctx Application helpers.
 * @param {string} id Id of the offer.
 * @returns {Promise<void>}
 */
export async function renderJsSettlement(ctx, id) {
    await ctx.showView('js-settlement');
    const element = (name) => document.getElementById(`settlement-${name}`);
    element('back').href = `#/js/${id}`;
    const fail = (error) => ctx.setMessage('settlement-error', error instanceof ApiError ? error.message : 'Die Aktion ist fehlgeschlagen');
    let data;

    const list = (title, items) => (items.length === 0 ? '' : `<p><strong>${title}</strong></p><ul class="list">${items.join('')}</ul>`);
    const activity = (row, extra) => `<li>${ctx.formatDate(row.date)}, ${ctx.escapeHtml(row.activity)}${extra}
        <button type="button" class="button button--small" data-event="${row.eventId}">Anwesenheit</button></li>`;

    function render() {
        const { offer, courses } = data;
        element('title').textContent = `Abschluss ${offer.name}`;
        const closed = offer.status === 'closed';
        element('status').textContent = closed
            ? `Status: abgeschlossen am ${new Date(offer.closedAt).toLocaleDateString('de-CH')} durch ${offer.closedBy ?? 'unbekannt'}.`
            : `Status: ${offer.status === 'registered' ? 'angemeldet' : 'in Vorbereitung'}.`;
        element('close').hidden = offer.status !== 'registered';
        element('reopen').hidden = !closed;
        element('courses').innerHTML = courses.map((course) => `<h2>Kurs ${ctx.escapeHtml(course.name ?? '')}</h2>
            <p class="hint">${course.activities} durchgeführte Aktivitäten.
                ${course.complete ? 'Die Kontrollen sind vollständig.' : 'Die Kontrollen sind noch nicht vollständig.'}</p>
            ${list('Fehlende Kontrollen', course.missing.map((row) => activity(row, '')))}
            ${list('Ungültige Angaben', course.invalid.map((row) => activity(row, `: ${ctx.escapeHtml(row.message)}`)))}
            ${list('Ohne Personennummer', course.withoutNumber.map((person) => `<li><a href="#/js/persons/${person.id}">${ctx.escapeHtml(person.displayName)}</a></li>`))}
            <div class="actions">
                <button type="button" class="button" data-export="persons" data-team="${course.teamId}">Personen exportieren</button>
                <button type="button" class="button" data-export="activities" data-team="${course.teamId}">Aktivitäten exportieren</button>
                <button type="button" class="button" data-export="attendance" data-team="${course.teamId}">Anwesenheiten exportieren</button>
            </div>`).join('');
    }

    async function load() {
        try {
            data = await api.jsCheck(id);
            render();
        } catch (error) {
            fail(error);
        }
    }

    element('courses').addEventListener('click', async (event) => {
        const exportButton = event.target.closest('[data-export]');
        const eventButton = event.target.closest('[data-event]');
        if (eventButton) {
            await showAttendanceBox(ctx, eventButton.dataset.event, eventButton.closest('ul'), { errorId: 'settlement-error', onSaved: load });
        }
        if (!exportButton) {
            return;
        }
        ctx.setMessage('settlement-error', null);
        const { export: kind, team } = exportButton.dataset;
        const course = data.courses.find((item) => item.teamId === team);
        try {
            const blob = await api.jsExport(id, team, kind);
            download(blob, `${{ persons: 'Personen', activities: 'Aktivitaeten', attendance: 'AWK' }[kind]}_${data.offer.name}_${course.name}`);
        } catch (error) {
            fail(error);
            element('error').scrollIntoView({ behavior: 'smooth' });
        }
    });
    const settle = (action, question) => async () => {
        if (!window.confirm(question)) {
            return;
        }
        ctx.setMessage('settlement-error', null);
        try {
            data = await api.jsSettle(id, action);
            render();
        } catch (error) {
            fail(error);
        }
    };
    element('close').addEventListener('click', settle('close', 'Sind die Daten in der NDS importiert und abgeschlossen? Die Kontrollen werden schreibgeschützt.'));
    element('reopen').addEventListener('click', settle('reopen', 'Angebot wieder öffnen? Der Vorgang wird protokolliert.'));

    await load();
}
