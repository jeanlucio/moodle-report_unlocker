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
 * Fills the activity and grade item selects of the Unlocker report on demand.
 *
 * The page sends each of these selects with only its selected option, plus one shared copy of
 * each list, instead of repeating the whole list for every condition. A select gets its full
 * list the first time the pointer moves over it or it receives focus, before it can open.
 *
 * @module     report_unlocker/option_lists
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTOR = 'select[data-unlocker-list]';

/**
 * Replaces the options of a select with its full list, keeping the selected value.
 *
 * A selected value missing from the list (an activity that no longer tracks completion) keeps
 * its own option at the end, as the server does when it builds the full list. A select leaves out
 * the ids in its data-unlocker-exclude, a comma-separated list: the activity a completion select
 * belongs to, the grade items of the activity a grade select belongs to.
 *
 * @param {HTMLSelectElement} select The select to fill.
 * @param {Object} lists Lists of [id, name] pairs, keyed by the select's data-unlocker-list.
 */
const fill = (select, lists) => {
    if (select.dataset.unlockerFilled) {
        return;
    }
    select.dataset.unlockerFilled = '1';

    const entries = lists[select.dataset.unlockerList] || [];
    if (entries.length === 0) {
        return;
    }

    // An activity is not a condition of itself, by completion or by its own grade; if an excluded id
    // is the stored value, its own option is kept below like any other value missing from the list.
    const excluded = (select.dataset.unlockerExclude || '').split(',');
    const current = select.value;
    const options = entries
        .filter(([id]) => !excluded.includes(String(id)))
        .map(([id, name]) => new Option(name, String(id), false, String(id) === current));
    if (!options.some(option => option.selected) && select.selectedOptions.length > 0) {
        options.push(select.selectedOptions[0]);
    }
    select.replaceChildren(...options);
    select.value = current;
};

/**
 * Reads the shared lists and fills each select when it is first reached.
 */
export const init = () => {
    const element = document.getElementById('report-unlocker-option-lists');
    if (!element) {
        return;
    }
    const lists = JSON.parse(element.textContent);

    const onReach = event => {
        const select = event.target.closest ? event.target.closest(SELECTOR) : null;
        if (select) {
            fill(select, lists);
        }
    };
    document.addEventListener('pointerover', onReach);
    document.addEventListener('focusin', onReach);
};
