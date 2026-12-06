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
 * English strings for the Forum SNA report.
 *
 * @package    report_forumsna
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
$string['allcohorts'] = 'All cohorts';
$string['allforums'] = 'All forums';
$string['bridging'] = 'Bridging';
$string['bridging_help'] = 'Share of the shortest reply paths between other students that pass through this student. High values show students who link people who would otherwise be apart.';
$string['bridgingpercent'] = 'Bridging (%)';
$string['cachedef_network'] = 'Computed forum networks';
$string['cachettl'] = 'Reuse results for';
$string['cachettl_desc'] = 'How long a computed network is reused before the report reads the database again. Shorter is fresher; longer makes the page faster in large courses.';
$string['cachettlnone'] = 'Do not reuse';
$string['categorycaption'] = 'Courses in {$a}';
$string['categoryconnections'] = 'Connections';
$string['categorycoursesflagged'] = 'Flagged in';
$string['categorydensity'] = 'Density';
$string['categorydensitypercent'] = 'Density (%)';
$string['categoryfilenamecourses'] = 'Forum SNA {$a} courses';
$string['categoryfilenamestudents'] = 'Forum SNA {$a} students flagged in several courses';
$string['categoryflagged'] = 'Flagged';
$string['categoryflaggedacross'] = 'Students flagged in two or more courses';
$string['categoryflaggedacrossnone'] = 'No student is flagged in more than one of these courses.';
$string['categoryintro'] = 'Each course at its current week, as its own Forum SNA report shows it to you. Flags are prompts for a friendly check-in, never grades or judgements.';
$string['categorynocourses'] = 'There are no courses in this category with a Forum SNA report you can see.';
$string['categorynocoursescurrent'] = 'There are no courses in progress in this category with a Forum SNA report you can see. Show all courses to include those that have not started or have ended.';
$string['categorynote'] = 'Note';
$string['categorynumcourses'] = 'Courses';
$string['categoryshare'] = 'Share flagged';
$string['categorysharepercent'] = 'Share flagged (%)';
$string['categoryshow'] = 'Courses';
$string['categoryshowall'] = 'All';
$string['categoryshowcurrent'] = 'In progress';
$string['categorystatusnoforums'] = 'No forums you can see.';
$string['categorystatusnostudents'] = 'No active students.';
$string['categorystatusrestricted'] = 'You see only some groups of this course. Open its report for their figures.';
$string['categorystudents'] = 'Students';
$string['categorytoolarge'] = 'This overview would cover {$a->count} courses, more than the {$a->max} it is set to show at once. Choose a subcategory, or show only courses in progress.';
$string['categoryweek'] = 'Week';
$string['checkin'] = 'Check in';
$string['cohort'] = 'Cohort';
$string['colourbygroup'] = 'Colour by tutorial group';
$string['connections'] = 'connections';
$string['connectionthreshold'] = 'Connection threshold';
$string['connectionthreshold_desc'] = 'Flag a student who has exchanged forum replies with this many people or fewer. The Tutor counts as one person.';
$string['credit'] = 'Forum SNA by {$a}';
$string['creditguide'] = 'Methodology guide';
$string['density'] = 'network density';
$string['detailhint'] = 'Click a student to see their activity.';
$string['detailhintflag'] = 'Red nodes have few peer connections or few recent active days — the students a tutor may want to contact.';
$string['detailhintflagnoactivity'] = 'Red nodes have few peer connections — the students a tutor may want to contact.';
$string['downloadfilename'] = 'Forum SNA {$a->course} week {$a->week}';
$string['durationhm'] = '{$a->hours} h {$a->minutes} min';
$string['durationm'] = '{$a} min';
$string['eventcategoryreportviewed'] = 'Forum SNA category overview viewed';
$string['eventreportdownloaded'] = 'Forum SNA report downloaded';
$string['eventreportviewed'] = 'Forum SNA report viewed';
$string['findstudent'] = 'Find a student';
$string['findstudenthelp'] = 'Type part of a name to highlight the people whose name contains it, in the diagram and the table. Press Enter to select the first of them, or Escape to clear the search.';
$string['fitview'] = 'Fit to view';
$string['flagged'] = 'students flagged';
$string['forum'] = 'Forum';
$string['forumsna:view'] = 'View the Forum SNA report';
$string['forumsna:viewcategory'] = 'View the Forum SNA overview of a course category';
$string['graphhelp'] = 'Network diagram. Use the arrow keys to move between people, Enter to select, Escape to clear, and plus or minus to zoom. The table below the diagram has the same information.';
$string['graphlabel'] = 'Network of forum replies up to week {$a->week}; {$a->flagged} students flagged';
$string['group'] = 'Group';
$string['lastaccess_help'] = 'The student\'s latest action in the course, up to the end of the week shown.';
$string['lastaccesscourse'] = 'Last access to course';
$string['legend'] = 'Legend';
$string['legendother'] = 'Other or no group';
$string['livefocus'] = '{$a->name}, {$a->group}: {$a->degree} connections, {$a->recent} active days in the last {$a->window} weeks.';
$string['livefocusflagged'] = '{$a->name}, {$a->group}: {$a->degree} connections, {$a->recent} active days in the last {$a->window} weeks. Check in.';
$string['liveweek'] = 'Week {$a->week}: {$a->connections} connections, {$a->flagged} students flagged.';
$string['maxcourses'] = 'Largest category overview';
$string['maxcourses_desc'] = 'Above this number of courses, the category overview links to the subcategories instead of building every course\'s network, so the page stays responsive.';
$string['maxnodes'] = 'Largest network to draw';
$string['maxnodes_desc'] = 'Above this number of people the diagram is not drawn and the report shows the table only, so the page stays responsive.';
$string['messageprovider:flaggedsummary'] = 'Weekly summary of students to check in with';
$string['minutesrecent'] = 'Time in course, minutes (last {$a} weeks)';
$string['minutestotal'] = 'Time in course, minutes (total)';
$string['noforums'] = 'There are no forums in this course that you can see.';
$string['nogroup'] = 'No group';
$string['nologstore'] = 'Activity data is not available because no internal log store (such as the standard log) is enabled. Students are flagged on connections only.';
$string['noscript'] = 'The interactive diagram needs JavaScript. The table below shows the same information.';
$string['nostudentroles'] = 'No roles are set as <a href="{$a}">graded roles</a>, so the report cannot tell who the students are.';
$string['nostudents'] = 'There are no active students to show.';
$string['page-report-forumsna-category'] = 'Forum SNA category overview';
$string['page-report-forumsna-index'] = 'Forum SNA report';
$string['page-report-forumsna-x'] = 'Any Forum SNA report';
$string['pause'] = 'Pause';
$string['peersconnected'] = 'Peers connected';
$string['percentvalue'] = '{$a}%';
$string['play'] = 'Play through the weeks';
$string['pluginname'] = 'Forum SNA';
$string['privacy:metadata:core_message'] = 'The weekly summaries are sent as Moodle notifications.';
$string['privacy:metadata:subs'] = 'People who asked for a weekly summary of a course\'s Forum SNA report.';
$string['privacy:metadata:subs:courseid'] = 'The course the summary is about.';
$string['privacy:metadata:subs:timecreated'] = 'When they asked for it.';
$string['privacy:metadata:subs:userid'] = 'The person who gets the summary.';
$string['privacy:path'] = 'Weekly summary';
$string['repliesposted'] = 'Replies posted';
$string['repliesreceived'] = 'Replies received';
$string['searchmatches'] = 'People found: {$a}';
$string['searchnomatches'] = 'No one found for "{$a}"';
$string['settingsabout'] = 'About';
$string['settingsabout_desc'] = 'This report draws a course\'s forum replies as a social network, so teachers can see which students are isolated or have gone quiet. Read the <a href="{$a->guide}" target="_blank" rel="noopener noreferrer">methodology guide</a>, try the <a href="{$a->demo}" target="_blank" rel="noopener noreferrer">interactive demo</a>, or get help with <a href="{$a->services}" target="_blank" rel="noopener noreferrer">Moodle plugin development from Gigantic Work</a>.';
$string['settingsdisplay'] = 'Display and performance';
$string['settingsflagging'] = 'Flagging students for a check-in';
$string['settingsflagging_desc'] = 'A student is flagged when either rule applies. Flags are prompts for a friendly check-in, never grades or judgements.';
$string['settingssummaries'] = 'Weekly summaries';
$string['settingsvisits'] = 'Course visits and time in the course';
$string['settingsvisits_desc'] = 'The student detail card and the download show when each student last accessed the course, how often they visited it and about how long they spent in it, from the course log. Moodle does not record time spent, so it is estimated: the time between a student\'s consecutive actions in the course is added up, and a long pause ends a visit. Time spent reading a page before leaving is not seen, so the estimate errs on the low side.';
$string['showactivityupto'] = 'Show activity up to {$a}';
$string['showastable'] = 'Show as table';
$string['showcredit'] = 'Show credit link';
$string['showcredit_desc'] = 'Show a small "by Gigantic Work" credit and a link to the methodology guide below the report. These are plain links: the plugin never sends data to other sites.';
$string['showdirection'] = 'Show who replies to whom';
$string['sparkbar'] = 'Week {$a->week}: {$a->days} active days';
$string['sparkcaption'] = 'Weekly active days';
$string['sparkrange'] = 'weeks {$a->from}–{$a->to}';
$string['status'] = 'Status';
$string['student'] = 'Student';
$string['studentcount'] = '{$a} students';
$string['subscribe'] = 'Email me a weekly summary';
$string['subscribe_help'] = 'Once a week, get a message listing the students of this course who are flagged for a check-in. Only you get it, and only when someone is flagged.';
$string['subscribed'] = 'You will get a weekly summary of this course.';
$string['subtitle'] = '{$a->course} · {$a->students} · {$a->forum}';
$string['summaries'] = 'Allow weekly summaries';
$string['summaries_desc'] = 'Let people who can see a course\'s report ask for a weekly message listing its flagged students. The scheduled task "Send Forum SNA weekly summaries" sends them, on Monday mornings by default.';
$string['summariesdisabled'] = 'Weekly summaries are turned off on this site.';
$string['summaryactivedays'] = 'active days in the last {$a->window} weeks: {$a->days}';
$string['summaryconnections'] = 'connections: {$a}';
$string['summaryfooter'] = 'You get this summary because you asked for it on the course\'s Forum SNA report. To stop it, open the report and select "Stop weekly summaries".';
$string['summarygroups'] = 'Your groups only: {$a}.';
$string['summaryintro'] = 'In {$a->course}, the Forum SNA report flags these students at {$a->week}:';
$string['summaryopen'] = 'Open the report';
$string['summaryrule'] = 'Students are flagged with {$a->connections} or fewer connections, or {$a->activedays} or fewer active days in the last {$a->window} weeks. Flags are prompts for a friendly check-in, never grades or judgements.';
$string['summaryrulenoactivity'] = 'Students are flagged with {$a} or fewer connections. Flags are prompts for a friendly check-in, never grades or judgements.';
$string['summarystudent'] = '{$a->name} ({$a->group}) — {$a->reasons}';
$string['summarysubject'] = 'Students to check in with in {$a->course}: {$a->count}';
$string['tablecaption'] = 'Students and their forum interactions up to week {$a}';
$string['tasksendsummaries'] = 'Send Forum SNA weekly summaries';
$string['timeincourse_help'] = 'Estimated from the course log: the time between the student\'s consecutive actions in the course, where a pause of more than {$a} minutes ends a visit and is not counted. A visit with a single action adds no time.';
$string['timeto'] = 'Time in course (to week {$a})';
$string['toomanynodes'] = 'This network has {$a->count} people, more than the {$a->max} the diagram is set to draw. The table below shows the same information.';
$string['tutor'] = 'Tutor';
$string['tutorpeople'] = 'Teaching staff merged into one node: {$a}';
$string['unsubscribe'] = 'Stop weekly summaries';
$string['unsubscribed'] = 'You will no longer get weekly summaries of this course.';
$string['viewposts'] = 'Forum posts';
$string['viewprofile'] = 'Profile';
$string['visitgap'] = 'A visit ends after';
$string['visitgap_desc'] = 'A pause longer than this between two of a student\'s actions in the course starts a new visit, and is not counted as time in the course.';
$string['visits_help'] = 'Separate visits to the course, from its log: a pause of more than {$a} minutes between two actions starts a new visit.';
$string['visitsrecent'] = 'Course visits (last {$a} weeks)';
$string['visitsto'] = 'Course visits (to week {$a})';
$string['visitstotal'] = 'Course visits (total)';
$string['weekn'] = 'week {$a}';
$string['weekvaluetext'] = 'Week {$a->week}, starting {$a->date}';
$string['zoomin'] = 'Zoom in';
$string['zoomout'] = 'Zoom out';
