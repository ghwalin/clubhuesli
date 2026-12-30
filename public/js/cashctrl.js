/**
 * View «CashCtrl» (finance and admin): the differences between Clubhüsli and CashCtrl, confirmed one person at
 * a time.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

const KINDS = { new: 'Neu', match: 'Zuordnen', changed: 'Geändert', inactive: 'Inaktiv', reactivated: 'Wieder aktiv' };

/**
 * Shows the view.
 *
 * @param {Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderCashCtrl(ctx) {
    await ctx.showView('cashctrl');
    const tbody = document.getElementById('cashctrl-rows');
    const reload = document.getElementById('cashctrl-reload');
    const escape = (value) => ctx.escapeHtml(value);
    let rows = [];
    let categories = [];
    const pager = new Pager(document.getElementById('cashctrl-table'), () => render(), 'Anpassungen');

    /**
     * @param {object} change `{field, old, new}`.
     * @returns {string} One line «field: old → new».
     */
    const change = (change) => `<li><strong>${escape(change.field)}:</strong> ${escape(change.old || '–')} → ${escape(change.new || '–')}</li>`;

    // Without a contact there is no old value: only what Clubhüsli would send.
    const value = (change) => `<li><strong>${escape(change.field)}:</strong> ${escape(change.new || '–')}</li>`;

    /**
     * @param {object} row The row.
     * @param {object} candidate Contact of CashCtrl that may be this person.
     * @param {boolean} checked Whether it is preselected.
     * @returns {string} A radio button with the data of the contact.
     */
    const candidate = (row, candidate, checked) => {
        const details = [candidate.number && `Nr. ${candidate.number}`, candidate.address, candidate.email,
            candidate.inactive && 'inaktiv'].filter(Boolean).join(' · ');
        const number = candidate.numberHolder
            ? `Die Personennummer ${candidate.number} ist bereits bei ${candidate.numberHolder} erfasst.`
            : candidate.numberChange && `Personennummer: ${candidate.numberChange.old || '–'} → ${candidate.numberChange.new}`;
        return `<label class="switch">
                <input type="radio" name="contact-${escape(row.personId)}" value="${candidate.id}" ${checked ? 'checked' : ''}>
                ${escape(candidate.name)} <span class="hint">(gleich: ${escape(candidate.matchedBy.join(', '))})</span><br>
                <span class="hint">${escape(details)}</span>
                ${number ? `<br><span class="hint">${escape(number)}</span>` : ''}
            </label>`;
    };

    /**
     * The categories as a tree: every category is followed by its subcategories, indented by their level.
     *
     * @param {number|null} parentId Category whose subcategories are listed; null for the top level.
     * @param {number} depth Level of the entries.
     * @returns {string} The options.
     */
    const categoryOptions = (parentId = null, depth = 0) => categories
        // A category with an unknown parent stands at the top level, so that it can still be chosen.
        .filter((item) => (categories.some((other) => other.id === item.parentId) ? item.parentId : null) === parentId)
        .map((item) => `<option value="${item.id}">${'&nbsp;'.repeat(depth * 4)}${escape(item.name)}</option>${categoryOptions(item.id, depth + 1)}`)
        .join('');

    /**
     * @param {object} row The row.
     * @returns {string} The table row.
     */
    function rowHtml(row) {
        const creates = row.kind === 'new' || row.kind === 'match';
        const category = creates ? `<select data-category aria-label="Kategorie für ${escape(row.name)}">
                <option value="">Kategorie wählen …</option>
                ${categoryOptions()}
            </select> ` : '';
        const button = (action, label, extra = '') => `<button type="button" class="button button--small" data-action="${action}" ${extra}>${label}</button>`;
        let actions;
        if (row.kind === 'new') {
            actions = `${category}${button('create', 'Bestätigen', 'disabled')}`;
        } else if (row.kind === 'match') {
            actions = `${button('link', 'Verknüpfen')}<br>${category}${button('create', 'Neu erstellen', 'disabled')}`;
        } else {
            actions = button('apply', 'Bestätigen');
        }
        const groups = (row.groups ?? []).join(', ');
        return `<tr data-person="${escape(row.personId)}">
                <td>${escape(row.name)}</td>
                <td><span class="badge">${escape(KINDS[row.kind])}</span></td>
                <td>
                    ${row.candidates.map((item, index) => candidate(row, item, index === 0)).join('')}
                    ${creates ? '<p class="hint">Daten in Clubhüsli:</p>' : ''}
                    <ul>${row.changes.filter((item) => !creates || item.new !== '').map(creates ? value : change).join('')}${creates && groups ? value({ field: 'Gruppen', new: groups }) : ''}</ul>
                    ${!creates && groups ? `<p class="hint">Gruppen in Clubhüsli: ${escape(groups)}</p>` : ''}
                    ${row.warnings.map((warning) => `<p class="hint">${escape(warning)}</p>`).join('')}
                </td>
                <td class="table__actions">${actions}</td>
            </tr>`;
    }

    function render() {
        tbody.innerHTML = pager.slice(rows).map(rowHtml).join('');
        document.getElementById('cashctrl-count').textContent = rows.length === 0
            ? 'Keine Abweichungen: CashCtrl ist auf dem Stand von Clubhüsli.'
            : `${rows.length} ${rows.length === 1 ? 'Person' : 'Personen'} mit Abweichungen`;
    }

    async function load() {
        ctx.setMessage('cashctrl-error', null);
        ctx.setMessage('cashctrl-warning', null);
        reload.disabled = true;
        tbody.innerHTML = '';
        document.getElementById('cashctrl-count').textContent = 'Wird mit CashCtrl verglichen …';
        try {
            ({ rows, categories } = await api.cashCtrl());
            render();
        } catch (error) {
            document.getElementById('cashctrl-count').textContent = '';
            ctx.setMessage('cashctrl-error', error instanceof ApiError ? error.message : 'Vergleich fehlgeschlagen');
        } finally {
            reload.disabled = false;
        }
    }

    // A new contact can only be confirmed with a category.
    tbody.addEventListener('change', (event) => {
        if (event.target.matches('[data-category]')) {
            event.target.closest('tr').querySelector('[data-action="create"]').disabled = event.target.value === '';
        }
    });

    tbody.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');
        if (button === null) {
            return;
        }
        const line = button.closest('tr');
        const row = rows.find((item) => item.personId === line.dataset.person);
        const action = button.dataset.action;
        ctx.setMessage('cashctrl-error', null);
        ctx.setMessage('cashctrl-warning', null);
        // One write at a time.
        const buttons = Array.from(tbody.querySelectorAll('[data-action]')).filter((item) => !item.disabled);
        buttons.forEach((item) => { item.disabled = true; });
        try {
            const result = await api.confirmCashCtrl(row.personId, {
                action,
                signature: row.signature,
                contactId: action === 'link' ? line.querySelector('input[type="radio"]:checked')?.value : undefined,
                categoryId: action === 'create' ? line.querySelector('[data-category]').value : undefined,
            });
            rows = result.row === null
                ? rows.filter((item) => item !== row)
                : rows.map((item) => (item === row ? result.row : item));
            render();
            ctx.setMessage('cashctrl-warning', result.warnings.join(' · ') || null);
            ctx.showToast(`${row.name}: ${action === 'link' ? 'verknüpft' : 'nach CashCtrl übertragen'}.`);
        } catch (error) {
            buttons.forEach((item) => { item.disabled = false; });
            ctx.setMessage('cashctrl-error', `${row.name}: ${error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen'}`);
        }
    });

    reload.addEventListener('click', () => {
        pager.reset();
        void load();
    });
    await load();
}
