/**
 * «Meine Termine»: the coming trainings and matches of the teams a person plays in or coaches, with
 * the buttons to register and to cancel (with a reason), and the cancellation for a period.
 * Guardians switch between their own events and those of their minor children. The calendar also shows the helper
 * assignments the shown person signed up for.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/** Reasons of a cancellation (the values the API accepts). */
export const REASONS = [
    { value: 'sick', label: 'Krank' },
    { value: 'injured', label: 'Verletzt' },
    { value: 'school_work', label: 'Schule/Arbeit' },
    { value: 'vacation', label: 'Ferien' },
    { value: 'other', label: 'Anderes' },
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
 * Tells whether the person plays in or coaches a team of the current season.
 *
 * @returns {Promise<boolean>} True for a team member; also when it cannot be read, so that nothing is hidden by mistake.
 */
async function belongsToATeam() {
    try {
        const { memberships } = await api.myMemberships();
        return memberships.some((membership) => membership.groupType === 'TEAM');
    } catch (error) {
        return true;
    }
}

/**
 * Formats the start and end of an assignment for the display.
 *
 * @param {{startAt: string, endAt: string}} assignment The assignment.
 * @returns {string} E.g. `14.03.2027 18:00–20:00`.
 */
function assignmentTime(assignment) {
    return `${assignment.startAt.slice(8, 10)}.${assignment.startAt.slice(5, 7)}.${assignment.startAt.slice(0, 4)} `
        + `${assignment.startAt.slice(11)}–${assignment.endAt.slice(11)}`;
}

/**
 * Describes an event in a few words.
 *
 * @param {object} event The event.
 * @returns {string} The text (not escaped).
 */
function eventName(event) {
    return event.kind === 'match'
        ? `Match ${event.home ? 'zuhause' : 'auswärts'} gegen ${event.opponent ?? ''}`
        : (event.title || (event.kind === 'event' ? 'Anlass' : 'Training'));
}

/**
 * Describes the own answer in words.
 *
 * @param {Context} ctx Application helpers.
 * @param {object} event The event.
 * @returns {string} The HTML.
 */
function statusText(ctx, event) {
    if (event.status === 'cancelled') {
        return '<span class="badge badge--minor">abgesagt</span>';
    }
    if (event.myStatus === 'attending') {
        return '<span class="badge">angemeldet</span>';
    }
    if (event.myStatus === 'absent') {
        const reason = event.myAnswer?.reasonLabel ? ` (${ctx.escapeHtml(event.myAnswer.reasonLabel)})` : '';
        const late = event.myAnswer?.shortNotice ? ' <span class="badge badge--minor">kurzfristig</span>' : '';
        return `<span class="badge badge--minor">abgemeldet</span>${reason}${late}`;
    }
    return 'offen';
}

/**
 * Shows how many players are registered (thumbs up), have not answered (question mark) and
 * cancelled (thumbs down).
 *
 * @param {object} event The event.
 * @returns {string} The HTML.
 */
function countsText(event) {
    const item = (count, symbol, label) =>
        `<span title="${label}" aria-label="${count} ${label}">${count}\u202f${symbol}</span>`;
    return [
        item(event.registeredCount, '\u{1F44D}', 'angemeldet'),
        item(event.openCount, '\u2753', 'offen'),
        item(event.cancelledCount, '\u{1F44E}', 'abgemeldet'),
        event.coachCount > 0
            ? `<span title="Coaches angemeldet">· ${event.coachRegisteredCount} ${event.coachRegisteredCount === 1 ? 'Coach' : 'Coaches'}</span>`
            : '',
    ].join(' ');
}

/**
 * Renders one event as a compact line with its buttons.
 *
 * @param {Context} ctx Application helpers.
 * @param {object} event The event.
 * @param {boolean} participants Whether the button «Teilnehmer» leads to the event in the dates of the team.
 * @returns {string} The HTML.
 */
function row(ctx, event, participants) {
    // The button that matches the own answer is highlighted; with no answer («offen») none is.
    const yesClass = event.myStatus === 'attending' ? ' button--primary' : '';
    const noClass = event.myStatus === 'absent' ? ' button--danger' : '';
    const buttons = !event.canRespond ? '' : `
        ${event.canRegister ? `<button type="button" class="button button--small${yesClass}" data-yes="${event.id}"
            aria-pressed="${event.myStatus === 'attending'}">Dabei</button>` : ''}
        <button type="button" class="button button--small${noClass}" data-no="${event.id}"
            aria-pressed="${event.myStatus === 'absent'}">Nicht dabei</button>`;
    const late = event.canRespond && !event.canRegister
        ? '<span class="hint">Anmeldeschluss vorbei: nur noch Abmeldung (kurzfristig)</span>'
        : '';

    // On the dashboard the list mixes the dates of the person and of its children.
    const subject = event.subjectId === undefined ? '' : ` data-subject="${ctx.escapeHtml(event.subjectId)}"`;
    const whose = event.subjectLabel ? `<span class="badge">${ctx.escapeHtml(event.subjectLabel)}</span> ` : '';

    return `<li class="event-list__item" data-event="${event.id}"${subject}>
        <div class="event-list__line">
            <span class="event-list__when">${ctx.formatDate(event.date)}, ${ctx.escapeHtml(event.startTime)}–${ctx.escapeHtml(event.endTime)}</span>
            <span class="event-list__what">${whose}${event.kind === 'event' ? '<span class="badge badge--minor">Anlass</span> ' : ''}${ctx.escapeHtml(eventName(event))}
                <span class="hint">${ctx.escapeHtml(event.location ?? '')}, ${ctx.escapeHtml(event.teamName ?? '')}</span></span>
            <span>${statusText(ctx, event)}</span>
            <span class="event-list__counts">${countsText(event)}</span>
            <span class="actions">${buttons}
                ${participants ? `<a class="button button--small" href="#/teams/${ctx.escapeHtml(event.teamId)}/events/${ctx.escapeHtml(event.id)}">Teilnehmer</a>` : ''}</span>
        </div>
        ${late}
        <div data-form></div>
    </li>`;
}

/**
 * Shows the form for the reason of a cancellation inside an event.
 *
 * @param {Context} ctx Application helpers.
 * @param {Element} item The line of the event.
 * @param {string} eventId Id of the event.
 * @param {AnswerOptions} options Who answers and what happens afterwards.
 */
function openCancelForm(ctx, item, eventId, options) {
    const holder = item.querySelector('[data-form]');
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
                status: 'absent',
                reason: form.elements.reason.value,
                comment: form.elements.comment.value,
                ...forChild(options.subject),
            });
            ctx.showToast(options.confirmation('abgemeldet', options.subject));
            await options.onAnswered();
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

/**
 * Returns the query or body parameter that names a child.
 *
 * @param {string} id Id of the child, or empty.
 * @returns {{childId?: string}} The parameter.
 */
function forChild(id) {
    return id === '' ? {} : { childId: id };
}

/**
 * @typedef {object} AnswerOptions
 * @property {string} subject Id of the child the answers are for, or empty for the own ones.
 * @property {string} messageId Id of the element for errors.
 * @property {(what: string, subject: string) => string} confirmation Text shown after «angemeldet» or «abgemeldet».
 * @property {() => Promise<void>} onAnswered Reloads what shows the answers.
 * @property {(event: object) => boolean} [showsParticipants] Whether an event gets the button «Teilnehmer» (for its coach).
 */

/**
 * Puts a list of events into an element and wires the buttons «Dabei» and «Nicht dabei».
 *
 * @param {Context} ctx Application helpers.
 * @param {HTMLElement} container The element.
 * @param {Array<object>} list The events.
 * @param {string} empty Text for an empty list.
 * @param {AnswerOptions} options Who answers and what happens afterwards.
 */
export function renderEventList(ctx, container, list, empty, options) {
    container.innerHTML = list.length === 0
        ? `<p class="hint">${empty}</p>`
        : `<ul class="event-list">${list.map((event) => row(ctx, event, options.showsParticipants?.(event) === true)).join('')}</ul>`;
    // An entry may name its own subject; otherwise all answers are for the one of the list.
    const answersFor = (button) => {
        const item = button.closest('[data-event]');

        return { item, answer: { ...options, subject: item.dataset.subject ?? options.subject } };
    };
    container.querySelectorAll('[data-yes]').forEach((button) => button.addEventListener('click', async () => {
        const { answer } = answersFor(button);
        try {
            await api.respondToEvent(button.dataset.yes, { status: 'attending', ...forChild(answer.subject) });
            ctx.showToast(answer.confirmation('angemeldet', answer.subject));
            await answer.onAnswered();
        } catch (error) {
            ctx.setMessage(answer.messageId, error instanceof ApiError ? error.message : 'Anmelden fehlgeschlagen');
        }
    }));
    container.querySelectorAll('[data-no]').forEach((button) => button.addEventListener('click', () => {
        const { item, answer } = answersFor(button);
        openCancelForm(ctx, item, button.dataset.no, answer);
    }));
}

/**
 * Summarises the open helper assignments per event.
 *
 * @param {Context} ctx Application helpers.
 * @param {Array<object>} events Events as `api.availableHelperAssignments` returns them.
 * @param {string} listId Id of the list.
 * @param {string} emptyId Id of the text shown when nothing is open.
 */
export function renderOpenAssignments(ctx, events, listId, emptyId) {
    const open = events
        .map((event) => ({
            event,
            assignments: event.shifts.flatMap((shift) => shift.assignments).filter((assignment) => assignment.state === 'open'),
        }))
        .filter((entry) => entry.assignments.length > 0);
    document.getElementById(emptyId).hidden = open.length > 0;
    document.getElementById(listId).innerHTML = open.map(({ event, assignments }) => `<li>
        <strong>${ctx.escapeHtml(event.label)}</strong> (${ctx.escapeHtml(ctx.formatDate(event.date))}):
        ${assignments.length} offen, z. B. ${ctx.escapeHtml([...new Set(assignments.map((assignment) => assignment.label))].slice(0, 3).join(', '))}
    </li>`).join('');
}

/**
 * Shows the helper assignments: the ones the person signed up for, and the open ones of the coming events.
 *
 * @param {Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
async function renderHelperAssignments(ctx) {
    try {
        const [mine, events] = await Promise.all([
            api.myHelperAssignments(),
            api.availableHelperAssignments({ onlyOpen: true, includeConflicts: true }),
        ]);
        document.getElementById('my-helper-table').hidden = mine.length === 0;
        document.getElementById('my-helper-empty').hidden = mine.length > 0;
        document.getElementById('my-helper-rows').innerHTML = mine.map((assignment) => `<tr>
            <td data-label="Wann">${ctx.escapeHtml(assignmentTime(assignment))}</td>
            <td data-label="Einsatz">${ctx.escapeHtml(assignment.label)}</td>
            <td data-label="Anlass">${ctx.escapeHtml(assignment.eventLabel)}</td>
            <td data-label="Gutschrift">${ctx.escapeHtml(assignment.creditedName ?? '–')}</td>
        </tr>`).join('');

        renderOpenAssignments(ctx, events, 'open-helper-list', 'open-helper-empty');
    } catch (error) {
        ctx.setMessage('my-helper-error', error instanceof ApiError ? error.message : 'Die Helfereinsätze konnten nicht geladen werden');
    }
}

/**
 * Shows the own events.
 *
 * @param {Context} ctx Application helpers.
 * @param {string|null} focusId Id of one event to show on top (the link in the calendar subscription), or null.
 * @returns {Promise<void>}
 */
export async function renderMyEvents(ctx, focusId = null) {
    await ctx.showView('my-events');
    await renderHelperAssignments(ctx);
    const [ownTeam, children, ownAssignments] = await Promise.all([
        belongsToATeam(),
        api.myChildren().catch(() => []),
        api.myCalendarAssignments().catch(() => []),
    ]);
    if (!ownTeam && children.length === 0 && ownAssignments.length === 0) {
        // Without a team, a child and an assignment (e.g. a new helper) there is nothing for the calendar.
        document.getElementById('team-events-card').hidden = true;
        document.getElementById('absence-card').hidden = true;
        return;
    }
    document.getElementById('absence-reason').innerHTML = reasonOptions(ctx);

    /** Id of the child whose events are shown; empty for the own events. A guardian without a team starts with a child. */
    let childId = ownTeam || children.length === 0 ? '' : children[0].id;
    const personSelect = document.getElementById('events-person');
    personSelect.innerHTML = [{ id: '', displayName: 'Mir selbst' }, ...children].map((person) =>
        `<option value="${ctx.escapeHtml(person.id)}">${ctx.escapeHtml(person.displayName)}</option>`).join('');
    personSelect.value = childId;
    document.getElementById('person-switch').hidden = children.length === 0;
    // The cancellation for a period applies to the person shown; without a team there is nothing to cancel oneself.
    const showAbsence = () => {
        document.getElementById('absence-card').hidden = childId === '' && !ownTeam;
        const child = children.find((item) => item.id === childId);
        document.getElementById('absence-subject').textContent = child ? `${child.displayName} wird` : 'Du wirst';
    };
    showAbsence();

    /**
     * Returns the text of the confirmation after an answer.
     *
     * @param {string} id Id of the child, or empty.
     * @param {string} what «angemeldet» or «abgemeldet».
     * @returns {string} The text.
     */
    const confirmation = (id, what) => (id === ''
        ? `Du bist ${what}.`
        : `${children.find((child) => child.id === id).displayName} ist ${what}.`);

    /**
     * Puts events into an element; the answers are for the person shown unless another subject is named.
     *
     * @param {HTMLElement} container The element.
     * @param {Array<object>} list The events.
     * @param {string} empty Text for an empty list.
     * @param {string} [subject] Id of the child the answers are for, or empty for the own ones.
     */
    const renderList = (container, list, empty, subject = childId) => renderEventList(ctx, container, list, empty, {
        subject,
        messageId: 'my-events-error',
        confirmation: (what) => confirmation(subject, what),
        onAnswered: () => refresh(),
    });

    /** Number of weeks the calendar shows. */
    const WEEKS = 4;
    /** Page sizes of the list of the next events. */
    const LIST_SIZES = [5, 10, 25];
    const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    const listPager = new Pager(document.getElementById('my-events'), () => renderNext(), 'Termine', LIST_SIZES);
    /** @type {Array<object>} The upcoming events of the list. */
    let next = [];

    /** @type {Array<object>} Events of the four weeks that the calendar shows. */
    let events = [];
    /** @type {Array<object>} Helper assignments of the four weeks that the calendar shows. */
    let assignments = [];
    /** @type {number} How many pages of four weeks the calendar is moved from the current week. */
    let page = 0;
    /** @type {string|null} Day (`YYYY-MM-DD`) whose events are shown below the calendar. */
    let selectedDay = null;

    /**
     * Formats a date as `YYYY-MM-DD` in local time.
     *
     * @param {Date} date The date.
     * @returns {string} The text.
     */
    function isoDay(date) {
        const pad = (value) => String(value).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    }

    /**
     * Returns the first day of the calendar: the Monday of the current week, moved by whole pages of four weeks.
     *
     * @returns {Date} The day.
     */
    function firstDay() {
        const today = new Date();
        const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
        start.setDate(start.getDate() - ((start.getDay() + 6) % 7) + page * WEEKS * 7);
        return start;
    }

    /**
     * Returns the class that colours a day: «offen» wins over «angemeldet», which wins over «abgemeldet».
     * Cancelled events and unanswered events that can no longer be answered (already started) do not count.
     *
     * @param {Array<object>} dayEvents The events of the day.
     * @returns {string} Suffix of the class `cal__day--…`.
     */
    function dayState(dayEvents) {
        const active = dayEvents.filter((event) => event.status !== 'cancelled'
            && !(event.myStatus === 'open' && !event.canRespond));
        if (active.length === 0) {
            return 'none';
        }
        if (active.some((event) => event.myStatus === 'open')) {
            return 'open';
        }
        return active.some((event) => event.myStatus === 'attending') ? 'registered' : 'cancelled';
    }

    /**
     * Renders the calendar of the next four weeks.
     */
    function renderCalendar() {
        const byDay = new Map();
        events.forEach((event) => {
            byDay.set(event.date, [...(byDay.get(event.date) ?? []), event]);
        });
        const start = firstDay();
        const today = isoDay(new Date());
        const labels = {
            none: 'kein Training oder Match', open: 'offen', registered: 'angemeldet', cancelled: 'abgemeldet',
        };
        let html = WEEKDAYS.map((name) => `<div class="cal__head">${name}</div>`).join('');
        for (let offset = 0; offset < WEEKS * 7; offset += 1) {
            const date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + offset);
            const key = isoDay(date);
            const dayEvents = byDay.get(key) ?? [];
            const dayAssignments = assignments.filter((assignment) => assignment.date === key);
            const state = dayState(dayEvents);
            const classes = ['cal__day', `cal__day--${state}`];
            if (dayAssignments.length > 0) {
                classes.push('cal__day--helper');
            }
            if (key < today) {
                classes.push('cal__day--past');
            }
            if (key === today) {
                classes.push('cal__day--today');
            }
            if (key === selectedDay) {
                classes.push('cal__day--selected');
            }
            const notes = [dayEvents.length > 0 || dayAssignments.length === 0 ? labels[state] : null,
                dayAssignments.length > 0 ? 'Helfereinsatz' : null].filter(Boolean);
            const label = `${ctx.formatDate(key)}: ${notes.join(', ')}`;
            const number = date.getDate() === 1 || offset === 0 ? `${date.getDate()}.${date.getMonth() + 1}.` : String(date.getDate());
            const items = dayEvents.map((event) =>
                `<span class="cal__item">${ctx.escapeHtml(event.startTime)} ${{ match: 'Match', event: 'Anlass' }[event.kind] ?? 'Training'}</span>`).join('')
                + dayAssignments.map((assignment) => `<span class="cal__item">${ctx.escapeHtml(assignment.startTime)} Helfer</span>`).join('');
            html += dayEvents.length === 0 && dayAssignments.length === 0
                ? `<div class="${classes.join(' ')}" title="${ctx.escapeHtml(label)}"><span class="cal__num">${number}</span></div>`
                : `<button type="button" class="${classes.join(' ')}" data-day="${key}" title="${ctx.escapeHtml(label)}"
                    aria-label="${ctx.escapeHtml(label)}"><span class="cal__num">${number}</span>${items}</button>`;
        }
        const last = new Date(start.getFullYear(), start.getMonth(), start.getDate() + WEEKS * 7 - 1);
        document.getElementById('cal-range').textContent = `${ctx.formatDate(isoDay(start))} – ${ctx.formatDate(isoDay(last))}`;
        document.getElementById('cal-today').disabled = page === 0;
        const calendar = document.getElementById('my-calendar');
        calendar.innerHTML = html;
        calendar.querySelectorAll('[data-day]').forEach((button) => button.addEventListener('click', () => {
            selectedDay = selectedDay === button.dataset.day ? null : button.dataset.day;
            renderCalendar();
            renderDayDetail();
        }));
    }

    /**
     * Shows the events of the selected day below the calendar.
     */
    function renderDayDetail() {
        const container = document.getElementById('day-detail');
        if (selectedDay === null) {
            container.innerHTML = '';
            return;
        }
        const dayEvents = events.filter((event) => event.date === selectedDay);
        const dayAssignments = assignments.filter((assignment) => assignment.date === selectedDay);
        container.innerHTML = `<h3>${ctx.formatDate(selectedDay)}</h3><div data-list></div>
            <ul class="event-list">${dayAssignments.map((assignment) => `<li class="event-list__item">
                <div class="event-list__line">
                    <span class="event-list__when">${ctx.escapeHtml(assignment.startTime)}–${ctx.escapeHtml(assignment.endTime)}</span>
                    <span class="event-list__what"><span class="badge badge--minor">Helfereinsatz</span> ${ctx.escapeHtml(assignment.label)}
                        <span class="hint">${ctx.escapeHtml([assignment.eventLabel, assignment.location].filter(Boolean).join(', '))}</span></span>
                </div>
            </li>`).join('')}</ul>`;
        if (dayEvents.length > 0) {
            renderList(container.querySelector('[data-list]'), dayEvents, '');
        }
    }

    /**
     * Shows the single event of the link («Dein Termin») with its buttons, or why it cannot be shown.
     *
     * @returns {Promise<void>}
     */
    async function renderFocus() {
        if (focusId === null) {
            return;
        }
        document.getElementById('focus-card').hidden = false;
        ctx.setMessage('focus-error', null);
        // The link of a calendar may belong to the own event or to the one of a child: try the own first.
        let failure = null;
        for (const subject of ['', ...children.map((child) => child.id)]) {
            try {
                const event = await api.myEvent(focusId, forChild(subject));
                const child = children.find((item) => item.id === subject);
                document.getElementById('focus-title').textContent = child ? `Termin von ${child.displayName}` : 'Dein Termin';
                renderList(document.getElementById('focus-event'), [event], '', subject);
                return;
            } catch (error) {
                failure = error;
                if (!(error instanceof ApiError && error.status === 403)) {
                    break;
                }
            }
        }
        document.getElementById('focus-event').innerHTML = '';
        ctx.setMessage('focus-error', failure instanceof ApiError && failure.status === 404
            ? 'Dieser Termin existiert nicht (mehr).'
            : (failure instanceof ApiError && failure.status === 403
                ? 'Dieser Termin ist nicht für dich bestimmt.'
                : 'Der Termin konnte nicht geladen werden'));
    }

    /**
     * Loads and shows the current and coming absences of the person shown, each with a button to delete it.
     *
     * @returns {Promise<void>}
     */
    async function refreshAbsences() {
        const subject = childId;
        const list = document.getElementById('absence-list');
        const items = document.getElementById('absence-items');
        ctx.setMessage('absence-list-error', null);
        let absences;
        try {
            absences = await api.myAbsences(forChild(subject));
        } catch (error) {
            list.hidden = false;
            items.innerHTML = '';
            ctx.setMessage('absence-list-error', error instanceof ApiError ? error.message : 'Abwesenheiten konnten nicht geladen werden');
            return;
        }
        const period = (absence) => `${ctx.formatDate(absence.from)}–${ctx.formatDate(absence.to)}`;
        list.hidden = absences.length === 0;
        items.innerHTML = absences.map((absence) => `<li class="event-list__item" data-absence="${absence.id}">
            <div class="event-list__line">
                <span class="event-list__when">${period(absence)}</span>
                <span class="event-list__what">${ctx.escapeHtml([absence.reasonLabel, absence.comment].filter(Boolean).join(': '))}</span>
                <span class="actions"><button type="button" class="button button--small button--danger" data-delete-absence="${absence.id}">Löschen</button></span>
            </div>
        </li>`).join('');
        items.querySelectorAll('[data-delete-absence]').forEach((button) => button.addEventListener('click', () => {
            items.querySelectorAll('.confirm').forEach((element) => element.remove());
            const absence = absences.find((item) => item.id === button.dataset.deleteAbsence);
            const box = document.createElement('div');
            box.className = 'confirm';
            box.innerHTML = `<p>Abwesenheit ${period(absence)} wirklich löschen? Die dadurch abgemeldeten kommenden Termine sind danach wieder «offen».</p>
                <button type="button" class="button button--danger" data-yes>Ja, löschen</button>
                <button type="button" class="button" data-no>Abbrechen</button>`;
            button.closest('li').append(box);
            box.querySelector('[data-no]').addEventListener('click', () => box.remove());
            box.querySelector('[data-yes]').addEventListener('click', async () => {
                box.remove();
                try {
                    await api.deleteAbsence(absence.id, forChild(subject));
                    ctx.showToast('Abwesenheit gelöscht.');
                    await refresh();
                } catch (error) {
                    ctx.setMessage('absence-list-error', error instanceof ApiError ? error.message : 'Löschen fehlgeschlagen');
                }
            });
        }));
    }

    /**
     * Loads the events and renders the calendar, the day and the compact list.
     *
     * @returns {Promise<void>}
     */
    async function refresh() {
        ctx.setMessage('my-events-error', null);
        const start = firstDay();
        const end = new Date(start.getFullYear(), start.getMonth(), start.getDate() + WEEKS * 7 - 1);
        const today = isoDay(new Date());
        let upcoming;
        try {
            // The calendar page and the list of the next events are independent: the list always starts today.
            [events, upcoming, assignments] = await Promise.all([
                api.myEvents({ from: isoDay(start), to: isoDay(end), ...forChild(childId) }),
                api.myEvents({ from: today, ...forChild(childId) }),
                api.myCalendarAssignments({ from: isoDay(start), to: isoDay(end), ...forChild(childId) }),
            ]);
        } catch (error) {
            document.getElementById('my-events').innerHTML = '';
            ctx.setMessage('my-events-error', error instanceof ApiError ? error.message : 'Termine konnten nicht geladen werden');
            return;
        }
        renderCalendar();
        renderDayDetail();
        await refreshAbsences();
        await renderFocus();
        next = upcoming.filter((event) => event.date >= today && event.status !== 'cancelled');
        renderNext();
    }

    /**
     * Shows the current page of the upcoming events.
     */
    function renderNext() {
        renderList(
            document.getElementById('my-events'),
            listPager.slice(next),
            childId === ''
                ? 'Keine kommenden Termine. Du siehst die Termine der Teams, in denen du spielst.'
                : 'Keine kommenden Termine.',
        );
    }

    /**
     * Moves the calendar by whole pages of four weeks.
     *
     * @param {number} pages Number of pages (negative: back); 0 returns to the current week.
     * @returns {Promise<void>}
     */
    async function movePage(pages) {
        page = pages === 0 ? 0 : page + pages;
        selectedDay = null;
        await refresh();
    }
    personSelect.addEventListener('change', async () => {
        childId = personSelect.value;
        selectedDay = null;
        // What was typed for one person must not be sent for another one.
        document.getElementById('absence-form').reset();
        ctx.setMessage('absence-error', null);
        listPager.reset();
        showAbsence();
        await refresh();
    });
    document.getElementById('cal-prev').addEventListener('click', () => void movePage(-1));
    document.getElementById('cal-next').addEventListener('click', () => void movePage(1));
    document.getElementById('cal-today').addEventListener('click', () => void movePage(0));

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
                ...forChild(childId),
            });
            absenceForm.reset();
            absenceForm.querySelectorAll('[data-error-for]').forEach((element) => { element.textContent = ''; });
            const child = children.find((item) => item.id === childId);
            ctx.showToast(`${child ? `${child.displayName} ist abgemeldet` : 'Abgemeldet'} für ${result.cancelled} Termin(e).`);
            await refresh();
        } catch (error) {
            showError(error, absenceForm, 'absence-error', ctx);
        }
    });

    await refresh();
}
