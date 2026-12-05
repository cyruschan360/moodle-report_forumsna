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
 * The headline figures of a course's network at one week, and the students flagged for a check-in.
 *
 * Used by the category overview and the weekly summaries. No database access.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_summary {
    /** @var int Number of students. */
    private int $students;

    /** @var int Number of connected pairs. */
    private int $connections;

    /** @var float Density in percent. */
    private float $density;

    /** @var array[] Flagged students, see {@see self::get_flagged()}. */
    private array $flagged;

    /** @var int The week shown, as a course week number. */
    private int $week;

    /** @var bool Whether active-day data is available. */
    private bool $hasactivity;

    /** @var array The flagging rule: {connections, activedays, window}. */
    private array $thresholds;

    /**
     * Constructor: use {@see self::from_network()}.
     *
     * @param int $students Number of students.
     * @param int $connections Number of connected pairs.
     * @param float $density Density in percent.
     * @param array $flagged Flagged students.
     * @param int $week Course week number.
     * @param bool $hasactivity Whether active-day data is available.
     * @param array $thresholds The flagging rule.
     */
    private function __construct(
        int $students,
        int $connections,
        float $density,
        array $flagged,
        int $week,
        bool $hasactivity,
        array $thresholds
    ) {
        $this->students = $students;
        $this->connections = $connections;
        $this->density = $density;
        $this->flagged = $flagged;
        $this->week = $week;
        $this->hasactivity = $hasactivity;
        $this->thresholds = $thresholds;
    }

    /**
     * Summarises a network at a week.
     *
     * @param array $network The network from {@see report::get_network()}.
     * @param int|null $week Week within the window, 1-based; null for the network's current week.
     * @return self
     */
    public static function from_network(array $network, ?int $week = null): self {
        $week = min(max(1, $week ?? (int) $network['weeks']['current']), (int) $network['weeks']['count']);
        $stats = network_builder::compute_stats($network, $week);
        $thresholds = $network['thresholds'];
        $hasactivity = !empty($network['activity']);

        $students = 0;
        $flagged = [];
        foreach ($network['nodes'] as $i => $node) {
            if (!empty($node['tutor'])) {
                continue;
            }
            $students++;
            $s = $stats['pernode'][$i];
            if (!$s['flagged']) {
                continue;
            }
            $flagged[] = [
                'id' => (int) ($node['id'] ?? 0),
                'name' => $node['name'],
                'groupname' => student_table::group_name($network, $node),
                'degree' => $s['degree'],
                'recent' => $s['recent'],
                'fewconnections' => $s['degree'] <= (int) $thresholds['connections'],
                'fewactivedays' => $hasactivity && $s['recent'] <= (int) $thresholds['activedays'],
            ];
        }

        return new self(
            $students,
            $stats['connections'],
            $stats['density'],
            $flagged,
            (int) $network['weeks']['offset'] + $week,
            $hasactivity,
            $thresholds
        );
    }

    /**
     * Returns the number of students.
     *
     * @return int
     */
    public function get_students(): int {
        return $this->students;
    }

    /**
     * Returns the number of connected pairs.
     *
     * @return int
     */
    public function get_connections(): int {
        return $this->connections;
    }

    /**
     * Returns the density in percent.
     *
     * @return float
     */
    public function get_density(): float {
        return $this->density;
    }

    /**
     * Returns the number of flagged students.
     *
     * @return int
     */
    public function get_flagged_count(): int {
        return count($this->flagged);
    }

    /**
     * Returns the share of students flagged, in percent, rounded half up to one decimal place as the density is.
     *
     * @return float
     */
    public function get_flagged_share(): float {
        if (!$this->students) {
            return 0.0;
        }
        return (float) (intdiv(2000 * count($this->flagged) + $this->students, 2 * $this->students) / 10);
    }

    /**
     * Returns the flagged students, in the network's order (by group, then name).
     *
     * @return array[] [{id, name, groupname, degree, recent, fewconnections, fewactivedays}]: the user id, display name,
     *                 group name, peer connections, active days in the window, and which rules flagged them.
     */
    public function get_flagged(): array {
        return $this->flagged;
    }

    /**
     * Returns the week shown, as a course week number.
     *
     * @return int
     */
    public function get_week(): int {
        return $this->week;
    }

    /**
     * Returns whether active-day data is available.
     *
     * @return bool
     */
    public function has_activity(): bool {
        return $this->hasactivity;
    }

    /**
     * Returns the flagging rule the figures were computed with.
     *
     * @return array {connections, activedays, window}
     */
    public function get_thresholds(): array {
        return $this->thresholds;
    }
}
