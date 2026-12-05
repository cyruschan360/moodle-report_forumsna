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

namespace report_forumsna\event;

/**
 * Event triggered when the Forum SNA table of a course is downloaded.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int groupid: Group the report was filtered to (0 for all).
 *      - int forumid: Course module id of the forum filter (0 for all forums).
 *      - int cohortid: Cohort the report was filtered to (0 for all).
 *      - int week: Course week number the table was downloaded for.
 *      - string dataformat: The file format, such as csv.
 * }
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_downloaded extends \core\event\base {
    /**
     * Initialise the event data.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Returns the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventreportdownloaded', 'report_forumsna');
    }

    /**
     * Returns a description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $week = (int) $this->other['week'];
        $format = s($this->other['dataformat']);
        return "The user with id '$this->userid' downloaded the Forum SNA table for week $week " .
            "of the course with id '$this->courseid', as '$format'.";
    }

    /**
     * Returns the URL of the report.
     *
     * @return \core\url
     */
    public function get_url() {
        $params = ['id' => $this->courseid];
        if (!empty($this->other['forumid'])) {
            $params['forum'] = $this->other['forumid'];
        }
        if (!empty($this->other['cohortid'])) {
            $params['cohort'] = $this->other['cohortid'];
        }
        return new \core\url('/report/forumsna/index.php', $params);
    }

    /**
     * Validates the event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_COURSE) {
            throw new \coding_exception('Context level must be CONTEXT_COURSE.');
        }
        foreach (['groupid', 'forumid', 'cohortid', 'week', 'dataformat'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '$key' value must be set in other.");
            }
        }
    }

    /**
     * Maps ids in "other" for backup and restore of logs.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return [
            'groupid' => ['db' => 'groups', 'restore' => 'group'],
            'forumid' => ['db' => 'course_modules', 'restore' => 'course_module'],
            // Cohorts belong to the site, not the course, so a restored log keeps the id as it was.
            'cohortid' => ['db' => 'cohort', 'restore' => self::NOT_MAPPED],
        ];
    }
}
