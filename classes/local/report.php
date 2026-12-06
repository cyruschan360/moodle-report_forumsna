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

use core\context\course as context_course;

/**
 * Puts the report together for one viewer and one selection of group, forum and cohort.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var context_course The course context. */
    private context_course $context;

    /** @var int The viewing user. */
    private int $viewerid;

    /** @var int Selected group, 0 for all. */
    private int $groupid;

    /** @var course_data Data access. */
    private course_data $data;

    /** @var \cm_info[] Forums the viewer can see, keyed by cmid. */
    private array $forums;

    /** @var int Selected forum cmid, 0 for all. */
    private int $forumcmid;

    /** @var string[]|null Cohorts the viewer can pick from, loaded when first needed. */
    private ?array $cohorts = null;

    /** @var int Selected cohort id, 0 for all. */
    private int $cohortid;

    /** @var week_range The week window. */
    private week_range $range;

    /** @var string[] Notices to show above the report. */
    private array $notices = [];

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param context_course $context The course context.
     * @param int $viewerid The viewing user.
     * @param int $groupid Selected group, 0 for all.
     * @param int $forumcmid Requested forum cmid, 0 for all. Ignored unless the viewer can see it.
     * @param int $cohortid Requested cohort id, 0 for all. Ignored unless it is one of {@see self::get_cohort_options()}.
     */
    public function __construct(
        \stdClass $course,
        context_course $context,
        int $viewerid,
        int $groupid,
        int $forumcmid,
        int $cohortid = 0
    ) {
        $this->course = $course;
        $this->context = $context;
        $this->viewerid = $viewerid;
        $this->groupid = $groupid;
        $this->data = new course_data($course, $context, $viewerid);
        $this->forums = $this->data->get_visible_forums();
        $this->forumcmid = isset($this->forums[$forumcmid]) ? $forumcmid : 0;
        $this->cohortid = $cohortid && isset($this->get_cohort_options()[$cohortid]) ? $cohortid : 0;
        $now = \core\di::get(\core\clock::class)->time();
        $this->range = week_range::for_course($course, $now);
    }

    /**
     * Returns the forums the viewer can pick from.
     *
     * @return string[] cmid => forum name (plain text).
     */
    public function get_forum_options(): array {
        $options = [];
        foreach ($this->forums as $cmid => $cm) {
            $options[$cmid] = course_data::plain_text($cm->name, $cm->context);
        }
        return $options;
    }

    /**
     * Returns the selected forum cmid after validation, 0 for all forums.
     *
     * @return int
     */
    public function get_forum_cmid(): int {
        return $this->forumcmid;
    }

    /**
     * Returns the cohorts the viewer can pick from: those with members enrolled in the course.
     *
     * @return string[] cohort id => name (plain text), sorted by name.
     */
    public function get_cohort_options(): array {
        if ($this->cohorts === null) {
            $this->cohorts = $this->data->get_cohorts();
        }
        return $this->cohorts;
    }

    /**
     * Returns the selected cohort id after validation, 0 for all cohorts.
     *
     * @return int
     */
    public function get_cohort_id(): int {
        return $this->cohortid;
    }

    /**
     * Returns the week window.
     *
     * @return week_range
     */
    public function get_range(): week_range {
        return $this->range;
    }

    /**
     * Returns notices collected while building the network.
     *
     * @return string[]
     */
    public function get_notices(): array {
        return $this->notices;
    }

    /**
     * Returns the network for the current selection, from the cache when fresh.
     *
     * @return array The network, see {@see network_builder}.
     */
    public function get_network(): array {
        $thresholds = thresholds::from_config();
        $forums = $this->forumcmid ? [$this->forumcmid => $this->forums[$this->forumcmid]] : $this->forums;
        $scope = $this->data->get_forum_scope($forums);
        $studentroles = course_data::get_student_role_ids();

        $ttl = (int) get_config('report_forumsna', 'cachettl');
        $cache = \cache::make('report_forumsna', 'network');
        $key = $this->cache_key($scope, $studentroles);
        $now = \core\di::get(\core\clock::class)->time();

        $entry = $ttl > 0 ? $cache->get($key) : false;
        if (is_array($entry) && isset($entry['time'], $entry['network'], $entry['notices']) && $entry['time'] > $now - $ttl) {
            $network = $entry['network'];
            $this->notices = $entry['notices'];
        } else {
            $network = $this->build($scope, $studentroles, $thresholds);
            if ($ttl > 0) {
                $cache->set($key, ['time' => $now, 'network' => $network, 'notices' => $this->notices]);
            }
        }

        // These can change without the data changing, so never take them from the cache. The week
        // labels are dates in the viewer's time zone, which is not part of the cache key.
        $network['thresholds'] = $thresholds->to_array();
        $network['weeks']['current'] = $this->range->get_current_week();
        $network['weeks']['labels'] = $this->range->get_labels();
        $network['visitgap'] = self::get_visit_gap();

        // Last access times follow Moodle's rule for the "Last access to course" column of the participants page.
        $network['showlastaccess'] = self::can_view_last_access($this->context, $this->viewerid);
        if (!$network['showlastaccess']) {
            foreach ($network['nodes'] as $i => $node) {
                unset($network['nodes'][$i]['last']);
            }
        }
        return $network;
    }

    /**
     * Returns the longest pause between two actions of one course visit, from the plugin settings.
     *
     * @return int Seconds.
     */
    public static function get_visit_gap(): int {
        $gap = (int) get_config('report_forumsna', 'visitgap');
        return $gap > 0 ? $gap : 30 * MINSECS;
    }

    /**
     * Whether a user may see when students last accessed the course.
     *
     * Last access is one of the user fields a site can hide ($CFG->hiddenuserfields); people with
     * moodle/course:viewhiddenuserfields still see it.
     *
     * @param \context $context The course context.
     * @param int $userid The viewing user.
     * @return bool
     */
    public static function can_view_last_access(\context $context, int $userid): bool {
        global $CFG;
        $hidden = array_map('trim', explode(',', (string) ($CFG->hiddenuserfields ?? '')));
        return !in_array('lastaccess', $hidden, true)
            || has_capability('moodle/course:viewhiddenuserfields', $context, $userid);
    }

    /**
     * Builds the network from the database.
     *
     * @param array $scope Forum scope.
     * @param int[] $studentroles Student role ids.
     * @param thresholds $thresholds The flagging rule.
     * @return array
     */
    private function build(array $scope, array $studentroles, thresholds $thresholds): array {
        $this->notices = [];
        if (!$studentroles) {
            $this->notices[] = 'nostudentroles';
        }

        $groups = $this->data->get_groups();
        $firstgroup = $this->data->get_first_group_index($groups);
        $viewfullnames = has_capability('moodle/site:viewfullnames', $this->context, $this->viewerid);

        $students = [];
        foreach ($this->data->get_students($studentroles, $this->groupid, $this->cohortid) as $user) {
            $urlparams = ['id' => $user->id, 'course' => $this->course->id];
            $students[] = [
                'id' => (int) $user->id,
                'name' => fullname($user, $viewfullnames),
                'group' => $firstgroup[(int) $user->id] ?? -1,
                'profileurl' => (new \core\url('/user/view.php', $urlparams))->out(false),
                'postsurl' => (new \core\url('/mod/forum/user.php', $urlparams))->out(false),
            ];
        }
        $studentids = array_column($students, 'id', 'id');

        $replies = $this->data->get_replies($scope);
        $others = [];
        foreach ($replies as [$fromid, $toid]) {
            foreach ([$fromid, $toid] as $userid) {
                if (!isset($studentids[$userid])) {
                    $others[$userid] = $userid;
                }
            }
        }
        $tutorids = $this->data->filter_tutors(array_values($others), $studentroles);

        $activity = $this->data->get_active_days($this->range);
        $visits = null;
        if ($activity === null) {
            $this->notices[] = 'nologstore';
        } else {
            $visits = $this->data->get_visits($this->range, self::get_visit_gap());
        }

        $groupsforjson = array_map(static function (array $group): array {
            return ['name' => $group['name'], 'slot' => $group['slot']];
        }, $groups);

        $network = network_builder::build(
            $students,
            $tutorids,
            get_string('tutor', 'report_forumsna'),
            array_map(static function (array $row): array {
                return ['fromid' => $row[0], 'toid' => $row[1], 'created' => $row[2]];
            }, $replies),
            $activity,
            $groupsforjson,
            $this->range,
            $thresholds,
            $visits
        );
        return $network;
    }

    /**
     * Builds a cache key from every input that decides what the viewer is allowed to see.
     *
     * Two viewers share an entry only if they would get exactly the same data.
     *
     * @param array $scope Forum scope.
     * @param int[] $studentroles Student role ids.
     * @return string
     */
    private function cache_key(array $scope, array $studentroles): string {
        // Some rules depend on the viewer as a person, not just their access: they see private
        // replies they wrote or received, hidden timed discussions they started, and Q and A
        // discussions they posted in. Where any of these applies, the data is theirs alone.
        $allforums = array_merge($scope['open'], $scope['restricted']);
        $personal = array_diff($allforums, $scope['private'])
            || array_diff($allforums, $scope['hidden'])
            || $scope['qanda'];
        $parts = [
            'v' => network_builder::VERSION,
            'viewer' => $personal ? $this->viewerid : 0,
            'course' => (int) $this->course->id,
            'group' => $this->groupid,
            'forum' => $this->forumcmid,
            'cohort' => $this->cohortid,
            'scope' => $scope,
            'roles' => $studentroles,
            'fullnames' => has_capability('moodle/site:viewfullnames', $this->context, $this->viewerid),
            'lang' => current_language(),
            'start' => $this->range->get_window_start(),
            'weeks' => $this->range->get_num_weeks(),
            'grouping' => (int) ($this->course->defaultgroupingid ?? 0),
            'visitgap' => self::get_visit_gap(),
        ];
        return sha1(json_encode($parts));
    }
}
