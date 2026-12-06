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
 * Forum SNA report: week slider, play, colour toggle, search, KPIs,
 * detail card, accessible table and keyboard navigation.
 *
 * @module     report_forumsna/network
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import Templates from 'core/templates';
import Notification from 'core/notification';
import UserDate from 'core/user_date';
import NetworkGraph from 'report_forumsna/graph';
import {computeLayout} from 'report_forumsna/layout';
import {allEdges, computeBridging, computeStats, formatPercent} from 'report_forumsna/stats';

/** @type {number} Milliseconds per week when playing. */
const PLAY_INTERVAL = 700;

/**
 * Strings are fetched once with placeholder tokens, then filled in synchronously.
 *
 * @type {Array<{key: string, param?: (string|Object)}>}
 */
const STRING_KEYS = [
    {key: 'weekn', param: '[[week]]'},
    {key: 'weekvaluetext', param: {week: '[[week]]', date: '[[date]]'}},
    {key: 'graphlabel', param: {week: '[[week]]', flagged: '[[flagged]]'}},
    {key: 'liveweek', param: {week: '[[week]]', connections: '[[connections]]', flagged: '[[flagged]]'}},
    {key: 'livefocus', param: {name: '[[name]]', group: '[[group]]', degree: '[[degree]]', recent: '[[recent]]',
        window: '[[window]]'}},
    {key: 'livefocusflagged', param: {name: '[[name]]', group: '[[group]]', degree: '[[degree]]', recent: '[[recent]]',
        window: '[[window]]'}},
    {key: 'tablecaption', param: '[[week]]'},
    {key: 'checkin'},
    {key: 'tutor'},
    {key: 'nogroup'},
    {key: 'repliesposted'},
    {key: 'repliesreceived'},
    {key: 'peersconnected'},
    {key: 'bridging'},
    {key: 'percentvalue', param: '[[value]]'},
    {key: 'activedaysto', param: '[[week]]'},
    {key: 'lastaccesscourse'},
    {key: 'lastaccess_help'},
    {key: 'visitsto', param: '[[week]]'},
    {key: 'visitsrecent', param: '[[window]]'},
    {key: 'visits_help', param: '[[minutes]]'},
    {key: 'timeto', param: '[[week]]'},
    {key: 'timeincourse_help', param: '[[minutes]]'},
    {key: 'durationhm', param: {hours: '[[hours]]', minutes: '[[minutes]]'}},
    {key: 'durationm', param: '[[minutes]]'},
    {key: 'sparkbar', param: {week: '[[week]]', days: '[[days]]'}},
    {key: 'sparkcaption'},
    {key: 'sparkrange', param: {from: '[[from]]', to: '[[to]]'}},
    {key: 'play'},
    {key: 'pause'},
    {key: 'searchmatches', param: '[[count]]'},
    {key: 'searchnomatches', param: '[[query]]'},
];

/**
 * Fills [[token]] placeholders in a string.
 *
 * @param {string} text String with placeholders.
 * @param {Object} values Values by token name.
 * @returns {string}
 */
const fill = (text, values = {}) => text.replace(/\[\[(\w+)\]\]/g, (match, name) =>
    (Object.prototype.hasOwnProperty.call(values, name) ? String(values[name]) : match));

/**
 * Prepares a name or a search for matching: lower case, without accents, single spaces.
 *
 * @param {string} text A name or what was typed.
 * @returns {string}
 */
const searchable = (text) => String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .toLocaleLowerCase().replace(/\s+/g, ' ').trim();

/**
 * Strings from other components, by the key they are stored under.
 *
 * @type {Object<string, {key: string, component: string}>}
 */
const OTHER_STRINGS = {
    decsep: {key: 'decsep', component: 'langconfig'},
    dateformat: {key: 'strftimedatetimeshort', component: 'langconfig'},
    never: {key: 'never', component: 'moodle'},
};

/**
 * Loads the strings the report needs.
 *
 * @returns {Promise<Object>} Strings by key, plus those of OTHER_STRINGS.
 */
const loadStrings = async() => {
    const requests = STRING_KEYS.map(({key, param}) => ({key, component: 'report_forumsna', param}));
    const others = Object.entries(OTHER_STRINGS);
    others.forEach(([, request]) => requests.push(request));
    const values = await getStrings(requests);
    const strings = {};
    STRING_KEYS.forEach(({key}, i) => {
        strings[key] = values[i];
    });
    others.forEach(([name], i) => {
        strings[name] = values[STRING_KEYS.length + i];
    });
    return strings;
};

/**
 * Rounds seconds to the nearest whole minute, half a minute up, as the download does.
 *
 * @param {number} seconds Seconds.
 * @returns {number}
 */
const toMinutes = (seconds) => Math.floor((Math.max(0, seconds) + 30) / 60);

/**
 * One report instance on the page.
 */
class Report {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root The report element.
     * @param {Object} network The network from the server.
     * @param {Object} strings Strings from loadStrings().
     */
    constructor(root, network, strings) {
        this.root = root;
        this.network = network;
        this.strings = strings;
        this.week = network.weeks.current;
        this.selected = null;
        this.focused = null;
        this.matches = null;
        this.searchTimer = null;
        this.stats = computeStats(network, this.week);
        this.bridging = null;
        this.renderToken = 0;
        this.playTimer = null;
        this.liveTimer = null;
        this.frame = null;

        const find = (selector) => root.querySelector(selector);
        this.regions = {
            graph: find('[data-region="graph"]'),
            tooltip: find('[data-region="tooltip"]'),
            legend: find('[data-region="legend"]'),
            detail: find('[data-region="detail"]'),
            connections: find('[data-region="kpi-connections"]'),
            density: find('[data-region="kpi-density"]'),
            flagged: find('[data-region="kpi-flagged"]'),
            weekLabel: find('[data-region="week-label"]'),
            live: find('[data-region="live"]'),
            playLabel: find('[data-region="play-label"]'),
            slider: find('[data-action="week"]'),
            play: find('[data-action="play"]'),
            colour: find('[data-action="colour"]'),
            direction: find('[data-action="direction"]'),
            search: find('[data-action="search"]'),
            names: find('[data-region="names"]'),
        };
        this.table = document.getElementById(`${root.id}-table`);
        this.tableRows = new Map();
        if (this.table) {
            this.table.querySelectorAll('tbody tr[data-node]').forEach((row) => {
                this.tableRows.set(Number(row.dataset.node), row);
            });
        }
        const download = document.getElementById(`${root.id}-download`);
        this.downloadWeek = download ? download.querySelector('input[name="week"]') : null;
        this.hint = this.regions.detail ? [...this.regions.detail.childNodes].map((node) => node.cloneNode(true)) : [];
        this.order = this.keyboardOrder();
        this.graph = this.regions.graph ? this.createGraph() : null;
    }

    /**
     * Creates the Cytoscape diagram.
     *
     * @returns {NetworkGraph}
     */
    createGraph() {
        const edges = allEdges(this.network);
        const tutorIndex = this.network.nodes.findIndex((node) => node.tutor);
        const layout = computeLayout(this.network.nodes.length, edges, tutorIndex);
        return new NetworkGraph({
            root: this.root,
            container: this.regions.graph,
            tooltip: this.regions.tooltip,
            network: this.network,
            layout,
            edges,
            describe: (idx) => this.describe(idx),
            onSelect: (idx) => this.select(idx),
        });
    }

    /**
     * Starts the report: draws the network for the starting week and enables the controls.
     */
    start() {
        this.bridging = this.computeBridging();
        if (this.graph) {
            this.graph.update(this.stats);
            this.graph.settle();
        }
        this.bindControls();
        this.updateText();
        this.root.classList.add('rfn-ready');
    }

    /**
     * Wires up the controls.
     */
    bindControls() {
        const {slider, play, colour, direction, search, graph} = this.regions;
        if (search) {
            this.bindSearch(search);
        }
        if (slider) {
            slider.disabled = false;
            slider.addEventListener('input', () => {
                this.stop();
                this.setWeek(Number(slider.value));
            });
        }
        if (play) {
            play.disabled = this.network.weeks.count < 2;
            play.addEventListener('click', () => (this.playTimer ? this.stop() : this.play()));
        }
        if (colour) {
            colour.disabled = false;
            colour.addEventListener('change', () => this.setColourByGroup(colour.checked));
        }
        if (direction) {
            direction.disabled = false;
            direction.addEventListener('change', () => this.setShowDirection(direction.checked));
        }
        this.root.querySelectorAll('[data-action="zoomin"], [data-action="zoomout"], [data-action="fit"]').forEach((button) => {
            button.disabled = !this.graph;
            button.addEventListener('click', () => this.zoom(button.dataset.action));
        });
        if (graph && this.graph) {
            graph.addEventListener('keydown', (event) => this.onKeyDown(event));
            graph.addEventListener('blur', () => this.setFocused(null));
            this.observeResize(graph);
            this.observeTheme();
        }
        if (this.table && this.graph) {
            this.table.addEventListener('click', (event) => {
                const button = event.target.closest('[data-action="select"]');
                if (!button) {
                    return;
                }
                const idx = Number(button.dataset.node);
                this.select(idx);
                this.regions.graph.scrollIntoView({block: 'nearest', behavior: this.graph.reducedMotion ? 'auto' : 'smooth'});
            });
        }
    }

    /**
     * Wires up the search field, and suggests the names of everyone in the network.
     *
     * @param {HTMLInputElement} search The search field.
     */
    bindSearch(search) {
        if (this.regions.names) {
            const names = [...new Set(this.network.nodes.map((node) => node.name))];
            this.regions.names.replaceChildren(...names.map((name) => {
                const option = document.createElement('option');
                option.value = name;
                return option;
            }));
        }
        search.disabled = false;
        search.addEventListener('input', () => this.search(search.value));
        search.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.selectFirstMatch();
            } else if (event.key === 'Escape' && search.value !== '') {
                event.preventDefault();
                search.value = '';
                this.search('');
            }
        });
    }

    /**
     * Finds the people whose name contains what was typed: highlights them in the diagram and
     * shows only their rows in the table. An empty search shows everyone again.
     *
     * @param {string} query What was typed.
     */
    search(query) {
        const term = searchable(query);
        this.matches = term === '' ? null : new Set(this.network.nodes
            .map((node, idx) => (searchable(node.name).includes(term) ? idx : -1))
            .filter((idx) => idx >= 0));
        if (this.graph) {
            this.graph.setMatches(this.matches);
        }
        this.tableRows.forEach((row, idx) => {
            row.hidden = this.matches !== null && !this.matches.has(idx);
        });
        window.clearTimeout(this.searchTimer);
        if (this.matches === null) {
            return;
        }
        // Announce the result once typing pauses.
        const count = this.matches.size;
        this.searchTimer = window.setTimeout(() => this.announce(count ?
            fill(this.strings.searchmatches, {count}) :
            fill(this.strings.searchnomatches, {query: query.trim()})), 500);
    }

    /**
     * Selects the first person found, in keyboard order, to show their details.
     */
    selectFirstMatch() {
        if (!this.graph || !this.matches) {
            return;
        }
        const idx = this.order.find((i) => this.matches.has(i));
        if (idx !== undefined) {
            this.select(idx);
        }
    }

    /**
     * Changes the week shown.
     *
     * @param {number} week Week, 1-based.
     */
    setWeek(week) {
        const count = this.network.weeks.count;
        this.week = Math.min(Math.max(1, week), count);
        if (this.regions.slider && Number(this.regions.slider.value) !== this.week) {
            this.regions.slider.value = String(this.week);
        }
        if (this.frame) {
            return;
        }
        // Coalesce rapid slider input into one update per animation frame.
        this.frame = window.requestAnimationFrame(() => {
            this.frame = null;
            this.stats = computeStats(this.network, this.week);
            this.bridging = this.computeBridging();
            if (this.graph) {
                this.graph.update(this.stats);
            }
            if (this.downloadWeek) {
                this.downloadWeek.value = String(this.displayWeek(this.week));
            }
            this.updateText();
            this.updateTable();
            this.renderDetail();
            this.announceWeek();
        });
    }

    /**
     * Computes the bridging scores for the week. Like the server, only when the diagram is drawn:
     * the table has no bridging column otherwise.
     *
     * @returns {Array<number|null>|null}
     */
    computeBridging() {
        return this.graph ? computeBridging(this.network, this.stats) : null;
    }

    /**
     * Formats a percentage in the user's language.
     *
     * @param {number} value The value in percent.
     * @returns {string}
     */
    percent(value) {
        return fill(this.strings.percentvalue, {value: formatPercent(value, this.strings.decsep)});
    }

    /**
     * Updates the KPIs, week label and accessible labels.
     */
    updateText() {
        const {stats, strings, regions} = this;
        const week = this.displayWeek(this.week);
        regions.connections.textContent = String(stats.connections);
        regions.density.textContent = this.percent(stats.density);
        regions.flagged.textContent = String(stats.flagged);
        if (regions.weekLabel) {
            regions.weekLabel.textContent = fill(strings.weekn, {week});
        }
        if (regions.slider) {
            regions.slider.setAttribute('aria-valuetext', fill(strings.weekvaluetext, {
                week,
                date: this.network.weeks.labels[this.week - 1] || '',
            }));
        }
        if (regions.graph) {
            regions.graph.setAttribute('aria-label', fill(strings.graphlabel, {week, flagged: stats.flagged}));
        }
    }

    /**
     * Keeps the accessible table in step with the week.
     */
    updateTable() {
        if (!this.table) {
            return;
        }
        const caption = this.table.querySelector('[data-region="table-caption"]');
        if (caption) {
            caption.textContent = fill(this.strings.tablecaption, {week: this.displayWeek(this.week)});
        }
        this.tableRows.forEach((row, idx) => {
            const s = this.stats.pernode[idx];
            if (!s) {
                return;
            }
            row.querySelectorAll('[data-col]').forEach((cell) => {
                const column = cell.dataset.col;
                if (column === 'status') {
                    cell.querySelector('.rfn-badge').hidden = !s.flagged;
                } else if (column === 'bridging') {
                    cell.textContent = this.bridging ? this.percent(this.bridging[idx]) : '';
                } else if (column in s) {
                    cell.textContent = String(s[column]);
                }
            });
            row.classList.toggle('rfn-row-selected', idx === this.selected);
        });
    }

    /**
     * Selects a node (or clears the selection).
     *
     * @param {number|null} idx Node index, or null.
     */
    select(idx) {
        this.selected = idx;
        if (this.graph) {
            this.graph.setSelected(idx);
        }
        this.tableRows.forEach((row, rowIdx) => row.classList.toggle('rfn-row-selected', rowIdx === idx));
        this.renderDetail();
        if (idx !== null) {
            this.announce(this.focusText(idx));
        }
    }

    /**
     * Shows the selected person's details, or the hint when nobody is selected.
     *
     * A newer call wins: what an earlier one prepared is dropped once another has started.
     *
     * @returns {Promise<void>}
     */
    async renderDetail() {
        const region = this.regions.detail;
        if (!region) {
            return;
        }
        const token = ++this.renderToken;
        if (this.selected === null) {
            region.replaceChildren(...this.hint.map((node) => node.cloneNode(true)));
            return;
        }
        try {
            const context = await this.detailContext(this.selected);
            if (token !== this.renderToken) {
                return;
            }
            const {html, js} = await Templates.renderForPromise('report_forumsna/detail', context);
            if (token === this.renderToken) {
                Templates.replaceNodeContents(region, html, js);
            }
        } catch (error) {
            Notification.exception(error);
        }
    }

    /**
     * Formats a time in the course, such as "3 h 25 min".
     *
     * @param {number} seconds Seconds.
     * @returns {string}
     */
    duration(seconds) {
        const minutes = toMinutes(seconds);
        if (minutes < 60) {
            return fill(this.strings.durationm, {minutes});
        }
        return fill(this.strings.durationhm, {hours: Math.floor(minutes / 60), minutes: minutes % 60});
    }

    /**
     * Formats the last access to the course in the user's time zone and language.
     *
     * @param {number} timestamp Unix timestamp, 0 for none.
     * @returns {Promise<string>}
     */
    async lastAccess(timestamp) {
        if (!timestamp) {
            return this.strings.never;
        }
        const [date] = await UserDate.get([{timestamp, format: this.strings.dateformat}]);
        return date;
    }

    /**
     * Builds the detail card context for a node.
     *
     * @param {number} idx Node index.
     * @returns {Promise<Object>}
     */
    async detailContext(idx) {
        const {network, strings, stats} = this;
        const node = network.nodes[idx];
        const s = stats.pernode[idx];
        const week = this.displayWeek(this.week);
        const rows = [
            {label: strings.repliesposted, value: s.sent},
            {label: strings.repliesreceived, value: s.received},
            {label: strings.peersconnected, value: s.degree},
        ];
        if (this.bridging && !node.tutor) {
            rows.push({label: strings.bridging, value: this.percent(this.bridging[idx])});
        }
        const active = node.active || [];
        const hasactivity = !!network.activity && !node.tutor;
        if (hasactivity) {
            const minutes = Math.round((network.visitgap || 1800) / 60);
            // Values longer than a number (a duration, a date) go on a line of their own, under
            // their label, so that they leave the other labels room in the narrow card.
            rows.push(
                {label: fill(strings.activedaysto, {week}), value: s.total},
                {label: fill(strings.visitsto, {week}), value: s.visits, help: fill(strings.visits_help, {minutes})},
                {label: fill(strings.visitsrecent, {window: network.thresholds.window}), value: s.visitsrecent,
                    help: fill(strings.visits_help, {minutes})},
                {label: fill(strings.timeto, {week}), value: this.duration(s.seconds),
                    help: fill(strings.timeincourse_help, {minutes}), wide: true},
            );
            if (network.showlastaccess) {
                rows.push({label: strings.lastaccesscourse, value: await this.lastAccess(s.lastaccess),
                    help: strings.lastaccess_help, wide: true});
            }
        }
        const max = Math.max(1, ...active);
        const offset = network.weeks.offset;
        return {
            name: node.name,
            groupname: node.tutor ? '' : this.groupName(node),
            tutor: !!node.tutor,
            people: node.people || 0,
            flagged: s.flagged,
            rows,
            hasactivity,
            bars: active.map((days, w) => ({
                height: Math.round(days / max * 100),
                title: fill(strings.sparkbar, {week: offset + w + 1, days}),
                off: w >= this.week,
            })),
            sparkcaption: strings.sparkcaption,
            sparkrange: fill(strings.sparkrange, {from: offset + 1, to: offset + network.weeks.count}),
            profileurl: node.profileurl || '',
            postsurl: node.postsurl || '',
        };
    }

    /**
     * Turns colouring by group on or off.
     *
     * @param {boolean} enabled Whether to colour by group.
     */
    setColourByGroup(enabled) {
        if (this.graph) {
            this.graph.setColourByGroup(enabled);
        }
        if (this.regions.legend) {
            this.regions.legend.classList.toggle('rfn-legend-plain', !enabled);
        }
    }

    /**
     * Turns the reply arrows on or off.
     *
     * @param {boolean} enabled Whether to show who replies to whom.
     */
    setShowDirection(enabled) {
        if (this.graph) {
            this.graph.setShowDirection(enabled);
        }
    }

    /**
     * Plays through the weeks from the start (or from the current week if part way through).
     */
    play() {
        const count = this.network.weeks.count;
        if (this.week >= count) {
            this.setWeek(1);
        }
        this.setPlaying(true);
        this.playTimer = window.setInterval(() => {
            if (this.week >= count) {
                this.stop();
                return;
            }
            this.setWeek(this.week + 1);
        }, PLAY_INTERVAL);
    }

    /**
     * Stops playing.
     */
    stop() {
        if (this.playTimer) {
            window.clearInterval(this.playTimer);
            this.playTimer = null;
        }
        this.setPlaying(false);
    }

    /**
     * Updates the play button.
     *
     * @param {boolean} playing Whether playing.
     */
    setPlaying(playing) {
        const {play, playLabel} = this.regions;
        if (!play) {
            return;
        }
        const label = playing ? this.strings.pause : this.strings.play;
        play.setAttribute('aria-pressed', playing ? 'true' : 'false');
        play.title = label;
        play.classList.toggle('rfn-playing', playing);
        if (playLabel) {
            playLabel.textContent = label;
        }
    }

    /**
     * Handles the zoom buttons.
     *
     * @param {string} action zoomin, zoomout or fit.
     */
    zoom(action) {
        if (!this.graph) {
            return;
        }
        if (action === 'zoomin') {
            this.graph.zoomBy(1.25);
        } else if (action === 'zoomout') {
            this.graph.zoomBy(0.8);
        } else {
            this.graph.fit();
        }
    }

    /**
     * Keyboard navigation on the diagram.
     *
     * @param {KeyboardEvent} event The key event.
     */
    onKeyDown(event) {
        const order = this.order;
        if (!order.length) {
            return;
        }
        const position = this.focused === null ? -1 : order.indexOf(this.focused);
        let handled = true;
        switch (event.key) {
            case 'ArrowRight':
            case 'ArrowDown':
                this.setFocused(order[(position + 1) % order.length]);
                break;
            case 'ArrowLeft':
            case 'ArrowUp':
                this.setFocused(order[(position - 1 + order.length) % order.length]);
                break;
            case 'Home':
                this.setFocused(order[0]);
                break;
            case 'End':
                this.setFocused(order[order.length - 1]);
                break;
            case 'Enter':
            case ' ':
                if (this.focused !== null) {
                    this.select(this.selected === this.focused ? null : this.focused);
                } else {
                    handled = false;
                }
                break;
            case 'Escape':
                this.select(null);
                this.setFocused(null);
                break;
            case '+':
            case '=':
                this.zoom('zoomin');
                break;
            case '-':
            case '_':
                this.zoom('zoomout');
                break;
            case '0':
                this.zoom('fit');
                break;
            default:
                handled = false;
        }
        if (handled) {
            event.preventDefault();
        }
    }

    /**
     * Moves the keyboard focus ring and announces the node.
     *
     * @param {number|null} idx Node index, or null.
     */
    setFocused(idx) {
        this.focused = idx;
        if (this.graph) {
            this.graph.setFocused(idx);
        }
        if (idx !== null) {
            this.announce(this.focusText(idx));
        }
    }

    /**
     * Keyboard order: the Tutor, then students as listed in the table (by group, then name).
     *
     * @returns {number[]}
     */
    keyboardOrder() {
        return this.network.nodes.map((node, i) => i);
    }

    /**
     * Returns the group name of a student.
     *
     * @param {Object} node The node.
     * @returns {string}
     */
    groupName(node) {
        return node.group >= 0 ? this.network.groups[node.group].name : this.strings.nogroup;
    }

    /**
     * Tooltip text for a node.
     *
     * @param {number} idx Node index.
     * @returns {string}
     */
    describe(idx) {
        const node = this.network.nodes[idx];
        if (node.tutor) {
            return node.name;
        }
        const parts = [node.name, this.groupName(node)];
        if (this.stats.pernode[idx].flagged) {
            parts.push(this.strings.checkin);
        }
        return parts.join(' · ');
    }

    /**
     * Screen reader text for a focused or selected node.
     *
     * @param {number} idx Node index.
     * @returns {string}
     */
    focusText(idx) {
        const node = this.network.nodes[idx];
        const s = this.stats.pernode[idx];
        const key = s.flagged ? 'livefocusflagged' : 'livefocus';
        return fill(this.strings[key], {
            name: node.name,
            group: node.tutor ? this.strings.tutor : this.groupName(node),
            degree: s.degree,
            recent: s.recent,
            window: this.network.thresholds.window,
        });
    }

    /**
     * Announces the week summary to screen readers, once the slider stops moving.
     */
    announceWeek() {
        window.clearTimeout(this.liveTimer);
        this.liveTimer = window.setTimeout(() => {
            this.announce(fill(this.strings.liveweek, {
                week: this.displayWeek(this.week),
                connections: this.stats.connections,
                flagged: this.stats.flagged,
            }));
        }, 500);
    }

    /**
     * Writes to the live region.
     *
     * @param {string} text Text to announce.
     */
    announce(text) {
        if (this.regions.live) {
            this.regions.live.textContent = text;
        }
    }

    /**
     * Converts a window week to the course week number shown to people.
     *
     * @param {number} week Week within the window, 1-based.
     * @returns {number}
     */
    displayWeek(week) {
        return this.network.weeks.offset + week;
    }

    /**
     * Refits the diagram when its container changes size.
     *
     * @param {HTMLElement} element The diagram container.
     */
    observeResize(element) {
        if (!window.ResizeObserver) {
            return;
        }
        let timer = null;
        let lastWidth = element.clientWidth;
        new ResizeObserver(() => {
            if (element.clientWidth === lastWidth) {
                return;
            }
            lastWidth = element.clientWidth;
            window.clearTimeout(timer);
            timer = window.setTimeout(() => this.graph.resize(), 150);
        }).observe(element);
    }

    /**
     * Re-reads theme colours when the page switches between light and dark.
     */
    observeTheme() {
        if (!window.MutationObserver) {
            return;
        }
        new MutationObserver(() => this.graph.refreshTheme()).observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-bs-theme'],
        });
    }
}

/**
 * Initialises a report instance.
 *
 * @param {string} rootId Id of the report element.
 * @returns {Promise<void>}
 */
export const init = async(rootId) => {
    const root = document.getElementById(rootId);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    try {
        const network = JSON.parse(root.dataset.network);
        const strings = await loadStrings();
        new Report(root, network, strings).start();
    } catch (error) {
        Notification.exception(error);
    }
};
