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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\network_builder::class)]
/**
 * Tests for the network builder.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\local\network_builder
 */
final class network_builder_test extends \advanced_testcase {
    /** @var int Week window start used by the fixtures. */
    private const START = 1735689600;

    /**
     * Builds the fixture network: Tutor (users 10, 11), students Ada (1, group 0), Bea (2, group 0),
     * Cy (3, no group), Dee (4, group 1), over four weeks.
     *
     * @param array|null $activity Active days per user, or null for no log data.
     * @param thresholds|null $thresholds Flagging rule.
     * @param array|null $visits Course visits per user, as {@see course_data::get_visits()} returns them.
     * @return array
     */
    private function fixture(?array $activity = [], ?thresholds $thresholds = null, ?array $visits = null): array {
        $students = [
            ['id' => 4, 'name' => 'Dee', 'group' => 1],
            ['id' => 3, 'name' => 'Cy', 'group' => -1],
            ['id' => 2, 'name' => 'Bea', 'group' => 0],
            ['id' => 1, 'name' => 'Ada', 'group' => 0],
        ];
        $day = DAYSECS;
        $week = WEEKSECS;
        $replies = [
            ['fromid' => 1, 'toid' => 2, 'created' => self::START + $day], // Ada -> Bea, week 0.
            ['fromid' => 1, 'toid' => 2, 'created' => self::START + 2 * $day], // Ada -> Bea, week 0.
            ['fromid' => 2, 'toid' => 1, 'created' => self::START + $week + $day], // Bea -> Ada, week 1.
            ['fromid' => 1, 'toid' => 10, 'created' => self::START - 3 * $day], // Ada -> Tutor, before start: week 0.
            ['fromid' => 11, 'toid' => 3, 'created' => self::START + 2 * $week], // Tutor -> Cy, week 2.
            ['fromid' => 4, 'toid' => 2, 'created' => self::START + 9 * $week], // Dee -> Bea, after end: week 3.
            ['fromid' => 1, 'toid' => 1, 'created' => self::START + $day], // Self reply: ignored.
            ['fromid' => 10, 'toid' => 11, 'created' => self::START + $day], // Tutor to tutor: ignored.
            ['fromid' => 99, 'toid' => 1, 'created' => self::START + $day], // Not in the network: ignored.
        ];
        $groups = [['name' => 'Tutorial A', 'slot' => 0], ['name' => 'Tutorial B', 'slot' => 1]];
        return network_builder::build(
            $students,
            [10, 11],
            'Tutor',
            $replies,
            $activity,
            $groups,
            new week_range(self::START, 4, 0, 4),
            $thresholds ?? new thresholds(2, 2, 3),
            $visits
        );
    }

    /**
     * Nodes put the Tutor first and sort students by group, then name.
     */
    public function test_build_nodes(): void {
        $network = $this->fixture(null);
        $this->assertSame(['Tutor', 'Ada', 'Bea', 'Dee', 'Cy'], array_column($network['nodes'], 'name'));
        $this->assertTrue($network['nodes'][0]['tutor']);
        $this->assertSame(2, $network['nodes'][0]['people']);
        $this->assertSame([0, 0, 1, -1], array_column(array_slice($network['nodes'], 1), 'group'));
        // Students carry their user id; the Tutor stands for several people and has none.
        $this->assertSame([1, 2, 4, 3], array_column(array_slice($network['nodes'], 1), 'id'));
        $this->assertArrayNotHasKey('id', $network['nodes'][0]);
        $this->assertFalse($network['activity']);
        $this->assertArrayNotHasKey('active', $network['nodes'][1]);
        $this->assertSame(4, $network['weeks']['count']);
        $this->assertCount(4, $network['weeks']['labels']);
        $this->assertSame(network_builder::VERSION, $network['version']);
    }

    /**
     * Replies are aggregated by sender, receiver and week; self, tutor-to-tutor and unknown replies are dropped.
     */
    public function test_build_replies(): void {
        $network = $this->fixture(null);
        // Node indexes: 0 Tutor, 1 Ada, 2 Bea, 3 Dee, 4 Cy.
        $this->assertSame([
            [0, 4, 2, 1],
            [1, 0, 0, 1],
            [1, 2, 0, 2],
            [2, 1, 1, 1],
            [3, 2, 3, 1],
        ], $network['replies']);
    }

    /**
     * Data provider for {@see test_compute_stats_by_week}.
     *
     * @return array
     */
    public static function weeks_provider(): array {
        return [
            'week 1' => [1, 2, [0, 3, 0, 0, 0], [1, 2, 1, 0, 0]],
            'week 2' => [2, 2, [0, 3, 1, 0, 0], [1, 2, 1, 0, 0]],
            'week 3' => [3, 3, [1, 3, 1, 0, 0], [2, 2, 1, 0, 1]],
            'week 4' => [4, 4, [1, 3, 1, 1, 0], [2, 2, 2, 1, 1]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('weeks_provider')]
    /**
     * Statistics only count replies before the end of the selected week.
     *
     * @dataProvider weeks_provider
     * @param int $week Selected week.
     * @param int $connections Expected number of edges.
     * @param int[] $sent Expected replies sent per node.
     * @param int[] $degree Expected connections per node.
     */
    public function test_compute_stats_by_week(int $week, int $connections, array $sent, array $degree): void {
        $stats = network_builder::compute_stats($this->fixture(null), $week);
        $this->assertSame($connections, $stats['connections']);
        $this->assertSame($sent, array_column($stats['pernode'], 'sent'));
        $this->assertSame($degree, array_column($stats['pernode'], 'degree'));
    }

    /**
     * Edges are undirected, weighted by replies in both directions, counted each way, and sorted.
     */
    public function test_compute_stats_edges(): void {
        $stats = network_builder::compute_stats($this->fixture(null), 4);
        // Each edge also counts the replies each way: from the lower index to the higher, and back.
        $this->assertSame([[0, 1, 1, 0, 1], [0, 4, 1, 1, 0], [1, 2, 3, 2, 1], [2, 3, 1, 0, 1]], $stats['edges']);
        $this->assertSame([1, 1, 3, 0, 1], array_column($stats['pernode'], 'received'));
    }

    /**
     * Builds a one-week network straight from node pairs, for the bridging tests.
     *
     * @param int $students Number of students.
     * @param int[][] $pairs Pairs of node indexes that replied to each other.
     * @param bool $tutor Whether node 0 is the Tutor, before the students.
     * @return array
     */
    private static function pairs_network(int $students, array $pairs, bool $tutor = false): array {
        $nodes = $tutor ? [['tutor' => true, 'name' => 'Tutor', 'group' => -1]] : [];
        for ($i = 0; $i < $students; $i++) {
            $nodes[] = ['tutor' => false, 'name' => "S$i", 'group' => -1, 'id' => $i + 1];
        }
        return [
            'nodes' => $nodes,
            'replies' => array_map(static fn(array $pair): array => [$pair[0], $pair[1], 0, 1], $pairs),
            'weeks' => ['count' => 1],
            'thresholds' => ['connections' => 2, 'activedays' => 2, 'window' => 3],
            'activity' => false,
        ];
    }

    /**
     * Data provider for {@see test_compute_bridging}.
     *
     * @return array
     */
    public static function bridging_provider(): array {
        return [
            'the middle of a path of three links the ends' => [3, [[0, 1], [1, 2]], false, [0.0, 100.0, 0.0]],
            'a path of four: two thirds of the other pairs each' => [4, [[0, 1], [1, 2], [2, 3]], false,
                [0.0, 66.7, 66.7, 0.0]],
            'the centre of a star links every pair' => [5, [[0, 1], [0, 2], [0, 3], [0, 4]], false,
                [100.0, 0.0, 0.0, 0.0, 0.0]],
            'a cycle of four splits each pair between two paths' => [4, [[0, 1], [1, 2], [2, 3], [3, 0]], false,
                [16.7, 16.7, 16.7, 16.7]],
            'a complete network has no bridges' => [3, [[0, 1], [0, 2], [1, 2]], false, [0.0, 0.0, 0.0]],
            'two groups joined by one student' => [7, [[0, 1], [0, 2], [1, 2], [2, 3], [3, 4], [4, 5], [4, 6], [5, 6]],
                false, [0.0, 0.0, 53.3, 60.0, 53.3, 0.0, 0.0]],
            'a student on their own scores zero, and still counts' => [4, [[0, 1], [1, 2]], false, [0.0, 33.3, 0.0, 0.0]],
            'the Tutor is left out, and scores nothing' => [3, [[0, 1], [0, 2], [0, 3], [1, 2], [2, 3]], true,
                [null, 0.0, 100.0, 0.0]],
            'only the Tutor links these students' => [3, [[0, 1], [0, 2], [0, 3]], true, [null, 0.0, 0.0, 0.0]],
            'two students cannot link anyone' => [2, [[0, 1]], false, [0.0, 0.0]],
            'nobody' => [0, [], true, [null]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('bridging_provider')]
    /**
     * Bridging is the share of shortest paths between other students that pass through a student, in percent.
     *
     * @dataProvider bridging_provider
     * @param int $students Number of students.
     * @param int[][] $pairs Pairs of node indexes that replied to each other.
     * @param bool $tutor Whether node 0 is the Tutor.
     * @param array $expected Expected score per node, null for the Tutor.
     */
    public function test_compute_bridging(int $students, array $pairs, bool $tutor, array $expected): void {
        $network = self::pairs_network($students, $pairs, $tutor);
        $stats = network_builder::compute_stats($network, 1);
        $this->assertSame($expected, network_builder::compute_bridging($network, $stats));
    }

    /**
     * Bridging uses the week's connections only, and the fixture's students are linked through the Tutor.
     */
    public function test_compute_bridging_by_week(): void {
        $network = $this->fixture(null);
        // Nodes: 0 Tutor, 1 Ada, 2 Bea, 3 Dee, 4 Cy. By week 4: Ada-Bea and Bea-Dee, so Bea links Ada and Dee.
        $bridging = network_builder::compute_bridging($network, network_builder::compute_stats($network, 4));
        $this->assertSame([null, 0.0, 33.3, 0.0, 0.0], $bridging);
        // At week 1 only Ada and Bea are connected.
        $bridging = network_builder::compute_bridging($network, network_builder::compute_stats($network, 1));
        $this->assertSame([null, 0.0, 0.0, 0.0, 0.0], $bridging);
    }

    /**
     * Without activity data, students are flagged on connections only: two or fewer by default.
     */
    public function test_flags_without_activity(): void {
        $stats = network_builder::compute_stats($this->fixture(null), 4);
        // Tutor is never flagged; Ada has 2 connections (flagged), Bea 2 (flagged), Dee 1, Cy 1.
        $this->assertSame([false, true, true, true, true], array_column($stats['pernode'], 'flagged'));
        $this->assertSame(4, $stats['flagged']);

        $stats = network_builder::compute_stats($this->fixture(null, new thresholds(1, 2, 3)), 4);
        $this->assertSame([false, false, false, true, true], array_column($stats['pernode'], 'flagged'));
    }

    /**
     * With activity data, a student with enough connections is still flagged when quiet recently.
     */
    public function test_flags_with_activity(): void {
        $activity = [
            1 => [9, 1, 0, 1], // Ada: 2 active days in weeks 2-4.
            2 => [0, 3, 0, 0], // Bea: 3 active days in weeks 2-4.
            3 => [7, 7, 7, 7],
        ];
        $stats = network_builder::compute_stats($this->fixture($activity, new thresholds(0, 2, 3)), 4);
        $this->assertSame([0, 2, 3, 0, 21], array_column($stats['pernode'], 'recent'));
        $this->assertSame([0, 11, 3, 0, 28], array_column($stats['pernode'], 'total'));
        // Ada (2 days) and Dee (no data) are flagged; Bea (3 days) and Cy (21 days) are not.
        $this->assertSame([false, true, false, true, false], array_column($stats['pernode'], 'flagged'));

        // At week 2 the window is weeks 1-2 (it cannot start before week 1).
        $stats = network_builder::compute_stats($this->fixture($activity, new thresholds(0, 2, 3)), 2);
        $this->assertSame([0, 10, 3, 0, 14], array_column($stats['pernode'], 'recent'));
    }

    /**
     * Active-day series are padded to the number of weeks.
     */
    public function test_activity_series_padded(): void {
        $network = $this->fixture([1 => [2 => 4]]);
        $this->assertTrue($network['activity']);
        $this->assertSame([0, 0, 4, 0], $network['nodes'][1]['active']);
        $this->assertSame([0, 0, 0, 0], $network['nodes'][2]['active']);
        $this->assertArrayNotHasKey('active', $network['nodes'][0]);
    }

    /**
     * Visit, time and last access series are padded like active days, only come with log data,
     * and are summed up to the week shown and over the activity window before it.
     */
    public function test_visits(): void {
        $visits = [
            1 => ['visits' => [0 => 2, 1 => 1, 3 => 4], 'seconds' => [0 => 600, 1 => 60, 3 => 900],
                'last' => [0 => self::START + 100, 1 => self::START + WEEKSECS + 100, 3 => self::START + 3 * WEEKSECS + 100]],
            2 => ['visits' => [2 => 1], 'seconds' => [2 => 0], 'last' => [2 => self::START + 2 * WEEKSECS]],
            99 => ['visits' => [0 => 5], 'seconds' => [0 => 5], 'last' => [0 => self::START]], // Not in the network.
        ];
        $network = $this->fixture([], new thresholds(2, 2, 2), $visits);
        $this->assertSame([2, 1, 0, 4], $network['nodes'][1]['visits']);
        $this->assertSame([600, 60, 0, 900], $network['nodes'][1]['seconds']);
        $this->assertSame([0, 0, 0, 0], $network['nodes'][4]['last']);
        $this->assertArrayNotHasKey('visits', $network['nodes'][0]);
        $this->assertTrue($network['showlastaccess']);

        // Up to week 3, with a window of two weeks (weeks 2 and 3).
        $stats = network_builder::compute_stats($network, 3);
        $pernode = $stats['pernode'];
        $this->assertSame([0, 3, 1, 0, 0], array_column($pernode, 'visits'));
        $this->assertSame([0, 1, 1, 0, 0], array_column($pernode, 'visitsrecent'));
        $this->assertSame([0, 660, 0, 0, 0], array_column($pernode, 'seconds'));
        $this->assertSame([0, 60, 0, 0, 0], array_column($pernode, 'secondsrecent'));
        $this->assertSame(
            [0, self::START + WEEKSECS + 100, self::START + 2 * WEEKSECS, 0, 0],
            array_column($pernode, 'lastaccess')
        );

        // Up to week 4, last access moves on; a window of three weeks starts at week 2.
        $network['thresholds']['window'] = 3;
        $pernode = network_builder::compute_stats($network, 4)['pernode'];
        $this->assertSame(self::START + 3 * WEEKSECS + 100, $pernode[1]['lastaccess']);
        $this->assertSame(7, $pernode[1]['visits']);
        $this->assertSame(5, $pernode[1]['visitsrecent']);
        $this->assertSame(960, $pernode[1]['secondsrecent']);

        // Without log data there are no series, and every figure is 0.
        $network = $this->fixture(null, null, $visits);
        $this->assertArrayNotHasKey('visits', $network['nodes'][1]);
        $pernode = network_builder::compute_stats($network, 4)['pernode'];
        $this->assertSame([0, 0, 0, 0, 0], array_column($pernode, 'visits'));
        $this->assertSame([0, 0, 0, 0, 0], array_column($pernode, 'lastaccess'));
    }

    /**
     * Density counts the Tutor and is rounded half up to one decimal place.
     */
    public function test_density(): void {
        $stats = network_builder::compute_stats($this->fixture(null), 4);
        // 4 edges out of 5 * 4 / 2 = 10 pairs.
        $this->assertSame(40.0, $stats['density']);

        $single = $this->fixture(null);
        $single['nodes'] = [$single['nodes'][1]];
        $single['replies'] = [];
        $this->assertSame(0.0, network_builder::compute_stats($single, 4)['density']);

        // The demo's 88 edges among 25 people: 29.33% rounds to 29.3%.
        $big = ['nodes' => array_fill(0, 25, ['tutor' => false]), 'weeks' => ['count' => 1],
            'thresholds' => ['connections' => 2, 'activedays' => 2, 'window' => 3], 'activity' => false, 'replies' => []];
        for ($a = 0; $a < 25 && count($big['replies']) < 88; $a++) {
            for ($b = $a + 1; $b < 25 && count($big['replies']) < 88; $b++) {
                $big['replies'][] = [$a, $b, 0, 1];
            }
        }
        $stats = network_builder::compute_stats($big, 1);
        $this->assertSame(88, $stats['connections']);
        $this->assertSame(29.3, $stats['density']);
    }

    /**
     * Weeks outside the window are clamped to it.
     */
    public function test_week_clamped(): void {
        $network = $this->fixture(null);
        $this->assertSame(network_builder::compute_stats($network, 1), network_builder::compute_stats($network, 0));
        $this->assertSame(network_builder::compute_stats($network, 4), network_builder::compute_stats($network, 40));
    }

    /**
     * An empty course gives an empty network with zero figures, not errors.
     */
    public function test_build_empty(): void {
        $network = network_builder::build([], [], 'Tutor', [], [], [], new week_range(self::START, 3, 0, 3), new thresholds());
        $this->assertSame([], $network['nodes']);
        $this->assertSame([], $network['replies']);
        $this->assertSame([], $network['groups']);
        $this->assertTrue($network['activity']);
        $this->assertSame(
            ['edges' => [], 'pernode' => [], 'connections' => 0, 'density' => 0.0, 'flagged' => 0],
            network_builder::compute_stats($network, 3)
        );
    }

    /**
     * With staff only (no students), the Tutor is alone: replies between staff are not connections.
     */
    public function test_build_tutor_only(): void {
        $network = network_builder::build(
            [],
            [10, 11],
            'Tutor',
            [['fromid' => 10, 'toid' => 11, 'created' => self::START], ['fromid' => 11, 'toid' => 10, 'created' => self::START]],
            [10 => [5, 5]],
            [],
            new week_range(self::START, 2, 0, 2),
            new thresholds(10, 20, 8)
        );
        $this->assertSame(['Tutor'], array_column($network['nodes'], 'name'));
        $this->assertArrayNotHasKey('active', $network['nodes'][0]);
        $this->assertSame([], $network['replies']);
        $stats = network_builder::compute_stats($network, 2);
        $this->assertSame(0, $stats['flagged']);
        $this->assertSame(0.0, $stats['density']);
        $this->assertFalse($stats['pernode'][0]['flagged']);
    }

    /**
     * The Tutor is never flagged, even with no connections and the strictest rule.
     */
    public function test_tutor_never_flagged(): void {
        $network = network_builder::build(
            [['id' => 1, 'name' => 'Ada', 'group' => -1]],
            [10],
            'Tutor',
            [],
            [],
            [],
            new week_range(self::START, 2, 0, 2),
            new thresholds(10, 20, 8)
        );
        $stats = network_builder::compute_stats($network, 2);
        $this->assertSame([false, true], array_column($stats['pernode'], 'flagged'));
        $this->assertSame(1, $stats['flagged']);
    }

    /**
     * A member of staff who is also listed as a student is part of the Tutor, and duplicate students appear once.
     */
    public function test_build_staff_listed_as_student(): void {
        $network = network_builder::build(
            [
                ['id' => 10, 'name' => 'Tia Teacher', 'group' => -1],
                ['id' => 1, 'name' => 'Ada', 'group' => -1],
                ['id' => 1, 'name' => 'Ada again', 'group' => -1],
            ],
            [10],
            'Tutor',
            [['fromid' => 1, 'toid' => 10, 'created' => self::START]],
            null,
            [],
            new week_range(self::START, 1, 0, 1),
            new thresholds()
        );
        $this->assertSame(['Tutor', 'Ada'], array_column($network['nodes'], 'name'));
        $this->assertSame([[1, 0, 0, 1]], $network['replies']);
    }

    /**
     * Ids may come from the database as strings, and replies as objects from any iterable.
     */
    public function test_build_accepts_strings_objects_and_iterables(): void {
        $range = new week_range(self::START, 2, 0, 2);
        $build = function (array $students, array $tutorids, iterable $replies, ?array $activity) use ($range): array {
            return network_builder::build($students, $tutorids, 'Tutor', $replies, $activity, [], $range, new thresholds());
        };
        $expected = $build(
            [['id' => 1, 'name' => 'Ada', 'group' => -1], ['id' => 2, 'name' => 'Bea', 'group' => -1]],
            [10],
            [['fromid' => 1, 'toid' => 2, 'created' => self::START], ['fromid' => 10, 'toid' => 1, 'created' => self::START]],
            [1 => [1, 2]]
        );

        $replies = (function () {
            yield (object) ['fromid' => '1', 'toid' => '2', 'created' => (string) self::START];
            yield (object) ['fromid' => '10', 'toid' => '1', 'created' => (string) self::START];
        })();
        $actual = $build(
            [['id' => '1', 'name' => 'Ada', 'group' => '-1'], ['id' => '2', 'name' => 'Bea', 'group' => '-1']],
            ['10'],
            $replies,
            ['1' => ['1', '2']]
        );
        $this->assertSame($expected, $actual);
    }

    /**
     * Students sort naturally and case-insensitively by name, then by id; students without a group come last.
     */
    public function test_sort_order(): void {
        $network = network_builder::build(
            [
                ['id' => 7, 'name' => 'Student 10', 'group' => 0],
                ['id' => 6, 'name' => 'student 2', 'group' => 0],
                ['id' => 9, 'name' => 'Sam', 'group' => 0, 'profileurl' => 'user9'],
                ['id' => 3, 'name' => 'Sam', 'group' => 0, 'profileurl' => 'user3'],
                ['id' => 1, 'name' => 'Aaron', 'group' => -1],
                ['id' => 2, 'name' => 'Zoe', 'group' => 1],
            ],
            [],
            'Tutor',
            [],
            null,
            [['name' => 'G1', 'slot' => 0], ['name' => 'G2', 'slot' => 1]],
            new week_range(self::START, 1, 0, 1),
            new thresholds()
        );
        $this->assertSame(['Sam', 'Sam', 'student 2', 'Student 10', 'Zoe', 'Aaron'], array_column($network['nodes'], 'name'));
        // The two Sams keep a stable order by id, so the layout does not change between views.
        $this->assertSame(['user3', 'user9'], array_slice(array_column($network['nodes'], 'profileurl'), 0, 2));
        $this->assertSame([0, 0, 0, 0, 1, -1], array_column($network['nodes'], 'group'));
    }

    /**
     * Active-day series are trimmed to the window, ignore people outside the network, and are whole numbers.
     */
    public function test_activity_series_normalised(): void {
        $network = network_builder::build(
            [['id' => 1, 'name' => 'Ada', 'group' => -1]],
            [10],
            'Tutor',
            [],
            [1 => [-1 => 9, 0 => '2', 1 => 3, 2 => 4, 7 => 5], 10 => [7, 7], 99 => [1, 1]],
            [],
            new week_range(self::START, 2, 0, 2),
            new thresholds()
        );
        $this->assertSame([2, 3], $network['nodes'][1]['active']);
        $this->assertArrayNotHasKey('active', $network['nodes'][0]);
        $this->assertCount(2, $network['nodes']);
    }

    /**
     * Every sender, receiver and week combination survives the aggregation key, even in the corners.
     */
    public function test_build_replies_all_combinations(): void {
        $students = [];
        foreach ([1, 2, 3] as $id) {
            $students[] = ['id' => $id, 'name' => "S$id", 'group' => -1];
        }
        $userids = [10, 1, 2, 3]; // Node order: Tutor, S1, S2, S3.
        $numweeks = 3;
        $replies = [];
        $expected = [];
        foreach ($userids as $from => $fromid) {
            foreach ($userids as $to => $toid) {
                if ($from === $to) {
                    continue;
                }
                for ($week = 0; $week < $numweeks; $week++) {
                    // Week w gets w + 1 replies, so counts are checked too.
                    for ($i = 0; $i <= $week; $i++) {
                        $replies[] = ['fromid' => $fromid, 'toid' => $toid, 'created' => self::START + $week * WEEKSECS + $i];
                    }
                    $expected[] = [$from, $to, $week, $week + 1];
                }
            }
        }
        shuffle($replies);
        $range = new week_range(self::START, $numweeks, 0, $numweeks);
        $network = network_builder::build($students, [10], 'Tutor', $replies, null, [], $range, new thresholds());
        $this->assertSame($expected, $network['replies']);

        // A complete network: every pair connected, weighted by replies both ways over all weeks.
        $stats = network_builder::compute_stats($network, $numweeks);
        $this->assertSame(6, $stats['connections']);
        $this->assertSame(100.0, $stats['density']);
        $this->assertSame([12], array_values(array_unique(array_column($stats['edges'], 2))));
    }

    /**
     * Data provider for {@see test_flag_boundaries}.
     *
     * @return array
     */
    public static function flag_boundaries_provider(): array {
        // Connections at week 1: Tutor 1, Ada 2, Bea 1, Dee 0, Cy 0; at week 4: Tutor 2, Ada 2, Bea 2, Dee 1, Cy 1.
        // Active days in weeks 2-4: Ada 2, Bea 3, Dee 10, Cy 21; in all weeks: Ada 11, Bea 3, Dee 10, Cy 28.
        $activity = [1 => [9, 1, 0, 1], 2 => [0, 3, 0, 0], 3 => [7, 7, 7, 7], 4 => [0, 0, 5, 5]];
        $none = [false, false, false, false, false];
        return [
            'connections equal to the threshold are flagged' => [null, [2, 0, 3], 4, [false, true, true, true, true]],
            'one connection more is not' => [null, [1, 0, 3], 4, [false, false, false, true, true]],
            'threshold 0 flags students with no connections' => [null, [0, 0, 3], 1, [false, false, false, true, true]],
            'threshold 0 flags nobody once everyone has a connection' => [null, [0, 0, 3], 4, $none],
            'active days equal to the threshold are flagged' => [$activity, [0, 2, 3], 4, [false, true, false, false, false]],
            'one active day more is not' => [$activity, [0, 1, 3], 4, $none],
            'activity threshold 0 flags only students with no recent activity' =>
                [[1 => [9, 0, 0, 0], 2 => [0, 0, 0, 1], 3 => [1, 1, 1, 1], 4 => [1, 1, 1, 1]], [0, 0, 3], 4,
                [false, true, false, false, false]],
            'either rule is enough' => [$activity, [1, 2, 3], 4, [false, true, false, true, true]],
            'a one-week window counts only the selected week' => [$activity, [0, 4, 1], 4, [false, true, true, false, false]],
            'a window longer than the course counts every week' => [$activity, [0, 9, 8], 4, [false, false, true, false, false]],
            'the same rule with a three-week window' => [$activity, [0, 9, 3], 4, [false, true, true, false, false]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('flag_boundaries_provider')]
    /**
     * Thresholds are inclusive ("this many or fewer"), and either rule flags a student.
     *
     * @dataProvider flag_boundaries_provider
     * @param array|null $activity Active days per user, or null for no log data.
     * @param int[] $rule Connection threshold, active-day threshold and window.
     * @param int $week Selected week.
     * @param bool[] $expected Flags for Tutor, Ada, Bea, Dee and Cy.
     */
    public function test_flag_boundaries(?array $activity, array $rule, int $week, array $expected): void {
        $stats = network_builder::compute_stats($this->fixture($activity, new thresholds(...$rule)), $week);
        $this->assertSame($expected, array_column($stats['pernode'], 'flagged'));
        $this->assertSame(count(array_filter($expected)), $stats['flagged']);
    }

    /**
     * Data provider for {@see test_density_rounding}.
     *
     * @return array
     */
    public static function density_provider(): array {
        return [
            'nobody' => [0, 0, 0.0],
            'one person' => [1, 0, 0.0],
            'a pair' => [2, 1, 100.0],
            'a third' => [3, 1, 33.3],
            'two thirds' => [3, 2, 66.7],
            'complete' => [4, 6, 100.0],
            'just below 10%' => [11, 5, 9.1],
            '6.25% rounds half up' => [33, 33, 6.3],
            '1.25% rounds half up' => [65, 26, 1.3],
            'a single connection in a big course rounds to 0' => [200, 1, 0.0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('density_provider')]
    /**
     * Density uses integer maths so PHP and JavaScript round the same way, half up.
     *
     * @dataProvider density_provider
     * @param int $people Number of people.
     * @param int $connections Number of connected pairs.
     * @param float $expected Density in percent.
     */
    public function test_density_rounding(int $people, int $connections, float $expected): void {
        $network = ['nodes' => array_fill(0, $people, ['tutor' => false]), 'weeks' => ['count' => 1],
            'thresholds' => ['connections' => 2, 'activedays' => 2, 'window' => 3], 'activity' => false, 'replies' => []];
        for ($a = 0; $a < $people && count($network['replies']) < $connections; $a++) {
            for ($b = $a + 1; $b < $people && count($network['replies']) < $connections; $b++) {
                $network['replies'][] = [$a, $b, 0, 1];
            }
        }
        $stats = network_builder::compute_stats($network, 1);
        $this->assertSame($connections, $stats['connections']);
        $this->assertSame($expected, $stats['density']);
    }

    /**
     * The network survives a JSON round trip (to the browser, or the cache) with the same statistics.
     */
    public function test_json_round_trip(): void {
        $network = $this->fixture([1 => [9, 1, 0, 1], 3 => [7, 7, 7, 7]]);
        $decoded = json_decode(json_encode($network), true);
        $this->assertSame($network, $decoded);
        for ($week = 1; $week <= 4; $week++) {
            $this->assertSame(network_builder::compute_stats($network, $week), network_builder::compute_stats($decoded, $week));
        }
    }

    /**
     * Without staff posters there is no Tutor node.
     */
    public function test_build_without_tutor(): void {
        $network = network_builder::build(
            [['id' => 1, 'name' => 'Ada', 'group' => -1], ['id' => 2, 'name' => 'Bea', 'group' => -1]],
            [],
            'Tutor',
            [['fromid' => 1, 'toid' => 2, 'created' => self::START]],
            null,
            [],
            new week_range(self::START, 2, 0, 2),
            new thresholds()
        );
        $this->assertSame(['Ada', 'Bea'], array_column($network['nodes'], 'name'));
        $this->assertSame([[0, 1, 0, 1]], $network['replies']);
    }
}
