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
use core\context\module as context_module;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\course_data::class)]
/**
 * Tests for the data access layer.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\local\course_data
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
        foreach (['teacher', 'ta', 'ada', 'bea', 'cy', 'suspended', 'outsider', 'norole', 'manager'] as $name) {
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
     * Hidden forums count only for viewers who can see hidden activities; a course without forums has none.
     */
    public function test_get_visible_forums_hidden(): void {
        global $DB;
        $f = $this->create_fixture();
        $hidden = $this->getDataGenerator()->create_module('forum', ['course' => $f->course->id, 'visible' => 0]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/course:viewhiddenactivities', CAP_PROHIBIT, $roleid, $f->context->id);
        accesslib_clear_all_caches_for_unit_testing();

        $forums = (new course_data($f->course, $f->context, (int) $f->teacher->id))->get_visible_forums();
        $this->assertArrayHasKey($hidden->cmid, $forums);

        $forums = (new course_data($f->course, $f->context, (int) $f->ta->id))->get_visible_forums();
        $this->assertArrayNotHasKey($hidden->cmid, $forums);
        $this->assertArrayHasKey($f->forum->cmid, $forums);

        $empty = $this->getDataGenerator()->create_course();
        $data = new course_data($empty, context_course::instance($empty->id), (int) get_admin()->id);
        $this->assertSame([], $data->get_visible_forums());
    }

    /**
     * No forums give an empty scope without running queries.
     */
    public function test_get_forum_scope_without_forums(): void {
        global $DB;
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->ta->id);
        $queries = $DB->perf_get_reads();
        $this->assertSame(
            ['open' => [], 'restricted' => [], 'private' => [], 'hidden' => [], 'qanda' => [], 'mygroups' => []],
            $data->get_forum_scope([])
        );
        $this->assertSame($queries, $DB->perf_get_reads());
    }

    /**
     * A group mode forced at course level applies to every forum, whatever its own setting.
     */
    public function test_get_forum_scope_forced_group_mode(): void {
        global $DB;
        $f = $this->create_fixture();
        $DB->update_record('course', (object) ['id' => $f->course->id, 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        rebuild_course_cache($f->course->id, true);
        $course = get_course($f->course->id);

        // A group B discussion in the forum that has no groups of its own.
        $forumgen = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        $discussion = $forumgen->create_discussion(['course' => $course->id, 'forum' => $f->forum->id,
            'userid' => $f->teacher->id, 'groupid' => $f->groupb->id]);
        $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
            'userid' => $f->outsider->id]);

        $all = [(int) $f->forum->id, (int) $f->separate->id];
        sort($all);
        $data = new course_data($course, $f->context, (int) $f->ta->id);
        $scope = $data->get_forum_scope($data->get_visible_forums());
        $this->assertSame([], $scope['open']);
        $this->assertSame($all, $scope['restricted']);
        $this->assertNotContains('outsider>teacher', $this->pairs($data->get_replies($scope), $f));

        // Staff who can access all groups still see everything.
        $data = new course_data($course, $f->context, (int) $f->teacher->id);
        $scope = $data->get_forum_scope($data->get_visible_forums());
        $this->assertSame($all, $scope['open']);
        $this->assertSame([], $scope['restricted']);
        $this->assertContains('outsider>teacher', $this->pairs($data->get_replies($scope), $f));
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
     * A restricted viewer who belongs to no group sees only the discussions for all participants.
     */
    public function test_get_replies_viewer_in_no_group(): void {
        $f = $this->create_fixture();
        $loner = $this->getDataGenerator()->create_and_enrol($f->course, 'teacher');
        $data = new course_data($f->course, $f->context, (int) $loner->id);
        $scope = $data->get_forum_scope($data->get_visible_forums());
        $this->assertSame([(int) $f->separate->id], $scope['restricted']);
        $this->assertSame([], $scope['mygroups']);

        // Neither group A's nor group B's discussion in the separate-groups forum.
        $this->assertSame(
            ['ada>teacher', 'bea>ada', 'cy>ada', 'cy>teacher', 'outsider>ada', 'suspended>ada', 'teacher>bea'],
            $this->pairs($data->get_replies($scope), $f)
        );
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
     * A timed discussion is hidden from the moment its display period ends, and shown from the moment it starts.
     */
    public function test_get_replies_timed_boundaries(): void {
        global $DB;
        $f = $this->create_fixture();
        $now = \core\di::get(\core\clock::class)->time();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/forum:viewhiddentimedposts', CAP_PROHIBIT, $roleid, $f->context->id);
        accesslib_clear_all_caches_for_unit_testing();

        $forumgen = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        $timed = function (int $timestart, int $timeend, \stdClass $replier) use ($f, $forumgen): void {
            $discussion = $forumgen->create_discussion(['course' => $f->course->id, 'forum' => $f->forum->id,
                'userid' => $f->teacher->id, 'timestart' => $timestart, 'timeend' => $timeend]);
            $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
                'userid' => $replier->id, 'created' => self::START + DAYSECS]);
        };
        $timed(0, self::START + WEEKSECS, $f->norole); // Ended weeks ago.
        $timed(0, $now, $f->suspended);                // Ends now.
        $timed($now, 0, $f->outsider);                 // Starts now.
        $timed(0, $now + 1, $f->ta);                   // Ends in a second.

        $data = new course_data($f->course, $f->context, (int) $f->ta->id);
        $pairs = $this->pairs($data->get_replies($data->get_forum_scope($data->get_visible_forums())), $f);
        $this->assertNotContains('norole>teacher', $pairs);
        $this->assertNotContains('suspended>teacher', $pairs);
        $this->assertContains('outsider>teacher', $pairs);
        $this->assertContains('ta>teacher', $pairs);

        // Staff who may see hidden timed posts see them all.
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $pairs = $this->pairs($data->get_replies($data->get_forum_scope($data->get_visible_forums())), $f);
        foreach (['norole>teacher', 'suspended>teacher', 'outsider>teacher', 'ta>teacher'] as $pair) {
            $this->assertContains($pair, $pairs);
        }
    }

    /**
     * Permission to see hidden timed posts is checked forum by forum.
     */
    public function test_get_replies_timed_per_forum(): void {
        global $DB;
        $f = $this->create_fixture();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        $separatecontext = context_module::instance($f->separate->cmid);
        assign_capability('mod/forum:viewhiddentimedposts', CAP_PROHIBIT, $roleid, $separatecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // A discussion for all participants in the separate-groups forum, not displayed until after the course.
        $forumgen = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        $discussion = $forumgen->create_discussion(['course' => $f->course->id, 'forum' => $f->separate->id,
            'userid' => $f->teacher->id, 'groupid' => -1, 'timestart' => self::START + 5 * WEEKSECS]);
        $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
            'userid' => $f->outsider->id]);

        $data = new course_data($f->course, $f->context, (int) $f->ta->id);
        $scope = $data->get_forum_scope($data->get_visible_forums());
        $this->assertSame([(int) $f->forum->id], $scope['hidden']);
        $pairs = $this->pairs($data->get_replies($scope), $f);
        $this->assertContains('cy>ada', $pairs);              // Hidden discussion in the forum where it is allowed.
        $this->assertNotContains('outsider>teacher', $pairs); // Hidden discussion in the forum where it is not.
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
     * Only current enrolments count, and the student role may come from the category or sit beside a staff role.
     */
    public function test_get_students_enrolment_states(): void {
        global $DB;
        $f = $this->create_fixture();
        $gen = $this->getDataGenerator();
        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $teacherrole = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher']);

        $expired = $gen->create_and_enrol($f->course, 'student', null, 'manual', 1, self::START - DAYSECS);
        $notstarted = $gen->create_and_enrol($f->course, 'student', null, 'manual', time() + YEARSECS);
        $fromcategory = $gen->create_and_enrol($f->course, 'student');
        role_unassign($studentrole, $fromcategory->id, $f->context->id);
        role_assign($studentrole, $fromcategory->id, \core\context\coursecat::instance($f->course->category)->id);
        $dual = $gen->create_and_enrol($f->course, 'student');
        role_assign($teacherrole, $dual->id, $f->context->id);
        $notenrolled = $gen->create_user();
        role_assign($studentrole, $notenrolled->id, $f->context->id);

        // Enrolled with a student role through an enrolment method that is turned off in the course.
        $self = enrol_get_plugin('self');
        $instanceid = $self->add_instance($f->course, ['status' => ENROL_INSTANCE_DISABLED]);
        $this->assertNotEmpty($instanceid);
        $disabled = $gen->create_user();
        $self->enrol_user($DB->get_record('enrol', ['id' => $instanceid]), $disabled->id, $studentrole);

        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $ids = array_map('intval', array_keys($data->get_students(course_data::get_student_role_ids())));
        sort($ids);
        $expected = array_map('intval', [$f->ada->id, $f->bea->id, $f->cy->id, $fromcategory->id, $dual->id]);
        sort($expected);
        $this->assertSame($expected, $ids);
        foreach ([$expired, $notstarted, $notenrolled, $disabled] as $user) {
            $this->assertNotContains((int) $user->id, $ids);
        }
    }

    /**
     * A cohort keeps only its members, and combines with a group.
     */
    public function test_get_students_cohort(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $f = $this->create_fixture();
        $gen = $this->getDataGenerator();
        $cohort = $gen->create_cohort();
        foreach ([$f->ada, $f->cy, $f->outsider, $f->teacher] as $user) {
            cohort_add_member($cohort->id, $user->id);
        }
        $empty = $gen->create_cohort();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $roles = course_data::get_student_role_ids();
        $ids = fn(array $students): array => array_map('intval', array_keys($students));

        $students = $ids($data->get_students($roles, 0, (int) $cohort->id));
        $this->assertEqualsCanonicalizing([(int) $f->ada->id, (int) $f->cy->id], $students);
        $this->assertSame([(int) $f->ada->id], $ids($data->get_students($roles, (int) $f->groupb->id, (int) $cohort->id)));
        $this->assertSame([], $data->get_students($roles, 0, (int) $empty->id));
        $this->assertSame([], $data->get_students($roles, 0, 999999));
    }

    /**
     * Cohorts are listed as Moodle lists them in a course: visible ones from the site and the course's
     * categories, hidden ones only with moodle/cohort:view there, and only those with active members here.
     */
    public function test_get_cohorts(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $f = $this->create_fixture();
        $gen = $this->getDataGenerator();
        $system = \core\context\system::instance();
        $category = \core\context\coursecat::instance($f->course->category);
        $elsewhere = \core\context\coursecat::instance($gen->create_category()->id);

        $cohort = function (string $name, \core\context $context, bool $visible, array $members) use ($gen): int {
            $id = (int) $gen->create_cohort(['name' => $name, 'contextid' => $context->id, 'visible' => (int) $visible])->id;
            foreach ($members as $user) {
                cohort_add_member($id, $user->id);
            }
            return $id;
        };
        $year10 = $cohort('Year 10', $system, true, [$f->ada]);
        $year2 = $cohort('<b>Year 2</b>', $system, true, [$f->bea, $f->outsider]);
        $hiddensite = $cohort('Hidden site', $system, false, [$f->ada]);
        $faculty = $cohort('Faculty', $category, true, [$f->cy]);
        $hiddenfaculty = $cohort('Hidden faculty', $category, false, [$f->cy]);
        $cohort('Other faculty', $elsewhere, true, [$f->ada]);
        $cohort('Not enrolled', $system, true, [$f->outsider]);
        $cohort('Suspended only', $system, true, [$f->suspended]);
        $cohort('Nobody', $system, true, []);
        $staff = $cohort('Staff', $system, true, [$f->teacher]);

        // A teacher sees visible cohorts only, sorted by name in natural order, as plain text.
        $teacher = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $this->assertSame(
            [$faculty => 'Faculty', $staff => 'Staff', $year2 => 'Year 2', $year10 => 'Year 10'],
            $teacher->get_cohorts()
        );

        // A category manager also sees the category's hidden cohorts, but not the site's.
        $manager = new course_data($f->course, $f->context, (int) $f->manager->id);
        $this->assertSame([$faculty, $hiddenfaculty, $staff, $year2, $year10], array_keys($manager->get_cohorts()));

        // An administrator sees every cohort above the course.
        $admin = new course_data($f->course, $f->context, (int) get_admin()->id);
        $this->assertSame(
            [$faculty, $hiddenfaculty, $hiddensite, $staff, $year2, $year10],
            array_keys($admin->get_cohorts())
        );
    }

    /**
     * With no cohort that has members in the course, there is nothing to offer.
     */
    public function test_get_cohorts_none(): void {
        $f = $this->create_fixture();
        $this->getDataGenerator()->create_cohort(['name' => 'Empty']);
        $this->assertSame([], (new course_data($f->course, $f->context, (int) $f->teacher->id))->get_cohorts());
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
     * A course without groups has none; names sort naturally, lose their markup, and follow the default grouping.
     */
    public function test_get_groups_edge_cases(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $context = context_course::instance($course->id);
        $teacherid = (int) $gen->create_and_enrol($course, 'editingteacher')->id;

        $data = new course_data($course, $context, $teacherid);
        $this->assertSame([], $data->get_groups());

        $g10 = $gen->create_group(['courseid' => $course->id, 'name' => 'Group 10']);
        $g2 = $gen->create_group(['courseid' => $course->id, 'name' => 'Group 2']);
        $g1 = $gen->create_group(['courseid' => $course->id, 'name' => 'Group 1']);
        $lab = $gen->create_group(['courseid' => $course->id, 'name' => '<b>Lab</b> &amp; more']);
        $student = $gen->create_and_enrol($course, 'student');
        $gen->create_group_member(['groupid' => $g1->id, 'userid' => $student->id]);
        $gen->create_group_member(['groupid' => $lab->id, 'userid' => $student->id]);

        $groups = (new course_data($course, $context, $teacherid))->get_groups();
        $this->assertSame(['Group 1', 'Group 2', 'Group 10', 'Lab & more'], array_column($groups, 'name'));
        $this->assertSame([(int) $g1->id, (int) $g2->id, (int) $g10->id, (int) $lab->id], array_column($groups, 'id'));
        $this->assertSame([0, 1, 2, -1], array_column($groups, 'slot'));

        // With a default grouping, only its groups are used, and they get the colours.
        $grouping = $gen->create_grouping(['courseid' => $course->id]);
        $gen->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $g10->id]);
        $gen->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $lab->id]);
        $DB->set_field('course', 'defaultgroupingid', $grouping->id, ['id' => $course->id]);
        $data = new course_data(get_course($course->id), $context, $teacherid);
        $groups = $data->get_groups();
        $this->assertSame(['Group 10', 'Lab & more'], array_column($groups, 'name'));
        $this->assertSame([0, 1], array_column($groups, 'slot'));

        // Group 1 is outside the grouping, so the student's first group is Lab.
        $this->assertSame([(int) $student->id => 1], $data->get_first_group_index($groups));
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
     * Roles elsewhere do not count; without student roles every role does; long lists are split into chunks.
     */
    public function test_filter_tutors_edge_cases(): void {
        $f = $this->create_fixture();
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $roles = course_data::get_student_role_ids();

        $elsewhere = $this->getDataGenerator()->create_and_enrol($f->othercourse, 'editingteacher');
        $this->assertSame([], $data->filter_tutors([$elsewhere->id], $roles));

        $expected = [(int) $f->ada->id, (int) $f->teacher->id];
        sort($expected);
        $this->assertSame($expected, $data->filter_tutors([$f->ada->id, $f->teacher->id, $f->outsider->id], []));

        // More ids than fit in one query, as strings and with duplicates.
        $ids = array_merge(range(9000000, 9002500), [(string) $f->ta->id, $f->teacher->id, $f->teacher->id]);
        $expected = [(int) $f->teacher->id, (int) $f->ta->id];
        sort($expected);
        $this->assertSame($expected, $data->filter_tutors($ids, $roles));
    }

    /**
     * Enables the standard log and adds course-viewed entries to it.
     *
     * @param \stdClass $f The fixture.
     * @param array $rows Entries as [userid, timecreated, extra fields].
     */
    private function add_logs(\stdClass $f, array $rows): void {
        global $DB;
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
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
        if ($records) {
            $DB->insert_records('logstore_standard_log', $records);
        }
    }

    /**
     * Active days are distinct days with participating activity, ignoring "log in as", anonymous and other courses.
     */
    public function test_get_active_days(): void {
        $f = $this->create_fixture();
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
        $this->add_logs($f, $rows);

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
     * Weeks and the window are cut exactly at their boundaries, and an empty log is not a missing log.
     */
    public function test_get_active_days_boundaries(): void {
        $f = $this->create_fixture();
        $this->add_logs($f, []);
        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $range = week_range::for_course($f->course, self::START + 3 * WEEKSECS + DAYSECS);
        $this->assertSame([], $data->get_active_days($range));

        // Just before the course (not counted); the first and last seconds of week 1, on different days;
        // the first second of week 2; the last second of the course; just after the course (not counted).
        $this->add_logs($f, [
            [$f->cy->id, self::START - 1, []],
            [$f->cy->id, self::START, []],
            [$f->cy->id, self::START + WEEKSECS - 1, []],
            [$f->cy->id, self::START + WEEKSECS, []],
            [$f->cy->id, self::START + 4 * WEEKSECS - 1, []],
            [$f->cy->id, self::START + 4 * WEEKSECS, []],
        ]);
        $days = $data->get_active_days($range);
        ksort($days[$f->cy->id]);
        $this->assertSame([0 => 2, 1 => 1, 3 => 1], $days[$f->cy->id]);

        // A window that starts later (as when a long course is capped) leaves out what came before it.
        $days = $data->get_active_days(new week_range(self::START + WEEKSECS, 2, 1, 2));
        $this->assertSame([0 => 1], $days[$f->cy->id]);
    }

    /**
     * Visits split where a pause is longer than the gap, time adds up the pauses within visits,
     * and the same actions count as for active days.
     */
    public function test_get_visits(): void {
        $f = $this->create_fixture();
        $gap = 30 * MINSECS;
        $base = self::START + HOURSECS;
        $week = WEEKSECS;
        $this->add_logs($f, [
            // Ada, week 1: one visit of 10 + 30 minutes (a pause of exactly the gap stays in the visit),
            // then a pause of 30 minutes and a second, which starts a visit of a single action.
            [$f->ada->id, $base, []],
            [$f->ada->id, $base + 10 * MINSECS, []],
            [$f->ada->id, $base + 10 * MINSECS + $gap, []],
            [$f->ada->id, $base + 10 * MINSECS + 2 * $gap + 1, []],
            // Two actions in the same second: one visit, no time.
            [$f->ada->id, $base + 2 * DAYSECS, []],
            [$f->ada->id, $base + 2 * DAYSECS, []],
            // Not counted, as for active days.
            [$f->ada->id, $base + 3 * DAYSECS, ['realuserid' => $f->teacher->id]],
            [$f->ada->id, $base + 3 * DAYSECS, ['edulevel' => \core\event\base::LEVEL_TEACHING]],
            [$f->ada->id, $base + 3 * DAYSECS, ['anonymous' => 1]],
            [$f->ada->id, $base + 3 * DAYSECS, ['courseid' => $f->othercourse->id]],
            [$f->ada->id, self::START - MINSECS, []], // Before the course.
            [$f->ada->id, self::START + 4 * $week, []], // After the course.
            // Bea: a visit that runs over the end of week 1, ten minutes before it and five after.
            [$f->bea->id, self::START + $week - 10 * MINSECS, []],
            [$f->bea->id, self::START + $week + 5 * MINSECS, []],
        ]);

        $data = new course_data($f->course, $f->context, (int) $f->teacher->id);
        $range = week_range::for_course($f->course, self::START + 3 * WEEKSECS + DAYSECS);
        $visits = $data->get_visits($range, $gap);

        $this->assertSame([0 => 3], $visits[$f->ada->id]['visits']);
        $this->assertSame([0 => 40 * MINSECS], $visits[$f->ada->id]['seconds']);
        $this->assertSame([0 => $base + 2 * DAYSECS], $visits[$f->ada->id]['last']);

        // A visit counts in the week it starts; each pause in the week of the action that ends it.
        $this->assertSame([0 => 1, 1 => 0], $visits[$f->bea->id]['visits']);
        $this->assertSame([0 => 0, 1 => 15 * MINSECS], $visits[$f->bea->id]['seconds']);
        $this->assertSame(
            [0 => self::START + $week - 10 * MINSECS, 1 => self::START + $week + 5 * MINSECS],
            $visits[$f->bea->id]['last']
        );
        $this->assertArrayNotHasKey($f->teacher->id, $visits);

        // A longer gap joins Ada's visits in week 1.
        $visits = $data->get_visits($range, 2 * DAYSECS);
        $this->assertSame([0 => 1], $visits[$f->ada->id]['visits']);
        $this->assertSame([0 => 2 * DAYSECS], $visits[$f->ada->id]['seconds']);

        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
        $this->assertNull($data->get_visits($range, $gap));
    }

    /**
     * Names are formatted as plain text.
     */
    public function test_plain_text(): void {
        $this->resetAfterTest();
        $context = \core\context\system::instance();
        $this->assertSame('Ada & Bea', course_data::plain_text('<b>Ada &amp; Bea</b>', $context));
        $this->assertSame('5 < 6', course_data::plain_text('5 &lt; 6', $context));
        $this->assertSame('', course_data::plain_text('', $context));
        $this->assertSame('Zoë 李', course_data::plain_text('Zoë 李', $context));
        $this->assertSame("Ada\u{00A0}Bea", course_data::plain_text('Ada&nbsp;Bea', $context));
        $this->assertSame('alert(1)', course_data::plain_text('<script>alert(1)</script>', $context));
    }
}
