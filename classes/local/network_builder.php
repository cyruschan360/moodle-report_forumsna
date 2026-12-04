<?php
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

namespace report_forumnetwork\local;

/**
 * Builds the forum interaction network and computes its statistics.
 *
 * This class does no database access. {@see self::compute_stats()} is mirrored
 * exactly by amd/src/stats.js, so the server-rendered table and the interactive
 * view always agree.
 *
 * Network shape (also the JSON contract consumed by the JavaScript):
 *  - weeks: {count, current, offset, labels[]}
 *  - thresholds: {connections, activedays, window}
 *  - activity: bool, whether active-day data is available
 *  - groups: [{name, slot}] where slot 0-5 picks a colour and -1 is "other"
 *  - nodes: [{tutor, name, group, people?, active?, profileurl?, postsurl?}]
 *  - replies: [[fromnode, tonode, weekindex, count]]
 *
 * @package    report_forumnetwork
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class network_builder {
    /** @var int Version of the JSON contract. */
    public const VERSION = 1;

    /** @var int Number of distinct group colours (validated for colour-blind safety); later groups share the "other" colour. */
    public const GROUP_SLOTS = 3;

    /**
     * Builds the network.
     *
     * @param array $students Students: [{id, name, group, profileurl, postsurl}], group is an index into $groups or -1.
     * @param int[] $tutorids Users merged into the single Tutor node.
     * @param string $tutorname Label of the Tutor node.
     * @param iterable $replies Replies: objects or arrays with fromid, toid and created.
     * @param array|null $activity Active days per student per week (userid => int[]), or null when unavailable.
     * @param array $groups Groups: [{name, slot}].
     * @param week_range $range The week window.
     * @param thresholds $thresholds The flagging rule.
     * @return array The network.
     */
    public static function build(
        array $students,
        array $tutorids,
        string $tutorname,
        iterable $replies,
        ?array $activity,
        array $groups,
        week_range $range,
        thresholds $thresholds
    ): array {
        $numweeks = $range->get_num_weeks();
        $students = self::sort_students($students, $groups);

        $nodes = [];
        $index = [];
        if ($tutorids) {
            $nodes[] = [
                'tutor' => true,
                'name' => $tutorname,
                'group' => -1,
                'people' => count($tutorids),
            ];
            foreach ($tutorids as $tutorid) {
                $index[(int) $tutorid] = 0;
            }
        }
        foreach ($students as $student) {
            $userid = (int) $student['id'];
            if (isset($index[$userid])) {
                continue;
            }
            $node = [
                'tutor' => false,
                'name' => (string) $student['name'],
                'group' => (int) $student['group'],
                'profileurl' => (string) ($student['profileurl'] ?? ''),
                'postsurl' => (string) ($student['postsurl'] ?? ''),
            ];
            if ($activity !== null) {
                $node['active'] = self::normalise_weeks($activity[$userid] ?? [], $numweeks);
            }
            $index[$userid] = count($nodes);
            $nodes[] = $node;
        }

        // Aggregate replies into [from, to, week] => count.
        $counts = [];
        $numnodes = count($nodes);
        foreach ($replies as $reply) {
            $reply = (object) $reply;
            $from = $index[(int) $reply->fromid] ?? null;
            $to = $index[(int) $reply->toid] ?? null;
            if ($from === null || $to === null || $from === $to) {
                continue;
            }
            $week = $range->week_index((int) $reply->created);
            $key = ($from * $numnodes + $to) * $numweeks + $week;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        ksort($counts);
        $rows = [];
        foreach ($counts as $key => $count) {
            $week = $key % $numweeks;
            $pair = intdiv($key, $numweeks);
            $rows[] = [intdiv($pair, $numnodes), $pair % $numnodes, $week, $count];
        }

        return [
            'version' => self::VERSION,
            'weeks' => [
                'count' => $numweeks,
                'current' => $range->get_current_week(),
                'offset' => $range->get_offset(),
                'labels' => $range->get_labels(),
            ],
            'thresholds' => $thresholds->to_array(),
            'activity' => $activity !== null,
            'groups' => array_values($groups),
            'nodes' => $nodes,
            'replies' => $rows,
        ];
    }

    /**
     * Computes the network statistics up to (not including) a week.
     *
     * @param array $network The network from {@see self::build()}.
     * @param int $uptoweek Show activity up to this week, 1-based.
     * @return array {edges: [[a, b, weight]], pernode: [{sent, received, degree, recent, total, flagged}],
     *               connections: int, density: float, flagged: int}
     */
    public static function compute_stats(array $network, int $uptoweek): array {
        $nodes = $network['nodes'];
        $n = count($nodes);
        $numweeks = (int) $network['weeks']['count'];
        $f = min(max(1, $uptoweek), $numweeks);
        $thresholds = $network['thresholds'];
        $hasactivity = !empty($network['activity']);

        $sent = array_fill(0, $n, 0);
        $received = array_fill(0, $n, 0);
        $pairs = [];
        foreach ($network['replies'] as [$from, $to, $week, $count]) {
            if ($week >= $f) {
                continue;
            }
            $sent[$from] += $count;
            $received[$to] += $count;
            $key = min($from, $to) * $n + max($from, $to);
            $pairs[$key] = ($pairs[$key] ?? 0) + $count;
        }
        ksort($pairs);

        $degree = array_fill(0, $n, 0);
        $edges = [];
        foreach ($pairs as $key => $weight) {
            $a = intdiv($key, $n);
            $b = $key % $n;
            $edges[] = [$a, $b, $weight];
            $degree[$a]++;
            $degree[$b]++;
        }

        $windowstart = max(0, $f - (int) $thresholds['window']);
        $pernode = [];
        $flaggedcount = 0;
        foreach ($nodes as $i => $node) {
            $active = $node['active'] ?? [];
            $recent = 0;
            $total = 0;
            for ($w = 0; $w < $f; $w++) {
                $days = (int) ($active[$w] ?? 0);
                $total += $days;
                if ($w >= $windowstart) {
                    $recent += $days;
                }
            }
            $flagged = empty($node['tutor']) && (
                $degree[$i] <= (int) $thresholds['connections'] ||
                ($hasactivity && $recent <= (int) $thresholds['activedays'])
            );
            if ($flagged) {
                $flaggedcount++;
            }
            $pernode[] = [
                'sent' => $sent[$i],
                'received' => $received[$i],
                'degree' => $degree[$i],
                'recent' => $recent,
                'total' => $total,
                'flagged' => $flagged,
            ];
        }

        // Density in tenths of a percent, 2000E / n(n-1), rounded half up with integer maths (same as JS).
        $pairstimestwo = $n * ($n - 1);
        $density = $pairstimestwo > 0 ? intdiv(4000 * count($edges) + $pairstimestwo, 2 * $pairstimestwo) / 10 : 0.0;

        return [
            'edges' => $edges,
            'pernode' => $pernode,
            'connections' => count($edges),
            'density' => (float) $density,
            'flagged' => $flaggedcount,
        ];
    }

    /**
     * Sorts students by group, then name, then id, so the layout is stable between views.
     *
     * @param array $students Students.
     * @param array $groups Groups.
     * @return array
     */
    private static function sort_students(array $students, array $groups): array {
        $numgroups = count($groups);
        usort($students, static function (array $a, array $b) use ($numgroups): int {
            $ga = $a['group'] >= 0 ? (int) $a['group'] : $numgroups;
            $gb = $b['group'] >= 0 ? (int) $b['group'] : $numgroups;
            if ($ga !== $gb) {
                return $ga <=> $gb;
            }
            $byname = strnatcasecmp($a['name'], $b['name']);
            if ($byname !== 0) {
                return $byname;
            }
            return (int) $a['id'] <=> (int) $b['id'];
        });
        return $students;
    }

    /**
     * Pads or trims a per-week series to the number of weeks.
     *
     * @param array $series Values per week index.
     * @param int $numweeks Number of weeks.
     * @return int[]
     */
    private static function normalise_weeks(array $series, int $numweeks): array {
        $result = [];
        for ($w = 0; $w < $numweeks; $w++) {
            $result[] = (int) ($series[$w] ?? 0);
        }
        return $result;
    }
}
