/**
 * Who takes part in an event: the status of players and coaches, which the coach may correct. Once the event has
 * started the attendance is ticked and confirmed, for the teams of a J+S offer with the details of the AWK.
 * Used in the calendar of a team and in the list of controls.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';

const LABELS = { attending: 'angemeldet', absent: 'abgemeldet', open: 'offen' };

/** Names of the activity types of J+S. */
export const ACTIVITY_LABELS = { training: 'Training', match: 'Wettkampf', training_day: 'Trainingstag' };

/**
 * Shows the box after an element; a box that is already shown is replaced.
 *
 * @param {Context} ctx Application helpers.
 * @param {string} eventId Id of the event.
 * @param {HTMLElement} anchor Element after which the box appears.
 * @param {{errorId: string, onSaved?: () => Promise<void>}} options Where to report a failed load, and what
 *        to reload after the attendance is confirmed.
 * @returns {Promise<void>}
 */
export async function showAttendanceBox(ctx, eventId, anchor, options) {
    document.querySelectorAll('.confirm[data-answers-box]').forEach((element) => element.remove());
    let data;
    try {
        data = await api.eventAnswers(eventId);
    } catch (error) {
        ctx.setMessage(options.errorId, error instanceof ApiError ? error.message : 'Teilnahme konnte nicht geladen werden');
        return;
    }
    const box = document.createElement('div');
    box.className = 'confirm';
    box.dataset.answersBox = '1';
    anchor.insertAdjacentElement('afterend', box);
    render(ctx, box, eventId, data, options);
}

/**
 * Fills the box.
 *
 * @param {Context} ctx Application helpers.
 * @param {HTMLElement} box The box.
 * @param {string} eventId Id of the event.
 * @param {object} data Answer of the API.
 * @param {{errorId: string, onSaved?: () => Promise<void>}} options As in `showAttendanceBox`.
 */
function render(ctx, box, eventId, data, options) {
    const { attendance, awk } = data;
    // After the start the list is ticked and confirmed as a whole, before it each person has two buttons.
    const control = attendance !== null && attendance.started && data.canEdit;
    const summary = (counts) => `${counts.attending} angemeldet, ${counts.absent} abgemeldet, ${counts.open} offen`;

    const item = (person) => {
        const details = [
            person.reasonLabel,
            person.comment,
            person.shortNotice ? 'kurzfristig' : null,
            person.answeredBy ? `${person.answeredByGuardian ? 'Antwort von Elternteil' : 'erfasst von'} ${person.answeredBy}` : null,
        ].filter(Boolean).map((value) => ctx.escapeHtml(value)).join(', ');
        const text = `${ctx.escapeHtml(person.displayName)}: ${LABELS[person.status]}${details ? ` (${details})` : ''}`;
        if (control) {
            return `<li><label class="checkbox"><input type="checkbox" name="present" value="${person.personId}"
                ${person.status === 'attending' ? 'checked' : ''}> ${text}</label></li>`;
        }
        const button = (status, label, style) => `<button type="button" class="button button--small${person.status === status ? ` ${style}` : ''}"
            aria-pressed="${person.status === status}" title="${ctx.escapeHtml(`${person.displayName} ${label.toLowerCase()}`)}" aria-label="${ctx.escapeHtml(`${person.displayName} ${label.toLowerCase()}`)}"
            data-person="${person.personId}" data-status="${status}">${label}</button>`;

        return `<li>${text}${data.canEdit
            ? ` <span class="actions">${button('attending', 'Dabei', 'button--primary')}${button('absent', 'Nicht dabei', 'button--danger')}</span>`
            : ''}</li>`;
    };

    // Coaches are listed and counted separately; an event of a group has none.
    const coaches = data.coaches.length === 0 ? ''
        : `<p><strong>Coaches: ${summary(data.coachCounts)}</strong></p><ul class="list">${data.coaches.map(item).join('')}</ul>`;
    const lists = `<p><strong>${data.coaches.length > 0 ? 'Spielerinnen: ' : ''}${summary(data.counts)}</strong></p>
        <ul class="list">${data.players.map(item).join('') || '<li class="hint">Keine Spielerinnen im Team.</li>'}</ul>
        ${coaches}`;

    let head = '';
    if (attendance !== null && attendance.started) {
        const confirmed = attendance.confirmedAt === null ? 'noch nicht bestätigt'
            : `bestätigt am ${ctx.formatDate(attendance.confirmedAt.slice(0, 10))}${attendance.confirmedBy ? ` von ${attendance.confirmedBy}` : ''}`;
        const title = awk === null ? 'Teilnahme' : `Anwesenheitskontrolle J+S (${ACTIVITY_LABELS[awk.activityType]})`;
        head = `<p><strong>${title}: ${ctx.escapeHtml(confirmed)}</strong></p>`;
    }
    const field = (name, label, type, value) => `<div class="field">
        <label for="awk-${name}">${label} <span class="required">*</span></label>
        <input id="awk-${name}" name="${name}" type="${type}" value="${ctx.escapeHtml(String(value ?? ''))}">
        <p class="field-error" data-error-for="${name}"></p>
    </div>`;
    const details = !control || awk === null ? '' : `<div class="grid">
            ${awk.activityType === 'training' ? field('startTime', 'Zeit', 'time', awk.startTime) : ''}
            ${field('duration', 'Dauer (Minuten)', 'number', awk.duration)}
            ${awk.activityType === 'training' ? field('location', 'Ort', 'text', awk.location) : ''}
        </div>`;
    const fields = !control ? '' : `<p class="hint">Haken = anwesend. Vorausgewählt ist, wer angemeldet ist.</p>
        <p class="field-error" data-error-for="present"></p>${details}`;

    box.innerHTML = `${head}<form novalidate>${lists}${fields}
        <p class="form-error" data-box-error hidden></p>
        <div class="actions">
            ${control ? '<button type="submit" class="button button--primary">Abschliessen</button>' : ''}
            <button type="button" class="button" data-close>Schliessen</button>
        </div>
    </form>`;

    const form = box.querySelector('form');
    const fail = (error) => {
        const message = box.querySelector('[data-box-error]');
        let shown = false;
        form.querySelectorAll('[data-error-for]').forEach((element) => { element.textContent = ''; });
        (error instanceof ApiError ? error.errors : []).forEach((entry) => {
            const element = form.querySelector(`[data-error-for="${entry.field}"]`);
            if (element) {
                element.textContent = entry.message;
                shown = true;
            }
        });
        message.textContent = error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen';
        message.hidden = shown;
    };

    box.querySelector('[data-close]').addEventListener('click', () => box.remove());
    box.querySelectorAll('[data-status]').forEach((button) => button.addEventListener('click', async () => {
        try {
            const result = await api.setParticipation(eventId, button.dataset.person, button.dataset.status);
            render(ctx, box, eventId, result, options);
        } catch (error) {
            fail(error);
        }
    }));
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const value = (name) => form.elements.namedItem(name)?.value ?? null;
        try {
            const result = await api.confirmAttendance(eventId, {
                present: [...form.querySelectorAll('input[name="present"]:checked')].map((input) => input.value),
                startTime: value('startTime'),
                duration: value('duration'),
                location: value('location'),
            });
            ctx.showToast('Teilnahme bestätigt.');
            render(ctx, box, eventId, result, options);
            await options.onSaved?.();
        } catch (error) {
            fail(error);
        }
    });
}
