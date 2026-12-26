/**
 * Icons for buttons.
 *
 * Buttons are written with text only (in the views and in the templates of the scripts). This module adds the icon in
 * front of the text by looking at the label, so that the same label always gets the same icon and no template has to
 * be touched. The text stays: the icon is decoration (`aria-hidden`) and adds nothing to the accessible name.
 *
 * A button opts out with `data-no-icon`.
 */

/** Icons (24×24, stroke, in the style of Lucide). */
const ICONS = {
    pencil: '<path d="M17 3a2.85 2.85 0 0 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/>',
    trash: '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/>',
    copy: '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    save: '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8"/><path d="M7 3v5h8"/>',
    x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    plus: '<path d="M5 12h14"/><path d="M12 5v14"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    back: '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
    eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    print: '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
    link: '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
    mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    key: '<circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.7 12.3 9.8-9.8"/><path d="m16 7 3 3"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    userPlus: '<circle cx="9" cy="8" r="4"/><path d="M1 21a8 8 0 0 1 16 0"/><path d="M19 8v6"/><path d="M16 11h6"/>',
    logIn: '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/>',
    logOut: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
    ban: '<circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/>',
    power: '<path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.8 0"/>',
    undo: '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-15-6.7L3 13"/>',
};

/** Rules in order: the first pattern that matches the label (trimmed) decides. */
const RULES = [
    [/^(Ja, )?löschen$/i, 'trash'],
    [/^entfernen$/i, 'trash'],
    [/^bearbeiten$/i, 'pencil'],
    [/^zuordnung$/i, 'link'],
    [/^duplizieren$/i, 'copy'],
    [/speichern/i, 'save'],
    [/^(abbrechen|schliessen|später einrichten)$/i, 'x'],
    [/widerrufen$/i, 'ban'],
    [/^(absagen|nicht dabei|abwählen|zurückziehen|beenden)$/i, 'ban'],
    [/^(deaktivieren)$/i, 'power'],
    [/^(aktivieren|reaktivieren|wieder aufnehmen)$/i, 'undo'],
    [/^(dabei|ok|zur kenntnis genommen)$/i, 'check'],
    [/link kopieren$/i, 'link'],
    [/link (erzeugen|anfordern)$|^neuen (einladungs)?link/i, 'link'],
    [/e-mail senden$|^e-mail$/i, 'mail'],
    [/^(zugang zurücksetzen|passwort ändern|passkey)/i, 'key'],
    [/^(zurück|zur übersicht)/i, 'back'],
    [/auf allen geräten abmelden|^abmelden$/i, 'logOut'],
    [/registrier/i, 'userPlus'],
    [/anmelden$|^zur anmeldung$/i, 'logIn'],
    [/hinzufügen$|^(zuordnen|erstellen|gruppe anlegen|weitere person erfassen)$/i, 'plus'],
    [/^(öffnen|details|vorschau)$/i, 'eye'],
    [/^druck|^drucken$/i, 'print'],
    [/kalenderprogramm|termine$|^heute$/i, 'calendar'],
    [/^mein profil$/i, 'user'],
];

/**
 * Returns the icon name for a label.
 *
 * @param {string} label Text of the button.
 * @returns {string|null} The name, or null when no icon fits.
 */
export function iconFor(label) {
    const text = label.replace(/\s+/g, ' ').trim();
    const rule = RULES.find(([pattern]) => pattern.test(text));

    return rule === undefined ? null : rule[1];
}

/**
 * Puts the icon in front of the text of a button, unless it has one already.
 *
 * @param {HTMLElement} button The button.
 */
function decorate(button) {
    if (button.dataset.noIcon !== undefined || button.querySelector(':scope > .icon') !== null) {
        return;
    }
    const name = iconFor(button.textContent ?? '');
    if (name === null) {
        return;
    }
    button.insertAdjacentHTML(
        'afterbegin',
        `<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${ICONS[name]}</svg>`,
    );
}

/** Decorates all buttons of the page. */
function decorateAll() {
    document.querySelectorAll('.button').forEach(decorate);
}

let scheduled = false;

new MutationObserver(() => {
    if (!scheduled) {
        scheduled = true;
        requestAnimationFrame(() => {
            scheduled = false;
            decorateAll();
        });
    }
}).observe(document.body, { childList: true, subtree: true });

decorateAll();
