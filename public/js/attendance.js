/**
 * «Meine Termine»: the coming trainings and matches of the teams a player plays in, with
 * the buttons to register and to cancel (with a reason), and the cancellation for a period.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';

/** Reasons of a cancellation (the values the API accepts). */
export const REASONS = [
    { value: 'krank', label: 'Krank' },
    { value: 'verletzt', label: 'Verletzt' },
    { value: 'schule_arbeit', label: 'Schule/Arbeit' },
    { value: 'ferien', label: 'Ferien' },
    { value: 'anderes', label: 'Anderes' },
];

/**
 * Builds `<option>` elements for the reasons.
 *
 * @param {Context} ctx Application helpers.
 * @returns {string} The HTML.
 */
function reasonOptions(ctx) {
    return `<option value="">Bitte wählen</option>${REASONS.map((item) =>
        `<option value="${ctx.escapeHtml(item.value)}">${ctx.escapeHtml(item.label)}</option>`).join('')}`;
}

/**
 * Shows the field errors of a validation error or a general message.
 *
 * @param {unknown} error The caught error.
 * @param {Element} scope Element that holds the `data-error-for` elements.
 * @param {string} messageId Id of the element for the general message.
 * @param {Context} ctx Application helpers.
 */
function showError(error, scope, messageId, ctx) {
    scope.querySelectorAll('[data-error-for]').forEach((element) => { element.textContent = ''; });
    if (!(error instanceof ApiError)) {
        ctx.setMessage(messageId, 'Speichern fehlgeschlagen');
        return;
    }
    let shown = false;
    error.errors.forEach((item) => {
        const element = scope.querySelector(`[data-error-for="${item.field}"]`);
        if (element) {
            element.textContent = item.message;
            shown = true;
        }
    });
    ctx.setMessage(messageId, shown ? null : error.message);
}

/**
 * Shows the own events.
 *
 * @param {Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderMyEvents(ctx) {
    await ctx.showView('my-events');
    document.getElementById('absence-reason').innerHTML = reasonOptions(ctx);

    /**
     * Describes the own answer in words.
     *
     * @param {object} event The event.
     * @returns {string} The HTML.
     */
    function statusText(event) {
        if (event.status === 'abgesagt') {
            return '<span class="badge badge--minor">abgesagt</span>';
        }
        if (event.myStatus === 'angemeldet') {
            return '<span class="badge">angemeldet</span>';
        }
        if (event.myStatus === 'abgemeldet') {
            const reason = event.myAnswer?.reasonLabel ? ` (${ctx.escapeHtml(event.myAnswer.reasonLabel)})` : '';
            const late = event.myAnswer?.shortNotice ? ' <span class="badge badge--minor">kurzfristig</span>' : '';
            return `<span class="badge badge--minor">abgemeldet</span>${reason}${late}`;
        }
        return 'offen';
    }

    /**
     * Renders one event as a card with the buttons.
     *
     * @param {object} event The event.
     * @returns {string} The HTML.
     */
    function card(event) {
        const name = event.art === 'match'
            ? `Match ${event.home ? 'zuhause' : 'auswärts'} gegen ${event.opponent ?? ''}`
            : (event.title || 'Training');
        const buttons = !event.canRespond ? '' : `
            ${event.canRegister ? `<button type="button" class="button button--small button--primary" data-yes="${event.id}">Dabei</button>` : ''}
            <button type="button" class="button button--small" data-no="${event.id}">Nicht dabei</button>`;
        const late = event.canRespond && !event.canRegister
            ? '<p class="hint">Der Anmeldeschluss ist vorbei: Eine Abmeldung ist noch möglich, wird aber als kurzfristig gemeldet.</p>'
            : '';

        return `<article class="card" data-event="${event.id}">
            <h3>${ctx.escapeHtml(name)} <span class="hint">${ctx.escapeHtml(event.teamName ?? '')}</span></h3>
            <p>${ctx.formatDate(event.date)}, ${ctx.escapeHtml(event.startTime)}–${ctx.escapeHtml(event.endTime)},
                ${ctx.escapeHtml(event.location ?? '')}</p>
            <p>Mein Status: ${statusText(event)} · ${event.registeredCount} angemeldet</p>
            ${late}
            <div class="actions">${buttons}</div>
            <div data-form></div>
        </article>`;
    }

    /**
     * Loads and renders the events.
     *
     * @returns {Promise<void>}
     */
    async function refresh() {
        ctx.setMessage('my-events-error', null);
        const container = document.getElementById('my-events');
        let events;
        try {
            events = await api.myEvents();
        } catch (error) {
            container.innerHTML = '';
            ctx.setMessage('my-events-error', error instanceof ApiError ? error.message : 'Termine konnten nicht geladen werden');
            return;
        }
        container.innerHTML = events.length === 0
            ? '<p class="hint">Keine kommenden Termine. Du siehst die Termine der Teams, in denen du spielst.</p>'
            : events.map(card).join('');

        container.querySelectorAll('[data-yes]').forEach((button) => button.addEventListener('click', async () => {
            try {
                await api.respondToEvent(button.dataset.yes, { status: 'angemeldet' });
                ctx.showToast('Du bist angemeldet.');
                await refresh();
            } catch (error) {
                ctx.setMessage('my-events-error', error instanceof ApiError ? error.message : 'Anmelden fehlgeschlagen');
            }
        }));
        container.querySelectorAll('[data-no]').forEach((button) => button.addEventListener('click', () => {
            openCancelForm(button.closest('[data-event]'), button.dataset.no);
        }));
    }

    /**
     * Shows the form for the reason of a cancellation inside an event.
     *
     * @param {Element} article The card of the event.
     * @param {string} eventId Id of the event.
     */
    function openCancelForm(article, eventId) {
        const holder = article.querySelector('[data-form]');
        holder.innerHTML = `<form novalidate>
            <div class="grid">
                <div class="field">
                    <label>Grund <span class="required">*</span></label>
                    <select name="reason">${reasonOptions(ctx)}</select>
                    <p class="field-error" data-error-for="reason"></p>
                </div>
                <div class="field">
                    <label>Kommentar</label>
                    <input type="text" name="comment" maxlength="250">
                    <p class="field-error" data-error-for="comment"></p>
                </div>
            </div>
            <p class="form-error" data-form-error hidden></p>
            <div class="actions">
                <button type="submit" class="button button--primary">Abmelden</button>
                <button type="button" class="button" data-close>Abbrechen</button>
            </div>
        </form>`;
        const form = holder.querySelector('form');
        form.querySelector('[data-close]').addEventListener('click', () => { holder.innerHTML = ''; });
        form.addEventListener('submit', async (submitEvent) => {
            submitEvent.preventDefault();
            const message = form.querySelector('[data-form-error]');
            message.hidden = true;
            try {
                await api.respondToEvent(eventId, {
                    status: 'abgemeldet',
                    reason: form.elements.reason.value,
                    comment: form.elements.comment.value,
                });
                ctx.showToast('Du bist abgemeldet.');
                await refresh();
            } catch (error) {
                form.querySelectorAll('[data-error-for]').forEach((element) => { element.textContent = ''; });
                let shown = false;
                if (error instanceof ApiError) {
                    error.errors.forEach((item) => {
                        const element = form.querySelector(`[data-error-for="${item.field}"]`);
                        if (element) {
                            element.textContent = item.message;
                            shown = true;
                        }
                    });
                }
                if (!shown) {
                    message.textContent = error instanceof ApiError ? error.message : 'Abmelden fehlgeschlagen';
                    message.hidden = false;
                }
            }
        });
    }

    const absenceForm = document.getElementById('absence-form');
    absenceForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('absence-error', null);
        try {
            const result = await api.createAbsence({
                from: document.getElementById('absence-from').value,
                to: document.getElementById('absence-to').value,
                reason: document.getElementById('absence-reason').value,
                comment: document.getElementById('absence-comment').value,
            });
            absenceForm.reset();
            absenceForm.querySelectorAll('[data-error-for]').forEach((element) => { element.textContent = ''; });
            ctx.showToast(`Abgemeldet für ${result.cancelled} Termin(e).`);
            await refresh();
        } catch (error) {
            showError(error, absenceForm, 'absence-error', ctx);
        }
    });

    await refresh();
}
