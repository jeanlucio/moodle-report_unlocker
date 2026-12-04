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
     * A new profile value proposed by the AI is dropped: it could only be the placeholder
     * or a guess. A change left with nothing to update is dropped too.
     */
    public function test_ai_cannot_change_profile_value(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $assistant = new assistant($course->id);
        $parse = new \ReflectionMethod($assistant, 'parse_response');

        $response = json_encode([
            'summary' => 'Summary',
            'changes' => [
                ['target' => 'module', 'id' => 7, 'condition_index' => 0, 'action' => 'update',
                    'updates' => ['v' => assistant::HIDDEN_VALUE]],
                ['target' => 'module', 'id' => 8, 'condition_index' => 0, 'action' => 'update',
                    'updates' => ['v' => 'guess', 'min' => 50]],
            ],
        ]);
        [, $changes] = $parse->invoke($assistant, $response);

        $this->assertCount(1, $changes);
        $this->assertSame(8, $changes[0]['id']);
        $this->assertSame(['min' => 50], $changes[0]['updates']);
    }
}
