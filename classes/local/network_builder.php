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

namespace report_forumsna\local;

/**
 * Builds the forum interaction network and computes its statistics.
 *
 * This class does no database access. {@see self::compute_stats()} and
 * {@see self::compute_bridging()} are mirrored exactly by amd/src/stats.js, so the
 * server-rendered table and the interactive view always agree.
 *
 * Network shape (also the JSON contract consumed by the JavaScript):
 *  - weeks: {count, current, offset, labels[]}
 *  - thresholds: {connections, activedays, window}
 *  - activity: bool, whether data from the course log (active days, visits) is available
 *  - showlastaccess: bool, whether the viewer may see last access times (set by {@see report::get_network()})
 *  - visitgap: int, seconds of inactivity that end a course visit (set by {@see report::get_network()})
 *  - groups: [{name, slot}] where slot 0-5 picks a colour and -1 is "other"
 *  - nodes: [{tutor, name, group, people?, id?, active?, visits?, seconds?, last?, profileurl?, postsurl?}], id being
 *    the student's user id; active, visits, seconds and last are per-week series (last holds timestamps, 0 for none)
 *  - replies: [[fromnode, tonode, weekindex, count]]
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class network_builder {
    /** @var int Version of the JSON contract. */
    public const VERSION = 3;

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
     * @param array|null $visits Course visits per student per week, from {@see course_data::get_visits()}
     *                           (userid => {visits, seconds, last}), or null when unavailable.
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
        thresholds $thresholds,
        ?array $visits = null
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
                'id' => $userid,
                'profileurl' => (string) ($student['profileurl'] ?? ''),
                'postsurl' => (string) ($student['postsurl'] ?? ''),
            ];
            if ($activity !== null) {
                $node['active'] = self::normalise_weeks($activity[$userid] ?? [], $numweeks);
                foreach (['visits', 'seconds', 'last'] as $series) {
                    $node[$series] = self::normalise_weeks($visits[$userid][$series] ?? [], $numweeks);
                }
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
            'showlastaccess' => true,
            'groups' => array_values($groups),
            'nodes' => $nodes,
            'replies' => $rows,
        ];
    }

    /**
     * Computes the network statistics up to the end of a week (that week included).
     *
     * Per node: replies sent and received, peers connected (degree), active days, course visits and
     * seconds in the course over the activity window (recent, visitsrecent, secondsrecent) and since
     * the start (total, visits, seconds), the latest access (a timestamp, 0 for none) and the flag.
     *
     * @param array $network The network from {@see self::build()}.
     * @param int $uptoweek Show activity up to the end of this week, 1-based.
     * @return array {edges: [[a, b, weight, atob, btoa]], pernode: [{sent, received, degree, recent, total, visitsrecent,
     *               visits, secondsrecent, seconds, lastaccess, flagged}], connections: int, density: float,
     *               flagged: int}. Edges have a < b; weight is the number of replies both ways, atob those from a
     *               to b and btoa those from b to a.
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
            $pair = $pairs[$key] ?? [0, 0];
            $pair[$from < $to ? 0 : 1] += $count;
            $pairs[$key] = $pair;
        }
        ksort($pairs);

        $degree = array_fill(0, $n, 0);
        $edges = [];
        foreach ($pairs as $key => [$atob, $btoa]) {
            $a = intdiv($key, $n);
            $b = $key % $n;
            $edges[] = [$a, $b, $atob + $btoa, $atob, $btoa];
            $degree[$a]++;
            $degree[$b]++;
        }

        $windowstart = max(0, $f - (int) $thresholds['window']);
        $pernode = [];
        $flaggedcount = 0;
        foreach ($nodes as $i => $node) {
            $active = $node['active'] ?? [];
            $visits = $node['visits'] ?? [];
            $seconds = $node['seconds'] ?? [];
            $last = $node['last'] ?? [];
            $recent = 0;
            $total = 0;
            $visitsrecent = 0;
            $visitstotal = 0;
            $secondsrecent = 0;
            $secondstotal = 0;
            $lastaccess = 0;
            for ($w = 0; $w < $f; $w++) {
                $days = (int) ($active[$w] ?? 0);
                $weekvisits = (int) ($visits[$w] ?? 0);
                $weekseconds = (int) ($seconds[$w] ?? 0);
                $total += $days;
                $visitstotal += $weekvisits;
                $secondstotal += $weekseconds;
                if ($w >= $windowstart) {
                    $recent += $days;
                    $visitsrecent += $weekvisits;
                    $secondsrecent += $weekseconds;
                }
                $lastaccess = max($lastaccess, (int) ($last[$w] ?? 0));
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
                'visitsrecent' => $visitsrecent,
                'visits' => $visitstotal,
                'secondsrecent' => $secondsrecent,
                'seconds' => $secondstotal,
                'lastaccess' => $lastaccess,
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
     * Computes each student's bridging score: normalised betweenness centrality in the peer network.
     *
     * The peer network is the week's connections between students; the Tutor is left out, so the
     * score shows students who link other students together. A score is the share of shortest
     * paths between other pairs of students that pass through the student, in percent, rounded
     * half up to one decimal place with the same arithmetic as amd/src/stats.js.
     *
     * Brandes' algorithm takes time proportional to people times connections, so callers only
     * compute it for networks that are small enough to draw.
     *
     * @param array $network The network from {@see self::build()}.
     * @param array $stats Statistics from {@see self::compute_stats()} for the week.
     * @return array Per node: the score in percent, or null for the Tutor.
     */
    public static function compute_bridging(array $network, array $stats): array {
        $nodes = $network['nodes'];
        $n = count($nodes);
        $students = [];
        $scores = [];
        foreach ($nodes as $i => $node) {
            if (empty($node['tutor'])) {
                $students[] = $i;
                $scores[$i] = 0.0;
            } else {
                $scores[$i] = null;
            }
        }
        $m = count($students);
        if ($m < 3) {
            return $scores;
        }

        // Edges are sorted by (a, b), so every adjacency list comes out in ascending order, as in JS.
        $adjacency = array_fill(0, $n, []);
        foreach ($stats['edges'] as [$a, $b]) {
            if (!empty($nodes[$a]['tutor']) || !empty($nodes[$b]['tutor'])) {
                continue;
            }
            $adjacency[$a][] = $b;
            $adjacency[$b][] = $a;
        }

        $raw = array_fill(0, $n, 0.0);
        foreach ($students as $source) {
            $sigma = array_fill(0, $n, 0);
            $sigma[$source] = 1;
            $distance = array_fill(0, $n, -1);
            $distance[$source] = 0;
            $predecessors = array_fill(0, $n, []);
            $queue = [$source];
            for ($head = 0; $head < count($queue); $head++) {
                $v = $queue[$head];
                foreach ($adjacency[$v] as $w) {
                    if ($distance[$w] < 0) {
                        $distance[$w] = $distance[$v] + 1;
                        $queue[] = $w;
                    }
                    if ($distance[$w] === $distance[$v] + 1) {
                        $sigma[$w] += $sigma[$v];
                        $predecessors[$w][] = $v;
                    }
                }
            }
            $delta = array_fill(0, $n, 0.0);
            for ($k = count($queue) - 1; $k > 0; $k--) {
                $w = $queue[$k];
                foreach ($predecessors[$w] as $v) {
                    $delta[$v] += $sigma[$v] / $sigma[$w] * (1 + $delta[$w]);
                }
                $raw[$w] += $delta[$w];
            }
        }

        // Each pair is counted from both ends, so divide by (m-1)(m-2) rather than (m-1)(m-2)/2.
        $pairs = ($m - 1) * ($m - 2);
        foreach ($students as $i) {
            $scores[$i] = floor($raw[$i] * 1000 / $pairs + 0.5) / 10;
        }
        return $scores;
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
