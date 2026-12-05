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

namespace report_forumsna\event;

use core\context\course as context_course;
use core\context\module as context_module;
use core\context\system as context_system;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\event\report_viewed::class)]
/**
 * Tests for the report viewed event.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\event\report_viewed
 */
final class report_viewed_test extends \advanced_testcase {
    /**
     * Triggering the event records who viewed which course, group, forum and cohort.
     */
    public function test_event(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $context = context_course::instance($course->id);
        $forum = $gen->create_module('forum', ['course' => $course->id]);
        $group = $gen->create_group(['courseid' => $course->id]);
        $cohort = $gen->create_cohort();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $other = ['groupid' => (int) $group->id, 'forumid' => (int) $forum->cmid, 'cohortid' => (int) $cohort->id];

        $sink = $this->redirectEvents();
        report_viewed::create(['context' => $context, 'other' => $other])->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(report_viewed::class, $event);
        $this->assertEquals($context->id, $event->contextid);
        $this->assertEquals($course->id, $event->courseid);
        $this->assertEquals($teacher->id, $event->userid);
        $this->assertSame('r', $event->crud);
        $this->assertSame(\core\event\base::LEVEL_TEACHING, $event->edulevel);
        $this->assertSame($other, $event->other);
        $this->assertSame(get_string('eventreportviewed', 'report_forumsna'), report_viewed::get_name());
        $this->assertStringContainsString("'{$teacher->id}'", $event->get_description());
        $this->assertStringContainsString("'{$course->id}'", $event->get_description());
        $urlparams = ['id' => $course->id, 'forum' => $forum->cmid, 'cohort' => $cohort->id];
        $this->assertSame(
            (new \core\url('/report/forumsna/index.php', $urlparams))->out(false),
            $event->get_url()->out(false)
        );
        $this->assertEventContextNotUsed($event);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Group, forum and cohort 0 mean "all": they are valid, and leave the forum and cohort out of the URL.
     */
    public function test_event_all_groups_and_forums(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $event = report_viewed::create([
            'context' => context_course::instance($course->id),
            'other' => ['groupid' => 0, 'forumid' => 0, 'cohortid' => 0],
        ]);
        $this->assertSame(
            (new \core\url('/report/forumsna/index.php', ['id' => $course->id]))->out(false),
            $event->get_url()->out(false)
        );
    }

    /**
     * Data provider for {@see test_invalid_other}.
     *
     * @return array
     */
    public static function invalid_other_provider(): array {
        return [
            'no other data' => [null, "The 'groupid' value must be set in other."],
            'missing group' => [['forumid' => 0, 'cohortid' => 0], "The 'groupid' value must be set in other."],
            'missing forum' => [['groupid' => 0, 'cohortid' => 0], "The 'forumid' value must be set in other."],
            'missing cohort' => [['groupid' => 0, 'forumid' => 0], "The 'cohortid' value must be set in other."],
            'null group' => [['groupid' => null, 'forumid' => 0, 'cohortid' => 0], "The 'groupid' value must be set in other."],
            'null cohort' => [['groupid' => 0, 'forumid' => 0, 'cohortid' => null], "The 'cohortid' value must be set in other."],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_other_provider')]
    /**
     * The event refuses to be created without the group, the forum and the cohort.
     *
     * @dataProvider invalid_other_provider
     * @param array|null $other The event's other data.
     * @param string $message The expected error.
     */
    public function test_invalid_other(?array $other, string $message): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage($message);
        report_viewed::create(['context' => context_course::instance($course->id), 'other' => $other]);
    }

    /**
     * The event belongs to a course: other context levels are refused.
     */
    public function test_invalid_context(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);
        $other = ['groupid' => 0, 'forumid' => 0, 'cohortid' => 0];

        foreach ([context_system::instance(), context_module::instance($forum->cmid)] as $context) {
            try {
                report_viewed::create(['context' => $context, 'other' => $other]);
                $this->fail('An event in context level ' . $context->contextlevel . ' should be refused.');
            } catch (\coding_exception $e) {
                $this->assertStringContainsString('Context level must be CONTEXT_COURSE.', $e->getMessage());
            }
        }
    }

    /**
     * The group and forum ids are mapped when logs are backed up and restored. Cohorts belong to the site, so they are not.
     */
    public function test_get_other_mapping(): void {
        $this->assertSame([
            'groupid' => ['db' => 'groups', 'restore' => 'group'],
            'forumid' => ['db' => 'course_modules', 'restore' => 'course_module'],
            'cohortid' => ['db' => 'cohort', 'restore' => \core\event\base::NOT_MAPPED],
        ], report_viewed::get_other_mapping());
    }
}
