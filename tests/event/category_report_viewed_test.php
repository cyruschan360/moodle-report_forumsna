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

use core\context\coursecat as context_coursecat;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\event\category_report_viewed::class)]
/**
 * Tests for the category overview viewed event.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\event\category_report_viewed
 */
final class category_report_viewed_test extends \advanced_testcase {
    /**
     * Triggering the event records who viewed or downloaded which category's overview.
     */
    public function test_event(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $context = context_coursecat::instance($category->id);
        $manager = $gen->create_user();
        $this->setUser($manager);

        $sink = $this->redirectEvents();
        category_report_viewed::create(['context' => $context, 'other' => ['show' => 'all', 'dataformat' => '']])->trigger();
        category_report_viewed::create(['context' => $context, 'other' => ['show' => 'current', 'dataformat' => 'excel']])
            ->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(2, $events);
        [$viewed, $downloaded] = $events;
        $this->assertInstanceOf(category_report_viewed::class, $viewed);
        $this->assertEquals($context->id, $viewed->contextid);
        $this->assertEquals($manager->id, $viewed->userid);
        $this->assertSame('r', $viewed->crud);
        $this->assertSame(\core\event\base::LEVEL_TEACHING, $viewed->edulevel);
        $this->assertSame(get_string('eventcategoryreportviewed', 'report_forumsna'), category_report_viewed::get_name());
        $this->assertStringContainsString(' viewed ', $viewed->get_description());
        $this->assertStringContainsString("'{$category->id}'", $viewed->get_description());
        $this->assertStringContainsString("downloaded, as 'excel'", $downloaded->get_description());
        $this->assertSame(
            (new \core\url('/report/forumsna/category.php', ['id' => $category->id, 'show' => 'all']))->out(false),
            $viewed->get_url()->out(false)
        );
        $this->assertEventContextNotUsed($viewed);
        $this->assertDebuggingNotCalled();
    }

    /**
     * The event belongs to a category, and needs what was shown and in which format.
     */
    public function test_invalid(): void {
        $this->resetAfterTest();
        $context = context_coursecat::instance($this->getDataGenerator()->create_category()->id);
        try {
            category_report_viewed::create(['context' => $context, 'other' => ['show' => 'all']]);
            $this->fail('An exception was expected.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString("The 'dataformat' value must be set in other.", $e->getMessage());
        }
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('Context level must be CONTEXT_COURSECAT.');
        category_report_viewed::create([
            'context' => \core\context\system::instance(),
            'other' => ['show' => 'all', 'dataformat' => ''],
        ]);
    }
}
