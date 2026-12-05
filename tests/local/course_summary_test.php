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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\course_summary::class)]
/**
 * Tests for the course summary: headline figures and the students flagged.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\local\course_summary
 */
final class course_summary_test extends \advanced_testcase {
    /** @var int Week window start used by the fixtures. */
    private const START = 1735689600;

    /**
     * Builds a network of four weeks, after five earlier course weeks, at its third week: Ada and Bea
     * reply to each other in week 1, Cy replies to the Tutor in week 4, and Dee says nothing.
     *
     * @param array|null $activity Active days per user, or null for no log data.
     * @return array
     */
    private function network(?array $activity = null): array {
        return network_builder::build(
            [
                ['id' => 11, 'name' => 'Ada', 'group' => 0],
                ['id' => 12, 'name' => 'Bea', 'group' => 0],
                ['id' => 13, 'name' => 'Cy', 'group' => -1],
                ['id' => 14, 'name' => 'Dee', 'group' => -1],
            ],
            [10],
            'Tutor',
            [
                ['fromid' => 11, 'toid' => 12, 'created' => self::START],
                ['fromid' => 12, 'toid' => 11, 'created' => self::START + DAYSECS],
                ['fromid' => 13, 'toid' => 10, 'created' => self::START + 3 * WEEKSECS],
            ],
            $activity,
            [['name' => 'Tutorial A', 'slot' => 0]],
            new week_range(self::START, 4, 5, 3),
            new thresholds(0, 1, 2)
        );
    }

    /**
     * The figures are the network's, at its current week unless another is given.
     */
    public function test_figures(): void {
        $this->resetAfterTest();
        $summary = course_summary::from_network($this->network());
        $this->assertSame(4, $summary->get_students());
        $this->assertSame(1, $summary->get_connections());
        // One pair out of 5 * 4 / 2 = 10, the Tutor included, as on the report page.
        $this->assertSame(10.0, $summary->get_density());
        $this->assertSame(8, $summary->get_week());
        $this->assertFalse($summary->has_activity());
        $this->assertSame(['connections' => 0, 'activedays' => 1, 'window' => 2], $summary->get_thresholds());

        // Cy and Dee have no connections at week 3; by week 4 Cy has replied to the Tutor.
        $this->assertSame([13, 14], array_column($summary->get_flagged(), 'id'));
        $this->assertSame(2, $summary->get_flagged_count());
        $this->assertSame(50.0, $summary->get_flagged_share());

        $summary = course_summary::from_network($this->network(), 4);
        $this->assertSame(9, $summary->get_week());
        $this->assertSame([14], array_column($summary->get_flagged(), 'id'));
        $this->assertSame(25.0, $summary->get_flagged_share());

        // Weeks outside the window are clamped to it.
        $this->assertSame(6, course_summary::from_network($this->network(), 0)->get_week());
        $this->assertSame(9, course_summary::from_network($this->network(), 99)->get_week());
    }

    /**
     * Each flagged student says why: too few connections, too few active days, or both.
     */
    public function test_flagged_reasons(): void {
        $this->resetAfterTest();
        $summary = course_summary::from_network($this->network([11 => [0, 0, 0, 0], 12 => [3, 3, 3, 3], 13 => [0, 0, 1, 1]]));
        $this->assertTrue($summary->has_activity());
        $this->assertSame([
            ['id' => 11, 'name' => 'Ada', 'groupname' => 'Tutorial A', 'degree' => 1, 'recent' => 0,
                'fewconnections' => false, 'fewactivedays' => true],
            ['id' => 13, 'name' => 'Cy', 'groupname' => get_string('nogroup', 'report_forumsna'), 'degree' => 0, 'recent' => 1,
                'fewconnections' => true, 'fewactivedays' => true],
            ['id' => 14, 'name' => 'Dee', 'groupname' => get_string('nogroup', 'report_forumsna'), 'degree' => 0,
                'recent' => 0, 'fewconnections' => true, 'fewactivedays' => true],
        ], $summary->get_flagged());
    }

    /**
     * Data provider for {@see test_flagged_share}.
     *
     * @return array
     */
    public static function share_provider(): array {
        return [
            'nobody' => [0, 0, 0.0],
            'a third rounds down' => [3, 1, 33.3],
            'two thirds round up' => [3, 2, 66.7],
            'below 10 keeps its decimal' => [12, 1, 8.3],
            'a half rounds up' => [16, 1, 6.3],
            'an exact half stays' => [8, 1, 12.5],
            'everyone' => [5, 5, 100.0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('share_provider')]
    /**
     * The share flagged is a percentage rounded half up to one decimal place.
     *
     * @dataProvider share_provider
     * @param int $students Number of students.
     * @param int $silent How many of them never reply.
     * @param float $expected The share flagged.
     */
    public function test_flagged_share(int $students, int $silent, float $expected): void {
        $this->resetAfterTest();
        $list = [];
        $replies = [];
        for ($i = 1; $i <= $students; $i++) {
            $list[] = ['id' => $i, 'name' => "S$i", 'group' => -1];
            if ($i > $silent) {
                $replies[] = ['fromid' => $i, 'toid' => 100, 'created' => self::START];
            }
        }
        $network = network_builder::build(
            $list,
            [100],
            'Tutor',
            $replies,
            null,
            [],
            new week_range(self::START, 1, 0, 1),
            new thresholds(0, 0, 1)
        );
        $this->assertSame($expected, course_summary::from_network($network)->get_flagged_share());
    }
}
