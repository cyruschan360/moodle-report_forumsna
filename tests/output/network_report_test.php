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

use report_forumsna\local\network_builder;
use report_forumsna\local\thresholds;
use report_forumsna\local\week_range;

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\output\network_report::class)]
/**
 * Tests for the report widget.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\output\network_report
 */
final class network_report_test extends \advanced_testcase {
    /** @var int Week window start used by the fixtures. */
    private const START = 1735689600;

    /** @var int User id of the only member of staff. */
    private const TUTOR = 100;

    /**
     * Builds a network. Students are [id, name, group]; replies are [fromid, toid, created].
     *
     * @param array $students Students.
     * @param array $groups Groups: [{name, slot}].
     * @param array $replies Replies.
     * @param week_range|null $range The week window, four weeks from the start by default.
     * @param int[] $tutorids Staff merged into the Tutor node.
     * @return array
     */
    private function network(
        array $students,
        array $groups = [],
        array $replies = [],
        ?week_range $range = null,
        array $tutorids = [self::TUTOR]
    ): array {
        return network_builder::build(
            array_map(static fn(array $s): array => ['id' => $s[0], 'name' => $s[1], 'group' => $s[2]], $students),
            $tutorids,
            'Tutor',
            array_map(static fn(array $r): array => ['fromid' => $r[0], 'toid' => $r[1], 'created' => $r[2]], $replies),
            null,
            $groups,
            $range ?? new week_range(self::START, 4, 0, 4),
            new thresholds()
        );
    }

    /**
     * Exports a network for the template.
     *
     * @param array $network The network.
     * @param bool $graphenabled Whether the diagram is drawn.
     * @param bool $showcredit Whether the credit link is shown.
     * @return array
     */
    private function export(array $network, bool $graphenabled = true, bool $showcredit = true): array {
        global $PAGE;
        $widget = new network_report($network, 'C1 · 2 students · All forums', $graphenabled, $showcredit);
        $this->assertSame('report_forumsna/report', $widget->get_template_name($PAGE->get_renderer('core')));
        return $widget->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * The table has one row per student, never the Tutor, with figures for the starting week.
     */
    public function test_rows(): void {
        $this->resetAfterTest();
        $network = $this->network(
            [[1, 'Ada', 0], [2, 'Bea', -1]],
            [['name' => 'Tutorial A', 'slot' => 0]],
            [[1, self::TUTOR, self::START], [2, 1, self::START + DAYSECS]]
        );
        $data = $this->export($network);

        $this->assertTrue($data['hasrows']);
        $novisits = ['visitsrecent' => 0, 'visits' => 0, 'secondsrecent' => 0, 'seconds' => 0, 'lastaccess' => 0];
        $this->assertSame([
            ['index' => 1, 'name' => 'Ada', 'groupname' => 'Tutorial A', 'sent' => 1, 'received' => 1, 'degree' => 2,
                'bridging' => '0.0%', 'recent' => 0, 'total' => 0] + $novisits + ['flagged' => true],
            ['index' => 2, 'name' => 'Bea', 'groupname' => get_string('nogroup', 'report_forumsna'), 'sent' => 1,
                'received' => 0, 'degree' => 1, 'bridging' => '0.0%', 'recent' => 0, 'total' => 0]
                + $novisits + ['flagged' => true],
        ], $data['rows']);
        $this->assertSame(['connections' => 2, 'density' => '67%', 'flagged' => 2], $data['kpis']);
        $this->assertTrue($data['hasbridging']);
        $this->assertSame('', $data['download']);
        $this->assertFalse($data['hasactivity']);
        $this->assertSame(3, $data['window']);
        $this->assertTrue($data['graphenabled']);
        $this->assertSame('C1 · 2 students · All forums', $data['subtitle']);
        $this->assertMatchesRegularExpression('/^rfn/', $data['uniqid']);
    }

    /**
     * Data provider for {@see test_legend}.
     *
     * @return array
     */
    public static function legend_provider(): array {
        $two = [['name' => 'A', 'slot' => 0], ['name' => 'B', 'slot' => 1]];
        $four = array_merge($two, [['name' => 'C', 'slot' => 2], ['name' => 'D', 'slot' => -1]]);
        return [
            'every student in a coloured group' => [[[1, 'Ada', 0], [2, 'Bea', 1]], $two, ['A', 'B'], false],
            'a student without a group' => [[[1, 'Ada', 0], [2, 'Bea', -1]], $two, ['A', 'B'], true],
            'a fourth group shares the other colour, even when empty' => [[[1, 'Ada', 0]], $four, ['A', 'B', 'C'], true],
            'no groups in the course' => [[[1, 'Ada', -1]], [], [], true],
            'no students' => [[], $two, ['A', 'B'], false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('legend_provider')]
    /**
     * The legend lists coloured groups and shows "Other or no group" only when someone needs it.
     *
     * @dataProvider legend_provider
     * @param array $students Students as [id, name, group].
     * @param array $groups Groups.
     * @param string[] $legend Expected group names in the legend.
     * @param bool $hasother Whether "Other or no group" is shown.
     */
    public function test_legend(array $students, array $groups, array $legend, bool $hasother): void {
        $this->resetAfterTest();
        $data = $this->export($this->network($students, $groups));
        $this->assertSame($legend, array_column($data['groups'], 'name'));
        $this->assertSame(!empty($legend), $data['hasgroups']);
        $this->assertSame($hasother, $data['hasother']);
        $this->assertSame(!empty($students), $data['hasrows']);
        foreach ($data['groups'] as $group) {
            $this->assertGreaterThanOrEqual(0, $group['slot']);
        }
    }

    /**
     * Data provider for {@see test_density_format}.
     *
     * @return array
     */
    public static function density_provider(): array {
        return [
            'no connections' => [5, 0, '0.0%'],
            'below 10% keeps one decimal' => [11, 5, '9.1%'],
            'exactly 10% has no decimals' => [5, 1, '10%'],
            'above 10% is rounded to a whole number' => [3, 2, '67%'],
            'a half is rounded up' => [33, 33, '6.3%'],
            'complete network' => [2, 1, '100%'],
            'a single person' => [1, 0, '0.0%'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('density_provider')]
    /**
     * Density is shown with one decimal below 10% and none above, as the JavaScript does.
     *
     * @dataProvider density_provider
     * @param int $people Number of students (there is no Tutor).
     * @param int $connections Number of pairs who replied to each other.
     * @param string $expected The density shown.
     */
    public function test_density_format(int $people, int $connections, string $expected): void {
        $this->resetAfterTest();
        $students = [];
        for ($i = 1; $i <= $people; $i++) {
            $students[] = [$i, sprintf('Student %03d', $i), -1];
        }
        $replies = [];
        for ($a = 1; $a <= $people && count($replies) < $connections; $a++) {
            for ($b = $a + 1; $b <= $people && count($replies) < $connections; $b++) {
                $replies[] = [$a, $b, self::START];
            }
        }
        $data = $this->export($this->network($students, [], $replies, null, []));
        $this->assertSame($connections, $data['kpis']['connections']);
        $this->assertSame($expected, $data['kpis']['density']);
    }

    /**
     * Week labels add the weeks before the window, and the figures are for the starting week only.
     */
    public function test_week_with_offset(): void {
        $this->resetAfterTest();
        $this->setTimezone('UTC');
        // Six weeks shown, after eight earlier course weeks; the slider starts on its third week.
        $range = new week_range(self::START, 6, 8, 3);
        $network = $this->network([[1, 'Ada', -1], [2, 'Bea', -1]], [], [
            [1, 2, self::START + DAYSECS],
            [2, self::TUTOR, self::START + 4 * WEEKSECS], // After the starting week: not counted yet.
        ], $range);
        $data = $this->export($network);

        $this->assertSame(3, $data['week']['current']);
        $this->assertSame(6, $data['week']['count']);
        $this->assertSame(get_string('weekn', 'report_forumsna', 11), $data['week']['label']);
        $this->assertSame(get_string('weekvaluetext', 'report_forumsna', (object) [
            'week' => 11,
            'date' => userdate(self::START + 2 * WEEKSECS, get_string('strftimedateshort', 'langconfig')),
        ]), $data['week']['valuetext']);
        $this->assertSame(get_string('tablecaption', 'report_forumsna', 11), $data['week']['tablecaption']);
        $graphlabel = get_string('graphlabel', 'report_forumsna', (object) ['week' => 11, 'flagged' => 2]);
        $this->assertSame($graphlabel, $data['graphlabel']);
        $this->assertSame(1, $data['kpis']['connections']);
    }

    /**
     * The credit links can be turned off; when on, they say they came from the report.
     */
    public function test_credit(): void {
        $this->resetAfterTest();
        $network = $this->network([[1, 'Ada', -1]]);
        $this->assertFalse($this->export($network, true, false)['credit']);

        $credit = $this->export($network)['credit'];
        $this->assertStringStartsWith('https://gigantic.work/?', $credit['homeurl']);
        $this->assertStringContainsString('utm_content=report', $credit['homeurl']);
        $this->assertStringContainsString('utm_content=report', $credit['guideurl']);
    }

    /**
     * Names cannot break out of the page: markup is hex-escaped in the JSON, and invalid UTF-8 is replaced.
     */
    public function test_network_json_escaping(): void {
        $this->resetAfterTest();
        $evil = "</script><img src=x onerror=alert(1)> \"Q\" & 'A'";
        $broken = "Bad \xC3\x28 name";
        $network = $this->network(
            [[1, $evil, 0], [2, $broken, -1]],
            [['name' => '<b>Group</b> & co', 'slot' => 0]],
            [[1, 2, self::START]]
        );
        $json = $this->export($network)['networkjson'];

        $this->assertIsString($json);
        foreach (['<', '>', '&', "'"] as $char) {
            $this->assertStringNotContainsString($char, $json);
        }
        $this->assertStringNotContainsString('\"Q\"', $json);

        $decoded = json_decode($json, true);
        $this->assertSame(['Tutor', $evil, "Bad \u{FFFD}( name"], array_column($decoded['nodes'], 'name'));
        $this->assertSame('<b>Group</b> & co', $decoded['groups'][0]['name']);
        $this->assertSame($network['replies'], $decoded['replies']);
        $this->assertSame(network_builder::compute_stats($network, 4), network_builder::compute_stats($decoded, 4));
    }

    /**
     * Bridging scores come with the diagram: the table of a network too large to draw leaves them out.
     */
    public function test_bridging(): void {
        $this->resetAfterTest();
        // Ada links Bea and Cy, who do not reply to each other.
        $network = $this->network(
            [[1, 'Ada', -1], [2, 'Bea', -1], [3, 'Cy', -1]],
            [],
            [[1, 2, self::START], [3, 1, self::START]]
        );
        $data = $this->export($network);
        $this->assertTrue($data['hasbridging']);
        $this->assertSame(['100%', '0.0%', '0.0%'], array_column($data['rows'], 'bridging'));

        $data = $this->export($network, false);
        $this->assertFalse($data['hasbridging']);
        $this->assertSame(['', '', ''], array_column($data['rows'], 'bridging'));
    }

    /**
     * The download form is passed through, and the slider label and credit are whole translatable sentences.
     */
    public function test_render_strings_and_download(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/report/forumsna/index.php', ['id' => SITEID]);
        $PAGE->set_context(\core\context\system::instance());
        $network = $this->network([[1, 'Ada', -1], [2, 'Bea', -1], [3, 'Cy', -1]], [], [[1, 2, self::START]]);
        $renderer = $PAGE->get_renderer('core');

        $download = '<form class="rfn-test-download"></form>';
        $html = $renderer->render(new network_report($network, 'Subtitle', true, true, $download));
        $this->assertMatchesRegularExpression('/<div class="rfn-download[^"]*" id="rfn\w+-download"[^>]*>\s*' .
            preg_quote($download, '/') . '/', $html);
        $label = '<strong data-region="week-label">' . get_string('weekn', 'report_forumsna', 4) . '</strong>';
        $this->assertStringContainsString(get_string('showactivityupto', 'report_forumsna', $label), $html);
        $this->assertStringContainsString('>Gigantic Work</a>', $html);
        $this->assertStringContainsString(get_string('showdirection', 'report_forumsna'), $html);
        $this->assertStringContainsString('data-action="direction"', $html);
        $this->assertStringContainsString(get_string('bridging', 'report_forumsna'), $html);
        $this->assertStringContainsString('data-col="bridging"', $html);
        $search = '/<label class="rfn-visually-hidden" for="(rfn\w+-search)">' .
            preg_quote(get_string('findstudent', 'report_forumsna'), '/') . '<\/label>\s*<input type="search"[^>]* id="\1"/';
        $this->assertMatchesRegularExpression($search, $html);

        // Without the diagram there is no direction switch and no bridging column, but the table can still be searched.
        $html = $renderer->render(new network_report($network, 'Subtitle', false, false));
        $this->assertStringNotContainsString('rfn-test-download', $html);
        $this->assertStringNotContainsString('data-action="direction"', $html);
        $this->assertStringNotContainsString('data-col="bridging"', $html);
        $this->assertMatchesRegularExpression($search, $html);
    }

    /**
     * The rendered page escapes names and works without the diagram.
     */
    public function test_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/report/forumsna/index.php', ['id' => SITEID]);
        $PAGE->set_context(\core\context\system::instance());
        $network = $this->network([[1, '<img src=x>', -1], [2, 'Bea', -1]], [], [[1, 2, self::START]]);
        $renderer = $PAGE->get_renderer('core');

        $html = $renderer->render(new network_report($network, 'Subtitle', true, true));
        $this->assertStringNotContainsString('<img src=x>', $html);
        $this->assertStringContainsString('&lt;img src=x&gt;', $html);
        $this->assertStringContainsString('data-region="graph"', $html);
        $this->assertStringContainsString('data-action="select"', $html);
        $this->assertStringContainsString('Gigantic Work', $html);
        $this->assertMatchesRegularExpression('/<details[^>]*rfn-tablewrap[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<details[^>]*\bopen\b/', $html);

        // Above the size limit: no diagram, and the table is open with plain names.
        $html = $renderer->render(new network_report($network, 'Subtitle', false, false));
        $this->assertStringNotContainsString('data-region="graph"', $html);
        $this->assertStringNotContainsString('data-action="select"', $html);
        $this->assertStringNotContainsString('Gigantic Work', $html);
        $this->assertMatchesRegularExpression('/<details[^>]*\bopen\b/', $html);
        $this->assertStringContainsString('Bea', $html);
    }
}
