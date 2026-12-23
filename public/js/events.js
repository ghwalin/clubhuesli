/**
 * View of the calendar of a team: trainings and matches. A coach of the team creates,
 * changes, cancels and deletes them; everybody else with access only reads.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/**
 * Shows the field errors of a validation error or a general message.
 *
 * @param {unknown} error The caught error.
 * @param {string} messageId Id of the element for the general message.
 * @param {Context} ctx Application helpers.
 * @param {string} fallback Message for unexpected errors.
 */
function showError(error, messageId, ctx, fallback) {
    document.querySelectorAll('[data-error-for]').forEach((element) => {
        element.textContent = '';
    });
    if (!(error instanceof ApiError)) {
        ctx.setMessage(messageId, fallback);
        return;
    }
    let shown = false;
    error.errors.forEach((item) => {
        const element = document.querySelector(`[data-error-for="${item.field}"]`);
        if (element) {
            element.textContent = item.message;
            shown = true;
        }
    });
    ctx.setMessage(messageId, shown ? null : error.message);
}

/**
 * Shows the calendar of a team.
 *
 * @param {Context} ctx Application helpers.
 * @param {string} teamId Id of the team.
 * @param {{canEdit: boolean, group?: boolean}} options `canEdit` is true for a coach (or, with `group`, for admin and
 *     Geschäftsstelle); the form and the actions are hidden otherwise. With `group` the calendar belongs to any group and
 *     only events of kind «Anlass» are created and changed; otherwise only trainings and matches.
 * @returns {Promise<void>}
 */
export async function renderTeamEvents(ctx, teamId, { canEdit, group = false }) {
    await ctx.showView('events');
    document.getElementById('events-back').href = `#/groups/${teamId}`;
    if (group) {
        // Only events of a group are created here.
        findKindSelect().querySelectorAll('option').forEach((option) => {
            if (option.value !== 'event') {
                option.remove();
            }
        });
    } else {
        findKindSelect().querySelector('option[value="event"]')?.remove();
    }

    /** @type {Array<object>} */
    let events = [];
    const pager = new Pager(document.getElementById('event-rows').closest('table'), () => renderRows(), 'Termine');
    const form = document.getElementById('event-form');
    const idField = document.getElementById('event-id');
    const kindSelect = document.getElementById('event-kind');
    const repeatSelect = document.getElementById('event-repeat');

    document.getElementById('event-card').hidden = !canEdit;
    document.getElementById('events-actions-head').hidden = !canEdit;

    // The coaches of a team set when it reminds; who coaches another team only gets no form.
    if (canEdit && !group) {
        const reminderForm = document.getElementById('reminder-form');
        const reminderDays = document.getElementById('reminder-days');
        api.reminders(teamId).then((days) => {
            reminderDays.value = days.join(', ');
            document.getElementById('reminder-card').hidden = false;
        }).catch(() => {});
        reminderForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            ctx.setMessage('reminder-error', null);
            reminderForm.querySelector('[data-error-for="days"]').textContent = '';
            try {
                reminderDays.value = (await api.updateReminders(teamId, reminderDays.value)).join(', ');
                ctx.showToast('Erinnerungen gespeichert.');
            } catch (error) {
                showError(error, 'reminder-error', ctx, 'Speichern fehlgeschlagen');
            }
        });
    }

    /** Shows the fields that depend on the kind and on the repetition. */
    function updateForm() {
        const match = kindSelect.value === 'match';
        const creating = idField.value === '';
        document.querySelectorAll('[data-match-only]').forEach((element) => { element.hidden = !match; });
        document.querySelectorAll('[data-training-only]').forEach((element) => {
            element.hidden = match || !creating;
        });
        document.getElementById('event-repeat-until-field').hidden = match || !creating || repeatSelect.value === 'keine';
        document.getElementById('event-scope-field').hidden = creating || !document.getElementById('event-scope').dataset.series;
        document.getElementById('event-title-required').hidden = kindSelect.value !== 'event';
        document.getElementById('event-reminder-field').hidden = kindSelect.value !== 'event';
    }
    kindSelect.addEventListener('change', updateForm);
    repeatSelect.addEventListener('change', updateForm);

    /** Resets the form to «create an event». */
    function resetForm() {
        form.reset();
        idField.value = '';
        delete document.getElementById('event-deadline').dataset.initial;
        delete document.getElementById('event-scope').dataset.series;
        kindSelect.disabled = group;
        document.getElementById('event-form-title').textContent = group ? 'Anlass erstellen' : 'Termin erstellen';
        document.getElementById('event-save').textContent = 'Erstellen';
        document.getElementById('event-cancel').hidden = true;
        document.querySelectorAll('[data-error-for]').forEach((element) => { element.textContent = ''; });
        ctx.setMessage('event-form-error', null);
        updateForm();
    }

    /**
     * Fills the form with an event to change it.
     *
     * @param {object} event The event.
     */
    function startEdit(event) {
        resetForm();
        idField.value = event.id;
        kindSelect.value = event.kind;
        kindSelect.disabled = true;
        document.getElementById('event-title').value = event.title ?? '';
        document.getElementById('event-date').value = event.date;
        document.getElementById('event-start').value = event.startTime;
        document.getElementById('event-end').value = event.endTime;
        document.getElementById('event-location').value = event.location ?? '';
        document.getElementById('event-opponent').value = event.opponent ?? '';
        document.getElementById('event-home').value = event.home === null ? '' : (event.home ? '1' : '0');
        document.getElementById('event-max').value = event.maxParticipants ?? '';
        document.getElementById('event-deadline').value = (event.deadline ?? '').replace(' ', 'T');
        document.getElementById('event-deadline').dataset.initial = (event.deadline ?? '').replace(' ', 'T');
        document.getElementById('event-description').value = event.description ?? '';
        document.getElementById('event-reminder').checked = event.reminder;
        if (event.seriesId) {
            document.getElementById('event-scope').dataset.series = '1';
        }
        document.getElementById('event-form-title').textContent = event.seriesId ? 'Termin einer Serie ändern' : 'Termin ändern';
        document.getElementById('event-save').textContent = 'Speichern';
        document.getElementById('event-cancel').hidden = false;
        updateForm();
        document.getElementById('event-card').scrollIntoView({ behavior: 'smooth' });
    }
    document.getElementById('event-cancel').addEventListener('click', resetForm);

    /**
     * Renders one row of the calendar.
     *
     * @param {object} event The event.
     * @returns {string} The HTML.
     */
    function row(event) {
        const cancelled = event.status === 'cancelled';
        const name = event.kind === 'match'
            ? `${event.home ? 'Heim' : 'Auswärts'} gegen ${event.opponent ?? ''}${event.title ? ` (${event.title})` : ''}`
            : (event.title ?? '–');
        // Events of a group are looked after by admin and Geschäftsstelle, trainings and matches by the coach.
        const editable = canEdit && (event.kind === 'event') === group;
        const status = cancelled ? '<span class="badge badge--minor">abgesagt</span>' : (event.past ? 'vorbei' : 'geplant');
        const actions = !editable ? '' : `
            <button type="button" class="button button--small" data-answers="${event.id}">Teilnahme</button>
            ${event.past ? '' : `<button type="button" class="button button--small" data-edit="${event.id}">Bearbeiten</button>
            ${cancelled ? '' : `<button type="button" class="button button--small" data-cancel="${event.id}">Absagen</button>`}
            <button type="button" class="button button--small button--danger" data-delete="${event.id}">Löschen</button>`}`;

        return `<tr${event.past ? ' style="opacity:.6"' : ''}>
            <td>${ctx.formatDate(event.date)}</td>
            <td>${ctx.escapeHtml(event.startTime)}–${ctx.escapeHtml(event.endTime)}</td>
            <td>${ctx.escapeHtml(event.kindLabel)}</td>
            <td>${ctx.escapeHtml(name)}</td>
            <td>${ctx.escapeHtml(event.location ?? '')}</td>
            <td>${status}</td>
            ${canEdit ? `<td class="table__actions">${actions}</td>` : ''}
        </tr>`;
    }

    /**
     * Loads and renders the calendar.
     *
     * @returns {Promise<void>}
     */
    async function refresh() {
        ctx.setMessage('events-error', null);
        const rows = document.getElementById('event-rows');
        try {
            const result = group ? await api.groupEvents(teamId) : await api.teamEvents(teamId);
            events = result.events;
            document.getElementById('events-title').textContent = `Termine ${result.team.name}`;
        } catch (error) {
            rows.innerHTML = '';
            ctx.setMessage('events-error', error instanceof ApiError ? error.message : 'Termine konnten nicht geladen werden');
            return;
        }
        renderRows();
    }

    /**
     * Renders the rows of the current page and connects their buttons.
     */
    function renderRows() {
        const rows = document.getElementById('event-rows');
        rows.innerHTML = events.length === 0
            ? `<tr><td colspan="${canEdit ? 7 : 6}" class="hint">Noch keine Termine.</td></tr>`
            : pager.slice(events).map(row).join('');

        rows.querySelectorAll('[data-answers]').forEach((button) => button.addEventListener('click', () => {
            void showAnswers(button.dataset.answers, button.closest('table'));
        }));
        rows.querySelectorAll('[data-edit]').forEach((button) => button.addEventListener('click', () => {
            startEdit(events.find((item) => item.id === button.dataset.edit));
        }));
        rows.querySelectorAll('[data-cancel]').forEach((button) => button.addEventListener('click', () => {
            const id = button.dataset.cancel;
            const series = events.find((item) => item.id === id)?.seriesId;
            confirmInline(button.closest('table'), 'Termin wirklich absagen? Er bleibt im Kalender sichtbar.', [
                { label: series ? 'Nur diesen absagen' : 'Ja, absagen', run: () => act(() => api.cancelEvent(id), 'Termin abgesagt.') },
                ...(series ? [{ label: 'Diesen und alle folgenden absagen', run: () => act(() => api.cancelEvent(id, 'folgende'), 'Termine abgesagt.') }] : []),
            ]);
        }));
        rows.querySelectorAll('[data-delete]').forEach((button) => button.addEventListener('click', () => {
            const id = button.dataset.delete;
            const series = events.find((item) => item.id === id)?.seriesId;
            confirmInline(
                button.closest('table'),
                'Termin wirklich löschen? Ein Termin mit Teilnahmen kann nur abgesagt werden.',
                [
                    { label: series ? 'Nur diesen löschen' : 'Ja, löschen', danger: true, run: () => act(() => api.deleteEvent(id), 'Termin gelöscht.') },
                    ...(series ? [{
                        label: 'Diesen und alle folgenden löschen',
                        danger: true,
                        run: () => act(async () => {
                            const result = await api.deleteEvent(id, 'folgende');
                            if (result?.cancelled) {
                                ctx.showToast(`${result.deleted} gelöscht, ${result.cancelled} mit Teilnahmen nur abgesagt.`);
                            }
                        }, 'Termine gelöscht.'),
                    }] : []),
                ],
            );
        }));
    }

    /**
     * Shows who registered and cancelled for an event, with the reasons (coaches of the team only).
     *
     * @param {string} eventId Id of the event.
     * @param {HTMLElement} anchor Element after which the list appears.
     * @returns {Promise<void>}
     */
    async function showAnswers(eventId, anchor) {
        document.querySelectorAll('.confirm[data-answers-box]').forEach((element) => element.remove());
        let result;
        try {
            result = await api.eventAnswers(eventId);
        } catch (error) {
            ctx.setMessage('events-error', error instanceof ApiError ? error.message : 'Teilnahme konnte nicht geladen werden');
            return;
        }
        const label = { attending: 'angemeldet', absent: 'abgemeldet', open: 'offen' };
        const box = document.createElement('div');
        box.className = 'confirm';
        box.dataset.answersBox = '1';
        const summary = (counts) => `${counts.attending} angemeldet, ${counts.absent} abgemeldet, ${counts.open} offen`;
        const item = (player) => {
            const details = [
                player.reasonLabel,
                player.comment,
                player.shortNotice ? 'kurzfristig' : null,
                player.answeredBy ? `Antwort von Elternteil ${player.answeredBy}` : null,
            ].filter(Boolean).map((value) => ctx.escapeHtml(value)).join(', ');
            return `<li>${ctx.escapeHtml(player.displayName)}: ${label[player.status]}${details ? ` (${details})` : ''}</li>`;
        };
        // Coaches are listed and counted separately; an event of a group has none.
        const coaches = result.coaches.length === 0 ? ''
            : `<p><strong>Coaches: ${summary(result.coachCounts)}</strong></p><ul class="list">${result.coaches.map(item).join('')}</ul>`;
        box.innerHTML = `<p><strong>${result.coaches.length > 0 ? 'Spielerinnen: ' : ''}${summary(result.counts)}</strong></p>
            <ul class="list">${result.players.map(item).join('') || '<li class="hint">Keine Spielerinnen im Team.</li>'}</ul>
            ${coaches}
            <button type="button" class="button" data-close>Schliessen</button>`;
        anchor.insertAdjacentElement('afterend', box);
        box.querySelector('[data-close]').addEventListener('click', () => box.remove());
    }

    /**
     * Runs a change and reloads the calendar.
     *
     * @param {() => Promise<unknown>} action The API call.
     * @param {string} done Toast shown on success.
     * @returns {Promise<void>}
     */
    async function act(action, done) {
        try {
            await action();
            ctx.showToast(done);
            resetForm();
            await refresh();
        } catch (error) {
            ctx.setMessage('events-error', error instanceof ApiError ? error.message : 'Aktion fehlgeschlagen');
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('event-form-error', null);
        const value = (id) => document.getElementById(id).value;
        const match = kindSelect.value === 'match';
        const body = {
            title: value('event-title'),
            date: value('event-date'),
            startTime: value('event-start'),
            endTime: value('event-end'),
            location: value('event-location'),
            description: value('event-description'),
            maxParticipants: value('event-max'),
            deadline: value('event-deadline'),
            opponent: match ? value('event-opponent') : null,
            home: match ? (value('event-home') === '' ? null : value('event-home') === '1') : null,
            reminder: kindSelect.value === 'event' && document.getElementById('event-reminder').checked,
        };
        try {
            if (idField.value) {
                // An unchanged deadline is not sent, so that it follows a moved date or time.
                if (body.deadline === document.getElementById('event-deadline').dataset.initial) {
                    delete body.deadline;
                }
                await api.updateEvent(idField.value, body, document.getElementById('event-scope').value);
                ctx.showToast('Termin gespeichert.');
            } else {
                const create = group ? api.createGroupEvent : api.createEvent;
                await create(teamId, {
                    ...body,
                    kind: kindSelect.value,
                    repeat: match ? 'keine' : repeatSelect.value,
                    repeatUntil: !match && repeatSelect.value !== 'keine' ? value('event-repeat-until') : null,
                });
                ctx.showToast('Termin erstellt.');
            }
            resetForm();
            await refresh();
        } catch (error) {
            showError(error, 'event-form-error', ctx, 'Speichern fehlgeschlagen');
        }
    });

    resetForm();
    await refresh();
}

/**
 * Returns the select for the kind of an event.
 *
 * @returns {HTMLSelectElement} The select.
 */
function findKindSelect() {
    return document.getElementById('event-kind');
}

/**
 * Shows an inline confirmation after an element and runs an action on «yes».
 *
 * @param {HTMLElement} anchor Element after which the confirmation appears.
 * @param {string} message Message.
 * @param {Array<{label: string, danger?: boolean, run: () => Promise<void>}>} choices Buttons that run an action.
 */
function confirmInline(anchor, message, choices) {
    document.querySelectorAll('.confirm[data-inline]').forEach((element) => element.remove());
    const box = document.createElement('div');
    box.className = 'confirm';
    box.dataset.inline = '1';
    const text = document.createElement('p');
    text.textContent = message;
    box.append(text);
    choices.forEach((choice) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = choice.danger === false || choice.danger === undefined ? 'button' : 'button button--danger';
        button.textContent = choice.label;
        button.addEventListener('click', async () => {
            box.remove();
            await choice.run();
        });
        box.append(button, ' ');
    });
    const no = document.createElement('button');
    no.type = 'button';
    no.className = 'button';
    no.textContent = 'Abbrechen';
    no.addEventListener('click', () => box.remove());
    box.append(no);
    anchor.insertAdjacentElement('afterend', box);
}
