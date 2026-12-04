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
 * Keeps only the fields each condition type allows the AI to change, with values of the right type.
 *
 * Used both for the preview and by the web service that applies the changes, so the teacher
 * confirms exactly what is written.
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

    /** @var array Words the AI may use for a date's direction, mapped to the stored value. */
    private const DATE_DIRECTIONS = ['from' => '>=', 'until' => '<'];

    /**
     * Returns the updates that are valid for a condition of the given type.
     *
     * Unknown fields, fields of another type and values of the wrong type are dropped. Types
     * that cannot be edited here (nested groups, conditions from other plugins) get no updates.
     *
     * @param string $type The condition type, as returned by conditions::parse_all().
     * @param array $updates Field => value pairs proposed for the condition.
     * @return array The valid field => value pairs, converted to the stored types.
     */
    public static function clean(string $type, array $updates): array {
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
}
