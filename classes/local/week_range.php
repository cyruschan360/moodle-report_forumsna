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
 * The window of course weeks the report covers.
 *
 * Weeks run from the course start date. The window ends at the course end date
 * if there is one, otherwise at the current time, and is capped to the latest
 * {@see self::MAX_WEEKS} weeks.
 *
 * @package    report_forumnetwork
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class week_range {
    /** @var int Most weeks the slider can show. */
    public const MAX_WEEKS = 52;

    /** @var int Timestamp at which week index 0 starts. */
    private int $windowstart;

    /** @var int Number of weeks in the window. */
    private int $numweeks;

    /** @var int Number of course weeks before the window (when capped). */
    private int $offset;

    /** @var int Week the slider starts on, 1-based. */
    private int $currentweek;

    /**
     * Constructor.
     *
     * @param int $windowstart Timestamp at which week index 0 starts.
     * @param int $numweeks Number of weeks, at least 1.
     * @param int $offset Number of course weeks before the window.
     * @param int $currentweek Week the slider starts on, 1-based.
     */
    public function __construct(int $windowstart, int $numweeks, int $offset, int $currentweek) {
        $this->windowstart = $windowstart;
        $this->numweeks = max(1, $numweeks);
        $this->offset = max(0, $offset);
        $this->currentweek = min(max(1, $currentweek), $this->numweeks);
    }

    /**
     * Builds the week window for a course.
     *
     * @param \stdClass $course Course record with startdate, enddate and timecreated.
     * @param int $now Current timestamp.
     * @param int $maxweeks Most weeks to include.
     * @return self
     */
    public static function for_course(\stdClass $course, int $now, int $maxweeks = self::MAX_WEEKS): self {
        $start = (int) ($course->startdate ?? 0);
        if ($start <= 0) {
            $start = (int) ($course->timecreated ?? 0);
        }
        if ($start <= 0) {
            $start = $now;
        }
        $enddate = (int) ($course->enddate ?? 0);
        $end = $enddate > $start ? $enddate : max($now, $start + 1);

        $total = max(1, (int) ceil(($end - $start) / WEEKSECS));
        $reference = min(max($now, $start), $end - 1);
        $current = min(intdiv($reference - $start, WEEKSECS), $total - 1);

        $offset = 0;
        $maxweeks = max(1, $maxweeks);
        if ($total > $maxweeks) {
            // Keep the latest weeks up to the current one.
            $offset = min($total - $maxweeks, max(0, $current - $maxweeks + 1));
            $total = $maxweeks;
            $current -= $offset;
        }

        return new self($start + $offset * WEEKSECS, $total, $offset, $current + 1);
    }

    /**
     * Returns the 0-based week index of a timestamp, clamped to the window.
     *
     * Activity before the window counts in the first week and activity after it in the last,
     * so "up to week N" always includes everything that happened before that week ended.
     *
     * @param int $timestamp Unix timestamp.
     * @return int
     */
    public function week_index(int $timestamp): int {
        if ($timestamp <= $this->windowstart) {
            return 0;
        }
        return min(intdiv($timestamp - $this->windowstart, WEEKSECS), $this->numweeks - 1);
    }

    /**
     * Returns the timestamp at which the window starts.
     *
     * @return int
     */
    public function get_window_start(): int {
        return $this->windowstart;
    }

    /**
     * Returns the timestamp at which the window ends (exclusive).
     *
     * @return int
     */
    public function get_window_end(): int {
        return $this->windowstart + $this->numweeks * WEEKSECS;
    }

    /**
     * Returns the number of weeks in the window.
     *
     * @return int
     */
    public function get_num_weeks(): int {
        return $this->numweeks;
    }

    /**
     * Returns how many course weeks come before the window.
     *
     * @return int
     */
    public function get_offset(): int {
        return $this->offset;
    }

    /**
     * Returns the week the slider starts on, 1-based.
     *
     * @return int
     */
    public function get_current_week(): int {
        return $this->currentweek;
    }

    /**
     * Returns the start date of each week, formatted for the current user.
     *
     * @return string[]
     */
    public function get_labels(): array {
        $format = get_string('strftimedateshort', 'langconfig');
        $labels = [];
        for ($i = 0; $i < $this->numweeks; $i++) {
            $labels[] = userdate($this->windowstart + $i * WEEKSECS, $format);
        }
        return $labels;
    }
}
