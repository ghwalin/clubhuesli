/**
 * «Mein Profil»: the logged-in person edits the own personal data, changes the e-mail
 * address and the password, manages the passkeys and reads the group memberships (read-only).
 * This is the basic access that needs no role. Only the own data is shown; the API has no person id.
 */

import { api, ApiError } from './api.js';
import { createPasskey, passkeysSupported } from './webauthn.js';
import { renderChildren } from './children.js';
import { renderSensitive } from './sensitive.js';

/**
 * Renders the profile page.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function, formatDate: Function}} ctx Application helpers.
 * @param {{onEmailChanged: Function}} hooks Called with the new account data after the e-mail address changed.
 * @returns {Promise<void>}
 */
export async function renderProfile(ctx, hooks) {
    await ctx.showView('profile');

    /**
     * Removes the field messages of a form.
     *
     * @param {HTMLElement} scope The form.
     */
    const clearErrors = (scope) => scope.querySelectorAll('[data-error-for]').forEach((element) => {
        element.textContent = '';
    });

    /**
     * Shows the errors of the API at the fields and in the message of a form.
     *
     * @param {unknown} error The error.
     * @param {HTMLElement} form The form.
     * @param {string} messageId Id of the message element of the form.
     */
    const showError = (error, form, messageId) => {
        if (!(error instanceof ApiError)) {
            ctx.setMessage(messageId, 'Speichern fehlgeschlagen');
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
        ctx.setMessage(messageId, shownAtField ? null : error.message);
    };

    /**
     * Formats an ISO date (YYYY-MM-DD) as DD.MM.YYYY.
     *
     * @param {string|null|undefined} iso The ISO date.
     *
     * @returns {string} The formatted date, or an empty string.
     */
    const formatDate = (iso) => {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso ?? '');
        return match ? `${match[3]}.${match[2]}.${match[1]}` : '';
    };

    /**
     * Converts DD.MM.YYYY to an ISO date; an empty input stays empty.
     *
     * @param {string} text The input.
     *
     * @returns {string|null} The ISO date, '' for an empty input or null when the format is wrong.
     */
    const parseDate = (text) => {
        if (text === '') {
            return '';
        }
        const match = /^(\d{1,2})\.(\d{1,2})\.(\d{4})$/.exec(text);
        return match ? `${match[3]}-${match[2].padStart(2, '0')}-${match[1].padStart(2, '0')}` : null;
    };

    /** Fields of the personal data: form field id → key in the profile. */
    const personalFields = {
        'profile-first-name': 'firstName',
        'profile-last-name': 'lastName',
        'profile-birth-date': 'birthDate',
        'profile-address': 'address',
        'profile-zip': 'zip',
        'profile-city': 'city',
        'profile-country': 'country',
        'profile-phone': 'phone',
        'profile-contact-email': 'contactEmail',
    };

    /**
     * Fills the form of the personal data.
     *
     * @param {object} profile The profile of the API.
     */
    const fillPersonal = (profile) => {
        document.getElementById('profile-personal-card').hidden = profile.personal === null || profile.personal === undefined;
        Object.entries(personalFields).forEach(([id, key]) => {
            const source = key === 'firstName' || key === 'lastName' ? profile : (profile.personal ?? {});
            document.getElementById(id).value = key === 'birthDate' ? formatDate(source[key]) : (source[key] ?? '');
        });
        document.getElementById('profile-personal-password').value = '';
        document.getElementById('profile-personal-password-field').hidden = !profile.hasPassword;
        document.getElementById('profile-personal-passkey-hint').hidden = profile.hasPassword;
        fillDetails(profile.details);
    };

    /** Labels of the read-only details: key in the profile → label. */
    const detailLabels = {
        personNumber: 'Personennummer',
        jsNumber: 'J+S-Nummer',
        licenseNumber: 'Lizenznummer',
        photoConsent: 'Foto-Einwilligung',
    };

    /**
     * Shows person number, J+S number and photo consent (read-only). AHV number and note are never sent.
     *
     * @param {object|null|undefined} details The details of the profile.
     */
    const fillDetails = (details) => {
        const list = document.getElementById('profile-details');
        const rows = Object.entries(detailLabels)
            .filter(([key]) => details && details[key] !== undefined && details[key] !== null && details[key] !== '')
            .map(([key, label]) => {
                const value = key === 'photoConsent' ? (details[key] ? 'ja' : 'nein') : String(details[key]);
                return `<dt>${ctx.escapeHtml(label)}</dt><dd>${ctx.escapeHtml(value)}</dd>`;
            });
        list.innerHTML = rows.join('');
        list.hidden = rows.length === 0;
    };

    /**
     * Fills the page from the profile.
     *
     * @param {object} profile The profile of the API.
     */
    let current = null;
    const fill = (profile) => {
        document.getElementById('profile-name').textContent = profile.displayName;
        document.getElementById('profile-roles').textContent = profile.roleLabels.join(', ') || 'keine (Basiszugang)';
        fillPersonal(profile);
        current = profile;
        renderSensitive(ctx, document.getElementById('profile-sensitive'), profile.sensitive, {
            hasPassword: profile.hasPassword,
            hasPasskey: profile.passkeys.length > 0,
            freshLogin: profile.freshLogin,
        });
        document.getElementById('profile-email').value = profile.email ?? '';
        document.getElementById('profile-email-display').textContent = profile.email ?? '';
        document.getElementById('profile-microsoft').hidden = !profile.microsoftLinked;
        document.getElementById('profile-credentials').hidden = profile.microsoftLinked;
        document.getElementById('profile-tab-credentials').hidden = profile.microsoftLinked;
        const required = document.getElementById('profile-passkey-required');
        required.hidden = !profile.passkeyRequiredUntil;
        required.textContent = profile.passkeyRequiredUntil
            ? `Für deine Rolle ist ein Passkey oder die Microsoft-Anmeldung nötig. Bitte richte bis ${new Date(profile.passkeyRequiredUntil).toLocaleDateString('de-CH')} einen Passkey ein; danach ist die Anmeldung mit dem Passwort nicht mehr möglich.`
            : '';
        const readonly = document.getElementById('profile-email-readonly');
        readonly.hidden = !profile.microsoftLinked;
        readonly.textContent = profile.microsoftLinked ? `E-Mail-Adresse: ${profile.email}` : '';
        document.getElementById('profile-current-password-field').hidden = !profile.hasPassword;
        document.getElementById('profile-password-fresh').hidden = profile.hasPassword;
        document.getElementById('profile-password-state').textContent = profile.hasPassword
            ? ''
            : 'Es ist noch kein Passwort gesetzt. Die Anmeldung läuft über Passkey.';
        document.getElementById('profile-passkey-confirm').hidden = !profile.hasPassword;
        document.getElementById('profile-passkey-fresh').hidden = profile.hasPassword;
        document.getElementById('profile-passkey-table').hidden = profile.passkeys.length === 0;
        document.getElementById('profile-passkeys').innerHTML = profile.passkeys.map((passkey) => `<tr>
            <td data-label="Bezeichnung">${ctx.escapeHtml(passkey.label ?? 'Passkey')}</td>
            <td data-label="Angelegt">${ctx.escapeHtml(passkey.createdAt.slice(0, 10))}</td>
            <td data-label="Zuletzt verwendet">${passkey.lastUsedAt ? ctx.escapeHtml(passkey.lastUsedAt.slice(0, 10)) : '–'}</td>
            <td class="table__actions"><button type="button" class="button button--small button--danger" data-remove="${passkey.id}">Entfernen</button></td>
        </tr>`).join('');
        document.querySelectorAll('#profile-passkeys [data-remove]').forEach((button) => button.addEventListener('click', async () => {
            ctx.setMessage('profile-passkey-error', null);
            try {
                fill((await api.removePasskey(button.dataset.remove, passkeyPassword())).profile);
                document.getElementById('profile-passkey-password').value = '';
                ctx.showToast('Passkey entfernt.');
            } catch (error) {
                ctx.setMessage('profile-passkey-error', error instanceof ApiError ? error.message : 'Entfernen fehlgeschlagen');
            }
        }));
    };

    /**
     * Shows one tab of the profile and hides the panels of the others.
     *
     * @param {string} name Name of the tab: personal, groups or credentials.
     */
    const selectTab = (name) => {
        document.querySelectorAll('#profile-tabs [data-profile-tab]').forEach((tab) => {
            tab.setAttribute('aria-selected', String(tab.dataset.profileTab === name));
        });
        document.querySelectorAll('[data-profile-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.profilePanel !== name;
        });
    };
    document.querySelectorAll('#profile-tabs [data-profile-tab]').forEach((tab) => {
        tab.addEventListener('click', () => selectTab(tab.dataset.profileTab));
    });

    try {
        fill((await api.profile()).profile);
        void renderChildren(ctx, document.getElementById('profile-tab-children'), document.getElementById('profile-panel-children'), () => current);
        selectTab(document.getElementById('profile-personal-card').hidden ? 'groups' : 'personal');
    } catch (error) {
        ctx.setMessage('profile-error', error instanceof ApiError ? error.message : 'Profil konnte nicht geladen werden');
        return;
    }

    // The calendar subscription: create, renew and revoke the secret link.
    const showCalendarState = (feed) => {
        document.getElementById('profile-calendar-state').textContent = feed.exists
            ? `Du hast einen Kalender-Link (erzeugt am ${new Date(feed.createdAt.replace(' ', 'T') + 'Z').toLocaleDateString('de-CH')}).`
            : 'Du hast noch keinen Kalender-Link.';
        document.getElementById('profile-calendar-create').textContent = feed.exists ? 'Neuen Link erzeugen' : 'Link erzeugen';
        document.getElementById('profile-calendar-revoke').hidden = !feed.exists;
    };
    try {
        showCalendarState(await api.calendarFeed());
    } catch (error) {
        ctx.setMessage('profile-calendar-error', error instanceof ApiError ? error.message : 'Der Kalender-Link konnte nicht geladen werden');
    }
    document.getElementById('profile-calendar-create').addEventListener('click', async () => {
        ctx.setMessage('profile-calendar-error', null);
        const renew = !document.getElementById('profile-calendar-revoke').hidden;
        if (renew && !window.confirm('Der bisherige Link funktioniert danach nicht mehr. Neuen Link erzeugen?')) {
            return;
        }
        try {
            const feed = await api.createCalendarFeed();
            document.getElementById('profile-calendar-url').value = feed.webcalUrl;
            document.getElementById('profile-calendar-open').href = feed.webcalUrl;
            document.getElementById('profile-calendar-link').hidden = false;
            showCalendarState(feed);
        } catch (error) {
            ctx.setMessage('profile-calendar-error', error instanceof ApiError ? error.message : 'Der Link konnte nicht erzeugt werden');
        }
    });
    document.getElementById('profile-logout-all').addEventListener('click', async () => {
        ctx.setMessage('profile-logout-all-error', null);
        if (!window.confirm('Du wirst auf allen Geräten abgemeldet, auch auf diesem. Fortfahren?')) {
            return;
        }
        try {
            await api.logoutAll();
            hooks.onSignedOutEverywhere?.();
        } catch (error) {
            ctx.setMessage('profile-logout-all-error', error instanceof ApiError ? error.message : 'Das Abmelden ist fehlgeschlagen');
        }
    });
    document.getElementById('profile-calendar-revoke').addEventListener('click', async () => {
        ctx.setMessage('profile-calendar-error', null);
        if (!window.confirm('Der Link funktioniert danach nicht mehr. Dein Kalender zeigt dann keine Termine mehr an. Link widerrufen?')) {
            return;
        }
        try {
            await api.revokeCalendarFeed();
            document.getElementById('profile-calendar-link').hidden = true;
            document.getElementById('profile-calendar-url').value = '';
            showCalendarState({ exists: false, createdAt: null });
        } catch (error) {
            ctx.setMessage('profile-calendar-error', error instanceof ApiError ? error.message : 'Der Link konnte nicht widerrufen werden');
        }
    });
    document.getElementById('profile-calendar-copy').addEventListener('click', async () => {
        const field = document.getElementById('profile-calendar-url');
        field.select();
        try {
            await navigator.clipboard.writeText(field.value);
            ctx.showToast('Link kopiert.');
        } catch (error) {
            document.execCommand('copy');
        }
    });

    // The group memberships of the current season, read-only.
    try {
        const { memberships, derived } = await api.myMemberships();
        const roleLabels = { PLAYER: 'Spielerin', COACH: 'Coach', MEMBER: 'Mitglied' };
        const rows = [
            ...memberships.map((item) => `<li>${ctx.escapeHtml(item.groupName)} <span class="hint">– ${ctx.escapeHtml(roleLabels[item.role] ?? item.role)}</span></li>`),
            ...derived.map((item) => `<li>${ctx.escapeHtml(item.groupName)} <span class="hint">– über ${ctx.escapeHtml((item.via ?? []).join(', '))}</span></li>`),
        ];
        document.getElementById('profile-groups').innerHTML = rows.join('');
        document.getElementById('profile-groups-empty').hidden = rows.length > 0;
    } catch (error) {
        ctx.setMessage('profile-groups-error', error instanceof ApiError ? error.message : 'Gruppen konnten nicht geladen werden');
    }

    const personalForm = document.getElementById('profile-personal-form');
    personalForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors(personalForm);
        ctx.setMessage('profile-personal-error', null);
        const data = {};
        Object.entries(personalFields).forEach(([id, key]) => {
            data[key] = document.getElementById(id).value.trim();
        });
        const isoBirthDate = parseDate(data.birthDate);
        if (isoBirthDate === null) {
            personalForm.querySelector('[data-error-for="birthDate"]').textContent = 'Bitte Datum im Format TT.MM.JJJJ eingeben';
            return;
        }
        data.birthDate = isoBirthDate;
        data.currentPassword = document.getElementById('profile-personal-password').value;
        try {
            const { profile } = await api.updatePersonalData(data);
            fill(profile);
            hooks.onPersonalChanged?.(profile);
            ctx.showToast('Personalien gespeichert.');
        } catch (error) {
            showError(error, personalForm, 'profile-personal-error');
        }
    });

    const emailForm = document.getElementById('profile-email-form');
    emailForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors(emailForm);
        ctx.setMessage('profile-email-error', null);
        try {
            const { profile } = await api.changeEmail(
                document.getElementById('profile-email').value.trim(),
                document.getElementById('profile-email-password').value,
            );
            document.getElementById('profile-email-password').value = '';
            fill(profile);
            hooks.onEmailChanged(profile.email);
            ctx.showToast('E-Mail-Adresse gespeichert.');
        } catch (error) {
            showError(error, emailForm, 'profile-email-error');
        }
    });

    const passwordForm = document.getElementById('profile-password-form');
    passwordForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors(passwordForm);
        ctx.setMessage('profile-password-error', null);
        try {
            fill((await api.changePassword(
                document.getElementById('profile-current-password').value,
                document.getElementById('profile-new-password').value,
                document.getElementById('profile-repeat-password').value,
            )).profile);
            passwordForm.reset();
            ctx.showToast('Passwort geändert. Andere Sitzungen wurden beendet.');
        } catch (error) {
            showError(error, passwordForm, 'profile-password-error');
        }
    });

    /** The current password the person typed to confirm a change of the passkeys (empty without a password). */
    const passkeyPassword = () => document.getElementById('profile-passkey-password').value;

    const passkeyForm = document.getElementById('profile-passkey-form');
    const supported = passkeysSupported();
    document.getElementById('profile-passkey-unsupported').hidden = supported;
    passkeyForm.hidden = !supported;
    passkeyForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors(passkeyForm);
        ctx.setMessage('profile-passkey-error', null);
        let answer;
        try {
            const { options } = await api.passkeyOptions(passkeyPassword());
            answer = await createPasskey(options);
        } catch (error) {
            const message = error instanceof ApiError
                ? error.message
                : (error?.name === 'InvalidStateError'
                    ? 'Auf diesem Gerät besteht bereits ein Passkey für dein Konto.'
                    : 'Der Passkey wurde nicht angelegt (abgebrochen oder fehlgeschlagen). Bitte versuche es erneut.');
            ctx.setMessage('profile-passkey-error', message);
            return;
        }
        try {
            fill((await api.addPasskey(answer, document.getElementById('profile-passkey-label').value.trim(), passkeyPassword())).profile);
            passkeyForm.reset();
            document.getElementById('profile-passkey-password').value = '';
            ctx.showToast('Passkey hinzugefügt.');
        } catch (error) {
            showError(error, passkeyForm, 'profile-passkey-error');
            if (error instanceof ApiError && error.errors.some((item) => item.field === 'credential' || item.field === 'currentPassword')) {
                ctx.setMessage('profile-passkey-error', error.message);
            }
        }
    });
}
