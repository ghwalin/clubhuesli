/**
 * Invitation links: the page where a new person sets its own password, and the
 * panel with which admin, Geschäftsstelle and coach hand out and renew a link.
 */

import { api, ApiError } from './api.js';
import { createPasskey, passkeysSupported } from './webauthn.js';

/** Texts for the status of an invitation (the server decides the status). */
const STATUS_TEXT = {
    none: 'Es wurde noch keine Einladung erzeugt.',
    valid: 'Die Einladung ist offen.',
    expired: 'Die Einladung ist abgelaufen.',
    used: 'Die Einladung wurde eingelöst: Die Person hat ihr Passwort angelegt.',
};

/**
 * The two ways to this page: the invitation link of a captured person and the confirmation link of a self-registered
 * helper. They differ in the endpoints and in a few words only.
 *
 * @type {{invitation: object, registration: object}}
 */
export const FLOWS = {
    invitation: {
        check: (token) => api.checkInvitation(token),
        complete: (data) => api.completeInvitation(data),
        noun: 'Einladungslink',
        expiredHint: 'Bitte fordern Sie einen neuen Link an.',
    },
    registration: {
        check: (token) => api.checkRegistration(token),
        complete: (data) => api.completeRegistration(data),
        noun: 'Link',
        expiredHint: 'Bitte registriere dich erneut.',
    },
};

/**
 * Turns the link of the API into an absolute address (the server may send a relative one).
 *
 * @param {string} link The link of the API, e.g. `?invitation=abc`.
 * @returns {string} The absolute address.
 */
function absoluteLink(link) {
    return new URL(link, window.location.href.split('#')[0].split('?')[0]).href;
}

/**
 * Formats a moment for the display.
 *
 * @param {string} isoDate ISO 8601 date and time.
 * @returns {string} E.g. `06.12.2026, 11:15`.
 */
function formatMoment(isoDate) {
    return new Date(isoDate).toLocaleString('de-CH', { dateStyle: 'medium', timeStyle: 'short' });
}

/**
 * Shows the page behind an invitation link.
 *
 * @param {{showView: Function, setMessage: Function}} ctx Application helpers.
 * @param {string} token Token of the link (kept in memory only, never in the address).
 * @param {{onActivated: Function, onUsed: Function}} hooks Called after the password is set, or when the link was already used.
 * @param {object} [flow] Endpoints and words of the link; the invitation link by default (see `FLOWS`).
 * @returns {Promise<void>}
 */
export async function renderInvitationPage(ctx, token, hooks, flow = FLOWS.invitation) {
    await ctx.showView('invitation');

    const form = document.getElementById('invitation-form');
    const problem = (text) => {
        document.getElementById('invitation-checking').hidden = true;
        form.hidden = true;
        document.getElementById('invitation-problem').hidden = false;
        document.getElementById('invitation-problem-text').textContent = text;
    };

    let status;
    try {
        status = await flow.check(token);
    } catch (error) {
        problem(`Der ${flow.noun} konnte nicht geprüft werden. Bitte versuche es später erneut.`);
        return;
    }
    if (status === 'used') {
        hooks.onUsed();
        return;
    }
    if (status === 'expired') {
        problem(`Dieser ${flow.noun} ist abgelaufen. ${flow.expiredHint}`);
        return;
    }
    if (status !== 'valid') {
        problem(`Dieser ${flow.noun} ist ungültig.`);
        return;
    }

    document.getElementById('invitation-checking').hidden = true;
    form.hidden = false;
    document.getElementById('invitation-password').focus();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('invitation-error', null);
        form.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
        const data = {
            token,
            password: document.getElementById('invitation-password').value,
            passwordRepeat: document.getElementById('invitation-repeat').value,
        };
        const email = document.getElementById('invitation-email').value.trim();
        if (email !== '') {
            data.email = email;
        }
        try {
            const result = await flow.complete(data);
            if (!passkeysSupported()) {
                hooks.onActivated(result);
                return;
            }
            offerPasskey(ctx, form, result, hooks, data.password);
        } catch (error) {
            if (!(error instanceof ApiError)) {
                ctx.setMessage('invitation-error', 'Speichern fehlgeschlagen');
                return;
            }
            if (error.status === 410 || error.status === 403 || error.status === 404) {
                problem(error.message);
                return;
            }
            // A person without e-mail address has to enter one.
            if (error.errors.some((item) => item.field === 'email')) {
                document.getElementById('invitation-email-field').hidden = false;
            }
            let shownAtField = false;
            error.errors.forEach(({ field, message }) => {
                const element = form.querySelector(`[data-error-for="${field}"]`);
                if (element) {
                    element.textContent = message;
                    shownAtField = true;
                }
            });
            ctx.setMessage('invitation-error', shownAtField ? null : error.message);
        }
    });
}

/**
 * Offers to set up a passkey right after the password was created: one passkey, optional, the
 * person can add more in the profile. The person is already logged in at this point.
 *
 * @param {{setMessage: Function, showToast: Function}} ctx Application helpers.
 * @param {HTMLFormElement} form The password form, which is replaced by the offer.
 * @param {object} result The answer of the API (the logged-in account).
 * @param {{onActivated: Function}} hooks Called when the person leaves the page.
 * @param {string} password The password the person just set; it confirms the new passkey.
 */
function offerPasskey(ctx, form, result, hooks, password) {
    form.hidden = true;
    const offer = document.getElementById('invitation-passkey');
    offer.hidden = false;
    const roles = result?.user?.roles ?? [];
    document.getElementById('invitation-passkey-required').hidden = !(roles.includes('admin') || roles.includes('office') || roles.includes('finance') || roles.includes('js_coordinator') || roles.includes('sports_manager') || roles.includes('communication'));

    const finish = () => hooks.onActivated(result);
    document.getElementById('invitation-passkey-skip').addEventListener('click', finish);
    document.getElementById('invitation-passkey-add').addEventListener('click', async () => {
        ctx.setMessage('invitation-passkey-error', null);
        try {
            const { options } = await api.passkeyOptions(password);
            const credential = await createPasskey(options);
            await api.addPasskey(credential, document.getElementById('invitation-passkey-label').value.trim(), password);
            ctx.showToast('Passkey hinzugefügt.');
            finish();
        } catch (error) {
            ctx.setMessage(
                'invitation-passkey-error',
                error instanceof ApiError
                    ? error.message
                    : 'Der Passkey wurde nicht angelegt (abgebrochen oder fehlgeschlagen). Du kannst es erneut versuchen oder später im Profil nachholen.',
            );
        }
    });
}

/**
 * Renders the invitation of a stored natural person into a container: the link
 * right after it was created, otherwise the status, and a button for a new link.
 *
 * The link itself is shown only in the answer that creates it; after leaving the
 * page only the status can be read.
 *
 * @param {{setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @param {HTMLElement} host The container.
 * @param {{id: string, displayName: string}} person The person.
 * @param {{link: string, validUntil: string}|null} created The invitation that was just created, if any.
 * @param {boolean} canReadStatus Whether the status may be read (admin and Geschäftsstelle; a coach only sees what it creates).
 * @returns {Promise<void>}
 */
export async function renderInvitationPanel(ctx, host, person, created, canReadStatus) {
    const find = (id) => host.querySelector(`#${id}`);
    const showError = (message) => {
        find('invitation-panel-error').textContent = message ?? '';
        find('invitation-panel-error').hidden = !message;
    };
    host.innerHTML = `
        <section class="card" id="invitation-panel">
            <header class="card__header"><h2>Einladung</h2></header>
            <p class="form-error" id="invitation-panel-error" hidden></p>
            <div id="invitation-panel-link" hidden>
                <p>Gib diesen Link an ${ctx.escapeHtml(person.displayName)} weiter. Damit legt die Person ihr Passwort selbst an.
                   Der Link ist <strong>einmalig</strong> verwendbar und wird nur jetzt angezeigt.</p>
                <div class="field">
                    <span class="field-label" id="invitation-link-label-${ctx.escapeHtml(person.id)}">Einladungslink</span>
                    <p class="static-value invitation-link" id="invitation-link-field" aria-labelledby="invitation-link-label-${ctx.escapeHtml(person.id)}"></p>
                </div>
                <p class="hint" id="invitation-valid-until"></p>
                <div class="actions">
                    <button type="button" class="button" id="invitation-copy">Link kopieren</button>
                    <button type="button" class="button" id="invitation-send" ${person.email || (person.guardians ?? []).length > 0 ? '' : 'hidden'}>Einladung per E-Mail senden</button>
                </div>
            </div>
            <p class="hint" id="invitation-status"></p>
            <div class="actions">
                <button type="button" class="button" id="invitation-renew">Neuen Einladungslink erzeugen</button>
            </div>
        </section>`;

    const showLink = (invitation) => {
        find('invitation-panel-link').hidden = false;
        find('invitation-link-field').textContent = absoluteLink(invitation.link);
        find('invitation-valid-until').textContent = `Gültig bis ${formatMoment(invitation.validUntil)}.`;
        find('invitation-status').textContent = '';
    };

    if (created) {
        showLink(created);
    } else if (canReadStatus) {
        try {
            const status = await api.invitationStatus(person.id);
            const text = STATUS_TEXT[status.status] ?? '';
            find('invitation-status').textContent = status.status === 'valid' && status.validUntil
                ? `${text} Gültig bis ${formatMoment(status.validUntil)}. Der Link selbst wird nicht erneut angezeigt.`
                : text;
        } catch (error) {
            showError(error instanceof ApiError ? error.message : 'Status konnte nicht geladen werden');
        }
    }

    find('invitation-copy').addEventListener('click', async () => {
        const field = find('invitation-link-field');
        window.getSelection()?.selectAllChildren(field);
        try {
            await navigator.clipboard.writeText(field.textContent);
            ctx.showToast('Link kopiert.');
        } catch (error) {
            ctx.showToast('Bitte den markierten Link von Hand kopieren.');
        }
    });

    find('invitation-send').addEventListener('click', async () => {
        showError(null);
        try {
            const result = await api.sendInvitationEmail(person.id, find('invitation-link-field').textContent);
            ctx.showToast(`Einladung an ${result.to} vorgemerkt. Der Link bleibt hier sichtbar.`);
        } catch (error) {
            showError(error instanceof ApiError ? error.message : 'Die Einladung konnte nicht gesendet werden');
        }
    });

    find('invitation-renew').addEventListener('click', async () => {
        showError(null);
        try {
            showLink(await api.createInvitation(person.id));
            ctx.showToast('Neuer Einladungslink erzeugt. Frühere Links sind ungültig.');
        } catch (error) {
            showError(error instanceof ApiError ? error.message : 'Link konnte nicht erzeugt werden');
        }
    });
}
