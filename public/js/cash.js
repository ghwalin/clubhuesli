/**
 * «Teamkasse»: the own account for every member (and for guardians those of their children), the bookings for the
 * treasurer (with cancellation, reminders and the takeover from SpielerPlus) and the assignment of that role for the coach.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';

const METHODS = { cash: 'Bar', twint: 'TWINT', bank_transfer: 'Überweisung' };
const KINDS = { fine: 'Strafe', payment: 'Zahlung', expense: 'Ausgabe' };

/**
 * @param {number} amount Amount in francs.
 * @returns {string} E.g. `CHF 7.50`.
 */
function chf(amount) {
    return `CHF ${amount.toFixed(2)}`;
}

/**
 * @param {number} open Open amount; negative is a credit.
 * @returns {string} The text.
 */
function openText(open) {
    return open < 0 ? `Guthaben ${chf(-open)}` : chf(open);
}

/**
 * Shows the cash of a team.
 *
 * @param {Context} ctx Application helpers.
 * @param {string|null} teamId Id of the team, or null for the first one.
 * @returns {Promise<void>}
 */
export async function renderTeamCash(ctx, teamId) {
    await ctx.showView('team-cash');
    const element = (id) => document.getElementById(id);
    const fail = (error) => ctx.setMessage('cash-error', error instanceof ApiError ? error.message : 'Die Teamkasse konnte nicht geladen werden');
    const options = (items) => items.map(([value, label]) => `<option value="${ctx.escapeHtml(value)}">${ctx.escapeHtml(label)}</option>`).join('');

    let teams;
    try {
        teams = await api.myCashTeams();
    } catch (error) {
        fail(error);
        return;
    }
    // A link from a mail names the team directly.
    const current = teamId ?? teams[0]?.id ?? null;
    if (current === null) {
        element('cash-none').hidden = false;
        return;
    }
    const select = element('cash-team');
    select.innerHTML = options(teams.map((team) => [team.id, team.name]));
    select.value = current;
    element('cash-team-field').hidden = teams.length < 2;
    select.addEventListener('change', () => ctx.navigate(`#/cash/${select.value}`));

    /** @type {object} The cash as the API describes it. */
    let cash;
    /** Id of the catalogue entry that is being changed, or null. */
    let editing = null;
    let descending = true;
    /** Name of the chosen tab of the treasurer. */
    let activeTab = 'open';

    /** Only the treasurer has tabs; everybody else sees all parts one below the other. */
    function showTab() {
        element('cash-tabs').hidden = !cash.canManage;
        element('cash-tab-role').hidden = !cash.canAssignTreasurer;
        if (activeTab === 'role' && !cash.canAssignTreasurer) {
            activeTab = 'open';
        }
        element('cash-content').querySelectorAll('[data-tab]').forEach((tab) => {
            tab.setAttribute('aria-selected', String(tab.dataset.tab === activeTab));
        });
        element('cash-content').querySelectorAll('[data-panel]').forEach((panel) => {
            panel.hidden = cash.canManage && panel.dataset.panel !== activeTab;
        });
    }

    element('payment-method').innerHTML = options([['', 'Bitte wählen'], ...Object.entries(METHODS)]);
    element('expense-method').innerHTML = element('payment-method').innerHTML;

    /** All entries the person may see, newest first. */
    function entries() {
        const rows = [];
        const add = (kind, person, personId, row, reason) => rows.push({
            kind, person, personId, reason, date: row.date, amount: row.amount, id: row.id,
            cancelled: row.cancelled, cancelReason: row.cancelReason,
        });
        const addAccount = (account, personId, name) => {
            account.fines.forEach((fine) => add('fine', name, personId, fine, fine.comment ? `${fine.reason} (${fine.comment})` : fine.reason));
            account.payments.forEach((payment) => add('payment', name, personId, payment, payment.carriedOver ? 'Anfangsbestand' : METHODS[payment.method]));
        };
        cash.accounts.forEach((account) => addAccount(account, account.personId, account.name));
        if (cash.canManage) {
            addAccount(cash.deletedPersons, '', 'Gelöschte Person');
            cash.expenses.forEach((expense) => add('expense', '', '', expense, expense.purpose));
        }

        return rows.sort((a, b) => b.date.localeCompare(a.date));
    }

    /** The mark of a cancelled entry with its reason. */
    function cancelledNote(row) {
        return row.cancelled ? ` <span class="badge badge--minor">storniert</span> ${ctx.escapeHtml(row.cancelReason ?? '')}` : '';
    }

    /** The amount; struck through when the entry no longer counts. */
    function amountText(row) {
        const text = ctx.escapeHtml(chf(row.amount));
        return row.cancelled ? `<s>${text}</s>` : text;
    }

    function renderHistory() {
        const value = (id) => (cash.canManage ? element(id).value : '');
        const rows = entries().filter((row) => (value('filter-kind') === '' || row.kind === value('filter-kind'))
            && (value('filter-person') === '' || row.personId === value('filter-person'))
            && (value('filter-reason') === '' || (row.kind === 'fine' && row.reason.startsWith(value('filter-reason'))))
            && (value('filter-from') === '' || row.date >= value('filter-from'))
            && (value('filter-to') === '' || row.date <= value('filter-to')));
        element('cash-history-empty').hidden = rows.length > 0;
        element('cash-history-table').hidden = rows.length === 0;
        element('cash-history-rows').innerHTML = rows.map((row) => `<tr>
            <td data-label="Datum">${ctx.escapeHtml(ctx.formatDate(row.date))}</td>
            <td data-label="Person">${ctx.escapeHtml(row.person || '–')}</td>
            <td data-label="Art">${KINDS[row.kind]}</td>
            <td data-label="Grund">${ctx.escapeHtml(row.reason)}${cancelledNote(row)}</td>
            <td data-label="Betrag">${amountText(row)}</td>
            <td class="table__actions">${cash.canManage && !row.cancelled
                ? `<button type="button" class="button button--small" data-cancel="${row.kind}s" data-id="${row.id}">Stornieren</button>` : ''}</td>
        </tr>`).join('');
    }

    function renderAccounts() {
        const rows = [...cash.accounts].sort((a, b) => (descending ? b.open - a.open : a.open - b.open));
        element('cash-sort').dataset.direction = descending ? 'desc' : 'asc';
        element('cash-account-rows').innerHTML = rows.filter((account) => account.open !== 0).map((account) => `<tr>
            <td data-label="Person">${ctx.escapeHtml(account.name)}</td>
            <td data-label="Offen">${ctx.escapeHtml(openText(account.open))}</td>
            <td class="table__actions"><button type="button" class="button button--small" data-pay="${account.personId}">Zahlung</button>
                ${account.open > 0 ? `<button type="button" class="button button--small" data-remind="${account.personId}">Erinnern</button>` : ''}</td>
        </tr>`).join('') || '<tr><td colspan="3">Nichts offen.</td></tr>';
        element('cash-remind-all').hidden = !rows.some((account) => account.open > 0);
    }

    /** Fills a select and keeps its value when it still exists. */
    function refill(id, items) {
        const field = element(id);
        const value = field.value;
        field.innerHTML = options(items);
        field.value = items.some(([item]) => item === value) ? value : items[0]?.[0] ?? '';
    }

    function render() {
        const own = cash.accounts.filter((account) => !cash.canManage || account.self);
        const parts = own.map((account) => `${account.self ? 'Mein offener Betrag' : `Offen bei ${account.name}`}: ${openText(account.open)}`);
        if (cash.balance !== undefined) {
            parts.unshift(`Kassenstand: ${chf(cash.balance)}`);
        }
        if (cash.canManage) {
            parts.splice(1, 0, `Summe offen: ${chf(cash.openTotal)}`);
        }
        element('cash-summary').innerHTML = parts.map((part) => `<strong>${ctx.escapeHtml(part)}</strong>`).join('<br>');
        element('cash-payment-info').textContent = cash.paymentInfo === null ? '' : `Bezahlen an: ${cash.paymentInfo}`;
        element('cash-payment-info').hidden = cash.paymentInfo === null;

        ['cash-overview', 'cash-fine-card', 'cash-payment-card', 'cash-takeover-card', 'cash-settings-card'].forEach((id) => {
            element(id).hidden = !cash.canManage;
        });
        element('cash-filters').hidden = !cash.canManage;
        element('cash-expense-form').hidden = !cash.canManage;
        element('cash-type-form').hidden = !cash.canManage;
        element('cash-history-title').textContent = cash.canManage ? 'Alle Buchungen'
            : (cash.accounts.every((account) => account.self) ? 'Mein Konto' : 'Konten');

        // Expenses and catalogue are for members of the team only.
        element('cash-expense-card').hidden = cash.expenses === undefined;
        element('cash-catalog-card').hidden = cash.catalog === undefined;
        if (cash.expenses !== undefined) {
            element('cash-expense-empty').hidden = cash.expenses.length > 0;
            element('cash-expense-table').hidden = cash.expenses.length === 0;
            element('cash-expense-rows').innerHTML = [...cash.expenses].reverse().map((expense) => `<tr>
                <td data-label="Datum">${ctx.escapeHtml(ctx.formatDate(expense.date))}</td>
                <td data-label="Zweck">${ctx.escapeHtml(expense.purpose)}${cancelledNote(expense)}</td>
                <td data-label="Betrag">${amountText(expense)}${cash.canManage && !expense.cancelled
                    ? ` <button type="button" class="button button--small" data-cancel="expenses" data-id="${expense.id}">Stornieren</button>` : ''}</td>
            </tr>`).join('');
        }
        if (cash.catalog !== undefined) {
            element('cash-catalog-rows').innerHTML = cash.catalog.map((type) => `<tr>
                <td data-label="Strafe">${ctx.escapeHtml(type.label)}${type.status === 'inactive' ? ' <span class="badge badge--minor">deaktiviert</span>' : ''}</td>
                <td data-label="Betrag">${ctx.escapeHtml(chf(type.amount))}</td>
                <td class="table__actions">${cash.canManage ? `<button type="button" class="button button--small" data-edit="${type.id}">Ändern</button>
                    <button type="button" class="button button--small" data-toggle="${type.id}">${type.status === 'active' ? 'Deaktivieren' : 'Aktivieren'}</button>` : ''}</td>
            </tr>`).join('') || '<tr><td colspan="3">Der Katalog ist leer.</td></tr>';
        }

        if (cash.canManage) {
            const members = cash.members.map((member) => [member.personId, member.name]);
            element('fine-persons').innerHTML = options(members);
            refill('fine-type', [['', 'Freie Strafe'], ...cash.catalog.filter((type) => type.status === 'active')
                .map((type) => [type.id, `${type.label} (${chf(type.amount)})`])]);
            refill('fine-event', [['', '–'], ...cash.events.map((event) => [event.id,
                `${ctx.formatDate(event.date)} ${event.kind === 'match' ? `Match gegen ${event.opponent ?? ''}` : (event.title || 'Training')}`])]);
            refill('payment-person', [['', 'Bitte wählen'], ...cash.accounts.map((account) => [account.personId, account.name])]);
            refill('filter-person', [['', 'Alle'], ...cash.accounts.map((account) => [account.personId, account.name])]);
            const reasons = [...new Set([...cash.accounts, cash.deletedPersons].flatMap((account) => account.fines.map((fine) => fine.reason)))];
            refill('filter-reason', [['', 'Alle'], ...reasons.sort().map((reason) => [reason, reason])]);
            element('payment-info').value = cash.paymentInfo ?? '';
            element('takeover-date').value = cash.opening.date ?? '';
            element('takeover-balance').value = cash.opening.date === null ? '' : cash.opening.balance;
            element('takeover-accounts').innerHTML = cash.accounts.map((account) => `<div class="field">
                <label for="takeover-${account.personId}">${ctx.escapeHtml(account.name)}</label>
                <input type="number" step="0.05" id="takeover-${account.personId}" data-person="${account.personId}">
            </div>`).join('');
            element('fine-type').dispatchEvent(new Event('change'));
            renderAccounts();
        }

        element('cash-role-card').hidden = !cash.canAssignTreasurer;
        element('cash-roles').innerHTML = (cash.canAssignTreasurer ? cash.members : []).map((member) => `<label class="switch">
            <input type="checkbox" data-treasurer="${member.personId}" ${member.treasurer ? 'checked' : ''}> ${ctx.escapeHtml(member.name)}
        </label>`).join('<br>');
        renderHistory();
        showTab();
        element('cash-content').hidden = false;
    }

    async function load() {
        cash = await api.teamCash(current);
        render();
    }

    /**
     * Runs a booking, shows field errors at the form and reloads on success.
     *
     * @param {HTMLFormElement|null} form Form of the values.
     * @param {() => Promise<void>} action The request.
     * @param {string} message Confirmation.
     * @returns {Promise<boolean>} True on success.
     */
    async function save(form, action, message) {
        ctx.setMessage('cash-error', null);
        form?.querySelectorAll('[data-error-for]').forEach((field) => { field.textContent = ''; });
        try {
            await action();
            await load();
        } catch (error) {
            let shown = false;
            (error instanceof ApiError ? error.errors : []).forEach((item) => {
                const field = form?.querySelector(`[data-error-for="${item.field}"]`);
                if (field) {
                    field.textContent = item.message;
                    shown = true;
                }
            });
            if (!shown) {
                ctx.setMessage('cash-error', error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen');
            }
            return false;
        }
        ctx.showToast(message);
        return true;
    }

    /** Values of a form; an empty field stays empty. */
    const values = (form) => Object.fromEntries(new FormData(form).entries());

    function onSubmit(id, what, body, message) {
        const form = element(id);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const data = body(form);
            if (data !== null && await save(form, () => api.writeCash(current, what, data), message)) {
                form.reset();
                element('fine-type').dispatchEvent(new Event('change'));
                element('payment-info').value = cash.paymentInfo ?? '';
            }
        });
    }

    element('fine-type').addEventListener('change', () => {
        element('cash-fine-form').querySelectorAll('[data-free]').forEach((field) => {
            field.hidden = element('fine-type').value !== '';
        });
    });
    onSubmit('cash-fine-form', 'fines', (form) => ({
        ...values(form), personIds: [...element('fine-persons').selectedOptions].map((option) => option.value),
    }), 'Strafe vergeben.');
    onSubmit('cash-payment-form', 'payments', values, 'Zahlung verbucht.');
    onSubmit('cash-expense-form', 'expenses', (form) => {
        const data = values(form);
        if (Number(data.amount) > cash.balance
            && !window.confirm(`Die Ausgabe übersteigt den Kassenstand von ${chf(cash.balance)}. Trotzdem speichern?`)) {
            return null;
        }
        return data;
    }, 'Ausgabe erfasst.');
    onSubmit('cash-settings-form', 'settings', values, 'Zahlungsinfos gespeichert.');

    element('payment-all').addEventListener('click', async () => {
        const form = element('cash-payment-form');
        const { personId, method, date } = values(form);
        if (await save(form, () => api.writeCash(current, 'payments', { personId, method, date, all: true }), 'Alles bezahlt.')) {
            form.reset();
        }
    });

    const typeForm = element('cash-type-form');
    const stopEditing = () => {
        editing = null;
        typeForm.reset();
        element('type-submit').textContent = 'Strafe in den Katalog aufnehmen';
        element('type-cancel').hidden = true;
    };
    element('type-cancel').addEventListener('click', stopEditing);
    typeForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const what = editing === null ? 'fine-types' : `fine-types/${editing}`;
        if (await save(typeForm, () => api.writeCash(current, what, values(typeForm)), 'Strafenkatalog gespeichert.')) {
            stopEditing();
        }
    });
    element('cash-catalog-rows').addEventListener('click', async (event) => {
        const { edit, toggle } = event.target.closest('button')?.dataset ?? {};
        const type = cash.catalog.find((item) => item.id === (edit ?? toggle));
        if (type === undefined) {
            return;
        }
        if (edit) {
            editing = type.id;
            element('type-label').value = type.label;
            element('type-amount').value = type.amount;
            element('type-submit').textContent = 'Änderung speichern';
            element('type-cancel').hidden = false;
            element('type-label').focus();
            return;
        }
        await save(null, () => api.writeCash(current, `fine-types/${type.id}`, { status: type.status === 'active' ? 'inactive' : 'active' }),
            'Strafenkatalog gespeichert.');
    });

    element('cash-takeover-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.target;
        const accounts = [...form.querySelectorAll('[data-person]')]
            .map((input) => ({ personId: input.dataset.person, amount: input.value }));
        await save(form, () => api.writeCash(current, 'takeover', { ...values(form), accounts }), 'Anfangsbestand übernommen.');
    });

    element('cash-history-rows').addEventListener('click', async (event) => {
        const { cancel, id } = event.target.closest('[data-cancel]')?.dataset ?? {};
        if (cancel) {
            await cancelEntry(cancel, id);
        }
    });

    element('cash-expense-rows').addEventListener('click', async (event) => {
        const { cancel, id } = event.target.closest('[data-cancel]')?.dataset ?? {};
        if (cancel) {
            await cancelEntry(cancel, id);
        }
    });

    /** Asks for the reason and cancels an entry. */
    async function cancelEntry(kind, id) {
        const reason = window.prompt('Grund der Stornierung:');
        if (reason !== null) {
            await save(null, () => api.writeCash(current, `${kind}/${id}/cancel`, { reason }), 'Storniert.');
        }
    }

    /** Sends reminders and tells how many were reached. */
    async function remind(body) {
        let result;
        if (await save(null, async () => { result = await api.remindCash(current, body); }, 'Erinnerung vorgemerkt.')) {
            if (result.unreachable.length > 0) {
                ctx.setMessage('cash-error', `Ohne E-Mail-Adresse: ${result.unreachable.join(', ')}`);
            }
        }
    }

    element('cash-remind-all').addEventListener('click', () => {
        if (window.confirm('Alle mit offenen Beträgen per E-Mail erinnern?')) {
            void remind({ all: true });
        }
    });

    element('cash-sort').addEventListener('click', () => {
        descending = !descending;
        renderAccounts();
    });
    element('cash-account-rows').addEventListener('click', (event) => {
        const reminded = event.target.closest('[data-remind]')?.dataset.remind;
        if (reminded) {
            void remind({ personIds: [reminded] });
            return;
        }
        const id = event.target.closest('[data-pay]')?.dataset.pay;
        if (id) {
            activeTab = 'bookings';
            showTab();
            element('payment-person').value = id;
            element('payment-amount').focus();
        }
    });
    element('cash-roles').addEventListener('change', async (event) => {
        const box = event.target;
        // Somebody who becomes treasurer gets the tabs now and stays where the click was.
        activeTab = 'role';
        const saved = await save(null, () => api.setTreasurer(current, box.dataset.treasurer, box.checked), 'Rolle gespeichert.');
        if (!saved) {
            box.checked = !box.checked;
        }
    });
    element('cash-filters').addEventListener('input', renderHistory);
    element('cash-tabs').addEventListener('click', (event) => {
        const tab = event.target.closest('[data-tab]')?.dataset.tab;
        if (tab) {
            activeTab = tab;
            showTab();
        }
    });

    try {
        await load();
    } catch (error) {
        fail(error);
    }
}
