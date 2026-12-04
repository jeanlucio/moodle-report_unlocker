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
 * Tests for the AI restriction assistant.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\ai;

/**
 * Tests for report_unlocker\ai\assistant.
 *
 * @covers \report_unlocker\ai\assistant
 */
final class assistant_test extends \advanced_testcase {
    /**
     * The assistant constructor loads module and section conditions; it must
     * resolve the migrated conditions class without raising a fatal error.
     */
    public function test_constructor_loads_conditions_without_error(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $mod    = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $DB->set_field(
            'course_modules',
            'availability',
            json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 1000000]], 'showc' => [true]]),
            ['id' => $mod->cmid]
        );
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 1]);
        $DB->set_field(
            'course_sections',
            'availability',
            json_encode(['op' => '&', 'c' => [['type' => 'group', 'id' => 1]], 'showc' => [true]]),
            ['id' => $section->id]
        );
        rebuild_course_cache($course->id, true);

        $assistant = new assistant($course->id);

        $this->assertInstanceOf(assistant::class, $assistant);
    }

    /**
     * A profile condition's comparison value often identifies one student, so it must
     * never reach the prompt sent to the AI provider.
     */
    public function test_profile_value_is_not_sent_to_the_ai(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $mod    = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $DB->set_field(
            'course_modules',
            'availability',
            json_encode([
                'op' => '&',
                'c' => [['type' => 'profile', 'sf' => 'email', 'op' => 'isequalto', 'v' => 'student.one@example.com']],
                'showc' => [true],
            ]),
            ['id' => $mod->cmid]
        );
        rebuild_course_cache($course->id, true);

        $assistant = new assistant($course->id);
        $buildcontext = new \ReflectionMethod($assistant, 'build_context');
        $buildprompt  = new \ReflectionMethod($assistant, 'build_prompt');
        $prompt = $buildprompt->invoke($assistant, 'Remove the profile restriction', $buildcontext->invoke($assistant));

        $this->assertStringNotContainsString('student.one@example.com', $prompt);
        $this->assertStringContainsString(assistant::HIDDEN_VALUE, $prompt);
        $this->assertStringContainsString('sf:email', $prompt);
    }

    /**
     * The preview keeps only the updates the condition type allows: a new profile value is
     * dropped (it could only be the placeholder or a guess), and a change left with nothing
     * to update is not shown.
     */
    public function test_preview_drops_updates_the_condition_does_not_allow(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $first  = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $second = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $profile = json_encode([
            'op' => '&',
            'c' => [['type' => 'profile', 'sf' => 'idnumber', 'op' => 'isequalto', 'v' => '2024123']],
            'showc' => [true],
        ]);
        $DB->set_field('course_modules', 'availability', $profile, ['id' => $first->cmid]);
        $DB->set_field('course_modules', 'availability', $profile, ['id' => $second->cmid]);
        rebuild_course_cache($course->id, true);

        $assistant = new assistant($course->id);
        $buildpreview = new \ReflectionMethod($assistant, 'build_preview');
        $rows = $buildpreview->invoke($assistant, [
            ['target' => 'module', 'id' => (int) $first->cmid, 'condition_index' => 0, 'action' => 'update',
                'updates' => ['v' => assistant::HIDDEN_VALUE]],
            ['target' => 'module', 'id' => (int) $second->cmid, 'condition_index' => 0, 'action' => 'update',
                'updates' => ['v' => 'guess', 'op' => 'contains']],
        ]);

        $this->assertCount(1, $rows);
        $this->assertSame((int) $second->cmid, $rows[0]['id']);
        $this->assertSame(['op' => 'contains'], $rows[0]['updates']);
    }
}
