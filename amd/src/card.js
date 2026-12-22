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
 * The scratch card: every member of the team sees the same card.
 *
 * @module     mod_teamready/card
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {call} from 'core/ajax';
import {getString} from 'core/str';
import Templates from 'core/templates';

const EVERY = 3000;

/**
 * Starts the card.
 *
 * @param {Number} cmid
 */
export const init = (cmid) => {
    const root = document.querySelector('.mod-teamready');
    const region = root.querySelector('[data-region="card"]');
    const news = root.querySelector('[data-region="news"]');
    const message = root.querySelector('[data-region="message"]');
    let card = null;
    let picked = null;
    let busy = false;
    let offline = false;
    // Loaded now, because it cannot be fetched once the connection is gone.
    const offlineText = getString('card:offline', 'mod_teamready');

    const say = (text) => {
        message.textContent = text;
        message.hidden = !text;
    };

    /** Draws the card and gives the keyboard focus back to where it was. */
    const draw = async() => {
        const active = document.activeElement;
        const focus = region.contains(active) && active.dataset.action ? {...active.dataset} : null;
        card.questions.forEach((question) => question.options.forEach((option) => {
            option.picked = option.open && !!picked && picked.slot === option.slot && picked.choice === option.choice;
        }));
        const {html, js} = await Templates.renderForPromise('mod_teamready/card', card);
        Templates.replaceNodeContents(region, html, js);
        if (focus) {
            const place = `[data-slot="${focus.slot}"][data-choice="${focus.choice}"]`;
            const next = region.querySelector(`[data-action="scratch"]${place}`)
                || region.querySelector(`[data-action="pick"]${place}`)
                || region.querySelector(`[data-action="pick"][data-slot="${focus.slot}"]`)
                || region.querySelector(`#mod-teamready-h${focus.slot}`);
            if (next) {
                if (!next.dataset.action) {
                    next.tabIndex = -1;
                }
                next.focus({preventScroll: true});
            }
        }
    };

    /**
     * Tells people who cannot see the card what changed.
     *
     * @param {Object} old
     * @param {Object} now
     */
    const announce = async(old, now) => {
        const texts = [];
        now.questions.forEach((question, i) => question.options.forEach((option, j) => {
            if (option.scratched && !old.questions[i].options[j].scratched) {
                texts.push(getString(option.right ? 'news:right' : 'news:wrong', 'mod_teamready', {
                    question: question.slot, letter: option.letter, name: option.by,
                }));
            }
        }));
        if (texts.length) {
            // As text, never as HTML: the strings hold names of people.
            news.textContent = (await Promise.all(texts)).join(' ');
        }
    };

    const take = async(state) => {
        if (!state.running) {
            window.location.reload();
            return;
        }
        if (state.changed) {
            const old = card;
            card = state.card;
            if (picked) {
                const question = card.questions.find((item) => item.slot === picked.slot);
                // A team mate was faster: the points offered are no longer true, so ask again.
                if (question.closed || question.tries !== picked.tries) {
                    picked = null;
                }
            }
            await draw();
            if (old) {
                await announce(old, card);
            }
        }
    };

    const look = async() => {
        if (!document.hidden && !busy) {
            const args = {cmid, version: card ? card.version : ''};
            const state = await call([{methodname: 'mod_teamready_get_card', args}], true, true, false, 20000)[0];
            if (!busy) {
                await take(state);
            }
        }
    };

    const tick = async() => {
        let wait = EVERY;
        try {
            await look();
            if (offline) {
                offline = false;
                say('');
            }
        } catch (error) {
            offline = true;
            say(await offlineText);
            wait = EVERY * 3;
        }
        window.setTimeout(tick, wait);
    };

    region.addEventListener('click', async(event) => {
        const button = event.target.closest('[data-action]');
        if (!button || busy || !card) {
            return;
        }
        const slot = Number(button.dataset.slot);
        const choice = Number(button.dataset.choice);
        const question = card.questions.find((item) => item.slot === slot);
        if (button.dataset.action === 'pick') {
            picked = {slot, choice, tries: question.tries};
            await draw();
        } else if (button.dataset.action === 'cancel') {
            picked = null;
            await draw();
        } else if (button.dataset.action === 'scratch') {
            busy = true;
            button.disabled = true;
            try {
                const args = {cmid, slot, choice, seen: picked.tries};
                const state = await call([{methodname: 'mod_teamready_scratch', args}])[0];
                picked = null;
                await take(state);
                say(state.message);
            } catch (error) {
                picked = null;
                say(error.message || await getString('error:busy', 'mod_teamready'));
                await draw();
            }
            busy = false;
        }
    });

    tick();
};
