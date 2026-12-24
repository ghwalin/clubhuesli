/**
 * «Saisonwechsel»: admin and Geschäftsstelle decide for every membership of the old season that is missing in the new
 * one whether it is taken over, moved to another group or ended.
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/**
 * Renders the view of the change of season.
 *
 * @param {import('./groups.js').Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderSeasonChange(ctx) {
    await ctx.showView('season-change');
    const element = (id) => document.getElementById(id);
    const options = (items) => items.map(([value, label]) => `<option value="${ctx.escapeHtml(value)}">${ctx.escapeHtml(label)}</option>`).join('');

    /** @type {object} The answer of the API. */
    let data = { rows: [], seasons: [], groups: [] };
    /** Id of the membership whose «Wechseln» form is open, or null. */
    let switching = null;
    const pager = new Pager(element('change-table'), () => render(), 'Saisonwechsel');

    /** The form below a row to move the person to another group. */
    function switchRow(row) {
        return `<tr><td colspan="6">
            <div class="grid">
                <div class="field"><label for="switch-group">Neue Gruppe</label>
                    <select id="switch-group">${options([['', 'Bitte wählen'], ...data.groups.map((group) => [group.id, group.name])])}</select></div>
                <div class="field" id="switch-role-field" hidden><label for="switch-role">Rolle</label>
                    <select id="switch-role">${options([['PLAYER', 'Spielerin/Spieler'], ['COACH', 'Coach']])}</select></div>
                <div class="field" id="switch-number-field" hidden><label for="switch-number">Rückennummer</label>
                    <input type="number" id="switch-number" min="0" value="${ctx.escapeHtml(row.shirtNumber ?? '')}"></div>
            </div>
            <div class="actions">
                <button type="button" class="button button--primary" data-action="confirm-switch" data-id="${row.membershipId}">Wechsel speichern</button>
                <button type="button" class="button" data-action="cancel-switch">Abbrechen</button>
            </div>
        </td></tr>`;
    }

    /** Shows role and shirt number only where the chosen group has them. */
    function toggleSwitchFields() {
        const team = data.groups.find((group) => group.id === element('switch-group').value)?.team === true;
        element('switch-role-field').hidden = !team;
        element('switch-number-field').hidden = !team || element('switch-role').value !== 'PLAYER';
    }

    function render() {
        const group = element('change-group').value;
        const search = element('change-search').value.trim().toLowerCase();
        const rows = data.rows.filter((row) => (group === '' || row.groupId === group) && row.name.toLowerCase().includes(search));
        const ready = data.fromId !== null && data.toId !== null;
        element('change-no-season').hidden = ready;
        element('change-done').hidden = !ready || data.rows.length > 0;
        element('change-table').hidden = data.rows.length === 0;
        element('change-count').hidden = data.rows.length === 0;
        element('change-count').textContent = `${rows.length} ${rows.length === 1 ? 'Eintrag' : 'Einträge'}`;
        element('change-rows').innerHTML = pager.slice(rows).map((row) => `<tr>
            <td data-label="Person"><a href="#/persons/${row.personId}">${ctx.escapeHtml(row.name)}</a></td>
            <td data-label="Gruppe">${ctx.escapeHtml(row.groupName)}${row.groupActive ? '' : ' <span class="badge badge--minor">inaktiv</span>'}</td>
            <td data-label="Rolle">${ctx.escapeHtml(row.team ? row.roleLabel : '–')}</td>
            <td data-label="Funktion">${ctx.escapeHtml(row.function ?? '–')}</td>
            <td data-label="Nr.">${ctx.escapeHtml(row.shirtNumber ?? '–')}</td>
            <td class="table__actions">
                ${row.groupActive ? `<button type="button" class="button button--small button--primary" data-action="take-over" data-id="${row.membershipId}">Übernehmen</button>` : ''}
                <button type="button" class="button button--small" data-action="switch" data-id="${row.membershipId}">Wechseln</button>
                <button type="button" class="button button--small" data-action="exit" data-id="${row.membershipId}">Austritt</button>
            </td>
        </tr>${switching === row.membershipId ? switchRow(row) : ''}`).join('');
        if (element('switch-group')) {
            const row = data.rows.find((item) => item.membershipId === switching);
            element('switch-role').value = row.role === 'COACH' ? 'COACH' : 'PLAYER';
            ['switch-group', 'switch-role'].forEach((id) => element(id).addEventListener('change', toggleSwitchFields));
        }
    }

    async function load(query = {}) {
        data = await api.seasonChange(query);
        const seasons = data.seasons.map((season) => [String(season.id), season.name]);
        element('change-from').innerHTML = options(seasons);
        element('change-from').value = String(data.fromId ?? '');
        element('change-to').innerHTML = options([['', '–'], ...seasons]);
        element('change-to').value = String(data.toId ?? '');
        const group = element('change-group').value;
        const names = new Map(data.rows.map((row) => [row.groupId, row.groupName]));
        element('change-group').innerHTML = options([['', 'Alle'], ...names]);
        element('change-group').value = names.has(group) ? group : '';
        render();
    }

    const selected = () => ({ from: element('change-from').value, to: element('change-to').value });
    const message = (error) => ctx.setMessage('change-error', error instanceof ApiError
        ? (error.errors[0]?.message ?? error.message) : 'Speichern fehlgeschlagen');

    async function reload(query) {
        ctx.setMessage('change-error', null);
        try {
            await load(query);
        } catch (error) {
            message(error);
        }
    }

    async function act(id, action, body, confirmation) {
        ctx.setMessage('change-error', null);
        try {
            await api.decideSeasonChange(id, action, { toSeasonId: data.toId, ...body });
        } catch (error) {
            // Decided by somebody else: show the current list together with the message.
            if (error instanceof ApiError && error.status === 409) {
                await reload(selected());
            }
            message(error);
            return;
        }
        switching = null;
        ctx.showToast(confirmation);
        await reload(selected());
    }

    element('change-rows').addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');
        if (button === null) {
            return;
        }
        const { action, id } = button.dataset;
        const row = data.rows.find((item) => String(item.membershipId) === id);
        if (action === 'switch' || action === 'cancel-switch') {
            switching = action === 'switch' ? row.membershipId : null;
            render();
        } else if (action === 'take-over') {
            await act(id, 'take-over', {}, `${row.name} übernommen.`);
        } else if (action === 'exit' && window.confirm(`Austritt von ${row.name} aus «${row.groupName}» per Ende der alten Saison erfassen?`)) {
            await act(id, 'exit', {}, 'Austritt erfasst.');
        } else if (action === 'confirm-switch') {
            await act(id, 'switch', {
                groupId: element('switch-group').value, role: element('switch-role').value, shirtNumber: element('switch-number').value,
            }, `${row.name} gewechselt.`);
        }
    });
    ['change-from', 'change-to'].forEach((id) => element(id).addEventListener('change', () => {
        switching = null;
        pager.reset();
        void reload(id === 'change-from' ? { from: element('change-from').value } : selected());
    }));
    ['change-group', 'change-search'].forEach((id) => element(id).addEventListener('input', () => {
        pager.reset();
        render();
    }));

    await reload({});
}
