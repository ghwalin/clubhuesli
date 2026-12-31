/**
 * Single-page application of Clubadmin, sprint 1: login, person list, the
 * form for natural persons, team members and legal persons, seasons, groups
 * with their hierarchy and the assignment of persons to groups.
 */

import { api, ApiError } from './api.js';
import { renderPersonRoles } from './roles.js';
import { renderTeamEvents } from './events.js';
import { renderMyEvents } from './attendance.js';
import { renderDashboard } from './dashboard.js';
import { renderTeamCash } from './cash.js';
import { renderSeasonChange } from './season-change.js';
import { FLOWS, renderInvitationPage, renderInvitationPanel } from './invitation.js';
import { renderRegistration } from './register.js';
import { renderRecoveryRequest, renderRecoveryReset } from './recovery.js';
import { renderRsvp } from './rsvp.js';
import { renderProfile } from './profile.js';
import { renderAuditLog } from './audit.js';
import { renderDataCheckAnswer, renderDataChecks } from './data-check.js';
import { renderEmailAddresses } from './email-addresses.js';
import { renderGroupMails } from './group-mails.js';
import { renderContactDetail, renderContactList } from './contacts.js';
import { renderCashCtrl } from './cashctrl.js';
import { renderSettings } from './settings.js';
import { renderLicenses } from './licenses.js';
import { renderJsOffer, renderJsPerson, renderJsOffers } from './js-offers.js';
import { renderAwk } from './awk.js';
import { renderJsSettlement } from './js-settlement.js';
import { Pager } from './pager.js';
import './icons.js';
import { renderAssignmentTypes, renderEventTypes, renderHelperCallout, renderHelperEvents, renderHelperMembers, renderHelperPrint, renderHelperQuotas, renderHelperSignup, renderHelperStatistics } from './helpers.js';
import { passkeysSupported, usePasskey } from './webauthn.js';
import {
    renderGroupDetail,
    renderGroupList,
    renderPersonGroups,
    renderSeasons,
} from './groups.js';

/** Age at which a person is of full age; overwritten by the metadata. */
let ageOfMajority = 18;

/** @type {{user: object|null, meta: object|null, naturalPersons: Array<object>}} Application state. */
const state = {
    user: null,
    meta: null,
    naturalPersons: [],
    /** @type {string|null} Page the person was on when the sign-in ended; the next login returns there. */
    returnTo: null,
    /** @type {string|null} Team a coach opened last; the person form leads back to it. */
    lastTeamHash: null,
};

/** @type {string|null} Token of the invitation link the page was opened with; kept in memory only. */
let invitationToken = null;

/** @type {string|null} Token of the confirmation link of a self-registration; kept in memory only. */
let registrationToken = null;

/** @type {string|null} Token of the «Zugang vergessen» link the page was opened with; kept in memory only. */
let recoveryToken = null;

/** @type {{token: string, answer: string}|null} Answer link of a reminder the page was opened with; kept in memory only. */
let rsvpLink = null;
/** @type {string|null} Token of a data check link, kept in memory only. */
let dataCheckToken = null;

/**
 * Tells whether the logged-in account may read and write person master data (admin, Geschäftsstelle).
 *
 * @returns {boolean} True for admin and Geschäftsstelle.
 */
function isManager() {
    const roles = state.user?.roles ?? [];
    return roles.includes('admin') || roles.includes('office');
}

/**
 * Tells whether the logged-in account is an admin (only admins see and filter the roles).
 *
 * @returns {boolean} True for admin.
 */
function isAdmin() {
    return (state.user?.roles ?? []).includes('admin');
}

/** Labels of the roles in the person list. */
const ROLE_LABELS = { admin: 'Admin', office: 'Geschäftsstelle', coach: 'Coach', helper_coordinator: 'Helferkoordinatorin', finance: 'Finanzen', js_coordinator: 'J+S Koordination', sports_manager: 'Sportchefin', communication: 'Kommunikation' };

/**
 * Tells whether the logged-in account reads the contact list: the role Finanzen. Admin and Geschäftsstelle
 * use the person list instead, which shows more.
 *
 * @returns {boolean} True for finance without admin or Geschäftsstelle role.
 */
function readsContacts() {
    return !isManager() && (state.user?.roles ?? []).includes('finance');
}

/**
 * Tells whether the logged-in account synchronises with CashCtrl (finance, admin).
 *
 * @returns {boolean} True for finance and admin.
 */
function maySyncCashCtrl() {
    const roles = state.user?.roles ?? [];
    return roles.includes('admin') || roles.includes('finance');
}

/**
 * Tells whether the logged-in account works with «Jugend+Sport» (admin, J+S coordinator).
 *
 * @returns {boolean} True for admin and J+S coordinator.
 */
function managesJs() {
    const roles = state.user?.roles ?? [];
    return roles.includes('admin') || roles.includes('js_coordinator');
}

/**
 * Tells whether the logged-in account manages the helper assignments (admin, helper coordinator).
 *
 * @returns {boolean} True for admin and helper coordinator.
 */
function isHelperManager() {
    const roles = state.user?.roles ?? [];
    return roles.includes('admin') || roles.includes('helper_coordinator');
}

/**
 * Tells whether the logged-in account has the rights of a coach: a coach for the own teams, a sports manager for
 * all teams.
 *
 * @returns {boolean} True for a coach and a sports manager.
 */
function isCoach() {
    const roles = state.user?.roles ?? [];
    return roles.includes('coach') || roles.includes('sports_manager');
}

/**
 * Tells whether the logged-in account is a coach without admin or Geschäftsstelle role (sees the own teams only).
 *
 * @returns {boolean} True for such a coach.
 */
function isCoachOnly() {
    return !isManager() && isCoach();
}

/**
 * Tells whether the logged-in person may write group mails.
 *
 * @returns {boolean} True for admin, Geschäftsstelle, Helferkoordinatorin, Kommunikation and coaches.
 */
function maySendGroupMails() {
    return isManager() || isHelperManager() || isCommunication() || isCoach();
}

/**
 * @returns {boolean} True when the logged-in account has the role Kommunikation.
 */
function isCommunication() {
    return (state.user?.roles ?? []).includes('communication');
}

/**
 * Tells whether the logged-in account may capture persons (admin, Geschäftsstelle, coach).
 *
 * @returns {boolean} True when persons may be captured.
 */
function canCapture() {
    return isManager() || isCoach();
}

/**
 * Returns the page a person lands on after the login: the dashboard, for everybody.
 *
 * @returns {string} The hash.
 */
function landingHash() {
    return '#/dashboard';
}

/**
 * Returns the page to open after the login: the event of a calendar link (`#/my-events/{id}`) the person came
 * with, otherwise the landing page.
 *
 * @returns {string} The hash.
 */
function loginTarget() {
    const remembered = state.returnTo;
    state.returnTo = null;
    if (remembered !== null && /^#\/[a-z-]+(\/[^/]+)?$/.test(remembered) && !/^#\/(login|register|registration|invitation|forgot-access|access|rsvp|data-check-answer)/.test(remembered)) {
        return remembered;
    }
    return /^#\/my-events\/[^/]+$/.test(window.location.hash) ? window.location.hash : landingHash();
}

/** @type {Map<string, string>} Cache of the loaded view templates. */
const viewCache = new Map();

const appElement = document.getElementById('app');

/** Helpers handed to the views of `groups.js`. */
const viewContext = {
    showView: (name) => showView(name),
    setMessage: (id, message) => setMessage(id, message),
    escapeHtml: (value) => escapeHtml(value),
    formatDate: (isoDate) => formatDate(isoDate),
    showToast: (message, duration) => showToast(message, duration),
    navigate: (hash) => navigate(hash),
    isHelperManager: () => isHelperManager(),
    isCoachOnly: () => isCoachOnly(),
};

/**
 * Loads a view template from `views/` and caches it.
 *
 * @param {string} name File name without extension.
 * @returns {Promise<string>} The HTML of the view.
 */
async function loadView(name) {
    if (!viewCache.has(name)) {
        // `no-cache`: always revalidate, so a changed view is never combined with a newer script.
        const response = await fetch(new URL(`views/${name}.html`, document.baseURI), { cache: 'no-cache' });
        if (!response.ok) {
            throw new Error(`Ansicht «${name}» konnte nicht geladen werden`);
        }
        viewCache.set(name, await response.text());
    }
    return viewCache.get(name);
}

/**
 * Replaces the content of the main area with a view.
 *
 * @param {string} name File name of the view without extension.
 * @returns {Promise<void>}
 */
async function showView(name) {
    appElement.innerHTML = await loadView(name);
}

/**
 * Shows a message in an element and reveals it.
 *
 * @param {string} id Id of the element.
 * @param {string|null} message Message, or null to hide the element.
 */
function setMessage(id, message) {
    const element = document.getElementById(id);
    if (!element) {
        return;
    }
    element.textContent = message ?? '';
    element.hidden = !message;
}

/**
 * Escapes text for use in HTML.
 *
 * @param {unknown} value Raw value.
 * @returns {string} The escaped text.
 */
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[character]));
}

/**
 * Formats a date for display.
 *
 * @param {string|null} isoDate Date in `YYYY-MM-DD` notation.
 * @returns {string} The date as `DD.MM.YYYY`, or an empty string.
 */
function formatDate(isoDate) {
    if (!isoDate) {
        return '';
    }
    const [year, month, day] = isoDate.split('-');
    return `${day}.${month}.${year}`;
}

/**
 * Returns the age in full years for a birth date.
 *
 * @param {string} isoDate Birth date in `YYYY-MM-DD` notation.
 * @returns {number|null} The age, or null when the date is empty or invalid.
 */
function ageFromBirthDate(isoDate) {
    if (!isoDate) {
        return null;
    }
    const birthDate = new Date(`${isoDate}T00:00:00`);
    if (Number.isNaN(birthDate.getTime())) {
        return null;
    }
    const today = new Date();
    let age = today.getFullYear() - birthDate.getFullYear();
    const monthDifference = today.getMonth() - birthDate.getMonth();
    if (monthDifference < 0 || (monthDifference === 0 && today.getDate() < birthDate.getDate())) {
        age -= 1;
    }
    return age;
}

/**
 * Updates the top bar to the logged-in account.
 */
function renderTopbar() {
    const nav = document.getElementById('topbar-nav');
    const user = document.getElementById('topbar-user');
    const label = document.getElementById('current-user');

    const loggedIn = state.user !== null;
    const manager = loggedIn && isManager();
    // Without a role the person has the basic access (players, parents): the own pages only.
    // They are the main menu; the profile stands in the account menu below the e-mail address, as for everybody.
    // The roles Finanzen and Kommunikation only add their own entries to the basic access.
    const basic = loggedIn && (state.user.roles ?? []).every((role) => role === 'finance' || role === 'communication');
    nav.hidden = !loggedIn || !(manager || canCapture() || isHelperManager() || basic);
    document.getElementById('nav-contacts').hidden = !(loggedIn && readsContacts());
    document.getElementById('nav-cashctrl').hidden = !(loggedIn && maySyncCashCtrl());
    ['nav-my-events', 'nav-my-signup', 'nav-my-cash'].forEach((id) => {
        document.getElementById(id).hidden = !basic;
    });
    ['events-link', 'helper-signup-link', 'cash-link'].forEach((id) => {
        document.getElementById(id).hidden = basic;
    });
    document.getElementById('brand-link').setAttribute('href', loggedIn ? landingHash() : '#/login');
    document.getElementById('nav-helper').hidden = !(loggedIn && isHelperManager());
    document.getElementById('nav-seasons').hidden = !manager;
    document.getElementById('nav-season-change').hidden = !manager;
    document.getElementById('nav-licenses').hidden = !manager;
    document.getElementById('nav-data-check').hidden = !manager;
    // The offers are for the J+S coordination and admin; for the Geschäftsstelle «J+S» leads to the attendance.
    document.getElementById('nav-js').hidden = !(loggedIn && (managesJs() || isManager()));
    document.getElementById('nav-js').setAttribute('href', managesJs() ? '#/js' : '#/awk');
    // A coach records the attendance on the dashboard and in the calendar of the team.
    document.getElementById('nav-awk').hidden = !(loggedIn && (managesJs() || isManager()));
    document.getElementById('nav-audit').hidden = !(loggedIn && isAdmin());
    document.getElementById('nav-settings').hidden = !(loggedIn && isAdmin());
    document.getElementById('nav-mails').hidden = !(loggedIn && maySendGroupMails());
    document.getElementById('nav-addresses').hidden = !(loggedIn && (isManager() || isCommunication()));
    // A coach reaches the persons of the own teams through «Meine Teams».
    document.getElementById('nav-persons').hidden = !manager;
    // A coach sees the own teams under «Meine Teams».
    const coachOnly = loggedIn && isCoachOnly();
    document.getElementById('nav-groups').hidden = !(manager || coachOnly);
    document.getElementById('nav-groups').textContent = coachOnly ? 'Meine Teams' : 'Gruppen';
    document.getElementById('nav-mails').textContent = coachOnly ? 'Team-Mails' : 'Gruppen-Mails';
    const groupsToggle = document.querySelector('#menu-groups .topbar__toggle');
    groupsToggle.title = `Untermenü ${coachOnly ? 'Meine Teams' : 'Gruppen'}`;
    groupsToggle.setAttribute('aria-label', groupsToggle.title);
    document.getElementById('nav-capture').hidden = !(loggedIn && !manager && canCapture());
    user.hidden = !loggedIn;
    if (loggedIn) {
        label.textContent = (state.user.roles ?? []).length === 0 ? state.user.email : `${state.user.email} (${state.user.roleLabel || 'Basiszugang'})`;
    }
    // A menu whose entry above is visible has a submenu; otherwise its entries stand side by side.
    document.querySelectorAll('#topbar-nav .topbar__menu').forEach((menu) => {
        menu.classList.toggle('topbar__menu--flat', menu.querySelector(':scope > a').hidden);
    });
    markActiveNav();
}

/**
 * Opens or closes a submenu of the top bar.
 *
 * @param {Element|null} open The menu to open, or null to close all.
 */
function openMenu(open) {
    document.querySelectorAll('.topbar__menu').forEach((menu) => {
        menu.classList.toggle('topbar__menu--open', menu === open);
        menu.querySelector('.topbar__toggle').setAttribute('aria-expanded', String(menu === open));
    });
}

/**
 * Makes the submenus usable by click, touch and keyboard (with a mouse they also open on hover).
 */
function setUpMenus() {
    document.addEventListener('click', (event) => {
        const menu = event.target.closest('.topbar__toggle')?.closest('.topbar__menu') ?? null;
        openMenu(menu?.classList.contains('topbar__menu--open') ? null : menu);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            openMenu(null);
        }
    });
    window.addEventListener('hashchange', () => openMenu(null));
}

/**
 * Marks the entry of the menu that belongs to the current page (`aria-current="page"`): the visible link
 * with the longest address that the current hash starts with.
 */
function markActiveNav() {
    const hash = window.location.hash;
    let best = null;
    document.querySelectorAll('#topbar-nav a, #menu-account a').forEach((link) => {
        link.removeAttribute('aria-current');
        const target = link.getAttribute('href');
        const matches = !link.hidden && (hash === target || hash.startsWith(`${target}/`));
        if (matches && (best === null || target.length > best.getAttribute('href').length)) {
            best = link;
        }
    });
    best?.setAttribute('aria-current', 'page');
    // The entry above stays marked while a page of its submenu is open.
    document.querySelectorAll('.topbar__menu').forEach((menu) => {
        menu.classList.toggle('topbar__menu--current', best !== null && menu.querySelector('.topbar__submenu').contains(best));
    });
}

/* -------------------------------------------------------------------------- */
/* Login                                                                      */
/* -------------------------------------------------------------------------- */

/**
 * Shows the login form and processes it.
 *
 * @returns {Promise<void>}
 */
async function renderLogin() {
    state.lastTeamHash = null;
    await showView('login');

    // The Microsoft sign-in comes back with `?login_error=<reason>` when it failed.
    const reasons = {
        microsoft_unknown: 'Dein Chilis-Konto ist keiner Person zugeordnet. Bitte wende dich an die Geschäftsstelle.',
        microsoft_inactive: 'Dieses Konto ist deaktiviert. Bitte wende dich an die Geschäftsstelle.',
        microsoft_cancelled: 'Die Anmeldung mit dem Chilis-Konto wurde abgebrochen.',
        microsoft_failed: 'Die Anmeldung mit dem Chilis-Konto ist fehlgeschlagen. Bitte versuche es erneut.',
        microsoft_not_configured: 'Die Anmeldung mit dem Chilis-Konto ist nicht eingerichtet.',
    };
    const params = new URLSearchParams(window.location.search);
    if (params.has('login_error')) {
        setMessage('login-external-error', reasons[params.get('login_error')] ?? 'Anmeldung fehlgeschlagen');
        window.history.replaceState(null, '', window.location.pathname + window.location.hash);
    }

    // Sign-in with a passkey: the device offers its passkeys, no e-mail address is needed.
    const infoToggle = document.getElementById('login-passkey-info-toggle');
    infoToggle.addEventListener('click', () => {
        const panel = document.getElementById('login-passkey-info');
        panel.hidden = !panel.hidden;
        infoToggle.setAttribute('aria-expanded', String(!panel.hidden));
    });

    const passkeyButton = document.getElementById('login-passkey');
    if (!passkeysSupported()) {
        passkeyButton.disabled = true;
        document.getElementById('login-passkey-unsupported').hidden = false;
    }
    document.getElementById('login-passkey').addEventListener('click', async () => {
        setMessage('login-error', null);
        try {
            const { options } = await api.passkeyLoginOptions();
            state.user = await api.passkeyLogin(await usePasskey(options));
            await ensureMeta();
            renderTopbar();
            await openPage(loginTarget());
        } catch (error) {
            setMessage('login-error', error instanceof ApiError
                ? error.message
                : 'Die Anmeldung mit dem Passkey wurde abgebrochen oder ist fehlgeschlagen.');
        }
    });

    // «E-Mail» opens a dialog with e-mail address, first name, last name and password: one step.
    const form = document.getElementById('login-form');
    const dialog = document.getElementById('login-dialog');
    /** Shows the error of the dialog; the error of the page stays for the other ways to log in. */
    const dialogError = (message) => setMessage('login-dialog-error', message);

    document.getElementById('login-email-open').addEventListener('click', () => {
        form.reset();
        dialogError(null);
        dialog.showModal();
        document.getElementById('login-email').focus();
    });
    document.getElementById('login-back').addEventListener('click', () => dialog.close());
    document.getElementById('login-forgot').addEventListener('click', () => dialog.close());

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        dialogError(null);

        const email = document.getElementById('login-email').value.trim();
        const firstName = document.getElementById('login-first-name').value.trim();
        const lastName = document.getElementById('login-last-name').value.trim();
        const password = document.getElementById('login-password').value;
        if (email === '' || firstName === '' || lastName === '' || password === '') {
            dialogError('Bitte E-Mail-Adresse, Vorname, Nachname und Passwort eingeben');
            return;
        }

        try {
            state.user = await api.login(email, password, firstName, lastName);
            dialog.close();
            await ensureMeta();
            renderTopbar();
            await openPage(loginTarget());
        } catch (error) {
            dialogError(error instanceof ApiError ? error.message : 'Anmeldung fehlgeschlagen');
        }
    });
}

/* -------------------------------------------------------------------------- */
/* Person list                                                                */
/* -------------------------------------------------------------------------- */

/**
 * Shows the person list.
 *
 * @returns {Promise<void>}
 */
async function renderPersonList() {
    await showView('person-list');

    /** @type {Array<object>} All persons, loaded once; sorting and filtering happen in the browser. */
    let persons = [];
    /** @type {{key: string, direction: 'asc'|'desc'}} Current sort order. */
    let sort = { key: 'displayName', direction: 'asc' };
    const collator = new Intl.Collator('de-CH', { sensitivity: 'base', numeric: true });
    const table = document.getElementById('person-table');
    const pager = new Pager(table, () => renderRows(), 'Personen');

    /**
     * Reads the values of the filter fields.
     *
     * @returns {Record<string, string>} Filter text per column.
     */
    function currentFilters() {
        const filters = {};
        table.querySelectorAll('[data-filter]').forEach((input) => {
            filters[input.dataset.filter] = input.value.trim().toLowerCase();
        });
        return filters;
    }

    /**
     * Applies filters and sort order and renders the rows.
     */
    function renderRows() {
        const filters = currentFilters();
        const activity = document.getElementById('person-activity').value;
        const pool = activity === 'all' ? persons : persons.filter((person) => person.active === (activity === 'active'));
        const visible = pool.filter((person) => Object.entries(filters).every(([key, needle]) => {
            if (needle === '') {
                return true;
            }
            if (key === 'roles') {
                const own = person.roles ?? [];
                return needle === 'none' ? own.length === 0 : own.includes(needle);
            }
            const value = String(person[key] ?? '').toLowerCase();
            return key === 'personType' || key === 'invitationStatus' ? value === needle : value.includes(needle);
        }));

        const factor = sort.direction === 'asc' ? 1 : -1;
        visible.sort((a, b) => factor * collator.compare(String(a[sort.key] ?? ''), String(b[sort.key] ?? '')));

        const tbody = document.getElementById('person-rows');
        tbody.innerHTML = visible.length === 0
            ? '<tr><td colspan="7" class="hint">Keine Personen gefunden.</td></tr>'
            : pager.slice(visible).map(personRow).join('');
        document.getElementById('person-count').textContent = visible.length === pool.length
            ? `${pool.length} ${pool.length === 1 ? 'Person' : 'Personen'}`
            : `${visible.length} von ${pool.length} Personen`;

        table.querySelectorAll('[data-sort]').forEach((button) => {
            if (button.dataset.sort === sort.key) {
                button.dataset.direction = sort.direction;
            } else {
                delete button.dataset.direction;
            }
        });
    }

    table.querySelectorAll('[data-sort]').forEach((button) => {
        button.addEventListener('click', () => {
            const key = button.dataset.sort;
            sort = { key, direction: sort.key === key && sort.direction === 'asc' ? 'desc' : 'asc' };
            pager.reset();
            renderRows();
        });
    });
    const restart = () => {
        pager.reset();
        renderRows();
    };
    document.getElementById('person-activity').addEventListener('change', restart);
    table.querySelectorAll('[data-filter]').forEach((input) => {
        input.addEventListener(input.tagName === 'SELECT' ? 'change' : 'input', restart);
    });

    // A coach does not see the invitation status.
    document.querySelectorAll('#person-table [data-manager-only]').forEach((element) => {
        element.hidden = !isManager();
    });
    document.querySelectorAll('#person-table [data-admin-only]').forEach((element) => {
        element.hidden = !isAdmin();
    });
    setMessage('person-list-error', null);
    try {
        persons = await api.persons();
        renderRows();
    } catch (error) {
        document.getElementById('person-rows').innerHTML = '';
        setMessage('person-list-error', error instanceof ApiError ? error.message : 'Liste konnte nicht geladen werden');
    }
}

/** Labels of the invitation status in the person list. */
const INVITATION_LABELS = { open: 'Eingeladen (offen)', expired: 'Abgelaufen', active: 'Aktiviert' };

/**
 * Renders a single row of the person list.
 *
 * @param {object} person The person.
 * @returns {string} The HTML of the row.
 */
function personRow(person) {
    const badges = [];
    if (person.teamMember) {
        badges.push('<span class="badge">Teammitglied</span>');
    }
    if (person.isMinor) {
        badges.push('<span class="badge badge--minor">minderjährig</span>');
    }
    if (person.isGuardian) {
        badges.push('<span class="badge badge--guardian">Erziehungsberechtigter</span>');
    }

    return `
        <tr>
            <td>
                <a href="#/persons/${person.id}">${escapeHtml(person.displayName)}</a>
                ${badges.join(' ')}
            </td>
            <td>${person.personType === 'LEGAL' ? 'Juristisch' : 'Natürlich'}</td>
            <td>${person.email ? `<a href="mailto:${escapeHtml(person.email)}">${escapeHtml(person.email)}</a>` : '–'}</td>
            <td>${escapeHtml(person.phone ?? '–')}</td>
            <td ${isManager() ? '' : 'hidden'}>${escapeHtml(person.selfRegistered ? 'Selbst registriert' : (INVITATION_LABELS[person.invitationStatus] ?? '–'))}</td>
            <td ${isAdmin() ? '' : 'hidden'}>${escapeHtml((person.roles ?? []).map((role) => ROLE_LABELS[role] ?? role).join(', ') || '–')}</td>
            <td class="table__actions"><a class="button button--small" href="#/persons/${person.id}">Bearbeiten</a></td>
        </tr>`;
}

/* -------------------------------------------------------------------------- */
/* Person form                                                                */
/* -------------------------------------------------------------------------- */

/**
 * Loads the metadata of the forms once per session.
 *
 * @returns {Promise<void>}
 */
async function ensureMeta() {
    if (state.meta !== null || !canCapture()) {
        return;
    }
    try {
        state.meta = await api.meta();
        ageOfMajority = state.meta.ageOfMajority ?? ageOfMajority;
    } catch (error) {
        state.meta = {};
    }
}

/**
 * Shows the form for a new or an existing person.
 *
 * @param {{personType: string, id: number|null, tab?: string}} target Person type, id of the person and the tab to focus.
 * @returns {Promise<void>}
 */
async function renderPersonForm(target) {
    await ensureMeta();
    await showView('person-form');

    let person = null;
    if (target.id !== null) {
        try {
            person = await api.person(target.id);
        } catch (error) {
            setMessage('form-error', error instanceof ApiError ? error.message : 'Person konnte nicht geladen werden');
            return;
        }
    }

    let personType = person ? person.personType : target.personType;
    if (person && person.personType === 'NATURAL' && isManager()) {
        await renderInvitationPanel(
            viewContext,
            document.getElementById('invitation-host'),
            person,
            target.invitation ?? null,
            isManager(),
        );
    }
    const form = document.getElementById('person-form');
    const teamMemberBox = document.getElementById('teamMember');
    const birthDateInput = document.getElementById('birthDate');
    const teamRoleSelect = document.getElementById('teamRole');
    teamRoleSelect.addEventListener('change', () => updateSections());

    const typeSelect = document.getElementById('personType');
    if (!isManager()) {
        // A coach captures natural persons of the own teams; the form is limited accordingly.
        typeSelect.querySelector('option[value="LEGAL"]')?.remove();
        personType = 'NATURAL';
        document.querySelectorAll('#person-form [data-manager-only]').forEach((element) => {
            element.hidden = true;
        });
        teamMemberBox.checked = true;
        document.getElementById('team-member-field').hidden = true;
        await fillTeamSelect(person === null);
        // There is no person list for a coach: the form leads back to the team.
        const back = state.lastTeamHash ?? '#/groups';
        document.querySelector('#app .card__actions a[href="#/persons"]').textContent = 'Zurück zum Team';
        document.querySelectorAll('#app a[href="#/persons"]').forEach((link) => link.setAttribute('href', back));
    }
    typeSelect.value = personType;
    typeSelect.disabled = person !== null;
    typeSelect.addEventListener('change', () => {
        personType = typeSelect.value;
        updateSections();
    });

    const guardians = await setUpGuardians(person, () => updateSections());
    // A coach has no list of persons and captures the guardians of a player right in the form.
    const captureGuardians = !isManager();
    if (captureGuardians) {
        setUpNewGuardians(() => updateSections());
        const known = (person?.guardians ?? []).map((guardian) => guardian.displayName);
        const note = document.getElementById('known-guardians');
        note.hidden = known.length === 0;
        note.textContent = `Bereits erfasst: ${known.join(', ')}`;
        if (person === null) {
            // A coach enters AHV number, sex, nationality and mother tongue once; the fields move out of the hidden block of the managers.
            document.getElementById('birthDate').closest('.field').after(document.getElementById('ahv-field'));
            document.getElementById('ahv-hint').textContent = 'Diese Daten benötigen wir für die Anmeldung bei swiss unihockey und bei Jugend und Sport. '
                + 'Diese Angaben werden nach dem Speichern nicht mehr angezeigt.';
        }
    }

    if (person) {
        fillForm(person);
    }

    teamMemberBox.addEventListener('change', updateSections);
    birthDateInput.addEventListener('change', updateSections);
    updateSections();

    /**
     * Shows and hides the parts of the form that depend on the person type, on
     * «team member» and on whether the person is a minor.
     */
    function updateSections() {
        const isNatural = personType === 'NATURAL';
        document.getElementById('form-title').textContent = person
            ? `${person.displayName} bearbeiten`
            : 'Neue Person';
        document.querySelector('[data-label="firstName"]').textContent = isNatural ? 'Vorname' : 'Vorname Kontaktperson';
        document.querySelector('[data-label="lastName"]').textContent = isNatural ? 'Nachname' : 'Nachname Kontaktperson';
        const isTeamMember = isNatural && teamMemberBox.checked;
        // A new team member is a player or a coach; only a player needs a licence. For a stored team member the
        // licence is shown to admin and Geschäftsstelle, who may state or correct it.
        const isNew = person === null;
        const roleChosen = isManager() ? teamRoleSelect.value : 'PLAYER';
        document.getElementById('team-role-field').hidden = !(isTeamMember && isNew && isManager());
        document.getElementById('license-field').hidden = !(isTeamMember && (isNew ? roleChosen === 'PLAYER' : isManager()));
        document.getElementById('license-required').hidden = !isNew;
        // A licence can only be active for a stored person, not while capturing.
        const activeOption = document.querySelector('#licenseType option[value="active"]');
        activeOption.hidden = isNew;
        activeOption.disabled = isNew;
        const age = ageFromBirthDate(birthDateInput.value);
        const isMinor = age !== null && age < ageOfMajority;
        document.getElementById('new-guardians').hidden = !(captureGuardians && isTeamMember && isMinor);
        const hasGuardians = guardians.ids().length > 0 || newGuardians().length > 0;

        toggleSection('natural', isNatural);
        toggleSection('legal', !isNatural);
        toggleSection('teamMember', isTeamMember);
        toggleSection('minor', isTeamMember && isMinor);
        if (captureGuardians && isNew) {
            document.getElementById('ahv-field').hidden = !isTeamMember;
        }
        // A coach has no list of persons to pick guardians from (see «new-guardians»).
        document.getElementById('guardian-field').hidden = !(isTeamMember && isMinor && isManager());
        toggleMarker('teamMember', isTeamMember);

        // A minor team member with a guardian needs no e-mail address of its own.
        const emailRequired = !(isTeamMember && isMinor && hasGuardians);
        toggleMarker('emailRequired', emailRequired);
        document.getElementById('email-hint').textContent = emailRequired
            ? ''
            : 'E-Mails an die Gruppen gehen an die Erziehungsberechtigten.';

        document.getElementById('age-hint').textContent = age === null
            ? ''
            : `${age} Jahre${isMinor ? ' – minderjährig' : ''}`;

        if (!isMinor || !isTeamMember) {
            document.getElementById('photoConsent').checked = false;
        }

        const children = document.querySelector('[data-section="children"]');
        children.hidden = !(isNatural && (person?.children?.length ?? 0) > 0);

        // The sections above must not reveal what only admin and Geschäftsstelle see.
        if (!isManager()) {
            document.querySelectorAll('#person-form [data-manager-only]').forEach((element) => {
                element.hidden = true;
            });
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        await submitForm();
    });

    setUpDeleteButton(isManager() ? person : null);

    if (person && isManager()) {
        await renderPersonGroups(viewContext, person);
    }
    // Admin and Geschäftsstelle give roles, and only natural persons can have an account.
    const showRoles = person !== null && person.personType === 'NATURAL' && isManager();
    document.getElementById('tab-roles').hidden = !showRoles;
    if (showRoles) {
        await renderPersonRoles(viewContext, person);
    }
    setUpTabs(person !== null && isManager(), ['groups', 'roles'].includes(target.tab) && (target.tab !== 'roles' || showRoles) ? target.tab : 'personal');

    /**
     * Collects the form, sends it to the API and shows the errors of the
     * backend, which validates in the setters of the models.
     *
     * @returns {Promise<void>}
     */
    async function submitForm() {
        clearFieldErrors();
        setMessage('form-error', null);

        // A name that was picked but not yet added must not get lost.
        if (!guardians.addPending()) {
            setMessage('form-error', 'Bitte die Erziehungsberechtigten prüfen');
            return;
        }

        const payload = collectForm(personType, guardians.ids());
        try {
            const saved = person
                ? await api.updatePerson(person.id, payload)
                : await api.createPerson(payload);
            setMessage('form-error', null);
            if (!isManager()) {
                if (person && saved.guardianResults.length === 0) {
                    navigate(state.lastTeamHash ?? '#/groups');
                    showToast('Gespeichert.');
                } else {
                    // After capturing a person a coach gets the invitation links.
                    await showCapturedPerson(saved, person === null);
                }
                return;
            }
            navigate(`#/persons/${saved.id}`, true);
            await renderPersonForm({
                personType,
                id: saved.id,
                tab: person ? 'personal' : 'groups',
                invitation: saved.invitation ?? null,
            });
            showToast('Gespeichert.');
        } catch (error) {
            if (!(error instanceof ApiError)) {
                setMessage('form-error', 'Speichern fehlgeschlagen');
                return;
            }
            setMessage('form-error', error.message);
            error.errors.forEach(({ field, message }) => {
                const element = document.querySelector(`[data-error-for="${field}"]`);
                if (element) {
                    element.textContent = message;
                }
            });
        }
    }
}

/**
 * Fills the select element with the teams the logged-in coach coaches. The team is only chosen
 * for a new person; for a stored one the field stays hidden.
 *
 * @param {boolean} isNew Whether a new person is captured.
 * @returns {Promise<void>}
 */
async function fillTeamSelect(isNew) {
    const field = document.getElementById('team-field');
    field.hidden = !isNew;
    if (!isNew) {
        return;
    }
    // A sports manager captures for every team, a coach for the own ones.
    const teams = (state.user?.roles ?? []).includes('sports_manager')
        ? (await api.groups()).filter((group) => group.groupType === 'TEAM' && group.status === 'ACTIVE')
            .map((group) => ({ groupId: group.id, groupName: group.name }))
        : (await api.myMemberships()).memberships.filter((item) => item.role === 'COACH');
    document.getElementById('teamId').innerHTML = teams
        .map((team) => `<option value="${escapeHtml(team.groupId)}">${escapeHtml(team.groupName)}</option>`)
        .join('');
}

/**
 * Shows the result of capturing to a coach: the invitation links and a button to go on.
 *
 * @param {{id: string, displayName: string, invitation: object|null, guardians?: object[]}} saved The stored
 *     person with the invitation and, when captured together with it, the guardians.
 * @param {boolean} isNew Whether the person itself is new; otherwise only guardians were added.
 * @returns {Promise<void>}
 */
async function showCapturedPerson(saved, isNew) {
    document.getElementById('person-form').hidden = true;
    document.getElementById('person-tabs').hidden = true;
    document.getElementById('form-title').textContent = isNew
        ? `${saved.displayName} wurde erfasst`
        : `${saved.displayName} wurde gespeichert`;
    const host = document.getElementById('invitation-host');
    if (isNew) {
        await renderInvitationPanel(viewContext, host, saved, saved.invitation, false);
    }
    for (const guardian of saved.guardianResults) {
        const own = document.createElement('div');
        host.appendChild(own);
        if (guardian.isNew) {
            await renderInvitationPanel(viewContext, own, guardian.person, guardian.invitation, false);
        } else {
            own.innerHTML = `<p class="hint">${escapeHtml(guardian.person.displayName)} war bereits erfasst und wurde verknüpft.</p>`;
        }
    }
    const next = document.createElement('div');
    next.className = 'actions';
    next.innerHTML = isNew
        ? '<a class="button button--primary" href="#/persons/new">Weitere Person erfassen</a>'
        : `<a class="button button--primary" href="${escapeHtml(state.lastTeamHash ?? '#/groups')}">Zurück zum Team</a>`;
    host.appendChild(next);
}

/**
 * Wires the tabs «Personalien» and «Gruppen» of the person form. A person that
 * is not stored yet has no group assignments, so the tabs are hidden for it.
 *
 * @param {boolean} stored Whether the person is stored.
 * @param {string} initial Name of the tab to focus.
 */
function setUpTabs(stored, initial) {
    const tabs = Array.from(document.querySelectorAll('#person-tabs [data-tab]'));
    document.getElementById('person-tabs').hidden = !stored;

    /**
     * Selects a tab and shows its panel only.
     *
     * @param {string} name Name of the tab.
     * @param {boolean} focus Whether the tab button receives the focus.
     */
    const select = (name, focus) => {
        tabs.forEach((tab) => {
            const active = tab.dataset.tab === name;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            if (active && focus) {
                tab.focus();
            }
        });
        document.querySelectorAll('[data-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.panel !== name;
        });
    };

    tabs.forEach((tab) => tab.addEventListener('click', () => select(tab.dataset.tab, false)));
    select(stored ? initial : 'personal', stored && initial !== 'personal');
}

/**
 * Shows or hides every part of the form belonging to a section.
 *
 * @param {string} section Name of the section.
 * @param {boolean} visible Whether the section is shown.
 */
function toggleSection(section, visible) {
    document.querySelectorAll(`[data-section="${section}"]`).forEach((element) => {
        element.hidden = !visible;
    });
}

/**
 * Shows or hides the mandatory markers of a condition.
 *
 * @param {string} marker Name of the marker.
 * @param {boolean} visible Whether the marker is shown.
 */
function toggleMarker(marker, visible) {
    document.querySelectorAll(`[data-when="${marker}"]`).forEach((element) => {
        element.hidden = !visible;
    });
}

/**
 * Wires the guardians of the person form: the linked persons with a button to remove them
 * and a text field with suggestions to add another one. Nothing is stored before the form is saved.
 *
 * @param {object|null} person The person being edited, excluded from the suggestions.
 * @param {() => void} onChange Called after a guardian was added or removed.
 * @returns {Promise<{ids: () => string[], addPending: () => boolean}>} `ids` returns the linked
 *     guardians; `addPending` adds the name left in the text field and returns false if it is unknown.
 */
async function setUpGuardians(person, onChange) {
    state.naturalPersons = [];
    // Only admin and Geschäftsstelle see the list of persons; a coach cannot pick guardians.
    if (isManager()) {
        try {
            state.naturalPersons = await api.persons({ personType: 'NATURAL' });
        } catch (error) {
            state.naturalPersons = [];
        }
    }

    const list = document.getElementById('guardian-list');
    const search = document.getElementById('guardian-search');
    /** @type {Map<string, object>} Linked guardians by id. */
    const linked = new Map((person?.guardians ?? []).map((guardian) => [String(guardian.id), guardian]));
    /** @type {Map<string, object>} Suggested persons by the label shown in the text field. */
    const suggestions = new Map();

    const label = (candidate) => (candidate.email
        ? `${candidate.displayName} – ${candidate.email}`
        : candidate.displayName);

    const unconfirmed = new Set(person?.unconfirmedGuardianIds ?? []);
    const render = () => {
        list.innerHTML = Array.from(linked, ([id, guardian]) => `<li>
                <a href="#/persons/${escapeHtml(id)}">${escapeHtml(label(guardian))}</a>
                ${unconfirmed.has(id) ? `<span class="badge">noch nicht bestätigt</span>
                <button type="button" class="button button--small" data-confirm-guardian="${escapeHtml(id)}">Bestätigen</button>` : ''}
                <button type="button" class="button button--small" data-remove-guardian="${escapeHtml(id)}"
                        aria-label="${escapeHtml(guardian.displayName)} entfernen">Entfernen</button>
            </li>`).join('') || '<li class="hint">Noch niemand verknüpft.</li>';

        suggestions.clear();
        state.naturalPersons
            .filter((candidate) => candidate.id !== person?.id && !linked.has(String(candidate.id)))
            .forEach((candidate) => {
                const base = label(candidate);
                const unique = suggestions.has(base)
                    ? `${base} (#${candidate.personNumber ?? String(candidate.id).slice(-6)})`
                    : base;
                suggestions.set(unique, candidate);
            });
        document.getElementById('guardian-options').innerHTML = Array.from(suggestions.keys())
            .map((suggestion) => `<option value="${escapeHtml(suggestion)}"></option>`)
            .join('');
    };

    const addPending = () => {
        const text = search.value.trim();
        const error = document.querySelector('[data-error-for="guardians"]');
        error.textContent = '';
        if (text === '' || document.getElementById('guardian-field').hidden) {
            return true;
        }
        const candidate = suggestions.get(text);
        if (!candidate) {
            error.textContent = 'Bitte eine Person aus der Vorschlagsliste wählen oder das Feld leeren';
            return false;
        }
        linked.set(String(candidate.id), candidate);
        search.value = '';
        render();
        onChange();

        return true;
    };

    // Properties instead of listeners: the form is rendered again after saving.
    document.getElementById('guardian-add').onclick = () => {
        addPending();
        search.focus();
    };
    search.onkeydown = (event) => {
        // Enter adds the guardian instead of saving the whole form.
        if (event.key === 'Enter') {
            event.preventDefault();
            addPending();
        }
    };
    list.onclick = async (event) => {
        const confirm = event.target.closest('[data-confirm-guardian]');
        if (confirm) {
            const error = document.querySelector('[data-error-for="guardians"]');
            error.textContent = '';
            try {
                await api.confirmGuardian(person.id, confirm.dataset.confirmGuardian);
                unconfirmed.delete(confirm.dataset.confirmGuardian);
                render();
                showToast('Verknüpfung bestätigt.');
            } catch (failure) {
                error.textContent = failure instanceof ApiError ? failure.message : 'Bestätigen fehlgeschlagen';
            }
            return;
        }
        const button = event.target.closest('[data-remove-guardian]');
        if (button) {
            linked.delete(button.dataset.removeGuardian);
            render();
            onChange();
            search.focus();
        }
    };
    search.value = '';
    render();

    return { ids: () => Array.from(linked.keys()), addPending };
}

/**
 * Wires the fields with which the guardians of a new player are captured: one block at the start,
 * more on request.
 *
 * @param {() => void} onChange Called after a value changed.
 */
function setUpNewGuardians(onChange) {
    const rows = document.getElementById('new-guardian-rows');
    const fields = [
        ['firstName', 'Vorname *', 'text', 50],
        ['lastName', 'Nachname *', 'text', 50],
        ['email', 'E-Mail *', 'email', 190],
        ['phone', 'Telefon', 'text', 30],
    ];
    const add = () => {
        const index = rows.children.length;
        rows.insertAdjacentHTML('beforeend', `<div class="fieldset-grid" data-new-guardian>${fields
            .map(([name, text, type, length]) => `<div class="field">
                <label for="guardian-${index}-${name}">${text}</label>
                <input type="${type}" id="guardian-${index}-${name}" data-guardian="${name}" maxlength="${length}" autocomplete="off">
                <p class="field-error" data-error-for="newGuardians.${index}.${name}"></p>
            </div>`).join('')}</div>`);
    };
    add();
    rows.addEventListener('input', onChange);
    document.getElementById('new-guardian-add').addEventListener('click', () => {
        add();
        rows.lastElementChild.querySelector('input').focus();
    });
}

/**
 * Returns the guardians entered for a new player; blocks without any value are left empty so that the
 * positions stay the same as in the form (the errors of the API refer to them).
 *
 * @returns {object[]} The entries, or an empty list when the fields are hidden or nothing is entered.
 */
function newGuardians() {
    if (document.getElementById('new-guardians').hidden) {
        return [];
    }
    const entries = Array.from(document.querySelectorAll('[data-new-guardian]'), (row) => Object.fromEntries(
        Array.from(row.querySelectorAll('[data-guardian]'), (input) => [input.dataset.guardian, input.value.trim()]),
    ));

    return entries.some((entry) => Object.values(entry).some(Boolean)) ? entries : [];
}

/**
 * Copies a person into the form.
 *
 * @param {object} person The person to show.
 */
function fillForm(person) {
    const values = {
        firstName: person.firstName ?? person.contactFirstName ?? '',
        lastName: person.lastName ?? person.contactLastName ?? '',
        birthDate: person.birthDate ?? '',
        sex: person.sex ?? '',
        nationality: person.nationality ?? '',
        motherTongue: person.motherTongue ?? '',
        name: person.name ?? '',
        support: person.support ?? '',
        ahvNumber: person.ahvNumber ?? '',
        jsNumber: person.jsNumber ?? '',
        licenseNumber: person.licenseNumber ?? '',
        personNumber: person.personNumber ?? '',
        email: person.email ?? '',
        phone: person.phone ?? '',
        address: person.address ?? '',
        zip: person.zip ?? '',
        city: person.city ?? '',
        country: person.country ?? 'CH',
        note: person.note ?? '',
    };

    Object.entries(values).forEach(([field, value]) => {
        const element = document.getElementById(field);
        if (element) {
            element.value = value;
        }
    });

    document.getElementById('teamMember').checked = Boolean(person.teamMember);
    document.getElementById('licenseType').value = person.licenseType ?? '';
    document.getElementById('photoConsent').checked = Boolean(person.photoConsent);

    const list = document.getElementById('children-list');
    list.innerHTML = (person.children ?? [])
        .map((child) => `<li><a href="#/persons/${child.id}">${escapeHtml(child.displayName)}</a></li>`)
        .join('');
}

/**
 * Reads the form into the payload of the API.
 *
 * @param {string} personType Person type, `NATURAL` or `LEGAL`.
 * @param {string[]} guardianIds Linked guardians; only sent for a minor team member.
 * @returns {object} The payload.
 */
function collectForm(personType, guardianIds) {
    const coach = !isManager();
    /**
     * Reads the value of a form field.
     *
     * @param {string} id Id of the field.
     * @returns {string} The trimmed value.
     */
    const value = (id) => (document.getElementById(id)?.value ?? '').trim();

    const payload = {
        personType,
        personNumber: value('personNumber'),
        email: value('email'),
        phone: value('phone'),
        address: value('address'),
        zip: value('zip'),
        city: value('city'),
        country: value('country') || 'CH',
        note: document.getElementById('note').value.trim(),
    };

    if (personType === 'LEGAL') {
        payload.name = value('name');
        payload.contactFirstName = value('firstName');
        payload.contactLastName = value('lastName');
        payload.support = document.getElementById('support').value.trim();

        return payload;
    }

    payload.firstName = value('firstName');
    payload.lastName = value('lastName');
    payload.birthDate = value('birthDate');

    const isTeamMember = document.getElementById('teamMember').checked;
    payload.teamMember = isTeamMember;
    if (isTeamMember && !document.getElementById('team-role-field').hidden) {
        payload.teamRole = document.getElementById('teamRole').value;
    }
    if (isTeamMember && !document.getElementById('license-field').hidden) {
        payload.licenseType = value('licenseType');
    }
    if (coach) {
        // A coach sends name, contact details, birth date and the team only.
        ['personNumber', 'note'].forEach((key) => delete payload[key]);
        payload.teamMember = true;
        payload.teamId = value('teamId');
        payload.newGuardians = newGuardians();
        ['ahvNumber', 'sex', 'nationality', 'motherTongue'].forEach((key) => {
            if (value(key) !== '') {
                payload[key] = value(key);
            }
        });
    } else if (isTeamMember) {
        payload.ahvNumber = value('ahvNumber');
        payload.sex = value('sex');
        payload.nationality = value('nationality');
        payload.motherTongue = value('motherTongue');
        payload.jsNumber = value('jsNumber');
        payload.licenseNumber = value('licenseNumber');
        payload.photoConsent = document.getElementById('photoConsent').checked;
        payload.guardianIds = document.getElementById('guardian-field').hidden ? [] : guardianIds;
    }

    return payload;
}

/**
 * Clears every field error of the form.
 */
function clearFieldErrors() {
    document.querySelectorAll('[data-error-for]').forEach((element) => {
        element.textContent = '';
    });
}

/**
 * Wires the delete button, which asks for confirmation inline before deleting.
 *
 * @param {object|null} person The person being edited; null for a new one.
 */
function setUpDeleteButton(person) {
    const button = document.getElementById('delete-button');
    if (!person) {
        return;
    }
    button.hidden = false;

    button.addEventListener('click', () => {
        if (document.getElementById('delete-confirm')) {
            return;
        }

        const confirmation = document.createElement('div');
        confirmation.id = 'delete-confirm';
        confirmation.className = 'confirm';
        confirmation.innerHTML = `
            <p>
                <strong>${escapeHtml(person.displayName)}</strong> wirklich löschen?
                Die Person, ihre Beziehungen und ihre Adresse werden entfernt.
            </p>
            <button type="button" class="button button--danger" id="delete-yes">Ja, löschen</button>
            <button type="button" class="button" id="delete-no">Abbrechen</button>`;
        button.insertAdjacentElement('afterend', confirmation);

        document.getElementById('delete-no').addEventListener('click', () => confirmation.remove());
        document.getElementById('delete-yes').addEventListener('click', async () => {
            try {
                await api.deletePerson(person.id);
                navigate('#/persons');
                showToast('Person gelöscht.');
            } catch (error) {
                confirmation.remove();
                setMessage('form-error', error instanceof ApiError ? error.message : 'Löschen fehlgeschlagen');
            }
        });
    });
}

/**
 * Shows a short confirmation message.
 *
 * @param {string} message The message.
 */
function showToast(message, duration = 2500) {
    const toast = document.createElement('div');
    toast.className = 'toast';
    toast.textContent = message;
    document.body.appendChild(toast);
    window.setTimeout(() => toast.remove(), duration);
}

/* -------------------------------------------------------------------------- */
/* Routing                                                                    */
/* -------------------------------------------------------------------------- */

/**
 * Changes the route.
 *
 * @param {string} hash The new hash, e.g. `#/persons`.
 * @param {boolean} silent Whether to suppress the re-rendering.
 */
function navigate(hash, silent = false) {
    if (window.location.hash === hash) {
        if (!silent) {
            void route();
        }
        return;
    }
    if (silent) {
        window.history.replaceState(null, '', hash);
        return;
    }
    window.location.hash = hash;
}

/**
 * Changes the address and renders the page once. Setting the hash would render it a second time through
 * `hashchange`; two renderings at the same time build parts of the page twice (e.g. the paging).
 *
 * @param {string} hash Address of the page, e.g. `#/my-events`.
 * @returns {Promise<void>}
 */
async function openPage(hash) {
    navigate(hash, true);
    markActiveNav();
    await route();
}

/**
 * Renders the view belonging to the current hash.
 *
 * @returns {Promise<void>}
 */
async function route() {
    // Leaving the activation page (e.g. «Zur Anmeldung») drops the token.
    if (invitationToken !== null && window.location.hash !== '#/invitation') {
        invitationToken = null;
    }
    if (invitationToken !== null) {
        await renderInvitationPage(viewContext, invitationToken, {
            onActivated: async (user) => {
                invitationToken = null;
                state.user = user;
                state.meta = null;
                await ensureMeta();
                renderTopbar();
                await openPage(landingHash());
            },
            onUsed: async () => {
                invitationToken = null;
                state.user = null;
                renderTopbar();
                navigate('#/login', true);
                await renderLogin();
                setMessage('login-external-error', 'Dieser Einladungslink wurde bereits verwendet. Bitte melde dich an.');
            },
        });
        return;
    }
    // The same for the confirmation link of a self-registered helper.
    if (registrationToken !== null && window.location.hash !== '#/registration') {
        registrationToken = null;
    }
    if (registrationToken !== null) {
        await renderInvitationPage(viewContext, registrationToken, {
            onActivated: async (user) => {
                registrationToken = null;
                state.user = user;
                state.meta = null;
                await ensureMeta();
                renderTopbar();
                await openPage(landingHash());
            },
            onUsed: async () => {
                registrationToken = null;
                state.user = null;
                renderTopbar();
                navigate('#/login', true);
                await renderLogin();
                setMessage('login-external-error', 'Dieser Link wurde bereits verwendet. Bitte melde dich an.');
            },
        }, FLOWS.registration);
        return;
    }
    // The privacy statement is open to everybody, signed in or not.
    if (window.location.hash === '#/privacy') {
        await showView('privacy');
        return;
    }
    if (state.user === null && window.location.hash === '#/register') {
        await renderRegistration(viewContext);
        return;
    }
    // The answer link of a reminder works signed in or not.
    if (dataCheckToken !== null && window.location.hash !== '#/data-check-answer') {
        dataCheckToken = null;
    }
    if (dataCheckToken !== null) {
        await renderDataCheckAnswer(viewContext, dataCheckToken);
        return;
    }
    if (rsvpLink !== null && window.location.hash !== '#/rsvp') {
        rsvpLink = null;
    }
    if (rsvpLink !== null) {
        await renderRsvp(viewContext, rsvpLink.token, rsvpLink.answer);
        return;
    }
    // Leaving the page of the reset link drops its token as well.
    if (recoveryToken !== null && window.location.hash !== '#/access') {
        recoveryToken = null;
    }
    if (recoveryToken !== null) {
        await renderRecoveryReset(viewContext, recoveryToken, {
            onDone: async () => {
                recoveryToken = null;
                state.user = null;
                renderTopbar();
                navigate('#/login', true);
                await renderLogin();
                showToast('Das neue Passwort ist gespeichert. Bitte melde dich an.');
            },
        });
        return;
    }
    if (state.user === null && window.location.hash === '#/forgot-access') {
        await renderRecoveryRequest(viewContext);
        return;
    }
    if (state.user === null) {
        await renderLogin();
        return;
    }

    const segments = window.location.hash.replace(/^#\/?/, '').split('/').filter(Boolean);

    if (segments[0] === 'profile') {
        await renderProfile(viewContext, {
            onEmailChanged: (email) => {
                state.user = { ...state.user, email };
                renderTopbar();
            },
            onSignedOutEverywhere: () => {
                state.user = null;
                state.returnTo = null;
                renderTopbar();
                void openPage('#/login');
            },
        });
        return;
    }
    if (segments[0] === 'dashboard') {
        await renderDashboard(viewContext, state.user.roles ?? []);
        return;
    }
    if (segments[0] === 'my-assignments') {
        await renderHelperSignup(viewContext);
        return;
    }
    if (segments[0] === 'cash') {
        await renderTeamCash(viewContext, segments[1] ?? null);
        return;
    }
    if (segments[0] === 'my-events') {
        await renderMyEvents(viewContext, segments[1] ?? null);
        return;
    }
    if (segments[0] === 'data-check' && isManager()) {
        await renderDataChecks(viewContext);
        return;
    }
    if (segments[0] === 'email-addresses' && (isManager() || isCommunication())) {
        await renderEmailAddresses(viewContext, isManager());
        return;
    }
    if (segments[0] === 'group-mails' && maySendGroupMails()) {
        await renderGroupMails(viewContext, segments[1] ?? null);
        return;
    }
    if (segments[0] === 'helper' && segments[1] === 'assignment-types' && isHelperManager()) {
        await renderAssignmentTypes(viewContext);
        return;
    }
    if (segments[0] === 'helper' && segments[1] === 'events' && isHelperManager()) {
        await renderHelperEvents(viewContext);
        return;
    }
    if (segments[0] === 'helper' && segments[1] === 'members' && isHelperManager()) {
        await renderHelperMembers(viewContext);
        return;
    }
    if (segments[0] === 'helper' && segments[1] === 'statistics' && isHelperManager()) {
        await renderHelperStatistics(viewContext);
        return;
    }
    if (segments[0] === 'helper' && segments[1] === 'quotas' && isHelperManager()) {
        await renderHelperQuotas(viewContext);
        return;
    }
    if (segments[0] === 'helper' && segments[1] === 'callout' && segments[2] && isHelperManager()) {
        await renderHelperCallout(viewContext, segments[2]);
        return;
    }
    if (segments[0] === 'helper' && segments[1] === 'print' && segments[2] && isHelperManager()) {
        await renderHelperPrint(viewContext, segments[2]);
        return;
    }
    if (segments[0] === 'helper' && segments[1] === 'event-types' && isHelperManager()) {
        await renderEventTypes(viewContext);
        return;
    }
    if (segments[0] === 'cashctrl' && maySyncCashCtrl()) {
        await renderCashCtrl(viewContext);
        return;
    }
    if (segments[0] === 'contacts' && readsContacts()) {
        if (segments[1]) {
            await renderContactDetail(viewContext, segments[1]);
        } else {
            await renderContactList(viewContext);
        }
        return;
    }
    if (segments[0] === 'awk' && (managesJs() || isManager())) {
        await renderAwk(viewContext);
        return;
    }
    if (segments[0] === 'js' && managesJs()) {
        if (segments[1] === 'persons' && segments[2]) {
            await renderJsPerson(viewContext, segments[2]);
        } else if (segments[1] && segments[2] === 'settlement') {
            await renderJsSettlement(viewContext, segments[1]);
        } else if (segments[1]) {
            await renderJsOffer(viewContext, segments[1]);
        } else {
            await renderJsOffers(viewContext);
        }
        return;
    }
    // Without admin or Geschäftsstelle role only the profile and, for a coach, the person form (without the list)
    // and the own teams are open.
    const coachMayOpen = canCapture() && segments[0] === 'persons' && Boolean(segments[1]);
    const coachReadsTeams = isCoach() && (segments[0] === 'groups' || segments[0] === 'teams');
    const jsPlansTeam = managesJs() && segments[0] === 'teams' && segments[2] === 'events';
    if (!isManager() && !coachMayOpen && !coachReadsTeams && !jsPlansTeam) {
        navigate(landingHash());
        return;
    }
    if (segments[0] === 'seasons') {
        await renderSeasons(viewContext);
        return;
    }
    if (segments[0] === 'season-change' && isManager()) {
        await renderSeasonChange(viewContext);
        return;
    }
    if (segments[0] === 'audit' && isAdmin()) {
        await renderAuditLog(viewContext);
        return;
    }
    if (segments[0] === 'settings' && isAdmin()) {
        await renderSettings(viewContext);
        return;
    }
    if (segments[0] === 'licenses') {
        if (!isManager()) {
            navigate(landingHash());
            return;
        }
        await renderLicenses(viewContext);
        return;
    }
    if (segments[0] === 'teams' && segments[1] && segments[2] === 'events') {
        // The J+S coordination plans the teams of the offers and comes from there.
        const fromJs = managesJs() && !isCoach() && !isManager();
        await renderTeamEvents(viewContext, segments[1], { canEdit: isCoach() || managesJs(), eventId: segments[3], ...(fromJs ? { back: '#/js' } : {}) });
        return;
    }
    if (segments[0] === 'groups' && segments[1] && segments[2] === 'events' && isManager()) {
        await renderTeamEvents(viewContext, segments[1], { canEdit: true, group: true });
        return;
    }
    if (segments[0] === 'groups') {
        // A coach of a single team skips the list. The address is replaced, so that «back» does not lead here again.
        // When loading fails, the list is shown and reports the error.
        if (!segments[1] && !isManager()) {
            const teams = await api.groups().catch(() => []);
            if (teams.length === 1) {
                await openPage(`#/groups/${teams[0].id}`);
                return;
            }
        }
        if (segments[1]) {
            state.lastTeamHash = `#/groups/${segments[1]}`;
            await renderGroupDetail(viewContext, segments[1], !isManager());
        } else {
            await renderGroupList(viewContext, !isManager());
        }
        return;
    }
    if (segments[0] !== 'persons') {
        navigate(landingHash());
        return;
    }
    if (segments[1] === 'new') {
        await renderPersonForm({
            personType: segments[2] === 'legal' ? 'LEGAL' : 'NATURAL',
            id: null,
        });
        return;
    }
    if (segments[1]) {
        await renderPersonForm({ personType: 'NATURAL', id: segments[1] });
        return;
    }

    await renderPersonList();
}

/**
 * Starts the application: it checks the session, loads the metadata and renders
 * the first view.
 *
 * @returns {Promise<void>}
 */
async function start() {
    setUpMenus();
    document.getElementById('logout-button').addEventListener('click', async () => {
        await api.logout();
        state.user = null;
        state.returnTo = null;
        renderTopbar();
        await openPage('#/login');
    });

    // The sign-in ended (refresh token expired or revoked, or signed out in another tab): back to the login page,
    // which leads to the page the person was on.
    api.onSignedOut(() => {
        if (state.user === null) {
            return;
        }
        state.returnTo = window.location.hash;
        state.user = null;
        renderTopbar();
        void openPage('#/login');
    });

    window.addEventListener('hashchange', () => {
        markActiveNav();
        void route();
    });

    // An invitation link carries its token in the address: keep it in memory and remove it from
    // the address, so that it stays out of the history and the referrer.
    const params = new URLSearchParams(window.location.search);
    if (params.has('invitation')) {
        invitationToken = params.get('invitation');
        window.history.replaceState(null, '', window.location.pathname + '#/invitation');
    }

    if (params.has('registration')) {
        registrationToken = params.get('registration');
        window.history.replaceState(null, '', window.location.pathname + '#/registration');
    }
    if (params.has('rsvp')) {
        rsvpLink = { token: params.get('rsvp'), answer: params.get('answer') ?? '' };
        window.history.replaceState(null, '', window.location.pathname + '#/rsvp');
    }
    if (params.has('datacheck')) {
        dataCheckToken = params.get('datacheck');
        window.history.replaceState(null, '', window.location.pathname + '#/data-check-answer');
    }
    if (params.has('access')) {
        recoveryToken = params.get('access');
        window.history.replaceState(null, '', window.location.pathname + '#/access');
    }

    try {
        state.user = await api.restore();
    } catch (error) {
        appElement.innerHTML = '<p class="form-error">Server nicht erreichbar.</p>';
        return;
    }

    if (state.user !== null) {
        await ensureMeta();
    }

    renderTopbar();
    await route();
}

void start();
