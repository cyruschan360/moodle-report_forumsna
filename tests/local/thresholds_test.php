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

namespace report_forumnetwork\local;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumnetwork\local\thresholds::class)]
/**
 * Tests for the flagging rule.
 *
 * @package    report_forumnetwork
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumnetwork\local\thresholds
 */
final class thresholds_test extends \advanced_testcase {
    /**
     * The defaults match the settings page: two connections, two active days, three weeks.
     */
    public function test_defaults(): void {
        $thresholds = new thresholds();
        $this->assertSame(['connections' => 2, 'activedays' => 2, 'window' => 3], $thresholds->to_array());
    }

    /**
     * Data provider for {@see test_constructor_clamps}.
     *
     * @return array
     */
    public static function clamp_provider(): array {
        return [
            'in range' => [[5, 10, 4], [5, 10, 4]],
            'lowest allowed values' => [[0, 0, 1], [0, 0, 1]],
            'highest allowed values' => [[10, 20, 8], [10, 20, 8]],
            'just below the range' => [[-1, -1, 0], [0, 0, 1]],
            'just above the range' => [[11, 21, 9], [10, 20, 8]],
            'extreme values' => [[PHP_INT_MIN, PHP_INT_MAX, PHP_INT_MIN], [0, 20, 1]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('clamp_provider')]
    /**
     * Values are clamped to the ranges the settings page offers.
     *
     * @dataProvider clamp_provider
     * @param int[] $input Connections, active days and window passed to the constructor.
     * @param int[] $expected The values kept.
     */
    public function test_constructor_clamps(array $input, array $expected): void {
        $thresholds = new thresholds(...$input);
        $this->assertSame($expected, [$thresholds->connections, $thresholds->activedays, $thresholds->window]);
        $this->assertSame(array_combine(['connections', 'activedays', 'window'], $expected), $thresholds->to_array());
    }

    /**
     * The rule is read from the plugin settings, with defaults for missing values and clamping for bad ones.
     */
    public function test_from_config(): void {
        $this->resetAfterTest();

        // The defaults are installed with the plugin.
        $this->assertSame(['connections' => 2, 'activedays' => 2, 'window' => 3], thresholds::from_config()->to_array());

        set_config('connectionthreshold', 4, 'report_forumnetwork');
        set_config('activitythreshold', 0, 'report_forumnetwork');
        set_config('activitywindow', 8, 'report_forumnetwork');
        $this->assertSame(['connections' => 4, 'activedays' => 0, 'window' => 8], thresholds::from_config()->to_array());

        // Settings that were never saved fall back to the defaults.
        foreach (['connectionthreshold', 'activitythreshold', 'activitywindow'] as $name) {
            unset_config($name, 'report_forumnetwork');
        }
        $this->assertSame(['connections' => 2, 'activedays' => 2, 'window' => 3], thresholds::from_config()->to_array());

        // Values the settings page cannot produce (set from the command line, say) are kept in range.
        set_config('connectionthreshold', 99, 'report_forumnetwork');
        set_config('activitythreshold', -3, 'report_forumnetwork');
        set_config('activitywindow', 'abc', 'report_forumnetwork');
        $this->assertSame(['connections' => 10, 'activedays' => 0, 'window' => 1], thresholds::from_config()->to_array());
    }

    /**
     * The rule cannot be changed once made, so a cached network never sees a half-updated rule.
     */
    public function test_immutable(): void {
        $thresholds = new thresholds();
        $this->expectException(\Error::class);
        $thresholds->connections = 5;
    }
}
