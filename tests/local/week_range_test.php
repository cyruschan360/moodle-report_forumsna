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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumnetwork\local\week_range::class)]
/**
 * Tests for the week window.
 *
 * @package    report_forumnetwork
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumnetwork\local\week_range
 */
final class week_range_test extends \advanced_testcase {
    /** @var int A course start date. */
    private const START = 1735689600;

    /**
     * Data provider for {@see test_for_course}.
     *
     * @return array
     */
    public static function course_provider(): array {
        $start = self::START;
        $week = WEEKSECS;
        return [
            'semester under way' => [
                ['startdate' => $start, 'enddate' => $start + 12 * $week],
                $start + 4 * $week + 3600,
                [$start, 12, 0, 5],
            ],
            'semester over' => [
                ['startdate' => $start, 'enddate' => $start + 12 * $week],
                $start + 40 * $week,
                [$start, 12, 0, 12],
            ],
            'partial last week' => [
                ['startdate' => $start, 'enddate' => $start + 10 * $week + 3600],
                $start + 2 * $week,
                [$start, 11, 0, 3],
            ],
            'no end date' => [
                ['startdate' => $start, 'enddate' => 0],
                $start + 6 * $week + 3600,
                [$start, 7, 0, 7],
            ],
            'not started yet' => [
                ['startdate' => $start + 2 * $week, 'enddate' => 0],
                $start,
                [$start + 2 * $week, 1, 0, 1],
            ],
            'no start date' => [
                ['startdate' => 0, 'enddate' => 0, 'timecreated' => $start],
                $start + 3 * $week - 1,
                [$start, 3, 0, 3],
            ],
            'long course keeps the latest 52 weeks' => [
                ['startdate' => $start, 'enddate' => 0],
                $start + 60 * $week + 3600,
                [$start + 9 * $week, 52, 9, 52],
            ],
            'long course, earlier in the year' => [
                ['startdate' => $start, 'enddate' => $start + 80 * $week],
                $start + 20 * $week,
                [$start, 52, 0, 21],
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('course_provider')]
    /**
     * Builds the window from course dates.
     *
     * @dataProvider course_provider
     * @param array $course Course fields.
     * @param int $now Current time.
     * @param array $expected [window start, number of weeks, offset, current week].
     */
    public function test_for_course(array $course, int $now, array $expected): void {
        $range = week_range::for_course((object) $course, $now);
        $this->assertSame($expected, [
            $range->get_window_start(),
            $range->get_num_weeks(),
            $range->get_offset(),
            $range->get_current_week(),
        ]);
        $this->assertSame($range->get_window_start() + $range->get_num_weeks() * WEEKSECS, $range->get_window_end());
    }

    /**
     * Timestamps map to week indexes, clamped to the window.
     */
    public function test_week_index(): void {
        $range = new week_range(self::START, 4, 0, 1);
        $this->assertSame(0, $range->week_index(self::START - DAYSECS));
        $this->assertSame(0, $range->week_index(self::START));
        $this->assertSame(0, $range->week_index(self::START + WEEKSECS - 1));
        $this->assertSame(1, $range->week_index(self::START + WEEKSECS));
        $this->assertSame(3, $range->week_index(self::START + 4 * WEEKSECS - 1));
        $this->assertSame(3, $range->week_index(self::START + 30 * WEEKSECS));
    }

    /**
     * Each week gets a date label.
     */
    public function test_labels(): void {
        $this->resetAfterTest();
        $this->setTimezone('UTC');
        $range = new week_range(self::START, 3, 0, 1);
        $labels = $range->get_labels();
        $this->assertCount(3, $labels);
        $this->assertSame(userdate(self::START + WEEKSECS, get_string('strftimedateshort', 'langconfig')), $labels[1]);
    }

    /**
     * The constructor keeps values in range.
     */
    public function test_constructor_clamps(): void {
        $range = new week_range(self::START, 0, -3, 9);
        $this->assertSame(1, $range->get_num_weeks());
        $this->assertSame(0, $range->get_offset());
        $this->assertSame(1, $range->get_current_week());
    }
}
