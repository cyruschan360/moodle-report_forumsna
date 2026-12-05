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
 * The Forum SNA overview of a course category, for programme leaders.
 *
 * Lists the courses in the category and its subcategories that the viewer can see the report of,
 * each at its own current week, and the students flagged in several of them. Every course's
 * network is built for the viewer, with the same permissions and cache as the course report.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class category_report {
    /** @var string Show courses in progress only. */
    public const SHOW_CURRENT = 'current';

    /** @var string Show every course. */
    public const SHOW_ALL = 'all';

    /** @var string The course has figures. */
    public const STATUS_OK = 'ok';

    /** @var string The viewer only sees some groups of this course, so it has no course-wide figures. */
    public const STATUS_RESTRICTED = 'restricted';

    /** @var string The viewer can see no forums in the course. */
    public const STATUS_NOFORUMS = 'noforums';

    /** @var string The course has no active students. */
    public const STATUS_NOSTUDENTS = 'nostudents';

    /** @var \core_course_category The category. */
    private \core_course_category $category;

    /** @var int The viewing user. */
    private int $viewerid;

    /** @var string Which courses to show: {@see self::SHOW_CURRENT} or {@see self::SHOW_ALL}. */
    private string $show;

    /** @var \stdClass[]|null Courses to report on, loaded when first needed. */
    private ?array $courses = null;

    /** @var array[]|null Course rows, built when first needed. */
    private ?array $rows = null;

    /**
     * Constructor.
     *
     * @param \core_course_category $category The category.
     * @param int $viewerid The viewing user; must be the current user, whose course list the category returns.
     * @param string $show {@see self::SHOW_CURRENT} or {@see self::SHOW_ALL}.
     */
    public function __construct(\core_course_category $category, int $viewerid, string $show = self::SHOW_CURRENT) {
        $this->category = $category;
        $this->viewerid = $viewerid;
        $this->show = $show === self::SHOW_ALL ? self::SHOW_ALL : self::SHOW_CURRENT;
    }

    /**
     * Returns which courses are shown.
     *
     * @return string {@see self::SHOW_CURRENT} or {@see self::SHOW_ALL}.
     */
    public function get_show(): string {
        return $this->show;
    }

    /**
     * Returns whether a course is in progress: started, and with no end date or one still to come.
     *
     * @param \stdClass $course The course.
     * @param int $now The time.
     * @return bool
     */
    public static function in_progress(\stdClass $course, int $now): bool {
        return (int) $course->startdate <= $now && (empty($course->enddate) || (int) $course->enddate > $now);
    }

    /**
     * Returns the courses to report on: those in the category and its subcategories that the
     * viewer can see and holds report/forumsna:view in, in the category's order.
     *
     * @return \stdClass[] Course records, keyed by id.
     */
    public function get_courses(): array {
        global $DB;
        if ($this->courses !== null) {
            return $this->courses;
        }
        $ids = $this->category->get_courses(['recursive' => true, 'idonly' => true]);
        $records = $ids ? $DB->get_records_list('course', 'id', $ids) : [];
        $now = \core\di::get(\core\clock::class)->time();

        $this->courses = [];
        foreach ($ids as $id) {
            if (!isset($records[$id])) {
                continue;
            }
            $course = $records[$id];
            if ($this->show === self::SHOW_CURRENT && !self::in_progress($course, $now)) {
                continue;
            }
            if (!has_capability('report/forumsna:view', context_course::instance($course->id), $this->viewerid)) {
                continue;
            }
            $this->courses[(int) $course->id] = $course;
        }
        return $this->courses;
    }

    /**
     * Returns one row per course, with its figures when the viewer may see them.
     *
     * @return array[] [{course, context, name, url, status, summary}]: the course record and context, its name as
     *                 plain text, the URL of its report, one of the STATUS_ constants, and a {@see course_summary}
     *                 when the status is {@see self::STATUS_OK}, otherwise null.
     */
    public function get_rows(): array {
        if ($this->rows !== null) {
            return $this->rows;
        }
        \core_php_time_limit::raise();
        $this->rows = [];
        foreach ($this->get_courses() as $course) {
            $context = context_course::instance($course->id);
            $row = [
                'course' => $course,
                'context' => $context,
                'name' => course_data::plain_text($course->fullname, $context),
                'url' => new \core\url('/report/forumsna/index.php', ['id' => $course->id]),
                'status' => self::STATUS_OK,
                'summary' => null,
            ];
            if (viewer_groups::for_user($course, $context, $this->viewerid) !== [0]) {
                $row['status'] = self::STATUS_RESTRICTED;
            } else {
                $report = new report($course, $context, $this->viewerid, 0, 0);
                if (!$report->get_forum_options()) {
                    $row['status'] = self::STATUS_NOFORUMS;
                } else {
                    $summary = course_summary::from_network($report->get_network());
                    if ($summary->get_students() === 0) {
                        $row['status'] = self::STATUS_NOSTUDENTS;
                    } else {
                        $row['summary'] = $summary;
                    }
                }
            }
            $this->rows[] = $row;
        }
        return $this->rows;
    }

    /**
     * Returns the students flagged in at least a number of the courses.
     *
     * @param int $mincourses The least number of courses.
     * @return array[] [{id, name, courses: [{id, name, url}]}], most courses first, then by name.
     */
    public function get_flagged_students(int $mincourses = 2): array {
        $students = [];
        foreach ($this->get_rows() as $row) {
            if (!$row['summary']) {
                continue;
            }
            foreach ($row['summary']->get_flagged() as $flagged) {
                $id = $flagged['id'];
                $students[$id] = $students[$id] ?? ['id' => $id, 'name' => $flagged['name'], 'courses' => []];
                $students[$id]['courses'][] = [
                    'id' => (int) $row['course']->id,
                    'name' => $row['name'],
                    'url' => $row['url'],
                ];
            }
        }
        $students = array_filter($students, static function (array $student) use ($mincourses): bool {
            return count($student['courses']) >= $mincourses;
        });
        usort($students, static function (array $a, array $b): int {
            return count($b['courses']) <=> count($a['courses'])
                ?: \core_text::strtolower($a['name']) <=> \core_text::strtolower($b['name'])
                ?: $a['id'] <=> $b['id'];
        });
        return $students;
    }

    /**
     * Returns the note shown for a course without figures.
     *
     * @param string $status One of the STATUS_ constants.
     * @return string Empty for {@see self::STATUS_OK}.
     */
    public static function status_note(string $status): string {
        return $status === self::STATUS_OK ? '' : get_string('categorystatus' . $status, 'report_forumsna');
    }

    /**
     * Returns the columns of the courses download, with their headings.
     *
     * @return string[] Column key => heading, in order.
     */
    public static function course_columns(): array {
        return [
            'course' => get_string('course'),
            'week' => get_string('categoryweek', 'report_forumsna'),
            'students' => get_string('categorystudents', 'report_forumsna'),
            'connections' => get_string('categoryconnections', 'report_forumsna'),
            'density' => get_string('categorydensitypercent', 'report_forumsna'),
            'flagged' => get_string('categoryflagged', 'report_forumsna'),
            'share' => get_string('categorysharepercent', 'report_forumsna'),
            'note' => get_string('categorynote', 'report_forumsna'),
        ];
    }

    /**
     * Returns the records of the courses download: plain values, keyed and ordered like {@see self::course_columns()}.
     *
     * @return array[]
     */
    public function course_records(): array {
        $records = [];
        foreach ($this->get_rows() as $row) {
            $summary = $row['summary'];
            $records[] = [
                'course' => $row['name'],
                'week' => $summary ? $summary->get_week() : '',
                'students' => $summary ? $summary->get_students() : '',
                'connections' => $summary ? $summary->get_connections() : '',
                'density' => $summary ? $summary->get_density() : '',
                'flagged' => $summary ? $summary->get_flagged_count() : '',
                'share' => $summary ? $summary->get_flagged_share() : '',
                'note' => self::status_note($row['status']),
            ];
        }
        return $records;
    }

    /**
     * Returns the columns of the flagged students download, with their headings.
     *
     * @return string[] Column key => heading, in order.
     */
    public static function student_columns(): array {
        return [
            'name' => get_string('student', 'report_forumsna'),
            'count' => get_string('categorynumcourses', 'report_forumsna'),
            'courses' => get_string('categorycoursesflagged', 'report_forumsna'),
        ];
    }

    /**
     * Returns the records of the flagged students download, keyed and ordered like {@see self::student_columns()}.
     *
     * @return array[]
     */
    public function student_records(): array {
        $separator = get_string('listsep', 'langconfig') . ' ';
        $records = [];
        foreach ($this->get_flagged_students() as $student) {
            $records[] = [
                'name' => $student['name'],
                'count' => count($student['courses']),
                'courses' => implode($separator, array_column($student['courses'], 'name')),
            ];
        }
        return $records;
    }

    /**
     * Returns the subcategories the viewer can see, to narrow an overview that is too large.
     *
     * @return \core_course_category[]
     */
    public function get_subcategories(): array {
        return $this->category->get_children();
    }
}
