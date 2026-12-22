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
 * Waits for the teacher to open the next phase, and keeps the teacher's table up to date.
 *
 * @module     mod_teamready/watch
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {call} from 'core/ajax';
import Templates from 'core/templates';

const EVERY = 8000;

/**
 * Asks the server for the phase now and then.
 *
 * @param {Number} cmid
 * @param {Number} phase Phase on the screen.
 * @param {Boolean} teacher Whether to redraw the progress table.
 */
export const init = (cmid, phase, teacher) => {
    let drawn = null;

    const look = async() => {
        if (!document.hidden) {
            const status = await call([{methodname: 'mod_teamready_get_status', args: {cmid}}], true, true, false, 20000)[0];
            if (status.phase !== phase) {
                window.location.reload();
                return;
            }
            const now = JSON.stringify(status.progress || null);
            if (teacher && now !== drawn) {
                if (drawn !== null) {
                    const {html, js} = await Templates.renderForPromise('mod_teamready/progress', status.progress);
                    Templates.replaceNodeContents('.mod-teamready [data-region="progress"]', html, js);
                    document.querySelector('.mod-teamready [data-region="summary"]').textContent = status.progress.summary;
                }
                drawn = now;
            }
        }
        window.setTimeout(tick, EVERY);
    };

    // A lost connection or a sleeping computer must not stop the page for good.
    const tick = () => look().catch(() => window.setTimeout(tick, EVERY * 3));

    window.setTimeout(tick, EVERY);
};
