// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * AI chat assistant modal for report_unlocker.
 *
 * @module     report_unlocker/ai_chat
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ajax from 'core/ajax';
import {getString, getStrings} from 'core/str';
import {ensure as ensureAiPolicy} from 'report_unlocker/ai_policy';

/** @type {int} Course ID injected from PHP. */
let courseId = 0;

/** @type {array} Pending changes confirmed by the teacher. */
let pendingChanges = [];

/** @type {boolean} Whether a message is being sent, so a second Enter does not send it again. */
let sending = false;

/** @type {Object|null} The Bootstrap modal, created on the first opening and reused after. */
let bootstrapModal = null;

/**
 * Initialises the AI chat assistant button and modal.
 *
 * @param {int} cid Course ID.
 */
export const init = (cid) => {
    courseId = cid;

    const btn = document.getElementById('report-unlocker-ai-btn');
    const modal = document.getElementById('report-unlocker-ai-modal');
    if (!btn || !modal) {
        return;
    }

    btn.addEventListener('click', openModal);

    // Registered once here: the modal element is reused every time it opens.
    modal.querySelector('#ru-ai-send-btn').addEventListener('click', sendMessage);
    modal.querySelector('#ru-ai-input').addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });
    modal.querySelector('#ru-ai-confirm-btn').addEventListener('click', applyChanges);
};

/**
 * Opens the AI assistant modal.
 */
const openModal = () => {
    const modal = document.getElementById('report-unlocker-ai-modal');
    document.body.appendChild(modal);

    resetModal();

    // One instance for the page: each new instance adds window and key listeners that are never
    // removed. getOrCreateInstance() does not exist in the Bootstrap 4 of Moodle 4.5.
    require(['theme_boost/bootstrap/modal'], BootstrapModal => {
        bootstrapModal ??= new BootstrapModal(modal);
        bootstrapModal.show();
    });
};

/**
 * Resets the modal to its initial state.
 */
const resetModal = () => {
    const modal = document.getElementById('report-unlocker-ai-modal');
    modal.querySelector('#ru-ai-input').value = '';
    modal.querySelector('#ru-ai-error').classList.add('d-none');
    modal.querySelector('#ru-ai-error').textContent = '';
    modal.querySelector('#ru-ai-preview-section').classList.add('d-none');
    modal.querySelector('#ru-ai-preview-body').innerHTML = '';
    modal.querySelector('#ru-ai-summary').textContent = '';
    modal.querySelector('#ru-ai-confirm-btn').disabled = true;
    pendingChanges = [];
};

/**
 * Sends the teacher message to the web service and renders the preview.
 */
const sendMessage = async() => {
    const modal = document.getElementById('report-unlocker-ai-modal');
    const input = modal.querySelector('#ru-ai-input');
    const message = input.value.trim();

    if (message === '' || sending) {
        return;
    }
    sending = true;

    try {
        if (!await ensureAiPolicy()) {
            return;
        }

        setLoading(true);
        hideError();
        hidePreview();

        const data = await ajax.call([{
            methodname: 'report_unlocker_send_message',
            args: {courseid: courseId, message: message},
        }])[0];

        if (!data.preview || data.preview.length === 0) {
            showError(data.summary || await getString('ai_no_changes', 'report_unlocker'));
            return;
        }

        pendingChanges = JSON.parse(data.changesjson);
        renderPreview(data.summary, data.preview);

    } catch (err) {
        showError(err.message || await getString('ai_request_failed', 'report_unlocker'));
    } finally {
        sending = false;
        setLoading(false);
    }
};

/**
 * Sends confirmed changes to the web service and reloads on success.
 */
const applyChanges = async() => {
    if (pendingChanges.length === 0) {
        return;
    }

    const modal = document.getElementById('report-unlocker-ai-modal');
    modal.querySelector('#ru-ai-confirm-btn').disabled = true;
    setLoading(true);
    hideError();

    try {
        await ajax.call([{
            methodname: 'report_unlocker_apply_changes',
            args: {courseid: courseId, changesjson: JSON.stringify(pendingChanges)},
        }])[0];

        window.location.reload();

    } catch (err) {
        showError(err.message || await getString('ai_request_failed', 'report_unlocker'));
        modal.querySelector('#ru-ai-confirm-btn').disabled = false;
    } finally {
        setLoading(false);
    }
};

/**
 * Renders the preview table with proposed changes.
 *
 * @param {string} summary Human-readable summary from the AI.
 * @param {array}  preview Array of preview rows.
 */
const renderPreview = async(summary, preview) => {
    const modal = document.getElementById('report-unlocker-ai-modal');
    const section = modal.querySelector('#ru-ai-preview-section');
    const body = modal.querySelector('#ru-ai-preview-body');
    const summaryEl = modal.querySelector('#ru-ai-summary');

    const [strDelete, strUpdate] = await getStrings([
        {key: 'ai_action_delete', component: 'report_unlocker'},
        {key: 'ai_action_update', component: 'report_unlocker'},
    ]);

    summaryEl.textContent = summary;
    body.innerHTML = '';

    preview.forEach(row => {
        const tr = document.createElement('tr');
        const actionLabel = row.action === 'delete' ? strDelete : strUpdate;
        const actionClass = row.action === 'delete' ? 'text-danger' : 'text-warning';

        tr.innerHTML = `
            <td>${escapeHtml(row.entry_name)}</td>
            <td>${escapeHtml(row.section_name)}</td>
            <td>${escapeHtml(row.cond_label)}</td>
            <td>${escapeHtml(row.cond_summary)}</td>
            <td class="fw-bold">${escapeHtml(row.new_summary)}</td>
            <td class="${actionClass} fw-bold">${escapeHtml(actionLabel)}</td>
        `;
        body.appendChild(tr);
    });

    section.classList.remove('d-none');
    modal.querySelector('#ru-ai-confirm-btn').disabled = false;
};

/**
 * Shows or hides the loading state on the send button.
 *
 * @param {boolean} loading
 */
const setLoading = loading => {
    const modal = document.getElementById('report-unlocker-ai-modal');
    const sendBtn = modal.querySelector('#ru-ai-send-btn');
    const spinner = modal.querySelector('#ru-ai-spinner');

    sendBtn.disabled = loading;
    if (loading) {
        spinner.classList.remove('d-none');
    } else {
        spinner.classList.add('d-none');
    }
};

/**
 * Shows an error message in the modal.
 *
 * @param {string} message
 */
const showError = message => {
    const modal = document.getElementById('report-unlocker-ai-modal');
    const el = modal.querySelector('#ru-ai-error');
    el.textContent = message;
    el.classList.remove('d-none');
};

/**
 * Hides the error message.
 */
const hideError = () => {
    const modal = document.getElementById('report-unlocker-ai-modal');
    const el = modal.querySelector('#ru-ai-error');
    el.classList.add('d-none');
    el.textContent = '';
};

/**
 * Hides the preview section.
 */
const hidePreview = () => {
    const modal = document.getElementById('report-unlocker-ai-modal');
    modal.querySelector('#ru-ai-preview-section').classList.add('d-none');
    modal.querySelector('#ru-ai-preview-body').innerHTML = '';
    modal.querySelector('#ru-ai-summary').textContent = '';
    modal.querySelector('#ru-ai-confirm-btn').disabled = true;
    pendingChanges = [];
};

/**
 * Escapes HTML special characters.
 *
 * @param {string} str
 * @returns {string}
 */
const escapeHtml = str => {
    const div = document.createElement('div');
    div.appendChild(document.createTextNode(String(str)));
    return div.innerHTML;
};
