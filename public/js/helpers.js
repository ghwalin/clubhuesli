/**
 * Helper assignments (Helfereinsätze): the assignment types (Einsatzarten) that the helper coordinator and the admin
 * maintain as templates.
 */

import { api, ApiError } from './api.js';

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
            : offered.map((group) => `<label class="switch">
                    <input type="checkbox" name="groupIds" value="${group.id}" ${selected.includes(group.id) ? 'checked' : ''}>
                    ${ctx.escapeHtml(group.name)}${group.status === 'ACTIVE' ? '' : ' (inaktiv)'}
                </label>`).join(' ');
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
                        <td>${type.status === 'aktiv' ? 'aktiv' : '<span class="badge badge--minor">inaktiv</span>'}</td>
                        <td class="table__actions">
                            <button type="button" class="button button--small" data-edit="${type.id}">Bearbeiten</button>
                            <button type="button" class="button button--small" data-toggle="${type.id}">${type.status === 'aktiv' ? 'Deaktivieren' : 'Aktivieren'}</button>
                            <button type="button" class="button button--small button--danger" data-delete="${type.id}">Löschen</button>
                        </td>
                    </tr>`).join('');

            const find = (id) => types.find((type) => type.id === id);
            rows.querySelectorAll('[data-edit]').forEach((button) => button.addEventListener('click', () => edit(find(button.dataset.edit))));
            rows.querySelectorAll('[data-toggle]').forEach((button) => button.addEventListener('click', async () => {
                const type = find(button.dataset.toggle);
                try {
                    await api.updateAssignmentType(type.id, { ...type, status: type.status === 'aktiv' ? 'inaktiv' : 'aktiv' });
                    ctx.showToast(type.status === 'aktiv' ? 'Einsatzart deaktiviert.' : 'Einsatzart aktiviert.');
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
            : positions.map((position, index) => {
                const type = labelOf(position.assignmentTypeId);
                const inactive = type && type.status !== 'aktiv' ? ' (inaktiv)' : '';
                return `<div class="field-row" data-position="${index}">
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
        const offered = assignmentTypes.filter((type) => type.status === 'aktiv' && !used.includes(type.id));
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
                        <td>${type.status === 'aktiv' ? 'aktiv' : '<span class="badge badge--minor">inaktiv</span>'}</td>
                        <td class="table__actions">
                            <button type="button" class="button button--small" data-edit="${type.id}">Bearbeiten</button>
                            <button type="button" class="button button--small" data-duplicate="${type.id}">Duplizieren</button>
                            <button type="button" class="button button--small" data-toggle="${type.id}">${type.status === 'aktiv' ? 'Deaktivieren' : 'Aktivieren'}</button>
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
                        status: type.status === 'aktiv' ? 'inaktiv' : 'aktiv',
                    });
                    ctx.showToast(type.status === 'aktiv' ? 'Anlassart deaktiviert.' : 'Anlassart aktiviert.');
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
