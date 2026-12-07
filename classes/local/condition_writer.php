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
 * Applies and persists changes to course availability conditions.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\local;

/**
 * Writes batched availability condition changes back to modules and sections.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class condition_writer {
    /**
     * Applies field updates and removals to a raw availability JSON string.
     *
     * Returns the new JSON (or null if all conditions were removed) and a boolean
     * indicating whether anything actually changed. When the content is unchanged, the
     * original text is returned as it was stored.
     *
     * @param string|null $rawjson Original JSON.
     * @param array $updates Map of conditionindex => [field => value|null] (null = unset field).
     * @param array $removals List of condition indices to remove.
     * @param string|null $opchange New operator value ('&', '|', '!&', '!|') or null to keep existing.
     * @param array $showcupdates Map of conditionindex => bool for showc overrides.
     * @param bool|null $showchange New global show value (only for op '|' or '!&'), null to keep existing.
     * @return array [string|null $newjson, bool $changed].
     */
    public static function apply_changes(
        ?string $rawjson,
        array $updates,
        array $removals,
        ?string $opchange = null,
        array $showcupdates = [],
        ?bool $showchange = null
    ): array {
        if (empty($rawjson)) {
            return [null, false];
        }

        if (
            empty($updates) && empty($removals) &&
            $opchange === null && empty($showcupdates) && $showchange === null
        ) {
            return [$rawjson, false];
        }

        $availability = json_decode($rawjson, true);
        if (!is_array($availability) || !isset($availability['c'])) {
            return [$rawjson, false];
        }
        $original = $availability;

        $newc     = [];
        $newshowc = [];
        foreach ($availability['c'] as $index => $cond) {
            if (in_array($index, $removals, true)) {
                continue;
            }
            if (isset($updates[$index])) {
                foreach ($updates[$index] as $field => $value) {
                    if ($value === null) {
                        unset($cond[$field]);
                    } else {
                        $cond[$field] = $value;
                    }
                }
            }
            $newc[]     = $cond;
            $newshowc[] = isset($showcupdates[$index])
                ? (bool) $showcupdates[$index]
                : ($availability['showc'][$index] ?? true);
        }

        if (empty($newc)) {
            return [null, true];
        }

        $finalop        = $opchange ?? ($availability['op'] ?? '&');
        $usesglobalshow = in_array($finalop, ['|', '!&'], true);

        if ($opchange !== null) {
            $availability['op'] = $opchange;
        }
        $availability['c'] = $newc;

        if ($usesglobalshow) {
            $availability['show'] = $showchange !== null ? $showchange : ($availability['show'] ?? true);
            unset($availability['showc']);
        } else {
            $availability['showc'] = $newshowc;
            unset($availability['show']);
        }

        // Compare content, not text: core's restriction form writes the JSON from JavaScript, which leaves
        // non-ASCII letters and slashes unescaped where PHP escapes them, so re-encoding an unchanged tree
        // would rewrite it. Keeping the stored text also keeps the entry's fingerprint.
        if (self::same_content($availability, $original)) {
            return [$rawjson, false];
        }
        return [json_encode($availability), true];
    }

    /**
     * Tells whether two decoded availability values hold the same content.
     *
     * Key order is ignored. Numbers compare by value, as the report sends a grade bound back as a float
     * where the stored JSON may hold an integer; strings compare exactly, so a profile value "01" still
     * differs from "1".
     *
     * @param mixed $a A decoded value.
     * @param mixed $b The other decoded value.
     * @return bool
     */
    private static function same_content(mixed $a, mixed $b): bool {
        if (is_array($a) && is_array($b)) {
            if (count($a) !== count($b)) {
                return false;
            }
            foreach ($a as $key => $value) {
                if (!array_key_exists($key, $b) || !self::same_content($value, $b[$key])) {
                    return false;
                }
            }
            return true;
        }
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return (float) $a === (float) $b;
        }
        return $a === $b;
    }

    /**
     * Applies updates and removals to the conditions of a batch of course modules.
     *
     * Each entry in $moduleupdates must contain:
     *   - 'cmid'     => int
     *   - 'updates'  => [conditionindex => [field => value|null]]
     *   - 'removals' => [conditionindex, ...]
     *
     * Each cmid must appear only once: every entry is applied to the stored JSON, so a
     * second entry for the same cmid would overwrite the first.
     *
     * Pre-loads all records in a single query. Cache is rebuilt only if anything changed, and a
     * course_module_updated event is triggered for each changed module, as editing it does.
     *
     * A module that owns a section (a subsection) has the same restrictions as that section, which
     * core keeps in step: the section gets the new restrictions too, as editing the module does.
     *
     * @param int $courseid Course ID used to validate ownership and rebuild cache.
     * @param array $moduleupdates Batch of module condition changes.
     * @return void
     */
    public static function save_module(int $courseid, array $moduleupdates): void {
        global $DB;

        if (empty($moduleupdates)) {
            return;
        }

        $cmids = array_column($moduleupdates, 'cmid');
        [$insql, $inparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cmid');
        $inparams['course'] = $courseid;

        $cms = $DB->get_records_sql(
            "SELECT id, availability FROM {course_modules} WHERE course = :course AND id $insql",
            $inparams
        );

        $changedcmids = [];

        foreach ($moduleupdates as $update) {
            $cmid = (int) $update['cmid'];
            if (!isset($cms[$cmid])) {
                continue;
            }

            [$newjson, $changed] = self::apply_changes(
                $cms[$cmid]->availability,
                $update['updates'] ?? [],
                $update['removals'] ?? [],
                $update['op'] ?? null,
                $update['showcupdates'] ?? [],
                isset($update['show']) ? (bool) $update['show'] : null
            );

            if (!$changed) {
                continue;
            }

            // Core has no API that changes only a module's restrictions: update_moduleinfo() needs the
            // whole module form. Core writes this column directly too (info_module::set_in_database()),
            // and the cache rebuild and event below are what editing the module does next.
            $DB->update_record('course_modules', (object) [
                'id'           => $cmid,
                'availability' => $newjson,
            ]);
            $changedcmids[$cmid] = $newjson;
        }

        if (empty($changedcmids)) {
            return;
        }
        rebuild_course_cache($courseid, true);

        $modinfo   = get_fast_modinfo($courseid);
        $delegated = [];
        foreach ($changedcmids as $cmid => $newjson) {
            $cm = $modinfo->get_cm($cmid);
            \core\event\course_module_updated::create_from_cm($cm)->trigger();
            $section = $cm->get_delegated_section_info();
            if ($section !== null) {
                $delegated[] = [$section, $newjson];
            }
        }

        $sectionactions = \core_courseformat\formatactions::section($courseid);
        foreach ($delegated as [$section, $newjson]) {
            $sectionactions->update($section, ['availability' => $newjson]);
        }
    }

    /**
     * Applies updates and removals to the conditions of a batch of course sections.
     *
     * Each entry in $sectionupdates must contain:
     *   - 'sectionid' => int
     *   - 'updates'   => [conditionindex => [field => value|null]]
     *   - 'removals'  => [conditionindex, ...]
     *
     * Each sectionid must appear only once: every entry is applied to the stored JSON, so a
     * second entry for the same sectionid would overwrite the first.
     *
     * Pre-loads all records in a single query. Each changed section is saved through the course
     * format's section API, as editing it does: the format and the component that owns a delegated
     * section (a subsection's module gets the same restrictions) are told, the section cache is
     * refreshed and a course_section_updated event is triggered.
     *
     * @param int $courseid Course ID used to validate ownership and rebuild cache.
     * @param array $sectionupdates Batch of section condition changes.
     * @return void
     */
    public static function save_section(int $courseid, array $sectionupdates): void {
        global $DB;

        if (empty($sectionupdates)) {
            return;
        }

        $sectionids = array_column($sectionupdates, 'sectionid');
        [$insql, $inparams] = $DB->get_in_or_equal($sectionids, SQL_PARAMS_NAMED, 'sid');
        $inparams['course'] = $courseid;

        $sections = $DB->get_records_sql(
            "SELECT id, availability FROM {course_sections} WHERE course = :course AND id $insql",
            $inparams
        );

        $modinfo        = get_fast_modinfo($courseid);
        $sectionactions = \core_courseformat\formatactions::section($courseid);

        foreach ($sectionupdates as $update) {
            $sectionid = (int) $update['sectionid'];
            if (!isset($sections[$sectionid])) {
                continue;
            }

            [$newjson, $changed] = self::apply_changes(
                $sections[$sectionid]->availability,
                $update['updates'] ?? [],
                $update['removals'] ?? [],
                $update['op'] ?? null,
                $update['showcupdates'] ?? [],
                isset($update['show']) ? (bool) $update['show'] : null
            );

            if (!$changed) {
                continue;
            }

            $sectionactions->update(
                $modinfo->get_section_info_by_id($sectionid, MUST_EXIST),
                ['availability' => $newjson]
            );
        }
    }
}
