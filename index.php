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
 * Forum SNA report for a course.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use report_forumsna\local\course_data;
use report_forumsna\local\report;
use report_forumsna\output\network_report;

$id = required_param('id', PARAM_INT);
$forumparam = optional_param('forum', 0, PARAM_INT);

$course = get_course($id);
if ($course->id == SITEID) {
    throw new \moodle_exception('invalidcourseid');
}
require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('report/forumsna:view', $context);

$baseurl = new \core\url('/report/forumsna/index.php', ['id' => $course->id]);
$url = new \core\url($baseurl, $forumparam ? ['forum' => $forumparam] : []);
$pluginname = get_string('pluginname', 'report_forumsna');

$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(format_string($course->shortname, true, ['context' => $context]) . ': ' . $pluginname);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$groupmenu = groups_print_course_menu($course, $url, true);
$groupid = (int) groups_get_course_group($course, true);

if (!\core\report_helper::has_valid_group($context)) {
    echo $OUTPUT->header();
    \core\report_helper::print_report_selector($pluginname, $groupmenu);
    echo $OUTPUT->notification(get_string('notingroup'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$report = new report($course, $context, (int) $USER->id, $groupid, $forumparam);
$forumoptions = $report->get_forum_options();
$forumcmid = $report->get_forum_cmid();

$forumselect = '';
if ($forumoptions) {
    $select = new \core\output\single_select(
        $baseurl,
        'forum',
        [0 => get_string('allforums', 'report_forumsna')] + $forumoptions,
        $forumcmid,
        null,
        'rfn-forum-select'
    );
    $select->set_label(get_string('forum', 'report_forumsna'), ['class' => 'me-2']);
    $select->class = 'singleselect d-inline-block me-3';
    $forumselect = $OUTPUT->render($select);
}

echo $OUTPUT->header();
\core\report_helper::print_report_selector($pluginname, $forumselect . $groupmenu);

\report_forumsna\event\report_viewed::create([
    'context' => $context,
    'other' => ['groupid' => $groupid, 'forumid' => $forumcmid],
])->trigger();

if (!$forumoptions) {
    echo $OUTPUT->notification(get_string('noforums', 'report_forumsna'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$network = $report->get_network();

foreach ($report->get_notices() as $notice) {
    $a = null;
    if ($notice === 'nostudentroles') {
        $a = (new \core\url('/admin/settings.php', ['section' => 'gradessettings']))->out(false);
    }
    echo $OUTPUT->notification(get_string($notice, 'report_forumsna', $a), \core\output\notification::NOTIFY_INFO);
}

$numstudents = count(array_filter($network['nodes'], static function (array $node): bool {
    return empty($node['tutor']);
}));
if ($numstudents === 0) {
    echo $OUTPUT->notification(get_string('nostudents', 'report_forumsna'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$maxnodes = (int) get_config('report_forumsna', 'maxnodes') ?: 300;
$graphenabled = count($network['nodes']) <= $maxnodes;
if (!$graphenabled) {
    echo $OUTPUT->notification(get_string('toomanynodes', 'report_forumsna', (object) [
        'count' => count($network['nodes']),
        'max' => $maxnodes,
    ]), \core\output\notification::NOTIFY_INFO);
}

$subtitle = get_string('subtitle', 'report_forumsna', (object) [
    'course' => course_data::plain_text($course->shortname, $context),
    'students' => get_string('studentcount', 'report_forumsna', $numstudents),
    'forum' => $forumcmid ? $forumoptions[$forumcmid] : get_string('allforums', 'report_forumsna'),
]);

$showcredit = (bool) get_config('report_forumsna', 'showcredit');
echo $OUTPUT->render(new network_report($network, $subtitle, $graphenabled, $showcredit));
echo $OUTPUT->footer();
