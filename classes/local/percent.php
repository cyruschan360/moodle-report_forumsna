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

/**
 * Formats percentages the same way everywhere, and as formatPercent() in amd/src/stats.js does.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class percent {
    /**
     * Formats a percentage for display: one decimal place below 10, none from 10 up, in the user's language.
     *
     * @param float $value The value in percent, already rounded to one decimal place.
     * @return string For example "4.5%" or "50%".
     */
    public static function format(float $value): string {
        return get_string('percentvalue', 'report_forumsna', format_float($value, $value < 10 ? 1 : 0));
    }
}
