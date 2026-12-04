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

/**
 * The rule that decides which students are flagged for a check-in.
 *
 * A student is flagged when they are connected to this many people or fewer,
 * or were active on this many days or fewer over the last few weeks.
 *
 * @package    report_forumnetwork
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class thresholds {
    /** @var int Flag students with this many connections or fewer. */
    public readonly int $connections;

    /** @var int Flag students with this many active days or fewer in the window. */
    public readonly int $activedays;

    /** @var int Number of weeks the activity window covers. */
    public readonly int $window;

    /**
     * Constructor. Values are clamped to the ranges the settings page offers.
     *
     * @param int $connections Connection threshold, 0-10.
     * @param int $activedays Active-day threshold, 0-20.
     * @param int $window Activity window in weeks, 1-8.
     */
    public function __construct(int $connections = 2, int $activedays = 2, int $window = 3) {
        $this->connections = min(max(0, $connections), 10);
        $this->activedays = min(max(0, $activedays), 20);
        $this->window = min(max(1, $window), 8);
    }

    /**
     * Reads the thresholds from the plugin settings.
     *
     * @return self
     */
    public static function from_config(): self {
        $config = get_config('report_forumnetwork');
        return new self(
            (int) ($config->connectionthreshold ?? 2),
            (int) ($config->activitythreshold ?? 2),
            (int) ($config->activitywindow ?? 3)
        );
    }

    /**
     * Returns the thresholds in the shape the JavaScript expects.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'connections' => $this->connections,
            'activedays' => $this->activedays,
            'window' => $this->window,
        ];
    }
}
