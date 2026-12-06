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
 * Network statistics for a week. Mirrors network_builder::compute_stats() and
 * network_builder::compute_bridging() in PHP exactly.
 *
 * This module has no Moodle dependencies so it can be tested on its own.
 *
 * @module     report_forumsna/stats
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Computes the statistics up to the end of a week (that week included).
 *
 * Per node: replies sent and received, peers connected (degree), active days, course visits and
 * seconds in the course over the activity window (recent, visitsrecent, secondsrecent) and since
 * the start (total, visits, seconds), the latest access (a timestamp, 0 for none) and the flag.
 *
 * @param {Object} network The network from the server.
 * @param {number} upToWeek Show activity up to the end of this week, 1-based.
 * @returns {{edges: Array<Array<number>>, pernode: Array<Object>, connections: number, density: number, flagged: number}}
 *     Edges are [a, b, weight, aToB, bToA] with a < b: replies both ways, from a to b, and from b to a.
 */
export const computeStats = (network, upToWeek) => {
    const nodes = network.nodes;
    const n = nodes.length;
    const f = Math.min(Math.max(1, upToWeek), network.weeks.count);
    const thresholds = network.thresholds;
    const hasActivity = !!network.activity;

    const sent = new Array(n).fill(0);
    const received = new Array(n).fill(0);
    const pairs = new Map();
    network.replies.forEach(([from, to, week, count]) => {
        if (week >= f) {
            return;
        }
        sent[from] += count;
        received[to] += count;
        const key = Math.min(from, to) * n + Math.max(from, to);
        const pair = pairs.get(key) || [0, 0];
        pair[from < to ? 0 : 1] += count;
        pairs.set(key, pair);
    });

    const degree = new Array(n).fill(0);
    const edges = [];
    [...pairs.keys()].sort((a, b) => a - b).forEach((key) => {
        const a = Math.floor(key / n);
        const b = key % n;
        const [aToB, bToA] = pairs.get(key);
        edges.push([a, b, aToB + bToA, aToB, bToA]);
        degree[a]++;
        degree[b]++;
    });

    const windowStart = Math.max(0, f - thresholds.window);
    let flaggedCount = 0;
    const pernode = nodes.map((node, i) => {
        const active = node.active || [];
        const visits = node.visits || [];
        const seconds = node.seconds || [];
        const last = node.last || [];
        let recent = 0;
        let total = 0;
        let visitsRecent = 0;
        let visitsTotal = 0;
        let secondsRecent = 0;
        let secondsTotal = 0;
        let lastAccess = 0;
        for (let w = 0; w < f; w++) {
            const days = active[w] || 0;
            const weekVisits = visits[w] || 0;
            const weekSeconds = seconds[w] || 0;
            total += days;
            visitsTotal += weekVisits;
            secondsTotal += weekSeconds;
            if (w >= windowStart) {
                recent += days;
                visitsRecent += weekVisits;
                secondsRecent += weekSeconds;
            }
            lastAccess = Math.max(lastAccess, last[w] || 0);
        }
        const flagged = !node.tutor && (
            degree[i] <= thresholds.connections ||
            (hasActivity && recent <= thresholds.activedays)
        );
        if (flagged) {
            flaggedCount++;
        }
        return {
            sent: sent[i],
            received: received[i],
            degree: degree[i],
            recent,
            total,
            visitsrecent: visitsRecent,
            visits: visitsTotal,
            secondsrecent: secondsRecent,
            seconds: secondsTotal,
            lastaccess: lastAccess,
            flagged,
        };
    });

    // Density in tenths of a percent, 2000E / n(n-1), rounded half up with integer maths (same as PHP).
    const pairsTimesTwo = n * (n - 1);
    const density = pairsTimesTwo > 0 ? Math.floor((4000 * edges.length + pairsTimesTwo) / (2 * pairsTimesTwo)) / 10 : 0;

    return {edges, pernode, connections: edges.length, density, flagged: flaggedCount};
};

/**
 * Computes each student's bridging score: normalised betweenness centrality in the peer network,
 * leaving out the Tutor, in percent rounded half up to one decimal place.
 *
 * Mirrors network_builder::compute_bridging() step for step, so both give the same numbers.
 *
 * @param {Object} network The network from the server.
 * @param {Object} stats Statistics from computeStats() for the week.
 * @returns {Array<number|null>} Per node: the score in percent, or null for the Tutor.
 */
export const computeBridging = (network, stats) => {
    const nodes = network.nodes;
    const n = nodes.length;
    const students = [];
    const scores = nodes.map((node, i) => {
        if (node.tutor) {
            return null;
        }
        students.push(i);
        return 0;
    });
    const m = students.length;
    if (m < 3) {
        return scores;
    }

    // Edges are sorted by (a, b), so every adjacency list comes out in ascending order, as in PHP.
    const adjacency = nodes.map(() => []);
    stats.edges.forEach(([a, b]) => {
        if (nodes[a].tutor || nodes[b].tutor) {
            return;
        }
        adjacency[a].push(b);
        adjacency[b].push(a);
    });

    const raw = new Array(n).fill(0);
    students.forEach((source) => {
        const sigma = new Array(n).fill(0);
        sigma[source] = 1;
        const distance = new Array(n).fill(-1);
        distance[source] = 0;
        const predecessors = nodes.map(() => []);
        const queue = [source];
        for (let head = 0; head < queue.length; head++) {
            const v = queue[head];
            adjacency[v].forEach((w) => {
                if (distance[w] < 0) {
                    distance[w] = distance[v] + 1;
                    queue.push(w);
                }
                if (distance[w] === distance[v] + 1) {
                    sigma[w] += sigma[v];
                    predecessors[w].push(v);
                }
            });
        }
        const delta = new Array(n).fill(0);
        for (let k = queue.length - 1; k > 0; k--) {
            const w = queue[k];
            predecessors[w].forEach((v) => {
                delta[v] += sigma[v] / sigma[w] * (1 + delta[w]);
            });
            raw[w] += delta[w];
        }
    });

    // Each pair is counted from both ends, so divide by (m-1)(m-2) rather than (m-1)(m-2)/2.
    const pairs = (m - 1) * (m - 2);
    students.forEach((i) => {
        scores[i] = Math.floor(raw[i] * 1000 / pairs + 0.5) / 10;
    });
    return scores;
};

/**
 * Aggregates every reply, whatever the week, into undirected edges. Used for the layout,
 * which is computed once so nodes do not move as the week changes.
 *
 * @param {Object} network The network from the server.
 * @returns {Array<Array<number>>} Edges as [a, b, weight, aToB, bToA] with a < b.
 */
export const allEdges = (network) => computeStats(network, network.weeks.count + 1).edges;

/**
 * Formats a percentage like the server does: one decimal below 10%, none above.
 * Used for the density and the bridging scores.
 *
 * @param {number} percent The value in percent.
 * @param {string} decimalSeparator The language's decimal separator.
 * @returns {string}
 */
export const formatPercent = (percent, decimalSeparator = '.') =>
    percent.toFixed(percent < 10 ? 1 : 0).replace('.', decimalSeparator);

/**
 * Node radius in layout units, as in the original design: 11 for the Tutor, 4-11 for students by connections.
 *
 * @param {Object} node The node.
 * @param {number} degree The node's connections.
 * @returns {number}
 */
export const nodeRadius = (node, degree) => (node.tutor ? 11 : 4 + Math.min(7, degree * 0.6));

/**
 * Edge width in layout units: grows with the number of replies, capped.
 *
 * @param {number} weight Replies between the pair.
 * @returns {number}
 */
export const edgeWidth = (weight) => Math.min(3.5, 0.5 + weight * 0.35);
