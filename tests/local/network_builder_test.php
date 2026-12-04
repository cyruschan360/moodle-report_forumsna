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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumnetwork\local\network_builder::class)]
/**
 * Tests for the network builder.
 *
 * @package    report_forumnetwork
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumnetwork\local\network_builder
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
     * @return array
     */
    private function fixture(?array $activity = [], ?thresholds $thresholds = null): array {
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
            $thresholds ?? new thresholds(2, 2, 3)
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
     * Edges are undirected, weighted by replies in both directions, and sorted.
     */
    public function test_compute_stats_edges(): void {
        $stats = network_builder::compute_stats($this->fixture(null), 4);
        $this->assertSame([[0, 1, 1], [0, 4, 1], [1, 2, 3], [2, 3, 1]], $stats['edges']);
        $this->assertSame([1, 1, 3, 0, 1], array_column($stats['pernode'], 'received'));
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
