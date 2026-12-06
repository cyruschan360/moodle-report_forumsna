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

namespace report_forumsna\local;

/**
 * The students table, for the page and for downloads, so the two always agree.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class student_table {
    /** @var string Format of last access times in downloads (strftime): sortable, and read by spreadsheets as a date. */
    public const DATE_FORMAT = '%Y-%m-%d %H:%M';
    /**
     * Returns one row per student, in the network's order (by group, then name).
     *
     * @param array $network The network from {@see report::get_network()}.
     * @param array $stats Statistics from {@see network_builder::compute_stats()}.
     * @param array|null $bridging Scores from {@see network_builder::compute_bridging()}, or null when not computed.
     * @return array[] [{index, name, groupname, sent, received, degree, bridging, recent, total, visitsrecent, visits,
     *                 secondsrecent, seconds, lastaccess, flagged}], where bridging is the score in percent, or null
     *                 when not computed, and lastaccess a timestamp, 0 for none.
     */
    public static function rows(array $network, array $stats, ?array $bridging): array {
        $rows = [];
        foreach ($network['nodes'] as $i => $node) {
            if (!empty($node['tutor'])) {
                continue;
            }
            $s = $stats['pernode'][$i];
            $rows[] = [
                'index' => $i,
                'name' => $node['name'],
                'groupname' => self::group_name($network, $node),
                'sent' => $s['sent'],
                'received' => $s['received'],
                'degree' => $s['degree'],
                'bridging' => $bridging === null ? null : (float) $bridging[$i],
                'recent' => $s['recent'],
                'total' => $s['total'],
                'visitsrecent' => $s['visitsrecent'],
                'visits' => $s['visits'],
                'secondsrecent' => $s['secondsrecent'],
                'seconds' => $s['seconds'],
                'lastaccess' => $s['lastaccess'],
                'flagged' => $s['flagged'],
            ];
        }
        return $rows;
    }

    /**
     * Returns the columns of a download, with their headings.
     *
     * @param array $network The network.
     * @param bool $hasbridging Whether the bridging scores are included.
     * @return string[] Column key => heading, in order.
     */
    public static function columns(array $network, bool $hasbridging): array {
        $columns = [
            'name' => get_string('student', 'report_forumsna'),
            'groupname' => get_string('group', 'report_forumsna'),
            'sent' => get_string('repliesposted', 'report_forumsna'),
            'received' => get_string('repliesreceived', 'report_forumsna'),
            'degree' => get_string('peersconnected', 'report_forumsna'),
        ];
        if ($hasbridging) {
            $columns['bridging'] = get_string('bridgingpercent', 'report_forumsna');
        }
        if (!empty($network['activity'])) {
            $window = (int) $network['thresholds']['window'];
            $columns['recent'] = get_string('activedaysrecent', 'report_forumsna', $window);
            $columns['total'] = get_string('activedaystotal', 'report_forumsna');
            if (!empty($network['showlastaccess'])) {
                $columns['lastaccess'] = get_string('lastaccesscourse', 'report_forumsna');
            }
            $columns['visitsrecent'] = get_string('visitsrecent', 'report_forumsna', $window);
            $columns['visits'] = get_string('visitstotal', 'report_forumsna');
            $columns['minutesrecent'] = get_string('minutesrecent', 'report_forumsna', $window);
            $columns['minutes'] = get_string('minutestotal', 'report_forumsna');
        }
        $columns['status'] = get_string('status', 'report_forumsna');
        return $columns;
    }

    /**
     * Turns a course week number, as people see it, into a week of the network's window.
     *
     * @param array $network The network.
     * @param int $courseweek Course week number; 0 or less for the network's current week.
     * @return int Week within the window, 1-based, clamped to the window.
     */
    public static function window_week(array $network, int $courseweek): int {
        if ($courseweek <= 0) {
            return (int) $network['weeks']['current'];
        }
        return min(max(1, $courseweek - (int) $network['weeks']['offset']), (int) $network['weeks']['count']);
    }

    /**
     * Returns the records of a download: plain values, keyed and ordered like {@see self::columns()}.
     *
     * Last access is a date and time in the viewer's time zone, written so it sorts as text, and empty
     * when the student has not accessed the course. Time in the course is in whole minutes.
     *
     * @param array $network The network.
     * @param int $week Week within the window, 1-based.
     * @param bool $withbridging Whether to include the bridging scores.
     * @return array[]
     */
    public static function records(array $network, int $week, bool $withbridging): array {
        $stats = network_builder::compute_stats($network, $week);
        $bridging = $withbridging ? network_builder::compute_bridging($network, $stats) : null;
        $columns = self::columns($network, $withbridging);
        $checkin = get_string('checkin', 'report_forumsna');

        $records = [];
        foreach (self::rows($network, $stats, $bridging) as $row) {
            $row['status'] = $row['flagged'] ? $checkin : '';
            // Keep the leading zeros (fixday, fixhour) so the dates sort as text.
            $row['lastaccess'] = $row['lastaccess'] ? userdate($row['lastaccess'], self::DATE_FORMAT, 99, false, false) : '';
            $row['minutesrecent'] = self::minutes($row['secondsrecent']);
            $row['minutes'] = self::minutes($row['seconds']);
            $record = [];
            foreach (array_keys($columns) as $key) {
                $record[$key] = $row[$key];
            }
            $records[] = $record;
        }
        return $records;
    }

    /**
     * Returns the download callback for a data format.
     *
     * Names are plain text, so formats that write HTML (HTML and PDF) get them escaped. Spreadsheet
     * formats (CSV, Excel and ODS) get text that starts like a formula prefixed with an apostrophe,
     * so a name such as "=HYPERLINK(...)" is never run. Recent Moodle releases do the same, and leave
     * an already-prefixed value alone; older ones do not.
     *
     * @param string $dataformat The data format plugin name, such as csv.
     * @return \Closure Callback for {@see \core\dataformat::download_data()}: (array $record, bool $supportshtml): array.
     */
    public static function formatter(string $dataformat): \Closure {
        $spreadsheet = is_subclass_of("dataformat_{$dataformat}\\writer", \core\dataformat\spout_base::class);
        return static function (array $record, bool $supportshtml) use ($spreadsheet): array {
            foreach ($record as $key => $value) {
                if (!is_string($value)) {
                    continue;
                }
                if ($supportshtml) {
                    $record[$key] = s($value);
                } else if ($spreadsheet) {
                    $record[$key] = self::escape_formula($value);
                }
            }
            return $record;
        };
    }

    /**
     * Prefixes text that a spreadsheet would read as a formula with an apostrophe.
     *
     * Follows \core\dataformat::escape_spreadsheet_formula(), which older Moodle releases lack.
     *
     * @param string $value Text.
     * @return string
     */
    public static function escape_formula(string $value): string {
        $trimmed = ltrim($value);
        if ($value === '-' || $trimmed === '') {
            return $value;
        }
        return in_array($trimmed[0], ['=', '+', '-', '@'], true) ? "'" . $value : $value;
    }

    /**
     * Rounds seconds to the nearest whole minute, half a minute up.
     *
     * @param int $seconds Seconds.
     * @return int
     */
    public static function minutes(int $seconds): int {
        return intdiv(max(0, $seconds) + 30, 60);
    }

    /**
     * Returns the file name of a download, without its extension.
     *
     * @param string $course The course short name, as plain text.
     * @param int $courseweek The course week number.
     * @return string
     */
    public static function filename(string $course, int $courseweek): string {
        return clean_filename(get_string('downloadfilename', 'report_forumsna', (object) [
            'course' => $course,
            'week' => $courseweek,
        ]));
    }

    /**
     * Returns the name of a student's group, as plain text.
     *
     * @param array $network The network.
     * @param array $node The student's node.
     * @return string
     */
    public static function group_name(array $network, array $node): string {
        $index = (int) $node['group'];
        return $index >= 0 ? $network['groups'][$index]['name'] : get_string('nogroup', 'report_forumsna');
    }
}
