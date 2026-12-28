/**
 * The list of attendance controls (AWK) of the J+S courses.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { ACTIVITY_LABELS, showAttendanceBox } from './attendance-box.js';

/**
 * Shows the open controls, on request also the confirmed ones, and for J+S coordination and admin the events of the
 * course teams that can be marked as training day.
 *
 * @param {Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderAwk(ctx) {
    await ctx.showView('awk');
    const all = document.getElementById('awk-all');
    const rows = document.getElementById('awk-rows');

    async function refresh() {
        let result;
        try {
            result = await api.attendanceControls(all.checked);
        } catch (error) {
            ctx.setMessage('awk-error', error instanceof ApiError ? error.message : 'Termine konnten nicht geladen werden');
            return;
        }
        rows.innerHTML = result.events.map((event) => `<tr>
            <td>${ctx.formatDate(event.date)}, ${ctx.escapeHtml(event.startTime)}</td>
            <td>${ctx.escapeHtml(event.teamName ?? '')}</td>
            <td>${ACTIVITY_LABELS[event.activityType]}</td>
            <td>${event.confirmed ? 'erfasst' : 'offen'}${event.readOnly ? ' (abgeschlossen)' : ''}</td>
            <td class="table__actions"><button type="button" class="button button--small" data-open="${event.id}">${event.readOnly ? 'Ansehen' : 'Erfassen'}</button></td>
        </tr>`).join('') || '<tr><td colspan="5" class="hint">Keine offenen Anwesenheitskontrollen.</td></tr>';
        rows.querySelectorAll('[data-open]').forEach((button) => button.addEventListener('click', () => {
            void showAttendanceBox(ctx, button.dataset.open, button.closest('table'), { errorId: 'awk-error', onSaved: refresh });
        }));

        document.getElementById('awk-outings').hidden = result.outings.length === 0;
        const outings = document.getElementById('awk-outing-rows');
        outings.innerHTML = result.outings.map((event) => `<tr>
            <td>${ctx.formatDate(event.date)}</td>
            <td>${ctx.escapeHtml(event.teamName ?? '')}</td>
            <td>${ctx.escapeHtml(event.title ?? 'Anlass')}</td>
            <td class="table__actions"><button type="button" class="button button--small" data-day="${event.id}" data-mark="${!event.trainingDay}">
                ${event.trainingDay ? 'Kein Trainingstag' : 'Als Trainingstag'}</button></td>
        </tr>`).join('');
        outings.querySelectorAll('[data-day]').forEach((button) => button.addEventListener('click', async () => {
            try {
                await api.markTrainingDay(button.dataset.day, button.dataset.mark === 'true');
                await refresh();
            } catch (error) {
                ctx.setMessage('awk-error', error instanceof ApiError ? error.message : 'Speichern fehlgeschlagen');
            }
        }));
    }

    all.addEventListener('change', () => { void refresh(); });
    await refresh();
}
