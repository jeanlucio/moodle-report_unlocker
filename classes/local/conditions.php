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
 * Reads course availability conditions and the option data used by the report UI.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\local;

/**
 * Collects availability conditions and the lookup data shown in the report filters.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conditions {
    /** @var string[] PlayerHUD block methods treated as missing, as "class::method"; set only by PHPUnit. */
    private static array $playerhudmethodshiddenfortests = [];

    /**
     * Returns a fingerprint of a condition's stored settings.
     *
     * Lets a change confirmed in a preview be checked against the condition as it is when the
     * change is applied: the index alone may point to another condition by then.
     *
     * @param array $cond Condition entry from parse_all().
     * @return string
     */
    public static function fingerprint(array $cond): string {
        return sha1(json_encode($cond['data']));
    }

    /**
     * Parses an availability JSON string and returns all recognized condition entries.
     * Nested restriction sets (objects without a 'type' key) are silently skipped.
     *
     * @param string|null $availability JSON string from course_modules or course_sections.
     * @return array List of conditions, each with keys: index, type, data.
     */
    public static function parse_all(?string $availability): array {
        if (empty($availability)) {
            return [];
        }

        $data = json_decode($availability, true);
        if (!is_array($data) || !is_array($data['c'] ?? null)) {
            return [];
        }

        $conditions = [];
        foreach ($data['c'] as $index => $condition) {
            if (!isset($condition['type'])) {
                if (isset($condition['op']) && is_array($condition['c'] ?? null)) {
                    $conditions[] = [
                        'index' => $index,
                        'type'  => 'nested',
                        'data'  => $condition,
                        'showc' => $data['showc'][$index] ?? true,
                    ];
                }
                continue;
            }
            $conditions[] = [
                'index' => $index,
                'type'  => $condition['type'],
                'data'  => $condition,
                'showc' => $data['showc'][$index] ?? true,
            ];
        }

        return $conditions;
    }

    /**
     * Returns all course sections for the section filter dropdown.
     *
     * @param int $courseid The course ID.
     * @return array List of sections with keys: num, name (plain text).
     */
    public static function get_filter_sections(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid);
        $course  = $modinfo->get_course();
        $context = \context_course::instance($courseid);
        $results = [];

        foreach ($modinfo->get_section_info_all() as $section) {
            // The format returns the name formatted, as HTML; the template escapes it again.
            $results[] = [
                'num'  => $section->section,
                'name' => text::plain_string(get_section_name($course, $section), $context),
            ];
        }

        return $results;
    }

    /**
     * Returns all groups available in the course, keyed by group ID.
     *
     * @param int $courseid The course ID.
     * @return array Map of group id => group name (plain text).
     */
    public static function get_groups(int $courseid): array {
        $groups  = groups_get_all_groups($courseid);
        $context = \context_course::instance($courseid);
        $result  = [];
        foreach ($groups as $group) {
            $result[$group->id] = text::plain_string($group->name, $context);
        }
        return $result;
    }

    /**
     * Returns all groupings available in the course, keyed by grouping ID.
     *
     * @param int $courseid The course ID.
     * @return array Map of grouping id => grouping name (plain text).
     */
    public static function get_groupings(int $courseid): array {
        $groupings = groups_get_all_groupings($courseid);
        $context   = \context_course::instance($courseid);
        $result    = [];
        foreach ($groupings as $grouping) {
            $result[$grouping->id] = text::plain_string($grouping->name, $context);
        }
        return $result;
    }

    /**
     * Returns the grade items a grade restriction can use, keyed by grade item ID.
     *
     * The same items the core restriction form offers (availability_grade\frontend): every grade
     * item of the course, the course and category totals and an activity's further items (a
     * workshop's assessment grade, a forum's whole-forum grade) included, but not the items of an
     * activity being deleted. Names follow grade_item::get_name(true), in gradebook order; an
     * activity item with no name of its own is named after its activity.
     *
     * @param int $courseid The course ID.
     * @return array Map of grade_item id => display name (plain text).
     */
    public static function get_grade_items(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid);
        $context = \context_course::instance($courseid);
        $result  = [];

        foreach (self::load_grade_items($courseid) as $item) {
            $cm = null;
            if ($item->itemtype === 'mod') {
                $cm = $modinfo->get_instances_of((string) $item->itemmodule)[(int) $item->iteminstance] ?? null;
                if ($cm !== null && $cm->deletioninprogress) {
                    continue;
                }
            }

            if ((string) $item->itemname !== '') {
                $name = text::plain_string($item->itemname, $context);
            } else if ($item->itemtype === 'course') {
                $name = get_string('coursetotal', 'grades');
            } else if ($item->itemtype === 'category') {
                $category = text::plain_string((string) $item->catname, $context);
                $name = get_string('categorytotalfull', 'grades', (object) ['category' => $category]);
            } else if ($item->itemtype === 'mod') {
                $name = $cm !== null ? text::plain_string($cm->name, $context) : self::module_label($item);
            } else {
                $name = get_string('gradenoun');
            }
            $result[(int) $item->id] = $name;
        }

        return $result;
    }

    /**
     * Returns the grade items of each activity of the course, keyed by course module ID.
     *
     * A grade restriction on an activity must not use these: the activity would need a grade in
     * itself before a student could open it, as the core restriction form knows when it leaves
     * them out ("Do not include grades for current item").
     *
     * @param int $courseid The course ID.
     * @return array Map of course module id => list of grade item ids (int[]).
     */
    public static function get_own_grade_items(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid);
        $result  = [];

        foreach (self::load_grade_items($courseid) as $item) {
            if ($item->itemtype !== 'mod') {
                continue;
            }
            $cm = $modinfo->get_instances_of((string) $item->itemmodule)[(int) $item->iteminstance] ?? null;
            if ($cm !== null) {
                $result[(int) $cm->id][] = (int) $item->id;
            }
        }

        return $result;
    }

    /**
     * Loads every grade item of the course, in gradebook order, with its category's name.
     *
     * @param int $courseid The course ID.
     * @return \stdClass[] Records with id, itemtype, itemname, itemmodule, iteminstance and catname.
     */
    private static function load_grade_items(int $courseid): array {
        global $DB;

        $sql = "SELECT gi.id, gi.itemtype, gi.itemname, gi.itemmodule, gi.iteminstance,
                       gc.fullname AS catname
                  FROM {grade_items} gi
             LEFT JOIN {grade_categories} gc
                    ON gi.itemtype = 'category' AND gc.id = gi.iteminstance
                 WHERE gi.courseid = :courseid
              ORDER BY gi.sortorder, gi.id";

        return $DB->get_records_sql($sql, ['courseid' => $courseid]);
    }

    /**
     * Names an activity grade item whose activity is not found after its module type.
     *
     * @param \stdClass $item The grade item record.
     * @return string
     */
    private static function module_label(\stdClass $item): string {
        $component = 'mod_' . $item->itemmodule;
        $modulename = get_string_manager()->string_exists('modulename', $component)
            ? get_string('modulename', $component)
            : (string) $item->itemmodule;
        return $modulename . ' #' . $item->iteminstance;
    }

    /**
     * Returns all course modules that have completion tracking enabled, keyed by CM ID.
     *
     * @param int $courseid The course ID.
     * @return array Map of cm id => activity name (plain text).
     */
    public static function get_cms_with_completion(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid);
        $context = \context_course::instance($courseid);
        $result  = [];

        foreach ($modinfo->cms as $cm) {
            if ((int) $cm->completion === 0) {
                continue;
            }
            if (!empty($cm->deletioninprogress)) {
                continue;
            }
            $result[$cm->id] = text::plain_string($cm->name, $context);
        }

        return $result;
    }

    /**
     * Returns all profile fields (standard + custom) available for profile conditions.
     *
     * The array keys use a type-prefix format ('sf:fieldname' for standard user
     * fields, 'cf:shortname' for custom profile fields) so the form and save logic
     * can determine which JSON key (sf vs cf) to write without a separate field type
     * selector.  Returns a nested array suitable for Moodle select optgroups.
     *
     * @return array Nested array: [optgroup_label => [value => label]], labels in plain text.
     */
    public static function get_profile_fields(): array {
        // Source the standard field list from the core availability_profile
        // condition so the report offers exactly the fields core can restrict on
        // (and uses the same display names). Avoids offering unsupported fields or
        // missing supported ones such as firstname/lastname.
        $stdfields = [];
        foreach (\availability_profile\condition::get_standard_profile_fields() as $shortname => $label) {
            $stdfields['sf:' . $shortname] = $label;
        }

        // Core's own list leaves out the field types it cannot evaluate (a text area): a restriction on
        // one of them would be met by nobody, or by everybody when negated.
        $cffields = [];
        $context  = \context_system::instance();
        foreach (\availability_profile\condition::get_custom_profile_fields() as $cf) {
            $cffields['cf:' . $cf->shortname] = text::plain_string($cf->name, $context);
        }
        \core_collator::asort($cffields);

        $stdfieldslabel  = get_string('profilestandardfields', 'report_unlocker');
        $customfieldslabel = get_string('profilecustomfields', 'report_unlocker');

        if (!empty($cffields)) {
            return [
                $stdfieldslabel    => $stdfields,
                $customfieldslabel => $cffields,
            ];
        }

        return [$stdfieldslabel => $stdfields];
    }

    /**
     * Returns items and classes from the PlayerHUD block instance linked to the given course.
     *
     * Locates the first PlayerHUD block whose parent context is the course context and reads it
     * through the block's API. If no block is found, both lists are empty. Every item is listed, as
     * the restriction form of availability_playerhud lists them: a disabled item still counts for a
     * student who holds it, so a restriction on it still works. Its name carries a "(disabled)" mark,
     * since the block no longer awards it.
     *
     * @param int $courseid The course ID.
     * @return array Associative array with keys 'items' ([id => name]) and 'classes' ([id => name]),
     *               names in plain text.
     */
    public static function get_playerhud_data(int $courseid): array {
        global $DB;

        $context = \context_course::instance($courseid);

        $sql = "SELECT bi.id
                  FROM {block_instances} bi
                 WHERE bi.blockname = 'playerhud'
                   AND bi.parentcontextid = :ctxid";

        $block = $DB->get_record_sql($sql, ['ctxid' => $context->id], IGNORE_MULTIPLE);

        if (!$block) {
            return ['items' => [], 'classes' => []];
        }

        $blockid = (int) $block->id;
        $items = \block_playerhud\local\external_items::class;
        $game = \block_playerhud\game::class;

        // The block is not a declared dependency: it is read only through its API, and a block older than the API
        // (v1.11.0) lists nothing, as a course without the block does.
        if (!self::playerhud_has($items, 'get_names') || !self::playerhud_has($game, 'get_class_names')) {
            return ['items' => [], 'classes' => []];
        }

        $names = $items::get_names($blockid);
        // A block older than get_enabled_names() (v1.12.0) marks nothing.
        $enabled = self::playerhud_has($items, 'get_enabled_names') ? $items::get_enabled_names($blockid) : $names;
        $itemlist = [];
        foreach ($names as $id => $name) {
            $name = text::plain_string($name, $context);
            $itemlist[$id] = isset($enabled[$id]) ? $name : get_string('playerhuditemdisabled', 'report_unlocker', $name);
        }

        $classlist = [];
        foreach ($game::get_class_names($blockid) as $id => $name) {
            $classlist[$id] = text::plain_string($name, $context);
        }

        return ['items' => $itemlist, 'classes' => $classlist];
    }

    /**
     * Whether the installed PlayerHUD block offers a method of its API.
     *
     * @param string $class Block class name.
     * @param string $method Method name.
     * @return bool
     */
    private static function playerhud_has(string $class, string $method): bool {
        return !in_array($class . '::' . $method, self::$playerhudmethodshiddenfortests, true)
            && method_exists($class, $method);
    }

    /**
     * Makes PlayerHUD block methods look missing, so that a test can cover an older block.
     *
     * @param string[] $methods Methods as "class::method"; an empty list restores the normal check.
     * @throws \coding_exception When called outside PHPUnit.
     */
    public static function hide_playerhud_methods_for_tests(array $methods): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('hide_playerhud_methods_for_tests() is for PHPUnit only.');
        }
        self::$playerhudmethodshiddenfortests = $methods;
    }

    /**
     * Returns all course modules that have at least one access condition.
     *
     * An entry is editable when the current user may edit the activity itself, as core asks before
     * its restrictions can be changed (moodle/course:manageactivities in the module). An activity
     * being deleted (waiting for cron) is left out, as the course page no longer shows it.
     *
     * @param int $courseid The course ID.
     * @return array List of module data, each with keys: type, id, name, modname, sectionnum, op, show, conditions,
     *               types, fingerprint (see entry_fingerprint()), editable.
     */
    public static function get_module_conditions(int $courseid): array {
        $modinfo = get_fast_modinfo($courseid);
        $results = [];

        foreach ($modinfo->cms as $cm) {
            if (!empty($cm->deletioninprogress)) {
                continue;
            }
            $conditions = self::parse_all($cm->availability);
            if (empty($conditions)) {
                continue;
            }
            $availdata = json_decode($cm->availability ?? '', true);
            $results[] = [
                'type'       => 'module',
                'id'         => (int) $cm->id,
                'name'       => $cm->name,
                'modname'    => $cm->modname,
                'sectionnum' => (int) $cm->sectionnum,
                'op'         => $availdata['op'] ?? '&',
                'show'       => $availdata['show'] ?? true,
                'conditions' => $conditions,
                'types'      => array_values(array_unique(array_column($conditions, 'type'))),
                'fingerprint' => self::entry_fingerprint($cm->availability),
                'editable'   => has_capability('moodle/course:manageactivities', $cm->context),
            ];
        }

        return $results;
    }

    /**
     * Returns the label of a restriction type.
     *
     * The report's own label for the types it edits, otherwise the name of the availability plugin
     * that provides the type, so a third-party restriction is not shown by its internal name.
     *
     * @param string $type The type stored in the availability JSON.
     * @return string Plain text.
     */
    public static function type_label(string $type): string {
        $strings = get_string_manager();
        if ($strings->string_exists('conditiontype_' . $type, 'report_unlocker')) {
            return get_string('conditiontype_' . $type, 'report_unlocker');
        }
        // The type comes from stored JSON: only a valid plugin name can name a component.
        if (clean_param($type, PARAM_PLUGIN) === $type) {
            foreach (['title', 'pluginname'] as $key) {
                if ($strings->string_exists($key, 'availability_' . $type)) {
                    return get_string($key, 'availability_' . $type);
                }
            }
        }
        return get_string('conditiontype_unknownname', 'report_unlocker', $type);
    }

    /**
     * Returns a fingerprint of the stored restrictions of an activity or section.
     *
     * The report form keeps the fingerprint the page was built from, so a save can tell that the
     * restrictions changed since (another tab, another teacher, the AI assistant): its values and
     * condition indices would then no longer match them.
     *
     * @param string|null $availability The stored availability JSON.
     * @return string
     */
    public static function entry_fingerprint(?string $availability): string {
        return sha1((string) $availability);
    }

    /**
     * Returns all course sections that have at least one access condition.
     *
     * A section owned by a module (a subsection) is left out: it has the same restrictions as its
     * module, which core keeps in step, and the module's entry edits both. An entry is editable when
     * the current user may edit the course's sections, as core asks (moodle/course:update in the course).
     *
     * @param int $courseid The course ID.
     * @return array List of section data, each with keys: type, id, name, sectionnum, op, show, conditions, types,
     *               fingerprint (see entry_fingerprint()), editable.
     */
    public static function get_section_conditions(int $courseid): array {
        global $DB;

        $sections = $DB->get_records(
            'course_sections',
            ['course' => $courseid],
            'section',
            'id, section, name, availability'
        );

        $modinfo   = get_fast_modinfo($courseid);
        $canupdate = has_capability('moodle/course:update', \context_course::instance($courseid));
        $results   = [];
        foreach ($sections as $section) {
            $conditions = self::parse_all($section->availability);
            if (empty($conditions)) {
                continue;
            }
            $sectioninfo = $modinfo->get_section_info_by_id((int) $section->id);
            if ($sectioninfo?->get_component_instance() instanceof \core_courseformat\sectiondelegatemodule) {
                continue;
            }
            $availdata = json_decode($section->availability ?? '', true);
            // A section without a name shows the format's default name (the dates of a weekly
            // section), as the course page does; it is plain text, like a stored name.
            if ((string) $section->name !== '') {
                $sectionname = $section->name;
            } else if ($sectioninfo !== null) {
                $sectionname = course_get_format($courseid)->get_default_section_name($sectioninfo);
            } else {
                $sectionname = get_string('section', 'report_unlocker', $section->section);
            }
            $results[] = [
                'type'       => 'section',
                'id'         => (int) $section->id,
                'name'       => $sectionname,
                'sectionnum' => (int) $section->section,
                'op'         => $availdata['op'] ?? '&',
                'show'       => $availdata['show'] ?? true,
                'conditions' => $conditions,
                'types'      => array_values(array_unique(array_column($conditions, 'type'))),
                'fingerprint' => self::entry_fingerprint($section->availability),
                'editable'   => $canupdate,
            ];
        }

        return $results;
    }
}
