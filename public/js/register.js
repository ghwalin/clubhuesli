/**
 * Self-registration of helpers: the form for name, mobile number and e-mail address. The page behind the link of the
 * mail is the activation page of `invitation.js`.
 */

import { api, ApiError } from './api.js';

/**
 * Shows the registration form.
 *
 * @param {{showView: Function, setMessage: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderRegistration(ctx) {
    await ctx.showView('register');

    const form = document.getElementById('register-form');
    document.getElementById('register-first-name').focus();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('register-error', null);
        form.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
        try {
            const message = await api.register({
                firstName: document.getElementById('register-first-name').value.trim(),
                lastName: document.getElementById('register-last-name').value.trim(),
                phone: document.getElementById('register-phone').value.trim(),
                email: document.getElementById('register-email').value.trim(),
                consent: document.getElementById('register-consent').checked,
                website: document.getElementById('register-website').value,
            });
            form.hidden = true;
            document.getElementById('register-sent').hidden = false;
            document.getElementById('register-sent-text').textContent = message;
        } catch (error) {
            if (!(error instanceof ApiError)) {
                ctx.setMessage('register-error', 'Die Registrierung ist fehlgeschlagen. Bitte versuche es später erneut.');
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
            ctx.setMessage('register-error', shownAtField ? null : error.message);
        }
    });
}
