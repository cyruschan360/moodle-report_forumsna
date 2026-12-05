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

/**
 * Forum SNA overview of a course category, for programme leaders.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use report_forumsna\local\category_report;
use report_forumsna\output\category_overview;

$id = required_param('id', PARAM_INT);
$show = optional_param('show', category_report::SHOW_CURRENT, PARAM_ALPHA);
// The two tables have their own download forms, so each needs a parameter name of its own.
$coursesformat = optional_param('coursesformat', '', PARAM_ALPHA);
$studentsformat = optional_param('studentsformat', '', PARAM_ALPHA);

require_login();
$category = \core_course_category::get($id);
$context = \core\context\coursecat::instance($category->id);
require_capability('report/forumsna:viewcategory', $context);

$report = new category_report($category, (int) $USER->id, $show);
$show = $report->get_show();
$url = new \core\url('/report/forumsna/category.php', ['id' => $category->id, 'show' => $show]);
// Plain text for the template and file names, which escape it themselves; HTML for the page title and heading.
$categoryname = $category->get_formatted_name(['context' => $context, 'escape' => false]);
$categoryheading = $category->get_formatted_name(['context' => $context]);
$pluginname = get_string('pluginname', 'report_forumsna');

$PAGE->set_url($url);
$PAGE->set_category_by_id($category->id);
$PAGE->set_pagelayout('report');
$PAGE->set_title($categoryheading . ': ' . $pluginname);
$PAGE->set_heading($categoryheading);
navigation_node::override_active_url(new \core\url('/report/forumsna/category.php', ['id' => $category->id]));

$maxcourses = (int) get_config('report_forumsna', 'maxcourses') ?: 50;
$toolarge = count($report->get_courses()) > $maxcourses;

$dataformat = $coursesformat ?: $studentsformat;
if ($dataformat !== '' && !$toolarge) {
    if (!isset(\core_plugin_manager::instance()->get_enabled_plugins('dataformat')[$dataformat])) {
        throw new \moodle_exception('invalidparameter', 'debug');
    }
    \report_forumsna\event\category_report_viewed::create([
        'context' => $context,
        'other' => ['show' => $show, 'dataformat' => $dataformat],
    ])->trigger();

    $students = $coursesformat === '';
    $filename = clean_filename(get_string(
        $students ? 'categoryfilenamestudents' : 'categoryfilenamecourses',
        'report_forumsna',
        $categoryname
    ));
    \core\dataformat::download_data(
        $filename,
        $dataformat,
        $students ? category_report::student_columns() : category_report::course_columns(),
        new \ArrayIterator($students ? $report->student_records() : $report->course_records()),
        \report_forumsna\local\student_table::formatter($dataformat)
    );
    exit;
}

$select = new \core\output\single_select(
    new \core\url('/report/forumsna/category.php', ['id' => $category->id]),
    'show',
    [
        category_report::SHOW_CURRENT => get_string('categoryshowcurrent', 'report_forumsna'),
        category_report::SHOW_ALL => get_string('categoryshowall', 'report_forumsna'),
    ],
    $show,
    null,
    'rfn-show-select'
);
$select->set_label(get_string('categoryshow', 'report_forumsna'), ['class' => 'me-2']);
$select->class = 'singleselect d-inline-block me-3';

echo $OUTPUT->header();
// Moodle's report selector is for course reports: in a category it would show the heading only.
echo $OUTPUT->heading($pluginname, 2, 'mb-3');
echo \html_writer::div($OUTPUT->render($select), 'tertiary-navigation d-flex flex-wrap mb-3');

\report_forumsna\event\category_report_viewed::create([
    'context' => $context,
    'other' => ['show' => $show, 'dataformat' => ''],
])->trigger();

if ($toolarge) {
    echo $OUTPUT->notification(get_string('categorytoolarge', 'report_forumsna', (object) [
        'count' => count($report->get_courses()),
        'max' => $maxcourses,
    ]), \core\output\notification::NOTIFY_INFO);
    $links = [];
    foreach ($report->get_subcategories() as $child) {
        $childcontext = \core\context\coursecat::instance($child->id);
        if (has_capability('report/forumsna:viewcategory', $childcontext)) {
            $links[] = \html_writer::link(
                new \core\url('/report/forumsna/category.php', ['id' => $child->id, 'show' => $show]),
                $child->get_formatted_name(['context' => $childcontext])
            );
        }
    }
    if ($links) {
        echo \html_writer::alist($links);
    }
    echo $OUTPUT->footer();
    exit;
}

if (!$report->get_courses()) {
    $nocourses = $show === category_report::SHOW_CURRENT ? 'categorynocoursescurrent' : 'categorynocourses';
    echo $OUTPUT->notification(get_string($nocourses, 'report_forumsna'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$download = static function (string $name) use ($OUTPUT, $category, $show): string {
    return $OUTPUT->download_dataformat_selector(
        get_string('downloadas', 'table'),
        (new \core\url('/report/forumsna/category.php'))->out(false),
        $name,
        ['id' => $category->id, 'show' => $show]
    );
};
echo $OUTPUT->render(new category_overview($report, $categoryname, $download('coursesformat'), $download('studentsformat')));
echo $OUTPUT->footer();
