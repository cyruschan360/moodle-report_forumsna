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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\student_table::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumsna\local\percent::class)]
/**
 * Tests for the students table and its downloads.
 *
 * @package    report_forumsna
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumsna\local\student_table
 * @covers     \report_forumsna\local\percent
 */
final class student_table_test extends \advanced_testcase {
    /** @var int Week window start used by the fixtures. */
    private const START = 1735689600;

    /**
     * Builds a network of four weeks, after two earlier course weeks: Ada links Bea and Cy in week 1,
     * and Bea replies to the Tutor in week 3.
     *
     * @param array|null $activity Active days per user, or null for no log data.
     * @param string $adaname Ada's name.
     * @param array|null $visits Course visits per user, as {@see course_data::get_visits()} returns them.
     * @return array
     */
    private function network(?array $activity = null, string $adaname = 'Ada', ?array $visits = null): array {
        return network_builder::build(
            [
                ['id' => 1, 'name' => $adaname, 'group' => 0],
                ['id' => 2, 'name' => 'Bea', 'group' => 0],
                ['id' => 3, 'name' => 'Cy', 'group' => -1],
            ],
            [10],
            'Tutor',
            [
                ['fromid' => 1, 'toid' => 2, 'created' => self::START + DAYSECS],
                ['fromid' => 3, 'toid' => 1, 'created' => self::START + DAYSECS],
                ['fromid' => 2, 'toid' => 10, 'created' => self::START + 2 * WEEKSECS],
            ],
            $activity,
            [['name' => 'Tutorial A', 'slot' => 0]],
            new week_range(self::START, 4, 2, 4),
            new thresholds(1, 2, 3),
            $visits
        );
    }

    /**
     * Columns follow the page's table, with bridging when computed; log data adds active days,
     * last access (unless hidden from the viewer), course visits and time in the course.
     */
    public function test_columns(): void {
        $base = ['name', 'groupname', 'sent', 'received', 'degree'];
        $this->assertSame(array_merge($base, ['status']), array_keys(student_table::columns($this->network(), false)));
        $logcolumns = ['recent', 'total', 'lastaccess', 'visitsrecent', 'visits', 'minutesrecent', 'minutes'];
        $this->assertSame(
            array_merge($base, ['bridging'], $logcolumns, ['status']),
            array_keys(student_table::columns($this->network([1 => [1, 1, 1, 1]]), true))
        );
        $columns = student_table::columns($this->network([]), true);
        $this->assertSame(get_string('student', 'report_forumsna'), $columns['name']);
        $this->assertSame(get_string('bridgingpercent', 'report_forumsna'), $columns['bridging']);
        $this->assertSame(get_string('activedaysrecent', 'report_forumsna', 3), $columns['recent']);
        $this->assertSame(get_string('lastaccesscourse', 'report_forumsna'), $columns['lastaccess']);
        $this->assertSame(get_string('visitsrecent', 'report_forumsna', 3), $columns['visitsrecent']);
        $this->assertSame(get_string('visitstotal', 'report_forumsna'), $columns['visits']);
        $this->assertSame(get_string('minutesrecent', 'report_forumsna', 3), $columns['minutesrecent']);
        $this->assertSame(get_string('minutestotal', 'report_forumsna'), $columns['minutes']);

        // Viewers who may not see last access times get no column for them.
        $network = $this->network([]);
        $network['showlastaccess'] = false;
        $this->assertArrayNotHasKey('lastaccess', student_table::columns($network, true));
        $this->assertArrayHasKey('visits', student_table::columns($network, true));
    }

    /**
     * Rows skip the Tutor and carry the raw figures; bridging is null when not computed.
     */
    public function test_rows(): void {
        $network = $this->network();
        $stats = network_builder::compute_stats($network, 1);
        $rows = student_table::rows($network, $stats, network_builder::compute_bridging($network, $stats));
        $this->assertSame(['Ada', 'Bea', 'Cy'], array_column($rows, 'name'));
        $this->assertSame([1, 2, 3], array_column($rows, 'index'));
        $this->assertSame(['Tutorial A', 'Tutorial A', get_string('nogroup', 'report_forumsna')], array_column($rows, 'groupname'));
        $this->assertSame([2, 1, 1], array_column($rows, 'degree'));
        $this->assertSame([100.0, 0.0, 0.0], array_column($rows, 'bridging'));
        $this->assertSame([false, true, true], array_column($rows, 'flagged'));

        $rows = student_table::rows($network, $stats, null);
        $this->assertSame([null, null, null], array_column($rows, 'bridging'));
    }

    /**
     * Data provider for {@see test_window_week}.
     *
     * @return array
     */
    public static function window_week_provider(): array {
        // The window covers course weeks 3 to 6, and its current week is its fourth.
        return [
            'no week: the current one' => [0, 4],
            'a negative week: the current one' => [-2, 4],
            'the first week of the window' => [3, 1],
            'a week inside it' => [5, 3],
            'the last week' => [6, 4],
            'a week before the window: its first week' => [1, 1],
            'a week after it: its last week' => [60, 4],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('window_week_provider')]
    /**
     * The download is for a course week, as people see it, clamped to the window.
     *
     * @dataProvider window_week_provider
     * @param int $courseweek The course week asked for.
     * @param int $expected The week within the window.
     */
    public function test_window_week(int $courseweek, int $expected): void {
        $this->assertSame($expected, student_table::window_week($this->network(), $courseweek));
    }

    /**
     * Records hold plain values for the chosen week, in column order.
     */
    public function test_records(): void {
        $this->resetAfterTest();
        $network = $this->network([1 => [3, 0, 0, 0], 2 => [1, 1, 1, 1]]);
        $records = student_table::records($network, 3, true);
        $checkin = get_string('checkin', 'report_forumsna');
        $novisits = ['lastaccess' => '', 'visitsrecent' => 0, 'visits' => 0, 'minutesrecent' => 0, 'minutes' => 0];
        $this->assertSame([
            ['name' => 'Ada', 'groupname' => 'Tutorial A', 'sent' => 1, 'received' => 1, 'degree' => 2, 'bridging' => 100.0,
                'recent' => 3, 'total' => 3] + $novisits + ['status' => ''],
            ['name' => 'Bea', 'groupname' => 'Tutorial A', 'sent' => 1, 'received' => 1, 'degree' => 2, 'bridging' => 0.0,
                'recent' => 3, 'total' => 3] + $novisits + ['status' => ''],
            ['name' => 'Cy', 'groupname' => get_string('nogroup', 'report_forumsna'), 'sent' => 1, 'received' => 0,
                'degree' => 1, 'bridging' => 0.0, 'recent' => 0, 'total' => 0] + $novisits + ['status' => $checkin],
        ], $records);

        // At week 1, Bea has not replied to the Tutor yet; without bridging, the column is left out.
        $records = student_table::records($network, 1, false);
        $this->assertSame(
            ['name', 'groupname', 'sent', 'received', 'degree', 'recent', 'total', 'lastaccess', 'visitsrecent', 'visits',
                'minutesrecent', 'minutes', 'status'],
            array_keys($records[0])
        );
        $this->assertSame(1, $records[1]['degree']);
    }

    /**
     * Records carry last access as a sortable date in the viewer's time zone, visits, and time in
     * whole minutes, half a minute rounded up, for the chosen week and the activity window before it.
     */
    public function test_records_visits(): void {
        $this->resetAfterTest();
        $this->setTimezone('Australia/Perth');
        // Ada: a visit in week 1 (29 seconds), two in week 2 (30 seconds) and one in week 4 (90 seconds).
        // Week 2 ends at 05:07 UTC on 8 January 2025, 13:07 in Perth.
        $lastweek2 = self::START + WEEKSECS + 5 * HOURSECS + 7 * MINSECS;
        $visits = [1 => [
            'visits' => [0 => 1, 1 => 2, 3 => 1],
            'seconds' => [0 => 29, 1 => 30, 3 => 90],
            'last' => [0 => self::START + HOURSECS, 1 => $lastweek2, 3 => self::START + 3 * WEEKSECS + HOURSECS],
        ]];
        $network = $this->network([1 => [1, 1, 0, 1]], 'Ada', $visits);

        $ada = student_table::records($network, 2, false)[0];
        $this->assertSame('2025-01-08 13:07', $ada['lastaccess']);
        $this->assertSame(3, $ada['visits']);
        $this->assertSame(3, $ada['visitsrecent']);
        $this->assertSame(1, $ada['minutes']);
        $this->assertSame(1, $ada['minutesrecent']);

        // At week 4, the window of three weeks leaves out week 1.
        $ada = student_table::records($network, 4, false)[0];
        $this->assertSame('2025-01-22 09:00', $ada['lastaccess']);
        $this->assertSame(4, $ada['visits']);
        $this->assertSame(3, $ada['visitsrecent']);
        $this->assertSame(2, $ada['minutes']);
        $this->assertSame(2, $ada['minutesrecent']);

        // Bea never accessed the course.
        $bea = student_table::records($network, 4, false)[1];
        $this->assertSame(['', 0, 0, 0, 0], [$bea['lastaccess'], $bea['visits'], $bea['visitsrecent'], $bea['minutes'],
            $bea['minutesrecent']]);
    }

    /**
     * Data provider for {@see test_minutes}.
     *
     * @return array
     */
    public static function minutes_provider(): array {
        return [
            'none' => [0, 0],
            'under half a minute' => [29, 0],
            'half a minute rounds up' => [30, 1],
            'just under one and a half' => [89, 1],
            'one and a half' => [90, 2],
            'an hour' => [3600, 60],
            'a negative value is none' => [-10, 0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('minutes_provider')]
    /**
     * Seconds are rounded to the nearest minute, half a minute up.
     *
     * @dataProvider minutes_provider
     * @param int $seconds Seconds.
     * @param int $expected Minutes.
     */
    public function test_minutes(int $seconds, int $expected): void {
        $this->assertSame($expected, student_table::minutes($seconds));
    }

    /**
     * Data provider for {@see test_escape_formula}.
     *
     * @return array
     */
    public static function formula_provider(): array {
        return [
            'equals' => ['=HYPERLINK("http://example.com")', '\'=HYPERLINK("http://example.com")'],
            'plus' => ['+1', "'+1"],
            'minus' => ['-1+2', "'-1+2"],
            'at' => ['@SUM(A1)', "'@SUM(A1)"],
            'after spaces' => ['  =1', "'  =1"],
            'a lone minus is left alone' => ['-', '-'],
            'an ordinary name' => ['Ada Lovelace', 'Ada Lovelace'],
            'a hyphen inside a name' => ['Mary-Jane', 'Mary-Jane'],
            'empty' => ['', ''],
            'spaces only' => ['   ', '   '],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formula_provider')]
    /**
     * Text that a spreadsheet would run as a formula is prefixed with an apostrophe.
     *
     * @dataProvider formula_provider
     * @param string $value The text.
     * @param string $expected The text written to a spreadsheet.
     */
    public function test_escape_formula(string $value, string $expected): void {
        $this->assertSame($expected, student_table::escape_formula($value));
    }

    /**
     * Formats that write HTML get names escaped, spreadsheets get formulas defused, and numbers stay numbers.
     */
    public function test_formatter(): void {
        $record = ['name' => '=<b>Ada</b>', 'degree' => 2, 'bridging' => 12.5];
        $this->assertSame(
            ['name' => '=&lt;b&gt;Ada&lt;/b&gt;', 'degree' => 2, 'bridging' => 12.5],
            (student_table::formatter('html'))($record, true)
        );
        foreach (['csv', 'excel', 'ods'] as $format) {
            $this->assertSame(
                ['name' => "'=<b>Ada</b>", 'degree' => 2, 'bridging' => 12.5],
                (student_table::formatter($format))($record, false),
                $format
            );
        }
        // JSON is data, not a spreadsheet: values are left as they are.
        $this->assertSame($record, (student_table::formatter('json'))($record, false));
    }

    /**
     * A CSV file holds the headings and every student, with a formula-like name defused.
     */
    public function test_csv_file(): void {
        $this->resetAfterTest();
        $network = $this->network(null, '=cmd|"/c calc"!A1');
        $file = \core\dataformat::write_data(
            'test',
            'csv',
            student_table::columns($network, true),
            new \ArrayIterator(student_table::records($network, 4, true)),
            student_table::formatter('csv')
        );
        $handle = fopen($file, 'r');
        $lines = [];
        while (($line = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $lines[] = $line;
        }
        fclose($handle);

        $this->assertCount(4, $lines);
        $this->assertSame(array_values(student_table::columns($network, true)), array_map(
            static fn(string $cell): string => preg_replace('/^\xEF\xBB\xBF/', '', $cell),
            $lines[0]
        ));
        $this->assertSame('\'=cmd|"/c calc"!A1', $lines[1][0]);
        $this->assertSame(['Bea', 'Tutorial A', '1', '1', '2', '0', ''], $lines[2]);
    }

    /**
     * The file name names the course and the week, without characters files cannot have.
     */
    public function test_filename(): void {
        $this->assertSame(
            get_string('downloadfilename', 'report_forumsna', (object) ['course' => 'BIO101', 'week' => 6]),
            student_table::filename('BIO101', 6)
        );
        $this->assertStringNotContainsString('/', student_table::filename('BIO/101: cells?', 6));
    }

    /**
     * Data provider for {@see test_percent_format}.
     *
     * @return array
     */
    public static function percent_provider(): array {
        return [
            'zero' => [0.0, '0.0%'],
            'below 10 keeps one decimal' => [9.1, '9.1%'],
            'just below 10' => [9.9, '9.9%'],
            '10 has none' => [10.0, '10%'],
            'above 10 is rounded' => [66.7, '67%'],
            'a hundred' => [100.0, '100%'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('percent_provider')]
    /**
     * Percentages keep one decimal below 10 and none above, as the JavaScript shows them.
     *
     * @dataProvider percent_provider
     * @param float $value The value.
     * @param string $expected How it is shown.
     */
    public function test_percent_format(float $value, string $expected): void {
        $this->assertSame($expected, percent::format($value));
    }
}
