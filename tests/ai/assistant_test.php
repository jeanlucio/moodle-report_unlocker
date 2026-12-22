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

use report_unlocker\local\conditions;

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
        $this->setAdminUser();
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
     * An activity the user's role may not edit is not sent to the AI, and the preview drops a
     * change to it.
     */
    public function test_activity_the_role_cannot_edit_is_left_out(): void {
        global $DB;
        $this->resetAfterTest();

        $course  = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $open    = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Open page']);
        $locked  = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Locked page']);
        $date    = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 1000000]], 'showc' => [true]]);
        foreach ([$open, $locked] as $mod) {
            $DB->set_field('course_modules', 'availability', $date, ['id' => $mod->cmid]);
        }
        rebuild_course_cache($course->id, true);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $roleid, \context_module::instance($locked->cmid));
        $this->setUser($teacher);

        $assistant = new assistant($course->id);
        $buildcontext = new \ReflectionMethod($assistant, 'build_context');
        $buildprompt  = new \ReflectionMethod($assistant, 'build_prompt');
        $prompt = $buildprompt->invoke($assistant, 'Remove the dates', $buildcontext->invoke($assistant));
        $this->assertStringContainsString('Open page', $prompt);
        $this->assertStringNotContainsString('Locked page', $prompt);

        $buildpreview = new \ReflectionMethod($assistant, 'build_preview');
        $rows = $buildpreview->invoke($assistant, [
            ['target' => 'module', 'id' => (int) $open->cmid, 'condition_index' => 0, 'action' => 'delete'],
            ['target' => 'module', 'id' => (int) $locked->cmid, 'condition_index' => 0, 'action' => 'delete'],
        ]);
        $this->assertSame([(int) $open->cmid], array_column($rows, 'id'));
    }

    /**
     * The preview keeps only the updates the condition type allows: a new profile value is
     * dropped (it could only be the placeholder or a guess), and a change left with nothing
     * to update is not shown.
     */
    public function test_preview_drops_updates_the_condition_does_not_allow(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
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

    /**
     * The preview names the course items a condition refers to, and shows a "from" date as "from".
     */
    public function test_preview_names_items_and_date_direction(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $mod    = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $first  = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Class A & B']);
        $second = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Class C']);
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [
                ['type' => 'group', 'id' => (int) $first->id],
                ['type' => 'date', 'd' => '>=', 't' => 1000000],
            ],
            'showc' => [true, true],
        ]), ['id' => $mod->cmid]);
        rebuild_course_cache($course->id, true);

        $assistant = new assistant($course->id);
        $buildpreview = new \ReflectionMethod($assistant, 'build_preview');
        $rows = $buildpreview->invoke($assistant, [
            ['target' => 'module', 'id' => (int) $mod->cmid, 'condition_index' => 0, 'action' => 'update',
                'updates' => ['id' => (int) $second->id]],
            ['target' => 'module', 'id' => (int) $mod->cmid, 'condition_index' => 1, 'action' => 'delete'],
        ]);

        $group = get_string('conditiontype_group', 'report_unlocker');
        $this->assertSame($group . ': Class A & B (#' . $first->id . ')', $rows[0]['cond_summary']);
        $this->assertSame($group . ': Class C (#' . $second->id . ')', $rows[0]['new_summary']);
        $this->assertStringStartsWith(get_string('dateafter', 'report_unlocker') . ':', $rows[1]['cond_summary']);
    }

    /**
     * The preview shows the labels and values the report form shows, not the stored keys and
     * codes ("completion", "e=0", "op=doesnotcontain"), and a profile condition by its field's label.
     */
    public function test_preview_uses_form_labels(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = 1;

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $other  = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'completion' => 1]);
        $mod    = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $gradeitemid = (int) $DB->get_field('grade_items', 'id', ['itemmodule' => 'assign', 'iteminstance' => $other->id]);
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [
                ['type' => 'completion', 'cm' => (int) $other->cmid, 'e' => 1],
                ['type' => 'profile', 'sf' => 'department', 'op' => 'contains', 'v' => 'Sales'],
                ['type' => 'grade', 'id' => $gradeitemid, 'min' => 50],
            ],
            'showc' => [true, true, true],
        ]), ['id' => $mod->cmid]);
        rebuild_course_cache($course->id, true);

        $assistant = new assistant($course->id);
        $buildpreview = new \ReflectionMethod($assistant, 'build_preview');
        $change = fn(int $index, array $updates): array => [
            'target' => 'module', 'id' => (int) $mod->cmid, 'condition_index' => $index, 'action' => 'update',
            'updates' => $updates,
        ];
        $rows = $buildpreview->invoke($assistant, [
            $change(0, ['e' => 0]),
            $change(1, ['op' => 'doesnotcontain']),
            $change(2, ['min' => null]),
        ]);

        $str = fn(string $key, string $component = 'report_unlocker'): string => get_string($key, $component);
        $this->assertSame($str('conditiontype_completion'), $rows[0]['cond_label']);
        $this->assertSame($str('conditiontype_profile'), $rows[1]['cond_label']);
        $this->assertSame($str('completionstate') . ': ' . $str('completionstate_incomplete'), $rows[0]['new_summary']);
        $this->assertSame($str('conditiontype_profile') . ': ' . $str('department', 'moodle'), $rows[1]['cond_summary']);
        $this->assertSame($str('op_doesnotcontain'), $rows[1]['new_summary']);
        $this->assertSame($str('grademin') . ': ' . $str('none', 'moodle'), $rows[2]['new_summary']);
    }

    /**
     * The preview shows activity and section names as plain text, since the page escapes them,
     * and each change carries the fingerprint of the condition it was built from. The preview
     * template escapes the names once.
     */
    public function test_preview_names_are_plain_text_and_changes_carry_fingerprints(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        global $DB;

        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $mod    = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id, 'section' => 1, 'name' => 'Quiz & review',
        ]);
        $DB->set_field('course_sections', 'name', 'Theory & practice', ['course' => $course->id, 'section' => 1]);
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 1000000]], 'showc' => [true],
        ]), ['id' => $mod->cmid]);
        rebuild_course_cache($course->id, true);

        $assistant = new assistant($course->id);
        $buildpreview = new \ReflectionMethod($assistant, 'build_preview');
        $rows = $buildpreview->invoke($assistant, [
            ['target' => 'module', 'id' => (int) $mod->cmid, 'condition_index' => 0, 'action' => 'delete'],
        ]);

        $this->assertSame('Quiz & review', $rows[0]['entry_name']);
        $this->assertSame('Theory & practice', $rows[0]['section_name']);
        $cond = conditions::get_module_conditions($course->id)[0]['conditions'][0];
        $this->assertSame(conditions::fingerprint($cond), $rows[0]['fingerprint']);

        // The page renders the rows with this template, adding isdelete from the action (ai_chat.js).
        global $OUTPUT;
        $context = ['rows' => array_map(fn(array $row): array => $row + ['isdelete' => $row['action'] === 'delete'], $rows)];
        $html = $OUTPUT->render_from_template('report_unlocker/ai_preview_table', $context);
        $this->assertStringContainsString('<td>Quiz &amp; review</td>', $html);
        $this->assertStringContainsString('<td>Theory &amp; practice</td>', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertMatchesRegularExpression(
            '/<td class="ru-ai-strong text-danger">\s*' . preg_quote(get_string('ai_action_delete', 'report_unlocker')) . '/',
            $html
        );
    }

    /**
     * Data provider for test_datetime_to_timestamp().
     *
     * @return array
     */
    public static function datetime_provider(): array {
        return [
            'date and time in Sao Paulo' => ['America/Sao_Paulo', '2026-06-30 15:40', gmmktime(18, 40, 0, 6, 30, 2026)],
            'same text in Lisbon summer time' => ['Europe/Lisbon', '2026-06-30 15:40', gmmktime(14, 40, 0, 6, 30, 2026)],
            'with seconds' => ['America/Sao_Paulo', '2026-06-30 15:40:30', gmmktime(18, 40, 30, 6, 30, 2026)],
            'date only is midnight' => ['America/Sao_Paulo', '2026-06-30', gmmktime(3, 0, 0, 6, 30, 2026)],
            'surrounding spaces' => ['America/Sao_Paulo', '  2026-06-30 15:40 ', gmmktime(18, 40, 0, 6, 30, 2026)],
            'day that does not exist' => ['America/Sao_Paulo', '2026-02-30 10:00', null],
            'hour that does not exist' => ['America/Sao_Paulo', '2026-06-30 25:00', null],
            'other date format' => ['America/Sao_Paulo', '30/06/2026 15:40', null],
            'ISO separator' => ['America/Sao_Paulo', '2026-06-30T15:40', null],
            'unix timestamp' => ['America/Sao_Paulo', '1782841200', null],
            'empty' => ['America/Sao_Paulo', '', null],
        ];
    }

    /**
     * The date the AI writes is read in the teacher's timezone, and anything that is not an exact
     * "YYYY-MM-DD[ HH:MM[:SS]]" date is refused, so a malformed date is never saved.
     *
     * @dataProvider datetime_provider
     * @param string $timezone The teacher's timezone.
     * @param string $value The date written by the AI.
     * @param int|null $expected The expected Unix timestamp, or null when refused.
     */
    public function test_datetime_to_timestamp(string $timezone, string $value, ?int $expected): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_user(['timezone' => $timezone]));

        $assistant = new assistant($course->id);
        $method = new \ReflectionMethod($assistant, 'datetime_to_timestamp');

        $this->assertSame($expected, $method->invoke($assistant, $value));
    }

    /**
     * The AI response is read with or without a code fence; invalid changes are skipped, and a
     * date is turned into a timestamp on the server (an unreadable date drops its change).
     */
    public function test_parse_response(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_user(['timezone' => 'America/Sao_Paulo']));
        $assistant = new assistant($course->id);
        $parse = new \ReflectionMethod($assistant, 'parse_response');

        $response = json_encode([
            'summary' => 'Move the deadline',
            'changes' => [
                ['target' => 'module', 'id' => 4, 'condition_index' => 1, 'action' => 'update',
                    'updates' => ['datetime' => '2026-06-30 15:40', 'd' => '<']],
                ['target' => 'section', 'id' => 7, 'condition_index' => 0, 'action' => 'delete'],
                ['target' => 'module', 'id' => 5, 'condition_index' => 0, 'action' => 'update',
                    'updates' => ['datetime' => 'next Friday']],
                ['target' => 'course', 'id' => 4, 'condition_index' => 0, 'action' => 'delete'],
                ['target' => 'module', 'id' => 0, 'condition_index' => 0, 'action' => 'delete'],
                ['target' => 'module', 'id' => 4, 'condition_index' => 0, 'action' => 'replace'],
                ['target' => 'module', 'id' => 4, 'condition_index' => 0, 'action' => 'update'],
            ],
        ]);

        [$summary, $changes] = $parse->invoke($assistant, "\x60\x60\x60json\n" . $response . "\n\x60\x60\x60");

        $this->assertSame('Move the deadline', $summary);
        $this->assertSame([
            ['target' => 'module', 'id' => 4, 'condition_index' => 1, 'action' => 'update',
                'updates' => ['d' => '<', 't' => gmmktime(18, 40, 0, 6, 30, 2026)]],
            ['target' => 'section', 'id' => 7, 'condition_index' => 0, 'action' => 'delete'],
        ], $changes);
    }

    /**
     * Valid JSON of another shape raises nothing: what is not of the expected type is left out, so
     * an array is never read as the text "Array" or as the condition index 1.
     */
    public function test_parse_response_takes_only_expected_types(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $assistant = new assistant($course->id);
        $parse = new \ReflectionMethod($assistant, 'parse_response');

        [$summary, $changes] = $parse->invoke($assistant, json_encode(['summary' => ['a', 'b'], 'changes' => 'none']));
        $this->assertSame('', $summary);
        $this->assertSame([], $changes);

        $delete = ['target' => 'module', 'id' => 4, 'condition_index' => 0, 'action' => 'delete'];
        $update = ['action' => 'update'] + $delete;
        [, $changes] = $parse->invoke($assistant, json_encode(['changes' => [
            'no change needed',
            ['condition_index' => [2]] + $delete,
            ['id' => [4]] + $delete,
            ['target' => ['module']] + $delete,
            $update + ['updates' => 'min 60'],
            $update + ['updates' => ['datetime' => ['2026-06-30 15:40']]],
            ['id' => '4', 'condition_index' => '2'] + $delete,
        ]]));
        $this->assertSame([['target' => 'module', 'id' => 4, 'condition_index' => 2, 'action' => 'delete']], $changes);
    }

    /**
     * A response that is not a JSON object is refused with the plugin's own error.
     */
    public function test_parse_response_refuses_text_that_is_not_json(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $assistant = new assistant($course->id);
        $parse = new \ReflectionMethod($assistant, 'parse_response');

        try {
            $parse->invoke($assistant, 'Sorry, I cannot help with that.');
            $this->fail('A response that is not JSON must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ai_parse_failed', $e->errorcode);
            $this->assertSame('report_unlocker', $e->module);
        }
    }
}
