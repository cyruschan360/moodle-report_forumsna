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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\report::class)]
/**
 * Tests for the report and its cache.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\local\report
 */
final class report_test extends \advanced_testcase {
    /** @var int Course start date. */
    private const START = 1735689600;

    /** @var \frozen_clock The test clock. */
    private \frozen_clock $clock;

    /**
     * Creates a four-week course: Ada replies to the teacher, Bea replies to Ada.
     *
     * @return \stdClass
     */
    private function create_fixture(): \stdClass {
        $this->resetAfterTest();
        $this->clock = $this->mock_clock_with_frozen(self::START + 3 * WEEKSECS + DAYSECS);
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        get_log_manager(true);
        $gen = $this->getDataGenerator();
        $forumgen = $gen->get_plugin_generator('mod_forum');

        $f = new \stdClass();
        $f->course = $gen->create_course(['startdate' => self::START, 'enddate' => self::START + 4 * WEEKSECS]);
        $f->context = context_course::instance($f->course->id);
        $f->teacher = $gen->create_and_enrol($f->course, 'editingteacher', ['firstname' => 'Tia', 'lastname' => 'Teacher']);
        $f->ta = $gen->create_and_enrol($f->course, 'teacher', ['firstname' => 'Tom', 'lastname' => 'Assistant']);
        $f->ada = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Ada', 'lastname' => 'Adams']);
        $f->bea = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Bea', 'lastname' => 'Brown']);
        $f->cy = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Cy', 'lastname' => 'Clark']);
        $f->group = $gen->create_group(['courseid' => $f->course->id, 'name' => 'Tutorial A']);
        $gen->create_group_member(['groupid' => $f->group->id, 'userid' => $f->bea->id]);

        $f->forum = $gen->create_module('forum', ['course' => $f->course->id, 'name' => 'Weekly']);
        $f->other = $gen->create_module('forum', ['course' => $f->course->id, 'name' => 'Questions']);
        $f->discussion = $forumgen->create_discussion(['course' => $f->course->id, 'forum' => $f->forum->id,
            'userid' => $f->teacher->id, 'timemodified' => self::START]);
        $f->adapost = $forumgen->create_post(['discussion' => $f->discussion->id, 'parent' => $f->discussion->firstpost,
            'userid' => $f->ada->id, 'created' => self::START + DAYSECS]);
        $forumgen->create_post(['discussion' => $f->discussion->id, 'parent' => $f->adapost->id,
            'userid' => $f->bea->id, 'created' => self::START + WEEKSECS]);
        return $f;
    }

    /**
     * Adds a reply from Cy to Ada.
     *
     * @param \stdClass $f The fixture.
     * @return int The post id.
     */
    private function add_reply(\stdClass $f): int {
        return (int) $this->getDataGenerator()->get_plugin_generator('mod_forum')->create_post([
            'discussion' => $f->discussion->id, 'parent' => $f->adapost->id, 'userid' => $f->cy->id,
            'created' => self::START + 2 * WEEKSECS])->id;
    }

    /**
     * Returns the network's connections as sorted "name-name" strings.
     *
     * @param array $network The network.
     * @return string[]
     */
    private function edges(array $network): array {
        $names = array_column($network['nodes'], 'name');
        $edges = [];
        foreach (network_builder::compute_stats($network, $network['weeks']['count'])['edges'] as [$a, $b]) {
            $pair = [$names[$a], $names[$b]];
            sort($pair);
            $edges[] = implode('-', $pair);
        }
        sort($edges);
        return $edges;
    }

    /**
     * Builds the network from the course.
     */
    public function test_get_network(): void {
        $f = $this->create_fixture();
        $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, 0);
        $network = $report->get_network();

        // Students in groups come first, then the rest, each by name.
        $this->assertSame(['Tutor', 'Bea Brown', 'Ada Adams', 'Cy Clark'], array_column($network['nodes'], 'name'));
        $this->assertSame(1, $network['nodes'][0]['people']);
        $this->assertSame([0, -1, -1], array_column(array_slice($network['nodes'], 1), 'group'));
        $this->assertSame(['Ada Adams-Bea Brown', 'Ada Adams-Tutor'], $this->edges($network));
        $this->assertSame(4, $network['weeks']['count']);
        $this->assertSame(4, $network['weeks']['current']);
        $this->assertSame(['Tutorial A'], array_column($network['groups'], 'name'));
        $this->assertStringContainsString('/user/view.php', $network['nodes'][1]['profileurl']);
        $this->assertStringContainsString('/mod/forum/user.php', $network['nodes'][1]['postsurl']);
        $this->assertSame([], $report->get_notices());
        $this->assertTrue($network['activity']);
        $this->assertSame([0, 0, 0, 0], $network['nodes'][1]['active']);
        $this->assertSame(
            [(int) $f->forum->cmid => 'Weekly', (int) $f->other->cmid => 'Questions'],
            $report->get_forum_options()
        );
    }

    /**
     * A group shows only its members, plus the Tutor.
     */
    public function test_group_filter(): void {
        $f = $this->create_fixture();
        $report = new report($f->course, $f->context, (int) $f->teacher->id, (int) $f->group->id, 0);
        $network = $report->get_network();
        $this->assertSame(['Tutor', 'Bea Brown'], array_column($network['nodes'], 'name'));
        $this->assertSame([], $this->edges($network));
    }

    /**
     * A forum the viewer cannot pick is ignored; a valid one limits the replies.
     */
    public function test_forum_filter(): void {
        $f = $this->create_fixture();
        $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, 999999);
        $this->assertSame(0, $report->get_forum_cmid());

        $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, (int) $f->other->cmid);
        $this->assertSame((int) $f->other->cmid, $report->get_forum_cmid());
        $this->assertSame([], $this->edges($report->get_network()));

        // A real forum in another course, or a negative id, is ignored too.
        $othercourse = $this->getDataGenerator()->create_course();
        $elsewhere = $this->getDataGenerator()->create_module('forum', ['course' => $othercourse->id]);
        foreach ([(int) $elsewhere->cmid, -1] as $forumcmid) {
            $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, $forumcmid);
            $this->assertSame(0, $report->get_forum_cmid());
        }
    }

    /**
     * A cohort shows only its members, plus the Tutor, and combines with a group. Cohorts the
     * viewer cannot pick are ignored, and each cohort gets its own cache entry.
     */
    public function test_cohort_filter(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $f = $this->create_fixture();
        $gen = $this->getDataGenerator();
        $cohort = $gen->create_cohort(['name' => 'Year 2']);
        cohort_add_member($cohort->id, $f->ada->id);
        cohort_add_member($cohort->id, $f->cy->id);
        $hidden = $gen->create_cohort(['name' => 'Hidden', 'visible' => 0]);
        cohort_add_member($hidden->id, $f->bea->id);
        $empty = $gen->create_cohort(['name' => 'Nobody']);
        $teacherid = (int) $f->teacher->id;

        $all = new report($f->course, $f->context, $teacherid, 0, 0);
        $this->assertSame(0, $all->get_cohort_id());
        $this->assertSame([(int) $cohort->id => 'Year 2'], $all->get_cohort_options());
        $this->assertCount(4, $all->get_network()['nodes']);

        // Bea is not in the cohort, so her reply to Ada is left out.
        $report = new report($f->course, $f->context, $teacherid, 0, 0, (int) $cohort->id);
        $this->assertSame((int) $cohort->id, $report->get_cohort_id());
        $network = $report->get_network();
        $this->assertSame(['Tutor', 'Ada Adams', 'Cy Clark'], array_column($network['nodes'], 'name'));
        $this->assertSame(['Ada Adams-Tutor'], $this->edges($network));

        // Bea is the group's only member, and not in the cohort.
        $both = new report($f->course, $f->context, $teacherid, (int) $f->group->id, 0, (int) $cohort->id);
        $this->assertSame(['Tutor'], array_column($both->get_network()['nodes'], 'name'));

        foreach ([(int) $hidden->id, (int) $empty->id, 999999, -1] as $cohortid) {
            $ignored = new report($f->course, $f->context, $teacherid, 0, 0, $cohortid);
            $this->assertSame(0, $ignored->get_cohort_id());
            $this->assertCount(4, $ignored->get_network()['nodes']);
        }

        // An administrator may pick the hidden cohort.
        $admin = new report($f->course, $f->context, (int) get_admin()->id, 0, 0, (int) $hidden->id);
        $this->assertSame((int) $hidden->id, $admin->get_cohort_id());
        $this->assertSame(['Tutor', 'Bea Brown'], array_column($admin->get_network()['nodes'], 'name'));
    }

    /**
     * A group with no students gives a network without students, not an error.
     */
    public function test_empty_group(): void {
        $f = $this->create_fixture();
        $empty = $this->getDataGenerator()->create_group(['courseid' => $f->course->id, 'name' => 'Nobody here']);
        $network = (new report($f->course, $f->context, (int) $f->teacher->id, (int) $empty->id, 0))->get_network();
        $this->assertSame(['Tutor'], array_column($network['nodes'], 'name'));
        $this->assertSame([], $network['replies']);
    }

    /**
     * A course without forums still lists its students, all unconnected.
     */
    public function test_no_forums(): void {
        $f = $this->create_fixture();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['startdate' => self::START, 'enddate' => self::START + 4 * WEEKSECS]);
        $context = context_course::instance($course->id);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $gen->create_and_enrol($course, 'student', ['firstname' => 'Solo', 'lastname' => 'Student']);

        $report = new report($course, $context, (int) $teacher->id, 0, 0);
        $this->assertSame([], $report->get_forum_options());
        $network = $report->get_network();
        $this->assertSame(['Solo Student'], array_column($network['nodes'], 'name'));
        $stats = network_builder::compute_stats($network, 4);
        $this->assertSame(0, $stats['connections']);
        $this->assertSame(1, $stats['flagged']);
    }

    /**
     * Posters who are neither current students nor staff are left out; someone with both roles is a student.
     */
    public function test_posters_outside_the_network(): void {
        global $DB;
        $f = $this->create_fixture();
        $gen = $this->getDataGenerator();
        $forumgen = $gen->get_plugin_generator('mod_forum');
        $suename = ['firstname' => 'Sue', 'lastname' => 'Spended'];
        $suspended = $gen->create_and_enrol($f->course, 'student', $suename, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $outsider = $gen->create_user(['firstname' => 'Otto', 'lastname' => 'Outsider']);
        $dual = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Dana', 'lastname' => 'Dual']);
        role_assign($DB->get_field('role', 'id', ['shortname' => 'teacher']), $dual->id, $f->context->id);
        foreach ([$suspended, $outsider, $dual] as $user) {
            $forumgen->create_post(['discussion' => $f->discussion->id, 'parent' => $f->adapost->id,
                'userid' => $user->id, 'created' => self::START + DAYSECS]);
        }

        $network = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $names = array_column($network['nodes'], 'name');
        $this->assertNotContains('Sue Spended', $names);
        $this->assertNotContains('Otto Outsider', $names);
        $this->assertContains('Dana Dual', $names);
        $this->assertSame(1, $network['nodes'][0]['people']);
        $this->assertSame(['Ada Adams-Bea Brown', 'Ada Adams-Dana Dual', 'Ada Adams-Tutor'], $this->edges($network));
    }

    /**
     * In a course longer than the slider, replies from before its first week are counted in that week.
     */
    public function test_long_course(): void {
        $f = $this->create_fixture();
        $gen = $this->getDataGenerator();
        $now = $this->clock->time();
        $start = $now - 60 * WEEKSECS - DAYSECS;
        $course = $gen->create_course(['startdate' => $start, 'enddate' => 0]);
        $context = context_course::instance($course->id);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $ada = $gen->create_and_enrol($course, 'student', ['firstname' => 'Ada', 'lastname' => 'Adams']);
        $forumgen = $gen->get_plugin_generator('mod_forum');
        $forum = $gen->create_module('forum', ['course' => $course->id]);
        $discussion = $forumgen->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $teacher->id]);
        $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost, 'userid' => $ada->id,
            'created' => $start + 3 * WEEKSECS]);

        $network = (new report($course, $context, (int) $teacher->id, 0, 0))->get_network();
        $this->assertSame(52, $network['weeks']['count']);
        $this->assertSame(9, $network['weeks']['offset']);
        $this->assertSame(52, $network['weeks']['current']);
        $this->assertSame([[1, 0, 0, 1]], $network['replies']);
    }

    /**
     * Later views come from the cache until the entry expires.
     */
    public function test_cache(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        $first = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();

        $this->add_reply($f);
        $cached = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertSame($first, $cached);

        // Another selection has its own entry.
        $grouped = (new report($f->course, $f->context, (int) $f->teacher->id, (int) $f->group->id, 0))->get_network();
        $this->assertCount(2, $grouped['nodes']);

        $this->clock->bump(301);
        $fresh = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertContains('Ada Adams-Cy Clark', $this->edges($fresh));
    }

    /**
     * An entry is fresh for exactly the cache time: one second less is cached, the full time is rebuilt.
     */
    public function test_cache_expiry_boundary(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        $network = fn(): array => (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $network();
        $this->add_reply($f);

        $this->clock->bump(299);
        $this->assertNotContains('Ada Adams-Cy Clark', $this->edges($network()));
        $this->clock->bump(1);
        $this->assertContains('Ada Adams-Cy Clark', $this->edges($network()));
    }

    /**
     * Viewers with the same access share an entry; another forum or group is a different entry.
     */
    public function test_cache_shared_by_equal_viewers(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        $teacher2 = $this->getDataGenerator()->create_and_enrol($f->course, 'editingteacher');
        (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->add_reply($f);

        $shared = (new report($f->course, $f->context, (int) $teacher2->id, 0, 0))->get_network();
        $this->assertNotContains('Ada Adams-Cy Clark', $this->edges($shared));

        $forum = (new report($f->course, $f->context, (int) $teacher2->id, 0, (int) $f->forum->cmid))->get_network();
        $this->assertContains('Ada Adams-Cy Clark', $this->edges($forum));
    }

    /**
     * Notices are cached with the network they describe, so the two always agree.
     */
    public function test_cache_keeps_notices(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
        $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, 0);
        $this->assertFalse($report->get_network()['activity']);
        $this->assertSame(['nologstore'], $report->get_notices());

        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        get_log_manager(true);
        $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, 0);
        $this->assertFalse($report->get_network()['activity']);
        $this->assertSame(['nologstore'], $report->get_notices());

        $this->clock->bump(300);
        $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, 0);
        $this->assertTrue($report->get_network()['activity']);
        $this->assertSame([], $report->get_notices());
    }

    /**
     * The starting week follows the clock even when the rest of the network comes from the cache.
     */
    public function test_cache_current_week(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 3600, 'report_forumsna');
        $this->clock->set_to(self::START + 2 * WEEKSECS - MINSECS);
        $first = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertSame(2, $first['weeks']['current']);
        $this->add_reply($f);

        $this->clock->bump(2 * MINSECS);
        $second = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertSame(3, $second['weeks']['current']);
        $this->assertSame($first['replies'], $second['replies']);
    }

    /**
     * A cache time of 0 rebuilds the network on every view.
     */
    public function test_cache_disabled(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 0, 'report_forumsna');
        (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->add_reply($f);
        $network = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertContains('Ada Adams-Cy Clark', $this->edges($network));
    }

    /**
     * Settings changes apply at once, even to cached networks.
     */
    public function test_thresholds_not_cached(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        set_config('connectionthreshold', 5, 'report_forumsna');
        $network = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertSame(5, $network['thresholds']['connections']);
    }

    /**
     * Viewers who see different data never share a cache entry.
     */
    public function test_cache_respects_permissions(): void {
        global $DB;
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        $ta2 = $this->getDataGenerator()->create_and_enrol($f->course, 'teacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/forum:readprivatereplies', CAP_PROHIBIT, $roleid, $f->context->id);
        accesslib_clear_all_caches_for_unit_testing();

        // A private reply from the first assistant to Cy: only its author (and the teacher) can see it.
        $cypost = $this->add_reply($f);
        $this->getDataGenerator()->get_plugin_generator('mod_forum')->create_post(['discussion' => $f->discussion->id,
            'parent' => $cypost, 'userid' => $f->ta->id, 'privatereplyto' => $f->cy->id,
            'created' => self::START + 2 * WEEKSECS + DAYSECS]);

        $author = (new report($f->course, $f->context, (int) $f->ta->id, 0, 0))->get_network();
        $this->assertContains('Cy Clark-Tutor', $this->edges($author));

        $other = (new report($f->course, $f->context, (int) $ta2->id, 0, 0))->get_network();
        $this->assertNotContains('Cy Clark-Tutor', $this->edges($other));

        $teacher = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertContains('Cy Clark-Tutor', $this->edges($teacher));
    }

    /**
     * Adds course-viewed entries to the standard log.
     *
     * @param \stdClass $f The fixture.
     * @param array $rows Entries as [userid, timecreated].
     */
    private function add_logs(\stdClass $f, array $rows): void {
        global $DB;
        foreach ($rows as [$userid, $time]) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed',
                'target' => 'course', 'crud' => 'r', 'edulevel' => \core\event\base::LEVEL_PARTICIPATING,
                'contextid' => $f->context->id, 'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $f->course->id,
                'userid' => $userid, 'courseid' => $f->course->id, 'anonymous' => 0, 'other' => 'N;',
                'timecreated' => $time, 'origin' => 'cli', 'ip' => '127.0.0.1',
            ]);
        }
    }

    /**
     * The network carries each student's visits, time and last access, with the visit gap of the settings,
     * which is part of the cache key.
     */
    public function test_visits(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        // Ada: two actions ten minutes apart, on the second day.
        $this->add_logs($f, [[$f->ada->id, self::START + DAYSECS], [$f->ada->id, self::START + DAYSECS + 10 * MINSECS]]);

        $network = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertSame('Ada Adams', $network['nodes'][2]['name']);
        $this->assertSame(30 * MINSECS, $network['visitgap']);
        $this->assertTrue($network['showlastaccess']);
        $this->assertSame([1, 0, 0, 0], $network['nodes'][2]['visits']);
        $this->assertSame([10 * MINSECS, 0, 0, 0], $network['nodes'][2]['seconds']);
        $this->assertSame([self::START + DAYSECS + 10 * MINSECS, 0, 0, 0], $network['nodes'][2]['last']);
        $this->assertSame([0, 0, 0, 0], $network['nodes'][1]['visits']);

        // A shorter gap splits the visit in two, at once: it is not served from the cache.
        set_config('visitgap', 5 * MINSECS, 'report_forumsna');
        $network = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertSame(5 * MINSECS, $network['visitgap']);
        $this->assertSame([2, 0, 0, 0], $network['nodes'][2]['visits']);
        $this->assertSame([0, 0, 0, 0], $network['nodes'][2]['seconds']);
    }

    /**
     * Last access times follow the site's hidden user fields: when last access is hidden, only people
     * with moodle/course:viewhiddenuserfields get them, even from a shared cache entry.
     */
    public function test_last_access_hidden(): void {
        global $CFG, $DB;
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        $this->add_logs($f, [[$f->ada->id, self::START + DAYSECS]]);
        $CFG->hiddenuserfields = 'lastaccess';
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/course:viewhiddenuserfields', CAP_PROHIBIT, $roleid, $f->context->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertTrue(report::can_view_last_access($f->context, (int) $f->teacher->id));
        $this->assertFalse(report::can_view_last_access($f->context, (int) $f->ta->id));

        $teacher = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertTrue($teacher['showlastaccess']);
        $this->assertSame([self::START + DAYSECS, 0, 0, 0], $teacher['nodes'][2]['last']);

        $assistant = (new report($f->course, $f->context, (int) $f->ta->id, 0, 0))->get_network();
        $this->assertFalse($assistant['showlastaccess']);
        foreach ($assistant['nodes'] as $node) {
            $this->assertArrayNotHasKey('last', $node);
        }
        // Visits and time are not hidden user fields.
        $this->assertSame([1, 0, 0, 0], $assistant['nodes'][2]['visits']);

        $CFG->hiddenuserfields = 'city, lastaccess';
        $this->assertFalse(report::can_view_last_access($f->context, (int) $f->ta->id));
        $CFG->hiddenuserfields = 'city,firstaccess';
        $this->assertTrue(report::can_view_last_access($f->context, (int) $f->ta->id));
    }

    /**
     * Week labels are dates in each viewer's own time zone, even when the network comes from the cache.
     */
    public function test_labels_not_cached(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumsna');
        $format = get_string('strftimedateshort', 'langconfig');
        // The course starts at midnight UTC on 1 January 2025: still 31 December in Honolulu.
        $honolulu = $this->getDataGenerator()->create_and_enrol($f->course, 'editingteacher', ['timezone' => 'Pacific/Honolulu']);
        $perth = $this->getDataGenerator()->create_and_enrol($f->course, 'editingteacher', ['timezone' => 'Australia/Perth']);

        $this->setUser($honolulu);
        $first = (new report($f->course, $f->context, (int) $honolulu->id, 0, 0))->get_network();
        $this->assertSame(userdate(self::START, $format), $first['weeks']['labels'][0]);

        $this->setUser($perth);
        $second = (new report($f->course, $f->context, (int) $perth->id, 0, 0))->get_network();
        $this->assertSame(userdate(self::START, $format), $second['weeks']['labels'][0]);
        $this->assertNotSame($first['weeks']['labels'][0], $second['weeks']['labels'][0]);
        $this->assertSame($first['replies'], $second['replies']);
    }

    /**
     * Without graded roles there are no students, and the report says why.
     */
    public function test_no_student_roles(): void {
        global $CFG;
        $f = $this->create_fixture();
        $CFG->gradebookroles = '';
        $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, 0);
        $network = $report->get_network();
        $this->assertContains('nostudentroles', $report->get_notices());
        $this->assertSame([], array_filter($network['nodes'], static fn(array $node): bool => !$node['tutor']));
    }

    /**
     * Without an internal log store, the report says activity is not available.
     */
    public function test_no_log_store(): void {
        $f = $this->create_fixture();
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
        $report = new report($f->course, $f->context, (int) $f->teacher->id, 0, 0);
        $this->assertFalse($report->get_network()['activity']);
        $this->assertContains('nologstore', $report->get_notices());
    }
}
