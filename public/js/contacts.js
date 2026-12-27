/**
 * Read-only views of the role Finanzen: name, postal address, e-mail address and group memberships of all
 * persons. The API delivers nothing else to this role.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/**
 * Returns the postal address of a person as a list of lines.
 *
 * @param {object} person The person.
 * @returns {string[]} Address lines, postal code with city, and the country when it is not Switzerland.
 */
function addressLines(person) {
    const lines = (person.address ?? '').split('\n');
    lines.push(`${person.zip ?? ''} ${person.city ?? ''}`.trim());
    if (person.address && person.country && person.country !== 'CH') {
        lines.push(person.country);
    }
    return lines.filter(Boolean);
}

/**
 * Shows the list of all persons with their contact details and current groups.
 *
 * @param {Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderContactList(ctx) {
    await ctx.showView('contact-list');

    /** @type {Array<object>} All persons, loaded once; sorting and filtering happen in the browser. */
    let persons = [];
    let sort = { key: 'displayName', direction: 'asc' };
    const collator = new Intl.Collator('de-CH', { sensitivity: 'base', numeric: true });
    const table = document.getElementById('contact-table');
    const activity = document.getElementById('contact-activity');
    const group = document.getElementById('contact-group');
    const pager = new Pager(table, () => renderRows(), 'Personen');

    /**
     * Renders one row.
     *
     * @param {object} person The person.
     * @returns {string} The HTML of the row.
     */
    const row = (person) => `<tr>
            <td><a href="#/contacts/${person.id}">${ctx.escapeHtml(person.displayName)}</a></td>
            <td>${ctx.escapeHtml(person.contactName || '–')}</td>
            <td>${ctx.escapeHtml(person.addressLine || '–')}</td>
            <td>${person.email ? `<a href="mailto:${ctx.escapeHtml(person.email)}">${ctx.escapeHtml(person.email)}</a>` : '–'}</td>
            <td>${ctx.escapeHtml(person.groups.join(', ') || '–')}</td>
        </tr>`;

    /**
     * Applies filters and sort order and renders the rows.
     */
    function renderRows() {
        const filters = Array.from(table.querySelectorAll('[data-filter]'))
            .map((input) => [input.dataset.filter, input.value.trim().toLowerCase()]);
        const pool = activity.value === 'all' ? persons : persons.filter((person) => person.active === (activity.value === 'active'));
        const visible = pool.filter((person) => (group.value === '' || person.groups.includes(group.value))
            && filters.every(([key, needle]) => String(person[key] ?? '').toLowerCase().includes(needle)));
        const factor = sort.direction === 'asc' ? 1 : -1;
        visible.sort((a, b) => factor * collator.compare(String(a[sort.key] ?? ''), String(b[sort.key] ?? '')));

        document.getElementById('contact-rows').innerHTML = visible.length === 0
            ? '<tr><td colspan="5" class="hint">Keine Personen gefunden.</td></tr>'
            : pager.slice(visible).map(row).join('');
        document.getElementById('contact-count').textContent = visible.length === pool.length
            ? `${pool.length} ${pool.length === 1 ? 'Person' : 'Personen'}`
            : `${visible.length} von ${pool.length} Personen`;
        table.querySelectorAll('[data-sort]').forEach((button) => {
            if (button.dataset.sort === sort.key) {
                button.dataset.direction = sort.direction;
            } else {
                delete button.dataset.direction;
            }
        });
    }

    const restart = () => {
        pager.reset();
        renderRows();
    };
    table.querySelectorAll('[data-sort]').forEach((button) => {
        button.addEventListener('click', () => {
            const key = button.dataset.sort;
            sort = { key, direction: sort.key === key && sort.direction === 'asc' ? 'desc' : 'asc' };
            restart();
        });
    });
    activity.addEventListener('change', restart);
    group.addEventListener('change', restart);
    table.querySelectorAll('[data-filter]').forEach((input) => input.addEventListener('input', restart));

    ctx.setMessage('contact-list-error', null);
    try {
        persons = (await api.persons()).map((person) => ({
            ...person,
            groups: person.groups ?? [],
            addressLine: addressLines(person).join(', '),
        }));
        const names = [...new Set(persons.flatMap((person) => person.groups))].sort(collator.compare);
        group.insertAdjacentHTML('beforeend', names.map((name) => `<option value="${ctx.escapeHtml(name)}">${ctx.escapeHtml(name)}</option>`).join(''));
        renderRows();
    } catch (error) {
        ctx.setMessage('contact-list-error', error instanceof ApiError ? error.message : 'Liste konnte nicht geladen werden');
    }
}

/**
 * Shows the contact details and the group memberships of one person.
 *
 * @param {Context} ctx Application helpers.
 * @param {string} id Id of the person.
 * @returns {Promise<void>}
 */
export async function renderContactDetail(ctx, id) {
    await ctx.showView('contact-detail');
    ctx.setMessage('contact-error', null);

    let person;
    let memberships;
    try {
        [person, { memberships }] = await Promise.all([api.person(id), api.personMemberships(id)]);
    } catch (error) {
        ctx.setMessage('contact-error', error instanceof ApiError ? error.message : 'Person konnte nicht geladen werden');
        return;
    }

    document.getElementById('contact-title').textContent = person.displayName;
    const legal = person.personType === 'LEGAL';
    const fields = [
        ...(legal
            ? [['Firma / Organisation', person.name], ['Kontaktperson', person.contactName]]
            : [['Vorname', person.firstName], ['Nachname', person.lastName]]),
        ['Adresse', addressLines(person).join('\n')],
        ['E-Mail', person.email],
    ];
    document.getElementById('contact-fields').innerHTML = fields.map(([label, value]) => `<div class="field">
            <span class="field-label">${label}</span>
            <p class="static-value">${ctx.escapeHtml(value || '–').replace(/\n/g, '<br>')}</p>
        </div>`).join('');

    document.getElementById('contact-groups').innerHTML = memberships.length === 0
        ? '<tr><td colspan="5" class="hint">Keiner Gruppe zugeordnet.</td></tr>'
        : memberships.map((item) => `<tr>
                <td>${ctx.escapeHtml(item.seasonName)}${item.isCurrentSeason ? ' <span class="badge">aktuell</span>' : ''}</td>
                <td>${ctx.escapeHtml(item.groupName)}</td>
                <td>${ctx.escapeHtml(item.roleLabel)}</td>
                <td>${ctx.escapeHtml(ctx.formatDate(item.entryDate) || '–')}</td>
                <td>${ctx.escapeHtml(ctx.formatDate(item.exitDate) || '–')}</td>
            </tr>`).join('');
}
