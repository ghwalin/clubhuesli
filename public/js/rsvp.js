/**
 * The page behind the answer links of a reminder mail: it shows the event and stores the answer only when the person
 * confirms it. No login is needed.
 */

import { api, ApiError } from './api.js';
import { REASONS } from './attendance.js';

/**
 * Shows the confirmation page.
 *
 * @param {{showView: Function, setMessage: Function, escapeHtml: Function, formatDate: Function}} ctx Application helpers.
 * @param {string} token Token of the link (kept in memory only, never in the address).
 * @param {string} answer The answer of the clicked link, `attending` or `absent`.
 * @returns {Promise<void>}
 */
export async function renderRsvp(ctx, token, answer) {
    await ctx.showView('rsvp');
    const element = (id) => document.getElementById(id);
    const form = element('rsvp-form');
    const problem = (error) => {
        form.hidden = true;
        ctx.setMessage('rsvp-problem', error instanceof ApiError ? error.message : 'Das hat nicht geklappt. Bitte versuche es später erneut.');
    };

    let info;
    try {
        info = await api.checkRsvp(token);
    } catch (error) {
        element('rsvp-checking').hidden = true;
        problem(error);
        return;
    }
    element('rsvp-checking').hidden = true;
    const { event } = info;
    element('rsvp-name').textContent = `Antwort von ${info.name}`;
    element('rsvp-event').textContent = `${event.title ?? `${event.kindLabel} ${info.teamName}`}, ${ctx.formatDate(event.date)}, `
        + `${event.startTime} – ${event.endTime}, ${event.location}`;
    element('rsvp-reason').innerHTML = `<option value="">Bitte wählen</option>${REASONS.map(
        (item) => `<option value="${item.value}">${ctx.escapeHtml(item.label)}</option>`,
    ).join('')}`;
    const status = element('rsvp-status');
    status.value = answer === 'absent' ? 'absent' : 'attending';
    const toggle = () => {
        form.querySelector('[data-absent-only]').hidden = status.value !== 'absent';
    };
    status.addEventListener('change', toggle);
    toggle();
    form.hidden = false;

    form.addEventListener('submit', async (submit) => {
        submit.preventDefault();
        ctx.setMessage('rsvp-error', null);
        form.querySelectorAll('[data-error-for]').forEach((field) => { field.textContent = ''; });
        try {
            await api.answerRsvp({
                token, status: status.value, reason: element('rsvp-reason').value, comment: element('rsvp-comment').value,
            });
        } catch (error) {
            if (error instanceof ApiError && error.errors.length > 0) {
                error.errors.forEach((item) => {
                    const field = form.querySelector(`[data-error-for="${item.field}"]`);
                    if (field) {
                        field.textContent = item.message;
                    }
                });
                return;
            }
            problem(error);
            return;
        }
        form.hidden = true;
        element('rsvp-done').textContent = status.value === 'attending'
            ? 'Gespeichert: Du bist angemeldet.'
            : 'Gespeichert: Du bist abgemeldet.';
        element('rsvp-done').hidden = false;
    });
}
