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

namespace report_forumsna\output;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use report_forumsna\local\links;
use report_forumsna\local\network_builder;
use report_forumsna\local\percent;
use report_forumsna\local\student_table;

/**
 * The Forum SNA report widget.
 *
 * Renders the KPIs and the accessible table on the server for the starting week,
 * so the report is useful without JavaScript; the AMD module then draws the
 * interactive network on top.
 *
 * @package    report_forumsna
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class network_report implements named_templatable, renderable {
    /** @var array The network. */
    private array $network;

    /** @var string Subtitle under the title. */
    private string $subtitle;

    /** @var bool Whether to draw the diagram (false above the node limit). */
    private bool $graphenabled;

    /** @var bool Whether to show the credit link. */
    private bool $showcredit;

    /** @var string The download form (HTML), or empty for none. */
    private string $downloadhtml;

    /**
     * Constructor.
     *
     * @param array $network The network from {@see network_builder::build()}.
     * @param string $subtitle Subtitle (plain text).
     * @param bool $graphenabled Whether to draw the diagram. The bridging scores are only computed when it is drawn.
     * @param bool $showcredit Whether to show the credit link.
     * @param string $downloadhtml The download form (HTML) to show below the table, or empty for none.
     */
    public function __construct(
        array $network,
        string $subtitle,
        bool $graphenabled,
        bool $showcredit,
        string $downloadhtml = ''
    ) {
        $this->network = $network;
        $this->subtitle = $subtitle;
        $this->graphenabled = $graphenabled;
        $this->showcredit = $showcredit;
        $this->downloadhtml = $downloadhtml;
    }

    /**
     * Returns the template name.
     *
     * @param renderer_base $renderer The renderer.
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'report_forumsna/report';
    }

    /**
     * Exports the data for the template.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $network = $this->network;
        $week = (int) $network['weeks']['current'];
        $stats = network_builder::compute_stats($network, $week);
        $bridging = $this->graphenabled ? network_builder::compute_bridging($network, $stats) : null;
        $hasactivity = !empty($network['activity']);
        $window = (int) $network['thresholds']['window'];

        $hasother = false;
        foreach ($network['nodes'] as $node) {
            $groupindex = (int) $node['group'];
            if (empty($node['tutor']) && ($groupindex < 0 || (int) $network['groups'][$groupindex]['slot'] < 0)) {
                $hasother = true;
            }
        }
        $rows = student_table::rows($network, $stats, $bridging);
        foreach ($rows as $key => $row) {
            $rows[$key]['bridging'] = $row['bridging'] === null ? '' : percent::format($row['bridging']);
        }

        $groups = [];
        foreach ($network['groups'] as $group) {
            if ($group['slot'] >= 0) {
                $groups[] = ['name' => $group['name'], 'slot' => $group['slot']];
            } else {
                $hasother = true;
            }
        }

        $labels = $network['weeks']['labels'];
        $offset = (int) $network['weeks']['offset'];
        // Hex-escape markup characters, and replace any invalid UTF-8 in names rather than fail.
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
            | JSON_INVALID_UTF8_SUBSTITUTE;

        return [
            'uniqid' => \html_writer::random_id('rfn'),
            'subtitle' => $this->subtitle,
            'networkjson' => json_encode($network, $flags),
            'graphenabled' => $this->graphenabled,
            'hasactivity' => $hasactivity,
            'hasbridging' => $bridging !== null,
            'window' => $window,
            'kpis' => [
                'connections' => $stats['connections'],
                'density' => percent::format($stats['density']),
                'flagged' => $stats['flagged'],
            ],
            'week' => [
                'current' => $week,
                'count' => (int) $network['weeks']['count'],
                'label' => get_string('weekn', 'report_forumsna', $offset + $week),
                'valuetext' => get_string('weekvaluetext', 'report_forumsna', (object) [
                    'week' => $offset + $week,
                    'date' => $labels[$week - 1] ?? '',
                ]),
                'tablecaption' => get_string('tablecaption', 'report_forumsna', $offset + $week),
            ],
            'graphlabel' => get_string('graphlabel', 'report_forumsna', (object) [
                'week' => $offset + $week,
                'flagged' => $stats['flagged'],
            ]),
            'groups' => $groups,
            'hasgroups' => !empty($groups),
            'hasother' => $hasother,
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'download' => $this->downloadhtml,
            'credit' => $this->showcredit ? [
                'homeurl' => links::tracked(links::HOME, 'report'),
                'guideurl' => links::tracked(links::GUIDE, 'report'),
            ] : false,
        ];
    }
}
