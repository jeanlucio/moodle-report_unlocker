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
    /** @var array Items of the course the validator is built for. */
    private const LISTS = [
        'groups'           => [12 => 'Group A'],
        'groupings'        => [2 => 'Grouping A'],
        'gradeitems'       => [7 => 'Quiz'],
        'completioncms'    => [4 => 'Page', 9 => 'Forum'],
        'playerhuditems'   => [3 => 'Sword'],
        'playerhudclasses' => [5 => 'Mage'],
    ];

    /**
     * Data provider for test_clean().
     *
     * @return array Data sets of [type, stored data, proposed updates, expected updates, restricted cmid].
     */
    public static function clean_provider(): array {
        $item = ['subtype' => 'item', 'itemid' => 3, 'itemqty' => 1, 'itemop' => '>='];
        return [
            'date direction as a word' => ['date', [], ['d' => 'until'], ['d' => '<']],
            'date direction as stored' => ['date', [], ['d' => '>='], ['d' => '>=']],
            'date direction unknown' => ['date', [], ['d' => 'before'], []],
            'date timestamp' => ['date', [], ['t' => 1700000000], ['t' => 1700000000]],
            'date timestamp as text' => ['date', [], ['t' => '1700000000'], ['t' => 1700000000]],
            'date timestamp not a number' => ['date', [], ['t' => 'tomorrow'], []],
            'type cannot be removed' => ['date', [], ['type' => null, 't' => 5], ['t' => 5]],
            'group id' => ['group', [], ['id' => '12'], ['id' => 12]],
            'group id zero' => ['group', [], ['id' => 0], []],
            'group of another course' => ['group', ['id' => 12], ['id' => 13], []],
            'grouping id fractional' => ['grouping', [], ['id' => 2.5], []],
            'grouping of another course' => ['grouping', [], ['id' => 6], []],
            'grade min and max' => ['grade', [], ['min' => '50', 'max' => 80.5], ['min' => 50.0, 'max' => 80.5]],
            'grade bound removed' => ['grade', ['min' => 60.0, 'max' => 80.0], ['max' => null], ['max' => null]],
            'grade bound not a number' => ['grade', [], ['min' => 'half'], []],
            'grade bound above 100' => ['grade', [], ['min' => 150], []],
            'grade bound below 0' => ['grade', [], ['max' => -5], []],
            'grade range backward' => ['grade', [], ['min' => 90, 'max' => 10], []],
            'grade min not below the stored max' => ['grade', ['max' => 50.0], ['min' => 50], []],
            'grade min below the stored max' => ['grade', ['max' => 50.0], ['min' => 30], ['min' => 30.0]],
            'grade item of another course' => ['grade', ['id' => 7], ['id' => 8, 'min' => 40], ['min' => 40.0]],
            'completion status' => ['completion', [], ['cm' => 4, 'e' => 0], ['cm' => 4, 'e' => 0]],
            'completion status out of range' => ['completion', [], ['e' => 7], []],
            'completion of an activity without tracking' => ['completion', [], ['cm' => 5], []],
            'completion of the restricted activity itself' => ['completion', ['cm' => 4], ['cm' => 9], [], 9],
            'profile operator' => ['profile', ['op' => 'isequalto'], ['op' => 'contains'], ['op' => 'contains']],
            'profile operator unknown' => ['profile', ['op' => 'isequalto'], ['op' => 'like'], []],
            'profile operator that needs no value' => ['profile', ['op' => 'contains'], ['op' => 'isempty'], []],
            'profile operator that needs a value' => ['profile', ['op' => 'isempty'], ['op' => 'contains'], []],
            'profile operator between empty checks' => ['profile', ['op' => 'isempty'], ['op' => 'isnotempty'],
                ['op' => 'isnotempty']],
            'profile value never changes' => ['profile', ['op' => 'contains'], ['v' => '[hidden]', 'op' => 'isequalto'],
                ['op' => 'isequalto']],
            'profile field never changes' => ['profile', ['op' => 'contains'], ['sf' => 'email', 'cf' => null], []],
            'playerhud item' => [
                'playerhud', $item,
                ['itemid' => 3, 'itemqty' => '2', 'itemop' => '>'],
                ['itemid' => 3, 'itemqty' => 2, 'itemop' => '>'],
            ],
            'playerhud item of another block' => ['playerhud', $item, ['itemid' => 4, 'itemqty' => 2], ['itemqty' => 2]],
            'playerhud field of another subtype' => ['playerhud', $item, ['classid' => 5, 'levelval' => 2], []],
            'playerhud class' => ['playerhud', ['subtype' => 'class', 'classid' => 1], ['classid' => 5], ['classid' => 5]],
            'playerhud names from the context are not stored names' => ['playerhud', $item, ['item_qty' => 2], []],
            'field of another type' => ['group', [], ['min' => 10], []],
            'nested group' => ['nested', [], ['op' => '|'], []],
            'condition from another plugin' => ['other', [], ['id' => 1], []],
            'boolean is not a number' => ['group', [], ['id' => true], []],
        ];
    }

    /**
     * Only valid updates are kept: the condition type's own fields, with values of the stored
     * types, ids of the course's items, and results core can still read.
     *
     * @dataProvider clean_provider
     * @param string $type Condition type.
     * @param array $data Stored condition data.
     * @param array $updates Proposed updates.
     * @param array $expected Expected clean updates.
     * @param int $cmid The restricted course module, or 0 for a section.
     */
    public function test_clean(string $type, array $data, array $updates, array $expected, int $cmid = 0): void {
        $validator = new ai_updates(self::LISTS);
        $cond = ['index' => 0, 'type' => $type, 'data' => ['type' => $type] + $data];

        $this->assertSame($expected, $validator->clean($cond, $updates, $cmid));
    }

    /**
     * The validator for a course knows that course's items by name, and no other course's.
     */
    public function test_for_course_knows_only_the_course_items(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other  = $this->getDataGenerator()->create_course();
        $group  = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Class B']);
        $foreign = $this->getDataGenerator()->create_group(['courseid' => $other->id, 'name' => 'Elsewhere']);

        $validator = ai_updates::for_course($course->id);

        $this->assertSame('Class B', $validator->get_name('group', 'id', (int) $group->id));
        $this->assertNull($validator->get_name('group', 'id', (int) $foreign->id));
        $this->assertNull($validator->get_name('date', 't', (int) $group->id));
        $cond = ['index' => 0, 'type' => 'group', 'data' => ['type' => 'group', 'id' => (int) $group->id]];
        $this->assertSame([], $validator->clean($cond, ['id' => (int) $foreign->id]));
    }

    /**
     * A grade condition on an activity cannot be moved to one of that activity's own grade items;
     * the same item is accepted for another activity and for a section.
     */
    public function test_grade_item_of_the_restricted_activity_is_dropped(): void {
        $lists     = ['gradeitems' => [7 => 'Quiz', 8 => 'Workshop (assessment)']] + self::LISTS;
        $validator = new ai_updates($lists, [9 => [6, 8]]);
        $cond      = ['index' => 0, 'type' => 'grade', 'data' => ['type' => 'grade', 'id' => 7]];

        $this->assertSame(['min' => 50.0], $validator->clean($cond, ['id' => 8, 'min' => 50], 9));
        $this->assertSame(['id' => 8], $validator->clean($cond, ['id' => 8], 4));
        $this->assertSame(['id' => 8], $validator->clean($cond, ['id' => 8]));
    }

    /**
     * The validator for a course knows the grade items of each of its activities, the course
     * total among the items a condition may use.
     */
    public function test_for_course_knows_each_activity_grade_items(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $own    = \grade_item::fetch(['courseid' => $course->id, 'itemmodule' => 'assign', 'iteminstance' => $assign->id]);
        $total  = \grade_item::fetch_course_item($course->id);

        $validator = ai_updates::for_course($course->id);
        $cond = ['index' => 0, 'type' => 'grade', 'data' => ['type' => 'grade', 'id' => (int) $total->id]];

        $this->assertSame([], $validator->clean($cond, ['id' => (int) $own->id], (int) $assign->cmid));
        $this->assertSame(['id' => (int) $total->id], $validator->clean($cond, ['id' => (int) $total->id], (int) $assign->cmid));
    }
}
