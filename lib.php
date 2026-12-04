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
 * Callbacks for the forum interaction network report.
 *
 * @package    report_forumnetwork
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the report to the course reports navigation.
 *
 * Parameters are left untyped because navigation_node moved namespace in Moodle 5.1.
 *
 * @param navigation_node $navigation The course reports navigation node.
 * @param stdClass $course The course.
 * @param context $context The course context.
 */
function report_forumnetwork_extend_navigation_course($navigation, $course, $context) {
    if ($course->id == SITEID || !has_capability('report/forumnetwork:view', $context)) {
        return;
    }
    $url = new \core\url('/report/forumnetwork/index.php', ['id' => $course->id]);
    $navigation->add(
        get_string('pluginname', 'report_forumnetwork'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'report_forumnetwork',
        new \core\output\pix_icon('i/report', '')
    );
}

/**
 * Returns the page types this report adds, for block placement.
 *
 * @param string $pagetype Current page type.
 * @param stdClass|null $parentcontext Block's parent context.
 * @param stdClass|null $currentcontext Current context of the block.
 * @return array
 */
function report_forumnetwork_page_type_list($pagetype, $parentcontext, $currentcontext) {
    return [
        '*' => get_string('page-x', 'pagetype'),
        'report-*' => get_string('page-report-x', 'pagetype'),
        'report-forumnetwork-*' => get_string('page-report-forumnetwork-x', 'report_forumnetwork'),
        'report-forumnetwork-index' => get_string('page-report-forumnetwork-index', 'report_forumnetwork'),
    ];
}

/**
 * Tells the log manager which log stores this report can read activity from.
 *
 * @param object $instance A log store instance.
 * @return bool
 */
function report_forumnetwork_supports_logstore($instance) {
    return $instance instanceof \core\log\sql_internal_table_reader;
}
