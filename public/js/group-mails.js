/**
 * «Gruppen-Mails»: write a mail with bold text, lists, links and attachments to the members of a group, see who gets it,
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
 * Renders the page.
 *
 * @param {Context} ctx Application helpers.
 * @param {string|null} [groupId] Group that is chosen at the start.
 * @returns {Promise<void>}
 */
export async function renderGroupMails(ctx, groupId = null) {
    await ctx.showView('group-mails');
    // A coach reaches the page through «Team-Mails».
    if (ctx.isCoachOnly()) {
        document.querySelector('#app h1').textContent = 'Team-Mails';
    }

    const groupSelect = document.getElementById('mail-group');
    const editor = document.getElementById('mail-text');
    const send = document.getElementById('mail-send');
    /** Number of recipients of the chosen group. */
    let recipients = 0;

    const errorText = (error) => (error instanceof ApiError ? error.errors[0]?.message ?? error.message : 'Es ist ein Fehler aufgetreten.');

    const showPreview = async () => {
        const chosen = groupSelect.value;
        recipients = 0;
        send.disabled = true;
        document.getElementById('mail-preview').hidden = true;
        if (chosen === '') {
            return;
        }
        try {
            const preview = await api.groupMailRecipients(chosen);
            if (groupSelect.value !== chosen) {
                return;
            }
            recipients = preview.recipients.length;
            send.disabled = recipients === 0;
            document.getElementById('mail-preview').hidden = false;
            document.getElementById('mail-preview-summary').textContent = `${recipients} Empfänger`;
            document.getElementById('mail-recipients').innerHTML = preview.recipients
                .map((recipient) => `<li>${ctx.escapeHtml(recipient.names.join(', '))}</li>`).join('');
            const unreachable = document.getElementById('mail-unreachable');
            unreachable.hidden = preview.unreachable.length === 0;
            unreachable.textContent = `Ohne E-Mail-Adresse: ${preview.unreachable.join(', ')}`;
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
        const selection = window.getSelection();
        const range = selection.rangeCount > 0 ? selection.getRangeAt(0).cloneRange() : null;
        let address = window.prompt('Adresse des Links', 'https://')?.trim() ?? '';
        if (address === '' || address === 'https://') {
            return;
        }
        if (!/^(https?:\/\/|mailto:)/i.test(address)) {
            address = address.includes('@') ? `mailto:${address}` : `https://${address}`;
        }
        editor.focus();
        if (range !== null) {
            selection.removeAllRanges();
            selection.addRange(range);
        }
        if (selection.isCollapsed) {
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

    groupSelect.addEventListener('change', () => {
        ctx.setMessage('mail-error', null);
        void showPreview();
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
            const result = await api.sendGroupMail(groupSelect.value, {
                subject: document.getElementById('mail-subject').value,
                html: editor.innerHTML,
                attachments: await Promise.all(files.map(async (file) => ({ name: file.name, type: file.type, content: await base64Of(file) }))),
            });
            document.getElementById('mail-subject').value = '';
            editor.innerHTML = '';
            document.getElementById('mail-files').value = '';
            ctx.showToast(`Die Mail an ${result.recipients} Empfänger ist vorgemerkt.`);
            await loadLog();
        } catch (error) {
            ctx.setMessage('mail-error', errorText(error));
        } finally {
            send.disabled = recipients === 0;
        }
    });

    document.execCommand('defaultParagraphSeparator', false, 'p');
    try {
        const groups = await api.groupMailGroups();
        groupSelect.innerHTML = `<option value="">Bitte wählen</option>${groups.map((group) =>
            `<option value="${ctx.escapeHtml(group.id)}">${ctx.escapeHtml(group.name)}</option>`).join('')}`;
        groupSelect.value = groups.some((group) => group.id === groupId) ? groupId : '';
        await Promise.all([showPreview(), loadLog()]);
    } catch (error) {
        ctx.setMessage('mail-error', errorText(error));
    }
}
