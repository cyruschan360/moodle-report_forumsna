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
 * English strings for the forum interaction network report.
 *
 * @package    report_forumnetwork
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activedaysrecent'] = 'Active days (last {$a} weeks)';
$string['activedaysto'] = 'Active days (to week {$a})';
$string['activedaystotal'] = 'Active days (total)';
$string['activitythreshold'] = 'Active-day threshold';
$string['activitythreshold_desc'] = 'Flag a student who was active in the course on this many days or fewer during the activity window. Set to 0 to flag only students with no activity in the window.';
$string['activitywindow'] = 'Activity window (weeks)';
$string['activitywindow_desc'] = 'Number of weeks, ending at the week selected on the slider, over which active days are counted.';
$string['allforums'] = 'All forums';
$string['cachedef_network'] = 'Computed forum interaction networks';
$string['cachettl'] = 'Reuse results for';
$string['cachettl_desc'] = 'How long a computed network is reused before the report reads the database again. Shorter is fresher; longer makes the page faster in large courses.';
$string['cachettlnone'] = 'Do not reuse';
$string['checkin'] = 'Check in';
$string['colourbygroup'] = 'Colour by tutorial group';
$string['connections'] = 'connections';
$string['connectionthreshold'] = 'Connection threshold';
$string['connectionthreshold_desc'] = 'Flag a student who has exchanged forum replies with this many people or fewer. The Tutor counts as one person.';
$string['credit'] = 'Forum interaction network by';
$string['creditguide'] = 'Methodology guide';
$string['density'] = 'network density';
$string['detailhint'] = 'Click a student to see their activity.';
$string['detailhintflag'] = 'Red nodes have few peer connections or few recent active days — the students a tutor may want to contact.';
$string['detailhintflagnoactivity'] = 'Red nodes have few peer connections — the students a tutor may want to contact.';
$string['eventreportviewed'] = 'Forum interaction network viewed';
$string['fitview'] = 'Fit to view';
$string['flagged'] = 'students flagged';
$string['forum'] = 'Forum';
$string['forumnetwork:view'] = 'View the forum interaction network report';
$string['graphhelp'] = 'Network diagram. Use the arrow keys to move between people, Enter to select, Escape to clear, and plus or minus to zoom. The table below the diagram has the same information.';
$string['graphlabel'] = 'Network of forum replies up to week {$a->week}; {$a->flagged} students flagged';
$string['group'] = 'Group';
$string['legend'] = 'Legend';
$string['legendother'] = 'Other or no group';
$string['livefocus'] = '{$a->name}, {$a->group}: {$a->degree} connections, {$a->recent} active days in the last {$a->window} weeks.';
$string['livefocusflagged'] = '{$a->name}, {$a->group}: {$a->degree} connections, {$a->recent} active days in the last {$a->window} weeks. Check in.';
$string['liveweek'] = 'Week {$a->week}: {$a->connections} connections, {$a->flagged} students flagged.';
$string['maxnodes'] = 'Largest network to draw';
$string['maxnodes_desc'] = 'Above this number of people the diagram is not drawn and the report shows the table only, so the page stays responsive.';
$string['noforums'] = 'There are no forums in this course that you can see.';
$string['nogroup'] = 'No group';
$string['nologstore'] = 'Activity data is not available because no internal log store (such as the standard log) is enabled. Students are flagged on connections only.';
$string['noscript'] = 'The interactive diagram needs JavaScript. The table below shows the same information.';
$string['nostudentroles'] = 'No roles are set as <a href="{$a}">graded roles</a>, so the report cannot tell who the students are.';
$string['nostudents'] = 'There are no active students to show.';
$string['page-report-forumnetwork-index'] = 'Forum interaction network report';
$string['page-report-forumnetwork-x'] = 'Any forum interaction network report';
$string['pause'] = 'Pause';
$string['peersconnected'] = 'Peers connected';
$string['play'] = 'Play through the weeks';
$string['pluginname'] = 'Forum interaction network';
$string['privacy:metadata'] = 'The forum interaction network report only displays data stored by other parts of Moodle (forum posts, enrolments, groups and logs). It does not store any personal data.';
$string['repliesposted'] = 'Replies posted';
$string['repliesreceived'] = 'Replies received';
$string['settingsabout'] = 'About';
$string['settingsabout_desc'] = 'This report draws a course\'s forum replies as a social network, so teachers can see which students are isolated or have gone quiet. Read the <a href="{$a->guide}" target="_blank" rel="noopener noreferrer">methodology guide</a>, try the <a href="{$a->demo}" target="_blank" rel="noopener noreferrer">interactive demo</a>, or get help with <a href="{$a->services}" target="_blank" rel="noopener noreferrer">Moodle plugin development from Gigantic Work</a>.';
$string['settingsdisplay'] = 'Display and performance';
$string['settingsflagging'] = 'Flagging students for a check-in';
$string['settingsflagging_desc'] = 'A student is flagged when either rule applies. Flags are prompts for a friendly check-in, never grades or judgements.';
$string['showactivityupto'] = 'Show activity up to';
$string['showastable'] = 'Show as table';
$string['showcredit'] = 'Show credit link';
$string['showcredit_desc'] = 'Show a small "by Gigantic Work" credit and a link to the methodology guide below the report. These are plain links: the plugin never sends data to other sites.';
$string['sparkbar'] = 'Week {$a->week}: {$a->days} active days';
$string['sparkcaption'] = 'Weekly active days';
$string['sparkrange'] = 'weeks {$a->from}–{$a->to}';
$string['status'] = 'Status';
$string['student'] = 'Student';
$string['studentcount'] = '{$a} students';
$string['subtitle'] = '{$a->course} · {$a->students} · {$a->forum}';
$string['tablecaption'] = 'Students and their forum interactions up to week {$a}';
$string['toomanynodes'] = 'This network has {$a->count} people, more than the {$a->max} the diagram is set to draw. The table below shows the same information.';
$string['tutor'] = 'Tutor';
$string['tutorpeople'] = 'Teaching staff merged into one node: {$a}';
$string['viewposts'] = 'Forum posts';
$string['viewprofile'] = 'Profile';
$string['weekn'] = 'week {$a}';
$string['weekvaluetext'] = 'Week {$a->week}, starting {$a->date}';
$string['zoomin'] = 'Zoom in';
$string['zoomout'] = 'Zoom out';
