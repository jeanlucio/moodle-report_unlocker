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
 * Tests for the report form.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\form;

use report_unlocker\local\conditions;

/**
 * Tests for report_unlocker\form\conditions_form.
 *
 * @package    report_unlocker
 * @covers     \report_unlocker\form\conditions_form
 */
final class conditions_form_test extends \advanced_testcase {
    /** @var \stdClass The test course. */
    private \stdClass $course;

    /** @var int[] Course module IDs of the activities, in course order. */
    private array $cmids = [];

    /**
     * Creates a course with three activities that track completion; the third one is restricted
     * by the completion of the first and by an opening date.
     */
    protected function setUp(): void {
        global $CFG, $DB, $PAGE;
        parent::setUp();
        require_once($CFG->libdir . '/formslib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = 1;

        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        foreach (['First', 'Second', 'Third'] as $name) {
            $mod = $this->getDataGenerator()->create_module('page', [
                'course' => $this->course->id, 'name' => $name, 'completion' => 1,
            ]);
            $this->cmids[] = (int) $mod->cmid;
        }
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [
                ['type' => 'completion', 'cm' => $this->cmids[0], 'e' => 1],
                ['type' => 'date', 'd' => '>=', 't' => make_timestamp(2031, 3, 15, 10, 30)],
            ],
            'showc' => [true, true],
        ]), ['id' => $this->cmids[2]]);
        rebuild_course_cache($this->course->id, true);

        $PAGE->set_url('/report/unlocker/index.php', ['id' => $this->course->id]);
    }

    /**
     * Builds the form the way index.php does.
     *
     * @param bool $canedit Whether the user may change the restrictions.
     * @return conditions_form
     */
    private function build_form(bool $canedit = true): conditions_form {
        $id = (int) $this->course->id;
        return new conditions_form(null, [
            'courseid'      => $id,
            'modules'       => conditions::get_module_conditions($id),
            'sections'      => conditions::get_section_conditions($id),
            'groups'        => conditions::get_groups($id),
            'groupings'     => conditions::get_groupings($id),
            'gradeitems'    => conditions::get_grade_items($id),
            'owngradeitems' => conditions::get_own_grade_items($id),
            'completioncms' => conditions::get_cms_with_completion($id),
            'profilefields' => conditions::get_profile_fields(),
            'playerhuddata' => conditions::get_playerhud_data($id),
            'canedit'       => $canedit,
        ]);
    }

    /**
     * Returns the options of one select in the rendered form.
     *
     * @param string $html Rendered form.
     * @param string $name Select name.
     * @return array Map of option value => [label, selected]; numeric values become integer keys.
     */
    private function get_options(string $html, string $name): array {
        $pattern = '/<select[^>]*name="' . preg_quote($name, '/') . '"[^>]*>(.*?)<\/select>/s';
        $this->assertSame(1, preg_match($pattern, $html, $m));
        preg_match_all('/<option value="([^"]*)"([^>]*)>([^<]*)<\/option>/', $m[1], $options, PREG_SET_ORDER);
        $result = [];
        foreach ($options as $option) {
            $result[$option[1]] = [$option[3], str_contains($option[2], 'selected')];
        }
        return $result;
    }

    /**
     * On display, the completion select carries only the stored activity, selected, and the page
     * carries the full list once, in course order.
     */
    public function test_display_sends_each_list_once(): void {
        $html = $this->build_form()->render();
        $prefix = 'mod_' . $this->cmids[2] . '_';

        $this->assertSame(
            [$this->cmids[0] => ['First', true]],
            $this->get_options($html, $prefix . '0_completion')
        );
        $this->assertStringContainsString('data-unlocker-list="completion"', $html);

        $this->assertSame(1, preg_match(
            '/<script type="application\/json" id="' . conditions_form::LISTS_ELEMENT_ID . '">(.*?)<\/script>/s',
            $html,
            $m
        ));
        $lists = json_decode($m[1], true);
        $this->assertSame(
            [[$this->cmids[0], 'First'], [$this->cmids[1], 'Second'], [$this->cmids[2], 'Third']],
            $lists['completion']
        );
    }

    /**
     * A submitted activity that was not among the displayed options is still accepted: on
     * submission the select carries the full list.
     */
    public function test_submission_accepts_an_activity_from_the_full_list(): void {
        $prefix = 'mod_' . $this->cmids[2] . '_';
        conditions_form::mock_submit([
            'id' => $this->course->id,
            $prefix . '0_completion' => $this->cmids[1],
            $prefix . '0_completion_e' => 1,
        ]);

        $data = $this->build_form()->get_data();

        $this->assertNotNull($data);
        $this->assertSame($this->cmids[1], (int) $data->{$prefix . '0_completion'});
    }

    /**
     * Stored values are shown as defaults, and the date selector offers only the years around
     * the course's dates instead of 1900 to 2050.
     */
    public function test_defaults_and_year_range(): void {
        $html = $this->build_form()->render();
        $prefix = 'mod_' . $this->cmids[2] . '_1';

        $years = $this->get_options($html, $prefix . '[year]');
        $current = (int) \core_calendar\type_factory::get_calendar_instance()->timestamp_to_date_array(time())['year'];
        $this->assertSame($current - 1, array_key_first($years));
        $this->assertSame(2031, array_key_last($years));
        $this->assertTrue($years[2031][1]);
        $this->assertArrayNotHasKey(1900, $years);

        $this->assertTrue($this->get_options($html, $prefix . '[month]')[3][1]);
        $this->assertTrue($this->get_options($html, $prefix . '[day]')[15][1]);
        $this->assertTrue($this->get_options($html, $prefix . '[minute]')[30][1]);
    }

    /**
     * Stored values that the lists do not offer: the "previous activity" of a completion condition,
     * and a grade item, group, grouping, custom profile field, PlayerHUD item and PlayerHUD class that
     * were deleted.
     *
     * @return array Data sets of [condition, select name suffix, stored select value, option label].
     */
    public static function values_missing_from_the_lists_provider(): array {
        return [
            'previous activity' => [
                ['type' => 'completion', 'cm' => -1, 'e' => 1],
                '_completion', -1, ['option_previous', 'availability_completion', null],
            ],
            'deleted grade item' => [
                ['type' => 'grade', 'id' => 999999, 'min' => 50.0],
                '_grade', 999999, ['gradeitemnotfound', 'report_unlocker', 999999],
            ],
            'deleted group' => [
                ['type' => 'group', 'id' => 888888],
                '_group', 888888, ['groupnotfound', 'report_unlocker', 888888],
            ],
            'deleted grouping' => [
                ['type' => 'grouping', 'id' => 777777],
                '_grouping', 777777, ['groupingnotfound', 'report_unlocker', 777777],
            ],
            'deleted custom profile field' => [
                ['type' => 'profile', 'cf' => 'gonefield', 'op' => 'isequalto', 'v' => 'x'],
                '_profile_field', 'cf:gonefield', ['profilefieldnotfound', 'report_unlocker', 'gonefield'],
            ],
            'deleted PlayerHUD item' => [
                ['type' => 'playerhud', 'subtype' => 'item', 'itemid' => 666666, 'itemqty' => 1, 'itemop' => '>='],
                '_ph_itemid', 666666, ['playerhuditemnotfound', 'report_unlocker', 666666],
            ],
            'deleted PlayerHUD class' => [
                ['type' => 'playerhud', 'subtype' => 'class', 'classid' => 555555],
                '_ph_classid', 555555, ['playerhudclassnotfound', 'report_unlocker', 555555],
            ],
        ];
    }

    /**
     * A stored value the list does not offer keeps its own option, selected, and submitting the
     * form as displayed gives back the stored value instead of the first option of the list.
     *
     * @dataProvider values_missing_from_the_lists_provider
     * @param array $condition Stored condition.
     * @param string $suffix Select name suffix.
     * @param int|string $stored Stored select value.
     * @param array $label Option label as [string key, component, parameter].
     */
    public function test_value_missing_from_the_list_survives_a_save(
        array $condition,
        string $suffix,
        $stored,
        array $label
    ): void {
        global $DB;
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&', 'c' => [$condition], 'showc' => [true],
        ]), ['id' => $this->cmids[1]]);
        rebuild_course_cache($this->course->id, true);
        $name = 'mod_' . $this->cmids[1] . '_0' . $suffix;

        $options  = $this->get_options($this->build_form()->render(), $name);
        $selected = array_keys(array_filter($options, fn($option) => $option[1]));
        $this->assertSame([$stored], $selected);
        $this->assertSame(get_string(...$label), $options[$stored][0]);

        conditions_form::mock_submit(['id' => $this->course->id, $name => $stored]);
        $data = $this->build_form()->get_data();

        $this->assertNotNull($data);
        $this->assertEquals($stored, $data->$name);
    }

    /**
     * Data provider for test_grade_range_validation().
     *
     * @return array Data sets of [minimum, maximum, removed, expected error string key or null].
     */
    public static function grade_range_provider(): array {
        return [
            'both empty' => ['', '', 0, null],
            'decimal comma' => ['7,5', '', 0, null],
            'decimal point' => ['', '99.5', 0, null],
            'not a number' => ['abc', '', 0, 'error_invalidnumber'],
            'above 100' => ['', '120', 0, 'error_invalidnumber'],
            'negative' => ['-5', '', 0, 'error_invalidnumber'],
            'backward range' => ['80', '50', 0, 'error_backwardrange'],
            'equal bounds' => ['50', '50', 0, 'error_backwardrange'],
            'removed condition is not checked' => ['abc', '', 1, null],
        ];
    }

    /**
     * Grade bounds are checked as the core grade condition form checks them, on the row of the
     * condition; a condition being removed is not checked.
     *
     * @dataProvider grade_range_provider
     * @param string $min Typed minimum.
     * @param string $max Typed maximum.
     * @param int $removed Whether the condition's remove box is ticked.
     * @param string|null $error Expected error string key in availability_grade, or null for none.
     */
    public function test_grade_range_validation(string $min, string $max, int $removed, ?string $error): void {
        $prefix = 'mod_' . $this->cmids[1] . '_0';
        $errors = $this->build_form()->validation([
            'id' => $this->course->id,
            $prefix . '_grade' => 7,
            $prefix . '_grade_min' => $min,
            $prefix . '_grade_max' => $max,
            $prefix . '_remove' => $removed,
        ], []);

        $expected = $error === null ? [] : ['grp_' . $prefix . '_grade_min' => get_string($error, 'availability_grade')];
        $this->assertSame($expected, $errors);
    }

    /**
     * A decimal comma is read as the decimal separator, not dropped: "7,5" is 7.5, not 7.
     */
    public function test_grade_bound_with_decimal_comma_is_read(): void {
        $this->assertSame(7.5, conditions_form::parse_percent(' 7,5 '));
        $this->assertSame(100.0, conditions_form::parse_percent('100'));
        $this->assertNull(conditions_form::parse_percent(''));
        $this->assertFalse(conditions_form::parse_percent('1e2'));
    }

    /**
     * The operator selects name the fields that report_unlocker/toggles hides: the entry operator
     * names its prefix, and a profile operator names the group that holds its value input.
     */
    public function test_operators_name_the_fields_they_toggle(): void {
        global $DB;
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [['type' => 'profile', 'sf' => 'city', 'op' => 'isempty']],
            'showc' => [true],
        ]), ['id' => $this->cmids[1]]);
        rebuild_course_cache($this->course->id, true);

        $html = $this->build_form()->render();
        $prefix = 'mod_' . $this->cmids[1];

        $this->assertSame(1, preg_match(
            '/<select[^>]*name="' . $prefix . '_op"[^>]*data-unlocker-entryop="' . $prefix . '"/',
            $html
        ));
        $this->assertSame(1, preg_match(
            '/<select[^>]*name="' . $prefix . '_0_profile_op"[^>]*data-unlocker-valuerow="([^"]+)"/',
            $html,
            $m
        ));
        $this->assertStringContainsString('id="fgroup_id_' . $m[1] . '"', $html);
        $this->assertStringContainsString('name="' . $prefix . '_0_profile_val"', $html);
    }

    /**
     * A stored activity that no longer tracks completion keeps its own option, so saving the
     * form does not replace it with another activity.
     */
    public function test_activity_without_completion_keeps_its_option(): void {
        global $DB;
        $DB->set_field('course_modules', 'completion', 0, ['id' => $this->cmids[0]]);
        rebuild_course_cache($this->course->id, true);

        $html = $this->build_form()->render();
        $options = $this->get_options($html, 'mod_' . $this->cmids[2] . '_0_completion');

        $this->assertSame([$this->cmids[0]], array_keys($options));
        $orphan = get_string('activitynotfound', 'report_unlocker', $this->cmids[0]);
        $this->assertSame($orphan, $options[$this->cmids[0]][0]);
        $this->assertTrue($options[$this->cmids[0]][1]);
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
     * Names reach the page escaped once, and the search attribute is the lowercase plain name,
     * accented capitals included.
     *
     * @dataProvider striptags_provider
     * @param int $striptags Value of the formatstringstriptags setting.
     */
    public function test_names_are_escaped_once(int $striptags): void {
        global $DB;
        set_config('formatstringstriptags', $striptags);
        $names = [0 => 'Quiz & review', 2 => 'Época & Ética'];
        foreach ($names as $position => $name) {
            $cm = get_coursemodule_from_id('page', $this->cmids[$position], 0, false, MUST_EXIST);
            $DB->set_field('page', 'name', $name, ['id' => $cm->instance]);
        }
        rebuild_course_cache($this->course->id, true);

        $html = $this->build_form()->render();

        $options = $this->get_options($html, 'mod_' . $this->cmids[2] . '_0_completion');
        $this->assertSame('Quiz &amp; review', $options[$this->cmids[0]][0]);

        $this->assertSame(1, preg_match(
            '/<script type="application\/json" id="' . conditions_form::LISTS_ELEMENT_ID . '">(.*?)<\/script>/s',
            $html,
            $m
        ));
        $lists = json_decode($m[1], true);
        $this->assertSame([$this->cmids[0], 'Quiz & review'], $lists['completion'][0]);

        $this->assertStringContainsString('data-name="época &amp; ética"', $html);
        $this->assertStringContainsString('>Época &amp; Ética</h5>', $html);
    }

    /**
     * A user who can only view the report gets the restrictions as text and disabled checkboxes,
     * without a save button or the lists that only editing uses: saving would be refused.
     */
    public function test_view_only_form_has_no_fields(): void {
        $prefix = 'mod_' . $this->cmids[2] . '_0_completion';

        $editable = $this->build_form()->render();
        $this->assertStringContainsString('name="' . $prefix . '"', $editable);
        $this->assertStringContainsString('id="id_submitbutton"', $editable);

        $viewonly = $this->build_form(false)->render();
        $this->assertStringNotContainsString('<select', $viewonly);
        $this->assertStringNotContainsString('<input type="text"', $viewonly);
        $this->assertSame(
            substr_count($viewonly, 'type="checkbox"'),
            preg_match_all('/type="checkbox"[^>]*\sdisabled\s/', $viewonly)
        );
        $this->assertStringNotContainsString('id="id_submitbutton"', $viewonly);
        $this->assertStringNotContainsString(conditions_form::LISTS_ELEMENT_ID, $viewonly);
        $this->assertSame(1, preg_match('/id="fgroup_id_grp_' . $prefix . '".*?<\/fieldset>/s', $viewonly, $row));
        $this->assertStringContainsString('First', $row[0]);
        $this->assertDoesNotMatchRegularExpression('/(>|&nbsp;)\s*0\s*</', $row[0]);
        $this->assertStringNotContainsString(get_string('removecondition', 'report_unlocker'), $viewonly);
    }

    /**
     * A completion select does not offer the activity it belongs to, and tells
     * report_unlocker/option_lists to leave it out of the full list as well.
     */
    public function test_activity_is_not_offered_as_its_own_condition(): void {
        $name = 'mod_' . $this->cmids[2] . '_0_completion';
        conditions_form::mock_submit(['id' => $this->course->id]);

        $html = $this->build_form()->render();

        $this->assertSame([$this->cmids[0], $this->cmids[1]], array_keys($this->get_options($html, $name)));
        $this->assertSame(1, preg_match('/<select[^>]*name="' . $name . '"[^>]*>/', $html, $m));
        $this->assertStringContainsString('data-unlocker-exclude="' . $this->cmids[2] . '"', $m[0]);
    }

    /**
     * A stored condition on the activity's own completion keeps its option, so the teacher sees
     * it, and the form refuses to save it unless the condition is removed.
     */
    public function test_own_completion_is_refused(): void {
        global $DB;
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [['type' => 'completion', 'cm' => $this->cmids[2], 'e' => 1]],
            'showc' => [true],
        ]), ['id' => $this->cmids[2]]);
        rebuild_course_cache($this->course->id, true);
        $name = 'mod_' . $this->cmids[2] . '_0_completion';

        $options = $this->get_options($this->build_form()->render(), $name);
        $this->assertSame([get_string('completionself', 'report_unlocker'), true], $options[$this->cmids[2]]);

        $submitted = ['id' => $this->course->id, $name => $this->cmids[2], $name . '_e' => 1];
        conditions_form::mock_submit($submitted);
        $form = $this->build_form();
        $this->assertNull($form->get_data());
        $this->assertSame(
            ['grp_' . $name => get_string('error_completionself', 'report_unlocker')],
            $form->validation($submitted, [])
        );

        $removed = $submitted + ['mod_' . $this->cmids[2] . '_0_remove' => 1];
        $this->assertSame([], $form->validation($removed, []));
    }

    /**
     * Creates an assignment restricted by a grade condition on the course total, or on its own
     * grade item.
     *
     * @param bool $onitself Whether the condition uses the assignment's own grade item.
     * @return array The assignment's course module id, its own grade item id and the course total's id.
     */
    private function create_graded_activity(bool $onitself = false): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'name' => 'Essay']);
        $own    = \grade_item::fetch([
            'courseid' => $this->course->id, 'itemmodule' => 'assign', 'iteminstance' => $assign->id,
        ]);
        $total  = \grade_item::fetch_course_item($this->course->id);
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [['type' => 'grade', 'id' => (int) ($onitself ? $own->id : $total->id), 'min' => 50]],
            'showc' => [true],
        ]), ['id' => $assign->cmid]);
        rebuild_course_cache($this->course->id, true);
        return [(int) $assign->cmid, (int) $own->id, (int) $total->id];
    }

    /**
     * A grade select offers the course total but not the activity's own grade item, and tells
     * report_unlocker/option_lists to leave that item out of the full list as well.
     */
    public function test_activity_grade_is_not_offered_as_its_own_condition(): void {
        [$cmid, $ownid, $totalid] = $this->create_graded_activity();
        $name = 'mod_' . $cmid . '_0_grade';
        conditions_form::mock_submit(['id' => $this->course->id]);

        $html    = $this->build_form()->render();
        $options = $this->get_options($html, $name);

        $this->assertSame([get_string('coursetotal', 'grades'), true], $options[$totalid]);
        $this->assertArrayNotHasKey($ownid, $options);
        $this->assertSame(1, preg_match('/<select[^>]*name="' . $name . '"[^>]*>/', $html, $m));
        $this->assertStringContainsString('data-unlocker-exclude="' . $ownid . '"', $m[0]);
    }

    /**
     * A stored grade condition on the activity's own grade item keeps its option, named after the
     * item, and the form refuses to save it unless the condition is removed.
     */
    public function test_own_grade_is_refused(): void {
        [$cmid, $ownid] = $this->create_graded_activity(true);
        $name = 'mod_' . $cmid . '_0_grade';

        $options = $this->get_options($this->build_form()->render(), $name);
        $this->assertSame([get_string('gradeitemself', 'report_unlocker', 'Essay'), true], $options[$ownid]);

        $submitted = ['id' => $this->course->id, $name => $ownid, $name . '_min' => '', $name . '_max' => ''];
        conditions_form::mock_submit($submitted);
        $form = $this->build_form();
        $this->assertNull($form->get_data());
        $this->assertSame(
            ['grp_' . $name => get_string('error_gradeself', 'report_unlocker')],
            $form->validation($submitted, [])
        );

        $removed = $submitted + ['mod_' . $cmid . '_0_remove' => 1];
        $this->assertSame([], $form->validation($removed, []));
    }

    /**
     * Data provider for test_profile_value_validation.
     *
     * @return array
     */
    public static function profile_value_provider(): array {
        return [
            'contains, empty'           => ['mod', 'contains', '', 0, true],
            'contains, only spaces'     => ['mod', 'contains', '   ', 0, true],
            'ends with, empty'          => ['mod', 'endswith', '', 0, true],
            'section, equal to, empty'  => ['sec', 'isequalto', '', 0, true],
            'contains, value'           => ['mod', 'contains', 'Sales', 0, false],
            'is empty, no value'        => ['mod', 'isempty', null, 0, false],
            'is not empty, no value'    => ['mod', 'isnotempty', null, 0, false],
            'contains, empty, removed'  => ['mod', 'contains', '', 1, false],
        ];
    }

    /**
     * A profile operator that compares a value needs one, as in the core profile condition form:
     * with an empty value, "contains" lets every student in.
     *
     * @dataProvider profile_value_provider
     * @param string $kind Entry kind, "mod" or "sec".
     * @param string $op Submitted operator.
     * @param string|null $value Submitted value, or null when the browser does not send it (the
     *                           field is disabled while the operator compares no value).
     * @param int $removed Whether the condition's remove box is ticked.
     * @param bool $refused Whether the form must refuse the value.
     */
    public function test_profile_value_validation(string $kind, string $op, ?string $value, int $removed, bool $refused): void {
        $prefix = $kind . '_' . $this->cmids[1] . '_0';
        $data = [
            'id' => $this->course->id,
            $prefix . '_profile_field' => 'sf:department',
            $prefix . '_profile_op' => $op,
            $prefix . '_remove' => $removed,
        ];
        if ($value !== null) {
            $data[$prefix . '_profile_val'] = $value;
        }

        $errors = $this->build_form()->validation($data, []);

        $expected = $refused ? ['grp_' . $prefix . '_profile_val' => get_string('error_setvalue', 'availability_profile')] : [];
        $this->assertSame($expected, $errors);
    }

    /**
     * A save tells which entries changed after the page was built: their submitted values and
     * indices belong to restrictions that no longer exist. An entry the page did not show (no
     * fingerprint submitted) takes the current fingerprint and is not reported.
     */
    public function test_changes_since_the_page_was_built_are_detected(): void {
        global $DB;
        $date = ['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 1000000]], 'showc' => [true]];
        $DB->set_field('course_modules', 'availability', json_encode($date), ['id' => $this->cmids[1]]);
        rebuild_course_cache($this->course->id, true);

        $html = $this->build_form()->render();
        $fingerprints = [];
        foreach ([1, 2] as $position) {
            $name = 'fingerprint_mod_' . $this->cmids[$position];
            $this->assertSame(1, preg_match('/name="' . $name . '" type="hidden" value="([0-9a-f]+)"/', $html, $m));
            $fingerprints[$name] = $m[1];
        }

        // Another tab moves the third activity's opening date.
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [
                ['type' => 'completion', 'cm' => $this->cmids[0], 'e' => 1],
                ['type' => 'date', 'd' => '>=', 't' => make_timestamp(2031, 3, 25, 10, 30)],
            ],
            'showc' => [true, true],
        ]), ['id' => $this->cmids[2]]);
        rebuild_course_cache($this->course->id, true);

        $entries = [];
        foreach (conditions::get_module_conditions($this->course->id) as $entry) {
            $entries[$entry['id']] = $entry;
        }
        foreach ([$fingerprints, []] as $submitted) {
            conditions_form::mock_submit(['id' => $this->course->id] + $submitted);
            $data = $this->build_form()->get_data();
            $this->assertNotNull($data);
            $changed = [];
            foreach ([1, 2] as $position) {
                $cmid = $this->cmids[$position];
                $changed[$position] = conditions_form::changed_since_built($data, $entries[$cmid], 'mod_' . $cmid);
            }
            $this->assertSame([1 => false, 2 => !empty($submitted)], $changed);
        }
    }

    /**
     * An activity the user's role may not edit is shown frozen, with a note and nothing to remove,
     * and sends no values even when they are forged; the other activities stay editable.
     */
    public function test_activity_the_role_cannot_edit_is_frozen(): void {
        global $DB;
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => make_timestamp(2031, 1, 1)]], 'showc' => [true],
        ]), ['id' => $this->cmids[1]]);
        rebuild_course_cache($this->course->id, true);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability(
            'moodle/course:manageactivities',
            CAP_PROHIBIT,
            $roleid,
            \context_module::instance($this->cmids[2])
        );
        $this->setUser($teacher);
        $open   = 'mod_' . $this->cmids[1] . '_0';
        $locked = 'mod_' . $this->cmids[2] . '_0';

        $html = $this->build_form()->render();
        $this->assertSame(1, substr_count($html, get_string('entrylocked', 'report_unlocker')));
        $this->assertStringContainsString('name="' . $open . '[day]"', $html);
        $this->assertStringContainsString('name="' . $open . '_remove"', $html);
        $this->assertStringNotContainsString('name="' . $locked . '_completion"', $html);
        $this->assertStringNotContainsString('name="' . $locked . '_remove"', $html);
        $this->assertStringContainsString('id="id_submitbutton"', $html);

        conditions_form::mock_submit([
            'id' => $this->course->id,
            $locked . '_completion' => $this->cmids[1],
            $locked . '_remove' => 1,
            'mod_' . $this->cmids[2] . '_op' => '|',
            $open . '_remove' => 1,
        ]);
        $data = $this->build_form()->get_data();
        $this->assertNotNull($data);
        $this->assertFalse(property_exists($data, $locked . '_completion'));
        $this->assertFalse(property_exists($data, $locked . '_remove'));
        $this->assertFalse(property_exists($data, 'mod_' . $this->cmids[2] . '_op'));
        $this->assertSame(1, (int) $data->{$open . '_remove'});
    }
}
