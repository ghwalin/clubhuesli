/**
 * Helper assignments (Helfereinsätze): the assignment types (Einsatzarten) that the helper coordinator and the admin
 * maintain as templates.
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/**
 * Formats the start offset of an assignment type.
 *
 * @param {number} minutes Minutes against the start of the shift.
 * @returns {string} Readable text, e.g. «60 Min. vor Schichtbeginn».
 */
function formatOffset(minutes) {
    if (minutes === 0) {
        return 'mit Schichtbeginn';
    }
    return `${Math.abs(minutes)} Min. ${minutes < 0 ? 'vor' : 'nach'} Schichtbeginn`;
}

/**
 * Shows the errors of the API at the fields of the form.
 *
 * @param {unknown} error The error.
 * @param {{setMessage: Function}} ctx Application helpers.
 * @param {string} fallback Message for unexpected errors.
 */
function showFormErrors(error, ctx, fallback) {
    document.querySelectorAll('[data-error-for]').forEach((element) => {
        element.textContent = '';
    });
    if (!(error instanceof ApiError)) {
        ctx.setMessage('assignment-type-error', fallback);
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
    ctx.setMessage('assignment-type-error', shown ? null : error.message);
}

/**
 * Shows the errors of the API at the fields of the form of the event types.
 *
 * @param {unknown} error The error.
 * @param {{setMessage: Function}} ctx Application helpers.
 * @param {string} fallback Message for unexpected errors.
 */
function showEventTypeErrors(error, ctx, fallback) {
    document.querySelectorAll('[data-error-for]').forEach((element) => {
        element.textContent = '';
    });
    if (!(error instanceof ApiError)) {
        ctx.setMessage('event-type-error', fallback);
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
    ctx.setMessage('event-type-error', shown ? null : error.message);
}

/**
 * Renders the view of the assignment types: list, form, activating and deleting.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderAssignmentTypes(ctx) {
    await ctx.showView('helper-assignment-types');

    const form = document.getElementById('assignment-type-form');
    const idField = document.getElementById('assignment-type-id');
    const cancel = document.getElementById('assignment-type-cancel');
    const onlyActive = document.getElementById('assignment-type-only-active');
    let groups = [];
    let types = [];

    /**
     * Draws the group check boxes; inactive groups are only offered when the type already has them.
     *
     * @param {Array<string>} selected Ids of the selected groups.
     */
    const renderGroups = (selected = []) => {
        const host = document.getElementById('assignment-type-groups');
        const offered = groups.filter((group) => group.status === 'ACTIVE' || selected.includes(group.id));
        host.innerHTML = offered.length === 0
            ? '<p class="hint">Es gibt noch keine Gruppen.</p>'
            : offered.map((group) => `<label class="choice">
                    <input type="checkbox" name="groupIds" value="${group.id}" ${selected.includes(group.id) ? 'checked' : ''}>
                    <span>${ctx.escapeHtml(group.name)}${group.status === 'ACTIVE' ? '' : ' (inaktiv)'}</span>
                </label>`).join('');
    };

    /** Resets the form to «new assignment type». */
    const resetForm = () => {
        form.reset();
        idField.value = '';
        document.getElementById('assignment-type-form-title').textContent = 'Neue Einsatzart';
        cancel.hidden = true;
        renderGroups([]);
        document.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
    };

    /**
     * Fills the form with an assignment type.
     *
     * @param {object} type The type from the API.
     */
    const edit = (type) => {
        idField.value = type.id;
        document.getElementById('assignment-type-label').value = type.label;
        document.getElementById('assignment-type-offset').value = type.startOffsetMinutes;
        document.getElementById('assignment-type-duration').value = type.durationHours;
        document.getElementById('assignment-type-age').value = type.minimumAge ?? '';
        document.getElementById('assignment-type-url').value = type.infoUrl ?? '';
        document.getElementById('assignment-type-status').value = type.status;
        document.getElementById('assignment-type-description').value = type.description ?? '';
        document.getElementById('assignment-type-form-title').textContent = `${type.label} bearbeiten`;
        cancel.hidden = false;
        renderGroups(type.groupIds);
        form.scrollIntoView({ behavior: 'smooth' });
    };

    /**
     * Loads and draws the list.
     *
     * @returns {Promise<void>}
     */
    const refresh = async () => {
        ctx.setMessage('assignment-type-error', null);
        const rows = document.getElementById('assignment-type-rows');
        try {
            types = await api.assignmentTypes(onlyActive.checked);
            rows.innerHTML = types.length === 0
                ? '<tr><td colspan="7" class="hint">Noch keine Einsatzart erfasst.</td></tr>'
                : types.map((type) => `<tr data-id="${type.id}">
                        <td>${ctx.escapeHtml(type.label)}</td>
                        <td>${formatOffset(type.startOffsetMinutes)}</td>
                        <td>${String(type.durationHours).replace('.', ',')} Std.</td>
                        <td>${type.minimumAge === null ? '–' : `${type.minimumAge} Jahre`}</td>
                        <td>${type.groups.length === 0 ? 'alle' : ctx.escapeHtml(type.groups.map((group) => group.name).join(' oder '))}</td>
                        <td>${type.status === 'active' ? 'aktiv' : '<span class="badge badge--minor">inaktiv</span>'}</td>
                        <td class="table__actions">
                            <button type="button" class="button button--small" data-edit="${type.id}">Bearbeiten</button>
                            <button type="button" class="button button--small" data-toggle="${type.id}">${type.status === 'active' ? 'Deaktivieren' : 'Aktivieren'}</button>
                            <button type="button" class="button button--small button--danger" data-delete="${type.id}">Löschen</button>
                        </td>
                    </tr>`).join('');

            const find = (id) => types.find((type) => type.id === id);
            rows.querySelectorAll('[data-edit]').forEach((button) => button.addEventListener('click', () => edit(find(button.dataset.edit))));
            rows.querySelectorAll('[data-toggle]').forEach((button) => button.addEventListener('click', async () => {
                const type = find(button.dataset.toggle);
                try {
                    await api.updateAssignmentType(type.id, { ...type, status: type.status === 'active' ? 'inactive' : 'active' });
                    ctx.showToast(type.status === 'active' ? 'Einsatzart deaktiviert.' : 'Einsatzart aktiviert.');
                    await refresh();
                } catch (error) {
                    ctx.setMessage('assignment-type-error', error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen');
                }
            }));
            rows.querySelectorAll('[data-delete]').forEach((button) => button.addEventListener('click', async () => {
                const type = find(button.dataset.delete);
                if (!window.confirm(`Einsatzart «${type.label}» löschen?`)) {
                    return;
                }
                try {
                    await api.deleteAssignmentType(type.id);
                    ctx.showToast('Einsatzart gelöscht.');
                    if (idField.value === type.id) {
                        resetForm();
                    }
                    await refresh();
                } catch (error) {
                    ctx.setMessage('assignment-type-error', error instanceof ApiError ? error.message : 'Löschen fehlgeschlagen');
                }
            }));
        } catch (error) {
            rows.innerHTML = '';
            ctx.setMessage('assignment-type-error', error instanceof ApiError ? error.message : 'Einsatzarten konnten nicht geladen werden');
        }
    };

    cancel.addEventListener('click', resetForm);
    onlyActive.addEventListener('change', refresh);
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const number = (id) => {
            const value = document.getElementById(id).value.trim();
            return value === '' ? null : value;
        };
        const body = {
            label: document.getElementById('assignment-type-label').value,
            startOffsetMinutes: number('assignment-type-offset'),
            durationHours: number('assignment-type-duration'),
            minimumAge: number('assignment-type-age'),
            infoUrl: document.getElementById('assignment-type-url').value,
            status: document.getElementById('assignment-type-status').value,
            description: document.getElementById('assignment-type-description').value,
            groupIds: Array.from(form.querySelectorAll('input[name="groupIds"]:checked')).map((box) => box.value),
        };
        try {
            if (idField.value) {
                await api.updateAssignmentType(idField.value, body);
            } else {
                await api.createAssignmentType(body);
            }
            ctx.showToast('Einsatzart gespeichert.');
            resetForm();
            await refresh();
        } catch (error) {
            showFormErrors(error, ctx, 'Speichern fehlgeschlagen');
        }
    });

    try {
        groups = await api.groups();
    } catch (error) {
        ctx.setMessage('assignment-type-error', 'Gruppen konnten nicht geladen werden');
    }
    renderGroups([]);
    await refresh();
}

/**
 * Renders the view of the event types (Anlassarten): list, form with the positions, duplicating, activating, deleting.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderEventTypes(ctx) {
    await ctx.showView('helper-event-types');

    const form = document.getElementById('event-type-form');
    const idField = document.getElementById('event-type-id');
    const cancel = document.getElementById('event-type-cancel');
    const onlyActive = document.getElementById('event-type-only-active');
    const addType = document.getElementById('event-type-add-type');
    const addQuantity = document.getElementById('event-type-add-quantity');
    let assignmentTypes = [];
    let types = [];
    /** @type {Array<{assignmentTypeId: string, quantity: number|string}>} */
    let positions = [];

    /** Draws the positions of the form and the choice of the assignment types still available. */
    const renderPositions = () => {
        const host = document.getElementById('event-type-positions');
        const labelOf = (id) => assignmentTypes.find((type) => type.id === id);
        host.innerHTML = positions.length === 0
            ? '<p class="hint">Noch kein Einsatz zugeordnet.</p>'
            : '<div class="positions positions--head" aria-hidden="true"><span>Einsatzart</span><span>Anzahl</span><span></span></div>' + positions.map((position, index) => {
                const type = labelOf(position.assignmentTypeId);
                const inactive = type && type.status !== 'active' ? ' (inaktiv)' : '';
                return `<div class="positions" data-position="${index}">
                    <span>${ctx.escapeHtml(type ? type.label : 'Unbekannte Einsatzart')}${inactive}</span>
                    <input type="number" min="1" max="99" step="1" value="${position.quantity}" data-quantity="${index}" aria-label="Anzahl">
                    <button type="button" class="button button--small button--danger" data-remove="${index}">Entfernen</button>
                </div>`;
            }).join('');
        host.querySelectorAll('[data-quantity]').forEach((input) => input.addEventListener('input', () => {
            positions[Number(input.dataset.quantity)].quantity = input.value;
        }));
        host.querySelectorAll('[data-remove]').forEach((button) => button.addEventListener('click', () => {
            positions.splice(Number(button.dataset.remove), 1);
            renderPositions();
        }));
        const used = positions.map((position) => position.assignmentTypeId);
        const offered = assignmentTypes.filter((type) => type.status === 'active' && !used.includes(type.id));
        addType.innerHTML = offered.map((type) => `<option value="${type.id}">${ctx.escapeHtml(type.label)}</option>`).join('');
        addType.disabled = offered.length === 0;
    };

    /** Resets the form to «new event type». */
    const resetForm = () => {
        form.reset();
        idField.value = '';
        positions = [];
        addQuantity.value = '1';
        document.getElementById('event-type-form-title').textContent = 'Neue Anlassart';
        cancel.hidden = true;
        renderPositions();
        document.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
    };

    /**
     * Fills the form with an event type.
     *
     * @param {object} type The type from the API.
     */
    const edit = (type) => {
        idField.value = type.id;
        document.getElementById('event-type-label').value = type.label;
        document.getElementById('event-type-status').value = type.status;
        positions = type.positions.map((position) => ({ assignmentTypeId: position.assignmentTypeId, quantity: position.quantity }));
        document.getElementById('event-type-form-title').textContent = `${type.label} bearbeiten`;
        cancel.hidden = false;
        renderPositions();
        form.scrollIntoView({ behavior: 'smooth' });
    };

    /**
     * Loads and draws the list.
     *
     * @returns {Promise<void>}
     */
    const refresh = async () => {
        ctx.setMessage('event-type-error', null);
        const rows = document.getElementById('event-type-rows');
        try {
            types = await api.eventTypes(onlyActive.checked);
            rows.innerHTML = types.length === 0
                ? '<tr><td colspan="4" class="hint">Noch keine Anlassart erfasst.</td></tr>'
                : types.map((type) => `<tr data-id="${type.id}">
                        <td>${ctx.escapeHtml(type.label)}<br><span class="hint">${ctx.escapeHtml(
                            type.positions.map((position) => `${position.quantity}× ${position.label}`).join(', ')
                        )}</span></td>
                        <td>${type.totalQuantity}</td>
                        <td>${type.status === 'active' ? 'aktiv' : '<span class="badge badge--minor">inaktiv</span>'}</td>
                        <td class="table__actions">
                            <button type="button" class="button button--small" data-edit="${type.id}">Bearbeiten</button>
                            <button type="button" class="button button--small" data-duplicate="${type.id}">Duplizieren</button>
                            <button type="button" class="button button--small" data-toggle="${type.id}">${type.status === 'active' ? 'Deaktivieren' : 'Aktivieren'}</button>
                            <button type="button" class="button button--small button--danger" data-delete="${type.id}">Löschen</button>
                        </td>
                    </tr>`).join('');

            const find = (id) => types.find((type) => type.id === id);
            const fail = (error, fallback) => ctx.setMessage('event-type-error', error instanceof ApiError ? error.message : fallback);
            rows.querySelectorAll('[data-edit]').forEach((button) => button.addEventListener('click', () => edit(find(button.dataset.edit))));
            rows.querySelectorAll('[data-duplicate]').forEach((button) => button.addEventListener('click', async () => {
                try {
                    const copy = await api.duplicateEventType(button.dataset.duplicate);
                    ctx.showToast(`Kopie «${copy.label}» erstellt. Bitte umbenennen und anpassen.`);
                    await refresh();
                    edit(find(copy.id));
                } catch (error) {
                    fail(error, 'Duplizieren fehlgeschlagen');
                }
            }));
            rows.querySelectorAll('[data-toggle]').forEach((button) => button.addEventListener('click', async () => {
                const type = find(button.dataset.toggle);
                try {
                    await api.updateEventType(type.id, {
                        label: type.label,
                        positions: type.positions.map(({ assignmentTypeId, quantity }) => ({ assignmentTypeId, quantity })),
                        status: type.status === 'active' ? 'inactive' : 'active',
                    });
                    ctx.showToast(type.status === 'active' ? 'Anlassart deaktiviert.' : 'Anlassart aktiviert.');
                    await refresh();
                } catch (error) {
                    fail(error, 'Speichern fehlgeschlagen');
                }
            }));
            rows.querySelectorAll('[data-delete]').forEach((button) => button.addEventListener('click', async () => {
                const type = find(button.dataset.delete);
                if (!window.confirm(`Anlassart «${type.label}» löschen?`)) {
                    return;
                }
                try {
                    await api.deleteEventType(type.id);
                    ctx.showToast('Anlassart gelöscht.');
                    if (idField.value === type.id) {
                        resetForm();
                    }
                    await refresh();
                } catch (error) {
                    fail(error, 'Löschen fehlgeschlagen');
                }
            }));
        } catch (error) {
            rows.innerHTML = '';
            ctx.setMessage('event-type-error', error instanceof ApiError ? error.message : 'Anlassarten konnten nicht geladen werden');
        }
    };

    document.getElementById('event-type-add').addEventListener('click', () => {
        if (addType.value === '') {
            return;
        }
        positions.push({ assignmentTypeId: addType.value, quantity: addQuantity.value });
        addQuantity.value = '1';
        renderPositions();
    });
    cancel.addEventListener('click', resetForm);
    onlyActive.addEventListener('change', refresh);
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const body = {
            label: document.getElementById('event-type-label').value,
            status: document.getElementById('event-type-status').value,
            positions: positions.map((position) => ({ assignmentTypeId: position.assignmentTypeId, quantity: position.quantity })),
        };
        try {
            if (idField.value) {
                await api.updateEventType(idField.value, body);
            } else {
                await api.createEventType(body);
            }
            ctx.showToast('Anlassart gespeichert.');
            resetForm();
            await refresh();
        } catch (error) {
            showEventTypeErrors(error, ctx, 'Speichern fehlgeschlagen');
        }
    });

    try {
        assignmentTypes = await api.assignmentTypes();
    } catch (error) {
        ctx.setMessage('event-type-error', 'Einsatzarten konnten nicht geladen werden');
    }
    resetForm();
    await refresh();
}

/**
 * Splits the time range of an event evenly into shifts (proposal).
 *
 * @param {string} start Start `HH:MM`.
 * @param {string} end End `HH:MM`.
 * @param {number} count Number of shifts.
 * @returns {Array<{startTime: string, endTime: string}>} The proposed shifts.
 */
export function proposeShifts(start, end, count) {
    const toMinutes = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
    const format = (minutes) => `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
    const from = toMinutes(start);
    const length = toMinutes(end) - from;
    if (!start || !end || length <= 0 || count < 1) {
        return [];
    }
    return Array.from({ length: count }, (unused, index) => ({
        startTime: format(from + Math.round((length * index) / count / 5) * 5),
        endTime: format(index === count - 1 ? from + length : from + Math.round((length * (index + 1)) / count / 5) * 5),
    }));
}

/**
 * Renders the view of the helper events (Anlässe): list, form with shifts, and the assignments of the chosen event.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderHelperEvents(ctx) {
    await ctx.showView('helper-events');

    const form = document.getElementById('helper-event-form');
    const idField = document.getElementById('helper-event-id');
    const cancel = document.getElementById('helper-event-cancel');
    const onlyUpcoming = document.getElementById('helper-event-only-upcoming');
    const typeSelect = document.getElementById('helper-event-type');
    const countField = document.getElementById('helper-event-shift-count');
    const shiftsBox = document.getElementById('helper-event-shifts-box');
    const shiftsHost = document.getElementById('helper-event-shifts');
    const detail = document.getElementById('helper-event-detail');
    let eventTypes = [];
    let assignmentTypes = [];
    let events = [];
    let games = [];
    /** @type {Set<string>} Ids of the matches linked to the event in the form. */
    let selectedGames = new Set();
    /** @type {Array<{startTime: string, endTime: string}>} */
    let shifts = [];

    const fail = (error, fallback) => ctx.setMessage('helper-event-error', error instanceof ApiError ? error.message : fallback);
    const showFieldErrors = (error, fallback) => {
        document.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
        if (!(error instanceof ApiError)) {
            ctx.setMessage('helper-event-error', fallback);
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
        ctx.setMessage('helper-event-error', shown ? null : error.message);
    };
    const showWarnings = (result, message) => {
        ctx.showToast(result.warnings && result.warnings.length > 0 ? `${message} Hinweis: ${result.warnings.join(' / ')}` : message);
    };

    /** Draws the time fields of the shifts (only with more than one shift). */
    const renderShifts = () => {
        shiftsBox.hidden = shifts.length < 2;
        shiftsHost.innerHTML = shifts.length < 2 ? '' : shifts.map((shift, index) => `<div class="field-row">
                <span>Schicht ${index + 1}</span>
                <input type="time" value="${shift.startTime}" data-shift-start="${index}" aria-label="Start Schicht ${index + 1}">
                <input type="time" value="${shift.endTime}" data-shift-end="${index}" aria-label="Ende Schicht ${index + 1}">
            </div>`).join('');
        shiftsHost.querySelectorAll('[data-shift-start]').forEach((input) => input.addEventListener('input', () => {
            shifts[Number(input.dataset.shiftStart)].startTime = input.value;
        }));
        shiftsHost.querySelectorAll('[data-shift-end]').forEach((input) => input.addEventListener('input', () => {
            shifts[Number(input.dataset.shiftEnd)].endTime = input.value;
        }));
    };

    /** Proposes evenly distributed shift times for the entered number of shifts. */
    const propose = () => {
        const count = Math.max(1, Math.min(20, Number(countField.value) || 1));
        shifts = proposeShifts(
            document.getElementById('helper-event-start').value,
            document.getElementById('helper-event-end').value,
            count
        );
        if (shifts.length === 0) {
            shifts = Array.from({ length: count }, () => ({ startTime: '', endTime: '' }));
        }
        renderShifts();
    };

    /**
     * Draws the matches that can be linked, one per line; those of another event are disabled. The list is shown
     * only while an event is edited. One match is chosen; links the radio buttons cannot show (several matches,
     * a past match) stay until another choice is made.
     */
    const renderGames = () => {
        document.getElementById('helper-event-games-box').hidden = idField.value === '';
        const host = document.getElementById('helper-event-games');
        const single = selectedGames.size === 1 ? [...selectedGames][0] : null;
        const hidden = selectedGames.size > 1 || (single !== null && !games.some((game) => game.id === single));
        const option = (value, text, checked, disabled) => `<label class="choice">
            <input type="radio" name="helper-event-game" value="${value}" ${checked ? 'checked' : ''} ${disabled ? 'disabled' : ''}>
            <span>${text}</span></label>`;
        const keep = hidden ? `<p class="hint">Verknüpft: ${selectedGames.size === 1 ? 'ein Spiel, das nicht in der Liste steht' : `${selectedGames.size} Spiele`}.
            Eine Auswahl ersetzt die bisherige Verknüpfung.</p>` : '';
        host.innerHTML = keep + option('', 'Kein Spiel', selectedGames.size === 0, false) + games.map((game) => {
            const taken = game.linkedEventId !== null && game.linkedEventId !== idField.value;
            const text = `${game.date} ${game.startTime}, ${game.team}${game.opponent ? ` gegen ${game.opponent}` : ''}${game.location ? `, ${game.location}` : ''}`;
            return option(game.id, `${ctx.escapeHtml(text)}${taken ? ` (gehört zu «${ctx.escapeHtml(game.linkedEventLabel ?? '')}»)` : ''}`, game.id === single, taken);
        }).join('');
        host.querySelectorAll('input[type="radio"]').forEach((radio) => radio.addEventListener('change', () => {
            const first = selectedGames.size === 0;
            selectedGames = new Set(radio.value === '' ? [] : [radio.value]);
            const game = games.find((candidate) => candidate.id === radio.value);
            if (first && game) {
                document.getElementById('helper-event-date').value = game.date;
                document.getElementById('helper-event-start').value = game.startTime;
                if (game.endTime) {
                    document.getElementById('helper-event-end').value = game.endTime;
                }
                document.getElementById('helper-event-location').value = game.location ?? '';
            }
        }));
    };

    /** Resets the form to «new event». */
    const resetForm = () => {
        form.reset();
        idField.value = '';
        selectedGames = new Set();
        renderGames();
        shifts = [];
        renderShifts();
        typeSelect.disabled = false;
        document.getElementById('helper-event-type-hint').hidden = false;
        document.getElementById('helper-event-form-title').textContent = 'Neuer Anlass';
        cancel.hidden = true;
        detail.hidden = true;
        document.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
        const active = eventTypes.filter((type) => type.status === 'active');
        typeSelect.innerHTML = active.map((type) => `<option value="${type.id}">${ctx.escapeHtml(type.label)}</option>`).join('');
    };

    /**
     * Draws the shifts and assignments of an event with the means to change them.
     *
     * @param {object} event The event with shifts.
     */
    const renderDetail = (event) => {
        detail.hidden = false;
        document.getElementById('helper-event-detail-title').textContent = `Einsätze von ${event.label}`;
        const offered = assignmentTypes.filter((type) => type.status === 'active');
        const body = document.getElementById('helper-event-detail-body');
        const hints = (event.gameWarnings ?? []).length === 0 ? '' : `<div class="form-error" role="alert" id="helper-event-game-hints">
            ${event.gameWarnings.map((text) => `<p>${ctx.escapeHtml(text)}. Zeiten und Einsätze wurden nicht angepasst.</p>`).join('')}
            <button type="button" class="button button--small" id="helper-event-game-ack">Zur Kenntnis genommen</button></div>`;
        body.innerHTML = hints + event.shifts.map((shift) => `<h3>Schicht ${shift.number}: ${shift.startTime}–${shift.endTime}</h3>
            <table class="table table--aligned"><colgroup><col style="width:20%"><col style="width:22%"><col style="width:22%"><col style="width:10%"><col style="width:26%"></colgroup><tbody>${shift.assignments.map((assignment) => `<tr>
                <td>${ctx.escapeHtml(assignment.label)}</td>
                <td><input type="datetime-local" value="${assignment.startAt.replace(' ', 'T')}" data-start="${assignment.id}" aria-label="Start ${ctx.escapeHtml(assignment.label)}"></td>
                <td><input type="datetime-local" value="${assignment.endAt.replace(' ', 'T')}" data-end="${assignment.id}" aria-label="Ende ${ctx.escapeHtml(assignment.label)}"></td>
                <td>${assignment.helperId ? 'angemeldet' : 'offen'}</td>
                <td class="table__actions">
                    <button type="button" class="button button--small" data-save-times="${assignment.id}">Zeit speichern</button>
                    ${shift.assignments.some((other) => other.label === assignment.label && other.helperId)
                        ? '<span class="hint">Platzanzahl nur noch erhöhbar</span>'
                        : `<button type="button" class="button button--small button--danger" data-remove="${assignment.id}">Entfernen</button>`}
                </td></tr>`).join('') || '<tr><td class="hint">Keine Einsätze.</td></tr>'}</tbody></table>
            <div class="field-row">
                <select data-add-type="${shift.number}" aria-label="Einsatzart">${offered.map((type) => `<option value="${type.id}">${ctx.escapeHtml(type.label)}</option>`).join('')}</select>
                <button type="button" class="button" data-add="${shift.number}">Einsatz hinzufügen</button>
            </div>`).join('');

        const apply = async (action, message) => {
            try {
                const updated = await action();
                ctx.showToast(message);
                renderDetail(updated);
                await refresh();
            } catch (error) {
                fail(error, 'Aktion fehlgeschlagen');
            }
        };
        body.querySelectorAll('[data-add]').forEach((button) => button.addEventListener('click', () => {
            const select = body.querySelector(`[data-add-type="${button.dataset.add}"]`);
            apply(() => api.addHelperAssignment(event.id, select.value, Number(button.dataset.add)), 'Einsatz hinzugefügt.');
        }));
        body.querySelectorAll('[data-save-times]').forEach((button) => button.addEventListener('click', () => {
            const id = button.dataset.saveTimes;
            apply(
                () => api.updateHelperAssignment(id, body.querySelector(`[data-start="${id}"]`).value, body.querySelector(`[data-end="${id}"]`).value),
                'Zeit gespeichert.'
            );
        }));
        document.getElementById('helper-event-game-ack')?.addEventListener('click', async () => {
            try {
                renderDetail(await api.acknowledgeHelperGames(event.id));
                await refresh();
            } catch (error) {
                fail(error, 'Speichern fehlgeschlagen');
            }
        });
        body.querySelectorAll('[data-remove]').forEach((button) => button.addEventListener('click', () => {
            apply(() => api.removeHelperAssignment(button.dataset.remove), 'Einsatz entfernt.');
        }));
    };

    /**
     * Fills the form with an event and shows its assignments.
     *
     * @param {string} id Id of the event.
     */
    const edit = async (id) => {
        try {
            const event = await api.helperEvent(id);
            idField.value = event.id;
            document.getElementById('helper-event-label').value = event.label;
            typeSelect.innerHTML = eventTypes.map((type) => `<option value="${type.id}">${ctx.escapeHtml(type.label)}</option>`).join('');
            typeSelect.value = event.eventTypeId;
            typeSelect.disabled = true;
            document.getElementById('helper-event-type-hint').hidden = true;
            document.getElementById('helper-event-date').value = event.date;
            document.getElementById('helper-event-start').value = event.startTime;
            document.getElementById('helper-event-end').value = event.endTime;
            countField.value = event.shiftCount;
            document.getElementById('helper-event-location').value = event.location ?? '';
            document.getElementById('helper-event-remark').value = event.remark ?? '';
            document.getElementById('helper-event-reminder').value = event.reminderDays ?? '';
            selectedGames = new Set(event.gameIds);
            renderGames();
            shifts = event.shifts.map((shift) => ({ startTime: shift.startTime, endTime: shift.endTime }));
            renderShifts();
            document.getElementById('helper-event-form-title').textContent = `${event.label} bearbeiten`;
            cancel.hidden = false;
            renderDetail(event);
            form.scrollIntoView({ behavior: 'smooth' });
        } catch (error) {
            fail(error, 'Der Anlass konnte nicht geladen werden');
        }
    };

    /**
     * Loads and draws the list.
     *
     * @returns {Promise<void>}
     */
    const pager = new Pager(document.getElementById('helper-event-table'), () => void refresh(), 'Anlässe');
    const refresh = async () => {
        ctx.setMessage('helper-event-error', null);
        const rows = document.getElementById('helper-event-rows');
        try {
            events = await api.helperEvents(onlyUpcoming.checked);
            games = await api.helperGames();
            renderGames();
            rows.innerHTML = events.length === 0
                ? '<tr><td colspan="6" class="hint">Noch kein Anlass erfasst.</td></tr>'
                : pager.slice(events).map((event) => `<tr data-id="${event.id}">
                        <td>${event.date}<br><span class="hint">${event.startTime}–${event.endTime}</span></td>
                        <td>${ctx.escapeHtml(event.label)}<br><span class="hint">${ctx.escapeHtml(event.eventTypeLabel ?? '')}</span></td>
                        <td>${event.shiftCount}</td>
                        <td>${event.openCount} offen von ${event.assignmentCount}</td>
                        <td>${event.status === 'active' ? 'aktiv' : '<span class="badge badge--minor">abgesagt</span>'}${(event.gameWarnings ?? []).length > 0 ? '<br><span class="badge badge--minor">Spiel geändert</span>' : ''}</td>
                        <td class="table__actions">
                            <button type="button" class="button button--small" data-edit="${event.id}">Bearbeiten</button>
                            <button type="button" class="button button--small" data-toggle="${event.id}">${event.status === 'active' ? 'Absagen' : 'Reaktivieren'}</button>
                            <button type="button" class="button button--small button--danger" data-delete="${event.id}">Löschen</button>
                        </td>
                    </tr>`).join('');
            const find = (id) => events.find((event) => event.id === id);
            rows.querySelectorAll('[data-edit]').forEach((button) => button.addEventListener('click', () => edit(button.dataset.edit)));
            rows.querySelectorAll('[data-toggle]').forEach((button) => button.addEventListener('click', async () => {
                const event = find(button.dataset.toggle);
                const cancelling = event.status === 'active';
                if (cancelling && !window.confirm(`Anlass «${event.label}» absagen? Die Einsätze werden gesperrt.`)) {
                    return;
                }
                const notify = !cancelling || !(event.covered > 0)
                    || window.confirm('Angemeldete Helfer und Personen mit Gutschrift per Mail informieren? («Abbrechen»: Anlass ohne Mail absagen)');
                try {
                    await api.setHelperEventCancelled(event.id, cancelling, notify);
                    ctx.showToast(cancelling ? 'Anlass abgesagt.' : 'Anlass reaktiviert.');
                    await refresh();
                } catch (error) {
                    fail(error, 'Speichern fehlgeschlagen');
                }
            }));
            rows.querySelectorAll('[data-delete]').forEach((button) => button.addEventListener('click', async () => {
                const event = find(button.dataset.delete);
                if (!window.confirm(`Anlass «${event.label}» mit allen Einsätzen löschen?`)) {
                    return;
                }
                try {
                    await api.deleteHelperEvent(event.id);
                    ctx.showToast('Anlass gelöscht.');
                    if (idField.value === event.id) {
                        resetForm();
                    }
                    await refresh();
                } catch (error) {
                    fail(error, 'Löschen fehlgeschlagen');
                }
            }));
        } catch (error) {
            rows.innerHTML = '';
            fail(error, 'Anlässe konnten nicht geladen werden');
        }
    };

    countField.addEventListener('input', propose);
    ['helper-event-start', 'helper-event-end'].forEach((id) => document.getElementById(id).addEventListener('change', () => {
        if (!idField.value || shifts.length < 2) {
            propose();
        }
    }));
    cancel.addEventListener('click', resetForm);
    onlyUpcoming.addEventListener('change', () => {
        pager.reset();
        void refresh();
    });
    form.addEventListener('submit', async (submitEvent) => {
        submitEvent.preventDefault();
        const body = {
            label: document.getElementById('helper-event-label').value,
            eventTypeId: typeSelect.value,
            date: document.getElementById('helper-event-date').value,
            startTime: document.getElementById('helper-event-start').value,
            endTime: document.getElementById('helper-event-end').value,
            location: document.getElementById('helper-event-location').value,
            remark: document.getElementById('helper-event-remark').value,
            reminderDays: document.getElementById('helper-event-reminder').value,
            shiftCount: Number(countField.value) || 1,
            gameIds: [...selectedGames],
        };
        if (shifts.length > 1) {
            body.shifts = shifts;
        }
        try {
            let result;
            if (idField.value) {
                try {
                    result = await api.updateHelperEvent(idField.value, body);
                } catch (error) {
                    if (error instanceof ApiError && error.status === 409 && error.message.startsWith('In dieser Schicht sind')
                        && window.confirm(`${error.message}. Schichten trotzdem entfernen?`)) {
                        const notify = window.confirm('Die betroffenen Helfer und Personen mit Gutschrift per Mail informieren? («Abbrechen»: Schichten ohne Mail entfernen)');
                        result = await api.updateHelperEvent(idField.value, { ...body, confirm: true, notify });
                    } else {
                        throw error;
                    }
                }
            } else {
                result = await api.createHelperEvent(body);
            }
            showWarnings(result, 'Anlass gespeichert.');
            resetForm();
            await refresh();
        } catch (error) {
            showFieldErrors(error, 'Speichern fehlgeschlagen');
        }
    });

    try {
        [eventTypes, assignmentTypes] = await Promise.all([api.eventTypes(), api.assignmentTypes()]);
    } catch (error) {
        fail(error, 'Die Vorlagen konnten nicht geladen werden');
    }
    resetForm();
    await refresh();
}

/**
 * Renders the view of the helper: the own assignments, the open assignments and the registration form.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderHelperSignup(ctx) {
    await ctx.showView('helper-signup');
    const isManagerView = ctx.isHelperManager();

    const box = document.getElementById('signup-box');
    const form = document.getElementById('signup-form');
    let current = null;
    const fail = (error, fallback) => ctx.setMessage('signup-error', error instanceof ApiError ? error.message : fallback);
    const when = (assignment) => `${assignment.startAt.slice(8, 10)}.${assignment.startAt.slice(5, 7)}.${assignment.startAt.slice(0, 4)} `
        + `${assignment.startAt.slice(11)}–${assignment.endAt.slice(11)}`;

    /** Clears and hides the registration form. */
    const closeBox = () => {
        box.hidden = true;
        current = null;
        form.reset();
        document.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
    };

    /**
     * Opens the registration form for an assignment and shows what applies to this person.
     *
     * @param {object} assignment The assignment from the overview.
     * @param {object} event The event of the assignment.
     */
    const openBox = async (assignment, event) => {
        try {
            const check = await api.checkHelperSignup(assignment.id);
            current = { assignment, check };
            document.getElementById('signup-box-title').textContent = `Anmelden: ${assignment.label} (${event.label})`;
            document.getElementById('signup-description').innerHTML = `${ctx.escapeHtml(when(assignment))}`
                + `${assignment.description ? ` – ${ctx.escapeHtml(assignment.description)}` : ''}`
                + `${assignment.infoUrl ? ` <a href="${ctx.escapeHtml(assignment.infoUrl)}" target="_blank" rel="noopener">Mehr Infos</a>` : ''}`;
            const credit = document.getElementById('signup-credit');
            credit.innerHTML = '<option value="">Keine Gutschrift</option>' + check.players
                .map((player) => `<option value="${player.id}">${ctx.escapeHtml(player.name)} (${ctx.escapeHtml(player.team)})</option>`).join('');
            credit.value = check.ownPlayerId ?? '';
            document.getElementById('signup-age-box').hidden = check.age === null;
            document.getElementById('signup-age-text').textContent = check.age ? check.age.text : '';
            document.getElementById('signup-substitute-box').hidden = !(check.age !== null || check.hasRequirement);
            document.getElementById('signup-overlap-box').hidden = !check.overlap;
            box.hidden = false;
            box.scrollIntoView({ behavior: 'smooth' });
        } catch (error) {
            fail(error, 'Die Voraussetzungen konnten nicht geprüft werden');
        }
    };

    /** Loads and draws the own assignments and the open ones. */
    const refresh = async () => {
        ctx.setMessage('signup-error', null);
        try {
            const filter = {
                onlyOpen: document.getElementById('filter-open').checked,
                includeConflicts: document.getElementById('filter-conflicts').checked,
                includeCancelled: document.getElementById('filter-cancelled').checked,
                from: document.getElementById('filter-past').checked ? '2000-01-01' : '',
            };
            const [mine, events, stand] = await Promise.all([api.myHelperAssignments(), api.availableHelperAssignments(filter), api.myHelperStand()]);
            const standBox = document.getElementById('my-stand-box');
            standBox.hidden = stand.length === 0;
            document.getElementById('my-stand-rows').innerHTML = stand.map((row) => `<tr><td>${ctx.escapeHtml(row.name)}</td><td>${row.required}</td><td>${row.done}</td><td>${row.planned}</td><td>${row.open}</td></tr>`).join('');
            const rows = document.getElementById('my-assignment-rows');
            rows.innerHTML = mine.length === 0
                ? '<tr><td colspan="4" class="hint">Du bist für keinen Einsatz angemeldet.</td></tr>'
                : mine.map((assignment) => `<tr>
                        <td>${ctx.escapeHtml(when(assignment))}${assignment.overlap ? '<br><span class="form-error">Überlappt mit einem anderen Einsatz</span>' : ''}</td>
                        <td>${ctx.escapeHtml(assignment.label)}<br><span class="hint">${ctx.escapeHtml(assignment.eventLabel)}${assignment.location ? `, ${ctx.escapeHtml(assignment.location)}` : ''}${assignment.substituteName ? `<br>Vertretung: ${ctx.escapeHtml(assignment.substituteName)}` : ''}${assignment.remark ? `<br>${ctx.escapeHtml(assignment.remark)}` : ''}</span></td>
                        <td>${assignment.creditedName ? ctx.escapeHtml(assignment.creditedName) : '–'}</td>
                        <td class="table__actions">${assignment.canWithdraw
                            ? `<button type="button" class="button button--small" data-withdraw="${assignment.id}">Zurückziehen</button>`
                            : '<span class="hint">Bitte die Helferkoordinatorin kontaktieren</span>'}</td>
                    </tr>`).join('');
            rows.querySelectorAll('[data-withdraw]').forEach((button) => button.addEventListener('click', async () => {
                if (!window.confirm('Anmeldung wirklich zurückziehen?')) {
                    return;
                }
                try {
                    await api.withdrawHelperSignup(button.dataset.withdraw);
                    ctx.showToast('Anmeldung zurückgezogen.');
                    await refresh();
                } catch (error) {
                    fail(error, 'Zurückziehen fehlgeschlagen');
                }
            }));

            const host = document.getElementById('available-events');
            host.innerHTML = events.length === 0 ? '<p class="hint">Zurzeit gibt es keine Anlässe.</p>' : events.map((event) => `<h3>${ctx.escapeHtml(event.label)}${event.status === 'cancelled' ? ' <span class="form-error">abgesagt</span>' : ''}</h3>
                <p class="hint">${event.date} ${event.startTime}–${event.endTime}${event.location ? `, ${ctx.escapeHtml(event.location)}` : ''}
                    – ${event.covered} von ${event.total} abgedeckt${event.conflict ? ' – kollidiert mit einem eigenen Spiel oder Training' : ''}
                    ${isManagerView ? ` <a href="#/helper/print/${event.id}">Druckansicht</a>` : ''}</p>
                ${event.shifts.map((shift) => `${event.shifts.length > 1 ? `<h4>Schicht ${shift.number}: ${shift.startTime}–${shift.endTime}</h4>` : ''}
                <table class="table"><tbody>${shift.assignments.map((assignment) => `<tr>
                    <td>${ctx.escapeHtml(assignment.label)}${assignment.ageHint ? `<br><span class="hint">${ctx.escapeHtml(assignment.ageHint)}</span>` : ''}
                        ${assignment.helperName ? `<br><span class="hint">${ctx.escapeHtml(assignment.helperName)}${assignment.substituteName ? ` (Vertretung: ${ctx.escapeHtml(assignment.substituteName)})` : ''}</span>` : ''}</td>
                    <td>${ctx.escapeHtml(when(assignment))}</td>
                    <td class="table__actions">${assignment.state === 'mine' ? '<strong>Mein Einsatz</strong>'
                        : assignment.state === 'taken' ? '<span class="hint">abgedeckt</span>'
                        : event.status === 'cancelled' ? '<span class="hint">offen</span>'
                        : assignment.eligible ? `<button type="button" class="button button--small" data-signup="${assignment.id}">Anmelden</button>`
                        : `<span class="hint">offen – ${ctx.escapeHtml(assignment.blockReason)}</span>`}</td>
                </tr>`).join('')}</tbody></table>`).join('')}`).join('');
            host.querySelectorAll('[data-signup]').forEach((button) => button.addEventListener('click', () => {
                for (const event of events) {
                    for (const shift of event.shifts) {
                        const assignment = shift.assignments.find((item) => item.id === button.dataset.signup);
                        if (assignment) {
                            openBox(assignment, event);
                            return;
                        }
                    }
                }
            }));
        } catch (error) {
            fail(error, 'Die Einsätze konnten nicht geladen werden');
        }
    };

    ['filter-open', 'filter-conflicts', 'filter-cancelled', 'filter-past'].forEach((id) => document.getElementById(id).addEventListener('change', refresh));
    document.getElementById('signup-cancel').addEventListener('click', closeBox);
    form.addEventListener('submit', async (submitEvent) => {
        submitEvent.preventDefault();
        if (current === null) {
            return;
        }
        const body = {
            creditedPersonId: document.getElementById('signup-credit').value || null,
            ageConfirmed: document.getElementById('signup-age-confirmed').checked,
            substituteName: document.getElementById('signup-substitute-name').value,
            substitutePhone: document.getElementById('signup-substitute-phone').value,
            substituteConfirmed: document.getElementById('signup-substitute-confirmed').checked,
            confirmOverlap: document.getElementById('signup-overlap-confirmed').checked,
            remark: document.getElementById('signup-remark').value,
        };
        document.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
        try {
            await api.signUpForHelperAssignment(current.assignment.id, body);
            ctx.showToast('Du bist angemeldet.');
            closeBox();
            await refresh();
        } catch (error) {
            let shown = false;
            if (error instanceof ApiError) {
                error.errors.forEach((item) => {
                    const element = document.querySelector(`[data-error-for="${item.field}"]`);
                    if (element) {
                        element.textContent = item.message;
                        shown = true;
                    }
                });
            }
            if (!shown) {
                fail(error, 'Anmeldung fehlgeschlagen');
                if (error instanceof ApiError && error.status === 409) {
                    closeBox();
                    await refresh();
                    ctx.setMessage('signup-error', error.message);
                }
            }
        }
    });

    await refresh();
}

/**
 * Renders the contact data of all members (name, e-mail, phone, age) with a search field.
 *
 * @param {{showView: Function, setMessage: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderHelperMembers(ctx) {
    await ctx.showView('helper-members');
    const rows = document.getElementById('members-rows');
    const pager = new Pager(rows.closest('table'), () => void refresh(), 'Mitglieder');
    const refresh = async () => {
        ctx.setMessage('members-error', null);
        try {
            const members = await api.helperMembers(
                document.getElementById('members-search').value.trim(),
                document.getElementById('members-include-active').checked,
            );
            rows.innerHTML = pager.slice(members).map((member) => `<tr><td>${ctx.escapeHtml(member.displayName)}</td>`
                + `<td>${ctx.escapeHtml(member.email ?? '')}</td><td>${ctx.escapeHtml(member.phone ?? '')}</td><td>${member.age ?? ''}</td></tr>`).join('');
        } catch (error) {
            ctx.setMessage('members-error', error instanceof ApiError ? error.message : 'Mitglieder konnten nicht geladen werden');
        }
    };
    document.getElementById('members-search').addEventListener('input', () => {
        pager.reset();
        void refresh();
    });
    document.getElementById('members-include-active').addEventListener('change', () => {
        pager.reset();
        void refresh();
    });
    await refresh();
}

/**
 * Renders the statistics of the helper assignments: one row per event, with the numbers per type and shift on demand.
 *
 * @param {{showView: Function, setMessage: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderHelperStatistics(ctx) {
    await ctx.showView('helper-statistics');
    const rows = document.getElementById('statistics-rows');
    const pager = new Pager(rows.closest('table'), () => void refresh(), 'Statistik');
    const table = (title, list, key) => `<table class="table"><thead><tr><th>${title}</th><th>Vorgegeben</th><th>Angemeldet</th><th>Offen</th><th>Abdeckung</th></tr></thead><tbody>`
        + list.map((row) => `<tr><td>${ctx.escapeHtml(String(row[key]))}</td><td>${row.planned}</td><td>${row.registered}</td><td>${row.open}</td><td>${row.coverage} %</td></tr>`).join('')
        + '</tbody></table>';

    const refresh = async () => {
        ctx.setMessage('statistics-error', null);
        try {
            const list = await api.helperStatistics({
                onlyOpen: document.getElementById('statistics-only-open').checked,
                from: document.getElementById('statistics-past').checked ? '2000-01-01' : '',
            });
            rows.innerHTML = list.length === 0 ? '<tr><td colspan="7" class="hint">Keine Anlässe.</td></tr>' : pager.slice(list).map((event) => `<tr>
                    <td>${ctx.escapeHtml(event.label)}${event.status === 'cancelled' ? ' (abgesagt)' : ''}</td>
                    <td>${event.date}</td><td>${event.planned}</td><td>${event.registered}</td><td>${event.open}</td><td>${event.coverage} %</td>
                    <td class="table__actions">
                        <button type="button" class="button button--small" data-details="${event.id}">Details</button>
                        <a class="button button--small" href="#/helper/print/${event.id}">Druckansicht</a>
                        <a class="button button--small" href="#/helper/callout/${event.id}">Ausschreibung</a>
                    </td></tr>
                    <tr hidden data-detail-row="${event.id}"><td colspan="7"></td></tr>
                    ${event.withSubstitute || event.withoutCredit ? `<tr><td colspan="7" class="hint">davon ${event.withSubstitute} mit Vertretung, ${event.withoutCredit} ohne Gutschrift${event.done || event.noShow ? `; geleistet ${event.done}, nicht erschienen ${event.noShow}` : ''}</td></tr>` : ''}`).join('');
            rows.querySelectorAll('[data-details]').forEach((button) => button.addEventListener('click', async () => {
                const row = rows.querySelector(`[data-detail-row="${button.dataset.details}"]`);
                if (!row.hidden) {
                    row.hidden = true;
                    return;
                }
                try {
                    const { statistics } = await api.helperEventStatistics(button.dataset.details);
                    row.firstElementChild.innerHTML = table('Einsatzart', statistics.byType, 'label') + table('Schicht', statistics.byShift, 'shift');
                    row.hidden = false;
                } catch (error) {
                    ctx.setMessage('statistics-error', error instanceof ApiError ? error.message : 'Details konnten nicht geladen werden');
                }
            }));
        } catch (error) {
            ctx.setMessage('statistics-error', error instanceof ApiError ? error.message : 'Statistik konnte nicht geladen werden');
        }
    };
    ['statistics-only-open', 'statistics-past'].forEach((id) => document.getElementById(id).addEventListener('change', () => {
        pager.reset();
        void refresh();
    }));
    await refresh();
}

/**
 * Renders the print view of an event for the helper coordinator: shifts with time, task, helper, substitute and a column for remarks.
 *
 * @param {{showView: Function, setMessage: Function, escapeHtml: Function}} ctx Application helpers.
 * @param {string} id Id of the event.
 * @returns {Promise<void>}
 */
export async function renderHelperPrint(ctx, id) {
    await ctx.showView('helper-print');
    document.getElementById('print-button').addEventListener('click', () => window.print());
    try {
        const event = await api.helperEventPrint(id);
        document.getElementById('print-title').textContent = event.label;
        document.getElementById('print-meta').textContent = `${event.date}, ${event.startTime}–${event.endTime}${event.location ? `, ${event.location}` : ''}`;
        document.getElementById('print-shifts').innerHTML = event.shifts.map((shift) => `<h2>Schicht ${shift.number}: ${shift.startTime}–${shift.endTime}</h2>
            <table class="table"><thead><tr><th>Zeit</th><th>Aufgabe</th><th>Helfer</th><th>Vertretung</th><th>Bemerkungen</th><th class="no-print">Status</th></tr></thead><tbody>
            ${shift.assignments.map((assignment) => `<tr>
                <td>${assignment.startAt.slice(11)}–${assignment.endAt.slice(11)}</td>
                <td>${ctx.escapeHtml(assignment.label)}</td>
                <td>${assignment.helperName ? ctx.escapeHtml(assignment.helperName) : 'offen'}</td>
                <td>${assignment.substituteName ? ctx.escapeHtml(assignment.substituteName) : ''}</td>
                <td>${assignment.remark ? ctx.escapeHtml(assignment.remark) : ''}</td>
                <td class="no-print">${assignment.helperName ? `<select data-status="${assignment.id}" aria-label="Status ${ctx.escapeHtml(assignment.label)}">
                    ${[['signed_up', 'angemeldet'], ['completed', 'geleistet'], ['no_show', 'nicht erschienen']].map(([value, text]) => `<option value="${value}"${assignment.status === value ? ' selected' : ''}>${text}</option>`).join('')}
                    </select>` : ''}</td></tr>`).join('')}
            </tbody></table>`).join('');
        document.querySelectorAll('[data-status]').forEach((field) => field.addEventListener('change', async () => {
            try {
                await api.setHelperAssignmentStatus(field.dataset.status, field.value);
                document.getElementById('print-meta').textContent = 'Status gespeichert.';
            } catch (error) {
                document.getElementById('print-meta').textContent = error instanceof ApiError ? error.message : 'Der Status konnte nicht gespeichert werden';
            }
        }));
    } catch (error) {
        document.getElementById('print-meta').textContent = error instanceof ApiError ? error.message : 'Die Druckansicht konnte nicht geladen werden';
    }
}

/**
 * Renders the mandatory assignments: the number per team, the stand of the players and the override per player.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderHelperQuotas(ctx) {
    await ctx.showView('helper-quotas');
    const select = document.getElementById('quota-season');
    const fail = (error, fallback) => ctx.setMessage('quota-error', error instanceof ApiError ? error.message : fallback);
    const playerPager = new Pager(document.getElementById('quota-players').closest('table'), () => void refresh(), 'Spielerinnen');

    const refresh = async () => {
        ctx.setMessage('quota-error', null);
        const season = select.value;
        try {
            const [{ teams }, stand] = await Promise.all([api.helperQuotas(season), api.helperStand(season)]);
            document.getElementById('quota-teams').innerHTML = teams.map((team) => `<tr>
                <td>${ctx.escapeHtml(team.name)}</td>
                <td><input type="number" min="0" step="1" value="${team.required ?? ''}" data-team-input="${team.groupId}" name="quota-${ctx.escapeHtml(team.name)}" aria-label="Pflichteinsätze ${ctx.escapeHtml(team.name)}"></td>
                <td class="table__actions"><button type="button" class="button button--small" data-team-save="${team.groupId}" name="save-quota-${ctx.escapeHtml(team.name)}">Speichern</button></td></tr>`).join('');
            document.getElementById('quota-without-credit').textContent = `Einsätze ohne Gutschrift in dieser Saison: ${stand.withoutCredit}`;
            document.getElementById('quota-players').innerHTML = playerPager.slice(stand.players).map((row) => `<tr>
                <td>${ctx.escapeHtml(row.name)}</td><td>${ctx.escapeHtml(row.teams.join(', '))}</td>
                <td>${row.required}${row.overridden ? ` <span class="hint">(abweichend${row.reason ? `: ${ctx.escapeHtml(row.reason)}` : ''})</span>` : ''}</td>
                <td>${row.done}</td><td>${row.planned}</td><td>${row.open}</td>
                <td class="table__actions">
                    <input type="number" min="0" step="1" value="${row.overridden ? row.required : ''}" data-override-input="${row.personId}" name="override-${ctx.escapeHtml(row.name)}" aria-label="Überschreibung ${ctx.escapeHtml(row.name)}">
                    <input type="text" maxlength="200" value="${row.reason ? ctx.escapeHtml(row.reason) : ''}" placeholder="Grund" data-override-reason="${row.personId}">
                    <button type="button" class="button button--small" data-override-save="${row.personId}" name="save-override-${ctx.escapeHtml(row.name)}">Speichern</button>
                    ${row.overridden ? `<button type="button" class="button button--small" data-override-remove="${row.personId}">Entfernen</button>` : ''}
                </td></tr>`).join('');
            const act = (selector, handler) => document.querySelectorAll(selector).forEach((button) => button.addEventListener('click', async () => {
                try {
                    await handler(button);
                    ctx.showToast('Gespeichert.');
                    await refresh();
                } catch (error) {
                    fail(error, 'Speichern fehlgeschlagen');
                }
            }));
            act('[data-team-save]', (button) => api.setHelperQuota(season, button.dataset.teamSave,
                document.querySelector(`[data-team-input="${button.dataset.teamSave}"]`).value));
            act('[data-override-save]', (button) => api.overrideHelperQuota(season, button.dataset.overrideSave,
                document.querySelector(`[data-override-input="${button.dataset.overrideSave}"]`).value,
                document.querySelector(`[data-override-reason="${button.dataset.overrideSave}"]`).value));
            act('[data-override-remove]', (button) => api.removeHelperQuotaOverride(season, button.dataset.overrideRemove));
        } catch (error) {
            fail(error, 'Die Pflichteinsätze konnten nicht geladen werden');
        }
    };

    try {
        const { seasons, seasonId } = await api.helperQuotas();
        select.innerHTML = seasons.map((season) => `<option value="${season.id}">${ctx.escapeHtml(season.name)}</option>`).join('');
        select.value = String(seasonId);
    } catch (error) {
        fail(error, 'Die Saisons konnten nicht geladen werden');
        return;
    }
    select.addEventListener('change', () => {
        playerPager.reset();
        void refresh();
    });
    await refresh();
}

/**
 * Renders the callout of an event: choose the recipients, check the preview and record the callout.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @param {string} eventId Id of the event.
 * @returns {Promise<void>}
 */
export async function renderHelperCallout(ctx, eventId) {
    await ctx.showView('helper-callout');
    const excluded = new Set();
    const options = () => ({
        includeSatisfiedPlayers: document.getElementById('callout-satisfied').checked,
        includeCoaches: document.getElementById('callout-coaches').checked,
        includeOtherHelpers: document.getElementById('callout-others').checked,
        includeConflicts: document.getElementById('callout-conflicts').checked,
        overrideInterval: document.getElementById('callout-interval').checked,
        confirmNoOpen: document.getElementById('callout-no-open').checked,
        message: document.getElementById('callout-message').value,
        exclude: [...excluded],
    });
    const fail = (error, fallback) => ctx.setMessage('callout-error', error instanceof ApiError ? error.message : fallback);
    const list = (id, items) => {
        document.getElementById(id).innerHTML = items.length === 0 ? '<li class="hint">keine</li>' : items.map((text) => `<li>${ctx.escapeHtml(text)}</li>`).join('');
    };

    const history = async () => {
        const rows = await api.helperCallouts(eventId);
        const groups = (row) => ['Spielerinnen mit offenen Einsätzen', row.includeSatisfiedPlayers && 'Spielerinnen mit genügend Einsätzen',
            row.includeCoaches && 'Coaches', row.includeOtherHelpers && 'sonstige Helfer'].filter(Boolean).join(', ');
        document.getElementById('callout-history').innerHTML = rows.length === 0 ? '<tr><td colspan="4" class="hint">Noch keine Ausschreibung.</td></tr>'
            : rows.map((row) => `<tr><td>${ctx.escapeHtml(row.sentAt)} UTC</td><td>${ctx.escapeHtml(groups(row))}</td><td>${row.recipientCount}</td>
                <td>${row.sent} versendet, ${row.pending} wartend, ${row.failed} fehlgeschlagen</td></tr>`).join('');
    };

    const preview = async () => {
        ctx.setMessage('callout-error', null);
        try {
            const result = await api.previewHelperCallout(eventId, options());
            document.getElementById('callout-result').hidden = false;
            document.getElementById('callout-count').textContent = `${result.recipientCount} Empfänger, ${result.openCount} offene Einsätze`;
            document.getElementById('callout-recipients').innerHTML = result.recipients.map((row) => `<tr>
                <td>${ctx.escapeHtml(row.names.join(', '))}</td><td>${ctx.escapeHtml(row.email)}</td><td>${ctx.escapeHtml(row.role)}</td>
                <td class="table__actions"><button type="button" class="button button--small" data-deselect="${row.personId}">Abwählen</button></td></tr>`).join('');
            document.querySelectorAll('[data-deselect]').forEach((button) => button.addEventListener('click', () => {
                excluded.add(button.dataset.deselect);
                preview();
            }));
            list('callout-excluded', result.excluded.map((row) => `${row.name}: ${row.reason}`));
            list('callout-unreachable', result.unreachable.map((row) => row.name));
            const titles = { player: 'Spielerinnen und Erziehungsberechtigte', coach: 'Coaches', helper: 'Sonstige Helfer' };
            const mails = Object.keys(result.mails).length === 0 ? { player: result.mail } : result.mails;
            document.getElementById('callout-mails').innerHTML = Object.entries(mails).map(([group, mail]) =>
                `<h4>${titles[group]}</h4><pre>${ctx.escapeHtml(`${mail.subject}\n\n${mail.body}`)}</pre>`).join('');
        } catch (error) {
            fail(error, 'Die Vorschau konnte nicht geladen werden');
        }
    };

    document.getElementById('callout-preview').addEventListener('click', preview);
    document.querySelectorAll('#callout-satisfied, #callout-coaches, #callout-others, #callout-conflicts, #callout-interval').forEach((field) => field.addEventListener('change', () => {
        excluded.clear();
        preview();
    }));
    document.getElementById('callout-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('callout-error', null);
        try {
            const callout = await api.sendHelperCallout(eventId, options());
            ctx.showToast(`Ausschreibung für ${callout.recipientCount} Empfänger vorgemerkt; der Versand erfolgt in Paketen.`);
            await history();
            await preview();
        } catch (error) {
            fail(error, 'Die Ausschreibung konnte nicht gespeichert werden');
        }
    });
    try {
        await history();
    } catch (error) {
        fail(error, 'Der Verlauf konnte nicht geladen werden');
    }
    await preview();
}
