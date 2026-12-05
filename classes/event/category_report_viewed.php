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
 * Event triggered when the Forum SNA overview of a category is viewed or downloaded.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string show: Which courses were shown: current or all.
 *      - string dataformat: The file format of a download, such as csv, or empty when viewed.
 * }
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class category_report_viewed extends \core\event\base {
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
        return get_string('eventcategoryreportviewed', 'report_forumsna');
    }

    /**
     * Returns a description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $format = s($this->other['dataformat']);
        $action = $format === '' ? 'viewed' : "downloaded, as '$format',";
        return "The user with id '$this->userid' $action the Forum SNA overview " .
            "of the course category with id '$this->contextinstanceid'.";
    }

    /**
     * Returns the URL of the overview.
     *
     * @return \core\url
     */
    public function get_url() {
        return new \core\url('/report/forumsna/category.php', [
            'id' => $this->contextinstanceid,
            'show' => $this->other['show'],
        ]);
    }

    /**
     * Validates the event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_COURSECAT) {
            throw new \coding_exception('Context level must be CONTEXT_COURSECAT.');
        }
        foreach (['show', 'dataformat'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '$key' value must be set in other.");
            }
        }
    }

    /**
     * Maps ids in "other" for backup and restore of logs: there are none.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return [];
    }
}
