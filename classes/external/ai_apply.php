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
 * External function: applies confirmed AI-proposed condition changes to the course.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use report_unlocker\ai\assistant;
use report_unlocker\local\ai_updates;
use report_unlocker\local\condition_writer;
use report_unlocker\local\conditions;

/**
 * Applies a set of AI-proposed condition changes to course modules and sections.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_apply extends external_api {
    /**
     * Returns parameter definitions.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid'    => new external_value(PARAM_INT, 'Course ID'),
            'changesjson' => new external_value(PARAM_RAW, 'Changes encoded as JSON'),
        ]);
    }

    /**
     * Applies the confirmed changes to course restrictions.
     *
     * @param int $courseid Course ID.
     * @param string $changesjson JSON-encoded array of change instructions.
     * @return array
     */
    public static function execute(int $courseid, string $changesjson): array {
        [
            'courseid'    => $courseid,
            'changesjson' => $changesjson,
        ] = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'changesjson' => $changesjson]
        );

        $context = \context_course::instance($courseid);
        self::validate_context($context);
        require_capability('report/unlocker:editconditions', $context);

        $changes = json_decode($changesjson, true);
        if (!is_array($changes)) {
            throw new \moodle_exception('ai_invalid_changes', 'report_unlocker');
        }

        $validtargets = ['module', 'section'];
        $validactions = ['delete', 'update'];

        // Every change to one activity or section goes into a single entry: condition indices
        // refer to the stored JSON, and each entry is applied to it, so two entries for the
        // same target would overwrite each other.
        $grouped = ['module' => [], 'section' => []];
        // The fingerprint of each condition as the preview showed it, by target, id and index.
        $fingerprints = ['module' => [], 'section' => []];

        foreach ($changes as $change) {
            if (!is_array($change)) {
                continue;
            }
            $target = $change['target'] ?? '';
            $id     = assistant::to_int($change['id'] ?? 0);
            $index  = assistant::to_int($change['condition_index'] ?? 0);
            $action = $change['action'] ?? '';

            if (
                $index === null
                || !in_array($target, $validtargets, true)
                || $id <= 0
                || !in_array($action, $validactions, true)
            ) {
                continue;
            }

            $fingerprint = $change['fingerprint'] ?? '';
            $fingerprints[$target][$id][$index] = is_string($fingerprint) ? $fingerprint : '';
            $grouped[$target][$id] ??= ['removals' => [], 'updates' => []];
            if ($action === 'delete') {
                $grouped[$target][$id]['removals'][] = $index;
            } else {
                $grouped[$target][$id]['updates'][$index] = array_merge(
                    $grouped[$target][$id]['updates'][$index] ?? [],
                    (array) ($change['updates'] ?? [])
                );
            }
        }

        $moduleconds  = self::get_conditions('course_modules', $courseid, array_keys($grouped['module']));
        $sectionconds = self::get_conditions('course_sections', $courseid, array_keys($grouped['section']));
        $validator    = ai_updates::for_course($courseid);

        // A change applies to the condition the teacher saw. If the restrictions changed since the
        // preview (another tab, the report form, a second click), an index may now point to another
        // condition, and deleting it would remove a restriction nobody confirmed: apply nothing.
        foreach ($fingerprints as $target => $entries) {
            $conds = $target === 'module' ? $moduleconds : $sectionconds;
            foreach ($entries as $id => $byindex) {
                if (!isset($conds[$id])) {
                    continue;
                }
                foreach ($byindex as $index => $fingerprint) {
                    $current = isset($conds[$id][$index]) ? conditions::fingerprint($conds[$id][$index]) : '';
                    if ($current === '' || !hash_equals($current, $fingerprint)) {
                        throw new \moodle_exception('ai_changes_outdated', 'report_unlocker');
                    }
                }
            }
        }

        // Core asks for the right to edit the activity, or the course's sections, before restrictions
        // can be changed: a change the user may not make applies nothing, like an outdated one.
        $modinfo = get_fast_modinfo($courseid);
        foreach (array_keys($moduleconds) as $cmid) {
            require_capability('moodle/course:manageactivities', $modinfo->get_cm($cmid)->context);
        }
        if (!empty($sectionconds)) {
            require_capability('moodle/course:update', $context);
        }

        $moduleupdates = [];
        foreach ($grouped['module'] as $cmid => $entry) {
            if (!isset($moduleconds[$cmid])) {
                continue;
            }
            $moduleupdates[] = [
                'cmid'         => $cmid,
                'updates'      => self::clean_updates($validator, $entry['updates'], $moduleconds[$cmid], $cmid),
                'removals'     => $entry['removals'],
                'op'           => null,
                'showcupdates' => [],
                'show'         => null,
            ];
        }

        $sectionupdates = [];
        foreach ($grouped['section'] as $sectionid => $entry) {
            if (!isset($sectionconds[$sectionid])) {
                continue;
            }
            $sectionupdates[] = [
                'sectionid'    => $sectionid,
                'updates'      => self::clean_updates($validator, $entry['updates'], $sectionconds[$sectionid]),
                'removals'     => $entry['removals'],
                'op'           => null,
                'showcupdates' => [],
                'show'         => null,
            ];
        }

        condition_writer::save_module($courseid, $moduleupdates);
        condition_writer::save_section($courseid, $sectionupdates);

        return ['applied' => true];
    }

    /**
     * Returns every top-level condition of the given modules or sections of a course.
     *
     * Records from another course, and activities being deleted, are left out, so their changes are dropped.
     *
     * @param string $table Either 'course_modules' or 'course_sections'.
     * @param int $courseid Course ID.
     * @param int[] $ids Module or section IDs.
     * @return array Map of id => [condition index => condition from conditions::parse_all()].
     */
    private static function get_conditions(string $table, int $courseid, array $ids): array {
        global $DB;

        if (!in_array($table, ['course_modules', 'course_sections'], true)) {
            throw new \coding_exception('Unexpected table: ' . $table);
        }
        if (empty($ids)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'id');
        $params['course'] = $courseid;
        $select = "course = :course AND id $insql";
        $fields = 'id, availability';
        if ($table === 'course_modules') {
            // An activity being deleted is no longer one the report lists or changes.
            $select .= ' AND deletioninprogress = 0';
            $records = $DB->get_records_select('course_modules', $select, $params, '', $fields);
        } else {
            $records = $DB->get_records_select('course_sections', $select, $params, '', $fields);
        }

        $conds = [];
        foreach ($records as $record) {
            $conds[(int) $record->id] = [];
            foreach (conditions::parse_all($record->availability) as $cond) {
                $conds[(int) $record->id][$cond['index']] = $cond;
            }
        }
        return $conds;
    }

    /**
     * Keeps, for each condition, only the valid updates (see ai_updates::clean()).
     *
     * @param ai_updates $validator Validator for the course.
     * @param array $updates Map of condition index => [field => value].
     * @param array $conds Map of condition index => stored condition.
     * @param int $cmid The course module the conditions restrict, or 0 for a section.
     * @return array Map of condition index => [field => value], without empty entries.
     */
    private static function clean_updates(ai_updates $validator, array $updates, array $conds, int $cmid = 0): array {
        $clean = [];
        foreach ($updates as $index => $fields) {
            if (!isset($conds[$index])) {
                continue;
            }
            $fields = $validator->clean($conds[$index], $fields, $cmid);
            if (!empty($fields)) {
                $clean[$index] = $fields;
            }
        }
        return $clean;
    }

    /**
     * Returns the external function return value definition.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'applied' => new external_value(PARAM_BOOL, 'Whether changes were applied successfully'),
        ]);
    }
}
