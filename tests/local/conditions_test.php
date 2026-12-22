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
 * Unit and integration tests for the conditions reader.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\local;

/**
 * Tests for report_unlocker\local\conditions.
 *
 * @covers \report_unlocker\local\conditions
 */
final class conditions_test extends \advanced_testcase {
    /**
     * Returns a minimal availability JSON string with one condition.
     *
     * @param array $condition Single condition array.
     * @return string
     */
    private function avail(array $condition): string {
        return json_encode(['op' => '&', 'c' => [$condition], 'showc' => [true]]);
    }

    /**
     * Inputs that must always return an empty array.
     *
     * @return array
     */
    public static function provider_empty_returns(): array {
        return [
            'null'               => [null],
            'empty string'       => [''],
            'malformed json'     => ['{not json}'],
            'array without c'    => ['{"op":"&"}'],
            'empty c array'      => ['{"c":[],"showc":[]}'],
            'c is not an array'  => ['{"c":"string","showc":[]}'],
        ];
    }

    /**
     * Null, empty, and invalid JSON must always return an empty array.
     *
     * @dataProvider provider_empty_returns
     * @param string|null $input
     */
    public function test_empty_returns(?string $input): void {
        $this->assertSame([], conditions::parse_all($input));
    }

    /**
     * A single date condition is parsed with its fields preserved.
     */
    public function test_single_date_condition_parsed_correctly(): void {
        $json = json_encode([
            'c'     => [['type' => 'date', 'd' => '>=', 't' => 1234567890]],
            'showc' => [true],
        ]);

        $result = conditions::parse_all($json);

        $this->assertCount(1, $result);
        $this->assertSame(0, $result[0]['index']);
        $this->assertSame('date', $result[0]['type']);
        $this->assertSame('>=', $result[0]['data']['d']);
        $this->assertSame(1234567890, $result[0]['data']['t']);
    }

    /**
     * Every typed condition in the set is returned in order.
     */
    public function test_multiple_typed_conditions_all_returned(): void {
        $json = json_encode([
            'c' => [
                ['type' => 'date', 'd' => '>=', 't' => 1000],
                ['type' => 'group', 'id' => 5],
                ['type' => 'grouping', 'id' => 3],
                ['type' => 'grade', 'id' => 10, 'min' => 50.0],
                ['type' => 'completion', 'cm' => 20, 'e' => 1],
            ],
            'showc' => [true, true, true, true, true],
        ]);

        $result = conditions::parse_all($json);

        $this->assertCount(5, $result);
        $this->assertSame('date', $result[0]['type']);
        $this->assertSame('group', $result[1]['type']);
        $this->assertSame('grouping', $result[2]['type']);
        $this->assertSame('grade', $result[3]['type']);
        $this->assertSame('completion', $result[4]['type']);
    }

    /**
     * A nested restriction set is returned as a 'nested' type entry.
     */
    public function test_nested_set_returned_as_nested_type(): void {
        $json = json_encode([
            'c' => [
                ['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 1000]]],
            ],
            'showc' => [true],
        ]);

        $result = conditions::parse_all($json);

        $this->assertCount(1, $result);
        $this->assertSame(0, $result[0]['index']);
        $this->assertSame('nested', $result[0]['type']);
        $this->assertSame('&', $result[0]['data']['op']);
        $this->assertTrue($result[0]['showc']);
    }

    /**
     * Nested sets are included as 'nested' type entries.
     * Indices must reflect original positions in the 'c' array so
     * condition_writer::apply_changes can address the right slot.
     */
    public function test_indices_reflect_original_array_positions(): void {
        $json = json_encode([
            'c' => [
                // Index 0: nested set.
                ['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 1000]]],
                // Index 1: date condition.
                ['type' => 'date', 'd' => '>=', 't' => 1234567890],
                // Index 2: group condition.
                ['type' => 'group', 'id' => 7],
            ],
            'showc' => [true, true, true],
        ]);

        $result = conditions::parse_all($json);

        $this->assertCount(3, $result);
        $this->assertSame(0, $result[0]['index']);
        $this->assertSame('nested', $result[0]['type']);
        $this->assertSame(1, $result[1]['index']);
        $this->assertSame('date', $result[1]['type']);
        $this->assertSame(2, $result[2]['index']);
        $this->assertSame('group', $result[2]['type']);
    }

    /**
     * All condition fields are preserved under the 'data' key.
     */
    public function test_all_condition_fields_preserved_in_data_key(): void {
        $condition = ['type' => 'grade', 'id' => 42, 'min' => 30.5, 'max' => 90];
        $json = json_encode(['c' => [$condition], 'showc' => [true]]);

        $result = conditions::parse_all($json);

        $this->assertSame($condition, $result[0]['data']);
    }

    /**
     * A profile condition keyed by a standard field is parsed correctly.
     */
    public function test_profile_condition_with_sf_field(): void {
        $json = json_encode([
            'c' => [['type' => 'profile', 'sf' => 'email', 'op' => 'contains', 'v' => '@example.com']],
            'showc' => [true],
        ]);

        $result = conditions::parse_all($json);

        $this->assertCount(1, $result);
        $this->assertSame('profile', $result[0]['type']);
        $this->assertSame('email', $result[0]['data']['sf']);
    }

    /**
     * A mix of typed and nested entries is fully returned.
     */
    public function test_mixed_typed_and_nested_all_returned(): void {
        $json = json_encode([
            'c' => [
                ['type' => 'group', 'id' => 1],
                ['op' => '|', 'c' => [['type' => 'date', 'd' => '<', 't' => 9999]]],
                ['type' => 'completion', 'cm' => 5, 'e' => 1],
            ],
            'showc' => [true, true, true],
        ]);

        $result = conditions::parse_all($json);

        $this->assertCount(3, $result);
        $this->assertSame(0, $result[0]['index']);
        $this->assertSame('group', $result[0]['type']);
        $this->assertSame(1, $result[1]['index']);
        $this->assertSame('nested', $result[1]['type']);
        $this->assertSame(2, $result[2]['index']);
        $this->assertSame('completion', $result[2]['type']);
    }

    /**
     * The per-condition showc value is returned for each entry.
     */
    public function test_showc_value_returned_per_condition(): void {
        $json = json_encode([
            'c'     => [
                ['type' => 'group', 'id' => 1],
                ['type' => 'date', 'd' => '>=', 't' => 1000],
            ],
            'showc' => [false, true],
        ]);

        $result = conditions::parse_all($json);

        $this->assertCount(2, $result);
        $this->assertFalse($result[0]['showc']);
        $this->assertTrue($result[1]['showc']);
    }

    /**
     * A missing showc value defaults to true.
     */
    public function test_showc_defaults_to_true_when_missing(): void {
        $json = json_encode([
            'c' => [['type' => 'group', 'id' => 1]],
        ]);

        $result = conditions::parse_all($json);

        $this->assertCount(1, $result);
        $this->assertTrue($result[0]['showc']);
    }

    /**
     * Every returned entry carries a showc key.
     */
    public function test_showc_key_present_in_every_returned_entry(): void {
        $json = json_encode([
            'c'     => [
                ['type' => 'completion', 'cm' => 5, 'e' => 1],
                ['type' => 'grade', 'id' => 10],
                ['type' => 'date', 'd' => '>=', 't' => 0],
            ],
            'showc' => [true, false, true],
        ]);

        $result = conditions::parse_all($json);

        foreach ($result as $cond) {
            $this->assertArrayHasKey('showc', $cond);
        }
        $this->assertSame([true, false, true], array_column($result, 'showc'));
    }

    /**
     * A course without groups returns an empty map.
     */
    public function test_get_groups_returns_empty_for_course_without_groups(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->assertSame([], conditions::get_groups($course->id));
    }

    /**
     * Groups are returned as an id => name map.
     */
    public function test_get_groups_returns_correct_id_name_map(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $g1 = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Alpha']);
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Beta']);

        $result = conditions::get_groups($course->id);

        $this->assertArrayHasKey($g1->id, $result);
        $this->assertArrayHasKey($g2->id, $result);
        $this->assertSame('Alpha', $result[$g1->id]);
        $this->assertSame('Beta', $result[$g2->id]);
    }

    /**
     * Groups from other courses are not returned.
     */
    public function test_get_groups_does_not_return_groups_from_other_courses(): void {
        $this->resetAfterTest();
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_group(['courseid' => $course2->id, 'name' => 'Foreign']);

        $result = conditions::get_groups($course1->id);

        $this->assertSame([], $result);
    }

    /**
     * A course without groupings returns an empty map.
     */
    public function test_get_groupings_returns_empty_for_course_without_groupings(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->assertSame([], conditions::get_groupings($course->id));
    }

    /**
     * Groupings are returned as an id => name map.
     */
    public function test_get_groupings_returns_correct_id_name_map(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $gr1 = $this->getDataGenerator()->create_grouping(['courseid' => $course->id, 'name' => 'Set A']);
        $gr2 = $this->getDataGenerator()->create_grouping(['courseid' => $course->id, 'name' => 'Set B']);

        $result = conditions::get_groupings($course->id);

        $this->assertSame('Set A', $result[$gr1->id]);
        $this->assertSame('Set B', $result[$gr2->id]);
    }

    /**
     * One entry is returned per course section.
     */
    public function test_get_filter_sections_returns_one_entry_per_section(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 3]);

        $result = conditions::get_filter_sections($course->id);

        // Section 0 (General) + 3 topic sections = 4 total.
        $this->assertCount(4, $result);
        foreach ($result as $section) {
            $this->assertArrayHasKey('num', $section);
            $this->assertArrayHasKey('name', $section);
        }
    }

    /**
     * Section numbers are returned sequentially.
     */
    public function test_get_filter_sections_section_nums_are_sequential(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);

        $result = conditions::get_filter_sections($course->id);
        $nums   = array_column($result, 'num');

        $this->assertSame([0, 1, 2], $nums);
    }

    /**
     * Modules without restrictions yield no entries.
     */
    public function test_get_module_conditions_returns_empty_when_no_restrictions(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);

        $this->assertSame([], conditions::get_module_conditions($course->id));
    }

    /**
     * A module with an availability restriction yields one entry.
     */
    public function test_get_module_conditions_returns_entry_when_availability_set(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $mod    = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $DB->set_field(
            'course_modules',
            'availability',
            $this->avail(['type' => 'date', 'd' => '>=', 't' => 1000000]),
            ['id' => $mod->cmid]
        );
        rebuild_course_cache($course->id, true);

        $result = conditions::get_module_conditions($course->id);

        $this->assertCount(1, $result);
        $this->assertSame('module', $result[0]['type']);
        $this->assertSame($mod->cmid, $result[0]['id']);
        $this->assertSame(['date'], $result[0]['types']);
        $this->assertCount(1, $result[0]['conditions']);
    }

    /**
     * Multiple restricted modules yield multiple entries.
     */
    public function test_get_module_conditions_returns_multiple_entries(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $mod1   = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $mod2   = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);

        $avail = $this->avail(['type' => 'group', 'id' => 1]);
        $DB->set_field('course_modules', 'availability', $avail, ['id' => $mod1->cmid]);
        $DB->set_field('course_modules', 'availability', $avail, ['id' => $mod2->cmid]);
        rebuild_course_cache($course->id, true);

        $result = conditions::get_module_conditions($course->id);

        $this->assertCount(2, $result);
    }

    /**
     * The types array deduplicates repeated condition types.
     */
    public function test_get_module_conditions_deduplicates_types(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $mod    = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $json   = json_encode([
            'op'   => '&',
            'c'    => [
                ['type' => 'date', 'd' => '>=', 't' => 1000],
                ['type' => 'date', 'd' => '<', 't' => 9000],
            ],
            'showc' => [true, true],
        ]);
        $DB->set_field('course_modules', 'availability', $json, ['id' => $mod->cmid]);
        rebuild_course_cache($course->id, true);

        $result = conditions::get_module_conditions($course->id);

        // Two date conditions but types array must be deduplicated.
        $this->assertSame(['date'], $result[0]['types']);
        $this->assertCount(2, $result[0]['conditions']);
    }

    /**
     * An unrestricted course yields no section entries.
     */
    public function test_get_section_conditions_returns_empty_for_unrestricted_course(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $this->assertSame([], conditions::get_section_conditions($course->id));
    }

    /**
     * A restricted section is detected and described.
     */
    public function test_get_section_conditions_detects_restricted_section(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 1]);
        $DB->set_field(
            'course_sections',
            'availability',
            $this->avail(['type' => 'group', 'id' => 2]),
            ['id' => $section->id]
        );

        $result = conditions::get_section_conditions($course->id);

        $this->assertCount(1, $result);
        $this->assertSame('section', $result[0]['type']);
        $this->assertSame((int) $section->id, $result[0]['id']);
        $this->assertSame(1, $result[0]['sectionnum']);
    }

    /**
     * A nameless section shows the course format's default name, as the course page does: the
     * dates of the week in a weekly course.
     */
    public function test_get_section_conditions_uses_the_format_default_name(): void {
        $this->resetAfterTest();
        global $DB;

        $course  = $this->getDataGenerator()->create_course(['numsections' => 1, 'format' => 'weeks']);
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 1]);

        // Ensure name is null/empty so the fallback is triggered.
        $DB->set_field('course_sections', 'name', null, ['id' => $section->id]);
        $DB->set_field(
            'course_sections',
            'availability',
            $this->avail(['type' => 'date', 'd' => '>=', 't' => 1000]),
            ['id' => $section->id]
        );

        rebuild_course_cache($course->id, true);

        $result = conditions::get_section_conditions($course->id);

        $expected = course_get_format($course)->get_default_section_name(get_fast_modinfo($course)->get_section_info(1));
        $this->assertCount(1, $result);
        $this->assertSame($expected, $result[0]['name']);
        $this->assertNotSame(get_string('section', 'report_unlocker', 1), $expected);
    }

    /**
     * Modules without completion tracking are excluded.
     */
    public function test_get_cms_with_completion_excludes_modules_without_tracking(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->getDataGenerator()->create_module('assign', [
            'course'     => $course->id,
            'completion' => 0,
        ]);

        $this->assertSame([], conditions::get_cms_with_completion($course->id));
    }

    /**
     * Modules with completion tracking are included.
     */
    public function test_get_cms_with_completion_includes_modules_with_tracking(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $mod    = $this->getDataGenerator()->create_module('assign', [
            'course'     => $course->id,
            'completion' => 1,
        ]);

        $result = conditions::get_cms_with_completion($course->id);

        $this->assertArrayHasKey($mod->cmid, $result);
    }

    /**
     * Standard profile fields are always present.
     */
    public function test_get_profile_fields_always_contains_standard_fields(): void {
        $this->resetAfterTest();

        $result = conditions::get_profile_fields();

        $this->assertIsArray($result);
        // Must have at least one group.
        $this->assertNotEmpty($result);

        // Flatten all keys across groups.
        $allkeys = [];
        foreach ($result as $options) {
            $allkeys = array_merge($allkeys, array_keys($options));
        }

        // Standard fields supported by core availability_profile must be present.
        $this->assertContains('sf:email', $allkeys);
        $this->assertContains('sf:firstname', $allkeys);
    }

    /**
     * Custom profile fields are included when present.
     */
    public function test_get_profile_fields_includes_custom_fields_when_present(): void {
        $this->resetAfterTest();
        \availability_profile\condition::wipe_static_cache();
        global $DB;

        $DB->insert_record('user_info_field', (object) [
            'shortname'    => 'studentid',
            'name'         => 'Student ID',
            'datatype'     => 'text',
            'description'  => '',
            'descriptionformat' => 0,
            'categoryid'   => 1,
            'sortorder'    => 1,
            'required'     => 0,
            'locked'       => 0,
            'visible'      => 2,
            'forceunique'  => 0,
            'signup'       => 0,
            'defaultdata'  => '',
            'defaultdataformat' => 0,
            'param1'       => '',
            'param2'       => '',
            'param3'       => '',
            'param4'       => '',
            'param5'       => '',
        ]);

        $result = conditions::get_profile_fields();

        $allkeys = [];
        foreach ($result as $options) {
            $allkeys = array_merge($allkeys, array_keys($options));
        }
        $this->assertContains('cf:studentid', $allkeys);
    }

    /**
     * A text area field is not offered: core cannot evaluate a restriction on it.
     */
    public function test_get_profile_fields_leaves_out_fields_core_cannot_evaluate(): void {
        $this->resetAfterTest();
        \availability_profile\condition::wipe_static_cache();
        $this->getDataGenerator()->create_custom_profile_field(
            ['shortname' => 'studentid', 'name' => 'Student ID', 'datatype' => 'text']
        );
        $this->getDataGenerator()->create_custom_profile_field(
            ['shortname' => 'biography', 'name' => 'Biography', 'datatype' => 'textarea']
        );

        $custom = conditions::get_profile_fields()[get_string('profilecustomfields', 'report_unlocker')];

        $this->assertSame(['cf:studentid' => 'Student ID'], $custom);
    }

    /**
     * An activity waiting to be deleted is not listed, as the course page no longer shows it.
     */
    public function test_get_module_conditions_leaves_out_activities_being_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        // With the recycle bin on, core leaves the deletion to cron.
        set_config('coursebinenable', 1, 'tool_recyclebin');
        $course = $this->getDataGenerator()->create_course();
        $avail  = $this->avail(['type' => 'date', 'd' => '>=', 't' => 1000000]);
        $kept    = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $deleted = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        foreach ([$kept, $deleted] as $mod) {
            $DB->set_field('course_modules', 'availability', $avail, ['id' => $mod->cmid]);
        }
        rebuild_course_cache($course->id, true);

        // Course_delete_module() is deprecated from Moodle 5.2, where the format action replaces it.
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($course->id)->delete($deleted->cmid, true);
        } else {
            course_delete_module($deleted->cmid, true);
        }

        $this->assertEquals(1, $DB->get_field('course_modules', 'deletioninprogress', ['id' => $deleted->cmid]));
        $this->assertSame([(int) $kept->cmid], array_column(conditions::get_module_conditions($course->id), 'id'));
    }

    /**
     * Only one optgroup is returned when there are no custom fields.
     */
    public function test_get_profile_fields_returns_single_group_when_no_custom_fields(): void {
        $this->resetAfterTest();
        \availability_profile\condition::wipe_static_cache();

        $result = conditions::get_profile_fields();

        // With no custom fields, the result should have exactly one optgroup.
        $this->assertCount(1, $result);
    }

    /**
     * Data provider: both values of the formatstringstriptags setting.
     *
     * @return array
     */
    public static function striptags_provider(): array {
        return ['tags stripped' => [1], 'tags kept' => [0]];
    }

    /**
     * The course lists hold plain text, with filters such as multilang applied: each page that
     * shows them escapes them once.
     *
     * @dataProvider striptags_provider
     * @param int $striptags Value of the formatstringstriptags setting.
     */
    public function test_lists_return_plain_text(int $striptags): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $CFG->enablecompletion = 1;
        set_config('formatstringstriptags', $striptags);
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        \filter_manager::reset_caches();

        $multilang = '<span lang="en" class="multilang">Alpha</span><span lang="xx" class="multilang">Alfa</span> & co';
        $generator = $this->getDataGenerator();
        $course    = $generator->create_course(['enablecompletion' => 1]);
        $group     = $generator->create_group(['courseid' => $course->id, 'name' => $multilang]);
        $grouping  = $generator->create_grouping(['courseid' => $course->id, 'name' => 'Set A & B']);
        $page      = $generator->create_module('page', [
            'course' => $course->id, 'name' => 'Quiz & review', 'completion' => 1,
        ]);
        $gradeitem = $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Essay & oral']);
        $DB->set_field('course_sections', 'name', 'Unit 1 & 2', ['course' => $course->id, 'section' => 1]);
        $field = $generator->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'code', 'name' => 'Code & ID',
        ]);
        \availability_profile\condition::wipe_static_cache();
        rebuild_course_cache($course->id, true);

        $this->assertSame('Alpha & co', conditions::get_groups($course->id)[$group->id]);
        $this->assertSame('Set A & B', conditions::get_groupings($course->id)[$grouping->id]);
        $this->assertSame('Quiz & review', conditions::get_cms_with_completion($course->id)[$page->cmid]);
        $this->assertSame('Essay & oral', conditions::get_grade_items($course->id)[$gradeitem->id]);
        $sections = array_column(conditions::get_filter_sections($course->id), 'name', 'num');
        $this->assertSame('Unit 1 & 2', $sections[1]);
        $profile = conditions::get_profile_fields();
        $this->assertSame('Code & ID', $profile[get_string('profilecustomfields', 'report_unlocker')]['cf:' . $field->shortname]);
    }

    /**
     * A subsection's restrictions are listed once, under its module: its section carries the same
     * restrictions and is left out of the section entries.
     */
    public function test_subsection_restrictions_are_listed_once(): void {
        $this->resetAfterTest();
        \core_plugin_manager::resolve_plugininfo_class('mod')::enable_plugin('subsection', 1);
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $json   = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 1000000]], 'showc' => [true]]);
        $module = $this->getDataGenerator()->create_module('subsection', [
            'course' => $course->id, 'section' => 1, 'availability' => $json,
        ]);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1]);
        \course_update_section($course, get_fast_modinfo($course)->get_section_info(1), ['availability' => $json]);

        $this->assertSame([(int) $module->cmid], array_column(conditions::get_module_conditions($course->id), 'id'));
        $this->assertSame([1], array_column(conditions::get_section_conditions($course->id), 'sectionnum'));
    }

    /**
     * A restriction type is labelled by the report's own string, and a type nobody provides,
     * or a stored value that is not a plugin name, as unknown with its stored name.
     */
    public function test_type_label(): void {
        $this->assertSame(get_string('conditiontype_date', 'report_unlocker'), conditions::type_label('date'));
        foreach (['nosuchtype', 'Not a type!'] as $type) {
            $this->assertSame(get_string('conditiontype_unknownname', 'report_unlocker', $type), conditions::type_label($type));
        }
    }

    /**
     * A third-party restriction type is labelled by its availability plugin's name, not by its
     * internal name. Needs an installed availability plugin the report has no label for.
     */
    public function test_type_label_uses_the_availability_plugin_name(): void {
        $strings = get_string_manager();
        foreach (array_keys(\core_component::get_plugin_list('availability')) as $type) {
            if (!$strings->string_exists('conditiontype_' . $type, 'report_unlocker')) {
                $this->assertSame(get_string('title', 'availability_' . $type), conditions::type_label($type));
                return;
            }
        }
        $this->markTestSkipped('Every installed availability plugin has a label of the report.');
    }

    /**
     * A grade item whose activity is not found is named after the module type's name.
     */
    public function test_grade_item_without_activity_uses_the_module_name(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $item = $this->getDataGenerator()->create_grade_item([
            'courseid' => $course->id, 'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => 99999,
            'itemname' => '', 'itemnumber' => 0,
        ]);

        $this->assertSame(
            get_string('modulename', 'mod_assign') . ' #99999',
            conditions::get_grade_items($course->id)[$item->id]
        );
    }

    /**
     * An entry is editable only when core lets the user edit it: the activity for an activity
     * (moodle/course:manageactivities in the module), the course for a section (moodle/course:update).
     */
    public function test_entries_say_whether_the_user_may_edit_them(): void {
        global $DB;
        $this->resetAfterTest();

        $course  = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $open    = (int) $this->getDataGenerator()->create_module('page', ['course' => $course->id])->cmid;
        $locked  = (int) $this->getDataGenerator()->create_module('page', ['course' => $course->id])->cmid;
        $date    = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 1000000]], 'showc' => [true]]);
        foreach ([$open, $locked] as $cmid) {
            $DB->set_field('course_modules', 'availability', $date, ['id' => $cmid]);
        }
        $DB->set_field('course_sections', 'availability', $date, ['course' => $course->id, 'section' => 1]);
        rebuild_course_cache($course->id, true);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $roleid, \context_module::instance($locked));
        $this->setUser($teacher);

        $editable = array_column(conditions::get_module_conditions($course->id), 'editable', 'id');
        $this->assertSame([$open => true, $locked => false], $editable);
        $this->assertSame([true], array_column(conditions::get_section_conditions($course->id), 'editable'));

        assign_capability('moodle/course:update', CAP_PROHIBIT, $roleid, \context_course::instance($course->id));
        $this->assertSame([false], array_column(conditions::get_section_conditions($course->id), 'editable'));
    }

    /**
     * The grade items offered are the ones the core restriction form offers: the course and
     * category totals and an activity's second item (a workshop's assessment grade) included,
     * named as core names them, but not the items of an activity being deleted.
     */
    public function test_grade_items_are_the_ones_core_offers(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course    = $generator->create_course();
        $category  = $generator->create_grade_category(['courseid' => $course->id, 'fullname' => 'Labs & essays']);
        $workshop  = $generator->create_module('workshop', ['course' => $course->id, 'name' => 'Peer review']);
        $deleted   = $generator->create_module('assign', ['course' => $course->id, 'name' => 'Old task']);
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $deleted->cmid]);
        rebuild_course_cache($course->id, true);

        $items = conditions::get_grade_items($course->id);

        $courseitem   = \grade_item::fetch_course_item($course->id);
        $categoryitem = \grade_category::fetch(['id' => $category->id])->load_grade_item();
        $this->assertSame(get_string('coursetotal', 'grades'), $items[$courseitem->id]);
        $this->assertSame(
            get_string('categorytotalfull', 'grades', (object) ['category' => 'Labs & essays']),
            $items[$categoryitem->id]
        );
        $workshopitems = \grade_item::fetch_all([
            'courseid' => $course->id, 'itemmodule' => 'workshop', 'iteminstance' => $workshop->id,
        ]);
        $this->assertCount(2, $workshopitems);
        foreach ($workshopitems as $item) {
            $this->assertSame($item->get_name(true), $items[$item->id]);
        }
        $deleteditem = \grade_item::fetch([
            'courseid' => $course->id, 'itemmodule' => 'assign', 'iteminstance' => $deleted->id,
        ]);
        $this->assertArrayNotHasKey($deleteditem->id, $items);

        $expected = array_keys(\grade_item::fetch_all(['courseid' => $course->id]));
        $expected = array_values(array_diff($expected, [$deleteditem->id]));
        $actual   = array_keys($items);
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
    }

    /**
     * Each activity's own grade items are mapped to its course module: both items of a workshop,
     * the one item of an assignment, and no course or category total.
     */
    public function test_own_grade_items_are_mapped_to_their_activity(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course    = $generator->create_course();
        $workshop  = $generator->create_module('workshop', ['course' => $course->id]);
        $assign    = $generator->create_module('assign', ['course' => $course->id]);

        $own = conditions::get_own_grade_items($course->id);

        $ids = fn(string $module, int $instance): array => array_map('intval', array_keys(\grade_item::fetch_all([
            'courseid' => $course->id, 'itemmodule' => $module, 'iteminstance' => $instance,
        ])));
        $this->assertEqualsCanonicalizing($ids('workshop', (int) $workshop->id), $own[(int) $workshop->cmid]);
        $this->assertSame($ids('assign', (int) $assign->id), $own[(int) $assign->cmid]);
        $this->assertCount(2, $own);
    }

    /**
     * Creates a course with a PlayerHUD block holding the items Shield and Sword, Sword disabled, and the
     * class Mage.
     *
     * @return int[] Course ID, Shield ID, Sword ID and Mage ID.
     */
    private function create_playerhud_course(): array {
        global $DB;
        if (\core_component::get_component_directory('block_playerhud') === null) {
            $this->markTestSkipped('block_playerhud is not installed.');
        }
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $block = $this->getDataGenerator()->create_block('playerhud', [
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);
        // The columns the item form of the block writes (block_playerhud\output\manage\tab_items).
        $item = fn(string $name): int => (int) $DB->insert_record('block_playerhud_items', (object) [
            'blockinstanceid' => $block->id, 'name' => $name, 'xp' => 0, 'enabled' => 1,
            'required_class_id' => '0', 'secret' => 0, 'tradable' => 1,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        $shield = $item('Shield');
        $sword = $item('Sword');
        $this->assertTrue(\block_playerhud\controller\items::toggle_item($sword, (int) $block->id));
        $classid = (int) $DB->insert_record('block_playerhud_classes', (object) [
            'blockinstanceid' => $block->id, 'name' => 'Mage', 'base_hp' => 100,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        return [(int) $course->id, $shield, $sword, $classid];
    }

    /**
     * Reads the PlayerHUD lists with some block methods made to look missing.
     *
     * @param int $courseid Course ID.
     * @param string[] $hidden Methods to hide, as "class::method".
     * @return array The lists from conditions::get_playerhud_data().
     */
    private function playerhud_data_without(int $courseid, array $hidden): array {
        conditions::hide_playerhud_methods_for_tests($hidden);
        try {
            return conditions::get_playerhud_data($courseid);
        } finally {
            conditions::hide_playerhud_methods_for_tests([]);
        }
    }

    /**
     * Every PlayerHUD item is listed, as the restriction form of availability_playerhud lists them,
     * and a disabled one is marked: a restriction on it still counts what a student holds.
     */
    public function test_playerhud_items_include_disabled_ones(): void {
        [$courseid, $shield, $sword, $classid] = $this->create_playerhud_course();

        $data = conditions::get_playerhud_data($courseid);

        $this->assertSame([
            $shield => 'Shield',
            $sword => get_string('playerhuditemdisabled', 'report_unlocker', 'Sword'),
        ], $data['items']);
        $this->assertSame([$classid => 'Mage'], $data['classes']);
    }

    /**
     * A block older than get_enabled_names() lists every item without a mark.
     */
    public function test_playerhud_block_without_enabled_names_marks_nothing(): void {
        [$courseid, $shield, $sword, $classid] = $this->create_playerhud_course();

        $data = $this->playerhud_data_without($courseid, [
            \block_playerhud\local\external_items::class . '::get_enabled_names',
        ]);

        $this->assertSame([$shield => 'Shield', $sword => 'Sword'], $data['items']);
        $this->assertSame([$classid => 'Mage'], $data['classes']);
    }

    /**
     * A block older than its API lists nothing, as a course without the block does, instead of
     * reading the block's tables.
     */
    public function test_playerhud_block_without_api_lists_nothing(): void {
        [$courseid] = $this->create_playerhud_course();
        $empty = ['items' => [], 'classes' => []];

        $this->assertSame($empty, $this->playerhud_data_without($courseid, [
            \block_playerhud\local\external_items::class . '::get_names',
        ]));
        $this->assertSame($empty, $this->playerhud_data_without($courseid, [
            \block_playerhud\game::class . '::get_class_names',
        ]));
    }
}
