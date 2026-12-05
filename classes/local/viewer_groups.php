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

/**
 * Which of a course's students a user may see, by group.
 *
 * Follows the course report page: in a course set to separate groups, people without
 * "Access all groups" only see their own groups. Used where there is no group menu:
 * the category overview and the weekly summaries.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class viewer_groups {
    /**
     * Returns the groups a user may see the students of.
     *
     * @param \stdClass $course The course.
     * @param context_course $context The course context.
     * @param int $userid The user.
     * @return int[] [0] for all students; otherwise the ids of the user's own groups, in the course's
     *               default grouping, which is empty when they are in none.
     */
    public static function for_user(\stdClass $course, context_course $context, int $userid): array {
        if (
            groups_get_course_groupmode($course) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context, $userid)
        ) {
            return [0];
        }
        $groups = groups_get_all_groups((int) $course->id, $userid, (int) ($course->defaultgroupingid ?? 0), 'g.id');
        $ids = array_map('intval', array_keys($groups));
        sort($ids);
        return $ids;
    }
}
