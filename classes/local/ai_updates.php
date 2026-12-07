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
 * Validation of the condition field updates proposed by the AI assistant.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\local;

/**
 * Keeps only the field updates the AI may make to a condition, and only when the result is valid.
 *
 * Used both for the preview and by the web service that applies the changes, so the teacher
 * confirms exactly what is written. The AI's reply is untrusted: each update must have the
 * condition type's own fields and value types, refer to an item of the course, and leave a
 * condition core can still read.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_updates {
    /** @var array Integer fields per condition type, mapped to their [minimum, maximum] (null = no maximum). */
    private const INT_FIELDS = [
        'date'       => ['t' => [1, null]],
        'group'      => ['id' => [1, null]],
        'grouping'   => ['id' => [1, null]],
        'grade'      => ['id' => [1, null]],
        'completion' => ['cm' => [1, null], 'e' => [0, 3]],
        'playerhud'  => [
            'levelval' => [1, null],
            'itemid'   => [1, null],
            'itemqty'  => [1, null],
            'classid'  => [1, null],
        ],
    ];

    /** @var array Number fields per condition type that may also be null (null removes the field). */
    private const NUMBER_OR_NULL_FIELDS = [
        'grade' => ['min', 'max'],
    ];

    /**
     * @var array Fields per condition type that take one value from a fixed list.
     *
     * A profile condition's "v" is absent on purpose: the AI only ever sees a placeholder for it
     * (assistant::HIDDEN_VALUE), so a value it proposes is never the teacher's.
     */
    private const CHOICE_FIELDS = [
        'date'      => ['d' => ['>=', '<']],
        'profile'   => [
            'op' => ['contains', 'doesnotcontain', 'isequalto', 'startswith', 'endswith', 'isempty', 'isnotempty'],
        ],
        'playerhud' => ['itemop' => ['>=', '>', '<', '=']],
    ];

    /** @var array Fields per condition type that hold the id of a course item, mapped to the list they must be in. */
    private const ID_FIELDS = [
        'group'      => ['id' => 'groups'],
        'grouping'   => ['id' => 'groupings'],
        'grade'      => ['id' => 'gradeitems'],
        'completion' => ['cm' => 'completioncms'],
        'playerhud'  => ['itemid' => 'playerhuditems', 'classid' => 'playerhudclasses'],
    ];

    /** @var array The fields each PlayerHUD subtype has; the others are meaningless for it. */
    private const PLAYERHUD_FIELDS = [
        'level' => ['levelval'],
        'item'  => ['itemid', 'itemqty', 'itemop'],
        'class' => ['classid'],
    ];

    /** @var string[] Profile operators that compare no value: core refuses a value with them, and requires one with the others. */
    private const EMPTY_OPS = ['isempty', 'isnotempty'];

    /** @var array Words the AI may use for a date's direction, mapped to the stored value. */
    private const DATE_DIRECTIONS = ['from' => '>=', 'until' => '<'];

    /** @var array Lists of id => name, keyed by groups, groupings, gradeitems, completioncms, playerhuditems, playerhudclasses. */
    private array $lists;

    /** @var array The grade items of each activity, course module id => grade item ids (conditions::get_own_grade_items()). */
    private array $owngradeitems;

    /**
     * Creates the validator for the items of one course.
     *
     * @param array $lists Lists of id => name, keyed by groups, groupings, gradeitems, completioncms,
     *     playerhuditems and playerhudclasses; a missing list counts as empty.
     * @param array $owngradeitems The grade items of each activity, course module id => grade item ids.
     */
    public function __construct(array $lists, array $owngradeitems = []) {
        $this->lists = $lists + array_fill_keys(
            ['groups', 'groupings', 'gradeitems', 'completioncms', 'playerhuditems', 'playerhudclasses'],
            []
        );
        $this->owngradeitems = $owngradeitems;
    }

    /**
     * Creates the validator for the items of the given course.
     *
     * @param int $courseid Course ID.
     * @return self
     */
    public static function for_course(int $courseid): self {
        $playerhud = conditions::get_playerhud_data($courseid);
        return new self([
            'groups'           => conditions::get_groups($courseid),
            'groupings'        => conditions::get_groupings($courseid),
            'gradeitems'       => conditions::get_grade_items($courseid),
            'completioncms'    => conditions::get_cms_with_completion($courseid),
            'playerhuditems'   => $playerhud['items'],
            'playerhudclasses' => $playerhud['classes'],
        ], conditions::get_own_grade_items($courseid));
    }

    /**
     * Returns the updates that are valid for the given condition.
     *
     * Unknown fields, fields of another type and values of the wrong type are dropped, and so are
     * updates that would leave the condition broken: an id that is not an item of the course, an
     * activity that depends on its own completion or on a grade in itself, a profile operator that
     * would need the hidden value (or forbid the stored one), and a grade range outside 0-100 or with
     * the minimum not below the maximum. Types that cannot be edited here (nested groups, conditions from other
     * plugins) get no updates.
     *
     * @param array $cond The stored condition, as returned by conditions::parse_all() (keys type and data).
     * @param array $updates Field => value pairs proposed for the condition.
     * @param int $cmid The course module the condition restricts, or 0 for a section.
     * @return array The valid field => value pairs, converted to the stored types.
     */
    public function clean(array $cond, array $updates, int $cmid = 0): array {
        $type  = (string) $cond['type'];
        $data  = $cond['data'] ?? [];
        $clean = self::clean_values($type, $updates);

        foreach (self::ID_FIELDS[$type] ?? [] as $field => $list) {
            if (isset($clean[$field]) && !isset($this->lists[$list][$clean[$field]])) {
                unset($clean[$field]);
            }
        }

        if ($type === 'completion' && $cmid > 0 && ($clean['cm'] ?? 0) === $cmid) {
            unset($clean['cm']);
        }

        if ($type === 'grade' && isset($clean['id']) && in_array($clean['id'], $this->owngradeitems[$cmid] ?? [], true)) {
            unset($clean['id']);
        }

        if ($type === 'playerhud') {
            $allowed = self::PLAYERHUD_FIELDS[$data['subtype'] ?? ''] ?? [];
            $clean   = array_intersect_key($clean, array_flip($allowed));
        }

        if ($type === 'profile' && isset($clean['op'])) {
            $wasempty = in_array($data['op'] ?? '', self::EMPTY_OPS, true);
            if (in_array($clean['op'], self::EMPTY_OPS, true) !== $wasempty) {
                unset($clean['op']);
            }
        }

        if ($type === 'grade') {
            $clean = self::clean_grade_range($clean, $data);
        }

        return $clean;
    }

    /**
     * Returns the name of the course item an id field refers to.
     *
     * @param string $type Condition type.
     * @param string $field Field name.
     * @param int $id The id.
     * @return string|null The name, or null if the field holds no item id or the item is not in the course.
     */
    public function get_name(string $type, string $field, int $id): ?string {
        $list = self::ID_FIELDS[$type][$field] ?? null;
        return $list === null ? null : ($this->lists[$list][$id] ?? null);
    }

    /**
     * Keeps the fields a condition type allows, with values converted to the stored types.
     *
     * @param string $type Condition type.
     * @param array $updates Field => value pairs.
     * @return array The kept field => value pairs.
     */
    private static function clean_values(string $type, array $updates): array {
        $clean = [];

        foreach ($updates as $field => $value) {
            $field = (string) $field;

            if (isset(self::INT_FIELDS[$type][$field])) {
                [$min, $max] = self::INT_FIELDS[$type][$field];
                if (!is_numeric($value) || (float) $value !== (float) (int) $value) {
                    continue;
                }
                $value = (int) $value;
                if ($value < $min || ($max !== null && $value > $max)) {
                    continue;
                }
                $clean[$field] = $value;
            } else if (in_array($field, self::NUMBER_OR_NULL_FIELDS[$type] ?? [], true)) {
                if ($value === null) {
                    $clean[$field] = null;
                } else if (is_numeric($value)) {
                    $clean[$field] = (float) $value;
                }
            } else if (isset(self::CHOICE_FIELDS[$type][$field]) && is_string($value)) {
                if ($type === 'date' && $field === 'd') {
                    $value = self::DATE_DIRECTIONS[$value] ?? $value;
                }
                if (in_array($value, self::CHOICE_FIELDS[$type][$field], true)) {
                    $clean[$field] = $value;
                }
            }
        }

        return $clean;
    }

    /**
     * Drops grade bounds outside 0-100, and both bounds when the resulting minimum is not below the maximum.
     *
     * These are the ranges the core grade condition form accepts.
     *
     * @param array $clean Clean updates of a grade condition.
     * @param array $data The stored condition data.
     * @return array The updates without invalid bounds.
     */
    private static function clean_grade_range(array $clean, array $data): array {
        foreach (['min', 'max'] as $bound) {
            if (isset($clean[$bound]) && ($clean[$bound] < 0 || $clean[$bound] > 100)) {
                unset($clean[$bound]);
            }
        }

        $min = array_key_exists('min', $clean) ? $clean['min'] : ($data['min'] ?? null);
        $max = array_key_exists('max', $clean) ? $clean['max'] : ($data['max'] ?? null);
        if ($min !== null && $max !== null && (float) $min >= (float) $max) {
            unset($clean['min'], $clean['max']);
        }

        return $clean;
    }
}
