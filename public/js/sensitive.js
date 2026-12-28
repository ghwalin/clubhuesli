/**
 * AHV number, sex, nationality and mother tongue in the profile: hidden until the person confirms its identity,
 * hidden again after five minutes. Used for the own data and for that of a minor child.
 *
 * @typedef {{escapeHtml: Function, showToast: Function}} Context
 */

import { api, ApiError } from './api.js';
import { passkeysSupported, usePasskey } from './webauthn.js';

/** Time after which the values are hidden again. */
const VISIBLE_MS = 5 * 60 * 1000;

const FIELDS = [
    { key: 'ahvNumber', label: 'AHV-Nummer' },
    { key: 'sex', label: 'Geschlecht', options: { m: 'männlich', w: 'weiblich' } },
    { key: 'nationality', label: 'Nationalität', options: { CH: 'Schweiz', FL: 'Liechtenstein', Andere: 'Andere' } },
    { key: 'motherTongue', label: 'Muttersprache', options: { DE: 'Deutsch', FR: 'Französisch', IT: 'Italienisch', Andere: 'Andere' } },
];

/**
 * Shows the block with the hidden values.
 *
 * @param {Context} ctx Application helpers.
 * @param {HTMLElement} container Where to show it.
 * @param {object|null} masked The masked values of the profile; null hides the block.
 * @param {{childId?: string, hasPassword: boolean, hasPasskey: boolean, freshLogin: boolean}} options Whose data and
 *        how the person can confirm.
 */
export function renderSensitive(ctx, container, masked, options) {
    if (!masked) {
        container.innerHTML = '';
        return;
    }
    const prefix = `sensitive-${options.childId ?? 'own'}`;
    const subject = options.childId ? { childId: options.childId } : {};
    const passkey = options.hasPasskey && passkeysSupported();
    let timer = null;

    const facts = FIELDS.map(({ key, label }) => {
        const value = key === 'ahvNumber' ? (masked[key] ?? 'nicht erfasst') : (masked[key] ? 'erfasst' : 'nicht erfasst');
        return `<dt>${label}</dt><dd>${ctx.escapeHtml(value)}</dd>`;
    }).join('');
    // Somebody without password and passkey confirms by having signed in a moment ago.
    const canConfirm = options.hasPassword || passkey || options.freshLogin;
    container.innerHTML = `<fieldset>
        <legend>Sensible Daten</legend>
        <p class="hint">Diese Daten benötigen wir für die Anmeldung bei swiss unihockey und bei Jugend und Sport.</p>
        <dl class="profile-facts">${facts}</dl>
        <p class="form-error" data-error hidden></p>
        <form data-confirm novalidate hidden>
            ${options.hasPassword && !options.freshLogin ? `<div class="field">
                <label for="${prefix}-password">Aktuelles Passwort</label>
                <input type="password" id="${prefix}-password" name="currentPassword" autocomplete="current-password">
            </div>` : ''}
            <div class="actions">
                ${options.hasPassword || options.freshLogin ? '<button type="submit" class="button button--primary">Bestätigen</button>' : ''}
                ${passkey && !options.freshLogin ? '<button type="button" class="button" data-passkey>Mit Passkey bestätigen</button>' : ''}
            </div>
            ${canConfirm ? '' : '<p class="hint">Melde dich kurz vorher (höchstens 5 Minuten) mit dem Chilis-Konto an.</p>'}
        </form>
        <form data-edit novalidate hidden></form>
        <div class="actions"><button type="button" class="button" data-reveal>Anzeigen und ändern</button></div>
    </fieldset>`;

    const part = (name) => container.querySelector(`[data-${name}]`);
    const confirmForm = part('confirm');
    const editForm = part('edit');
    const fail = (error, fallback) => {
        const fields = error instanceof ApiError ? error.errors.map((item) => item.message).join(' ') : '';
        part('error').textContent = fields || (error instanceof ApiError ? error.message : fallback);
        part('error').hidden = false;
    };
    const hide = () => {
        window.clearTimeout(timer);
        renderSensitive(ctx, container, masked, options);
    };

    /** Shows the values that came with a confirmation. */
    const open = ({ values, token }) => {
        part('error').hidden = true;
        confirmForm.hidden = true;
        part('reveal').closest('.actions').hidden = true;
        editForm.hidden = false;
        editForm.innerHTML = `${FIELDS.map(({ key, label, options: choices }) => `<div class="field">
                <label for="${prefix}-${key}">${label}</label>
                ${choices
        ? `<select id="${prefix}-${key}" name="${key}">${[['', '– bitte wählen –'], ...Object.entries(choices)].map(([value, text]) =>
            `<option value="${value}" ${values[key] === (value || null) ? 'selected' : ''}>${text}</option>`).join('')}</select>`
        : `<input type="text" id="${prefix}-${key}" name="${key}" maxlength="16" placeholder="756.XXXX.XXXX.XX" autocomplete="off"
                    value="${ctx.escapeHtml(values[key] ?? '')}">`}
            </div>`).join('')}
            <div class="actions">
                <button type="submit" class="button button--primary">Sensible Daten speichern</button>
                <button type="button" class="button" data-hide>Verdecken</button>
            </div>`;
        part('hide').addEventListener('click', hide);
        timer = window.setTimeout(() => { if (container.isConnected) { hide(); } }, VISIBLE_MS);
        editForm.onsubmit = async (event) => {
            event.preventDefault();
            const body = { ...subject, token };
            FIELDS.forEach(({ key }) => { body[key] = editForm.elements.namedItem(key).value.trim(); });
            try {
                const { sensitive } = await api.saveSensitive(body);
                ctx.showToast('Gespeichert.');
                window.clearTimeout(timer);
                renderSensitive(ctx, container, sensitive, options);
            } catch (error) {
                fail(error, 'Speichern fehlgeschlagen');
            }
        };
    };
    const confirm = async (proof) => {
        try {
            open(await api.revealSensitive({ ...subject, ...proof }));
        } catch (error) {
            fail(error, 'Bestätigung fehlgeschlagen');
        }
    };

    part('reveal').addEventListener('click', () => {
        if (options.freshLogin) {
            void confirm({});
            return;
        }
        confirmForm.hidden = false;
        part('reveal').closest('.actions').hidden = true;
    });
    confirmForm.addEventListener('submit', (event) => {
        event.preventDefault();
        void confirm({ currentPassword: confirmForm.elements.namedItem('currentPassword')?.value ?? '' });
    });
    part('passkey')?.addEventListener('click', async () => {
        try {
            const { options: request } = await api.confirmOptions();
            await confirm({ credential: await usePasskey(request) });
        } catch (error) {
            fail(error, 'Bestätigung mit dem Passkey abgebrochen');
        }
    });
}
