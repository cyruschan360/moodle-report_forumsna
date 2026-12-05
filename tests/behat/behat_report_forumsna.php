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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat steps for the Forum SNA report.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_report_forumsna extends behat_base {
    /**
     * Resolves the report pages: "I am on the "Course 1" "report_forumsna > Course" page" for a course,
     * and "I am on the "CAT1" "report_forumsna > Category" page" for a category's overview.
     *
     * @param string $page Page type.
     * @param string $identifier Course full name, short name or id number; or category id number.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $page, string $identifier): moodle_url {
        switch (strtolower($page)) {
            case 'course':
                return new moodle_url('/report/forumsna/index.php', ['id' => $this->get_course_id($identifier)]);
            case 'category':
                return new moodle_url('/report/forumsna/category.php', ['id' => $this->get_category_id($identifier)]);
            default:
                throw new Exception("Unrecognised page type '{$page}'");
        }
    }

    /**
     * Waits until the report's diagram is ready.
     *
     * @Given /^the forum network diagram is ready$/
     */
    public function the_forum_network_diagram_is_ready(): void {
        $this->ensure_element_exists('.report-forumsna.rfn-ready', 'css_element');
    }

    /**
     * Moves the week slider, as a user dragging it would.
     *
     * @When /^I set the forum network week to "(?P<week>\d+)"$/
     * @param string $week The week to show.
     */
    public function i_set_the_forum_network_week_to(string $week): void {
        $week = (int) $week;
        $this->getSession()->executeScript("(function() {
            var slider = document.querySelector('.report-forumsna [data-action=\"week\"]');
            slider.value = '{$week}';
            slider.dispatchEvent(new Event('input', {bubbles: true}));
            slider.dispatchEvent(new Event('change', {bubbles: true}));
        })();");
        $this->wait_for_pending_js();
    }
}
