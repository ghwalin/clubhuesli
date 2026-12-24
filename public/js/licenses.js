/**
 * «Offene Lizenzen»: admin and Geschäftsstelle see the players whose licence still has to be applied for
 * at the association, mark them as «beantragt» and later as granted.
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/**
 * Renders the view of the licences.
 *
 * @param {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function}} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderLicenses(ctx) {
    await ctx.showView('licenses');

    /**
     * Formats a database moment for the display.
     *
     * @param {string|null} moment `YYYY-MM-DD HH:MM:SS`.
     * @returns {string} `DD.MM.YYYY`, or a dash.
     */
    const day = (moment) => (moment ? moment.slice(0, 10).split('-').reverse().join('.') : '–');

    const openPager = new Pager(document.getElementById('license-rows').closest('table'), () => void load(), 'Offene Lizenzen');
    const donePager = new Pager(document.getElementById('license-done-rows').closest('table'), () => void load(), 'Beantragte Lizenzen');

    const load = async () => {
        ctx.setMessage('license-error', null);
        try {
            const [open, done] = await Promise.all([api.licenses(true), api.licenses(false)]);
            document.getElementById('license-rows').innerHTML = open.length === 0
                ? '<tr><td colspan="6" class="hint">Keine offenen Lizenzen.</td></tr>'
                : openPager.slice(open).map((row) => `<tr>
                    <td><a href="#/persons/${row.id}">${ctx.escapeHtml(row.displayName)}</a></td>
                    <td>${ctx.escapeHtml(row.teams.join(', ') || '–')}</td>
                    <td>${ctx.escapeHtml(row.licenseTypeLabel)}</td>
                    <td>${ctx.escapeHtml(row.statedBy ?? '–')}</td>
                    <td>${day(row.statedAt)}</td>
                    <td class="table__actions"><button type="button" class="button button--small button--primary" data-applied="${row.id}">Beantragt</button></td>
                </tr>`).join('');
            document.getElementById('license-done-rows').innerHTML = done.length === 0
                ? '<tr><td colspan="6" class="hint">Noch nichts beantragt.</td></tr>'
                : donePager.slice(done).map((row) => `<tr>
                    <td><a href="#/persons/${row.id}">${ctx.escapeHtml(row.displayName)}</a></td>
                    <td>${ctx.escapeHtml(row.teams.join(', ') || '–')}</td>
                    <td>${ctx.escapeHtml(row.licenseTypeLabel)}</td>
                    <td>${day(row.appliedAt)}</td>
                    <td>${ctx.escapeHtml(row.appliedBy ?? '–')}</td>
                    <td class="table__actions"><button type="button" class="button button--small button--primary" data-granted="${row.id}">Lizenz erteilt</button></td>
                </tr>`).join('');
            document.querySelectorAll('[data-applied]').forEach((button) => button.addEventListener('click', async () => {
                try {
                    await api.markLicenseApplied(button.dataset.applied);
                    ctx.showToast('Als beantragt markiert.');
                    await load();
                } catch (error) {
                    ctx.setMessage('license-error', error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen');
                }
            }));
            document.querySelectorAll('[data-granted]').forEach((button) => button.addEventListener('click', async () => {
                try {
                    await api.markLicenseGranted(button.dataset.granted);
                    ctx.showToast('Lizenz ist aktiv.');
                    await load();
                } catch (error) {
                    ctx.setMessage('license-error', error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen');
                }
            }));
        } catch (error) {
            ctx.setMessage('license-error', error instanceof ApiError ? error.message : 'Lizenzen konnten nicht geladen werden');
        }
    };

    await load();
}
