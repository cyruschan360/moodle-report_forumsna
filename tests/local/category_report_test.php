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
use core\context\coursecat as context_coursecat;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\category_report::class)]
/**
 * Tests for the category overview.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\local\category_report
 */
final class category_report_test extends \advanced_testcase {
    /** @var int Start of the courses in progress. */
    private const START = 1735689600;

    /**
     * Creates a course with a forum in which every student but the silent ones replies to the teacher.
     *
     * @param \stdClass $f The fixture, for its students and teacher.
     * @param int $categoryid The category.
     * @param \stdClass[] $students Students to enrol.
     * @param \stdClass[] $silent Those of them who never reply.
     * @param array $options Course settings.
     * @return \stdClass The course.
     */
    private function create_course(\stdClass $f, int $categoryid, array $students, array $silent, array $options = []): \stdClass {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course($options + [
            'category' => $categoryid,
            'startdate' => self::START,
            'enddate' => self::START + 10 * WEEKSECS,
        ]);
        $gen->enrol_user($f->teacher->id, $course->id, 'editingteacher');
        foreach ($students as $student) {
            $gen->enrol_user($student->id, $course->id, 'student');
        }
        $forum = $gen->create_module('forum', ['course' => $course->id]);
        $forumgen = $gen->get_plugin_generator('mod_forum');
        $discussion = $forumgen->create_discussion(['course' => $course->id, 'forum' => $forum->id,
            'userid' => $f->teacher->id, 'timemodified' => self::START]);
        foreach ($students as $student) {
            if (!in_array($student, $silent, true)) {
                $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
                    'userid' => $student->id, 'created' => self::START + DAYSECS]);
            }
        }
        return $course;
    }

    /**
     * Creates a category with a subcategory, and courses in both:
     *  - one: Ada and Bea reply, Cy is silent;
     *  - two, in the subcategory: Ada replies, Cy is silent;
     *  - ended: finished months ago, Cy replies, Bea is silent;
     *  - separate: in separate groups, Ada replies, Bea is silent;
     *  - noforums: no forum at all;
     *  - nostudents: a forum but no students.
     *
     * @return \stdClass
     */
    private function create_fixture(): \stdClass {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::START + 2 * WEEKSECS + DAYSECS);
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
        set_config('connectionthreshold', 0, 'report_forumsna');
        $gen = $this->getDataGenerator();

        $f = new \stdClass();
        $f->category = $gen->create_category(['name' => 'Biology']);
        $f->subcategory = $gen->create_category(['name' => 'Year 2', 'parent' => $f->category->id]);
        $f->teacher = $gen->create_user(['firstname' => 'Tia', 'lastname' => 'Teacher']);
        $f->ada = $gen->create_user(['firstname' => 'Ada', 'lastname' => 'Adams']);
        $f->bea = $gen->create_user(['firstname' => 'Bea', 'lastname' => 'Brown']);
        $f->cy = $gen->create_user(['firstname' => 'Cy', 'lastname' => 'Clark']);

        $f->one = $this->create_course($f, $f->category->id, [$f->ada, $f->bea, $f->cy], [$f->cy], ['fullname' => 'One']);
        $f->two = $this->create_course($f, $f->subcategory->id, [$f->ada, $f->cy], [$f->cy], ['fullname' => 'Two']);
        $f->ended = $this->create_course($f, $f->category->id, [$f->bea, $f->cy], [$f->bea], [
            'fullname' => 'Ended',
            'startdate' => self::START - 30 * WEEKSECS,
            'enddate' => self::START - 20 * WEEKSECS,
        ]);
        $f->separate = $this->create_course($f, $f->category->id, [$f->ada, $f->bea], [$f->bea], [
            'fullname' => 'Separate',
            'groupmode' => SEPARATEGROUPS,
            'groupmodeforce' => 1,
        ]);
        $f->noforums = $gen->create_course(['category' => $f->category->id, 'fullname' => 'No forums',
            'startdate' => self::START]);
        $gen->enrol_user($f->ada->id, $f->noforums->id, 'student');
        $f->nostudents = $this->create_course($f, $f->category->id, [], [], ['fullname' => 'No students']);

        $f->manager = $gen->create_user();
        $gen->role_assign('manager', $f->manager->id, context_coursecat::instance($f->category->id)->id);
        return $f;
    }

    /**
     * Returns the rows of an overview, keyed by course name.
     *
     * @param category_report $report The overview.
     * @return array[]
     */
    private function rows_by_name(category_report $report): array {
        return array_column($report->get_rows(), null, 'name');
    }

    /**
     * Courses in progress in the category and its subcategories have their figures.
     */
    public function test_rows(): void {
        $f = $this->create_fixture();
        $this->setUser($f->manager);
        $report = new category_report(\core_course_category::get($f->category->id), (int) $f->manager->id);
        $this->assertSame(category_report::SHOW_CURRENT, $report->get_show());

        $rows = $this->rows_by_name($report);
        $names = array_keys($rows);
        sort($names);
        $this->assertSame(['No forums', 'No students', 'One', 'Separate', 'Two'], $names);

        $one = $rows['One']['summary'];
        $this->assertSame(category_report::STATUS_OK, $rows['One']['status']);
        $this->assertSame(3, $one->get_students());
        $this->assertSame(2, $one->get_connections());
        $this->assertSame(3, $one->get_week());
        $this->assertSame(1, $one->get_flagged_count());
        $this->assertSame(
            (new \core\url('/report/forumsna/index.php', ['id' => $f->one->id]))->out(false),
            $rows['One']['url']->out(false)
        );

        // A manager can access all groups, so a course in separate groups has its figures too.
        $this->assertSame(category_report::STATUS_OK, $rows['Separate']['status']);
        $this->assertSame(1, $rows['Separate']['summary']->get_flagged_count());

        $this->assertSame(category_report::STATUS_NOFORUMS, $rows['No forums']['status']);
        $this->assertNull($rows['No forums']['summary']);
        $this->assertSame(category_report::STATUS_NOSTUDENTS, $rows['No students']['status']);
        $this->assertNull($rows['No students']['summary']);
        $this->assertSame(
            get_string('categorystatusnoforums', 'report_forumsna'),
            category_report::status_note(category_report::STATUS_NOFORUMS)
        );
        $this->assertSame('', category_report::status_note(category_report::STATUS_OK));
    }

    /**
     * Showing all courses adds those that have ended or not started.
     */
    public function test_show_all(): void {
        $f = $this->create_fixture();
        $this->setUser($f->manager);
        $category = \core_course_category::get($f->category->id);
        $report = new category_report($category, (int) $f->manager->id, category_report::SHOW_ALL);
        $this->assertSame(category_report::SHOW_ALL, $report->get_show());
        $this->assertArrayHasKey((int) $f->ended->id, $report->get_courses());
        $this->assertSame(category_report::STATUS_OK, $this->rows_by_name($report)['Ended']['status']);

        // Anything else means courses in progress.
        $report = new category_report($category, (int) $f->manager->id, 'nonsense');
        $this->assertSame(category_report::SHOW_CURRENT, $report->get_show());
        $this->assertArrayNotHasKey((int) $f->ended->id, $report->get_courses());
    }

    /**
     * Students flagged in two or more courses are listed with those courses, most courses first.
     */
    public function test_flagged_students(): void {
        $f = $this->create_fixture();
        $this->setUser($f->manager);
        $category = \core_course_category::get($f->category->id);

        $students = (new category_report($category, (int) $f->manager->id))->get_flagged_students();
        $this->assertCount(1, $students);
        $this->assertSame((int) $f->cy->id, $students[0]['id']);
        $this->assertSame(fullname($f->cy), $students[0]['name']);
        $courses = array_column($students[0]['courses'], 'name');
        sort($courses);
        $this->assertSame(['One', 'Two'], $courses);

        // With the ended course too, Bea is flagged there and in Separate: both are in two courses, by name.
        $report = new category_report($category, (int) $f->manager->id, category_report::SHOW_ALL);
        $this->assertSame([(int) $f->bea->id, (int) $f->cy->id], array_column($report->get_flagged_students(), 'id'));

        // Once is enough when asked: Ada is flagged nowhere, and Bea alone in Separate among the current courses.
        $report = new category_report($category, (int) $f->manager->id);
        $flagged = $report->get_flagged_students(1);
        $this->assertSame([(int) $f->cy->id, (int) $f->bea->id], array_column($flagged, 'id'));
        $this->assertSame(['Separate'], array_column($flagged[1]['courses'], 'name'));
    }

    /**
     * Someone who sees only their own groups of a course gets no course-wide figures for it.
     */
    public function test_restricted_to_groups(): void {
        global $DB;
        $f = $this->create_fixture();
        // A non-editing teacher across the category, who cannot access all groups.
        $leader = $this->getDataGenerator()->create_user();
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        $context = context_coursecat::instance($f->category->id);
        role_assign($roleid, $leader->id, $context->id);
        assign_capability('report/forumsna:viewcategory', CAP_ALLOW, $roleid, $context->id);
        $this->setUser($leader);

        $rows = $this->rows_by_name(new category_report(\core_course_category::get($f->category->id), (int) $leader->id));
        $this->assertSame(category_report::STATUS_RESTRICTED, $rows['Separate']['status']);
        $this->assertNull($rows['Separate']['summary']);
        $this->assertSame(category_report::STATUS_OK, $rows['One']['status']);
    }

    /**
     * Courses where the viewer may not see the report are left out.
     */
    public function test_course_without_capability(): void {
        global $DB;
        $f = $this->create_fixture();
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager']);
        assign_capability('report/forumsna:view', CAP_PROHIBIT, $roleid, context_course::instance($f->two->id)->id);
        $this->setUser($f->manager);

        $report = new category_report(\core_course_category::get($f->category->id), (int) $f->manager->id);
        $this->assertArrayNotHasKey((int) $f->two->id, $report->get_courses());
        $this->assertArrayHasKey((int) $f->one->id, $report->get_courses());
        // Cy is now flagged in one visible course only.
        $this->assertSame([], $report->get_flagged_students());
    }

    /**
     * The downloads hold plain values, with a note where a course has no figures.
     */
    public function test_records(): void {
        $f = $this->create_fixture();
        $this->setUser($f->manager);
        $report = new category_report(\core_course_category::get($f->category->id), (int) $f->manager->id);

        $records = array_column($report->course_records(), null, 'course');
        $this->assertSame(array_keys(category_report::course_columns()), array_keys($records['One']));
        $this->assertSame(['course' => 'One', 'week' => 3, 'students' => 3, 'connections' => 2, 'density' => 33.3,
            'flagged' => 1, 'share' => 33.3, 'note' => ''], $records['One']);
        $this->assertSame(get_string('categorystatusnoforums', 'report_forumsna'), $records['No forums']['note']);
        $this->assertSame('', $records['No forums']['students']);

        $records = $report->student_records();
        $this->assertSame(array_keys(category_report::student_columns()), array_keys($records[0]));
        $this->assertSame(fullname($f->cy), $records[0]['name']);
        $this->assertSame(2, $records[0]['count']);
        $this->assertMatchesRegularExpression('/^(One, Two|Two, One)$/', $records[0]['courses']);
    }

    /**
     * Data provider for {@see test_in_progress}.
     *
     * @return array
     */
    public static function in_progress_provider(): array {
        $now = self::START;
        return [
            'started, no end date' => [$now - 1, 0, true],
            'starts now' => [$now, 0, true],
            'not started' => [$now + 1, 0, false],
            'ends later' => [$now - 1, $now + 1, true],
            'ends now' => [$now - 1, $now, false],
            'ended' => [$now - 10, $now - 1, false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('in_progress_provider')]
    /**
     * A course is in progress once it has started and until its end date, if it has one.
     *
     * @dataProvider in_progress_provider
     * @param int $start Start date.
     * @param int $end End date, 0 for none.
     * @param bool $expected Whether it is in progress.
     */
    public function test_in_progress(int $start, int $end, bool $expected): void {
        $this->assertSame($expected, category_report::in_progress(
            (object) ['startdate' => $start, 'enddate' => $end],
            self::START
        ));
    }

    /**
     * The subcategories are offered when the overview is too large.
     */
    public function test_get_subcategories(): void {
        $f = $this->create_fixture();
        $this->setUser($f->manager);
        $report = new category_report(\core_course_category::get($f->category->id), (int) $f->manager->id);
        $this->assertSame([(int) $f->subcategory->id], array_map('intval', array_keys($report->get_subcategories())));
    }
}
