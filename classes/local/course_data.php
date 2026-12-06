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
 * Reads the course data the network is built from.
 *
 * Every query is scoped to what the viewing user is allowed to see: visible forums
 * only, private replies only where the viewer may read them, only the viewer's
 * groups in separate-groups forums when they cannot access all groups, and the
 * forum's rules for timed discussions and Q and A forums.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_data {
    /** @var int Size of id lists passed to IN () clauses. */
    private const CHUNK = 1000;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var context_course The course context. */
    private context_course $context;

    /** @var int The user viewing the report. */
    private int $viewerid;

    /**
     * Constructor.
     *
     * @param \stdClass $course The course.
     * @param context_course $context The course context.
     * @param int $viewerid The user viewing the report.
     */
    public function __construct(\stdClass $course, context_course $context, int $viewerid) {
        $this->course = $course;
        $this->context = $context;
        $this->viewerid = $viewerid;
    }

    /**
     * Returns the forums the viewer can see and read discussions in.
     *
     * @return \cm_info[] Keyed by course module id, in course order.
     */
    public function get_visible_forums(): array {
        $modinfo = get_fast_modinfo($this->course, $this->viewerid);
        $forums = [];
        foreach ($modinfo->get_instances_of('forum') as $cm) {
            if (!$cm->uservisible) {
                continue;
            }
            if (!has_capability('mod/forum:viewdiscussion', $cm->context, $this->viewerid)) {
                continue;
            }
            $forums[$cm->id] = $cm;
        }
        return $forums;
    }

    /**
     * Works out which discussions and replies the viewer may see in each forum.
     *
     * - open: forums where every group's discussions are visible.
     * - restricted: separate-groups forums limited to the viewer's groups (mygroups).
     * - private: forums where the viewer can read all private replies.
     * - hidden: forums where the viewer can see timed discussions outside their display period.
     * - qanda: Q and A forums where the viewer must post before seeing replies.
     *
     * @param \cm_info[] $forums Forums to include.
     * @return array {open, restricted, private, hidden, qanda, mygroups}, each a sorted list of forum or group ids.
     */
    public function get_forum_scope(array $forums): array {
        global $DB;
        $scope = ['open' => [], 'restricted' => [], 'private' => [], 'hidden' => [], 'qanda' => [], 'mygroups' => []];
        $mustpost = [];
        foreach ($forums as $cm) {
            $forumid = (int) $cm->instance;
            $separate = groups_get_activity_groupmode($cm, $this->course) == SEPARATEGROUPS;
            if ($separate && !has_capability('moodle/site:accessallgroups', $cm->context, $this->viewerid)) {
                $scope['restricted'][] = $forumid;
            } else {
                $scope['open'][] = $forumid;
            }
            if (has_capability('mod/forum:readprivatereplies', $cm->context, $this->viewerid)) {
                $scope['private'][] = $forumid;
            }
            if (has_capability('mod/forum:viewhiddentimedposts', $cm->context, $this->viewerid)) {
                $scope['hidden'][] = $forumid;
            }
            if (!has_capability('mod/forum:viewqandawithoutposting', $cm->context, $this->viewerid)) {
                $mustpost[] = $forumid;
            }
        }
        if ($mustpost) {
            // Only Q and A forums make users post first. Staff normally have the capability, so this rarely runs.
            $types = $DB->get_records_list('forum', 'id', $mustpost, '', 'id, type');
            foreach ($types as $forum) {
                if ($forum->type === 'qanda') {
                    $scope['qanda'][] = (int) $forum->id;
                }
            }
        }
        if ($scope['restricted']) {
            $mygroups = groups_get_all_groups($this->course->id, $this->viewerid, 0, 'g.id');
            $scope['mygroups'] = array_map('intval', array_keys($mygroups));
        }
        foreach ($scope as $key => $ids) {
            sort($ids);
            $scope[$key] = $ids;
        }
        return $scope;
    }

    /**
     * Returns the course groups used for colouring, sorted by name.
     *
     * Uses the course default grouping when one is set. The first
     * {@see network_builder::GROUP_SLOTS} groups get their own colour.
     *
     * @return array [{id, name, slot}]
     */
    public function get_groups(): array {
        $groups = groups_get_all_groups($this->course->id, 0, (int) ($this->course->defaultgroupingid ?? 0), 'g.id, g.name');
        foreach ($groups as $group) {
            $group->name = self::plain_text($group->name, $this->context);
        }
        \core_collator::asort_objects_by_property($groups, 'name', \core_collator::SORT_NATURAL);
        $result = [];
        foreach (array_values($groups) as $i => $group) {
            $result[] = [
                'id' => (int) $group->id,
                'name' => $group->name,
                'slot' => $i < network_builder::GROUP_SLOTS ? $i : -1,
            ];
        }
        return $result;
    }

    /**
     * Returns the first group (in the given order) each user belongs to.
     *
     * @param array $groups Groups from {@see self::get_groups()}.
     * @return int[] userid => index into $groups.
     */
    public function get_first_group_index(array $groups): array {
        global $DB;
        if (!$groups) {
            return [];
        }
        $position = [];
        foreach ($groups as $i => $group) {
            $position[$group['id']] = $i;
        }
        $result = [];
        foreach (array_chunk(array_keys($position), self::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'fg');
            $rs = $DB->get_recordset_select('groups_members', "groupid $insql", $params, '', 'id, groupid, userid');
            foreach ($rs as $row) {
                $userid = (int) $row->userid;
                $index = $position[(int) $row->groupid];
                if (!isset($result[$userid]) || $index < $result[$userid]) {
                    $result[$userid] = $index;
                }
            }
            $rs->close();
        }
        return $result;
    }

    /**
     * Returns the cohorts the viewer can filter by: those with members enrolled in the course.
     *
     * Follows Moodle's own rule for listing cohorts in a course: cohorts of the site or of the
     * course's categories, visible ones only unless the viewer has moodle/cohort:view there.
     *
     * @return string[] cohort id => name (plain text), sorted by name.
     */
    public function get_cohorts(): array {
        global $DB;
        $any = [];
        $visible = [];
        foreach ($this->context->get_parent_context_ids() as $contextid) {
            if (has_capability('moodle/cohort:view', \core\context::instance_by_id($contextid), $this->viewerid)) {
                $any[] = $contextid;
            } else {
                $visible[] = $contextid;
            }
        }
        $conditions = [];
        $params = [];
        if ($any) {
            [$insql, $inparams] = $DB->get_in_or_equal($any, SQL_PARAMS_NAMED, 'cany');
            $conditions[] = "c.contextid $insql";
            $params += $inparams;
        }
        if ($visible) {
            [$insql, $inparams] = $DB->get_in_or_equal($visible, SQL_PARAMS_NAMED, 'cvis');
            $conditions[] = "(c.visible = 1 AND c.contextid $insql)";
            $params += $inparams;
        }
        if (!$conditions) {
            return [];
        }
        [$esql, $eparams] = get_enrolled_sql($this->context, '', 0, true);
        $sql = "SELECT c.id, c.name, c.contextid
                  FROM {cohort} c
                 WHERE (" . implode(' OR ', $conditions) . ")
                   AND EXISTS (
                       SELECT 1
                         FROM {cohort_members} cm
                         JOIN ($esql) je ON je.id = cm.userid
                        WHERE cm.cohortid = c.id
                   )";
        $cohorts = $DB->get_records_sql($sql, array_merge($params, $eparams));
        $result = [];
        foreach ($cohorts as $cohort) {
            $result[(int) $cohort->id] = self::plain_text($cohort->name, \core\context::instance_by_id($cohort->contextid));
        }
        \core_collator::asort($result, \core_collator::SORT_NATURAL);
        return $result;
    }

    /**
     * Returns the ids of the roles that count as students (the site's graded roles).
     *
     * @return int[]
     */
    public static function get_student_role_ids(): array {
        global $CFG;
        if (empty($CFG->gradebookroles)) {
            return [];
        }
        $ids = array_filter(array_map('intval', explode(',', $CFG->gradebookroles)));
        sort($ids);
        return array_values(array_unique($ids));
    }

    /**
     * Returns active students: active enrolment and a student role in this course or above.
     *
     * @param int[] $roleids Student role ids.
     * @param int $groupid Only members of this group, or 0 for everyone.
     * @param int $cohortid Only members of this cohort, or 0 for everyone.
     * @return \stdClass[] Keyed by user id, with name fields.
     */
    public function get_students(array $roleids, int $groupid = 0, int $cohortid = 0): array {
        global $DB;
        if (!$roleids) {
            return [];
        }
        $cohortsql = '';
        $cohortparams = [];
        if ($cohortid) {
            $cohortsql = "AND EXISTS (
                       SELECT 1
                         FROM {cohort_members} cm
                        WHERE cm.userid = u.id
                          AND cm.cohortid = :scohort
                   )";
            $cohortparams = ['scohort' => $cohortid];
        }
        [$esql, $eparams] = get_enrolled_sql($this->context, '', $groupid, true);
        [$rolesql, $roleparams] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'srole');
        [$ctxsql, $ctxparams] = $DB->get_in_or_equal($this->context->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'sctx');
        $namefields = \core_user\fields::for_name()->get_sql('u', true);

        $sql = "SELECT u.id {$namefields->selects}
                  FROM {user} u
                  JOIN ($esql) je ON je.id = u.id
                       {$namefields->joins}
                 WHERE u.deleted = 0
                   AND EXISTS (
                       SELECT 1
                         FROM {role_assignments} ra
                        WHERE ra.userid = u.id
                          AND ra.roleid $rolesql
                          AND ra.contextid $ctxsql
                   )
                   $cohortsql";
        $params = array_merge($eparams, $namefields->params, $roleparams, $ctxparams, $cohortparams);
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Returns the replies the viewer can see, as [fromid, toid, created] rows.
     *
     * Opening posts, deleted posts, replies to deleted posts and self-replies are left out.
     * Visibility follows the forum's own rules: groups, private replies, timed discussions
     * and Q and A forums.
     *
     * @param array $scope Scope from {@see self::get_forum_scope()}.
     * @return array[] Each row is [int fromid, int toid, int created].
     */
    public function get_replies(array $scope): array {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $params = [
            'courseid' => $this->course->id,
            'viewer1' => $this->viewerid,
            'viewer2' => $this->viewerid,
        ];
        $forumconditions = [];
        if ($scope['open']) {
            [$insql, $inparams] = $DB->get_in_or_equal($scope['open'], SQL_PARAMS_NAMED, 'fopen');
            $forumconditions[] = "d.forum $insql";
            $params += $inparams;
        }
        if ($scope['restricted']) {
            [$insql, $inparams] = $DB->get_in_or_equal($scope['restricted'], SQL_PARAMS_NAMED, 'frestr');
            [$gsql, $gparams] = $DB->get_in_or_equal(array_merge([-1], $scope['mygroups']), SQL_PARAMS_NAMED, 'dgroup');
            $forumconditions[] = "(d.forum $insql AND d.groupid $gsql)";
            $params += $inparams + $gparams;
        }
        if (!$forumconditions) {
            return [];
        }
        $privatecondition = 'p.privatereplyto = 0 OR p.privatereplyto = :viewer1 OR p.userid = :viewer2';
        if ($scope['private']) {
            [$insql, $inparams] = $DB->get_in_or_equal($scope['private'], SQL_PARAMS_NAMED, 'fpriv');
            $privatecondition .= " OR d.forum $insql";
            $params += $inparams;
        }

        // Timed discussions outside their display period, as the forum's discussion list hides them.
        $extra = '';
        if (array_diff(array_merge($scope['open'], $scope['restricted']), $scope['hidden'])) {
            $extra .= " AND ((d.timestart <= :now1 AND (d.timeend = 0 OR d.timeend > :now2)) OR d.userid = :viewer3";
            $params += ['now1' => $now, 'now2' => $now, 'viewer3' => $this->viewerid];
            if ($scope['hidden']) {
                [$insql, $inparams] = $DB->get_in_or_equal($scope['hidden'], SQL_PARAMS_NAMED, 'fhidden');
                $extra .= " OR d.forum $insql";
                $params += $inparams;
            }
            $extra .= ")";
        }
        // Q and A forums show replies only to users who have posted in the discussion.
        if ($scope['qanda']) {
            [$insql, $inparams] = $DB->get_in_or_equal($scope['qanda'], SQL_PARAMS_NAMED, 'fqanda', false);
            $extra .= " AND (d.forum $insql OR EXISTS (
                           SELECT 1
                             FROM {forum_posts} vp
                            WHERE vp.discussion = d.id
                              AND vp.userid = :viewer4
                       ))";
            $params += $inparams + ['viewer4' => $this->viewerid];
        }

        $sql = "SELECT p.id, p.userid AS fromid, pp.userid AS toid, p.created
                  FROM {forum_discussions} d
                  JOIN {forum_posts} p ON p.discussion = d.id
                  JOIN {forum_posts} pp ON pp.id = p.parent
                 WHERE d.course = :courseid
                   AND (" . implode(' OR ', $forumconditions) . ")
                   AND p.deleted = 0
                   AND pp.deleted = 0
                   AND p.userid <> pp.userid
                   AND ($privatecondition)
                       $extra";
        $rows = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $rows[] = [(int) $row->fromid, (int) $row->toid, (int) $row->created];
        }
        $rs->close();
        return $rows;
    }

    /**
     * Picks the teaching staff out of a list of non-student posters.
     *
     * A poster counts as staff if they are a site administrator or hold a role other than
     * a student role in this course or a parent context. Everyone else (suspended or
     * former students, users without a role) is left out of the network.
     *
     * @param int[] $userids Posters who are not current students.
     * @param int[] $studentroleids Student role ids.
     * @return int[] Staff user ids, sorted.
     */
    public function filter_tutors(array $userids, array $studentroleids): array {
        global $CFG, $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        if (!$userids) {
            return [];
        }
        $admins = array_map('intval', explode(',', $CFG->siteadmins ?? ''));
        $tutors = array_fill_keys(array_intersect($userids, $admins), true);

        [$ctxsql, $ctxparams] = $DB->get_in_or_equal($this->context->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'tctx');
        $rolecondition = '';
        $roleparams = [];
        if ($studentroleids) {
            [$rolesql, $roleparams] = $DB->get_in_or_equal($studentroleids, SQL_PARAMS_NAMED, 'trole', false);
            $rolecondition = "AND ra.roleid $rolesql";
        }
        foreach (array_chunk($userids, self::CHUNK) as $chunk) {
            [$usql, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'tuser');
            $sql = "SELECT DISTINCT ra.userid
                      FROM {role_assignments} ra
                     WHERE ra.contextid $ctxsql
                       AND ra.userid $usql
                           $rolecondition";
            foreach ($DB->get_fieldset_sql($sql, $ctxparams + $uparams + $roleparams) as $userid) {
                $tutors[(int) $userid] = true;
            }
        }
        $result = array_keys($tutors);
        sort($result);
        return $result;
    }

    /**
     * Returns active days per user per week, from the site's internal log store.
     *
     * A day counts as active when the user did anything at the participating
     * education level in the course (viewing the course or an activity, posting,
     * submitting...). "Log in as" sessions and anonymous events are ignored.
     *
     * @param week_range $range The week window.
     * @return array|null userid => int[] active days per week index, or null when no internal log store is enabled.
     */
    public function get_active_days(week_range $range): ?array {
        global $DB;
        $readers = get_log_manager()->get_readers('\core\log\sql_internal_table_reader');
        $reader = reset($readers);
        if (!$reader) {
            return null;
        }
        $table = $reader->get_internal_log_table_name();
        $start = $range->get_window_start();
        $numweeks = $range->get_num_weeks();

        $sql = "SELECT DISTINCT l.userid, FLOOR((l.timecreated - :daybase) / 86400) AS dayno
                  FROM {{$table}} l
                 WHERE l.courseid = :courseid
                   AND l.anonymous = 0
                   AND l.edulevel = :edulevel
                   AND l.realuserid IS NULL
                   AND l.timecreated >= :tfrom
                   AND l.timecreated < :tto";
        $params = [
            'daybase' => $start,
            'courseid' => $this->course->id,
            'edulevel' => \core\event\base::LEVEL_PARTICIPATING,
            'tfrom' => $start,
            'tto' => $range->get_window_end(),
        ];
        $result = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $week = intdiv((int) $row->dayno, 7);
            if ($week < 0 || $week >= $numweeks) {
                continue;
            }
            $userid = (int) $row->userid;
            $result[$userid][$week] = ($result[$userid][$week] ?? 0) + 1;
        }
        $rs->close();
        return $result;
    }

    /**
     * Returns course visits, estimated time in the course and last access per user per week,
     * from the site's internal log store.
     *
     * The same actions count as for {@see self::get_active_days()}. A visit is a run of actions
     * with no more than $gap seconds between consecutive ones: a longer pause starts a new visit.
     * The time in the course is the sum of the pauses within visits, so a visit with a single
     * action adds no time. A visit counts in the week it starts, and each pause in the week of
     * the action that ends it.
     *
     * @param week_range $range The week window.
     * @param int $gap Longest pause between actions within one visit, in seconds.
     * @return array|null userid => {visits: int[], seconds: int[], last: int[]}, each keyed by week index
     *                    (last being the latest action's timestamp), or null when no internal log store is enabled.
     */
    public function get_visits(week_range $range, int $gap): ?array {
        global $DB;
        $readers = get_log_manager()->get_readers('\core\log\sql_internal_table_reader');
        $reader = reset($readers);
        if (!$reader) {
            return null;
        }
        $table = $reader->get_internal_log_table_name();
        $start = $range->get_window_start();
        $numweeks = $range->get_num_weeks();
        $gap = max(1, $gap);

        // LAG() gives each action the time since the same user's previous action in the window. The
        // week is a column of the inner query so the outer query can group by it on every database.
        $sql = "SELECT g.userid, g.weekno,
                       SUM(CASE WHEN g.pause IS NULL OR g.pause > :gap1 THEN 1 ELSE 0 END) AS visits,
                       SUM(CASE WHEN g.pause <= :gap2 THEN g.pause ELSE 0 END) AS seconds,
                       MAX(g.timecreated) AS lastaccess
                  FROM (
                       SELECT l.userid, l.timecreated,
                              FLOOR((l.timecreated - :weekbase) / " . WEEKSECS . ") AS weekno,
                              l.timecreated - LAG(l.timecreated) OVER (PARTITION BY l.userid ORDER BY l.timecreated) AS pause
                         FROM {{$table}} l
                        WHERE l.courseid = :courseid
                          AND l.anonymous = 0
                          AND l.edulevel = :edulevel
                          AND l.realuserid IS NULL
                          AND l.timecreated >= :tfrom
                          AND l.timecreated < :tto
                       ) g
              GROUP BY g.userid, g.weekno
              ORDER BY g.userid, g.weekno";
        $params = [
            'gap1' => $gap,
            'gap2' => $gap,
            'weekbase' => $start,
            'courseid' => $this->course->id,
            'edulevel' => \core\event\base::LEVEL_PARTICIPATING,
            'tfrom' => $start,
            'tto' => $range->get_window_end(),
        ];
        $result = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $week = (int) $row->weekno;
            if ($week < 0 || $week >= $numweeks) {
                continue;
            }
            $userid = (int) $row->userid;
            $result[$userid]['visits'][$week] = (int) $row->visits;
            $result[$userid]['seconds'][$week] = (int) $row->seconds;
            $result[$userid]['last'][$week] = (int) $row->lastaccess;
        }
        $rs->close();
        return $result;
    }

    /**
     * Formats a name for display as plain text (filters applied, no markup).
     *
     * @param string $text The raw name.
     * @param \context $context Context for filters.
     * @return string
     */
    public static function plain_text(string $text, \context $context): string {
        $formatted = format_string($text, true, ['context' => $context]);
        return html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
