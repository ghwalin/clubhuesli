/**
 * «Protokoll»: the admin reads the sign-ins and the role changes of the last 90 days.
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/** Labels of the kinds of entries. */
const KINDS = {
    login: 'Anmeldung',
    role_assigned: 'Rolle zugewiesen',
    role_removed: 'Rolle entzogen',
    token_reuse: 'Token wiederverwendet',
    logout_all: 'Überall abgemeldet',
    js_reopened: 'J+S-Angebot wieder geöffnet',
    sensitive_changed: 'Sensible Daten geändert',
    guardian_linked: 'Erziehungsberechtigte verknüpft',
    guardian_confirmed: 'Erziehungsberechtigte bestätigt',
};

/** Labels of the sign-in methods. */
const METHODS = { password: 'Passwort', passkey: 'Passkey', microsoft: 'Microsoft' };
/** Labels of the results of a sign-in. */
const RESULTS = { ok: 'erfolgreich', wrong: 'falsch', locked: 'gesperrt', rejected: 'abgelehnt' };
/** Labels of the roles. */
const ROLES = { admin: 'Admin', office: 'Geschäftsstelle', coach: 'Coach', sports_manager: 'Sportchefin', helper_coordinator: 'Helferkoordinatorin', finance: 'Finanzen', js_coordinator: 'J+S Koordination', communication: 'Kommunikation' };

/**
 * Renders the audit log.
 *
 * @param {{showView: Function, setMessage: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderAuditLog(ctx) {
    await ctx.showView('audit-log');

    /**
     * Formats a UTC moment of the database as local date and time.
     *
     * @param {string} moment `YYYY-MM-DD HH:MM:SS` in UTC.
     * @returns {string} E.g. `17.12.2026 16:25`.
     */
    const when = (moment) => new Date(`${moment.replace(' ', 'T')}Z`).toLocaleString('de-CH', { dateStyle: 'short', timeStyle: 'short' });

    const pager = new Pager(document.getElementById('audit-table'), () => void load(), 'Protokoll');

    const load = async () => {
        ctx.setMessage('audit-error', null);
        try {
            const entries = await api.auditLog({
                kind: document.getElementById('audit-kind').value,
                result: document.getElementById('audit-result').value,
            });
            document.getElementById('audit-table').hidden = entries.length === 0;
            document.getElementById('audit-empty').hidden = entries.length > 0;
            document.getElementById('audit-rows').innerHTML = pager.slice(entries).map((entry) => {
                const person = entry.personName ?? entry.email ?? 'unbekannt';
                const isLogin = entry.kind === 'login';
                const kind = KINDS[entry.kind] ?? entry.kind;
                const isRole = entry.kind === 'role_assigned' || entry.kind === 'role_removed';
                let details = '';
                if (isLogin) {
                    details = `${METHODS[entry.method] ?? entry.method}: ${RESULTS[entry.result] ?? entry.result}`;
                } else if (isRole) {
                    details = `${ROLES[entry.detail] ?? entry.detail}${entry.actorName ? ` (durch ${entry.actorName})` : ''}`;
                }
                return `<tr>
                    <td data-label="Zeitpunkt">${ctx.escapeHtml(when(entry.loggedAt))}</td>
                    <td data-label="Art">${ctx.escapeHtml(kind)}</td>
                    <td data-label="Person">${ctx.escapeHtml(person)}</td>
                    <td data-label="Details">${ctx.escapeHtml(details)}</td>
                    <td data-label="IP-Adresse">${ctx.escapeHtml(entry.ip ?? '–')}</td>
                </tr>`;
            }).join('');
        } catch (error) {
            ctx.setMessage('audit-error', error instanceof ApiError ? error.message : 'Das Protokoll konnte nicht geladen werden');
        }
    };

    const restart = () => {
        pager.reset();
        void load();
    };
    document.getElementById('audit-kind').addEventListener('change', restart);
    document.getElementById('audit-result').addEventListener('change', restart);
    await load();
}
