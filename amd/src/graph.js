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
 * Draws the forum interaction network with Cytoscape.js.
 *
 * Names are drawn on a canvas or set with textContent only, never as HTML.
 *
 * @module     report_forumsna/graph
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import cytoscape from 'report_forumsna/cytoscape';
import {edgeWidth, nodeRadius} from 'report_forumsna/stats';

/**
 * Number of group colour slots. Three hues (blue, aqua, yellow) stay distinguishable from each
 * other and from the flagged red for colour-blind readers; further groups share the "other" grey.
 *
 * @type {number}
 */
const SLOTS = 3;
/** @type {number} Above this many nodes, trade some smoothness for speed while panning. */
const LARGE = 150;

/**
 * Turns any CSS colour into one Cytoscape understands (hex or rgba).
 *
 * @param {string} value A CSS colour.
 * @param {string} fallback Colour to use if the value cannot be parsed.
 * @returns {string}
 */
const normaliseColour = (value, fallback) => {
    const context = document.createElement('canvas').getContext('2d');
    if (!context) {
        return value || fallback;
    }
    context.fillStyle = fallback;
    if (value) {
        context.fillStyle = value;
    }
    return context.fillStyle;
};

/**
 * Reads the theme colours from the report's CSS custom properties.
 *
 * Cytoscape draws on a canvas and cannot use var(), so colours are resolved here.
 *
 * @param {HTMLElement} root The report element.
 * @returns {Object}
 */
const readPalette = (root) => {
    const style = getComputedStyle(root);
    const read = (name, fallback) => normaliseColour(style.getPropertyValue(name).trim(), fallback);
    const groups = [];
    const fallbacks = ['#257de0', '#00b894', '#f2a600'];
    for (let i = 0; i < SLOTS; i++) {
        groups.push(read(`--rfn-g${i}`, fallbacks[i]));
    }
    return {
        primary: read('--rfn-primary', '#0f6cbf'),
        danger: read('--rfn-flag', '#ca3120'),
        accent: read('--rfn-accent', '#f0ad4e'),
        surface: read('--rfn-surface', '#ffffff'),
        text: normaliseColour(style.color, '#1d2125'),
        edge: read('--rfn-edge', '#8f959e'),
        other: read('--rfn-gother', '#5f6670'),
        groups,
    };
};

/**
 * Builds the Cytoscape stylesheet.
 *
 * @param {Object} palette Colours from readPalette().
 * @param {boolean} reducedMotion Whether the user prefers reduced motion.
 * @returns {Array<Object>}
 */
const buildStyle = (palette, reducedMotion) => {
    const duration = reducedMotion ? 0 : 400;
    const style = [
        {
            selector: 'node',
            style: {
                'width': 'data(size)',
                'height': 'data(size)',
                'background-color': palette.primary,
                'border-width': 1.5,
                'border-color': palette.surface,
                'label': '',
                'font-size': 11,
                'font-weight': 600,
                'color': palette.text,
                'text-valign': 'top',
                'text-margin-y': -5,
                'text-outline-color': palette.surface,
                'text-outline-width': 3,
                'text-outline-opacity': 1,
                'min-zoomed-font-size': 0,
                'outline-width': 1.5,
                'outline-style': 'dashed',
                'outline-color': palette.danger,
                'outline-offset': 3.5,
                'outline-opacity': 0,
                'overlay-opacity': 0,
                'transition-property': 'width height background-color border-color border-width opacity outline-opacity',
                'transition-duration': duration,
                'transition-timing-function': 'ease-in-out-sine',
            },
        },
    ];
    for (let i = 0; i < SLOTS; i++) {
        style.push({selector: `node.g${i}`, style: {'background-color': palette.groups[i]}});
    }
    style.push(
        {selector: 'node.gother', style: {'background-color': palette.other}},
        {selector: 'node.tutor', style: {'background-color': palette.text}},
        {selector: 'node.flagged', style: {'background-color': palette.danger, 'outline-opacity': 0.85}},
        {selector: 'node.labelled, node.hover, node.sel, node.kbfocus, node.found', style: {'label': 'data(name)'}},
        {selector: 'node.dim', style: {'opacity': 0.25}},
        {
            selector: 'node.found',
            style: {
                'opacity': 1,
                'border-color': palette.accent,
                'border-width': 3,
                'underlay-color': palette.accent,
                'underlay-opacity': 0.45,
                'underlay-padding': 7,
                'underlay-shape': 'ellipse',
                'z-index': 30,
            },
        },
        {
            selector: 'node.sel, node.kbfocus',
            style: {'border-color': palette.accent, 'border-width': 3, 'z-index': 20},
        },
        {
            selector: 'node.kbfocus',
            style: {'underlay-color': palette.accent, 'underlay-opacity': 0.3, 'underlay-padding': 5, 'underlay-shape': 'ellipse'},
        },
        {
            selector: 'edge',
            style: {
                'width': 'data(width)',
                'line-color': palette.edge,
                'curve-style': 'straight',
                'opacity': 0.55,
                'events': 'no',
                'overlay-opacity': 0,
                'source-arrow-color': palette.edge,
                'target-arrow-color': palette.edge,
                'arrow-scale': 0.8,
                'transition-property': 'opacity width line-color',
                'transition-duration': duration,
            },
        },
        // Reply arrows: edges run from the lower node index (source) to the higher (target).
        {selector: 'edge.dir.fwd', style: {'target-arrow-shape': 'triangle'}},
        {selector: 'edge.dir.back', style: {'source-arrow-shape': 'triangle'}},
        {
            selector: 'edge.hl',
            style: {
                'line-color': palette.accent,
                'source-arrow-color': palette.accent,
                'target-arrow-color': palette.accent,
                'opacity': 1,
                'z-index': 10,
            },
        },
        {selector: 'edge.dim', style: {'opacity': 0.15}},
        {selector: 'edge.hidden', style: {'opacity': 0}},
    );
    return style;
};

/**
 * Interactive network diagram.
 */
export default class NetworkGraph {
    /**
     * Creates the diagram.
     *
     * @param {Object} options Options.
     * @param {HTMLElement} options.root The report element (for theme colours).
     * @param {HTMLElement} options.container Element Cytoscape draws into.
     * @param {HTMLElement} options.tooltip Tooltip element.
     * @param {Object} options.network The network from the server.
     * @param {Object} options.layout Positions from computeLayout().
     * @param {Array<Array<number>>} options.edges Every edge over all weeks, [a, b, weight, aToB, bToA].
     * @param {Function} options.describe Returns the tooltip text for a node index.
     * @param {Function} options.onSelect Called with a node index, or null, when the user selects.
     */
    constructor({root, container, tooltip, network, layout, edges, describe, onSelect}) {
        this.root = root;
        this.container = container;
        this.tooltip = tooltip;
        this.network = network;
        this.describe = describe;
        this.onSelect = onSelect;
        this.selected = null;
        this.focused = null;
        this.matches = null;
        this.colourByGroup = true;
        this.showDirection = false;
        this.stats = null;
        this.reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const elements = network.nodes.map((node, i) => ({
            group: 'nodes',
            data: {id: `n${i}`, idx: i, name: node.name, size: 2 * nodeRadius(node, 0)},
            position: {...layout.start[i]},
            classes: node.tutor ? 'tutor labelled' : '',
        }));
        edges.forEach(([a, b]) => {
            elements.push({
                group: 'edges',
                data: {id: `e${a}-${b}`, source: `n${a}`, target: `n${b}`, width: 0.5},
                classes: 'hidden',
            });
        });

        const large = network.nodes.length > LARGE;
        this.cy = cytoscape({
            container,
            elements,
            style: buildStyle(readPalette(root), this.reducedMotion),
            layout: {name: 'preset', fit: true, padding: 24},
            minZoom: 0.2,
            maxZoom: 5,
            userZoomingEnabled: false,
            userPanningEnabled: true,
            boxSelectionEnabled: false,
            autounselectify: true,
            pixelRatio: 'auto',
            motionBlur: false,
            textureOnViewport: large,
            hideEdgesOnViewport: large,
        });
        this.end = layout.end;
        this.bindEvents();
    }

    /**
     * Moves the nodes from the starting ellipse to their settled positions.
     */
    settle() {
        const end = this.end;
        this.cy.layout({
            name: 'preset',
            positions: (node) => end[node.data('idx')],
            animate: !this.reducedMotion,
            animationDuration: 900,
            animationEasing: 'ease-out-cubic',
            fit: true,
            padding: 24,
        }).run();
    }

    /**
     * Wires up pointer events.
     */
    bindEvents() {
        const cy = this.cy;
        cy.on('tap', 'node', (event) => {
            const idx = event.target.data('idx');
            this.onSelect(this.selected === idx ? null : idx);
        });
        cy.on('tap', (event) => {
            if (event.target === cy) {
                this.onSelect(null);
            }
        });
        cy.on('mouseover', 'node', (event) => {
            event.target.addClass('hover');
            this.container.style.cursor = 'pointer';
            this.showTooltip(event.target);
        });
        cy.on('mouseout', 'node', (event) => {
            event.target.removeClass('hover');
            this.container.style.cursor = '';
            this.hideTooltip();
        });
        cy.on('drag pan zoom', () => this.hideTooltip());
    }

    /**
     * Shows the tooltip next to a node.
     *
     * @param {Object} node Cytoscape node.
     */
    showTooltip(node) {
        if (!this.tooltip) {
            return;
        }
        const position = node.renderedPosition();
        const offset = node.renderedOuterHeight() / 2 + 8;
        this.tooltip.textContent = this.describe(node.data('idx'));
        this.tooltip.hidden = false;
        this.tooltip.style.left = `${this.container.offsetLeft + position.x}px`;
        this.tooltip.style.top = `${this.container.offsetTop + position.y + offset}px`;
    }

    /**
     * Hides the tooltip.
     */
    hideTooltip() {
        if (this.tooltip) {
            this.tooltip.hidden = true;
        }
    }

    /**
     * Applies the statistics for a week: sizes, flags, visible edges and highlighting.
     *
     * @param {Object} stats Statistics from computeStats().
     */
    update(stats) {
        this.stats = stats;
        const cy = this.cy;
        const visible = new Map(stats.edges.map((edge) => [`e${edge[0]}-${edge[1]}`, edge]));
        cy.batch(() => {
            this.network.nodes.forEach((node, i) => {
                const element = cy.getElementById(`n${i}`);
                const s = stats.pernode[i];
                element.data('size', 2 * nodeRadius(node, s.degree));
                element.toggleClass('flagged', s.flagged);
                element.toggleClass('labelled', !!node.tutor || s.flagged);
            });
            cy.edges().forEach((edge) => {
                const counts = visible.get(edge.id());
                edge.toggleClass('hidden', !counts);
                if (counts) {
                    const [, , weight, aToB, bToA] = counts;
                    edge.data('width', edgeWidth(weight));
                    edge.toggleClass('fwd', aToB > 0);
                    edge.toggleClass('back', bToA > 0);
                }
            });
            this.applyColours();
            this.applyHighlight();
        });
    }

    /**
     * Turns colouring by tutorial group on or off.
     *
     * @param {boolean} enabled Whether to colour by group.
     */
    setColourByGroup(enabled) {
        this.colourByGroup = enabled;
        this.cy.batch(() => this.applyColours());
    }

    /**
     * Shows or hides the arrows that say who replies to whom.
     *
     * @param {boolean} enabled Whether to show the arrows.
     */
    setShowDirection(enabled) {
        this.showDirection = enabled;
        this.cy.batch(() => this.cy.edges().toggleClass('dir', enabled));
    }

    /**
     * Sets group colour classes on student nodes.
     */
    applyColours() {
        const groups = this.network.groups;
        this.network.nodes.forEach((node, i) => {
            if (node.tutor) {
                return;
            }
            const element = this.cy.getElementById(`n${i}`);
            const slot = node.group >= 0 ? groups[node.group].slot : -1;
            for (let s = 0; s < SLOTS; s++) {
                element.toggleClass(`g${s}`, this.colourByGroup && slot === s);
            }
            element.toggleClass('gother', this.colourByGroup && slot < 0);
        });
    }

    /**
     * Selects a node (or clears the selection) and highlights its connections.
     *
     * @param {number|null} idx Node index, or null.
     */
    setSelected(idx) {
        this.selected = idx;
        this.cy.batch(() => this.applyHighlight());
        if (idx !== null) {
            this.reveal(this.cy.getElementById(`n${idx}`));
        }
    }

    /**
     * Marks the people found by a search (or clears the search), and brings them into view.
     *
     * @param {Set<number>|null} matches Node indexes found, or null when there is no search.
     */
    setMatches(matches) {
        this.matches = matches;
        this.cy.batch(() => this.applyHighlight());
        if (matches && matches.size) {
            this.reveal(this.cy.nodes('.found'));
        }
    }

    /**
     * Highlights the selected node's visible edges and neighbours, and the people found by a search;
     * dims everything else.
     */
    applyHighlight() {
        const cy = this.cy;
        const idx = this.selected;
        cy.elements().removeClass('hl dim sel found');
        const found = this.matches ? cy.nodes().filter((node) => this.matches.has(node.data('idx'))) : cy.collection();
        found.addClass('found');
        if (idx === null) {
            if (this.matches) {
                // Without a selection, a search dims everyone else and the replies that do not involve them.
                cy.nodes().difference(found).addClass('dim');
                cy.edges().difference(found.connectedEdges()).addClass('dim');
            }
            return;
        }
        const node = cy.getElementById(`n${idx}`);
        node.addClass('sel');
        const visible = node.connectedEdges().not('.hidden');
        visible.addClass('hl');
        cy.edges().difference(visible).addClass('dim');
        const neighbours = visible.connectedNodes();
        cy.nodes().difference(neighbours).difference(node).addClass('dim');
    }

    /**
     * Pans to nodes that are outside the view, for example when zoomed in.
     *
     * @param {Object} nodes Cytoscape collection.
     */
    reveal(nodes) {
        const cy = this.cy;
        const width = cy.width();
        const height = cy.height();
        const outside = nodes.some((node) => {
            const position = node.renderedPosition();
            return position.x < 20 || position.y < 20 || position.x > width - 20 || position.y > height - 20;
        });
        if (outside) {
            cy.animate({center: {eles: nodes}}, {duration: this.reducedMotion ? 0 : 250});
        }
    }

    /**
     * Moves the keyboard focus ring to a node.
     *
     * @param {number|null} idx Node index, or null.
     */
    setFocused(idx) {
        const cy = this.cy;
        cy.nodes('.kbfocus').removeClass('kbfocus');
        this.focused = idx;
        if (idx === null) {
            return;
        }
        const node = cy.getElementById(`n${idx}`);
        node.addClass('kbfocus');
        // Keep the focused node in view when zoomed in.
        this.reveal(node);
    }

    /**
     * Zooms around the centre of the view.
     *
     * @param {number} factor Zoom factor, e.g. 1.25 or 0.8.
     */
    zoomBy(factor) {
        const cy = this.cy;
        const level = Math.min(cy.maxZoom(), Math.max(cy.minZoom(), cy.zoom() * factor));
        cy.animate({
            zoom: {level, renderedPosition: {x: cy.width() / 2, y: cy.height() / 2}},
        }, {duration: this.reducedMotion ? 0 : 200});
    }

    /**
     * Fits the whole network in view.
     */
    fit() {
        this.cy.animate({fit: {padding: 24}}, {duration: this.reducedMotion ? 0 : 300});
    }

    /**
     * Recomputes the canvas size after the container is resized, and refits.
     */
    resize() {
        this.cy.resize();
        this.cy.fit(undefined, 24);
    }

    /**
     * Re-reads theme colours, for example after switching to dark mode.
     */
    refreshTheme() {
        this.cy.style(buildStyle(readPalette(this.root), this.reducedMotion));
    }
}
