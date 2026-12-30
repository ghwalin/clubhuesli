/**
 * Dashboard, the first page after the login. Which elements a person sees follows from its roles, teams and
 * children (`specifications/dashboard.md`); whoever fulfils several of them sees the combination.
 * Each element loads on its own, so that one failure does not hide the others.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { ACTIVITY_LABELS, showAttendanceBox } from './attendance-box.js';
import { renderEventList, renderOpenAssignments } from './attendance.js';

/** How many days ahead own dates and helper events are shown. */
const NEAR_DAYS = 14;

/** How many days ahead open helper assignments are shown. */
const OPEN_DAYS = 28;

/**
 * Formats a date as `YYYY-MM-DD` in local time.
 *
 * @param {number} [daysAhead] Days after today.
 * @returns {string} The text.
 */
function isoDay(daysAhead = 0) {
    const date = new Date();
    date.setDate(date.getDate() + daysAhead);
    const pad = (value) => String(value).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * Tells which elements a person sees.
 *
 * @param {string[]} roles Roles of the account.
 * @param {Array<{groupType: string, role: string}>|null} memberships Memberships of the current season, or null when
 *     they cannot be read; then nothing about teams is hidden by mistake.
 * @param {Array<object>} children Minor children of the person.
 * @returns {{licenses: boolean, anlaesse: boolean, teamEvents: boolean, openHelper: boolean, fines: boolean, jsEvents: boolean}}
 *     The elements.
 */
function elementsFor(roles, memberships, children) {
    const has = (role) => roles.includes(role);
    const inTeam = (role) => memberships === null || memberships.some((item) => item.groupType === 'TEAM' && item.role === role);
    const management = has('admin') || has('office');
    const coach = has('coach') || has('sports_manager') || inTeam('COACH');
    const personal = coach || inTeam('PLAYER') || children.length > 0;
    const jsCoordination = has('js_coordinator');

    return {
        licenses: management,
        anlaesse: has('helper_coordinator'),
        teamEvents: personal,
        // Also a helper: an account without a role, a team and a child.
        openHelper: personal || has('helper_coordinator') || (!management && !jsCoordination),
        fines: personal || has('office'),
        // The role, not only the team assignment: the server lists the controls for the role.
        jsEvents: has('coach') || has('sports_manager') || jsCoordination,
    };
}

/**
 * Shows the dashboard.
 *
 * @param {Context} ctx Application helpers.
 * @param {string[]} roles Roles of the account.
 * @returns {Promise<void>}
 */
export async function renderDashboard(ctx, roles) {
    await ctx.showView('dashboard');
    const title = document.querySelector('#app .page-title');
    const element = (id) => document.getElementById(id);

    /**
     * Runs one part of the page and shows its error there.
     *
     * @param {string} messageId Id of the error element of the part.
     * @param {() => Promise<void>} part Loads and renders the part.
     * @returns {Promise<void>}
     */
    async function load(messageId, part) {
        ctx.setMessage(messageId, null);
        try {
            await part();
        } catch (error) {
            ctx.setMessage(messageId, error instanceof ApiError ? error.message : 'Die Daten konnten nicht geladen werden');
        }
    }

    const [memberships, children] = await Promise.all([
        api.myMemberships().then((result) => result.memberships).catch(() => null),
        api.myChildren().catch(() => []),
    ]);
    const shown = elementsFor(roles, memberships, children);
    /** The person itself and its children: whose dates are shown. */
    const subjects = [{ id: '', label: 'Persönlich' }, ...children.map((child) => ({ id: child.id, label: child.displayName }))];
    const forChild = (id) => (id === '' ? {} : { childId: id });
    /** Teams the person coaches today. */
    const coachedTeams = new Set((memberships ?? [])
        .filter((item) => item.role === 'COACH' && (!item.exitDate || item.exitDate >= isoDay()))
        .map((item) => String(item.groupId).toLowerCase()));

    /**
     * Loads a list of the person and of each child and merges them by date and time.
     *
     * @param {(query: object) => Promise<Array<object>>} read Reads the list of one subject.
     * @returns {Promise<Array<object>>} The entries; with children each one says whose it is.
     */
    async function merged(read) {
        const lists = await Promise.all(subjects.map(async (subject) => (await read({
            from: isoDay(), to: isoDay(NEAR_DAYS), ...forChild(subject.id),
        })).map((entry) => ({
            ...entry, subjectId: subject.id, subjectLabel: children.length === 0 ? null : subject.label,
        }))));

        return lists.flat().sort((a, b) => `${a.date} ${a.startTime}`.localeCompare(`${b.date} ${b.startTime}`));
    }

    const events = () => load('dashboard-events-error', async () => {
        const next = (await merged((query) => api.myEvents(query)))
            .filter((event) => event.kind !== 'event' && event.status !== 'cancelled');
        renderEventList(ctx, element('dashboard-events'), next, 'Keine Trainings oder Matches in den nächsten 2 Wochen.', {
            subject: '',
            messageId: 'dashboard-events-error',
            confirmation: (what, id) => (id === ''
                ? `Du bist ${what}.`
                : `${children.find((child) => child.id === id).displayName} ist ${what}.`),
            onAnswered: events,
            showsParticipants: (event) => roles.includes('sports_manager')
                || (roles.includes('coach') && coachedTeams.has(String(event.teamId).toLowerCase())),
        });
    });

    /** Links to the calendar of each coached team; the sports manager coaches all of them. */
    const teamLinks = () => load('dashboard-events-error', async () => {
        let teams = [];
        if (roles.includes('sports_manager')) {
            teams = (await api.groups()).filter((group) => group.groupType === 'TEAM' && group.status === 'ACTIVE');
        } else if (roles.includes('coach')) {
            teams = (memberships ?? [])
                .filter((item) => coachedTeams.has(String(item.groupId).toLowerCase()))
                .map((item) => ({ id: item.groupId, name: item.groupName }));
        }
        // One link per team, also with several memberships in it.
        const links = [...new Map(teams.map((team) => [team.id, team.name]))].sort((a, b) => a[1].localeCompare(b[1], 'de'));
        element('dashboard-team-links').hidden = links.length === 0;
        element('dashboard-team-links').innerHTML = links.map(([id, name]) => `<a class="button button--small" href="#/teams/${ctx.escapeHtml(id)}/events">Termine ${ctx.escapeHtml(name)}</a>`).join('');
    });

    const assignments = () => load('dashboard-assignments-error', async () => {
        const next = await merged((query) => api.myCalendarAssignments(query));
        element('dashboard-assignments-empty').hidden = next.length > 0;
        element('dashboard-assignments').innerHTML = next.map((entry) => `<li class="event-list__item">
            <div class="event-list__line">
                <span class="event-list__when">${ctx.formatDate(entry.date)}, ${ctx.escapeHtml(entry.startTime)}–${ctx.escapeHtml(entry.endTime)}</span>
                <span class="event-list__what">${entry.subjectLabel === null ? '' : `<span class="badge">${ctx.escapeHtml(entry.subjectLabel)}</span> `}${ctx.escapeHtml(entry.label)}
                    <span class="hint">${ctx.escapeHtml([entry.eventLabel, entry.location].filter(Boolean).join(', '))}</span></span>
            </div>
        </li>`).join('');
    });

    const helper = () => load('dashboard-helper-error', async () => {
        const last = isoDay(OPEN_DAYS);
        const available = await api.availableHelperAssignments({ onlyOpen: true, includeConflicts: true });
        renderOpenAssignments(ctx, available.filter((event) => event.date <= last), 'dashboard-helper-list', 'dashboard-helper-empty');
    });

    const cash = () => load('dashboard-cash-error', async () => {
        const teams = await api.myCashTeams();
        const cashes = await Promise.all(teams.map(async (team) => ({ team, cash: await api.teamCash(team.id) })));
        // The own account and those of the children only: a treasurer also receives the accounts of the others.
        const childIds = new Set(children.map((child) => child.id));
        const open = cashes.flatMap(({ team, cash: data }) => data.accounts
            .filter((account) => (account.self || childIds.has(account.personId)) && account.open > 0)
            .map((account) => ({
                team, amount: account.open, paymentInfo: data.paymentInfo, child: account.self ? null : account.name,
            })));
        element('dashboard-cash-empty').hidden = open.length > 0;
        element('dashboard-cash-list').innerHTML = open.map(({ team, amount, paymentInfo, child }) => `<li>
            <a href="#/cash/${ctx.escapeHtml(team.id)}">${ctx.escapeHtml(team.name)}</a>${child === null ? '' : ` (${ctx.escapeHtml(child)})`}:
            <strong>CHF ${amount.toFixed(2)}</strong>
            ${paymentInfo === null ? '' : `<span class="hint">Bezahlen an: ${ctx.escapeHtml(paymentInfo)}</span>`}
        </li>`).join('');
    });

    const profile = async () => {
        let data;
        try {
            ({ profile: data } = await api.profile());
        } catch (error) {
            return; // only a hint: without the profile there is nothing to say
        }
        const personal = data.personal ?? {};
        const missing = [
            [personal.phone, 'Telefon'],
            [data.email || personal.contactEmail, 'E-Mail'],
            [personal.address && personal.zip && personal.city, 'Adresse'],
        ].filter(([value]) => !value).map(([, label]) => label);
        element('dashboard-profile').hidden = missing.length === 0;
        element('dashboard-profile-missing').textContent = `Es fehlt: ${missing.join(', ')}.`;
    };

    const anlaesse = () => load('dashboard-anlass-error', async () => {
        const last = isoDay(NEAR_DAYS);
        const next = (await api.helperEvents(true)).filter((event) => event.date <= last);
        element('dashboard-anlass-empty').hidden = next.length > 0;
        element('dashboard-anlass-table').hidden = next.length === 0;
        element('dashboard-anlass-rows').innerHTML = next.map((event) => `<tr>
            <td data-label="Datum">${ctx.escapeHtml(ctx.formatDate(event.date))}<br><span class="hint">${ctx.escapeHtml(event.startTime)}–${ctx.escapeHtml(event.endTime)}</span></td>
            <td data-label="Anlass">${ctx.escapeHtml(event.label)}<br><span class="hint">${ctx.escapeHtml(event.eventTypeLabel ?? '')}</span></td>
            <td data-label="Schichten">${event.shiftCount}</td>
            <td data-label="Einsätze">${event.openCount} offen von ${event.assignmentCount}</td>
            <td data-label="Status">${event.status === 'active' ? 'aktiv' : '<span class="badge badge--minor">abgesagt</span>'}${(event.gameWarnings ?? []).length > 0 ? '<br><span class="badge badge--minor">Spiel geändert</span>' : ''}</td>
        </tr>`).join('');
    });

    const licenses = () => load('dashboard-license-error', async () => {
        const [open, applied] = await Promise.all([api.licenses(true), api.licenses(false)]);
        const rows = [
            ...open.map((row) => ({ ...row, state: 'offen', date: row.statedAt })),
            ...applied.map((row) => ({ ...row, state: 'beantragt', date: row.appliedAt })),
        ];
        element('dashboard-license-empty').hidden = rows.length > 0;
        element('dashboard-license-table').hidden = rows.length === 0;
        element('dashboard-license-rows').innerHTML = rows.map((row) => `<tr>
            <td data-label="Name"><a href="#/licenses">${ctx.escapeHtml(row.displayName)}</a></td>
            <td data-label="Team">${ctx.escapeHtml(row.teams.join(', ') || '–')}</td>
            <td data-label="Stand">${row.state}</td>
            <td data-label="Datum">${row.date ? ctx.escapeHtml(ctx.formatDate(row.date.slice(0, 10))) : '–'}</td>
        </tr>`).join('');
    });

    /** Events of the J+S courses whose attendance is not confirmed: the coordination sees all, a coach the own teams. */
    const jsEvents = () => load('dashboard-js-error', async () => {
        // The view of all controls is not for a coach without a further role.
        element('dashboard-js-all').hidden = !['admin', 'office', 'js_coordinator'].some((role) => roles.includes(role));
        let { events: open } = await api.attendanceControls(false);
        if (!roles.includes('js_coordinator') && !roles.includes('sports_manager') && memberships !== null) {
            // An admin or the Geschäftsstelle gets all teams from the server, here only the coached ones count.
            open = open.filter((event) => coachedTeams.has(String(event.teamId).toLowerCase()));
        }
        element('dashboard-js-empty').hidden = open.length > 0;
        element('dashboard-js-table').hidden = open.length === 0;
        element('dashboard-js-rows').innerHTML = open.map((event) => `<tr>
            <td data-label="Datum">${ctx.escapeHtml(ctx.formatDate(event.date))}, ${ctx.escapeHtml(event.startTime)}</td>
            <td data-label="Team">${ctx.escapeHtml(event.teamName ?? '')}</td>
            <td data-label="Aktivität">${ACTIVITY_LABELS[event.activityType]}</td>
            <td class="table__actions"><button type="button" class="button button--small" data-open="${event.id}">Abschliessen</button></td>
        </tr>`).join('');
        element('dashboard-js-rows').querySelectorAll('[data-open]').forEach((button) => button.addEventListener('click', () => {
            void showAttendanceBox(ctx, button.dataset.open, element('dashboard-js-table'), {
                errorId: 'dashboard-js-error', onSaved: jsEvents,
            });
        }));
    });

    const parts = [
        ['dashboard-license-card', shown.licenses, licenses],
        ['dashboard-anlass-card', shown.anlaesse, anlaesse],
        ['dashboard-team-events', shown.teamEvents, events],
        ['dashboard-js-card', shown.jsEvents, jsEvents],
        ['dashboard-helper-card', shown.openHelper, helper],
        ['dashboard-cash-card', shown.fines, cash],
    ].filter(([, visible]) => visible);
    // For a coach the open controls are what is to be done first.
    if (roles.includes('coach') || roles.includes('sports_manager')) {
        element('dashboard-license-card').before(element('dashboard-js-card'));
    }
    parts.forEach(([id]) => { element(id).hidden = false; });
    await Promise.all([profile(), assignments(), teamLinks(), ...parts.map(([, , part]) => part())]);
    // All parts are filled: nothing moves any more (the browser tests wait for this before they click).
    title.dataset.loaded = 'true';
}
