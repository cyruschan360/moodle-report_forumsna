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

#[\PHPUnit\Framework\Attributes\CoversClass(\report_forumnetwork\local\links::class)]
/**
 * Tests for the external links.
 *
 * @package    report_forumnetwork
 * @category   test
 * @copyright  2026 Gigantic Work <https://gigantic.work/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_forumnetwork\local\links
 */
final class links_test extends \advanced_testcase {
    /**
     * Tracked links add campaign parameters that name the plugin, and nothing about the site or user.
     */
    public function test_tracked(): void {
        $this->assertSame(
            'https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/' .
                '?utm_source=moodle&utm_medium=plugin&utm_campaign=report_forumnetwork&utm_content=report',
            links::tracked(links::GUIDE, 'report')
        );
    }

    /**
     * The content label is URL-encoded, so it cannot add or change parameters.
     */
    public function test_tracked_encodes_content(): void {
        $url = links::tracked(links::HOME, 'a b&utm_source=x');
        $this->assertStringEndsWith('&utm_content=a+b%26utm_source%3Dx', $url);
        $this->assertSame(1, substr_count($url, 'utm_source='));
        $this->assertStringEndsWith('&utm_content=', links::tracked(links::HOME, ''));
    }

    /**
     * Parameters are joined with a plain "&" whatever the PHP arg_separator.output setting.
     */
    public function test_tracked_ignores_arg_separator_setting(): void {
        $previous = ini_set('arg_separator.output', '&amp;');
        try {
            $url = links::tracked(links::DEMO, 'settings');
        } finally {
            ini_set('arg_separator.output', $previous);
        }
        $this->assertStringNotContainsString('&amp;', $url);
        $this->assertSame(3, substr_count($url, '&'));
    }

    /**
     * Every link is an HTTPS page on the maintainer's site with no query string of its own,
     * so {@see links::tracked()} can append one with "?".
     */
    public function test_constants(): void {
        $constants = (new \ReflectionClass(links::class))->getConstants();
        $this->assertNotEmpty($constants);
        foreach ($constants as $name => $url) {
            $this->assertStringStartsWith('https://gigantic.work/', $url, $name);
            $this->assertStringEndsWith('/', $url, $name);
            $this->assertStringNotContainsString('?', $url, $name);
            $this->assertStringNotContainsString('#', $url, $name);
        }
    }
}
