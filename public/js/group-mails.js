/**
 * «Gruppen-Mails»: write a mail with bold text, lists, links and attachments to the members of groups, see who gets it,
 * and read the log with the delivery status.
 *
 * @typedef {import('./groups.js').Context} Context
 */

import { api, ApiError } from './api.js';
import { Pager } from './pager.js';

/** Largest size of all attachments together (the server checks it too). */
const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;

/**
 * Returns the content of a file as base64.
 *
 * @param {File} file The file.
 * @returns {Promise<string>} The content without the data-URL prefix.
 */
const base64Of = (file) => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result).split(',')[1] ?? '');
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(file);
});

/**
 * The groups as a tree with a checkbox per group, like the file selection of a commit in PhpStorm: a group with
 * sub-groups is checked when all of them are checked (checking it checks all), and shows «-» when only some are.
 * A group with several parents appears below each of them with the same state.
 *
 * @param {HTMLElement} box Element that receives the tree.
 * @param {Array<{id: string, name: string, childIds: Array<string>}>} groups The groups.
 * @param {(value: string) => string} escapeHtml Escapes text for HTML.
 * @param {() => void} onChange Called after the user has changed the selection.
 * @returns {{selected: () => Array<string>, select: (id: string) => void, clear: () => void}} Access to the selection.
 */
function groupSelection(box, groups, escapeHtml, onChange) {
    const byId = new Map(groups.map((group) => [group.id, group]));
    /** @type {Set<string>} Ids of the checked groups. */
    const checked = new Set();

    const descendants = (id, seen = new Set()) => {
        for (const child of byId.get(id).childIds) {
            if (!seen.has(child)) {
                seen.add(child);
                descendants(child, seen);
            }
        }
        return seen;
    };
    const node = (group) => {
        const children = groups.filter((child) => group.childIds.includes(child.id));
        return `<li><label class="choice"><input type="checkbox" value="${escapeHtml(group.id)}"> ${escapeHtml(group.name)}</label>
            ${children.length === 0 ? '' : `<ul>${children.map(node).join('')}</ul>`}</li>`;
    };
    const childIds = new Set(groups.flatMap((group) => group.childIds));
    box.innerHTML = `<ul class="tree">${groups.filter((group) => !childIds.has(group.id)).map(node).join('')}</ul>`;

    const paint = () => {
        for (const input of box.querySelectorAll('input')) {
            input.checked = checked.has(input.value);
            input.indeterminate = !input.checked && [...descendants(input.value)].some((id) => checked.has(id));
        }
    };
    const set = (id, value) => {
        for (const each of [id, ...descendants(id)]) {
            checked[value ? 'add' : 'delete'](each);
        }
        // A parent follows its children; deeper levels first, so that the state travels all the way up.
        const parents = groups.filter((group) => group.childIds.length > 0)
            .sort((a, b) => descendants(a.id).size - descendants(b.id).size);
        for (const parent of parents) {
            checked[parent.childIds.every((child) => checked.has(child)) ? 'add' : 'delete'](parent.id);
        }
        paint();
    };
    box.addEventListener('change', (event) => {
        set(event.target.value, event.target.checked);
        onChange();
    });

    return {
        selected: () => [...checked],
        select: (id) => {
            if (byId.has(id)) {
                set(id, true);
            }
        },
        clear: () => {
            checked.clear();
            paint();
        },
    };
}

/**
 * Renders the page.
 *
 * @param {Context} ctx Application helpers.
 * @param {string|null} [groupId] Group that is checked at the start.
 * @returns {Promise<void>}
 */
export async function renderGroupMails(ctx, groupId = null) {
    await ctx.showView('group-mails');
    // A coach reaches the page through «Team-Mails».
    if (ctx.isCoachOnly()) {
        document.querySelector('#app h1').textContent = 'Team-Mails';
    }

    const groupBox = document.getElementById('mail-groups');
    /** @type {ReturnType<typeof groupSelection>|null} The checked groups; null until they are loaded. */
    let selection = null;
    const editor = document.getElementById('mail-text');
    const send = document.getElementById('mail-send');
    /** Number of chosen recipients. */
    let recipients = 0;
    /** @type {Set<string>} Keys of the recipients that were unchecked; kept while the groups change. */
    const excluded = new Set();
    const former = document.getElementById('mail-former');
    const list = document.getElementById('mail-recipients');

    /** Counts the checked recipients and allows sending only with at least one. */
    const countRecipients = () => {
        const boxes = [...list.querySelectorAll('input')];
        recipients = boxes.filter((box) => box.checked).length;
        send.disabled = recipients === 0;
        document.getElementById('mail-preview-summary').textContent = recipients === boxes.length
            ? `${recipients} Empfänger`
            : `${recipients} von ${boxes.length} Empfängern ausgewählt`;
    };
    list.addEventListener('change', (event) => {
        excluded[event.target.checked ? 'delete' : 'add'](event.target.value);
        countRecipients();
    });

    const errorText = (error) => (error instanceof ApiError ? error.errors[0]?.message ?? error.message : 'Es ist ein Fehler aufgetreten.');

    /** Counts the changes of the selection, so that a late answer is ignored. */
    let change = 0;
    const showPreview = async () => {
        const chosen = selection.selected();
        const current = ++change;
        recipients = 0;
        send.disabled = true;
        document.getElementById('mail-preview').hidden = true;
        if (chosen.length === 0) {
            return;
        }
        try {
            const preview = await api.groupMailRecipients(chosen, former.checked);
            if (current !== change) {
                return;
            }
            document.getElementById('mail-preview').hidden = false;
            list.innerHTML = preview.recipients.map((recipient) => {
                const names = recipient.names.map((name, index) => (recipient.exitDates[index] === null
                    ? name
                    : `${name} (bis ${ctx.formatDate(recipient.exitDates[index])})`));
                return `<li><label class="choice"><input type="checkbox" value="${ctx.escapeHtml(recipient.key)}"
                    ${excluded.has(recipient.key) ? '' : 'checked'}> <span>${ctx.escapeHtml(names.join(', '))}</span></label></li>`;
            }).join('');
            countRecipients();
            const unreachable = document.getElementById('mail-unreachable');
            unreachable.hidden = preview.unreachable.length === 0;
            unreachable.textContent = `Ohne gültige E-Mail-Adresse: ${preview.unreachable.join(', ')}`;
        } catch (error) {
            ctx.setMessage('mail-error', errorText(error));
        }
    };

    const delivery = (status) => [
        `${status.sent} gesendet`,
        status.pending > 0 ? `${status.pending} wartend` : null,
        status.failed > 0 ? `${status.failed} fehlgeschlagen` : null,
    ].filter(Boolean).join(', ');

    const when = (moment) => `${ctx.formatDate(moment.slice(0, 10))} ${moment.slice(11, 16)}`;

    /** @type {Array<object>} The entries of the log. */
    let log = [];
    const pager = new Pager(document.getElementById('mail-log'), () => renderLog(), 'Protokoll');
    const renderLog = () => {
        document.getElementById('mail-log').hidden = log.length === 0;
        document.getElementById('mail-log-empty').hidden = log.length > 0;
        document.getElementById('mail-log-rows').innerHTML = pager.slice(log).map((mail) => `<tr>
            <td>${ctx.escapeHtml(when(mail.sentAt))}</td>
            <td>${ctx.escapeHtml(mail.senderName)}</td>
            <td>${ctx.escapeHtml(mail.groupName)}</td>
            <td><button type="button" class="table__sort" data-mail="${ctx.escapeHtml(mail.id)}">${ctx.escapeHtml(mail.subject)}</button></td>
            <td>${ctx.escapeHtml(delivery(mail.delivery))}</td>
        </tr>`).join('');
    };
    const loadLog = async () => {
        log = await api.groupMails();
        renderLog();
    };

    document.getElementById('mail-log-rows').addEventListener('click', async (event) => {
        const button = event.target.closest('[data-mail]');
        if (button === null) {
            return;
        }
        const mail = await api.groupMail(button.dataset.mail);
        const detail = document.getElementById('mail-detail');
        const files = mail.attachments.map((file) => `${file.name} (${Math.max(1, Math.round(file.size / 1024))} KB)`).join(', ');
        // The HTML was cleaned by the server before it was stored.
        detail.innerHTML = `<h3>${ctx.escapeHtml(mail.subject)}</h3>
            <p class="hint">${ctx.escapeHtml(`${when(mail.sentAt)}, ${mail.senderName} an ${mail.groupName}: ${delivery(mail.delivery)}`)}</p>
            <div class="editor editor--read">${mail.html}</div>
            ${files === '' ? '' : `<p>Anhänge: ${ctx.escapeHtml(files)}</p>`}`;
        detail.hidden = false;
    });

    document.querySelector('.editor__toolbar').addEventListener('click', (event) => {
        const button = event.target.closest('[data-command]');
        if (button === null) {
            return;
        }
        editor.focus();
        document.execCommand('styleWithCSS', false, 'false');
        if (button.dataset.command !== 'createLink') {
            document.execCommand(button.dataset.command);
            return;
        }
        const marked = window.getSelection();
        const range = marked.rangeCount > 0 ? marked.getRangeAt(0).cloneRange() : null;
        let address = window.prompt('Adresse des Links', 'https://')?.trim() ?? '';
        if (address === '' || address === 'https://') {
            return;
        }
        if (!/^(https?:\/\/|mailto:)/i.test(address)) {
            address = address.includes('@') ? `mailto:${address}` : `https://${address}`;
        }
        editor.focus();
        if (range !== null) {
            marked.removeAllRanges();
            marked.addRange(range);
        }
        if (marked.isCollapsed) {
            document.execCommand('insertHTML', false, `<a href="${ctx.escapeHtml(address)}">${ctx.escapeHtml(address)}</a>`);
        } else {
            document.execCommand('createLink', false, address);
        }
    });
    // Pasted text comes without the formatting of its source.
    editor.addEventListener('paste', (event) => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });

    document.getElementById('mail-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        ctx.setMessage('mail-error', null);
        const files = [...document.getElementById('mail-files').files];
        if (files.reduce((sum, file) => sum + file.size, 0) > MAX_ATTACHMENT_BYTES) {
            ctx.setMessage('mail-error', 'Die Anhänge dürfen zusammen höchstens 5 MB gross sein');
            return;
        }
        if (!window.confirm(`Die Mail an ${recipients} Empfänger senden?`)) {
            return;
        }
        send.disabled = true;
        try {
            const result = await api.sendGroupMail({
                groupIds: selection.selected(),
                includeFormer: former.checked,
                excluded: [...excluded],
                subject: document.getElementById('mail-subject').value,
                html: editor.innerHTML,
                attachments: await Promise.all(files.map(async (file) => ({ name: file.name, type: file.type, content: await base64Of(file) }))),
            });
            document.getElementById('mail-subject').value = '';
            editor.innerHTML = '';
            document.getElementById('mail-files').value = '';
            selection.clear();
            former.checked = false;
            excluded.clear();
            await showPreview();
            ctx.showToast(`Die Mail an ${result.recipients} Empfänger ist vorgemerkt.`);
            await loadLog();
        } catch (error) {
            ctx.setMessage('mail-error', errorText(error));
        } finally {
            send.disabled = recipients === 0;
        }
    });

    former.addEventListener('change', () => {
        ctx.setMessage('mail-error', null);
        if (selection !== null) {
            void showPreview();
        }
    });

    document.execCommand('defaultParagraphSeparator', false, 'p');
    try {
        const groups = await api.groupMailGroups();
        selection = groupSelection(groupBox, groups, ctx.escapeHtml, () => {
            ctx.setMessage('mail-error', null);
            void showPreview();
        });
        selection.select(groupId);
        await Promise.all([showPreview(), loadLog()]);
    } catch (error) {
        ctx.setMessage('mail-error', errorText(error));
    }
}
