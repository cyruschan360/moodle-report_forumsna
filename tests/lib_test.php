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

namespace report_forumsna;

use core\context\course as context_course;
use core\context\coursecat as context_coursecat;

#[\PHPUnit\Framework\Attributes\CoversFunction('report_forumsna_extend_navigation_category_settings')]
#[\PHPUnit\Framework\Attributes\CoversFunction('report_forumsna_extend_navigation_course')]
#[\PHPUnit\Framework\Attributes\CoversFunction('report_forumsna_page_type_list')]
#[\PHPUnit\Framework\Attributes\CoversFunction('report_forumsna_supports_logstore')]
/**
 * Tests for the plugin callbacks in lib.php, the default permissions and the cache definition.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::report_forumsna_extend_navigation_category_settings
 * @covers     ::report_forumsna_extend_navigation_course
 * @covers     ::report_forumsna_page_type_list
 * @covers     ::report_forumsna_supports_logstore
 */
final class lib_test extends \advanced_testcase {
    /**
     * Loads the callbacks.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/report/forumsna/lib.php');
        parent::setUpBeforeClass();
    }

    /**
     * Runs the navigation callback for a course and returns the node it added, if any.
     *
     * @param \stdClass $course The course.
     * @return \navigation_node|false
     */
    private function report_node(\stdClass $course) {
        $navigation = \navigation_node::create('Reports');
        report_forumsna_extend_navigation_course($navigation, $course, context_course::instance($course->id));
        return $navigation->get('report_forumsna', \navigation_node::TYPE_SETTING);
    }

    /**
     * Runs the navigation callback for a category and returns the node it added, if any.
     *
     * @param \core_course_category $category The category.
     * @return \navigation_node|false
     */
    private function category_node(\core_course_category $category) {
        $navigation = \navigation_node::create('Category');
        report_forumsna_extend_navigation_category_settings($navigation, context_coursecat::instance($category->id));
        return $navigation->get('report_forumsna', \navigation_node::TYPE_SETTING);
    }

    /**
     * Teachers get a link to the report in the course reports; students do not.
     */
    public function test_extend_navigation_course(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();

        $this->setUser($gen->create_and_enrol($course, 'editingteacher'));
        $node = $this->report_node($course);
        $this->assertInstanceOf(\navigation_node::class, $node);
        $this->assertSame(get_string('pluginname', 'report_forumsna'), $node->text);
        $this->assertSame(
            (new \core\url('/report/forumsna/index.php', ['id' => $course->id]))->out(false),
            $node->action->out(false)
        );

        $this->setUser($gen->create_and_enrol($course, 'student'));
        $this->assertFalse($this->report_node($course));
    }

    /**
     * The site home is not a course: no link, even for an administrator.
     */
    public function test_extend_navigation_site_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertFalse($this->report_node(get_site()));
    }

    /**
     * A prohibit override in the course removes the link.
     */
    public function test_extend_navigation_course_prohibited(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $this->setUser($gen->create_and_enrol($course, 'teacher'));
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('report/forumsna:view', CAP_PROHIBIT, $roleid, context_course::instance($course->id)->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertFalse($this->report_node($course));
    }

    /**
     * By default, teachers, non-editing teachers and managers can view the report; students and guests cannot.
     */
    public function test_view_capability_defaults(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $context = context_course::instance($course->id);
        $manager = $gen->create_user();
        $gen->role_assign('manager', $manager->id, context_coursecat::instance($course->category)->id);

        $allowed = [
            'editing teacher' => $gen->create_and_enrol($course, 'editingteacher'),
            'non-editing teacher' => $gen->create_and_enrol($course, 'teacher'),
            'category manager' => $manager,
        ];
        foreach ($allowed as $who => $user) {
            $this->assertTrue(has_capability('report/forumsna:view', $context, $user), $who);
        }

        $refused = [
            'student' => $gen->create_and_enrol($course, 'student'),
            'user not enrolled' => $gen->create_user(),
            'guest' => guest_user(),
        ];
        foreach ($refused as $who => $user) {
            $this->assertFalse(has_capability('report/forumsna:view', $context, $user), $who);
        }
    }

    /**
     * Managers get a link to the category overview in the category's navigation; teachers of its courses do not.
     */
    public function test_extend_navigation_category_settings(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $course = $gen->create_course(['category' => $category->id]);

        $manager = $gen->create_user();
        $gen->role_assign('manager', $manager->id, context_coursecat::instance($category->id)->id);
        $this->setUser($manager);
        $node = $this->category_node($category);
        $this->assertInstanceOf(\navigation_node::class, $node);
        $this->assertSame(get_string('pluginname', 'report_forumsna'), $node->text);
        $this->assertSame(
            (new \core\url('/report/forumsna/category.php', ['id' => $category->id]))->out(false),
            $node->action->out(false)
        );

        $this->setUser($gen->create_and_enrol($course, 'editingteacher'));
        $this->assertFalse($this->category_node($category));
    }

    /**
     * By default, only managers can view the category overview: teachers see their own courses' reports.
     */
    public function test_viewcategory_capability_defaults(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $context = context_coursecat::instance($category->id);
        $course = $gen->create_course(['category' => $category->id]);

        $categorymanager = $gen->create_user();
        $gen->role_assign('manager', $categorymanager->id, $context->id);
        $sitemanager = $gen->create_user();
        $gen->role_assign('manager', $sitemanager->id, \core\context\system::instance()->id);
        $this->assertTrue(has_capability('report/forumsna:viewcategory', $context, $categorymanager));
        $this->assertTrue(has_capability('report/forumsna:viewcategory', $context, $sitemanager));

        $coursecreator = $gen->create_user();
        $gen->role_assign('coursecreator', $coursecreator->id, $context->id);
        $refused = [
            'editing teacher' => $gen->create_and_enrol($course, 'editingteacher'),
            'non-editing teacher' => $gen->create_and_enrol($course, 'teacher'),
            'course creator' => $coursecreator,
            'student' => $gen->create_and_enrol($course, 'student'),
        ];
        foreach ($refused as $who => $user) {
            $this->assertFalse(has_capability('report/forumsna:viewcategory', $context, $user), $who);
        }
    }

    /**
     * Every cache area has a name for the cache administration page, and the network cache is shared by all users.
     */
    public function test_cache_definitions(): void {
        global $CFG;
        $definitions = [];
        require($CFG->dirroot . '/report/forumsna/db/caches.php');
        $this->assertArrayHasKey('network', $definitions);
        foreach (array_keys($definitions) as $area) {
            $this->assertTrue(get_string_manager()->string_exists('cachedef_' . $area, 'report_forumsna'), $area);
        }
        $this->assertSame(\cache_store::MODE_APPLICATION, $definitions['network']['mode']);
        $this->assertTrue($definitions['network']['simplekeys']);
    }

    /**
     * Block placement offers the report's page types.
     */
    public function test_page_type_list(): void {
        $types = report_forumsna_page_type_list('report-forumsna-index', null, null);
        $this->assertSame(
            ['*', 'report-*', 'report-forumsna-*', 'report-forumsna-index', 'report-forumsna-category'],
            array_keys($types)
        );
        foreach ($types as $type => $label) {
            $this->assertNotEmpty($label, $type);
        }
    }

    /**
     * Only internal log stores (whose table the report can query) are supported.
     */
    public function test_supports_logstore(): void {
        $this->resetAfterTest();
        $manager = get_log_manager();
        $this->assertTrue(report_forumsna_supports_logstore(new \logstore_standard\log\store($manager)));
        $this->assertFalse(report_forumsna_supports_logstore(new \stdClass()));

        // The log manager asks every installed store: the external database store reads but is not internal.
        $supported = $manager->get_supported_logstores('report_forumsna');
        $this->assertArrayHasKey('logstore_standard', $supported);
        $this->assertArrayNotHasKey('logstore_database', $supported);
    }
}
