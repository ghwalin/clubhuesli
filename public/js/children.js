/**
 * The tab «Meine Kinder» of the profile: guardians look after the profile of their minor children.
 *
 * @typedef {{escapeHtml: Function, showToast: Function}} Context
 */

import { api, ApiError } from './api.js';
import { renderSensitive } from './sensitive.js';

const FIELDS = [
    { key: 'firstName', label: 'Vorname *', max: 50 },
    { key: 'lastName', label: 'Nachname *', max: 50 },
    { key: 'birthDate', label: 'Geburtsdatum * (TT.MM.JJJJ)', max: 10 },
    { key: 'phone', label: 'Telefon', max: 40, type: 'tel' },
    { key: 'contactEmail', label: 'Kontakt-E-Mail für Gruppen-Mails', max: 190, type: 'email' },
    { key: 'address', label: 'Adresse', max: 250, area: true },
    { key: 'zip', label: 'PLZ', max: 10 },
    { key: 'city', label: 'Ort', max: 100 },
    { key: 'country', label: 'Land (Kürzel, z. B. CH)', max: 2 },
];

/** ISO date to DD.MM.YYYY. */
const toSwiss = (iso) => (iso ?? '').split('-').reverse().join('.');

/** DD.MM.YYYY to an ISO date; other input stays as it is and is refused by the server. */
const toIso = (text) => text.replace(/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/, (match, day, month, year) => `${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`);

/**
 * Fills the panel; the tab stays hidden without minor children.
 *
 * @param {Context} ctx Application helpers.
 * @param {HTMLElement} tab The tab.
 * @param {HTMLElement} panel The panel.
 * @param {() => object} account Returns the current profile of the logged-in person (how it can confirm).
 * @returns {Promise<void>}
 */
export async function renderChildren(ctx, tab, panel, account) {
    let children;
    try {
        children = await api.myChildren();
    } catch (error) {
        return;
    }
    if (children.length === 0 || !panel.isConnected) {
        return;
    }
    tab.hidden = false;
    panel.innerHTML = `<div class="field">
            <label for="child-select">Kind</label>
            <select id="child-select">${children.map((child) => `<option value="${child.id}">${ctx.escapeHtml(child.displayName)}</option>`).join('')}</select>
        </div>
        <div id="child-profile"></div>`;
    const select = panel.querySelector('#child-select');
    const show = async () => {
        const holder = panel.querySelector('#child-profile');
        let child;
        try {
            child = await api.childProfile(select.value);
        } catch (error) {
            holder.innerHTML = `<p class="form-error">${ctx.escapeHtml(error instanceof ApiError ? error.message : 'Profil konnte nicht geladen werden')}</p>`;
            return;
        }
        render(ctx, holder, child, account());
    };
    select.addEventListener('change', () => { void show(); });
    await show();
}

/**
 * Shows the forms of one child.
 *
 * @param {Context} ctx Application helpers.
 * @param {HTMLElement} holder Where to show them.
 * @param {object} child Profile of the child.
 * @param {object} account Profile of the logged-in person.
 */
function render(ctx, holder, child, account) {
    const value = (key) => {
        const raw = key === 'firstName' || key === 'lastName' ? child[key] : child.personal[key];
        return ctx.escapeHtml((key === 'birthDate' ? toSwiss(raw) : raw) ?? '');
    };
    holder.innerHTML = `<form id="child-form" novalidate>
            <fieldset>
                <legend>Personalien von ${ctx.escapeHtml(child.displayName)}</legend>
                <p class="form-error" data-error hidden></p>
                ${FIELDS.map((field) => `<div class="field">
                    <label for="child-${field.key}">${field.label}</label>
                    ${field.area
        ? `<textarea id="child-${field.key}" name="${field.key}" rows="3" maxlength="${field.max}">${value(field.key)}</textarea>`
        : `<input type="${field.type ?? 'text'}" id="child-${field.key}" name="${field.key}" maxlength="${field.max ?? ''}" value="${value(field.key)}">`}
                    <p class="field-error" data-error-for="${field.key}"></p>
                </div>`).join('')}
                ${account.hasPassword ? `<div class="field">
                    <label for="child-password">Dein Passwort (zur Bestätigung)</label>
                    <input type="password" id="child-password" name="currentPassword" autocomplete="current-password">
                    <p class="field-error" data-error-for="currentPassword"></p>
                </div>` : '<p class="hint">Melde dich zum Speichern kurz vorher (höchstens 5 Minuten) mit Passkey oder Chilis-Konto an.</p>'}
                <div class="actions">
                    <button type="submit" class="button button--primary">Profil des Kindes speichern</button>
                </div>
            </fieldset>
        </form>
        <div id="child-sensitive"></div>`;
    renderSensitive(ctx, holder.querySelector('#child-sensitive'), child.sensitive, {
        childId: child.id,
        hasPassword: account.hasPassword,
        hasPasskey: account.passkeys.length > 0,
        freshLogin: account.freshLogin,
    });
    const form = holder.querySelector('#child-form');
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = form.querySelector('[data-error]');
        message.hidden = true;
        form.querySelectorAll('[data-error-for]').forEach((element) => { element.textContent = ''; });
        const data = Object.fromEntries(FIELDS.map(({ key }) => [key, form.elements.namedItem(key).value.trim()]));
        data.birthDate = toIso(data.birthDate);
        data.currentPassword = form.elements.namedItem('currentPassword')?.value ?? '';
        try {
            const saved = await api.saveChildProfile(child.id, data);
            ctx.showToast('Profil des Kindes gespeichert.');
            render(ctx, holder, saved, account);
        } catch (error) {
            let shown = false;
            (error instanceof ApiError ? error.errors : []).forEach((item) => {
                const element = form.querySelector(`[data-error-for="${item.field}"]`);
                if (element) {
                    element.textContent = item.message;
                    shown = true;
                }
            });
            message.textContent = error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen';
            message.hidden = shown;
        }
    });
}
