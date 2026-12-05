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

use core\context\course as context_course;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\viewer_groups::class)]
/**
 * Tests for the groups whose students a person may see.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\local\viewer_groups
 */
final class viewer_groups_test extends \advanced_testcase {
    /**
     * Without separate groups, everyone sees every student; with them, only those who can access all groups do.
     */
    public function test_for_user(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $context = context_course::instance($course->id);
        $g1 = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group(['courseid' => $course->id]); // A group nobody here is in.
        $g3 = $gen->create_group(['courseid' => $course->id]);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $ta = $gen->create_and_enrol($course, 'teacher');
        $loner = $gen->create_and_enrol($course, 'teacher');
        $gen->create_group_member(['groupid' => $g3->id, 'userid' => $ta->id]);
        $gen->create_group_member(['groupid' => $g1->id, 'userid' => $ta->id]);

        $this->assertSame([0], viewer_groups::for_user($course, $context, $teacher->id));
        $expected = [(int) $g1->id, (int) $g3->id];
        sort($expected);
        $this->assertSame($expected, viewer_groups::for_user($course, $context, $ta->id));
        $this->assertSame([], viewer_groups::for_user($course, $context, $loner->id));

        foreach ([VISIBLEGROUPS, NOGROUPS] as $mode) {
            $other = $gen->create_course(['groupmode' => $mode, 'groupmodeforce' => 1]);
            $this->assertSame([0], viewer_groups::for_user($other, context_course::instance($other->id), $loner->id));
        }
    }

    /**
     * Only groups in the course's default grouping count, as on the report page.
     */
    public function test_default_grouping(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $inside = $gen->create_group(['courseid' => $course->id]);
        $outside = $gen->create_group(['courseid' => $course->id]);
        $grouping = $gen->create_grouping(['courseid' => $course->id]);
        $gen->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $inside->id]);
        $DB->set_field('course', 'defaultgroupingid', $grouping->id, ['id' => $course->id]);
        $course = get_course($course->id);
        $ta = $gen->create_and_enrol($course, 'teacher');
        $gen->create_group_member(['groupid' => $inside->id, 'userid' => $ta->id]);
        $gen->create_group_member(['groupid' => $outside->id, 'userid' => $ta->id]);

        $this->assertSame([(int) $inside->id], viewer_groups::for_user($course, context_course::instance($course->id), $ta->id));
    }
}
