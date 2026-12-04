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
 * Deterministic force-directed layout for the forum interaction network.
 *
 * Nodes start on an ellipse (the Tutor in the centre), then repel each other while
 * reply links pull them together, with a gentle pull towards the centre. The result
 * depends only on the input, so the same course always gets the same picture.
 *
 * This module has no Moodle dependencies so it can be tested on its own.
 *
 * @module     report_forumnetwork/layout
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {number} Width of the layout area for up to 25 nodes. */
const BASE_WIDTH = 640;
/** @type {number} Height of the layout area for up to 25 nodes. */
const BASE_HEIGHT = 420;
/** @type {number} Margin kept free around the nodes after normalising. */
const MARGIN = 40;
/** @type {number} Repulsion strength between every pair of nodes. */
const REPULSION = 5200;
/** @type {number} Rest length of a reply link. */
const SPRING_LENGTH = 95;
/** @type {number} Stiffness of a reply link. */
const SPRING_STRENGTH = 0.003;

/**
 * Computes start (ellipse) and end (settled) positions for every node.
 *
 * @param {number} count Number of nodes.
 * @param {Array<Array<number>>} edges Undirected edges as [a, b, weight], over all weeks.
 * @param {number} centre Index of the node placed in the centre at the start, or -1.
 * @returns {{width: number, height: number, start: Array<{x: number, y: number}>, end: Array<{x: number, y: number}>}}
 */
export const computeLayout = (count, edges, centre = -1) => {
    // Bigger networks get a proportionally bigger area so nodes do not overlap.
    const scale = Math.max(1, Math.sqrt(count / 25));
    const width = BASE_WIDTH * scale;
    const height = BASE_HEIGHT * scale;
    const cx = width / 2;
    const cy = height / 2;
    const iterations = count > 200 ? 200 : 320;
    const repulsion = REPULSION * scale;

    const nodes = [];
    for (let i = 0; i < count; i++) {
        const angle = (i / Math.max(1, count)) * Math.PI * 2;
        nodes.push({x: cx + Math.cos(angle) * 160 * scale, y: cy + Math.sin(angle) * 130 * scale, vx: 0, vy: 0});
    }
    if (centre >= 0 && centre < count) {
        nodes[centre].x = cx;
        nodes[centre].y = cy;
    }
    const start = nodes.map(({x, y}) => ({x, y}));
    if (count < 2) {
        return {width, height, start, end: start.map(({x, y}) => ({x, y}))};
    }

    for (let step = 0; step < iterations; step++) {
        const cooling = 1 - step / iterations;

        // Every pair repels.
        for (let i = 0; i < count; i++) {
            const a = nodes[i];
            for (let j = i + 1; j < count; j++) {
                const b = nodes[j];
                const dx = b.x - a.x;
                const dy = b.y - a.y;
                const d2 = Math.max(80, dx * dx + dy * dy);
                const force = repulsion / d2 * cooling;
                const d = Math.sqrt(d2);
                const fx = dx / d * force;
                const fy = dy / d * force;
                a.vx -= fx;
                a.vy -= fy;
                b.vx += fx;
                b.vy += fy;
            }
        }

        // Reply links pull together, more strongly for busier pairs.
        for (const [ia, ib, weight] of edges) {
            const a = nodes[ia];
            const b = nodes[ib];
            const dx = b.x - a.x;
            const dy = b.y - a.y;
            const d = Math.sqrt(dx * dx + dy * dy) || 1;
            const force = (d - SPRING_LENGTH) * SPRING_STRENGTH * Math.min(3, weight) * cooling;
            const fx = dx / d * force;
            const fy = dy / d * force;
            a.vx += fx;
            a.vy += fy;
            b.vx -= fx;
            b.vy -= fy;
        }

        // Pull towards the centre, then move with damping, staying inside the area.
        for (const node of nodes) {
            node.vx += (cx - node.x) * 0.006 * cooling;
            node.vy += (cy - node.y) * 0.008 * cooling;
            node.x += node.vx;
            node.y += node.vy;
            node.vx *= 0.6;
            node.vy *= 0.6;
            node.x = Math.max(24, Math.min(width - 24, node.x));
            node.y = Math.max(24, Math.min(height - 24, node.y));
        }
    }

    // Stretch the result to fill the area evenly.
    let minX = Infinity;
    let maxX = -Infinity;
    let minY = Infinity;
    let maxY = -Infinity;
    for (const {x, y} of nodes) {
        minX = Math.min(minX, x);
        maxX = Math.max(maxX, x);
        minY = Math.min(minY, y);
        maxY = Math.max(maxY, y);
    }
    const spanX = Math.max(1, maxX - minX);
    const spanY = Math.max(1, maxY - minY);
    const end = nodes.map(({x, y}) => ({
        x: MARGIN + (x - minX) / spanX * (width - 2 * MARGIN),
        y: MARGIN + (y - minY) / spanY * (height - 2 * MARGIN),
    }));

    return {width, height, start, end};
};
