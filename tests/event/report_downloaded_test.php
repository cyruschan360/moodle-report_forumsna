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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\event\report_downloaded::class)]
/**
 * Tests for the report downloaded event.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\event\report_downloaded
 */
final class report_downloaded_test extends \advanced_testcase {
    /**
     * Triggering the event records who downloaded which selection, week and format.
     */
    public function test_event(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $context = context_course::instance($course->id);
        $forum = $gen->create_module('forum', ['course' => $course->id]);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $other = ['groupid' => 0, 'forumid' => (int) $forum->cmid, 'cohortid' => 0, 'week' => 6, 'dataformat' => 'csv'];

        $sink = $this->redirectEvents();
        report_downloaded::create(['context' => $context, 'other' => $other])->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(report_downloaded::class, $event);
        $this->assertEquals($context->id, $event->contextid);
        $this->assertEquals($teacher->id, $event->userid);
        $this->assertSame('r', $event->crud);
        $this->assertSame(\core\event\base::LEVEL_TEACHING, $event->edulevel);
        $this->assertSame($other, $event->other);
        $this->assertSame(get_string('eventreportdownloaded', 'report_forumsna'), report_downloaded::get_name());
        $this->assertStringContainsString("'{$teacher->id}'", $event->get_description());
        $this->assertStringContainsString('week 6', $event->get_description());
        $this->assertStringContainsString("'csv'", $event->get_description());
        $this->assertSame(
            (new \core\url('/report/forumsna/index.php', ['id' => $course->id, 'forum' => $forum->cmid]))->out(false),
            $event->get_url()->out(false)
        );
        $this->assertEventContextNotUsed($event);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Data provider for {@see test_invalid_other}.
     *
     * @return array
     */
    public static function invalid_other_provider(): array {
        $all = ['groupid' => 0, 'forumid' => 0, 'cohortid' => 0, 'week' => 1, 'dataformat' => 'csv'];
        $cases = ['no other data' => [null, 'groupid']];
        foreach (array_keys($all) as $key) {
            $cases["missing $key"] = [array_diff_key($all, [$key => true]), $key];
        }
        return $cases;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_other_provider')]
    /**
     * The event refuses to be created without the selection, the week and the format.
     *
     * @dataProvider invalid_other_provider
     * @param array|null $other The event's other data.
     * @param string $key The missing key.
     */
    public function test_invalid_other(?array $other, string $key): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage("The '$key' value must be set in other.");
        report_downloaded::create(['context' => context_course::instance($course->id), 'other' => $other]);
    }

    /**
     * The event belongs to a course.
     */
    public function test_invalid_context(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('Context level must be CONTEXT_COURSE.');
        report_downloaded::create([
            'context' => \core\context\system::instance(),
            'other' => ['groupid' => 0, 'forumid' => 0, 'cohortid' => 0, 'week' => 1, 'dataformat' => 'csv'],
        ]);
    }
}
