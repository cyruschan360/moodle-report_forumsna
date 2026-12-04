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
 * Admin settings for the forum interaction network report.
 *
 * @package    report_forumnetwork
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_forumnetwork\local\links;

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $about = (object) [
        'guide' => links::tracked(links::GUIDE, 'settings'),
        'demo' => links::tracked(links::DEMO, 'settings'),
        'services' => links::tracked(links::SERVICES, 'settings'),
    ];
    $settings->add(new admin_setting_heading(
        'report_forumnetwork/about',
        get_string('settingsabout', 'report_forumnetwork'),
        get_string('settingsabout_desc', 'report_forumnetwork', $about)
    ));

    // Flagging rule.
    $settings->add(new admin_setting_heading(
        'report_forumnetwork/flagging',
        get_string('settingsflagging', 'report_forumnetwork'),
        get_string('settingsflagging_desc', 'report_forumnetwork')
    ));
    $settings->add(new admin_setting_configselect(
        'report_forumnetwork/connectionthreshold',
        get_string('connectionthreshold', 'report_forumnetwork'),
        get_string('connectionthreshold_desc', 'report_forumnetwork'),
        2,
        array_combine(range(0, 10), range(0, 10))
    ));
    $settings->add(new admin_setting_configselect(
        'report_forumnetwork/activitythreshold',
        get_string('activitythreshold', 'report_forumnetwork'),
        get_string('activitythreshold_desc', 'report_forumnetwork'),
        2,
        array_combine(range(0, 20), range(0, 20))
    ));
    $settings->add(new admin_setting_configselect(
        'report_forumnetwork/activitywindow',
        get_string('activitywindow', 'report_forumnetwork'),
        get_string('activitywindow_desc', 'report_forumnetwork'),
        3,
        array_combine(range(1, 8), range(1, 8))
    ));

    // Performance and display.
    $settings->add(new admin_setting_heading(
        'report_forumnetwork/display',
        get_string('settingsdisplay', 'report_forumnetwork'),
        ''
    ));
    $nodechoices = [100, 200, 300, 500, 750, 1000];
    $settings->add(new admin_setting_configselect(
        'report_forumnetwork/maxnodes',
        get_string('maxnodes', 'report_forumnetwork'),
        get_string('maxnodes_desc', 'report_forumnetwork'),
        300,
        array_combine($nodechoices, $nodechoices)
    ));
    $settings->add(new admin_setting_configselect(
        'report_forumnetwork/cachettl',
        get_string('cachettl', 'report_forumnetwork'),
        get_string('cachettl_desc', 'report_forumnetwork'),
        300,
        [
            0 => get_string('cachettlnone', 'report_forumnetwork'),
            60 => format_time(60),
            300 => format_time(300),
            900 => format_time(900),
            1800 => format_time(1800),
            3600 => format_time(3600),
        ]
    ));
    $settings->add(new admin_setting_configcheckbox(
        'report_forumnetwork/showcredit',
        get_string('showcredit', 'report_forumnetwork'),
        get_string('showcredit_desc', 'report_forumnetwork'),
        1
    ));
}
