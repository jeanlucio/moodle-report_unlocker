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

/**
 * Tests for the validation of AI-proposed condition updates.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\local;

/**
 * Tests for report_unlocker\local\ai_updates.
 *
 * @package    report_unlocker
 * @covers     \report_unlocker\local\ai_updates
 */
final class ai_updates_test extends \advanced_testcase {
    /**
     * Data provider for test_clean().
     *
     * @return array
     */
    public static function clean_provider(): array {
        return [
            'date direction as a word' => ['date', ['d' => 'until'], ['d' => '<']],
            'date direction as stored' => ['date', ['d' => '>='], ['d' => '>=']],
            'date direction unknown' => ['date', ['d' => 'before'], []],
            'date timestamp' => ['date', ['t' => 1700000000], ['t' => 1700000000]],
            'date timestamp as text' => ['date', ['t' => '1700000000'], ['t' => 1700000000]],
            'date timestamp not a number' => ['date', ['t' => 'tomorrow'], []],
            'type cannot be removed' => ['date', ['type' => null, 't' => 5], ['t' => 5]],
            'group id' => ['group', ['id' => '12'], ['id' => 12]],
            'group id zero' => ['group', ['id' => 0], []],
            'grouping id fractional' => ['grouping', ['id' => 2.5], []],
            'grade min and max' => ['grade', ['min' => '50', 'max' => 80.5], ['min' => 50.0, 'max' => 80.5]],
            'grade bound removed' => ['grade', ['max' => null], ['max' => null]],
            'grade bound not a number' => ['grade', ['min' => 'half'], []],
            'completion status' => ['completion', ['cm' => 4, 'e' => 0], ['cm' => 4, 'e' => 0]],
            'completion status out of range' => ['completion', ['e' => 7], []],
            'profile operator' => ['profile', ['op' => 'contains'], ['op' => 'contains']],
            'profile operator unknown' => ['profile', ['op' => 'like'], []],
            'profile value never changes' => ['profile', ['v' => '[hidden]', 'op' => 'isequalto'], ['op' => 'isequalto']],
            'profile field never changes' => ['profile', ['sf' => 'email', 'cf' => null], []],
            'playerhud item' => [
                'playerhud',
                ['itemid' => 3, 'itemqty' => '2', 'itemop' => '>'],
                ['itemid' => 3, 'itemqty' => 2, 'itemop' => '>'],
            ],
            'playerhud names from the context are not stored names' => ['playerhud', ['item_qty' => 2], []],
            'field of another type' => ['group', ['min' => 10], []],
            'nested group' => ['nested', ['op' => '|'], []],
            'condition from another plugin' => ['other', ['id' => 1], []],
            'boolean is not a number' => ['group', ['id' => true], []],
        ];
    }

    /**
     * Only the fields a condition type allows are kept, with values converted to the stored types.
     *
     * @dataProvider clean_provider
     * @param string $type Condition type.
     * @param array $updates Proposed updates.
     * @param array $expected Expected clean updates.
     */
    public function test_clean(string $type, array $updates, array $expected): void {
        $this->assertSame($expected, ai_updates::clean($type, $updates));
    }
}
