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

use core\context\course as context_course;
use core\context\module as context_module;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumnetwork\local\course_data::class)]
/**
 * Tests for the data access layer.
 *
 * @package    report_forumnetwork
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumnetwork\local\course_data
 */
final class course_data_test extends \advanced_testcase {
    /** @var int Course start date. */
    private const START = 1735689600;

    /**
     * Creates a four-week course with staff, students, groups, forums and posts.
     *
     * @return \stdClass
     */
    private function create_fixture(): \stdClass {
        global $DB;
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::START + 3 * WEEKSECS + DAYSECS);
        $gen = $this->getDataGenerator();
        $forumgen = $gen->get_plugin_generator('mod_forum');

        $f = new \stdClass();
        $f->course = $gen->create_course(['startdate' => self::START, 'enddate' => self::START + 4 * WEEKSECS]);
        $f->context = context_course::instance($f->course->id);
        $f->othercourse = $gen->create_course();

        $f->teacher = $gen->create_and_enrol($f->course, 'editingteacher');
        $f->ta = $gen->create_and_enrol($f->course, 'teacher');
        $f->ada = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $f->bea = $gen->create_and_enrol($f->course, 'student');
        $f->cy = $gen->create_and_enrol($f->course, 'student');
        $f->suspended = $gen->create_and_enrol($f->course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $f->norole = $gen->create_and_enrol($f->course, 'student');
        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student']);
        role_unassign($studentrole, $f->norole->id, $f->context->id);
        $f->outsider = $gen->create_user();
        $f->manager = $gen->create_user();
        $gen->role_assign('manager', $f->manager->id, \core\context\coursecat::instance($f->course->category)->id);

        $f->groupb = $gen->create_group(['courseid' => $f->course->id, 'name' => 'Tutorial B']);
        $f->groupa = $gen->create_group(['courseid' => $f->course->id, 'name' => 'Tutorial A']);
        $f->groupd = $gen->create_group(['courseid' => $f->course->id, 'name' => 'Tutorial D']);
        $f->groupc = $gen->create_group(['courseid' => $f->course->id, 'name' => 'Tutorial C']);
        $gen->create_group_member(['groupid' => $f->groupa->id, 'userid' => $f->ada->id]);
        $gen->create_group_member(['groupid' => $f->groupb->id, 'userid' => $f->ada->id]);
        $gen->create_group_member(['groupid' => $f->groupb->id, 'userid' => $f->bea->id]);
        $gen->create_group_member(['groupid' => $f->groupa->id, 'userid' => $f->ta->id]);

        $f->forum = $gen->create_module('forum', ['course' => $f->course->id, 'name' => 'Weekly']);
        $f->separate = $gen->create_module('forum', ['course' => $f->course->id, 'name' => 'Groups',
            'groupmode' => SEPARATEGROUPS]);
        $f->blocked = $gen->create_module('forum', ['course' => $f->course->id, 'name' => 'Blocked']);
        $f->elsewhere = $gen->create_module('forum', ['course' => $f->othercourse->id]);
        $blockedcontext = context_module::instance($f->blocked->cmid);
        foreach (['editingteacher', 'teacher'] as $shortname) {
            $roleid = $DB->get_field('role', 'id', ['shortname' => $shortname]);
            assign_capability('mod/forum:viewdiscussion', CAP_PROHIBIT, $roleid, $blockedcontext->id);
        }
        accesslib_clear_all_caches_for_unit_testing();

        $post = function (int $userid, int $parent, int $discussion, int $created, array $extra = []) use ($forumgen): int {
            return (int) $forumgen->create_post(['discussion' => $discussion, 'parent' => $parent, 'userid' => $userid,
                'created' => $created] + $extra)->id;
        };
        $discussion = function (\stdClass $forum, int $groupid = -1) use ($forumgen, $f): \stdClass {
            return $forumgen->create_discussion(['course' => $forum->course, 'forum' => $forum->id,
                'userid' => $f->teacher->id, 'groupid' => $groupid, 'timemodified' => self::START]);
        };

        // Main forum.
        $d1 = $discussion($f->forum);
        $p1 = $post($f->ada->id, $d1->firstpost, $d1->id, self::START + DAYSECS);
        $p2 = $post($f->bea->id, $p1, $d1->id, self::START + WEEKSECS + DAYSECS);
        $post($f->ada->id, $p1, $d1->id, self::START + 2 * DAYSECS);                                   // Self reply.
        $p4 = $post($f->cy->id, $p2, $d1->id, self::START + 2 * DAYSECS, ['deleted' => 1]);           // Deleted.
        $post($f->ada->id, $p4, $d1->id, self::START + 3 * DAYSECS);                                   // Reply to deleted.
        $post($f->teacher->id, $p2, $d1->id, self::START + 9 * DAYSECS, ['privatereplyto' => $f->bea->id]);
        $post($f->outsider->id, $p1, $d1->id, self::START + 10 * DAYSECS);
        $post($f->suspended->id, $p1, $d1->id, self::START + 11 * DAYSECS);

        // A timed discussion by Ada that is not displayed until after the course.
        $timed = $forumgen->create_discussion(['course' => $f->course->id, 'forum' => $f->forum->id,
            'userid' => $f->ada->id, 'timemodified' => self::START, 'timestart' => self::START + 5 * WEEKSECS]);
        $post($f->cy->id, $timed->firstpost, $timed->id, self::START + 4 * DAYSECS);

        // Separate groups forum: one discussion per group, one for everyone.
        $d2 = $discussion($f->separate, (int) $f->groupa->id);
        $post($f->ada->id, $d2->firstpost, $d2->id, self::START + 12 * DAYSECS);
        $d3 = $discussion($f->separate, (int) $f->groupb->id);
        $post($f->bea->id, $d3->firstpost, $d3->id, self::START + 13 * DAYSECS);
        $d4 = $discussion($f->separate);
        $post($f->cy->id, $d4->firstpost, $d4->id, self::START + 14 * DAYSECS);

        // Forums the viewer cannot read, or in another course.
        $d5 = $discussion($f->blocked);
        $post($f->ada->id, $d5->firstpost, $d5->id, self::START + DAYSECS);
        $d6 = $discussion($f->elsewhere);
        $post($f->ada->id, $d6->firstpost, $d6->id, self::START + DAYSECS);

        return $f;
    }

    /**
     * Returns replies as sorted "from>to" pairs.
     *
     * @param array $rows Rows from {@see course_data::get_replies()}.
     * @param \stdClass $f The fixture, for user names.
     * @return string[]
     */
    private function pairs(array $rows, \stdClass $f): array {
        $names = [];
        foreach (['teacher', 'ta', 'ada', 'bea', 'cy', 'suspended', 'outsider'] as $name) {
            $names[$f->$name->id] = $name;
        }
        $pairs = array_map(static fn(array $row): string => $names[$row[0]] . '>' . $names[$row[1]], $rows);
        sort($pairs);
        return $pairs;
    }

    /**
     * Only forums the viewer can read are included, in course order.
     */
    public function test_get_visible_forums(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $this->assertSame([(int) $f->forum->cmid, (int) $f->separate->cmid], array_keys($data->get_visible_forums()));
    }

    /**
     * Separate-groups forums are restricted to the viewer's groups unless they can access all groups.
     */
    public function test_get_forum_scope(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $scope = $data->get_forum_scope($data->get_visible_forums());
        $all = [(int) $f->forum->id, (int) $f->separate->id];
        sort($all);
        $this->assertSame(
            ['open' => $all, 'restricted' => [], 'private' => $all, 'hidden' => $all, 'qanda' => [], 'mygroups' => []],
            $scope
        );

        $data = new course_data($f->course, $f->context, (int) $f->ta->id);
        $scope = $data->get_forum_scope($data->get_visible_forums());
        $this->assertSame([(int) $f->forum->id], $scope['open']);
        $this->assertSame([(int) $f->separate->id], $scope['restricted']);
        $this->assertSame([(int) $f->groupa->id], $scope['mygroups']);
    }

    /**
     * Replies leave out opening posts, self-replies, deleted posts and forums the viewer cannot read.
     */
    public function test_get_replies(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $rows = $data->get_replies($data->get_forum_scope($data->get_visible_forums()));
        $this->assertSame([
            'ada>teacher',
            'ada>teacher',
            'bea>ada',
            'bea>teacher',
            'cy>ada',
            'cy>teacher',
            'outsider>ada',
            'suspended>ada',
            'teacher>bea',
        ], $this->pairs($rows, $f));
        $this->assertContains([(int) $f->bea->id, (int) $f->ada->id, self::START + WEEKSECS + DAYSECS], $rows);
    }

    /**
     * A viewer restricted to their groups does not see other groups' discussions.
     */
    public function test_get_replies_separate_groups(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->ta->id);
        $pairs = $this->pairs($data->get_replies($data->get_forum_scope($data->get_visible_forums())), $f);
        $this->assertNotContains('bea>teacher', $pairs);
        $this->assertContains('cy>teacher', $pairs);
        $this->assertCount(8, $pairs);
    }

    /**
     * Private replies need mod/forum:readprivatereplies, unless the viewer wrote or received them.
     */
    public function test_get_replies_private(): void {
        global $DB;
        $f = $this->create_fixture();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/forum:readprivatereplies', CAP_PROHIBIT, $roleid, $f->context->id);
        accesslib_clear_all_caches_for_unit_testing();

        $data = new course_data($f->course, $f->context, (int) $f->ta->id);
        $scope = $data->get_forum_scope($data->get_visible_forums());
        $this->assertSame([], $scope['private']);
        $this->assertNotContains('teacher>bea', $this->pairs($data->get_replies($scope), $f));

        // The recipient still sees it.
        $data = new course_data($f->course, $f->context, (int) $f->bea->id);
        $scope = $data->get_forum_scope($data->get_visible_forums());
        $this->assertSame([], $scope['private']);
        $this->assertContains('teacher>bea', $this->pairs($data->get_replies($scope), $f));
    }

    /**
     * Timed discussions outside their display period need mod/forum:viewhiddentimedposts, unless the viewer started them.
     */
    public function test_get_replies_timed(): void {
        global $DB;
        $f = $this->create_fixture();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/forum:viewhiddentimedposts', CAP_PROHIBIT, $roleid, $f->context->id);
        accesslib_clear_all_caches_for_unit_testing();

        $replies = function (int $viewerid) use ($f): array {
            $data = new course_data($f->course, $f->context, $viewerid);
            $scope = $data->get_forum_scope($data->get_visible_forums());
            return [$scope['hidden'], $this->pairs($data->get_replies($scope), $f)];
        };

        [$hidden, $pairs] = $replies((int) $f->ta->id);
        $this->assertSame([], $hidden);
        $this->assertNotContains('cy>ada', $pairs);

        // The author still sees it.
        $this->assertContains('cy>ada', $replies((int) $f->ada->id)[1]);

        // Everyone sees it once its display period starts.
        $this->mock_clock_with_frozen(self::START + 5 * WEEKSECS);
        $this->assertContains('cy>ada', $replies((int) $f->ta->id)[1]);
    }

    /**
     * In Q and A forums, a viewer without mod/forum:viewqandawithoutposting sees replies only after posting.
     */
    public function test_get_replies_qanda(): void {
        global $DB;
        $f = $this->create_fixture();
        $forumgen = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        $qanda = $this->getDataGenerator()->create_module('forum', ['course' => $f->course->id, 'type' => 'qanda']);
        $discussion = $forumgen->create_discussion(['course' => $f->course->id, 'forum' => $qanda->id,
            'userid' => $f->teacher->id]);
        $answer = $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
            'userid' => $f->ada->id]);
        $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $answer->id, 'userid' => $f->bea->id]);

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/forum:viewqandawithoutposting', CAP_PROHIBIT, $roleid, $f->context->id);
        accesslib_clear_all_caches_for_unit_testing();

        $replies = function (int $viewerid) use ($f, $qanda): array {
            $data = new course_data($f->course, $f->context, $viewerid);
            $forums = $data->get_visible_forums();
            $scope = $data->get_forum_scope([$qanda->cmid => $forums[$qanda->cmid]]);
            return [$scope['qanda'], $this->pairs($data->get_replies($scope), $f)];
        };

        // The editing teacher keeps the capability.
        $this->assertSame([[], ['ada>teacher', 'bea>ada']], $replies((int) $f->teacher->id));
        $this->assertSame([[(int) $qanda->id], []], $replies((int) $f->ta->id));

        // After posting, the replies are visible.
        $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost, 'userid' => $f->ta->id]);
        $this->assertSame([[(int) $qanda->id], ['ada>teacher', 'bea>ada', 'ta>teacher']], $replies((int) $f->ta->id));
    }

    /**
     * No readable forums means no replies.
     */
    public function test_get_replies_without_forums(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $empty = ['open' => [], 'restricted' => [], 'private' => [], 'hidden' => [], 'qanda' => [], 'mygroups' => []];
        $this->assertSame([], $data->get_replies($empty));
    }

    /**
     * Students are active enrolments with a graded role; staff, suspended and role-less users are left out.
     */
    public function test_get_students(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $roles = course_data::get_student_role_ids();
        $this->assertNotEmpty($roles);

        $expected = [(int) $f->ada->id, (int) $f->bea->id, (int) $f->cy->id];
        $students = $data->get_students($roles);
        $ids = array_map('intval', array_keys($students));
        sort($ids);
        $this->assertSame($expected, $ids);
        $this->assertSame('Ada', $students[$f->ada->id]->firstname);

        $this->assertSame([(int) $f->ada->id], array_map('intval', array_keys($data->get_students($roles, (int) $f->groupa->id))));
        $this->assertSame([], $data->get_students([]));
    }

    /**
     * Student roles come from the site's graded roles setting.
     */
    public function test_get_student_role_ids(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->gradebookroles = '5, 3,5,';
        $this->assertSame([3, 5], course_data::get_student_role_ids());
        $CFG->gradebookroles = '';
        $this->assertSame([], course_data::get_student_role_ids());
    }

    /**
     * Groups are sorted by name and the first three get a colour slot.
     */
    public function test_get_groups(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $groups = $data->get_groups();
        $this->assertSame(['Tutorial A', 'Tutorial B', 'Tutorial C', 'Tutorial D'], array_column($groups, 'name'));
        $this->assertSame([0, 1, 2, -1], array_column($groups, 'slot'));

        $first = $data->get_first_group_index($groups);
        $this->assertSame(0, $first[$f->ada->id]);
        $this->assertSame(1, $first[$f->bea->id]);
        $this->assertArrayNotHasKey($f->cy->id, $first);
        $this->assertSame([], $data->get_first_group_index([]));
    }

    /**
     * Staff are site admins and anyone with a non-student role in the course or above.
     */
    public function test_filter_tutors(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $admin = (int) get_admin()->id;
        $candidates = [$f->teacher->id, $f->ta->id, $f->suspended->id, $f->outsider->id, $f->norole->id,
            $f->manager->id, $admin, $f->ta->id];
        $expected = [$admin, (int) $f->teacher->id, (int) $f->ta->id, (int) $f->manager->id];
        sort($expected);
        $this->assertSame($expected, $data->filter_tutors($candidates, course_data::get_student_role_ids()));
        $this->assertSame([], $data->filter_tutors([], course_data::get_student_role_ids()));
    }

    /**
     * Active days are distinct days with participating activity, ignoring "log in as", anonymous and other courses.
     */
    public function test_get_active_days(): void {
        global $DB;
        $f = $this->create_fixture();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);

        $hour = HOURSECS;
        $week = WEEKSECS;
        $rows = [
            [$f->ada->id, self::START + $hour, []],
            [$f->ada->id, self::START + 5 * $hour, []], // Same day.
            [$f->ada->id, self::START + 2 * DAYSECS + $hour, []],
            [$f->ada->id, self::START + $week + $hour, ['realuserid' => $f->teacher->id]],
            [$f->ada->id, self::START + $week + 2 * $hour, ['edulevel' => \core\event\base::LEVEL_TEACHING]],
            [$f->ada->id, self::START + $week + 3 * $hour, ['anonymous' => 1]],
            [$f->ada->id, self::START + $week + 4 * $hour, ['courseid' => $f->othercourse->id]],
            [$f->ada->id, self::START - $hour, []], // Before the course.
            [$f->ada->id, self::START + 4 * $week + $hour, []], // After the course.
            [$f->ada->id, self::START + 2 * $week + DAYSECS + $hour, []],
            [$f->bea->id, self::START + 3 * $week + $hour, []],
        ];
        $records = [];
        foreach ($rows as [$userid, $time, $extra]) {
            $records[] = array_merge([
                'eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed',
                'target' => 'course', 'objecttable' => null, 'objectid' => null, 'crud' => 'r',
                'edulevel' => \core\event\base::LEVEL_PARTICIPATING, 'contextid' => $f->context->id,
                'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $f->course->id, 'userid' => $userid,
                'courseid' => $f->course->id, 'relateduserid' => null, 'anonymous' => 0, 'other' => 'N;',
                'timecreated' => $time, 'origin' => 'cli', 'ip' => '127.0.0.1', 'realuserid' => null,
            ], $extra);
        }
        $DB->insert_records('logstore_standard_log', $records);

        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $range = week_range::for_course($f->course, self::START + 3 * WEEKSECS + DAYSECS);
        $days = $data->get_active_days($range);
        $this->assertSame([0 => 2, 2 => 1], $days[$f->ada->id]);
        $this->assertSame([3 => 1], $days[$f->bea->id]);
        $this->assertArrayNotHasKey($f->teacher->id, $days);

        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
        $this->assertNull($data->get_active_days($range));
    }

    /**
     * Names are formatted as plain text.
     */
    public function test_plain_text(): void {
        $this->resetAfterTest();
        $context = \core\context\system::instance();
        $this->assertSame('Ada & Bea', course_data::plain_text('<b>Ada &amp; Bea</b>', $context));
        $this->assertSame('5 < 6', course_data::plain_text('5 &lt; 6', $context));
    }
}
