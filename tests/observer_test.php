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

use report_forumsna\local\subscriptions;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\observer::class)]
/**
 * Tests for the event observers.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\observer
 */
final class observer_test extends \advanced_testcase {
    /**
     * Deleting a course deletes the subscriptions to its summary.
     */
    public function test_course_deleted(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $other = $gen->create_course();
        $user = $gen->create_user();
        subscriptions::subscribe($user->id, $course->id);
        subscriptions::subscribe($user->id, $other->id);

        delete_course($course, false);
        $this->assertFalse(subscriptions::is_subscribed($user->id, $course->id));
        $this->assertTrue(subscriptions::is_subscribed($user->id, $other->id));
    }

    /**
     * Deleting a person deletes their subscriptions.
     */
    public function test_user_deleted(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $user = $gen->create_user();
        $other = $gen->create_user();
        subscriptions::subscribe($user->id, $course->id);
        subscriptions::subscribe($other->id, $course->id);

        delete_user($user);
        $this->assertFalse(subscriptions::is_subscribed($user->id, $course->id));
        $this->assertTrue(subscriptions::is_subscribed($other->id, $course->id));
    }
}
