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
use report_unlocker\local\conditions;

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

        $this->apply($course->id, [
            ['target' => 'module', 'id' => (int) $mod->cmid, 'condition_index' => 0, 'action' => 'update',
                'updates' => ['v' => assistant::HIDDEN_VALUE]],
        ]);

        $availability = json_decode($DB->get_field('course_modules', 'availability', ['id' => $mod->cmid]), true);
        $this->assertSame('2024123', $availability['c'][0]['v']);
    }

    /**
     * Text values are written as text: a date's direction and a profile operator used to be
     * turned into 0, which broke the condition.
     */
    public function test_text_values_are_kept_as_text(): void {
        $this->resetAfterTest();

        [$course, $cmid] = $this->create_course_with_conditions([
            ['type' => 'date', 'd' => '>=', 't' => 1000000],
            ['type' => 'profile', 'sf' => 'department', 'op' => 'isequalto', 'v' => 'Sales'],
        ]);

        $this->apply($course->id, [
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 0, 'action' => 'update',
                'updates' => ['d' => 'until', 't' => 2000000]],
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 1, 'action' => 'update',
                'updates' => ['op' => 'contains']],
        ]);

        $conditions = $this->get_conditions($cmid);
        $this->assertSame(['type' => 'date', 'd' => '<', 't' => 2000000], $conditions[0]);
        $this->assertSame('contains', $conditions[1]['op']);
        $this->assertSame('Sales', $conditions[1]['v']);
    }

    /**
     * Fields the condition type does not have are not written, and its own fields cannot be removed.
     */
    public function test_fields_outside_the_condition_type_are_ignored(): void {
        $this->resetAfterTest();

        [$course, $cmid] = $this->create_course_with_conditions([['type' => 'group', 'id' => 5]]);

        $this->apply($course->id, [
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 0, 'action' => 'update',
                'updates' => ['type' => null, 'min' => 50, 'item_qty' => 2]],
        ]);

        $this->assertSame([['type' => 'group', 'id' => 5]], $this->get_conditions($cmid));
    }

    /**
     * Several changes to one activity in the same request are all applied, with indices that
     * refer to the conditions as they were before the request.
     */
    public function test_several_changes_to_one_activity_are_all_applied(): void {
        $this->resetAfterTest();

        [$course, $cmid] = $this->create_course_with_conditions([
            ['type' => 'group', 'id' => 5],
            ['type' => 'date', 'd' => '>=', 't' => 1000000],
            ['type' => 'grade', 'id' => 9, 'min' => 40.0],
        ]);

        $this->apply($course->id, [
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 0, 'action' => 'delete'],
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 1, 'action' => 'update',
                'updates' => ['t' => 2000000]],
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 2, 'action' => 'update',
                'updates' => ['min' => 60]],
        ]);

        $this->assertSame([
            ['type' => 'date', 'd' => '>=', 't' => 2000000],
            ['type' => 'grade', 'id' => 9, 'min' => 60],
        ], $this->get_conditions($cmid));
    }

    /**
     * Changes that would break a condition are not written: a group of another course, a profile
     * operator that would need the hidden value, and a backward grade range. A valid change in the
     * same request is still applied.
     */
    public function test_changes_that_would_break_a_condition_are_not_written(): void {
        $this->resetAfterTest();
        $other   = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_group(['courseid' => $other->id]);

        [$course, $cmid] = $this->create_course_with_conditions([]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $stored = [
            ['type' => 'group', 'id' => (int) $group->id],
            ['type' => 'profile', 'sf' => 'department', 'op' => 'contains', 'v' => 'Sales'],
            ['type' => 'grade', 'id' => 7, 'min' => 40, 'max' => 80],
            ['type' => 'date', 'd' => '>=', 't' => 1000000],
        ];
        $this->set_conditions($cmid, $stored);

        $this->apply($course->id, [
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 0, 'action' => 'update',
                'updates' => ['id' => (int) $foreign->id]],
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 1, 'action' => 'update',
                'updates' => ['op' => 'isempty']],
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 2, 'action' => 'update',
                'updates' => ['min' => 90]],
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 3, 'action' => 'update',
                'updates' => ['t' => 2000000]],
        ]);

        $stored[3]['t'] = 2000000;
        $this->assertSame($stored, $this->get_conditions($cmid));
    }

    /**
     * A change confirmed in a preview is not applied once the condition at its index is another
     * one: applying the same deletion twice removes one restriction, not two.
     */
    public function test_change_to_a_condition_that_changed_since_the_preview_is_refused(): void {
        $this->resetAfterTest();

        [$course, $cmid] = $this->create_course_with_conditions([
            ['type' => 'date', 'd' => '>=', 't' => 1000000],
            ['type' => 'grade', 'id' => 9, 'min' => 40],
        ]);
        $delete = $this->with_fingerprints([
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 0, 'action' => 'delete'],
        ]);

        $this->apply($course->id, $delete);
        try {
            $this->apply($course->id, $delete);
            $this->fail('The second deletion was applied.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ai_changes_outdated', $e->errorcode);
        }

        $this->assertSame([['type' => 'grade', 'id' => 9, 'min' => 40]], $this->get_conditions($cmid));
    }

    /**
     * A change previewed before the activity was deleted is dropped while the deletion waits for cron.
     */
    public function test_change_to_an_activity_being_deleted_is_dropped(): void {
        global $DB;
        $this->resetAfterTest();

        $conditions = [['type' => 'date', 'd' => '>=', 't' => 1000000]];
        [$course, $cmid] = $this->create_course_with_conditions($conditions);
        $delete = $this->with_fingerprints([
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 0, 'action' => 'delete'],
        ]);
        // The flag course_delete_module() sets when it leaves the deletion to cron.
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $cmid]);
        rebuild_course_cache($course->id, true);

        $this->apply($course->id, $delete);

        $this->assertSame($conditions, $this->get_conditions($cmid));
    }

    /**
     * A change without the fingerprint of the previewed condition is refused.
     */
    public function test_change_without_fingerprint_is_refused(): void {
        $this->resetAfterTest();

        [$course, $cmid] = $this->create_course_with_conditions([['type' => 'date', 'd' => '>=', 't' => 1000000]]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('ai_changes_outdated', 'report_unlocker'));
        ai_apply::execute($course->id, json_encode([
            ['target' => 'module', 'id' => $cmid, 'condition_index' => 0, 'action' => 'delete'],
        ]));
    }

    /**
     * A change to an activity the user's role may not edit applies nothing, not even the changes
     * to other activities in the same request, and a change to a section needs the right to edit
     * the course: core asks for both before restrictions can be changed.
     */
    public function test_change_the_role_may_not_make_applies_nothing(): void {
        global $DB;
        $this->resetAfterTest();

        $date  = ['type' => 'date', 'd' => '>=', 't' => 1000000];
        $grade = ['type' => 'grade', 'id' => 9, 'min' => 40];
        [$course, $locked] = $this->create_course_with_conditions([$date, $grade]);
        $open = (int) $this->getDataGenerator()->create_module('assign', ['course' => $course->id])->cmid;
        $this->set_conditions($open, [$date, $grade]);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $roleid, \context_module::instance($locked));

        $both = $this->with_fingerprints([
            ['target' => 'module', 'id' => $open, 'condition_index' => 0, 'action' => 'delete'],
            ['target' => 'module', 'id' => $locked, 'condition_index' => 0, 'action' => 'delete'],
        ]);
        try {
            $this->apply($course->id, $both);
            $this->fail('A change to an activity the role may not edit was applied.');
        } catch (\required_capability_exception $e) {
            $this->assertSame([$date, $grade], $this->get_conditions($locked));
            $this->assertSame([$date, $grade], $this->get_conditions($open));
        }
        $this->apply($course->id, [$both[0]]);
        $this->assertSame([$grade], $this->get_conditions($open));

        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 1], '*', MUST_EXIST);
        $stored  = json_encode(['op' => '&', 'c' => [$date, $grade], 'showc' => [true, true]]);
        $DB->set_field('course_sections', 'availability', $stored, ['id' => $section->id]);
        rebuild_course_cache($course->id, true);
        assign_capability('moodle/course:update', CAP_PROHIBIT, $roleid, \context_course::instance($course->id));
        try {
            $this->apply($course->id, [
                ['target' => 'section', 'id' => (int) $section->id, 'condition_index' => 0, 'action' => 'delete'],
            ]);
            $this->fail('A change to a section was applied without the right to edit the course.');
        } catch (\required_capability_exception $e) {
            $this->assertSame($stored, $DB->get_field('course_sections', 'availability', ['id' => $section->id]));
        }
    }

    /**
     * Replaces the top-level conditions of an activity.
     *
     * @param int $cmid Course module ID.
     * @param array $conditions Top-level conditions.
     */
    private function set_conditions(int $cmid, array $conditions): void {
        global $DB;

        $DB->set_field(
            'course_modules',
            'availability',
            json_encode(['op' => '&', 'c' => $conditions, 'showc' => array_fill(0, count($conditions), true)]),
            ['id' => $cmid]
        );
        rebuild_course_cache((int) $DB->get_field('course_modules', 'course', ['id' => $cmid]), true);
    }

    /**
     * Creates a course with one activity restricted by the given conditions, and logs in an editing teacher.
     *
     * @param array $conditions Top-level conditions of the activity.
     * @return array [stdClass $course, int $cmid]
     */
    private function create_course_with_conditions(array $conditions): array {
        global $DB;

        $course  = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $mod     = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $DB->set_field(
            'course_modules',
            'availability',
            json_encode(['op' => '&', 'c' => $conditions, 'showc' => array_fill(0, count($conditions), true)]),
            ['id' => $mod->cmid]
        );
        rebuild_course_cache($course->id, true);
        $this->setUser($teacher);

        return [$course, (int) $mod->cmid];
    }

    /**
     * Adds to each change the fingerprint of the stored condition it targets, as the preview does.
     *
     * @param array $changes Changes without fingerprints.
     * @return array The changes with fingerprints.
     */
    private function with_fingerprints(array $changes): array {
        global $DB;

        foreach ($changes as $key => $change) {
            $table = $change['target'] === 'module' ? 'course_modules' : 'course_sections';
            foreach (conditions::parse_all($DB->get_field($table, 'availability', ['id' => $change['id']])) as $cond) {
                if ($cond['index'] === $change['condition_index']) {
                    $changes[$key]['fingerprint'] = conditions::fingerprint($cond);
                }
            }
        }
        return $changes;
    }

    /**
     * Calls the web service with the given changes, fingerprinted as in the preview unless they already are.
     *
     * @param int $courseid Course ID.
     * @param array $changes Changes to apply.
     */
    private function apply(int $courseid, array $changes): void {
        if (!isset($changes[0]['fingerprint'])) {
            $changes = $this->with_fingerprints($changes);
        }
        $result = ai_apply::execute($courseid, json_encode($changes));
        $result = \core_external\external_api::clean_returnvalue(ai_apply::execute_returns(), $result);
        $this->assertTrue($result['applied']);
    }

    /**
     * Returns the stored top-level conditions of an activity.
     *
     * @param int $cmid Course module ID.
     * @return array
     */
    private function get_conditions(int $cmid): array {
        global $DB;

        $availability = json_decode($DB->get_field('course_modules', 'availability', ['id' => $cmid]), true);
        return $availability['c'];
    }
}
