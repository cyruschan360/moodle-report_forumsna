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

namespace report_forumsna\task;

use report_forumsna\local\subscriptions;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\task\send_summaries::class)]
/**
 * Tests for the weekly summaries.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\task\send_summaries
 */
final class send_summaries_test extends \advanced_testcase {
    /** @var int Course start date. */
    private const START = 1735689600;

    /**
     * Creates a course in its third week, in separate groups: Ada (group A) and Bea (group B) reply to the
     * teacher, Cy (group A) and Dee (group B) say nothing. The teacher can see every group; the assistant
     * is in group A only.
     *
     * @param array $options Course settings.
     * @return \stdClass
     */
    private function create_fixture(array $options = []): \stdClass {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::START + 2 * WEEKSECS + DAYSECS);
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
        set_config('connectionthreshold', 0, 'report_forumsna');
        $gen = $this->getDataGenerator();
        $forumgen = $gen->get_plugin_generator('mod_forum');

        $f = new \stdClass();
        $f->course = $gen->create_course($options + [
            'fullname' => 'Cell biology',
            'startdate' => self::START,
            'enddate' => self::START + 10 * WEEKSECS,
            'groupmode' => SEPARATEGROUPS,
            'groupmodeforce' => 1,
        ]);
        $f->teacher = $gen->create_and_enrol($f->course, 'editingteacher', ['firstname' => 'Tia', 'lastname' => 'Teacher']);
        $f->assistant = $gen->create_and_enrol($f->course, 'teacher', ['firstname' => 'Tom', 'lastname' => 'Assistant']);
        $f->ada = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Ada', 'lastname' => 'Adams']);
        $f->bea = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Bea', 'lastname' => 'Brown']);
        $f->cy = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Cy', 'lastname' => 'Clark']);
        $f->dee = $gen->create_and_enrol($f->course, 'student', ['firstname' => 'Dee', 'lastname' => 'Dunn']);
        $f->groupa = $gen->create_group(['courseid' => $f->course->id, 'name' => 'Group A']);
        $f->groupb = $gen->create_group(['courseid' => $f->course->id, 'name' => 'Group B']);
        foreach ([$f->ada, $f->cy, $f->assistant] as $user) {
            $gen->create_group_member(['groupid' => $f->groupa->id, 'userid' => $user->id]);
        }
        foreach ([$f->bea, $f->dee] as $user) {
            $gen->create_group_member(['groupid' => $f->groupb->id, 'userid' => $user->id]);
        }

        $forum = $gen->create_module('forum', ['course' => $f->course->id]);
        $f->discussion = $forumgen->create_discussion(['course' => $f->course->id, 'forum' => $forum->id,
            'userid' => $f->teacher->id, 'timemodified' => self::START]);
        foreach ([$f->ada, $f->bea] as $user) {
            $forumgen->create_post(['discussion' => $f->discussion->id, 'parent' => $f->discussion->firstpost,
                'userid' => $user->id, 'created' => self::START + DAYSECS]);
        }
        return $f;
    }

    /**
     * Runs the task and returns the messages it sent.
     *
     * @return \stdClass[]
     */
    private function run_task(): array {
        $sink = $this->redirectMessages();
        ob_start();
        (new send_summaries())->execute();
        ob_end_clean();
        $messages = $sink->get_messages();
        $sink->close();
        return $messages;
    }

    /**
     * A subscriber gets the students flagged in the course, with the reasons and a link to the report.
     */
    public function test_summary(): void {
        $f = $this->create_fixture();
        subscriptions::subscribe($f->teacher->id, $f->course->id);

        $messages = $this->run_task();
        $this->assertCount(1, $messages);
        $message = reset($messages);
        $this->assertEquals($f->teacher->id, $message->useridto);
        $this->assertSame('report_forumsna', $message->component);
        $this->assertSame('flaggedsummary', $message->eventtype);
        $this->assertSame(
            get_string('summarysubject', 'report_forumsna', (object) ['course' => 'Cell biology', 'count' => 2]),
            $message->subject
        );
        $url = (new \core\url('/report/forumsna/index.php', ['id' => $f->course->id]))->out(false);
        $this->assertSame($url, $message->contexturl);
        $this->assertSame('Cell biology', $message->contexturlname);

        $intro = get_string('summaryintro', 'report_forumsna', (object) [
            'course' => 'Cell biology',
            'week' => get_string('weekn', 'report_forumsna', 3),
        ]);
        $cy = get_string('summarystudent', 'report_forumsna', (object) [
            'name' => fullname($f->cy),
            'group' => 'Group A',
            'reasons' => get_string('summaryconnections', 'report_forumsna', 0),
        ]);
        foreach ([$message->fullmessage, $message->fullmessagehtml] as $body) {
            $this->assertStringContainsString($intro, $body);
            $this->assertStringContainsString(fullname($f->dee), $body);
            $this->assertStringNotContainsString(fullname($f->ada), $body);
            $this->assertStringNotContainsString(fullname($f->bea), $body);
            $this->assertStringContainsString(get_string('summaryrulenoactivity', 'report_forumsna', 0), $body);
        }
        $this->assertStringContainsString('- ' . $cy, $message->fullmessage);
        $this->assertStringContainsString('<li>' . s($cy) . '</li>', $message->fullmessagehtml);
        $this->assertStringContainsString('href="' . s($url) . '"', $message->fullmessagehtml);
        $this->assertStringNotContainsString(get_string('summarygroups', 'report_forumsna', 'Group A'), $message->fullmessage);
    }

    /**
     * Someone who sees only their own groups gets the students of those groups, and is told so.
     */
    public function test_own_groups_only(): void {
        $f = $this->create_fixture();
        subscriptions::subscribe($f->assistant->id, $f->course->id);

        $messages = $this->run_task();
        $this->assertCount(1, $messages);
        $message = reset($messages);
        $this->assertEquals($f->assistant->id, $message->useridto);
        $this->assertStringContainsString(fullname($f->cy), $message->fullmessage);
        $this->assertStringNotContainsString(fullname($f->dee), $message->fullmessage);
        $this->assertStringContainsString(get_string('summarygroups', 'report_forumsna', 'Group A'), $message->fullmessage);
        $this->assertSame(
            get_string('summarysubject', 'report_forumsna', (object) ['course' => 'Cell biology', 'count' => 1]),
            $message->subject
        );
    }

    /**
     * Each subscriber gets their own summary, and nobody else gets one.
     */
    public function test_only_subscribers(): void {
        $f = $this->create_fixture();
        $this->assertSame([], $this->run_task());

        subscriptions::subscribe($f->teacher->id, $f->course->id);
        subscriptions::subscribe($f->assistant->id, $f->course->id);
        $recipients = array_map('intval', array_column($this->run_task(), 'useridto'));
        sort($recipients);
        $expected = [(int) $f->teacher->id, (int) $f->assistant->id];
        sort($expected);
        $this->assertSame($expected, $recipients);
    }

    /**
     * No summary goes out when no one is flagged.
     */
    public function test_nobody_flagged(): void {
        $f = $this->create_fixture();
        subscriptions::subscribe($f->teacher->id, $f->course->id);
        $forumgen = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        foreach ([$f->cy, $f->dee] as $user) {
            $forumgen->create_post(['discussion' => $f->discussion->id, 'parent' => $f->discussion->firstpost,
                'userid' => $user->id, 'created' => self::START + DAYSECS]);
        }
        $this->assertSame([], $this->run_task());
    }

    /**
     * Turning summaries off in the settings stops them all.
     */
    public function test_turned_off(): void {
        $f = $this->create_fixture();
        subscriptions::subscribe($f->teacher->id, $f->course->id);
        set_config('summaries', 0, 'report_forumsna');
        $this->assertSame([], $this->run_task());
    }

    /**
     * Data provider for {@see test_course_not_in_progress}.
     *
     * @return array
     */
    public static function dates_provider(): array {
        return [
            'not started' => [self::START + 5 * WEEKSECS, 0],
            'ended' => [self::START - 20 * WEEKSECS, self::START - 10 * WEEKSECS],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dates_provider')]
    /**
     * Courses that have not started, or have ended, send no summaries.
     *
     * @dataProvider dates_provider
     * @param int $start Start date.
     * @param int $end End date, 0 for none.
     */
    public function test_course_not_in_progress(int $start, int $end): void {
        $f = $this->create_fixture(['startdate' => $start, 'enddate' => $end]);
        subscriptions::subscribe($f->teacher->id, $f->course->id);
        $this->assertSame([], $this->run_task());
    }

    /**
     * People who can no longer see the report, or no longer use the site, get nothing, and the
     * subscription stays for when they come back.
     */
    public function test_lost_access(): void {
        global $DB;
        $f = $this->create_fixture();
        subscriptions::subscribe($f->teacher->id, $f->course->id);
        subscriptions::subscribe($f->assistant->id, $f->course->id);
        subscriptions::subscribe($f->ada->id, $f->course->id);

        // The assistant's enrolment is suspended, the teacher's account is suspended, and Ada is a student.
        $instance = $DB->get_record('enrol', ['courseid' => $f->course->id, 'enrol' => 'manual']);
        enrol_get_plugin('manual')->update_user_enrol($instance, $f->assistant->id, ENROL_USER_SUSPENDED);
        $DB->set_field('user', 'suspended', 1, ['id' => $f->teacher->id]);
        $this->assertSame([], $this->run_task());
        $this->assertTrue(subscriptions::is_subscribed($f->teacher->id, $f->course->id));

        $DB->set_field('user', 'suspended', 0, ['id' => $f->teacher->id]);
        $this->assertCount(1, $this->run_task());
    }

    /**
     * The task has a name, and its message provider is limited to people who can see the report.
     */
    public function test_definitions(): void {
        global $CFG;
        $this->assertSame(get_string('tasksendsummaries', 'report_forumsna'), (new send_summaries())->get_name());

        $messageproviders = [];
        require($CFG->dirroot . '/report/forumsna/db/messages.php');
        $this->assertSame('report/forumsna:view', $messageproviders['flaggedsummary']['capability']);
        $this->assertTrue(get_string_manager()->string_exists('messageprovider:flaggedsummary', 'report_forumsna'));

        $tasks = [];
        require($CFG->dirroot . '/report/forumsna/db/tasks.php');
        $this->assertSame('\\' . send_summaries::class, $tasks[0]['classname']);
        $this->assertSame('1', $tasks[0]['dayofweek']);
    }
}
