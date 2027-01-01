/**
 * Thin wrapper around the JSON API of the backend.
 *
 * Every method returns the parsed payload and throws an {@link ApiError} when
 * the backend answers with an error status.
 */

/** Base URL of the API, derived from the page the application was loaded from. */
const API_BASE = new URL('api/', document.baseURI);

/**
 * An error answer of the API.
 */
export class ApiError extends Error {
    /**
     * @param {number} status HTTP status code.
     * @param {string} message Message shown to the user.
     * @param {Array<{field: string, message: string}>} errors Field errors, if any.
     */
    constructor(status, message, errors = []) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
    }

    /**
     * Returns the message belonging to a single field.
     *
     * @param {string} field Name of the field.
     * @returns {string|null} The message, or null when the field is fine.
     */
    messageFor(field) {
        const error = this.errors.find((item) => item.field === field);
        return error ? error.message : null;
    }
}

/**
 * The access token (JWT, 10 minutes). It lives only in this variable, never in LocalStorage or a cookie; the long-lived
 * refresh token is an `HttpOnly` cookie that the script cannot read.
 *
 * @type {{value: string|null, expiresAt: number}}
 */
const token = { value: null, expiresAt: 0 };

/** Seconds before the expiry in which the token is renewed in advance. */
const RENEW_AHEAD_MS = 30000;

/** @type {Promise<boolean>|null} The renewal in progress, shared by all requests of this tab. */
let renewal = null;

/** @type {(() => void)|null} Called when the sign-in ended and could not be renewed. */
let onSignedOutHandler = null;

/** Tells the other tabs that the account was signed out. */
const channel = 'BroadcastChannel' in window ? new BroadcastChannel('clubadmin-auth') : null;

/**
 * Forgets the access token.
 */
function dropToken() {
    token.value = null;
    token.expiresAt = 0;
}

/**
 * Takes over the access token of an answer (login, refresh, change of the password …).
 *
 * @param {any} payload The parsed answer.
 */
function takeToken(payload) {
    if (payload !== null && typeof payload === 'object' && typeof payload.accessToken === 'string') {
        token.value = payload.accessToken;
        token.expiresAt = Date.now() + (Number(payload.expiresIn) || 600) * 1000;
    }
}

/**
 * Exchanges the refresh cookie for a new access token. Parallel calls share one request; across tabs a lock
 * makes them take turns, so that the second one already finds the rotated cookie.
 *
 * @returns {Promise<boolean>} True when a new access token is available.
 */
function renew() {
    renewal ??= (async () => {
        const run = async () => {
            try {
                const response = await fetch(new URL('auth/refresh', API_BASE), {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'clubadmin' },
                    credentials: 'same-origin',
                });
                if (!response.ok) {
                    return false;
                }
                takeToken(await response.json());
                return token.value !== null;
            } catch (cause) {
                return false;
            }
        };
        return navigator.locks ? navigator.locks.request('clubadmin-refresh', run) : run();
    })().finally(() => {
        renewal = null;
    });
    return renewal;
}

/**
 * Handles the end of the sign-in: forgets the token and tells the application.
 *
 * @param {boolean} broadcast Whether the other tabs are told as well.
 */
function signedOut(broadcast) {
    dropToken();
    if (broadcast) {
        channel?.postMessage('signed-out');
    }
    onSignedOutHandler?.();
}

channel?.addEventListener('message', (event) => {
    if (event.data === 'signed-out') {
        signedOut(false);
    }
});

/**
 * Sends a request to the API.
 *
 * With an access token the header `Authorization: Bearer` is set. When the answer is `401`, the token is renewed once
 * and the request repeated; if that fails too, the sign-in is over.
 *
 * @param {string} path Path below the API root, e.g. `persons/5`.
 * @param {{method?: string, body?: unknown, query?: Record<string, string>}} options Request options.
 * @param {boolean} retried Whether this is the repetition after a renewal.
 * @returns {Promise<any>} The parsed payload; null for an empty answer.
 * @throws {ApiError} When the backend answers with an error status.
 */
async function request(path, options = {}, retried = false) {
    if (!retried && token.value !== null && Date.now() > token.expiresAt - RENEW_AHEAD_MS) {
        await renew();
    }
    const url = new URL(path, API_BASE);
    Object.entries(options.query ?? {}).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') {
            url.searchParams.set(key, value);
        }
    });

    const init = {
        method: options.method ?? 'GET',
        // The custom header protects the cookie-based endpoints (`auth/refresh`, `auth/logout`) against forged requests.
        headers: { Accept: 'application/json', 'X-Requested-With': 'clubadmin' },
        credentials: 'same-origin',
    };
    if (token.value !== null) {
        init.headers.Authorization = `Bearer ${token.value}`;
    }
    if (options.body !== undefined) {
        init.headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(options.body);
    }

    let response;
    try {
        response = await fetch(url, init);
    } catch (cause) {
        throw new ApiError(0, 'Server nicht erreichbar');
    }

    if (response.status === 204) {
        return null;
    }

    if (options.binary && response.ok) {
        return response.blob();
    }

    let payload = null;
    const text = await response.text();
    if (text !== '') {
        try {
            payload = JSON.parse(text);
        } catch (cause) {
            throw new ApiError(response.status, 'Unerwartete Antwort des Servers');
        }
    }

    if (response.status === 401 && !retried && !path.startsWith('auth/') && token.value !== null) {
        // The access token ran out (or was revoked): one renewal, then the request again.
        if (await renew()) {
            return request(path, options, true);
        }
        signedOut(true);
    }
    if (response.ok) {
        takeToken(payload);
    }
    if (!response.ok) {
        throw new ApiError(
            response.status,
            payload?.error ?? 'Unerwarteter Fehler',
            payload?.errors ?? [],
        );
    }

    return payload;
}

export const api = {
    /**
     * Loads the groups the logged-in person may write to.
     *
     * @returns {Promise<Array<{id: string, name: string, childIds: Array<string>}>>} The groups.
     */
    async groupMailGroups() {
        return (await request('group-mails/groups')).groups;
    },

    /**
     * @returns {Promise<Array<{address: string, invalid: boolean, persons: Array<{id: string, name: string}>}>>} All e-mail addresses.
     */
    async emailAddresses() {
        return (await request('email-addresses')).addresses;
    },

    /**
     * Marks an address as invalid or valid again.
     *
     * @param {string} address The address.
     * @param {boolean} invalid Whether it is invalid.
     * @returns {Promise<object>} The stored state.
     */
    markEmailAddress(address, invalid) {
        return request('email-addresses', { method: 'PUT', body: { address, invalid } });
    },

    /**
     * @returns {Promise<{persons: Array<object>, log: Array<object>}>} The persons of the data check and what happened.
     */
    dataChecks() {
        return request('data-checks');
    },

    /**
     * @returns {Promise<{sent: number}>} Number of persons written to.
     */
    startDataCheck() {
        return request('data-checks/start', { method: 'POST' });
    },

    /**
     * @param {string} personId Id of the person.
     * @param {string} action `send`, `anonymize` or `reject`.
     * @returns {Promise<object>} The confirmation.
     */
    actOnDataCheck(personId, action) {
        return request(`data-checks/${personId}/${action}`, { method: 'POST' });
    },

    /**
     * @param {string} token Token of the link.
     * @returns {Promise<{data: object, contact: string}>} The contact data behind the link and where changes are sent.
     */
    viewDataCheck(token) {
        return request('data-check/view', { method: 'POST', body: { token } });
    },

    /**
     * @param {{token: string, answer: string}} answer The answer: `confirmed`, `change` or `delete`.
     * @returns {Promise<object>} The stored answer.
     */
    answerDataCheck(answer) {
        return request('data-check/answer', { method: 'POST', body: answer });
    },

    /**
     * Loads who would receive a mail to groups.
     *
     * @param {Array<string>} groupIds Ids of the groups.
     * @param {boolean} includeFormer Whether to include members whose exit date has passed.
     * @returns {Promise<{recipients: Array<{key: string, names: Array<string>, exitDates: Array<?string>}>, unreachable: Array<string>}>} The preview.
     */
    groupMailRecipients(groupIds, includeFormer) {
        return request('group-mails/recipients', { method: 'POST', body: { groupIds, includeFormer } });
    },

    /**
     * Tells what the answer link of a reminder is for.
     *
     * @param {string} token Token of the link.
     * @returns {Promise<{name: string, teamName: string, event: object, myStatus: string}>}
     */
    async checkRsvp(token) {
        return request('rsvp/check', { method: 'POST', body: { token } });
    },

    /**
     * Answers an event with the link of a reminder.
     *
     * @param {{token: string, status: string, reason?: string, comment?: string}} answer The answer.
     * @returns {Promise<{myStatus: string}>}
     */
    async answerRsvp(answer) {
        return request('rsvp', { method: 'POST', body: answer });
    },

    /**
     * @param {string} teamId Id of the team.
     * @returns {Promise<number[]>} Days before an event on which the team reminds.
     */
    async reminders(teamId) {
        return (await request(`teams/${teamId}/reminders`)).days;
    },

    /**
     * @param {string} teamId Id of the team.
     * @param {string} days Text like «10, 5»; empty switches the reminders off.
     * @returns {Promise<number[]>} The stored days.
     */
    async updateReminders(teamId, days) {
        return (await request(`teams/${teamId}/reminders`, { method: 'PUT', body: { days } })).days;
    },

    /**
     * Queues a mail to groups.
     *
     * @param {{groupIds: Array<string>, subject: string, html: string, attachments: Array<{name: string, type: string, content: string}>}} mail The mail.
     * @returns {Promise<{recipients: number}>} The number of recipients.
     */
    sendGroupMail(mail) {
        return request('group-mails', { method: 'POST', body: mail });
    },

    /**
     * Loads the log of the group mails.
     *
     * @returns {Promise<Array<object>>} The mails with their delivery status.
     */
    async groupMails() {
        return (await request('group-mails')).mails;
    },

    /**
     * Loads one entry of the log with its text.
     *
     * @param {string} id Id of the mail.
     * @returns {Promise<object>} The mail.
     */
    async groupMail(id) {
        return (await request(`group-mails/${id}`)).mail;
    },

    /**
     * Downloads a PDF export of a group.
     *
     * @param {string} groupId Id of the group.
     * @param {'members'|'datasheets'} kind Member list or data sheets of the players.
     * @param {{seasonId?: string, personId?: string}} [query] Season (default: current) and one player only.
     * @returns {Promise<Blob>} The PDF.
     */
    async groupPdf(groupId, kind, query = {}) {
        return request(`groups/${groupId}/${kind}.pdf`, { query, binary: true });
    },

    /**
     * Registers what happens when the sign-in ends (refresh token expired, revoked or signed out in another tab).
     *
     * @param {() => void} handler Called without arguments.
     */
    onSignedOut(handler) {
        onSignedOutHandler = handler;
    },

    /**
     * Logs in with e-mail address, name and password.
     *
     * @param {string} email Login e-mail address.
     * @param {string} password Password.
     * @param {string} firstName First name.
     * @param {string} lastName Last name.
     * @returns {Promise<object>} The logged-in account.
     */
    async login(email, password, firstName, lastName) {
        const payload = await request('auth/login', { method: 'POST', body: { email, password, firstName, lastName } });
        return payload.user;
    },

    /**
     * Returns the profile of the logged-in person.
     *
     * @returns {Promise<{profile: object}>} The profile.
     */
    async profile() {
        return request('me/profile');
    },

    /**
     * Changes the own e-mail address.
     *
     * @param {string} email New address.
     * @param {string} currentPassword Current password for confirmation.
     * @returns {Promise<{profile: object}>} The profile.
     */
    async changeEmail(email, currentPassword) {
        return request('me/email', { method: 'PUT', body: { email, currentPassword } });
    },

    /**
     * Changes the own password.
     *
     * @param {string} currentPassword Current password.
     * @param {string} newPassword New password.
     * @param {string} newPasswordRepeat New password again.
     * @returns {Promise<{profile: object}>} The profile.
     */
    async changePassword(currentPassword, newPassword, newPasswordRepeat) {
        return request('me/password', { method: 'PUT', body: { currentPassword, newPassword, newPasswordRepeat } });
    },

    /**
     * Starts the registration of a passkey.
     *
     * @param {string} [currentPassword] The current password; without a password a fresh login confirms instead.
     * @returns {Promise<{options: object}>} Options for the device.
     */
    async passkeyOptions(currentPassword) {
        return request('me/passkeys/options', { method: 'POST', body: { currentPassword } });
    },

    /**
     * Stores the passkey the device created.
     *
     * @param {object} credential Answer of the device.
     * @param {string} label Optional name of the passkey.
     * @param {string} [currentPassword] The current password; without a password a fresh login confirms instead.
     * @returns {Promise<{profile: object}>} The profile.
     */
    async addPasskey(credential, label, currentPassword) {
        return request('me/passkeys', { method: 'POST', body: { credential, label, currentPassword } });
    },

    /**
     * Removes a passkey.
     *
     * @param {string} id Id of the passkey.
     * @param {string} [currentPassword] The current password; without a password a fresh login confirms instead.
     * @returns {Promise<{profile: object}>} The profile.
     */
    async removePasskey(id, currentPassword) {
        return request(`me/passkeys/${id}`, { method: 'DELETE', body: { currentPassword } });
    },

    /**
     * Starts a sign-in with a passkey.
     *
     * @returns {Promise<{options: object}>} Options for the device.
     */
    async passkeyLoginOptions() {
        return request('auth/passkey/options', { method: 'POST' });
    },

    /**
     * Completes the sign-in with the answer of the device.
     *
     * @param {object} credential Answer of the device.
     * @returns {Promise<object>} The logged-in account.
     */
    async passkeyLogin(credential) {
        const payload = await request('auth/passkey/verify', { method: 'POST', body: { credential } });
        return payload.user;
    },

    /**
     * Logs the current account out.
     *
     * @returns {Promise<void>}
     */
    async logout() {
        try {
            await request('auth/logout', { method: 'POST' });
        } finally {
            dropToken();
            channel?.postMessage('signed-out');
        }
    },

    /**
     * Logs the account out on all devices.
     *
     * @returns {Promise<void>}
     */
    async logoutAll() {
        try {
            await request('auth/logout/all', { method: 'POST' });
        } finally {
            dropToken();
            channel?.postMessage('signed-out');
        }
    },

    /**
     * Restores the sign-in when the page is loaded: the refresh cookie gives a new access token.
     *
     * @returns {Promise<object|null>} The account, or null when nobody is signed in.
     */
    async restore() {
        try {
            const response = await fetch(new URL('auth/refresh', API_BASE), {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'clubadmin' },
                credentials: 'same-origin',
            });
            if (response.ok) {
                const payload = await response.json();
                takeToken(payload);
                return payload.user;
            }
            return null;
        } catch (cause) {
            throw new ApiError(0, 'Server nicht erreichbar');
        }
    },

    /**
     * Returns the values the forms offer (person types, member types).
     *
     * @returns {Promise<object>} The metadata.
     */
    meta() {
        return request('meta');
    },

    /**
     * Returns the person list.
     *
     * @param {{search?: string, personType?: string}} filter Optional filter.
     * @returns {Promise<Array<object>>} The persons found.
     */
    async persons(filter = {}) {
        const payload = await request('persons', { query: filter });
        return payload.persons;
    },

    /**
     * Returns a single person including guardians and children.
     *
     * @param {number|string} id Id of the person.
     * @returns {Promise<object>} The person.
     */
    async person(id) {
        const payload = await request(`persons/${id}`);
        return payload.person;
    },

    /**
     * Returns the account (role, state) of a person; admins only.
     *
     * @param {string} id Id of the person.
     * @returns {Promise<{account: object, roles: Array<{value: string, label: string}>}>} The account and the available roles.
     */
    async personAccount(id) {
        return request(`persons/${id}/account`);
    },

    /**
     * Sets or removes the role of a person; admins only.
     *
     * @param {string} id Id of the person.
     * @param {{role: string|null, active: boolean, password: string, unlinkMicrosoft: boolean}} data The account data.
     * @returns {Promise<{account: object, roles: Array<{value: string, label: string}>}>} The saved account.
     */
    async updatePersonAccount(id, data) {
        return request(`persons/${id}/account`, { method: 'PUT', body: data });
    },

    /**
     * Creates a person.
     *
     * @param {object} person Attributes of the person.
     * @returns {Promise<object>} The created person.
     */
    async createPerson(person) {
        const payload = await request('persons', { method: 'POST', body: person });
        return { ...payload.person, invitation: payload.invitation ?? null, guardianResults: payload.guardians ?? [] };
    },

    /**
     * Creates a new invitation link for a person; earlier links become invalid.
     *
     * @param {string} id Id of the person.
     * @returns {Promise<{status: string, link: string, validUntil: string}>} The invitation; the link is shown this once.
     */
    async createInvitation(id) {
        return (await request(`persons/${id}/invitation`, { method: 'POST' })).invitation;
    },

    /**
     * Lists the players whose licence needs an application.
     *
     * @param {boolean} open True for the open ones, false for those already marked as applied for.
     * @returns {Promise<Array<object>>} The rows.
     */
    async licenses(open) {
        return (await request('licenses', { query: { open: open ? '1' : '0' } })).licenses;
    },

    /**
     * Lists the «Jugend+Sport» offers.
     *
     * @returns {Promise<Array<object>>} The offers.
     */
    async jsOffers() {
        return (await request('js/offers')).offers;
    },

    /**
     * Returns the seasons and teams an offer can choose from.
     *
     * @returns {Promise<{seasons: object[], teams: object[]}>} The choices.
     */
    async jsOptions() {
        return request('js/options');
    },

    /**
     * Returns an offer with its courses and persons.
     *
     * @param {string} id Id of the offer.
     * @returns {Promise<object>} The offer.
     */
    async jsOffer(id) {
        return (await request(`js/offers/${id}`)).offer;
    },

    /**
     * Creates an offer (without id) or changes it.
     *
     * @param {string|null} id Id of the offer.
     * @param {object} data Attributes of the offer.
     * @returns {Promise<object>} The offer.
     */
    async saveJsOffer(id, data) {
        const payload = id === null
            ? await request('js/offers', { method: 'POST', body: data })
            : await request(`js/offers/${id}`, { method: 'PUT', body: data });
        return payload.offer;
    },

    /**
     * Deletes an offer in preparation.
     *
     * @param {string} id Id of the offer.
     * @returns {Promise<void>}
     */
    async deleteJsOffer(id) {
        await request(`js/offers/${id}`, { method: 'DELETE' });
    },

    /**
     * Marks an offer as registered.
     *
     * @param {string} id Id of the offer.
     * @param {string} offerNumber Number the NDS gave.
     * @returns {Promise<object>} The offer.
     */
    async registerJsOffer(id, offerNumber) {
        return (await request(`js/offers/${id}/register`, { method: 'POST', body: { offerNumber } })).offer;
    },

    /**
     * Takes a person into a course or leaves it out.
     *
     * @param {string} offerId Id of the offer.
     * @param {string} teamId Id of the team.
     * @param {string} personId Id of the person.
     * @param {boolean} included Whether the person takes part.
     * @returns {Promise<object>} The offer.
     */
    async includeInJsCourse(offerId, teamId, personId, included) {
        return (await request(`js/offers/${offerId}/courses/${teamId}/persons/${personId}`, { method: 'PUT', body: { included } })).offer;
    },

    /**
     * Returns what the J+S coordination sees of a person.
     *
     * @param {string} id Id of the person.
     * @returns {Promise<object>} The person.
     */
    async jsPerson(id) {
        return (await request(`js/persons/${id}`)).person;
    },

    /**
     * Stores AHV and J+S number of a person.
     *
     * @param {string} id Id of the person.
     * @param {{ahvNumber: string, jsNumber: string}} data The numbers.
     * @returns {Promise<object>} The person.
     */
    async saveJsPerson(id, data) {
        return (await request(`js/persons/${id}`, { method: 'PUT', body: data })).person;
    },

    /**
     * Marks the application of a licence as done.
     *
     * @param {string} id Id of the player.
     * @returns {Promise<object>} The row.
     */
    async markLicenseApplied(id) {
        return (await request(`persons/${id}/license/applied`, { method: 'POST' })).license;
    },

    /**
     * Records that a licence has been granted; the player then has an active licence.
     *
     * @param {string} id Id of the person.
     * @returns {Promise<object>} The row of the player.
     */
    async markLicenseGranted(id) {
        return (await request(`persons/${id}/license/granted`, { method: 'POST' })).license;
    },

    /**
     * Resets the access of a person (admin): removes passkeys and password and issues a new invitation link.
     *
     * @param {string} id Id of the person.
     * @returns {Promise<{invitation: {link: string, validUntil: string}, removedPasskeys: number}>} The new link.
     */
    async resetPersonAccess(id) {
        return request(`persons/${id}/access/reset`, { method: 'POST' });
    },

    /**
     * Sends the invitation of a person by e-mail (the link the client holds is handed back to the server).
     *
     * @param {string} id Id of the person.
     * @param {string} link The invitation link.
     * @returns {Promise<{queued: boolean, to: string}>} The address the mail goes to.
     */
    async sendInvitationEmail(id, link) {
        return request(`persons/${id}/invitation/send`, { method: 'POST', body: { link } });
    },

    /**
     * Reads the status of the invitation of a person (never the link).
     *
     * @param {string} id Id of the person.
     * @returns {Promise<{status: string, validUntil: string|null, createdAt: string|null, usedAt: string|null}>} The status.
     */
    async invitationStatus(id) {
        return (await request(`persons/${id}/invitation`)).invitation;
    },

    /**
     * Checks an invitation token before the form is shown.
     *
     * @param {string} token Token of the link.
     * @returns {Promise<'valid'|'expired'|'used'|'invalid'>} The state of the token.
     */
    async checkInvitation(token) {
        return (await request('auth/invitation/check', { method: 'POST', body: { token } })).status;
    },

    /**
     * Sets the password over an invitation link; the person is logged in afterwards.
     *
     * @param {{token: string, password: string, passwordRepeat: string, email?: string}} data The data of the form.
     * @returns {Promise<object>} The logged-in account.
     */
    async completeInvitation(data) {
        return (await request('auth/invitation/complete', { method: 'POST', body: data })).user;
    },

    /**
     * Registers a helper; the answer is the same whether the address and name are known or not.
     *
     * @param {{firstName: string, lastName: string, phone: string, email: string, consent: boolean, website: string}} data The form.
     * @returns {Promise<string>} The message to show.
     */
    async register(data) {
        return (await request('auth/registration', { method: 'POST', body: data })).message;
    },

    /**
     * Checks the token of a registration link before the password form is shown.
     *
     * @param {string} token Token of the link.
     * @returns {Promise<'valid'|'expired'|'used'|'invalid'>} The state of the token.
     */
    async checkRegistration(token) {
        return (await request('auth/registration/check', { method: 'POST', body: { token } })).status;
    },

    /**
     * Sets the password over a registration link: creates the person and logs in.
     *
     * @param {{token: string, password: string, passwordRepeat: string}} data The data of the form.
     * @returns {Promise<object>} The logged-in account.
     */
    async completeRegistration(data) {
        return (await request('auth/registration/complete', { method: 'POST', body: data })).user;
    },

    /**
     * Asks for the link of «Zugang vergessen»; the answer is the same whether the address has an account or not.
     *
     * @param {string} email E-Mail address of the account.
     * @returns {Promise<string>} The message to show.
     */
    async requestRecovery(email) {
        return (await request('auth/recovery', { method: 'POST', body: { email } })).message;
    },

    /**
     * Checks the token of a recovery link before the form is shown.
     *
     * @param {string} token Token of the link.
     * @returns {Promise<'valid'|'expired'|'used'|'invalid'>} The state of the token.
     */
    async checkRecovery(token) {
        return (await request('auth/recovery/check', { method: 'POST', body: { token } })).status;
    },

    /**
     * Sets the new password over a recovery link. The person is not logged in afterwards.
     *
     * @param {{token: string, password: string, passwordRepeat: string}} data The data of the form.
     * @returns {Promise<void>}
     */
    async completeRecovery(data) {
        await request('auth/recovery/complete', { method: 'POST', body: data });
    },

    /**
     * Starts the confirmation with a passkey.
     *
     * @returns {Promise<{options: object}>} Options for the device.
     */
    async confirmOptions() {
        return request('me/confirm/options', { method: 'POST', body: {} });
    },

    /**
     * Shows the sensitive data of the person or a child after a confirmation.
     *
     * @param {object} body `currentPassword` or `credential`, and `childId` for a child.
     * @returns {Promise<{values: object, token: string}>} The values and the token to save them.
     */
    async revealSensitive(body) {
        return request('me/sensitive', { method: 'POST', body });
    },

    /**
     * Saves the sensitive data.
     *
     * @param {object} body The `token`, the values and `childId` for a child.
     * @returns {Promise<{sensitive: object}>} The values, masked.
     */
    async saveSensitive(body) {
        return request('me/sensitive', { method: 'PUT', body });
    },

    /**
     * Loads the profile of a minor child.
     *
     * @param {string} id Id of the child.
     * @returns {Promise<object>} The profile.
     */
    async childProfile(id) {
        return (await request(`me/children/${id}/profile`)).profile;
    },

    /**
     * Saves the personal data of a minor child.
     *
     * @param {string} id Id of the child.
     * @param {object} data The data with `currentPassword`.
     * @returns {Promise<object>} The profile.
     */
    async saveChildProfile(id, data) {
        return (await request(`me/children/${id}/profile`, { method: 'PUT', body: data })).profile;
    },

    /**
     * Saves the own personal data (name, address, phone).
     *
     * @param {object} data Fields to change.
     * @returns {Promise<{profile: object}>} The profile.
     */
    async updatePersonalData(data) {
        return request('me/profile', { method: 'PUT', body: data });
    },

    /**
     * Reads the own group and team memberships of the current season (read-only).
     *
     * @returns {Promise<{memberships: Array<object>, derived: Array<object>}>} The memberships.
     */
    async myMemberships() {
        return request('me/memberships');
    },

    /**
     * Confirms a guardian that a coach linked.
     *
     * @param {string} id Id of the child.
     * @param {string} guardianId Id of the guardian.
     * @returns {Promise<object>} The child.
     */
    async confirmGuardian(id, guardianId) {
        return (await request(`persons/${id}/guardians/${guardianId}/confirm`, { method: 'POST', body: {} })).person;
    },

    /**
     * Updates a person.
     *
     * @param {number|string} id Id of the person.
     * @param {object} person Attributes of the person.
     * @returns {Promise<object>} The updated person.
     */
    async updatePerson(id, person) {
        const payload = await request(`persons/${id}`, { method: 'PUT', body: person });
        return { ...payload.person, guardianResults: payload.guardians ?? [] };
    },

    /**
     * Deletes a person.
     *
     * @param {number|string} id Id of the person.
     * @returns {Promise<void>}
     */
    async deletePerson(id) {
        await request(`persons/${id}`, { method: 'DELETE' });
    },

    /**
     * Replaces the guardians of a minor team member.
     *
     * @param {number|string} id Id of the team member.
     * @param {Array<number>} guardianIds Ids of the guardians.
     * @returns {Promise<object>} The updated team member.
     */
    async updateGuardians(id, guardianIds) {
        const payload = await request(`persons/${id}/guardians`, {
            method: 'PUT',
            body: { guardianIds },
        });
        return payload.person;
    },

    /* ----------------------------- seasons ----------------------------- */

    /**
     * Returns all seasons, the latest first.
     *
     * @returns {Promise<Array<object>>} The seasons.
     */
    async seasons() {
        return (await request('seasons')).seasons;
    },

    /**
     * Creates a season.
     *
     * @param {object} season Name, start date and end date.
     * @returns {Promise<object>} The created season.
     */
    async createSeason(season) {
        return (await request('seasons', { method: 'POST', body: season })).season;
    },

    /**
     * Updates a season.
     *
     * @param {number} id Id of the season.
     * @param {object} season Name, start date and end date.
     * @returns {Promise<object>} The updated season.
     */
    async updateSeason(id, season) {
        return (await request(`seasons/${id}`, { method: 'PUT', body: season })).season;
    },

    /**
     * Deletes a season that is not used.
     *
     * @param {number} id Id of the season.
     * @returns {Promise<void>}
     */
    async deleteSeason(id) {
        await request(`seasons/${id}`, { method: 'DELETE' });
    },

    /* ------------------------ helper assignments ------------------------ */

    /**
     * Lists the assignment types (Einsatzarten) of the helper assignments.
     *
     * @param {boolean} onlyActive True for the active ones only.
     * @returns {Promise<Array<object>>} The types with their groups.
     */
    async assignmentTypes(onlyActive = false) {
        return (await request('helper/assignment-types', { query: onlyActive ? { status: 'active' } : {} })).assignmentTypes;
    },

    /**
     * Creates an assignment type.
     *
     * @param {object} type Attributes of the type.
     * @returns {Promise<object>} The created type.
     */
    async createAssignmentType(type) {
        return (await request('helper/assignment-types', { method: 'POST', body: type })).assignmentType;
    },

    /**
     * Updates an assignment type.
     *
     * @param {string} id Id of the type.
     * @param {object} type Attributes of the type.
     * @returns {Promise<object>} The updated type.
     */
    async updateAssignmentType(id, type) {
        return (await request(`helper/assignment-types/${id}`, { method: 'PUT', body: type })).assignmentType;
    },

    /**
     * Deletes an assignment type that nothing refers to.
     *
     * @param {string} id Id of the type.
     * @returns {Promise<void>}
     */
    async deleteAssignmentType(id) {
        await request(`helper/assignment-types/${id}`, { method: 'DELETE' });
    },

    /**
     * Lists the event types (Anlassarten) of the helper assignments.
     *
     * @param {boolean} onlyActive True for the active ones only.
     * @returns {Promise<Array<object>>} The types with their positions.
     */
    async eventTypes(onlyActive = false) {
        return (await request('helper/event-types', { query: onlyActive ? { status: 'active' } : {} })).eventTypes;
    },

    /**
     * Creates an event type.
     *
     * @param {object} type Label, status and positions.
     * @returns {Promise<object>} The created type.
     */
    async createEventType(type) {
        return (await request('helper/event-types', { method: 'POST', body: type })).eventType;
    },

    /**
     * Updates an event type; the positions are replaced as a whole.
     *
     * @param {string} id Id of the type.
     * @param {object} type Label, status and positions.
     * @returns {Promise<object>} The updated type.
     */
    async updateEventType(id, type) {
        return (await request(`helper/event-types/${id}`, { method: 'PUT', body: type })).eventType;
    },

    /**
     * Stores a copy of an event type.
     *
     * @param {string} id Id of the original.
     * @returns {Promise<object>} The copy.
     */
    async duplicateEventType(id) {
        return (await request(`helper/event-types/${id}/duplicate`, { method: 'POST' })).eventType;
    },

    /**
     * Deletes an event type that no event uses.
     *
     * @param {string} id Id of the type.
     * @returns {Promise<void>}
     */
    async deleteEventType(id) {
        await request(`helper/event-types/${id}`, { method: 'DELETE' });
    },

    /**
     * Lists the helper events (Anlässe).
     *
     * @param {boolean} onlyUpcoming True for events from today on.
     * @returns {Promise<Array<object>>} The events with their counts.
     */
    async helperEvents(onlyUpcoming = false) {
        const from = onlyUpcoming ? new Date().toISOString().slice(0, 10) : undefined;
        return (await request('helper/events', { query: { from } })).events;
    },

    /**
     * Lists the upcoming matches that can be linked to a helper event.
     *
     * @returns {Promise<Array<object>>} The matches with team, date, time, place and `linkedEventId`/`linkedEventLabel`.
     */
    async helperGames() {
        return (await request('helper/games')).games;
    },

    /**
     * Confirms the hints about moved or cancelled matches of a helper event.
     *
     * @param {string} id Id of the event.
     * @returns {Promise<object>} The event without hints.
     */
    async acknowledgeHelperGames(id) {
        return (await request(`helper/events/${id}/games/acknowledge`, { method: 'POST' })).event;
    },

    /**
     * Returns a helper event with its shifts and assignments.
     *
     * @param {string} id Id of the event.
     * @returns {Promise<object>} The event.
     */
    async helperEvent(id) {
        return (await request(`helper/events/${id}`)).event;
    },

    /**
     * Creates a helper event and generates its assignments.
     *
     * @param {object} event Attributes of the event.
     * @returns {Promise<{event: object, warnings: Array<string>}>} The event and the warnings.
     */
    async createHelperEvent(event) {
        return request('helper/events', { method: 'POST', body: event });
    },

    /**
     * Updates a helper event.
     *
     * @param {string} id Id of the event.
     * @param {object} event Attributes of the event.
     * @returns {Promise<{event: object, warnings: Array<string>}>} The event and the warnings.
     */
    async updateHelperEvent(id, event) {
        return request(`helper/events/${id}`, { method: 'PUT', body: event });
    },

    /**
     * Deletes a helper event without registered helpers.
     *
     * @param {string} id Id of the event.
     * @returns {Promise<void>}
     */
    async deleteHelperEvent(id) {
        await request(`helper/events/${id}`, { method: 'DELETE' });
    },

    /**
     * Cancels a helper event or takes the cancellation back.
     *
     * @param {string} id Id of the event.
     * @param {boolean} cancel True to cancel, false to reactivate.
     * @param {boolean} notify False to cancel without a mail to the registered helpers.
     * @returns {Promise<object>} The event.
     */
    async setHelperEventCancelled(id, cancel, notify = true) {
        return (await request(`helper/events/${id}/${cancel ? 'cancel' : 'reactivate'}`, { method: 'POST', body: cancel ? { notify } : undefined })).event;
    },

    /**
     * Adds an assignment to a shift of an event.
     *
     * @param {string} eventId Id of the event.
     * @param {string} assignmentTypeId Id of the assignment type.
     * @param {number} shiftNumber Number of the shift.
     * @returns {Promise<object>} The event.
     */
    async addHelperAssignment(eventId, assignmentTypeId, shiftNumber) {
        return (await request(`helper/events/${eventId}/assignments`, {
            method: 'POST',
            body: { assignmentTypeId, shiftNumber },
        })).event;
    },

    /**
     * Overrides the times of an assignment.
     *
     * @param {string} id Id of the assignment.
     * @param {string} startAt Start `YYYY-MM-DDTHH:MM`.
     * @param {string} endAt End `YYYY-MM-DDTHH:MM`.
     * @returns {Promise<object>} The event.
     */
    async updateHelperAssignment(id, startAt, endAt) {
        return (await request(`helper/assignments/${id}`, { method: 'PUT', body: { startAt, endAt } })).event;
    },

    /**
     * Removes an assignment.
     *
     * @param {string} id Id of the assignment.
     * @param {boolean} confirm True when the loss of a registration is confirmed.
     * @returns {Promise<object>} The event.
     */
    async removeHelperAssignment(id) {
        return (await request(`helper/assignments/${id}`, { method: 'DELETE' })).event;
    },

    /**
     * Lists the upcoming events with their open and taken assignments (no names of other helpers).
     *
     * @returns {Promise<Array<object>>} The events with shifts and assignments.
     */
    async availableHelperAssignments(filter = {}) {
        const query = new URLSearchParams(Object.entries(filter).filter(([, value]) => value !== '' && value !== null && value !== false && value !== undefined)
            .map(([key, value]) => [key, value === true ? '1' : value])).toString();
        return (await request(`helper/available${query === '' ? '' : `?${query}`}`)).events;
    },

    /**
     * Lists the seasons and the active teams with their number of mandatory assignments.
     *
     * @param {number|string} seasonId Id of the season, empty for the current one.
     * @returns {Promise<{seasonId: number, seasons: Array<object>, teams: Array<object>}>} The seasons and the teams of the season.
     */
    async helperQuotas(seasonId = '') {
        return request(`helper/quotas?seasonId=${seasonId}`);
    },

    /**
     * Sets the number of mandatory assignments of a team.
     *
     * @param {number|string} seasonId Id of the season.
     * @param {string} groupId Id of the team.
     * @param {string|number} count The number.
     * @returns {Promise<void>}
     */
    async setHelperQuota(seasonId, groupId, count) {
        await request(`helper/quotas/${seasonId}/${groupId}`, { method: 'PUT', body: { requiredAssignments: count === '' ? null : Number(count) } });
    },

    /**
     * Overrides the number of a player.
     *
     * @param {number|string} seasonId Id of the season.
     * @param {string} personId Id of the player.
     * @param {string|number} count The number.
     * @param {string} reason Reason.
     * @returns {Promise<void>}
     */
    async overrideHelperQuota(seasonId, personId, count, reason) {
        await request(`helper/quotas/${seasonId}/players/${personId}`, { method: 'PUT', body: { requiredAssignments: Number(count), reason } });
    },

    /**
     * Removes the override of a player.
     *
     * @param {number|string} seasonId Id of the season.
     * @param {string} personId Id of the player.
     * @returns {Promise<void>}
     */
    async removeHelperQuotaOverride(seasonId, personId) {
        await request(`helper/quotas/${seasonId}/players/${personId}`, { method: 'DELETE' });
    },

    /**
     * Returns the stand of the players of a season.
     *
     * @param {number|string} seasonId Id of the season.
     * @returns {Promise<object>} `players` and `withoutCredit`.
     */
    async helperStand(seasonId) {
        return request(`helper/quotas/${seasonId}/status`);
    },

    /**
     * Returns the own stand and the stand of the own children (current season).
     *
     * @returns {Promise<Array<object>>} The players.
     */
    async myHelperStand() {
        return (await request('helper/my-status')).players;
    },

    /**
     * Sets the status of an assignment (managers).
     *
     * @param {string} id Id of the assignment.
     * @param {string} status `angemeldet`, `geleistet` or `no_show`.
     * @returns {Promise<object>} The assignment.
     */
    async setHelperAssignmentStatus(id, status) {
        return (await request(`helper/assignments/${id}/status`, { method: 'PUT', body: { status } })).assignment;
    },

    /**
     * Shows the recipients and the mail of a callout.
     *
     * @param {string} eventId Id of the event.
     * @param {object} options includeSatisfiedPlayers, includeCoaches, includeOtherHelpers, includeConflicts, overrideInterval, exclude, message.
     * @returns {Promise<object>} The preview.
     */
    async previewHelperCallout(eventId, options) {
        const query = new URLSearchParams();
        ['includeSatisfiedPlayers', 'includeCoaches', 'includeOtherHelpers', 'includeConflicts', 'overrideInterval'].forEach((key) => options[key] && query.set(key, '1'));
        if (options.exclude.length > 0) {
            query.set('exclude', options.exclude.join(','));
        }
        if (options.message) {
            query.set('message', options.message);
        }
        return request(`helper/events/${eventId}/callouts/preview?${query}`);
    },

    /**
     * Records a callout.
     *
     * @param {string} eventId Id of the event.
     * @param {object} body Options of the callout.
     * @returns {Promise<object>} The callout.
     */
    async sendHelperCallout(eventId, body) {
        return (await request(`helper/events/${eventId}/callouts`, { method: 'POST', body })).callout;
    },

    /**
     * Lists the callouts of an event.
     *
     * @param {string} eventId Id of the event.
     * @returns {Promise<Array<object>>} The callouts, the latest first.
     */
    async helperCallouts(eventId) {
        return (await request(`helper/events/${eventId}/callouts`)).callouts;
    },

    /**
     * Lists name, e-mail, phone and age of the players with mandatory assignments (helper coordinator, admin).
     *
     * @param {string} search Optional search text.
     * @param {boolean} includeActive Whether to add all active members.
     * @returns {Promise<Array<{id: string, displayName: string, email: string|null, phone: string|null, age: number|null}>>} The members.
     */
    async helperMembers(search = '', includeActive = false) {
        const query = new URLSearchParams();
        if (search !== '') {
            query.set('search', search);
        }
        if (includeActive) {
            query.set('includeActive', '1');
        }
        return (await request(`helper/members${query.size === 0 ? '' : `?${query}`}`)).members;
    },

    /**
     * Lists the numbers of every event (helper coordinator, admin).
     *
     * @param {object} filter onlyOpen, seasonId, from, to.
     * @returns {Promise<Array<object>>} One row per event.
     */
    async helperStatistics(filter = {}) {
        const query = new URLSearchParams(Object.entries(filter).filter(([, value]) => value !== '' && value !== false)
            .map(([key, value]) => [key, value === true ? '1' : value])).toString();
        return (await request(`helper/statistics${query === '' ? '' : `?${query}`}`)).events;
    },

    /**
     * Returns the numbers of one event by assignment type and shift.
     *
     * @param {string} id Id of the event.
     * @returns {Promise<object>} The event and its statistics.
     */
    async helperEventStatistics(id) {
        return request(`helper/events/${id}/statistics`);
    },

    /**
     * Returns the data of the print view of an event.
     *
     * @param {string} id Id of the event.
     * @returns {Promise<object>} The event with all assignments and names.
     */
    async helperEventPrint(id) {
        return (await request(`helper/events/${id}/print`)).event;
    },

    /**
     * Lists the own assignments.
     *
     * @returns {Promise<Array<object>>} The assignments.
     */
    async myHelperAssignments() {
        return (await request('helper/my-assignments')).assignments;
    },

    /**
     * Asks what a registration for an assignment needs (age warning, overlap, players for the credit).
     *
     * @param {string} id Id of the assignment.
     * @returns {Promise<object>} The check.
     */
    async checkHelperSignup(id) {
        return request(`helper/assignments/${id}/signup-check`);
    },

    /**
     * Registers for an assignment.
     *
     * @param {string} id Id of the assignment.
     * @param {object} body creditedPersonId, substituteName, substitutePhone, ageConfirmed, substituteConfirmed, confirmOverlap, remark.
     * @returns {Promise<object>} The assignment.
     */
    async signUpForHelperAssignment(id, body) {
        return (await request(`helper/assignments/${id}/signup`, { method: 'POST', body })).assignment;
    },

    /**
     * Withdraws the own registration.
     *
     * @param {string} id Id of the assignment.
     * @returns {Promise<void>}
     */
    async withdrawHelperSignup(id) {
        await request(`helper/assignments/${id}/signup`, { method: 'DELETE' });
    },

    /**
     * Changes the credit of the own registration.
     *
     * @param {string} id Id of the assignment.
     * @param {string|null} creditedPersonId Player who gets the credit.
     * @returns {Promise<object>} The assignment.
     */
    async changeHelperCredit(id, creditedPersonId) {
        return (await request(`helper/assignments/${id}/signup`, { method: 'PUT', body: { creditedPersonId } })).assignment;
    },

    /* ------------------------------ groups ----------------------------- */

    /**
     * Returns the values the group forms offer.
     *
     * @returns {Promise<object>} Group types, statuses and roles.
     */
    groupMeta() {
        return request('groups/meta');
    },

    /**
     * Returns the groups with their direct parents and children.
     *
     * @param {{groupType?: string, status?: string}} filter Optional filter.
     * @returns {Promise<Array<object>>} The groups.
     */
    async groups(filter = {}) {
        return (await request('groups', { query: filter })).groups;
    },

    /**
     * Returns a group with its direct parents and children.
     *
     * @param {number|string} id Id of the group.
     * @returns {Promise<object>} The group.
     */
    async group(id) {
        return (await request(`groups/${id}`)).group;
    },

    /**
     * Creates a group.
     *
     * @param {object} group Name and group type.
     * @returns {Promise<object>} The created group.
     */
    async createGroup(group) {
        return (await request('groups', { method: 'POST', body: group })).group;
    },

    /**
     * Updates name, group type and status of a group.
     *
     * @param {number} id Id of the group.
     * @param {object} group Name, group type and status.
     * @returns {Promise<object>} The updated group.
     */
    async updateGroup(id, group) {
        return (await request(`groups/${id}`, { method: 'PUT', body: group })).group;
    },

    /**
     * Deletes an inactive group that nothing depends on.
     *
     * @param {string} id Id of the group.
     * @returns {Promise<void>}
     */
    async deleteGroup(id) {
        await request(`groups/${id}`, { method: 'DELETE' });
    },

    /**
     * Makes a group a child of another one.
     *
     * @param {number} parentId Id of the parent group.
     * @param {number} childId Id of the child group.
     * @returns {Promise<object>} The parent group.
     */
    async addChildGroup(parentId, childId) {
        return (await request(`groups/${parentId}/children`, { method: 'POST', body: { childId } })).group;
    },

    /**
     * Removes the link between a parent and a child group.
     *
     * @param {number} parentId Id of the parent group.
     * @param {number} childId Id of the child group.
     * @returns {Promise<object>} The parent group.
     */
    async removeChildGroup(parentId, childId) {
        return (await request(`groups/${parentId}/children/${childId}`, { method: 'DELETE' })).group;
    },

    /**
     * Returns the members of a group in a season.
     *
     * @param {number|string} id Id of the group.
     * @param {{seasonId?: string, includeFormer?: string}} query Season and whether to include former members.
     * @returns {Promise<object>} Group, season, members and previous seasons.
     */
    groupMembers(id, query = {}) {
        return request(`groups/${id}/members`, { query });
    },

    /* ------------------------ trainings and matches ------------------------ */

    /**
     * Loads the calendar of a team.
     *
     * @param {string} teamId Id of the team.
     * @returns {Promise<{team: object, events: Array<object>}>} The team and its events in chronological order.
     */
    teamEvents(teamId) {
        return request(`teams/${teamId}/events`);
    },

    /**
     * Loads the events of any group (admin and Geschäftsstelle).
     *
     * @param {string} groupId Id of the group.
     * @returns {Promise<{team: object, events: Array<object>}>} The group and its events in chronological order.
     */
    groupEvents(groupId) {
        return request(`groups/${groupId}/events`);
    },

    /**
     * Creates an event of a group, possibly a weekly series (admin and Geschäftsstelle).
     *
     * @param {string} groupId Id of the group.
     * @param {object} event Attributes of the event.
     * @returns {Promise<Array<object>>} The created events.
     */
    async createGroupEvent(groupId, event) {
        return (await request(`groups/${groupId}/events`, { method: 'POST', body: event })).events;
    },

    /**
     * Creates a training (possibly a weekly series) or a match.
     *
     * @param {string} teamId Id of the team.
     * @param {object} event Attributes of the event, including `art`.
     * @returns {Promise<Array<object>>} The created events.
     */
    async createEvent(teamId, event) {
        return (await request(`teams/${teamId}/events`, { method: 'POST', body: event })).events;
    },

    /**
     * Changes an event, or with `scope` `folgende` this and all following events of its series.
     *
     * @param {string} id Id of the event.
     * @param {object} event Fields to change.
     * @param {'dieser'|'folgende'} [scope] Only this event (default) or this and all following of the series.
     * @returns {Promise<object>} The changed event.
     */
    async updateEvent(id, event, scope = 'dieser') {
        return (await request(`events/${id}`, { method: 'PATCH', body: event, query: { scope } })).event;
    },

    /**
     * Cancels an event, or with `scope` `folgende` this and all following events of its series; they stay in the calendar.
     *
     * @param {string} id Id of the event.
     * @param {'dieser'|'folgende'} [scope] Only this event (default) or this and all following of the series.
     * @returns {Promise<object>} The cancelled event.
     */
    async cancelEvent(id, scope = 'dieser') {
        return (await request(`events/${id}/cancel`, { method: 'POST', query: { scope } })).event;
    },

    /**
     * Deletes an event for good (an event with answers cannot be deleted, only cancelled). With `scope`
     * `folgende` this and all following events of the series go; those with answers are cancelled instead.
     *
     * @param {string} id Id of the event.
     * @param {'dieser'|'folgende'} [scope] Only this event (default) or this and all following of the series.
     * @returns {Promise<{deleted: number, cancelled: number}|undefined>} The numbers for a series, nothing for one event.
     */
    deleteEvent(id, scope = 'dieser') {
        return request(`events/${id}`, { method: 'DELETE', query: { scope } });
    },

    /**
     * Loads the coming events of the teams the logged-in person plays in, with the own answer.
     *
     * @param {{from?: string, to?: string}} query Period (`YYYY-MM-DD`); default: from today on.
     * @returns {Promise<Array<object>>} The events.
     */
    async myEvents(query = {}) {
        return (await request('me/events', { query })).events;
    },

    /**
     * Reads the audit log (sign-ins and role changes); admins only.
     *
     * @param {{kind?: string, result?: string, person?: string}} [filter] Optional filters.
     * @returns {Promise<Array<object>>} The newest entries.
     */
    async auditLog(filter = {}) {
        const query = Object.fromEntries(Object.entries(filter).filter(([, value]) => value));
        return (await request('auth/log', { query })).entries;
    },

    /**
     * Tells whether the logged-in person has a calendar link.
     *
     * @returns {Promise<{exists: boolean, createdAt: string|null}>} The state; the link itself is never readable again.
     */
    calendarFeed() {
        return request('me/calendar');
    },

    /**
     * Creates a new calendar link (the old one stops working).
     *
     * @returns {Promise<{url: string, webcalUrl: string, createdAt: string}>} The link, shown only now.
     */
    createCalendarFeed() {
        return request('me/calendar', { method: 'POST' });
    },

    /**
     * Revokes the calendar link.
     *
     * @returns {Promise<void>}
     */
    revokeCalendarFeed() {
        return request('me/calendar', { method: 'DELETE' });
    },

    /**
     * Reads one event with the own answer (for the link in the calendar subscription).
     *
     * @param {string} id Id of the event.
     * @returns {Promise<object>} The event.
     */
    async myEvent(id, query = {}) {
        return (await request(`me/events/${id}`, { query })).event;
    },

    /**
     * Loads the helper assignments the logged-in person (or a minor child with `childId`) signed up for.
     *
     * @param {{from?: string, to?: string, childId?: string}} [query] The period and the child.
     * @returns {Promise<Array<object>>} The assignments with `date`, `startTime`, `endTime`, `label` and `eventLabel`.
     */
    async myCalendarAssignments(query = {}) {
        return (await request('me/helper-assignments', { query })).assignments;
    },

    /**
     * Loads the minor children the logged-in person may answer for.
     *
     * @returns {Promise<Array<{id: string, displayName: string}>>} The children.
     */
    async myChildren() {
        return (await request('me/children')).children;
    },

    /**
     * Registers or cancels a player for an event: the logged-in one, or a minor child with `childId`.
     *
     * @param {string} id Id of the event.
     * @param {{status: string, reason?: string, comment?: string, childId?: string}} answer The answer.
     * @returns {Promise<object>} The stored answer.
     */
    respondToEvent(id, answer) {
        return request(`events/${id}/participation`, { method: 'PUT', body: answer });
    },

    /**
     * Cancels a player for a period: the logged-in one, or a minor child with `childId`.
     *
     * @param {{from: string, to: string, reason: string, comment?: string, childId?: string}} absence The absence.
     * @returns {Promise<{cancelled: number}>} The number of events the player was cancelled for.
     */
    createAbsence(absence) {
        return request('me/absences', { method: 'POST', body: absence });
    },

    /**
     * Loads the current and coming absences of the logged-in person, or of a minor child with `childId`.
     *
     * @param {{childId?: string}} [query] The person.
     * @returns {Promise<Array<object>>} The absences.
     */
    async myAbsences(query = {}) {
        return (await request('me/absences', { query })).absences;
    },

    /**
     * Deletes an absence of the logged-in person, or of a minor child with `childId`.
     *
     * @param {string} id Id of the absence.
     * @param {{childId?: string}} [query] The person.
     * @returns {Promise<void>}
     */
    async deleteAbsence(id, query = {}) {
        await request(`me/absences/${id}`, { method: 'DELETE', query });
    },

    /**
     * Loads the current and coming absences of the players of a coached team.
     *
     * @param {string} teamId Id of the team.
     * @returns {Promise<{playerIds: string[], absences: Array<object>}>} The players and their absences.
     */
    teamAbsences(teamId) {
        return request(`groups/${teamId}/absences`);
    },

    /**
     * Cancels a player of a coached team for a period.
     *
     * @param {string} teamId Id of the team.
     * @param {{personId: string, from: string, to: string, reason: string, comment?: string}} absence The absence.
     * @returns {Promise<{cancelled: number}>} The number of events the player was cancelled for.
     */
    createTeamAbsence(teamId, absence) {
        return request(`groups/${teamId}/absences`, { method: 'POST', body: absence });
    },

    /**
     * Deletes an absence of a player of a coached team.
     *
     * @param {string} teamId Id of the team.
     * @param {string} absenceId Id of the absence.
     * @returns {Promise<void>}
     */
    async deleteTeamAbsence(teamId, absenceId) {
        await request(`groups/${teamId}/absences/${absenceId}`, { method: 'DELETE' });
    },

    /**
     * Loads the answers of all players of the team to an event (coaches of the team only).
     *
     * @param {string} id Id of the event.
     * @returns {Promise<{event: object, players: Array<object>, counts: object}>} The answers.
     */
    eventAnswers(id) {
        return request(`events/${id}/participations`);
    },

    /**
     * Sets the status of a player or coach (coaches of the team, J+S for its courses).
     *
     * @param {string} id Id of the event.
     * @param {string} personId Id of the person.
     * @param {'attending'|'absent'} status The status.
     * @returns {Promise<object>} The new list, as `eventAnswers`.
     */
    setParticipation(id, personId, status) {
        return request(`events/${id}/participations/${personId}`, { method: 'PUT', body: { status } });
    },

    /**
     * Confirms the attendance of an event of a J+S course.
     *
     * @param {string} id Id of the event.
     * @param {object} body `present` (ids), `startTime`, `duration`, `location`.
     * @returns {Promise<object>} The new list, as `eventAnswers`.
     */
    confirmAttendance(id, body) {
        return request(`events/${id}/awk`, { method: 'POST', body });
    },

    /**
     * Marks an event of a team as J+S training day, or removes the mark.
     *
     * @param {string} id Id of the event.
     * @param {boolean} trainingDay The mark.
     * @returns {Promise<object>} The mark.
     */
    markTrainingDay(id, trainingDay) {
        return request(`events/${id}/training-day`, { method: 'PUT', body: { trainingDay } });
    },

    /**
     * Checks the courses of an offer before the settlement.
     *
     * @param {string} id Id of the offer.
     * @returns {Promise<{offer: object, courses: Array<object>}>} The result.
     */
    jsCheck(id) {
        return request(`js/offers/${id}/check`);
    },

    /**
     * Downloads a CSV file of a course for the NDS.
     *
     * @param {string} id Id of the offer.
     * @param {string} teamId Id of the team.
     * @param {'attendance'|'activities'|'persons'} kind What to export.
     * @returns {Promise<Blob>} The file.
     */
    jsExport(id, teamId, kind) {
        return request(`js/offers/${id}/courses/${teamId}/${kind}.csv`, { binary: true });
    },

    /**
     * Closes an offer, or opens it again.
     *
     * @param {string} id Id of the offer.
     * @param {'close'|'reopen'} action What to do.
     * @returns {Promise<{offer: object, courses: Array<object>}>} The new check.
     */
    jsSettle(id, action) {
        return request(`js/offers/${id}/${action}`, { method: 'POST' });
    },

    /**
     * Lists the attendance controls of the J+S courses.
     *
     * @param {boolean} all Whether the confirmed ones are listed too.
     * @returns {Promise<{events: Array<object>, outings: Array<object>}>} The events.
     */
    attendanceControls(all) {
        return request(all ? 'awk?filter=all' : 'awk');
    },

    /**
     * Lists the memberships that are still missing in the new season.
     *
     * @param {{from?: string, to?: string}} query Ids of the seasons; default: current and following one.
     * @returns {Promise<object>} Seasons, chosen ids, rows and the active groups.
     */
    seasonChange(query = {}) {
        return request('season-change', { query });
    },

    /**
     * Decides one row of the change of season.
     *
     * @param {number|string} membershipId Id of the old membership.
     * @param {'take-over'|'exit'|'switch'} action What to do.
     * @param {object} body `toSeasonId` and for `switch` the new group.
     * @returns {Promise<void>}
     */
    decideSeasonChange(membershipId, action, body) {
        return request(`season-change/${membershipId}/${action}`, { method: 'POST', body });
    },

    /* ----------------------------- team cash ----------------------------- */

    /**
     * Lists the teams whose cash the logged-in person may open.
     *
     * @returns {Promise<Array<{id: string, name: string}>>} The teams.
     */
    async myCashTeams() {
        return (await request('me/cash')).teams;
    },

    /**
     * Reads the cash of a team, as far as the person may see it.
     *
     * @param {string} teamId Id of the team.
     * @returns {Promise<object>} The accounts and, depending on the role, balance, catalogue and expenses.
     */
    teamCash(teamId) {
        return request(`teams/${teamId}/cash`);
    },

    /**
     * Gives or takes the role of the treasurer.
     *
     * @param {string} teamId Id of the team.
     * @param {string} personId Id of the member.
     * @param {boolean} treasurer True to give the role.
     * @returns {Promise<void>}
     */
    setTreasurer(teamId, personId, treasurer) {
        return request(`teams/${teamId}/cash/treasurers/${personId}`, { method: treasurer ? 'PUT' : 'DELETE' });
    },

    /**
     * Writes to the cash of a team (treasurers only).
     *
     * @param {string} teamId Id of the team.
     * @param {'settings'|'fine-types'|'fines'|'payments'|'expenses'|string} what Part of the cash, e.g. `fine-types/{id}`.
     * @param {object} body The data.
     * @returns {Promise<void>}
     */
    writeCash(teamId, what, body) {
        const method = what === 'settings' || what.startsWith('fine-types/') ? 'PUT' : 'POST';
        return request(`teams/${teamId}/cash/${what}`, { method, body });
    },

    /**
     * Reminds persons with an open amount (treasurers only).
     *
     * @param {string} teamId Id of the team.
     * @param {{personIds?: Array<string>, all?: boolean}} body Whom to remind.
     * @returns {Promise<{reminded: number, unreachable: Array<string>}>} The result.
     */
    remindCash(teamId, body) {
        return request(`teams/${teamId}/cash/reminders`, { method: 'POST', body });
    },

    /* --------------------------- memberships --------------------------- */

    /**
     * Assigns a person to a group for a season.
     *
     * @param {object} membership Group, person, season, role, function, shirt number, exit date.
     * @returns {Promise<object>} The created membership with `warnings` (dates outside of the season).
     */
    async createMembership(membership) {
        const response = await request('memberships', { method: 'POST', body: membership });
        return { ...response.membership, warnings: response.warnings ?? [] };
    },

    /**
     * Corrects a membership.
     *
     * @param {number} id Id of the membership.
     * @param {object} membership Changed attributes.
     * @returns {Promise<object>} The updated membership with `warnings` (dates outside of the season).
     */
    async updateMembership(id, membership) {
        const response = await request(`memberships/${id}`, { method: 'PUT', body: membership });
        return { ...response.membership, warnings: response.warnings ?? [] };
    },

    /**
     * Deletes a membership (correction of an error only).
     *
     * @param {number} id Id of the membership.
     * @returns {Promise<void>}
     */
    async deleteMembership(id) {
        await request(`memberships/${id}`, { method: 'DELETE' });
    },

    /**
     * Returns the groups of a person, direct and derived.
     *
     * @param {number|string} personId Id of the person.
     * @returns {Promise<object>} The memberships and the derived memberships.
     */
    personMemberships(personId) {
        return request(`persons/${personId}/memberships`);
    },

    /**
     * Returns the settings (admin), without secrets.
     *
     * @returns {Promise<{mail: object, cashctrl: object}>} Both sections.
     */
    settings() {
        return request('settings');
    },

    /**
     * Saves one section of the settings.
     *
     * @param {string} section `mail` or `cashctrl`.
     * @param {object} data The values of the form.
     * @returns {Promise<{mail: object, cashctrl: object}>} The settings afterwards.
     */
    saveSettings(section, data) {
        return request(`settings/${section}`, { method: 'PUT', body: data });
    },

    /**
     * Sends a test mail with the saved settings (admin).
     *
     * @param {string} to Recipient; empty for the own address.
     * @returns {Promise<{to: string}>} Where it was sent.
     */
    sendTestMail(to) {
        return request('settings/mail/test', { method: 'POST', body: { to } });
    },

    /**
     * Compares with CashCtrl (finance and admin); writes nothing.
     *
     * @returns {Promise<{rows: Array<object>, categories: Array<object>}>} The differences and the categories.
     */
    cashCtrl() {
        return request('cashctrl');
    },

    /**
     * Confirms the difference of one person.
     *
     * @param {string} personId Id of the person.
     * @param {object} data `action`, `signature` and `contactId` or `categoryId`.
     * @returns {Promise<{row: object|null, warnings: string[]}>} What is left to do for the person.
     */
    confirmCashCtrl(personId, data) {
        return request(`cashctrl/persons/${personId}`, { method: 'POST', body: data });
    },

    /**
     * Records the exit of a person from the club.
     *
     * @param {number|string} personId Id of the person.
     * @returns {Promise<object>} The memberships after the exit.
     */
    leaveClub(personId) {
        return request(`persons/${personId}/leave-club`, { method: 'POST' });
    },
};
