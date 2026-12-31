/**
 * «Datencheck»: the page of the office and the page behind the link of a mail.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';

/** German names of the states of a person. */
const STATES = {
    open: 'offen', sent: 'angeschrieben', reminded: 'erinnert', confirmed: 'bestätigt', corrected: 'Änderung per E-Mail',
    delete: 'Löschung gewünscht', noAnswer: 'keine Antwort', unreachable: 'nicht erreichbar', announced: 'Löschung angekündigt',
    toAnonymize: 'zur Anonymisierung', rejected: 'Daten behalten',
};

const ANSWERS = { confirmed: 'bestätigt', corrected: 'Änderung per E-Mail', delete: 'Löschung gewünscht' };

const errorText = (error) => (error instanceof ApiError ? error.errors[0]?.message ?? error.message : 'Es ist ein Fehler aufgetreten.');

/**
 * Renders the page of the office.
 *
 * @param {Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderDataChecks(ctx) {
    await ctx.showView('data-check');
    const element = (id) => document.getElementById(id);
    const esc = ctx.escapeHtml;
    const date = (moment) => (moment ? ctx.formatDate(moment.slice(0, 10)) : '');
    const link = (person) => `<a href="#/persons/${esc(person.personId)}">${esc(person.name)}</a>`;
    const contact = (person) => [person.address, ...person.emails, person.phone].filter(Boolean).map(esc).join(', ');
    const button = (person, action, label) =>
        `<button type="button" class="button button--small" data-person="${esc(person.personId)}" data-action="${action}">${label}</button>`;
    const fill = (id, emptyId, items) => {
        element(id).innerHTML = items.join('');
        element(emptyId).hidden = items.length > 0;
    };

    const load = async () => {
        const { persons, log } = await api.dataChecks();
        fill('check-due', 'check-due-empty', persons.filter((p) => p.state === 'delete' || p.state === 'toAnonymize').map((p) =>
            `<li>${link(p)}: ${STATES[p.state]} ${button(p, 'anonymize', 'Anonymisieren')} ${button(p, 'reject', 'Daten behalten')}</li>`));
        fill('check-unreachable', 'check-unreachable-empty', persons.filter((p) => p.state === 'unreachable').map((p) =>
            `<li>${link(p)}: ${esc(p.reason ?? '')}<br><span class="hint">${contact(p) || 'keine Kontaktangaben'}</span>
                ${p.guardians.map((g) => `<br><span class="hint">Erziehungsberechtigt: ${esc(g.name)}, ${contact(g)}</span>`).join('')}
                ${p.maySend ? button(p, 'send', 'Erneut anschreiben') : ''}</li>`));
        fill('check-rows', 'check-empty', persons.map((p) =>
            `<tr><td data-label="Person">${link(p)}</td><td data-label="Stand">${STATES[p.state]}</td><td data-label="Angeschrieben">${date(p.sentAt)}</td></tr>`));
        element('check-table').hidden = persons.length === 0;
        fill('check-log-rows', 'check-log-empty', log.map((entry) => `<tr>
            <td data-label="Jahr">${entry.year}</td>
            <td data-label="Person">${esc(entry.name ?? '')}</td>
            <td data-label="Angeschrieben">${date(entry.sentAt)}</td>
            <td data-label="Antwort">${entry.answer ? `${ANSWERS[entry.answer]} (${date(entry.answeredAt)})` : ''}</td>
            <td data-label="Anonymisiert">${entry.anonymizedAt ? `${date(entry.anonymizedAt)}, ${esc(entry.anonymizedBy ?? '')}` : ''}</td>
        </tr>`));
        element('check-log').hidden = log.length === 0;
    };
    const run = async (work) => {
        ctx.setMessage('check-error', null);
        try {
            await work();
            await load();
        } catch (error) {
            ctx.setMessage('check-error', errorText(error));
        }
    };

    element('check-start').addEventListener('click', () => {
        if (window.confirm('Alle noch offenen Personen jetzt per Mail anschreiben?')) {
            void run(async () => ctx.showToast(`${(await api.startDataCheck()).sent} Personen angeschrieben.`));
        }
    });
    for (const list of ['check-due', 'check-unreachable']) {
        element(list).addEventListener('click', (event) => {
            const clicked = event.target.closest('[data-action]');
            if (clicked === null) {
                return;
            }
            if (clicked.dataset.action === 'anonymize'
                && !window.confirm('Die Daten dieser Person unwiderruflich löschen?')) {
                return;
            }
            void run(() => api.actOnDataCheck(clicked.dataset.person, clicked.dataset.action));
        });
    }
    await run(async () => {});
}

/**
 * Renders the page behind the link of a mail; no login is needed.
 *
 * @param {Context} ctx Application helpers.
 * @param {string} token Token of the link (kept in memory only).
 * @returns {Promise<void>}
 */
export async function renderDataCheckAnswer(ctx, token) {
    await ctx.showView('data-check-answer');
    const element = (id) => document.getElementById(id);
    const content = element('answer-content');
    let contact = '';
    try {
        const view = await api.viewDataCheck(token);
        contact = view.contact;
        for (const [field, value] of Object.entries(view.data)) {
            content.querySelector(`[data-field="${field}"]`).textContent = value || '–';
        }
        const link = content.querySelector('[data-contact]');
        link.textContent = contact;
        link.href = `mailto:${contact}?subject=${encodeURIComponent(`Änderung meiner Kontaktdaten (${view.data.name})`)}`;
        content.hidden = false;
    } catch (error) {
        ctx.setMessage('answer-problem', errorText(error));
        return;
    }

    const thanks = () => ({
        confirmed: 'Danke, deine Angaben sind bestätigt.',
        change: `Danke. Bitte schick uns die neuen Angaben jetzt per E-Mail an ${contact}.`,
        delete: 'Danke. Dein Löschwunsch ist bei der Geschäftsstelle. Du erhältst eine Bestätigung, sobald die Daten gelöscht sind.',
    });
    content.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-answer]');
        if (button === null) {
            return;
        }
        const { answer } = button.dataset;
        if (answer === 'delete' && !window.confirm('Sollen deine Kontaktdaten gelöscht werden?')) {
            return;
        }
        ctx.setMessage('answer-error', null);
        try {
            await api.answerDataCheck({ token, answer });
        } catch (error) {
            ctx.setMessage('answer-error', errorText(error));
            return;
        }
        // The address stays clickable after the answer.
        const done = element('answer-done');
        done.textContent = thanks()[answer];
        if (answer === 'change') {
            done.append(' ', content.querySelector('[data-contact]'));
            done.firstChild.textContent = 'Danke. Bitte schick uns die neuen Angaben jetzt per E-Mail an';
        }
        content.hidden = true;
        done.hidden = false;
    });
}
