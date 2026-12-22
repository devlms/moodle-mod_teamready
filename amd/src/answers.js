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
 * Saves each answer of the individual test as it is chosen.
 *
 * @module     mod_teamready/answers
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {call} from 'core/ajax';
import {getString} from 'core/str';

/**
 * Listens to the form.
 *
 * @param {Number} cmid
 */
export const init = (cmid) => {
    const form = document.querySelector('.mod-teamready [data-region="answers"]');
    const saved = form.querySelector('[data-region="saved"]');
    const count = Number(form.dataset.count);
    let queue = Promise.resolve();

    const save = async(input) => {
        const slot = Number(input.closest('[data-slot]').dataset.slot);
        try {
            const {answered} = await call([{
                methodname: 'mod_teamready_save_answer',
                args: {cmid, slot, choice: Number(input.value)},
            }])[0];
            saved.textContent = await getString('test:saved', 'mod_teamready', {a: answered, b: count});
            saved.classList.remove('text-danger');
        } catch (error) {
            // Handing in sends every answer again, so nothing is lost when the connection comes back.
            saved.textContent = await getString('test:notsaved', 'mod_teamready');
            saved.classList.add('text-danger');
        }
    };

    form.addEventListener('change', (event) => {
        if (event.target.matches('input[type="radio"]')) {
            // One after the other, so that the last choice wins.
            queue = queue.then(() => save(event.target));
        }
    });
};
