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
 * Tests for the external function that applies AI-proposed changes.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\external;

use report_unlocker\ai\assistant;

/**
 * Tests for report_unlocker\external\ai_apply.
 *
 * @package    report_unlocker
 * @covers     \report_unlocker\external\ai_apply
 */
final class ai_apply_test extends \advanced_testcase {
    /**
     * A profile value sent to the web service never overwrites the stored one, because the
     * AI only ever saw the placeholder.
     */
    public function test_profile_value_is_kept(): void {
        $this->resetAfterTest();
        global $DB;

        $course  = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $mod     = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $DB->set_field(
            'course_modules',
            'availability',
            json_encode([
                'op' => '&',
                'c' => [['type' => 'profile', 'sf' => 'idnumber', 'op' => 'isequalto', 'v' => '2024123']],
                'showc' => [true],
            ]),
            ['id' => $mod->cmid]
        );
        rebuild_course_cache($course->id, true);
        $this->setUser($teacher);

        $changes = [
            ['target' => 'module', 'id' => $mod->cmid, 'condition_index' => 0, 'action' => 'update',
                'updates' => ['v' => assistant::HIDDEN_VALUE]],
        ];
        $result = ai_apply::execute($course->id, json_encode($changes));
        $result = \core_external\external_api::clean_returnvalue(ai_apply::execute_returns(), $result);

        $this->assertTrue($result['applied']);
        $availability = json_decode($DB->get_field('course_modules', 'availability', ['id' => $mod->cmid]), true);
        $this->assertSame('2024123', $availability['c'][0]['v']);
    }
}
