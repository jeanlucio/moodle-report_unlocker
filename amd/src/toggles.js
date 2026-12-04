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
 * Shows or hides the report fields that depend on another field.
 *
 * Replaces hideIf() rules, which the core form dependency manager checks against the whole
 * page on load: with hundreds of restricted activities that took several seconds. Each rule
 * here only looks inside its own activity. As with hideIf(), a hidden field is also disabled,
 * so it is not submitted.
 *
 * - The per-restriction "show" checkboxes are hidden while the activity's operator is "|" or
 *   "!&", and the activity-wide one while it is "&" or "!|".
 * - A profile restriction's value row is hidden while its operator is "is empty" or "is not empty".
 *
 * @module     report_unlocker/toggles
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const GLOBAL_SHOW_OPS = ['|', '!&'];
const EMPTY_OPS = ['isempty', 'isnotempty'];

/**
 * Hides and disables an element and every field inside it, or shows and enables them.
 *
 * @param {HTMLElement|null} element The element to toggle.
 * @param {boolean} hidden Whether to hide it.
 */
const setHidden = (element, hidden) => {
    if (!element) {
        return;
    }
    element.hidden = hidden;
    element.querySelectorAll('input, select, textarea').forEach(field => {
        field.disabled = hidden;
    });
};

/**
 * Returns the element that hideIf() would hide for a checkbox: its form item wrapper.
 *
 * @param {HTMLElement|null} field The checkbox.
 * @returns {HTMLElement|null}
 */
const wrapperOf = field => (field ? field.closest('.fitem') : null);

/**
 * Applies an activity or section operator to its "show" checkboxes.
 *
 * @param {HTMLSelectElement} select The operator select.
 */
const applyEntryOp = select => {
    const prefix = select.dataset.unlockerEntryop;
    const entry = select.closest('.report-unlocker-entry');
    if (!entry) {
        return;
    }
    const globalshow = GLOBAL_SHOW_OPS.includes(select.value);
    entry.querySelectorAll(`input[type="checkbox"][name^="${prefix}_"][name$="_showc"]`).forEach(checkbox => {
        setHidden(wrapperOf(checkbox), globalshow);
    });
    setHidden(wrapperOf(entry.querySelector(`input[type="checkbox"][name="${prefix}_show"]`)), !globalshow);
};

/**
 * Applies a profile restriction's operator to its value row.
 *
 * @param {HTMLSelectElement} select The profile operator select.
 */
const applyProfileOp = select => {
    setHidden(document.getElementById(`fgroup_id_${select.dataset.unlockerValuerow}`), EMPTY_OPS.includes(select.value));
};

/**
 * Applies every rule once and follows later changes.
 */
export const init = () => {
    document.querySelectorAll('select[data-unlocker-entryop]').forEach(applyEntryOp);
    document.querySelectorAll('select[data-unlocker-valuerow]').forEach(applyProfileOp);

    document.addEventListener('change', event => {
        const select = event.target;
        if (!(select instanceof HTMLSelectElement)) {
            return;
        }
        if (select.dataset.unlockerEntryop) {
            applyEntryOp(select);
        } else if (select.dataset.unlockerValuerow) {
            applyProfileOp(select);
        }
    });
};
