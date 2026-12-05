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

namespace report_forumsna\task;

use core\context\course as context_course;
use report_forumsna\local\course_data;
use report_forumsna\local\course_summary;
use report_forumsna\local\report;
use report_forumsna\local\subscriptions;
use report_forumsna\local\viewer_groups;

/**
 * Sends each subscriber the students flagged in their course this week.
 *
 * Each summary is built as its recipient: with their access to the course, their groups, and their
 * language. Courses that have not started or have ended are skipped, and so are summaries with no
 * one flagged.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_summaries extends \core\task\scheduled_task {
    /**
     * Returns the name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('tasksendsummaries', 'report_forumsna');
    }

    /**
     * Sends the summaries.
     */
    public function execute(): void {
        global $DB;
        if (!get_config('report_forumsna', 'summaries')) {
            mtrace('Weekly summaries are turned off in the Forum SNA settings.');
            return;
        }

        $now = \core\di::get(\core\clock::class)->time();
        $sql = "SELECT s.id, s.userid, s.courseid
                  FROM {" . subscriptions::TABLE . "} s
                  JOIN {user} u ON u.id = s.userid
                  JOIN {course} c ON c.id = s.courseid
                 WHERE u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1
                   AND c.startdate <= :now1 AND (c.enddate = 0 OR c.enddate > :now2)
              ORDER BY s.courseid, s.userid";
        $subscriptions = $DB->get_recordset_sql($sql, ['now1' => $now, 'now2' => $now]);

        $course = null;
        $sent = 0;
        foreach ($subscriptions as $subscription) {
            if (!$course || (int) $course->id !== (int) $subscription->courseid) {
                $course = get_course($subscription->courseid);
            }
            $user = \core_user::get_user($subscription->userid);
            if (!$user) {
                continue;
            }
            try {
                if ($this->send_summary($user, $course)) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                mtrace("Could not send the summary of course {$course->id} to user {$user->id}: " . $e->getMessage());
            }
        }
        $subscriptions->close();
        \core\cron::setup_user();
        mtrace("Sent {$sent} Forum SNA weekly summaries.");
    }

    /**
     * Sends one person the summary of one course, if it has anyone flagged for them.
     *
     * @param \stdClass $user The recipient.
     * @param \stdClass $course The course.
     * @return bool Whether a summary was sent.
     */
    protected function send_summary(\stdClass $user, \stdClass $course): bool {
        if (!can_access_course($course, $user, 'report/forumsna:view', true)) {
            return false;
        }

        // Build the summary as the recipient, so it holds what they would see, in their language.
        \core\cron::setup_user($user);
        $oldlang = force_current_language($user->lang);
        try {
            $message = $this->build_message($user, $course);
            if ($message) {
                message_send($message);
            }
            return $message !== null;
        } finally {
            force_current_language($oldlang);
        }
    }

    /**
     * Builds the summary of a course for a person, as the current user.
     *
     * @param \stdClass $user The recipient, who must be the current user.
     * @param \stdClass $course The course.
     * @return \core\message\message|null Null when no one is flagged.
     */
    protected function build_message(\stdClass $user, \stdClass $course): ?\core\message\message {
        global $OUTPUT;
        $context = context_course::instance($course->id);
        $groupids = viewer_groups::for_user($course, $context, (int) $user->id);

        // People limited to their own groups get those groups together, each student once.
        $flagged = [];
        $summary = null;
        foreach ($groupids as $groupid) {
            $report = new report($course, $context, (int) $user->id, $groupid, 0);
            if (!$report->get_forum_options()) {
                return null;
            }
            $summary = course_summary::from_network($report->get_network());
            foreach ($summary->get_flagged() as $student) {
                $flagged[$student['id']] = $flagged[$student['id']] ?? $student;
            }
        }
        if (!$flagged || !$summary) {
            return null;
        }

        $coursename = course_data::plain_text($course->fullname, $context);
        $thresholds = $summary->get_thresholds();
        $separator = get_string('listsep', 'langconfig') . ' ';
        $lines = [];
        foreach ($flagged as $student) {
            $reasons = [];
            if ($student['fewconnections']) {
                $reasons[] = get_string('summaryconnections', 'report_forumsna', $student['degree']);
            }
            if ($student['fewactivedays']) {
                $reasons[] = get_string('summaryactivedays', 'report_forumsna', (object) [
                    'days' => $student['recent'],
                    'window' => $thresholds['window'],
                ]);
            }
            $lines[] = get_string('summarystudent', 'report_forumsna', (object) [
                'name' => $student['name'],
                'group' => $student['groupname'],
                'reasons' => implode($separator, $reasons),
            ]);
        }

        $groupsnote = '';
        if ($groupids !== [0]) {
            $names = [];
            foreach ($groupids as $groupid) {
                $names[] = course_data::plain_text((string) groups_get_group_name($groupid), $context);
            }
            $groupsnote = get_string('summarygroups', 'report_forumsna', implode($separator, $names));
        }

        $url = new \core\url('/report/forumsna/index.php', ['id' => $course->id]);
        $data = [
            'intro' => get_string('summaryintro', 'report_forumsna', (object) [
                'course' => $coursename,
                'week' => get_string('weekn', 'report_forumsna', $summary->get_week()),
            ]),
            'groupsnote' => $groupsnote,
            'students' => array_map(static function (string $line): array {
                return ['line' => $line];
            }, $lines),
            'rule' => $summary->has_activity()
                ? get_string('summaryrule', 'report_forumsna', (object) $thresholds)
                : get_string('summaryrulenoactivity', 'report_forumsna', $thresholds['connections']),
            'url' => $url->out(false),
            'linktext' => get_string('summaryopen', 'report_forumsna'),
            'footer' => get_string('summaryfooter', 'report_forumsna'),
        ];

        $text = [$data['intro']];
        if ($groupsnote !== '') {
            $text[] = $groupsnote;
        }
        $text[] = '';
        foreach ($lines as $line) {
            $text[] = '- ' . $line;
        }
        $text[] = '';
        $text[] = $data['rule'];
        $text[] = '';
        $text[] = $data['linktext'] . ': ' . $data['url'];
        $text[] = '';
        $text[] = $data['footer'];

        $subject = get_string('summarysubject', 'report_forumsna', (object) [
            'course' => $coursename,
            'count' => count($flagged),
        ]);

        $message = new \core\message\message();
        $message->component = 'report_forumsna';
        $message->name = 'flaggedsummary';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->courseid = (int) $course->id;
        $message->notification = 1;
        $message->subject = $subject;
        $message->smallmessage = $subject;
        $message->fullmessage = implode("\n", $text);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = $OUTPUT->render_from_template('report_forumsna/summary_message', $data);
        $message->contexturl = $data['url'];
        $message->contexturlname = $coursename;
        return $message;
    }
}
