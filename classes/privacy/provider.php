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

namespace report_forumsna\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use report_forumsna\local\subscriptions;

/**
 * Privacy provider.
 *
 * The report stores one thing of its own: who asked for a weekly summary of which course, in the
 * course's context. Everything it shows comes from forum posts, enrolments, groups and the standard
 * log, which their own components' providers cover, and the summaries are sent as Moodle messages.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the personal data the report stores and sends.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(subscriptions::TABLE, [
            'userid' => 'privacy:metadata:subs:userid',
            'courseid' => 'privacy:metadata:subs:courseid',
            'timecreated' => 'privacy:metadata:subs:timecreated',
        ], 'privacy:metadata:subs');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * Returns the course contexts of a person's subscriptions.
     *
     * @param int $userid The person.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {" . subscriptions::TABLE . "} s
                  JOIN {context} ctx ON ctx.instanceid = s.courseid AND ctx.contextlevel = :courselevel
                 WHERE s.userid = :userid";
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, ['courselevel' => CONTEXT_COURSE, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Adds the people subscribed to a course's summary.
     *
     * @param userlist $userlist The list to add to, for one context.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        $sql = "SELECT userid FROM {" . subscriptions::TABLE . "} WHERE courseid = :courseid";
        $userlist->add_from_sql('userid', $sql, ['courseid' => $context->instanceid]);
    }

    /**
     * Exports a person's subscriptions.
     *
     * @param approved_contextlist $contextlist The person and the contexts to export.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_COURSE) {
                continue;
            }
            $record = $DB->get_record(subscriptions::TABLE, ['userid' => $userid, 'courseid' => $context->instanceid]);
            if (!$record) {
                continue;
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:path', 'report_forumsna')],
                (object) [
                    'subscribed' => transform::yesno(true),
                    'timecreated' => transform::datetime($record->timecreated),
                ]
            );
        }
    }

    /**
     * Deletes every subscription to a course's summary.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context->contextlevel == CONTEXT_COURSE) {
            subscriptions::delete_for_course((int) $context->instanceid);
        }
    }

    /**
     * Deletes a person's subscriptions in some contexts.
     *
     * @param approved_contextlist $contextlist The person and the contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_COURSE) {
                subscriptions::unsubscribe($userid, (int) $context->instanceid);
            }
        }
    }

    /**
     * Deletes the subscriptions of some people in one context.
     *
     * @param approved_userlist $userlist The people and the context.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if ($context->contextlevel != CONTEXT_COURSE || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $context->instanceid;
        $DB->delete_records_select(subscriptions::TABLE, "courseid = :courseid AND userid $insql", $params);
    }
}
