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
 * Subscriptions to the weekly summary of a course's report: one per person and course.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class subscriptions {
    /** @var string The table. */
    public const TABLE = 'report_forumsna_subs';

    /**
     * Subscribes a person to a course's weekly summary. Subscribing twice changes nothing.
     *
     * @param int $userid The person.
     * @param int $courseid The course.
     */
    public static function subscribe(int $userid, int $courseid): void {
        global $DB;
        if (self::is_subscribed($userid, $courseid)) {
            return;
        }
        $DB->insert_record(self::TABLE, (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
    }

    /**
     * Unsubscribes a person from a course's weekly summary.
     *
     * @param int $userid The person.
     * @param int $courseid The course.
     */
    public static function unsubscribe(int $userid, int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['userid' => $userid, 'courseid' => $courseid]);
    }

    /**
     * Returns whether a person is subscribed to a course's weekly summary.
     *
     * @param int $userid The person.
     * @param int $courseid The course.
     * @return bool
     */
    public static function is_subscribed(int $userid, int $courseid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['userid' => $userid, 'courseid' => $courseid]);
    }

    /**
     * Deletes every subscription to a course's summary, when the course is deleted.
     *
     * @param int $courseid The course.
     */
    public static function delete_for_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Deletes every subscription of a person, when they are deleted.
     *
     * @param int $userid The person.
     */
    public static function delete_for_user(int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['userid' => $userid]);
    }
}
