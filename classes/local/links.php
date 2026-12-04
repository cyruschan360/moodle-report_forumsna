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

namespace report_forumnetwork\local;

/**
 * External links to the plugin's documentation and maintainer.
 *
 * Links are plain anchors only: the plugin never makes requests to these sites.
 * The UTM parameters let the maintainer see that a visit came from the plugin,
 * without sending anything about the Moodle site or its users.
 *
 * @package    report_forumnetwork
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class links {
    /** @var string Maintainer home page. */
    public const HOME = 'https://gigantic.work/';

    /** @var string Methodology guide for this report. */
    public const GUIDE = 'https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/';

    /** @var string Interactive demo with sample data. */
    public const DEMO = 'https://gigantic.work/demos/moodle-learning-analytics/';

    /** @var string Moodle plugin development services. */
    public const SERVICES = 'https://gigantic.work/moodle-plugin-development/';

    /**
     * Returns a link with campaign parameters that identify the source as this plugin.
     *
     * @param string $url One of the class constants.
     * @param string $content Where in the plugin the link is shown, e.g. "report" or "settings".
     * @return string
     */
    public static function tracked(string $url, string $content): string {
        $params = [
            'utm_source' => 'moodle',
            'utm_medium' => 'plugin',
            'utm_campaign' => 'report_forumnetwork',
            'utm_content' => $content,
        ];
        return $url . '?' . http_build_query($params, '', '&');
    }
}
