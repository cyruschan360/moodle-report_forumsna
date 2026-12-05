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

namespace report_forumsna\output;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use report_forumsna\local\category_report;
use report_forumsna\local\percent;

/**
 * The Forum SNA overview of a course category: a table of courses, and the students flagged in several.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class category_overview implements named_templatable, renderable {
    /** @var category_report The overview's data. */
    private category_report $report;

    /** @var string Plain-text name of the category. */
    private string $categoryname;

    /** @var string Download form for the courses table (HTML), or empty. */
    private string $coursesdownload;

    /** @var string Download form for the students table (HTML), or empty. */
    private string $studentsdownload;

    /**
     * Constructor.
     *
     * @param category_report $report The overview's data.
     * @param string $categoryname Plain-text name of the category.
     * @param string $coursesdownload Download form for the courses table (HTML), or empty.
     * @param string $studentsdownload Download form for the students table (HTML), or empty.
     */
    public function __construct(
        category_report $report,
        string $categoryname,
        string $coursesdownload = '',
        string $studentsdownload = ''
    ) {
        $this->report = $report;
        $this->categoryname = $categoryname;
        $this->coursesdownload = $coursesdownload;
        $this->studentsdownload = $studentsdownload;
    }

    /**
     * Returns the template name.
     *
     * @param renderer_base $renderer The renderer.
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'report_forumsna/category';
    }

    /**
     * Exports the data for the template.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $courses = [];
        foreach ($this->report->get_rows() as $row) {
            $summary = $row['summary'];
            $courses[] = [
                'name' => $row['name'],
                'url' => $row['url']->out(false),
                'hasfigures' => $summary !== null,
                'week' => $summary ? get_string('weekn', 'report_forumsna', $summary->get_week()) : '',
                'students' => $summary ? $summary->get_students() : 0,
                'connections' => $summary ? $summary->get_connections() : 0,
                'density' => $summary ? percent::format($summary->get_density()) : '',
                'flagged' => $summary ? $summary->get_flagged_count() : 0,
                'share' => $summary ? percent::format($summary->get_flagged_share()) : '',
                'note' => category_report::status_note($row['status']),
            ];
        }

        $students = [];
        foreach ($this->report->get_flagged_students() as $student) {
            $students[] = [
                'name' => $student['name'],
                'count' => count($student['courses']),
                'courses' => array_map(static function (array $course): array {
                    return ['name' => $course['name'], 'url' => $course['url']->out(false)];
                }, $student['courses']),
            ];
        }

        return [
            'uniqid' => \html_writer::random_id('rfn'),
            'caption' => get_string('categorycaption', 'report_forumsna', $this->categoryname),
            'courses' => $courses,
            'hascourses' => !empty($courses),
            'students' => $students,
            'hasstudents' => !empty($students),
            'coursesdownload' => $this->coursesdownload,
            'studentsdownload' => $this->studentsdownload,
        ];
    }
}
