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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\subscriptions::class)]
/**
 * Tests for the weekly summary subscriptions.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\local\subscriptions
 */
final class subscriptions_test extends \advanced_testcase {
    /**
     * People subscribe and unsubscribe course by course; doing either twice changes nothing.
     */
    public function test_subscribe_and_unsubscribe(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1735689600);
        $gen = $this->getDataGenerator();
        $course1 = $gen->create_course();
        $course2 = $gen->create_course();
        $user = $gen->create_user();

        $this->assertFalse(subscriptions::is_subscribed($user->id, $course1->id));
        subscriptions::subscribe($user->id, $course1->id);
        $clock->bump(60);
        subscriptions::subscribe($user->id, $course1->id);
        $this->assertTrue(subscriptions::is_subscribed($user->id, $course1->id));
        $this->assertFalse(subscriptions::is_subscribed($user->id, $course2->id));
        $this->assertSame(1, $DB->count_records(subscriptions::TABLE));
        // Subscribing again keeps the first subscription and its time.
        $this->assertEquals(1735689600, $DB->get_field(subscriptions::TABLE, 'timecreated', ['userid' => $user->id]));

        subscriptions::unsubscribe($user->id, $course1->id);
        subscriptions::unsubscribe($user->id, $course1->id);
        $this->assertFalse(subscriptions::is_subscribed($user->id, $course1->id));
        $this->assertSame(0, $DB->count_records(subscriptions::TABLE));
    }

    /**
     * A course's or a person's subscriptions can be deleted together, leaving the rest.
     */
    public function test_delete_for_course_and_user(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course1 = $gen->create_course();
        $course2 = $gen->create_course();
        $user1 = $gen->create_user();
        $user2 = $gen->create_user();
        foreach ([$user1, $user2] as $user) {
            foreach ([$course1, $course2] as $course) {
                subscriptions::subscribe($user->id, $course->id);
            }
        }

        subscriptions::delete_for_course($course1->id);
        $this->assertFalse(subscriptions::is_subscribed($user1->id, $course1->id));
        $this->assertFalse(subscriptions::is_subscribed($user2->id, $course1->id));
        $this->assertTrue(subscriptions::is_subscribed($user1->id, $course2->id));

        subscriptions::delete_for_user($user1->id);
        $this->assertFalse(subscriptions::is_subscribed($user1->id, $course2->id));
        $this->assertTrue(subscriptions::is_subscribed($user2->id, $course2->id));
    }
}
