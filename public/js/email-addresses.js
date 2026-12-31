/**
 * «E-Mail-Adressen»: mark addresses as invalid, so that they get no mails any more.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/**
 * Renders the page.
 *
 * @param {Context} ctx Application helpers.
 * @param {boolean} linkPersons Whether the names lead to the person (admin and Geschäftsstelle).
 * @returns {Promise<void>}
 */
export async function renderEmailAddresses(ctx, linkPersons) {
    await ctx.showView('email-addresses');
    const search = document.getElementById('address-search');
    const invalidOnly = document.getElementById('address-invalid-only');
    const rows = document.getElementById('address-rows');
    /** @type {Array<{address: string, invalid: boolean, persons: Array<{id: string, name: string}>}>} */
    let addresses = [];
    const pager = new Pager(document.getElementById('address-table'), () => render(), 'E-Mail-Adressen');

    const name = (person) => (linkPersons
        ? `<a href="#/persons/${ctx.escapeHtml(person.id)}">${ctx.escapeHtml(person.name)}</a>`
        : ctx.escapeHtml(person.name));

    const render = () => {
        const term = search.value.trim().toLocaleLowerCase('de-CH');
        const found = addresses.filter((row) => (!invalidOnly.checked || row.invalid)
            && `${row.address} ${row.persons.map((person) => person.name).join(' ')}`.toLocaleLowerCase('de-CH').includes(term));
        document.getElementById('address-empty').hidden = found.length > 0;
        document.getElementById('address-table').hidden = found.length === 0;
        rows.innerHTML = pager.slice(found).map((row) => `<tr>
            <td data-label="Person">${row.persons.map(name).join(', ')}</td>
            <td data-label="E-Mail-Adresse">${ctx.escapeHtml(row.address)}</td>
            <td data-label="Status">${row.invalid ? '<strong>ungültig</strong>' : ''}</td>
            <td class="table__actions"><button type="button" class="button button--small" data-address="${ctx.escapeHtml(row.address)}">${row.invalid ? 'Wieder gültig' : 'Als ungültig markieren'}</button></td>
        </tr>`).join('');
    };
    const fail = (error) => ctx.setMessage('address-error', error instanceof ApiError ? error.message : 'Es ist ein Fehler aufgetreten.');
    const load = async () => {
        addresses = await api.emailAddresses();
        render();
    };

    const filter = () => {
        pager.page = 1;
        render();
    };
    search.addEventListener('input', filter);
    invalidOnly.addEventListener('change', filter);
    rows.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-address]');
        if (button === null) {
            return;
        }
        ctx.setMessage('address-error', null);
        const row = addresses.find((each) => each.address === button.dataset.address);
        try {
            await api.markEmailAddress(row.address, !row.invalid);
            await load();
        } catch (error) {
            fail(error);
        }
    });

    try {
        await load();
    } catch (error) {
        fail(error);
    }
}
