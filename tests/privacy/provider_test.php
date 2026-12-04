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

namespace report_forumnetwork\privacy;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumnetwork\privacy\provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    report_forumnetwork
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumnetwork\privacy\provider
 */
final class provider_test extends \advanced_testcase {
    /**
     * The plugin stores no personal data and explains why.
     */
    public function test_null_provider(): void {
        $this->assertInstanceOf(\core_privacy\local\metadata\null_provider::class, new provider());
        $reason = provider::get_reason();
        $this->assertTrue(get_string_manager()->string_exists($reason, 'report_forumnetwork'));
        $this->assertNotEmpty(get_string($reason, 'report_forumnetwork'));
    }
}
