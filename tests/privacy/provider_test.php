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

use core\context\course as context_course;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use report_forumsna\local\subscriptions;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\privacy\provider::class)]
/**
 * Tests for the privacy provider: subscriptions to the weekly summary are the only data stored.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass First course. */
    private \stdClass $course1;

    /** @var \stdClass Second course. */
    private \stdClass $course2;

    /** @var \stdClass Subscribed to both courses. */
    private \stdClass $teacher1;

    /** @var \stdClass Subscribed to the first course only. */
    private \stdClass $teacher2;

    /**
     * Creates two courses and two subscribed teachers.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course1 = $gen->create_course();
        $this->course2 = $gen->create_course();
        $this->teacher1 = $gen->create_user();
        $this->teacher2 = $gen->create_user();
        subscriptions::subscribe($this->teacher1->id, $this->course1->id);
        subscriptions::subscribe($this->teacher1->id, $this->course2->id);
        subscriptions::subscribe($this->teacher2->id, $this->course1->id);
    }

    /**
     * The metadata describes the table and the messages, with strings for every field.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('report_forumsna'))->get_collection();
        $this->assertCount(2, $items);

        $table = $items[0];
        $this->assertInstanceOf(\core_privacy\local\metadata\types\database_table::class, $table);
        $this->assertSame(subscriptions::TABLE, $table->get_name());
        $this->assertSame(['userid', 'courseid', 'timecreated'], array_keys($table->get_privacy_fields()));
        $strings = array_merge([$table->get_summary()], array_values($table->get_privacy_fields()));

        $link = $items[1];
        $this->assertInstanceOf(\core_privacy\local\metadata\types\subsystem_link::class, $link);
        $this->assertSame('core_message', $link->get_name());
        $strings[] = $link->get_summary();

        foreach ($strings as $identifier) {
            $this->assertTrue(get_string_manager()->string_exists($identifier, 'report_forumsna'), $identifier);
        }
    }

    /**
     * A person's contexts are the courses they subscribed to.
     */
    public function test_get_contexts_for_userid(): void {
        $contexts = provider::get_contexts_for_userid($this->teacher1->id)->get_contextids();
        sort($contexts);
        $expected = [context_course::instance($this->course1->id)->id, context_course::instance($this->course2->id)->id];
        sort($expected);
        $this->assertEquals($expected, $contexts);

        $this->assertEmpty(provider::get_contexts_for_userid($this->getDataGenerator()->create_user()->id)->get_contextids());
    }

    /**
     * A course's users are its subscribers; other contexts have none.
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist(context_course::instance($this->course1->id), 'report_forumsna');
        provider::get_users_in_context($userlist);
        $userids = $userlist->get_userids();
        sort($userids);
        $this->assertEquals([$this->teacher1->id, $this->teacher2->id], $userids);

        $userlist = new userlist(\core\context\system::instance(), 'report_forumsna');
        provider::get_users_in_context($userlist);
        $this->assertEmpty($userlist->get_userids());
    }

    /**
     * Exporting gives each subscription in its course, with the time it was made.
     */
    public function test_export_user_data(): void {
        global $DB;
        $time = (int) $DB->get_field(subscriptions::TABLE, 'timecreated', [
            'userid' => $this->teacher1->id,
            'courseid' => $this->course1->id,
        ]);
        $context1 = context_course::instance($this->course1->id);
        $context2 = context_course::instance($this->course2->id);
        $this->export_context_data_for_user($this->teacher1->id, $context1, 'report_forumsna');

        $writer = writer::with_context($context1);
        $this->assertTrue($writer->has_any_data());
        $data = $writer->get_data([get_string('privacy:path', 'report_forumsna')]);
        $this->assertEquals(\core_privacy\local\request\transform::yesno(true), $data->subscribed);
        $this->assertEquals(\core_privacy\local\request\transform::datetime($time), $data->timecreated);
        $this->assertFalse(writer::with_context($context2)->has_any_data());
    }

    /**
     * Deleting in a course removes all of its subscriptions, and nothing else.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        provider::delete_data_for_all_users_in_context(context_course::instance($this->course1->id));
        $this->assertFalse(subscriptions::is_subscribed($this->teacher1->id, $this->course1->id));
        $this->assertFalse(subscriptions::is_subscribed($this->teacher2->id, $this->course1->id));
        $this->assertTrue(subscriptions::is_subscribed($this->teacher1->id, $this->course2->id));

        provider::delete_data_for_all_users_in_context(\core\context\system::instance());
        $this->assertTrue(subscriptions::is_subscribed($this->teacher1->id, $this->course2->id));
    }

    /**
     * Deleting a person's data removes their subscriptions in the approved courses only.
     */
    public function test_delete_data_for_user(): void {
        $contextlist = new approved_contextlist($this->teacher1, 'report_forumsna', [
            context_course::instance($this->course1->id)->id,
        ]);
        provider::delete_data_for_user($contextlist);
        $this->assertFalse(subscriptions::is_subscribed($this->teacher1->id, $this->course1->id));
        $this->assertTrue(subscriptions::is_subscribed($this->teacher1->id, $this->course2->id));
        $this->assertTrue(subscriptions::is_subscribed($this->teacher2->id, $this->course1->id));
    }

    /**
     * Deleting some people's data in a course removes theirs only.
     */
    public function test_delete_data_for_users(): void {
        $context = context_course::instance($this->course1->id);
        provider::delete_data_for_users(new approved_userlist($context, 'report_forumsna', [$this->teacher1->id]));
        $this->assertFalse(subscriptions::is_subscribed($this->teacher1->id, $this->course1->id));
        $this->assertTrue(subscriptions::is_subscribed($this->teacher2->id, $this->course1->id));
        $this->assertTrue(subscriptions::is_subscribed($this->teacher1->id, $this->course2->id));

        // An empty list, or a context other than a course, changes nothing.
        provider::delete_data_for_users(new approved_userlist($context, 'report_forumsna', []));
        provider::delete_data_for_users(new approved_userlist(
            \core\context\system::instance(),
            'report_forumsna',
            [$this->teacher2->id]
        ));
        $this->assertTrue(subscriptions::is_subscribed($this->teacher2->id, $this->course1->id));
    }
}
