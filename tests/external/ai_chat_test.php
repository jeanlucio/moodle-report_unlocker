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
 * PHPUnit tests for the ai_chat web service.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\external;

use core_external\external_api;

/**
 * Tests for report_unlocker\external\ai_chat.
 *
 * @package    report_unlocker
 * @covers     \report_unlocker\external\ai_chat
 */
final class ai_chat_test extends \advanced_testcase {
    /**
     * A "<" in the teacher's message or in the answer refuses neither: grades are often written
     * that way, and an activity may carry it in its name.
     */
    public function test_texts_with_angle_brackets_are_accepted(): void {
        $params = ['courseid' => 2, 'message' => 'Require grade <60 & >8'];
        $this->assertSame($params, external_api::validate_parameters(ai_chat::execute_parameters(), $params));

        $result = [
            'summary' => 'Grade <60',
            'preview' => [[
                'entry_name'   => 'C++ <vector>',
                'section_name' => 'I <3 PHP',
                'cond_label'   => 'Grade',
                'cond_summary' => 'Essay <draft> >= 40',
                'new_summary'  => 'Essay <draft> <60',
                'action'       => 'update',
            ]],
            'changesjson' => '[]',
        ];
        $this->assertSame($result, external_api::clean_returnvalue(ai_chat::execute_returns(), $result));
    }
}
