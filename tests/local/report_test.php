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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumnetwork\local\report::class)]
/**
 * Tests for the report and its cache.
 *
 * @package    report_forumnetwork
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumnetwork\local\report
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
    }

    /**
     * Later views come from the cache until the entry expires.
     */
    public function test_cache(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumnetwork');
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
     * A cache time of 0 rebuilds the network on every view.
     */
    public function test_cache_disabled(): void {
        $f = $this->create_fixture();
        set_config('cachettl', 0, 'report_forumnetwork');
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
        set_config('cachettl', 300, 'report_forumnetwork');
        (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        set_config('connectionthreshold', 5, 'report_forumnetwork');
        $network = (new report($f->course, $f->context, (int) $f->teacher->id, 0, 0))->get_network();
        $this->assertSame(5, $network['thresholds']['connections']);
    }

    /**
     * Viewers who see different data never share a cache entry.
     */
    public function test_cache_respects_permissions(): void {
        global $DB;
        $f = $this->create_fixture();
        set_config('cachettl', 300, 'report_forumnetwork');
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
