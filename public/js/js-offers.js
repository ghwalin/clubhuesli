/**
 * «J+S Anmeldung»: the J+S coordination and the admin put together the offers of «Jugend+Sport» with their courses
 * (teams), complete AHV and J+S numbers and mark an offer as registered.
 *
 * @typedef {{showView: Function, setMessage: Function, showToast: Function, escapeHtml: Function,
 *     formatDate: Function, navigate: Function}} Context
 */

import { api, ApiError } from './api.js';

const STATUS_LABELS = { preparation: 'in Vorbereitung', registered: 'angemeldet', closed: 'abgeschlossen' };

/**
 * Shows the errors of a failed call at the fields and above the form.
 *
 * @param {Context} ctx Application helpers.
 * @param {unknown} error What was thrown.
 */
function showError(ctx, error) {
    ctx.setMessage('js-error', error instanceof ApiError ? error.message : 'Die Aktion ist fehlgeschlagen');
    document.querySelectorAll('#app [data-error-for]').forEach((element) => {
        element.textContent = error instanceof ApiError ? error.messageFor(element.dataset.errorFor) ?? '' : '';
    });
}

/**
 * Removes the errors of an earlier call.
 *
 * @param {Context} ctx Application helpers.
 */
function clearErrors(ctx) {
    ctx.setMessage('js-error', null);
    document.querySelectorAll('#app [data-error-for]').forEach((element) => {
        element.textContent = '';
    });
}

/**
 * Shows the list of the offers.
 *
 * @param {Context} ctx Application helpers.
 * @returns {Promise<void>}
 */
export async function renderJsOffers(ctx) {
    await ctx.showView('js-offers');
    try {
        const offers = await api.jsOffers();
        document.getElementById('js-rows').innerHTML = offers.length === 0
            ? '<tr><td colspan="5" class="hint">Noch kein Angebot erfasst.</td></tr>'
            : offers.map((offer) => `<tr>
                <td><a href="#/js/${offer.id}">${ctx.escapeHtml(offer.name)}</a></td>
                <td>${ctx.escapeHtml(offer.seasonName ?? '–')}</td>
                <td>${ctx.formatDate(offer.startDate)} – ${ctx.formatDate(offer.endDate)}</td>
                <td>NG ${offer.userGroup}</td>
                <td>${STATUS_LABELS[offer.status]}${offer.urgent ? ' <span class="badge badge--minor">dringend anmelden</span>' : ''}</td>
            </tr>`).join('');
    } catch (error) {
        showError(ctx, error);
    }
}

/**
 * Returns the table of the leaders or participants of a course.
 *
 * @param {Context} ctx Application helpers.
 * @param {object} course The course.
 * @param {string} key `leaders` or `participants`.
 * @param {string} title Heading of the column.
 * @param {boolean} readOnly Whether the selection is locked.
 * @returns {string} The HTML.
 */
function personTable(ctx, course, key, title, readOnly) {
    const rows = course[key].map((person) => `<tr>
            <td><input type="checkbox" data-team="${course.teamId}" data-person="${person.id}" ${person.included ? 'checked' : ''}
                    ${readOnly ? 'disabled' : ''} aria-label="${ctx.escapeHtml(person.displayName)} nimmt teil"></td>
            <td><a href="#/js/persons/${person.id}">${ctx.escapeHtml(person.displayName)}</a></td>
            <td>${person.included && person.missing.length > 0
        ? `<span class="badge badge--minor">fehlt: ${ctx.escapeHtml(person.missing.join(', '))}</span>`
        : ''}</td>
        </tr>`).join('') || '<tr><td colspan="3" class="hint">Niemand.</td></tr>';

    return `<table class="table">
        <thead><tr><th>Dabei</th><th>${title}</th><th>Angaben</th></tr></thead>
        <tbody>${rows}</tbody>
    </table>`;
}

/**
 * Shows one offer: its data, the registration and the courses with their persons.
 *
 * @param {Context} ctx Application helpers.
 * @param {string} id Id of the offer, or `new`.
 * @returns {Promise<void>}
 */
export async function renderJsOffer(ctx, id) {
    await ctx.showView('js-offer');
    const isNew = id === 'new';
    let options;
    let offer = null;
    try {
        [options, offer] = await Promise.all([api.jsOptions(), isNew ? null : api.jsOffer(id)]);
    } catch (error) {
        showError(ctx, error);
        return;
    }

    const field = (name) => document.getElementById(`js-${name}`);
    field('season').innerHTML = options.seasons
        .map((season) => `<option value="${season.id}">${ctx.escapeHtml(season.name)}</option>`).join('');
    field('user-group').innerHTML = '<option value="">– bitte wählen –</option>'
        + options.userGroups.map((group) => `<option value="${group}">NG ${group}</option>`).join('');
    // A team that is no longer active stays selectable while it is a course of this offer.
    const teams = new Map(options.teams.map((team) => [team.id, team.name]));
    (offer?.courses ?? []).forEach((course) => teams.set(course.teamId, course.name));
    field('teams').innerHTML = Array.from(teams, ([teamId, name]) => `<div class="field field--checkbox"><label>
            <input type="checkbox" name="team" value="${teamId}" ${offer?.teamIds.includes(teamId) ? 'checked' : ''}>
            ${ctx.escapeHtml(name)}
        </label></div>`).join('') || '<p class="hint">Es gibt noch keine Teams.</p>';

    const fill = () => {
        field('title').textContent = offer.name;
        field('name').value = offer.name;
        field('season').value = String(offer.seasonId);
        field('start').value = offer.startDate;
        field('end').value = offer.endDate;
        field('user-group').value = String(offer.userGroup);
        const registered = offer.registeredAt
            ? ` am ${new Date(offer.registeredAt).toLocaleDateString('de-CH')} durch ${offer.registeredBy ?? 'unbekannt'}, Angebotsnummer ${offer.offerNumber}`
            : '';
        field('status').textContent = `Status: ${STATUS_LABELS[offer.status]}${registered}.`
            + (offer.urgent ? ' Der Beginn ist weniger als 30 Tage entfernt: bitte dringend anmelden.' : '');
        field('register').hidden = offer.status !== 'preparation';
        field('settlement').hidden = false;
        field('settlement').href = `#/js/${offer.id}/settlement`;
        field('delete').hidden = offer.status !== 'preparation';

        const readOnly = offer.status === 'closed';
        field('courses').innerHTML = offer.courses.map((course) => `<h2>Kurs ${ctx.escapeHtml(course.name ?? '')}</h2>
            <p><a class="button button--small" href="#/teams/${course.teamId}/events">Termine ${ctx.escapeHtml(course.name ?? '')}</a></p>
            ${personTable(ctx, course, 'leaders', 'Leitende', readOnly)}
            ${personTable(ctx, course, 'participants', 'Teilnehmende', readOnly)}`).join('');
    };
    if (offer !== null) {
        fill();
    }

    document.getElementById('js-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const saved = await api.saveJsOffer(offer?.id ?? null, {
                name: field('name').value,
                seasonId: Number(field('season').value),
                startDate: field('start').value,
                endDate: field('end').value,
                userGroup: Number(field('user-group').value),
                teamIds: Array.from(document.querySelectorAll('input[name="team"]:checked'), (input) => input.value),
            });
            ctx.showToast('Gespeichert.');
            if (offer === null) {
                ctx.navigate(`#/js/${saved.id}`);
                return;
            }
            offer = saved;
            clearErrors(ctx);
            fill();
        } catch (error) {
            showError(ctx, error);
        }
    });
    document.getElementById('js-register').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            offer = await api.registerJsOffer(offer.id, field('number').value);
            ctx.showToast('Als angemeldet markiert.');
            clearErrors(ctx);
            fill();
        } catch (error) {
            showError(ctx, error);
        }
    });
    field('delete').addEventListener('click', async () => {
        if (!window.confirm(`Angebot «${offer.name}» wirklich löschen?`)) {
            return;
        }
        try {
            await api.deleteJsOffer(offer.id);
            ctx.navigate('#/js');
        } catch (error) {
            showError(ctx, error);
        }
    });
    field('courses').addEventListener('change', async (event) => {
        const box = event.target.closest('[data-person]');
        if (!box) {
            return;
        }
        try {
            offer = await api.includeInJsCourse(offer.id, box.dataset.team, box.dataset.person, box.checked);
            fill();
        } catch (error) {
            box.checked = !box.checked;
            showError(ctx, error);
        }
    });
}

/**
 * Shows one person of a course; only AHV and J+S number can be changed.
 *
 * @param {Context} ctx Application helpers.
 * @param {string} id Id of the person.
 * @returns {Promise<void>}
 */
export async function renderJsPerson(ctx, id) {
    await ctx.showView('js-person');
    document.getElementById('js-back').addEventListener('click', () => window.history.back());

    let person;
    try {
        person = await api.jsPerson(id);
    } catch (error) {
        document.getElementById('js-person-form').hidden = true;
        showError(ctx, error);
        return;
    }

    document.getElementById('js-person-title').textContent = person.displayName;
    const address = [person.address, `${person.zip ?? ''} ${person.city ?? ''}`.trim()].filter(Boolean).join(', ');
    document.getElementById('js-person-fields').innerHTML = [
        ['Geburtsdatum', ctx.formatDate(person.birthDate)],
        ['Adresse', address],
        ['E-Mail', person.email],
        ['Telefon', person.phone],
    ].map(([label, value]) => `<div class="field">
            <span class="field-label">${label}</span>
            <p class="static-value">${ctx.escapeHtml(value || '–')}</p>
        </div>`).join('');
    document.getElementById('js-sex').value = person.sex ?? '';
    document.getElementById('js-nationality').value = person.nationality ?? '';
    document.getElementById('js-mother-tongue').value = person.motherTongue ?? '';
    document.getElementById('js-ahv').value = person.ahvNumber ?? '';
    document.getElementById('js-js-number').value = person.jsNumber ?? '';

    document.getElementById('js-person-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await api.saveJsPerson(id, {
                ahvNumber: document.getElementById('js-ahv').value.trim(),
                jsNumber: document.getElementById('js-js-number').value.trim(),
                sex: document.getElementById('js-sex').value,
                nationality: document.getElementById('js-nationality').value,
                motherTongue: document.getElementById('js-mother-tongue').value,
            });
            clearErrors(ctx);
            ctx.showToast('Gespeichert.');
        } catch (error) {
            showError(ctx, error);
        }
    });
}
