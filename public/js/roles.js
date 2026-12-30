/**
 * Tab «Rollen» of the person form: assigns the roles of a person. Admins change every role and the account,
 * the Geschäftsstelle gives and takes «Coach», «Sportchefin» and «Helferkoordinatorin» only.
 */

import { api, ApiError } from './api.js';

/**
 * Renders the roles tab for a stored natural person (several roles possible).
 *
 * @param {{setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @param {object} person The stored person.
 * @returns {Promise<void>}
 */
export async function renderPersonRoles(ctx, person) {
    const host = document.createElement('div');
    host.innerHTML = await (await fetch(new URL('views/person-roles.html', document.baseURI), { cache: 'no-cache' })).text();
    document.getElementById('panel-roles').appendChild(host);

    const rolesHost = document.getElementById('account-roles');
    const details = document.getElementById('account-details');
    const form = document.getElementById('person-roles-form');

    /** Whether the signed-in person may change the account, not only the roles. */
    let manageAccount = false;

    /**
     * Fills the form from the account.
     *
     * @param {{account: object, roles: Array<{value: string, label: string}>}} data Account and roles from the API.
     */
    const fill = (data) => {
        const { account, availableRoles, canManageAccount } = data;
        manageAccount = canManageAccount;
        details.hidden = !canManageAccount;
        document.getElementById('account-reset-card').hidden = !canManageAccount;
        document.getElementById('account-rights-hint').textContent = canManageAccount
            ? ''
            : 'Du vergibst die Rollen Coach, Sportchefin und Helferkoordinatorin. Die übrigen Rollen und das Konto ändern nur Admins.';
        rolesHost.innerHTML = availableRoles.map((role) => `<label class="switch">
                <input type="checkbox" id="account-role-${role.value}" name="roles" value="${role.value}"
                    ${account.roles.includes(role.value) ? 'checked' : ''}> ${ctx.escapeHtml(role.label)}
            </label>`).join('<br>');
        document.getElementById('account-active').checked = account.active;
        document.getElementById('account-password').value = '';
        document.getElementById('account-unlink').checked = false;
        document.getElementById('account-microsoft').hidden = !account.microsoftLinked;
        document.getElementById('account-password-hint').textContent = account.hasPassword
            ? 'Ein Passwort ist gesetzt. Leer lassen, um es nicht zu ändern (mindestens 12 Zeichen).'
            : 'Kein Passwort gesetzt: Die Person legt es über den Einladungslink selbst an. Ein Passwort setzen nur im Support-Fall (mindestens 12 Zeichen).';
        document.getElementById('account-email-hint').textContent = person.email
            ? `Anmeldung mit der E-Mail-Adresse ${person.email}.`
            : 'Ohne E-Mail-Adresse bei der Person kann kein Konto angelegt werden (bei der Aktivierung über den Einladungslink gibt die Person sie an).';
    };

    /** The roles that are ticked. */
    const selectedRoles = () => Array.from(rolesHost.querySelectorAll('input:checked')).map((box) => box.value);

    try {
        fill(await api.personAccount(person.id));
    } catch (error) {
        ctx.setMessage('person-roles-error', error instanceof ApiError ? error.message : 'Rollen konnten nicht geladen werden');
        form.hidden = true;
        return;
    }

    document.getElementById('account-reset').addEventListener('click', async () => {
        ctx.setMessage('account-reset-error', null);
        if (!window.confirm(`Zugang von ${person.displayName} wirklich zurücksetzen? Passwort und Passkeys werden entfernt.`)) {
            return;
        }
        try {
            const result = await api.resetPersonAccess(person.id);
            const link = result.invitation.link;
            document.getElementById('account-reset-link').textContent = /^https?:/.test(link) ? link : new URL(link, document.baseURI).href;
            document.getElementById('account-reset-result').hidden = false;
            fill(await api.personAccount(person.id));
            ctx.showToast('Zugang zurückgesetzt. Den Link persönlich weitergeben.');
        } catch (error) {
            ctx.setMessage('account-reset-error', error instanceof ApiError ? error.message : 'Zurücksetzen fehlgeschlagen');
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('person-roles-error', null);
        form.querySelectorAll('[data-error-for]').forEach((element) => {
            element.textContent = '';
        });
        try {
            fill(await api.updatePersonAccount(person.id, {
                roles: selectedRoles(),
                ...(manageAccount ? {
                    active: document.getElementById('account-active').checked,
                    password: document.getElementById('account-password').value,
                    unlinkMicrosoft: document.getElementById('account-unlink').checked,
                } : {}),
            }));
            ctx.showToast('Rollen gespeichert.');
        } catch (error) {
            if (!(error instanceof ApiError)) {
                ctx.setMessage('person-roles-error', 'Speichern fehlgeschlagen');
                return;
            }
            ctx.setMessage('person-roles-error', error.message);
            error.errors.forEach(({ field, message }) => {
                const element = form.querySelector(`[data-error-for="${field}"]`);
                if (element) {
                    element.textContent = message;
                }
            });
        }
    });
}
