/**
 * View «Einstellungen» (admin): mail server and CashCtrl. Stored secrets are never sent to the browser.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';

const DEFAULT_PORTS = { starttls: '587', ssl: '465', none: '25' };

/**
 * Shows the view.
 *
 * @param {Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderSettings(ctx) {
    await ctx.showView('settings');
    const mail = document.getElementById('settings-mail-form');
    const cashCtrl = document.getElementById('settings-cashctrl-form');

    /** Shows the fields of the chosen transport. */
    const toggle = () => {
        const transport = mail.elements.transport.value;
        mail.querySelectorAll('[data-for]').forEach((node) => {
            node.hidden = !node.dataset.for.split(' ').includes(transport);
        });
    };

    /**
     * @param {HTMLInputElement} input Field of a secret.
     * @param {boolean} set Whether a secret is stored.
     */
    const secret = (input, set) => {
        input.value = '';
        input.placeholder = set ? 'gespeichert – leer lassen, um es zu behalten' : '';
    };

    /** @param {object} data Answer of the API. */
    function fill(data) {
        const m = data.mail;
        mail.elements.transport.value = m.transport;
        mail.elements.from.value = m.from;
        mail.elements.host.value = m.host;
        mail.elements.port.value = m.port ?? '';
        mail.elements.encryption.value = m.transport === 'system' ? 'starttls' : m.encryption;
        mail.elements.user.value = m.user;
        mail.elements.tenantId.value = m.tenantId;
        mail.elements.clientId.value = m.clientId;
        secret(mail.elements.pass, m.passSet);
        secret(mail.elements.clientSecret, m.clientSecretSet);
        const c = data.cashctrl;
        cashCtrl.elements.organisation.value = c.organisation;
        cashCtrl.elements.sequenceNumberId.value = c.sequenceNumberId ?? '';
        secret(cashCtrl.elements.apiKey, c.apiKeySet);
        document.getElementById('settings-mail-source').hidden = m.saved;
        document.getElementById('settings-cashctrl-source').hidden = c.saved;
        document.getElementById('settings-mail-lost').hidden = !m.secretLost;
        document.getElementById('settings-cashctrl-lost').hidden = !c.secretLost;
        toggle();
    }

    /**
     * @param {HTMLFormElement} form The form.
     * @param {string} section `mail` or `cashctrl`.
     * @param {string} saved Message after saving.
     */
    const submit = (form, section, saved) => form.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('settings-error', null);
        form.querySelectorAll('[data-error-for]').forEach((node) => { node.textContent = ''; });
        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            const data = await api.saveSettings(section, Object.fromEntries(new FormData(form)));
            fill(data);
            ctx.showToast(saved);
        } catch (error) {
            const fields = error instanceof ApiError ? error.errors ?? [] : [];
            fields.forEach(({ field, message }) => {
                const node = form.querySelector(`[data-error-for="${field}"]`);
                if (node !== null) {
                    node.textContent = message;
                }
            });
            ctx.setMessage('settings-error', error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen');
        } finally {
            button.disabled = false;
        }
    });

    const test = document.getElementById('settings-test-form');
    test.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('settings-test-error', null);
        test.querySelector('[data-error-for="to"]').textContent = '';
        const button = test.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            const { to } = await api.sendTestMail(test.elements.to.value);
            ctx.showToast(`Test-Mail an ${to} versendet.`);
        } catch (error) {
            const message = error instanceof ApiError ? error.messageFor('to') ?? error.message : 'Versand fehlgeschlagen';
            ctx.setMessage('settings-test-error', message);
        } finally {
            button.disabled = false;
        }
    });

    mail.elements.transport.addEventListener('change', toggle);
    mail.elements.encryption.addEventListener('change', () => {
        if (mail.elements.port.value === '' || Object.values(DEFAULT_PORTS).includes(mail.elements.port.value)) {
            mail.elements.port.value = DEFAULT_PORTS[mail.elements.encryption.value];
        }
    });
    submit(mail, 'mail', 'E-Mail-Einstellungen gespeichert.');
    submit(cashCtrl, 'cashctrl', 'CashCtrl-Einstellungen gespeichert.');
    toggle();
    try {
        fill(await api.settings());
    } catch (error) {
        ctx.setMessage('settings-error', error instanceof ApiError ? error.message : 'Laden fehlgeschlagen');
    }
}
