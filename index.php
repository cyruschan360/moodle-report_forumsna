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
use report_forumsna\local\student_table;
use report_forumsna\local\subscriptions;
use report_forumsna\output\network_report;

$id = required_param('id', PARAM_INT);
$forumparam = optional_param('forum', 0, PARAM_INT);
$cohortparam = optional_param('cohort', 0, PARAM_INT);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);
$weekparam = optional_param('week', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
if ($course->id == SITEID) {
    throw new \moodle_exception('invalidcourseid');
}
require_login($course);
$context = \core\context\course::instance($course->id);
require_capability('report/forumsna:view', $context);

// A course set to "No groups" has no group restrictions, and Moodle shows no group menu there.
// Its groups still organise its students, so the report offers them in a menu of its own.
$owngroupmenu = groups_get_course_groupmode($course) == NOGROUPS;
$groupoptions = [];
if ($owngroupmenu) {
    $groupparam = optional_param('group', 0, PARAM_INT);
    foreach (groups_get_all_groups($course->id, 0, (int) $course->defaultgroupingid, 'g.id, g.name') as $group) {
        $groupoptions[(int) $group->id] = course_data::plain_text($group->name, $context);
    }
    \core_collator::asort($groupoptions, \core_collator::SORT_NATURAL);
    $groupid = isset($groupoptions[$groupparam]) ? $groupparam : 0;
} else {
    $groupid = (int) groups_get_course_group($course, true);
}

$baseurl = new \core\url('/report/forumsna/index.php', ['id' => $course->id]);
$url = new \core\url($baseurl, array_filter(['forum' => $forumparam, 'cohort' => $cohortparam, 'group' => $groupid]));
if (!$owngroupmenu) {
    // Moodle's group menu keeps the group in the session, not in the URL.
    $url->remove_params('group');
}
$pluginname = get_string('pluginname', 'report_forumsna');

$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(format_string($course->shortname, true, ['context' => $context]) . ': ' . $pluginname);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

// Weekly summaries: each person subscribes for themselves, course by course.
$summaries = (bool) get_config('report_forumsna', 'summaries');
if ($action === 'subscribe' || $action === 'unsubscribe') {
    require_sesskey();
    if (!$summaries) {
        throw new \moodle_exception('summariesdisabled', 'report_forumsna');
    }
    if ($action === 'subscribe') {
        subscriptions::subscribe((int) $USER->id, (int) $course->id);
        $message = get_string('subscribed', 'report_forumsna');
    } else {
        subscriptions::unsubscribe((int) $USER->id, (int) $course->id);
        $message = get_string('unsubscribed', 'report_forumsna');
    }
    redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

if (!\core\report_helper::has_valid_group($context)) {
    echo $OUTPUT->header();
    \core\report_helper::print_report_selector($pluginname, groups_print_course_menu($course, $url, true));
    echo $OUTPUT->notification(get_string('notingroup'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$report = new report($course, $context, (int) $USER->id, $groupid, $forumparam, $cohortparam);
$forumoptions = $report->get_forum_options();
$forumcmid = $report->get_forum_cmid();
$cohortoptions = $report->get_cohort_options();
$cohortid = $report->get_cohort_id();
$maxnodes = (int) get_config('report_forumsna', 'maxnodes') ?: 300;

// Each menu, and the download, keep the other selections.
$selection = array_filter(['forum' => $forumcmid, 'group' => $owngroupmenu ? $groupid : 0, 'cohort' => $cohortid]);

if ($dataformat !== '') {
    if (!isset(\core_plugin_manager::instance()->get_enabled_plugins('dataformat')[$dataformat])) {
        throw new \moodle_exception('invalidparameter', 'debug');
    }
    $network = $report->get_network();
    $week = student_table::window_week($network, $weekparam);
    $courseweek = (int) $network['weeks']['offset'] + $week;
    // Bridging scores take time to compute, so they come with networks small enough to draw, as on the page.
    $withbridging = count($network['nodes']) <= $maxnodes;

    \report_forumsna\event\report_downloaded::create([
        'context' => $context,
        'other' => [
            'groupid' => $groupid,
            'forumid' => $forumcmid,
            'cohortid' => $cohortid,
            'week' => $courseweek,
            'dataformat' => $dataformat,
        ],
    ])->trigger();

    \core\dataformat::download_data(
        student_table::filename(course_data::plain_text($course->shortname, $context), $courseweek),
        $dataformat,
        student_table::columns($network, $withbridging),
        new \ArrayIterator(student_table::records($network, $week, $withbridging)),
        student_table::formatter($dataformat)
    );
    exit;
}

$menu = static function (string $name, string $label, array $options, int $selected) use ($baseurl, $selection, $OUTPUT): string {
    $select = new \core\output\single_select(
        new \core\url($baseurl, array_diff_key($selection, [$name => true])),
        $name,
        $options,
        $selected,
        null,
        "rfn-{$name}-select"
    );
    $select->set_label($label, ['class' => 'me-2']);
    $select->class = 'singleselect d-inline-block me-3';
    return $OUTPUT->render($select);
};

$menus = '';
if ($forumoptions) {
    $alloption = [0 => get_string('allforums', 'report_forumsna')];
    $menus .= $menu('forum', get_string('forum', 'report_forumsna'), $alloption + $forumoptions, $forumcmid);
}
if (!$owngroupmenu) {
    $menus .= groups_print_course_menu($course, new \core\url($baseurl, $selection), true);
} else if ($groupoptions) {
    $alloption = [0 => get_string('allparticipants')];
    $menus .= $menu('group', get_string('group', 'report_forumsna'), $alloption + $groupoptions, $groupid);
}
if ($cohortoptions) {
    $alloption = [0 => get_string('allcohorts', 'report_forumsna')];
    $menus .= $menu('cohort', get_string('cohort', 'report_forumsna'), $alloption + $cohortoptions, $cohortid);
}
if ($summaries) {
    $subscribed = subscriptions::is_subscribed((int) $USER->id, (int) $course->id);
    $button = new \core\output\single_button(
        new \core\url($url, ['action' => $subscribed ? 'unsubscribe' : 'subscribe']),
        get_string($subscribed ? 'unsubscribe' : 'subscribe', 'report_forumsna'),
        'post'
    );
    $button->class = 'singlebutton d-inline-block rfn-subscribe';
    $button->tooltip = get_string('subscribe_help', 'report_forumsna');
    $menus .= $OUTPUT->render($button);
}

echo $OUTPUT->header();
\core\report_helper::print_report_selector($pluginname, $menus);

\report_forumsna\event\report_viewed::create([
    'context' => $context,
    'other' => ['groupid' => $groupid, 'forumid' => $forumcmid, 'cohortid' => $cohortid],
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

// The download is for the week on the slider: the JavaScript keeps the week field in step.
$downloadhtml = $OUTPUT->download_dataformat_selector(
    get_string('downloadas', 'table'),
    $baseurl->out_omit_querystring(),
    'dataformat',
    ['id' => $course->id] + $selection + ['week' => (int) $network['weeks']['offset'] + (int) $network['weeks']['current']]
);

$showcredit = (bool) get_config('report_forumsna', 'showcredit');
echo $OUTPUT->render(new network_report($network, $subtitle, $graphenabled, $showcredit, $downloadhtml));
echo $OUTPUT->footer();
