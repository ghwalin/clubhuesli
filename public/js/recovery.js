/**
 * «Zugang vergessen»: the page where a person asks for a link by mail, and the page behind that link where
 * it sets a new password.
 */

import { api, ApiError } from './api.js';

/**
 * Shows the form that asks for the link.
 *
 * @param {{showView: Function, setMessage: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderRecoveryRequest(ctx) {
    await ctx.showView('recovery');

    const form = document.getElementById('recovery-request-form');
    form.hidden = false;
    document.getElementById('recovery-email').focus();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('recovery-request-error', null);
        const email = document.getElementById('recovery-email').value.trim();
        if (email === '') {
            ctx.setMessage('recovery-request-error', 'Bitte E-Mail-Adresse eingeben');
            return;
        }
        try {
            const message = await api.requestRecovery(email);
            form.hidden = true;
            document.getElementById('recovery-sent').hidden = false;
            document.getElementById('recovery-sent-text').textContent = message;
        } catch (error) {
            ctx.setMessage(
                'recovery-request-error',
                error instanceof ApiError ? error.message : 'Die Anfrage ist fehlgeschlagen. Bitte versuche es später erneut.',
            );
        }
    });
}

/**
 * Shows the page behind the link of the mail.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function}} ctx Application helpers.
 * @param {string} token Token of the link (kept in memory only, never in the address).
 * @param {{onDone: Function}} hooks Called after the password is saved.
 * @returns {Promise<void>}
 */
export async function renderRecoveryReset(ctx, token, hooks) {
    await ctx.showView('recovery');

    const form = document.getElementById('recovery-reset-form');
    document.getElementById('recovery-checking').hidden = false;
    const problem = (text) => {
        document.getElementById('recovery-checking').hidden = true;
        form.hidden = true;
        document.getElementById('recovery-problem').hidden = false;
        document.getElementById('recovery-problem-text').textContent = text;
    };

    let status;
    try {
        status = await api.checkRecovery(token);
    } catch (error) {
        problem('Der Link konnte nicht geprüft werden. Bitte versuche es später erneut.');
        return;
    }
    if (status === 'used') {
        problem('Dieser Link wurde bereits verwendet.');
        return;
    }
    if (status === 'expired') {
        problem('Dieser Link ist abgelaufen.');
        return;
    }
    if (status !== 'valid') {
        problem('Dieser Link ist ungültig.');
        return;
    }

    document.getElementById('recovery-checking').hidden = true;
    form.hidden = false;
    document.getElementById('recovery-password').focus();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('recovery-reset-error', null);
        form.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
        try {
            await api.completeRecovery({
                token,
                password: document.getElementById('recovery-password').value,
                passwordRepeat: document.getElementById('recovery-repeat').value,
            });
            hooks.onDone();
        } catch (error) {
            if (!(error instanceof ApiError)) {
                ctx.setMessage('recovery-reset-error', 'Speichern fehlgeschlagen');
                return;
            }
            if (error.status === 410 || error.status === 403 || error.status === 404) {
                problem(error.message);
                return;
            }
            let shownAtField = false;
            error.errors.forEach(({ field, message }) => {
                const element = form.querySelector(`[data-error-for="${field}"]`);
                if (element) {
                    element.textContent = message;
                    shownAtField = true;
                }
            });
            ctx.setMessage('recovery-reset-error', shownAtField ? null : error.message);
        }
    });
}
