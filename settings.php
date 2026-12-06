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
 * Admin settings for the Forum SNA report.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_forumsna\local\links;

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $about = (object) [
        'guide' => links::tracked(links::GUIDE, 'settings'),
        'demo' => links::tracked(links::DEMO, 'settings'),
        'services' => links::tracked(links::SERVICES, 'settings'),
    ];
    $settings->add(new admin_setting_heading(
        'report_forumsna/about',
        get_string('settingsabout', 'report_forumsna'),
        get_string('settingsabout_desc', 'report_forumsna', $about)
    ));

    // Flagging rule.
    $settings->add(new admin_setting_heading(
        'report_forumsna/flagging',
        get_string('settingsflagging', 'report_forumsna'),
        get_string('settingsflagging_desc', 'report_forumsna')
    ));
    $settings->add(new admin_setting_configselect(
        'report_forumsna/connectionthreshold',
        get_string('connectionthreshold', 'report_forumsna'),
        get_string('connectionthreshold_desc', 'report_forumsna'),
        2,
        array_combine(range(0, 10), range(0, 10))
    ));
    $settings->add(new admin_setting_configselect(
        'report_forumsna/activitythreshold',
        get_string('activitythreshold', 'report_forumsna'),
        get_string('activitythreshold_desc', 'report_forumsna'),
        2,
        array_combine(range(0, 20), range(0, 20))
    ));
    $settings->add(new admin_setting_configselect(
        'report_forumsna/activitywindow',
        get_string('activitywindow', 'report_forumsna'),
        get_string('activitywindow_desc', 'report_forumsna'),
        3,
        array_combine(range(1, 8), range(1, 8))
    ));

    // Course visits and time in the course.
    $settings->add(new admin_setting_heading(
        'report_forumsna/visits',
        get_string('settingsvisits', 'report_forumsna'),
        get_string('settingsvisits_desc', 'report_forumsna')
    ));
    $gapchoices = [];
    foreach ([5, 10, 15, 20, 30, 45, 60, 90, 120] as $minutes) {
        $gapchoices[$minutes * MINSECS] = format_time($minutes * MINSECS);
    }
    $settings->add(new admin_setting_configselect(
        'report_forumsna/visitgap',
        get_string('visitgap', 'report_forumsna'),
        get_string('visitgap_desc', 'report_forumsna'),
        30 * MINSECS,
        $gapchoices
    ));

    // Performance and display.
    $settings->add(new admin_setting_heading(
        'report_forumsna/display',
        get_string('settingsdisplay', 'report_forumsna'),
        ''
    ));
    $nodechoices = [100, 200, 300, 500, 750, 1000];
    $settings->add(new admin_setting_configselect(
        'report_forumsna/maxnodes',
        get_string('maxnodes', 'report_forumsna'),
        get_string('maxnodes_desc', 'report_forumsna'),
        300,
        array_combine($nodechoices, $nodechoices)
    ));
    $coursechoices = [25, 50, 100, 200];
    $settings->add(new admin_setting_configselect(
        'report_forumsna/maxcourses',
        get_string('maxcourses', 'report_forumsna'),
        get_string('maxcourses_desc', 'report_forumsna'),
        50,
        array_combine($coursechoices, $coursechoices)
    ));
    $settings->add(new admin_setting_configselect(
        'report_forumsna/cachettl',
        get_string('cachettl', 'report_forumsna'),
        get_string('cachettl_desc', 'report_forumsna'),
        300,
        [
            0 => get_string('cachettlnone', 'report_forumsna'),
            60 => format_time(60),
            300 => format_time(300),
            900 => format_time(900),
            1800 => format_time(1800),
            3600 => format_time(3600),
        ]
    ));
    $settings->add(new admin_setting_configcheckbox(
        'report_forumsna/showcredit',
        get_string('showcredit', 'report_forumsna'),
        get_string('showcredit_desc', 'report_forumsna'),
        1
    ));

    // Weekly summaries.
    $settings->add(new admin_setting_heading(
        'report_forumsna/summariesheading',
        get_string('settingssummaries', 'report_forumsna'),
        ''
    ));
    $settings->add(new admin_setting_configcheckbox(
        'report_forumsna/summaries',
        get_string('summaries', 'report_forumsna'),
        get_string('summaries_desc', 'report_forumsna'),
        1
    ));
}
