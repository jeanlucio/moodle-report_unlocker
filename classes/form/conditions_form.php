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
 * Form for bulk editing of access conditions.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\form;

use core_text;
use html_writer;
use moodleform;
use report_unlocker\local\conditions;
use report_unlocker\local\text;

/**
 * Renders edit controls and a remove checkbox for every access condition in the course.
 *
 * Each activity/section entry is wrapped in a div with data-section, data-name
 * and data-types attributes so the client-side AMD filter can show/hide entries
 * without server round-trips.
 */
class conditions_form extends moodleform {
    /** @var string ID of the element holding the activity and grade item lists for report_unlocker/option_lists. */
    public const LISTS_ELEMENT_ID = 'report-unlocker-option-lists';

    /**
     * @var array Default values, applied in one call at the end of definition().
     *
     * Each MoodleQuickForm::setDefault() call walks every element already in the form, so calling it
     * once per field made building the form grow with the square of the number of conditions.
     */
    private array $defaults = [];

    /**
     * @var bool Whether the activity and grade item selects carry their full option list.
     *
     * Only on submission: a select drops a submitted value that is not one of its options. When the
     * form is displayed, each select carries only its selected option and report_unlocker/option_lists
     * fills in the full list when the teacher reaches it, so the page does not repeat the whole list
     * for every condition.
     */
    private bool $fulllists = true;

    /** @var array Options for the date selectors, with a year range fitted to the course's dates. */
    private array $dateoptions = ['optional' => false];

    /** @var bool Whether the user may change the entry being rendered (see conditions::get_module_conditions()). */
    private bool $entryeditable = true;

    /** @var string[] Names of the fields of the entries the user may not change, frozen in definition(). */
    private array $lockednames = [];

    /**
     * Builds the form elements dynamically from the module and section lists
     * passed in via $customdata.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $courseid       = (int) $this->_customdata['courseid'];
        $context        = \context_course::instance($courseid);
        $moduleentries  = $this->_customdata['modules'];
        $sectionentries = $this->_customdata['sections'];
        $groups         = $this->_customdata['groups'];
        $groupings      = $this->_customdata['groupings'];
        $gradeitems     = $this->_customdata['gradeitems'];
        $completioncms  = $this->_customdata['completioncms'];
        $profilefields  = $this->_customdata['profilefields'];
        $playerhuddata  = $this->_customdata['playerhuddata'];
        $canedit        = (bool) ($this->_customdata['canedit'] ?? true);

        $groupoptions    = [0 => get_string('anygroup', 'report_unlocker')] + $groups;
        $groupingoptions = $groupings;

        // The submission is processed only after definition(), so isSubmitted() is still false here;
        // this is the marker moodleform::_process_submission() itself looks for.
        $this->fulllists   = optional_param('_qf__' . $this->_formname, 0, PARAM_INT) === 1;
        $this->dateoptions = ['optional' => false] + self::get_year_range(array_merge($moduleentries, $sectionentries));

        if (!$this->fulllists && $canedit) {
            $mform->addElement('html', html_writer::tag(
                'script',
                json_encode([
                    'completion' => self::list_pairs($completioncms),
                    'grade'      => self::list_pairs($gradeitems),
                ], JSON_HEX_TAG | JSON_HEX_AMP),
                ['type' => 'application/json', 'id' => self::LISTS_ELEMENT_ID]
            ));
        }

        $mform->addElement('hidden', 'id', $courseid);
        $mform->setType('id', PARAM_INT);

        if (!empty($moduleentries)) {
            $mform->addElement('header', 'modules_header', get_string('heading_modules', 'report_unlocker'));
            $mform->setExpanded('modules_header');

            foreach ($moduleentries as $mc) {
                $mform->addElement('html', html_writer::start_tag('div', [
                    'class'        => 'report-unlocker-entry',
                    'data-section' => (string) $mc['sectionnum'],
                    'data-name'    => core_text::strtolower(text::plain_string($mc['name'], $context)),
                    'data-types'   => implode(',', $mc['types']),
                ]));
                $mform->addElement(
                    'html',
                    html_writer::tag(
                        'h5',
                        format_string($mc['name'], true, ['context' => $context]),
                        ['class' => 'report-unlocker-entry-title']
                    )
                );
                $this->add_fingerprint('mod_' . $mc['id'], $mc['fingerprint']);
                $first = $this->start_entry($mc, $canedit);
                $this->render_op_row('mod_' . $mc['id'], $mc['op'] ?? '&', (bool) ($mc['show'] ?? true));

                foreach ($mc['conditions'] as $cond) {
                    $this->render_condition(
                        'mod_' . $mc['id'],
                        $cond,
                        $groupoptions,
                        $groupingoptions,
                        $gradeitems,
                        $completioncms,
                        $profilefields,
                        $playerhuddata
                    );
                }
                $this->end_entry($first, $canedit);

                $mform->addElement('html', html_writer::end_tag('div'));
            }
        }

        if (!empty($sectionentries)) {
            $mform->addElement('header', 'sections_header', get_string('heading_sections', 'report_unlocker'));
            $mform->setExpanded('sections_header');

            foreach ($sectionentries as $sc) {
                $mform->addElement('html', html_writer::start_tag('div', [
                    'class'        => 'report-unlocker-entry',
                    'data-section' => (string) $sc['sectionnum'],
                    'data-name'    => core_text::strtolower(text::plain_string($sc['name'], $context)),
                    'data-types'   => implode(',', $sc['types']),
                ]));
                $mform->addElement(
                    'html',
                    html_writer::tag(
                        'h5',
                        format_string($sc['name'], true, ['context' => $context]),
                        ['class' => 'report-unlocker-entry-title']
                    )
                );
                $this->add_fingerprint('sec_' . $sc['id'], $sc['fingerprint']);
                $first = $this->start_entry($sc, $canedit);
                $this->render_op_row('sec_' . $sc['id'], $sc['op'] ?? '&', (bool) ($sc['show'] ?? true));

                foreach ($sc['conditions'] as $cond) {
                    $this->render_condition(
                        'sec_' . $sc['id'],
                        $cond,
                        $groupoptions,
                        $groupingoptions,
                        $gradeitems,
                        $completioncms,
                        $profilefields,
                        $playerhuddata
                    );
                }
                $this->end_entry($first, $canedit);

                $mform->addElement('html', html_writer::end_tag('div'));
            }
        }

        $mform->setDefaults($this->defaults);
        if (!empty($this->lockednames)) {
            $mform->hardFreeze($this->lockednames);
        }

        // A user who can only view the report sees the restrictions as text: saving would be refused.
        if (!$canedit) {
            $mform->hardFreezeAllVisibleExcept([]);
            return;
        }
        $this->add_action_buttons(false, get_string('saveall', 'report_unlocker'));
    }

    /**
     * Checks the grade ranges and the profile values the way the core restriction forms do, and
     * that no activity depends on its own completion or on a grade in itself.
     *
     * Each bound is empty or a percentage from 0 to 100, and the minimum must be lower than the
     * maximum. A bound that cannot be read would otherwise be saved as 0, and a backward range
     * blocks the activity for everyone. An activity that requires its own completion can never be
     * opened by a student who has not completed it already, nor one that requires a grade in itself
     * by a student who has not been graded in it. A profile operator that compares a
     * value needs one: with an empty value, "contains" lets every student in and "does not contain"
     * keeps every student out.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors, keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        foreach ($data as $name => $value) {
            if (preg_match('/^((?:mod|sec)_[0-9]+_[0-9]+)_profile_op$/', (string) $name, $matches)) {
                $condprefix = $matches[1];
                $isremoved  = !empty($data[$condprefix . '_remove']);
                $hasvalue   = trim((string) ($data[$condprefix . '_profile_val'] ?? '')) !== '';
                if (!$isremoved && !$hasvalue && !in_array($value, ['isempty', 'isnotempty'], true)) {
                    $errors['grp_' . $condprefix . '_profile_val'] = get_string('error_setvalue', 'availability_profile');
                }
                continue;
            }
            if (preg_match('/^mod_([0-9]+)_[0-9]+_completion$/', (string) $name, $matches)) {
                $isremoved = !empty($data[substr($name, 0, -strlen('_completion')) . '_remove']);
                if (!$isremoved && (int) $value === (int) $matches[1]) {
                    $errors['grp_' . $name] = get_string('error_completionself', 'report_unlocker');
                }
                continue;
            }
            if (preg_match('/^mod_([0-9]+)_[0-9]+_grade$/', (string) $name, $matches)) {
                $isremoved = !empty($data[substr($name, 0, -strlen('_grade')) . '_remove']);
                $ownitems  = $this->_customdata['owngradeitems'][(int) $matches[1]] ?? [];
                if (!$isremoved && in_array((int) $value, $ownitems, true)) {
                    $errors['grp_' . $name] = get_string('error_gradeself', 'report_unlocker');
                }
                continue;
            }
            if (!str_ends_with((string) $name, '_grade_min')) {
                continue;
            }
            $condprefix = substr($name, 0, -strlen('_grade_min'));
            if (!empty($data[$condprefix . '_remove'])) {
                continue;
            }
            $min = self::parse_percent((string) $value);
            $max = self::parse_percent((string) ($data[$condprefix . '_grade_max'] ?? ''));
            if ($min === false || $max === false) {
                $errors['grp_' . $name] = get_string('error_invalidnumber', 'availability_grade');
            } else if ($min !== null && $max !== null && $min >= $max) {
                $errors['grp_' . $name] = get_string('error_backwardrange', 'availability_grade');
            }
        }

        return $errors;
    }

    /**
     * Reads a grade bound typed in the report.
     *
     * Accepts what the core grade condition form accepts: digits with an optional decimal part
     * after a point or a comma, from 0 to 100.
     *
     * @param string $raw The typed value.
     * @return float|false|null The percentage, null when empty, or false when it is not a valid percentage.
     */
    public static function parse_percent(string $raw): float|false|null {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (!preg_match('/^[0-9]+([.,][0-9]+)?$/', $raw)) {
            return false;
        }
        $value = (float) str_replace(',', '.', $raw);
        return $value > 100 ? false : $value;
    }

    /**
     * Starts the fields of an entry, saying so when the user may not change it.
     *
     * Core asks for more than the report's own capability before restrictions can be changed: the
     * right to edit the activity, or the course's sections (see conditions::get_module_conditions()).
     *
     * @param array $entry The entry, from conditions::get_module_conditions() or conditions::get_section_conditions().
     * @param bool $canedit Whether the user may edit restrictions in this report at all.
     * @return int Position of the entry's first field, for end_entry().
     */
    private function start_entry(array $entry, bool $canedit): int {
        $this->entryeditable = $canedit && !empty($entry['editable']);
        if ($canedit && !$this->entryeditable) {
            $this->_form->addElement('html', html_writer::tag(
                'p',
                html_writer::tag('i', '', ['class' => 'fa fa-lock me-1', 'aria-hidden' => 'true']) .
                    get_string('entrylocked', 'report_unlocker'),
                ['class' => 'small mb-2']
            ));
        }
        return count($this->_form->_elements);
    }

    /**
     * Ends the fields of an entry, keeping them for definition() to freeze when the user may not change it.
     *
     * A frozen field sends no value, so the entry is saved as it is.
     *
     * @param int $first Position of the entry's first field, from start_entry().
     * @param bool $canedit Whether the user may edit restrictions in this report at all.
     * @return void
     */
    private function end_entry(int $first, bool $canedit): void {
        if (!$canedit || $this->entryeditable) {
            return;
        }
        foreach (array_slice($this->_form->_elements, $first) as $element) {
            if (!in_array($element->getType(), ['html', 'hidden', 'static'], true) && (string) $element->getName() !== '') {
                $this->lockednames[] = $element->getName();
            }
        }
    }

    /**
     * Adds the fingerprint of the restrictions an entry was built from (see conditions::entry_fingerprint()).
     *
     * @param string $prefix Element name prefix of the entry ("mod_<cmid>" or "sec_<sectionid>").
     * @param string $fingerprint The fingerprint.
     * @return void
     */
    private function add_fingerprint(string $prefix, string $fingerprint): void {
        $name = 'fingerprint_' . $prefix;
        $this->_form->addElement('hidden', $name);
        $this->_form->setType($name, PARAM_ALPHANUM);
        $this->set_default($name, $fingerprint);
    }

    /**
     * Tells whether an entry's restrictions changed after the submitted page was built.
     *
     * @param \stdClass $data Submitted data, from get_data().
     * @param array $entry The entry as it is now, from conditions::get_module_conditions() or
     *                     conditions::get_section_conditions().
     * @param string $prefix Element name prefix of the entry ("mod_<cmid>" or "sec_<sectionid>").
     * @return bool
     */
    public static function changed_since_built(\stdClass $data, array $entry, string $prefix): bool {
        return !hash_equals($entry['fingerprint'], (string) ($data->{'fingerprint_' . $prefix} ?? ''));
    }

    /**
     * Records the default value of a field; definition() applies them all at once.
     *
     * @param string $name Element name.
     * @param mixed $value Default value.
     * @return void
     */
    private function set_default(string $name, $value): void {
        $this->defaults[$name] = $value;
    }

    /**
     * Returns the year range for the date selectors: from last year (or the earliest stored date)
     * to five years ahead (or the latest stored date).
     *
     * The default range (1900 to 2050 in the Gregorian calendar) put 151 year options in every date
     * condition of the page.
     *
     * @param array $entries Module and section entries from conditions::get_*_conditions().
     * @return array With keys startyear and stopyear, in the site's calendar type.
     */
    private static function get_year_range(array $entries): array {
        $calendar = \core_calendar\type_factory::get_calendar_instance();
        $current  = (int) $calendar->timestamp_to_date_array(time())['year'];
        $start    = $current - 1;
        $stop     = $current + 5;

        foreach ($entries as $entry) {
            foreach ($entry['conditions'] as $cond) {
                if ($cond['type'] !== 'date' || empty($cond['data']['t'])) {
                    continue;
                }
                $year  = (int) $calendar->timestamp_to_date_array((int) $cond['data']['t'])['year'];
                $start = min($start, $year);
                $stop  = max($stop, $year);
            }
        }

        return [
            'startyear' => max($start, $calendar->get_min_year()),
            'stopyear'  => min($stop, $calendar->get_max_year()),
        ];
    }

    /**
     * Turns an id => name map into a list of [id, name] pairs, which keeps the order once in JSON.
     *
     * @param array $map Map of id => name.
     * @return array List of [int id, string name].
     */
    private static function list_pairs(array $map): array {
        $pairs = [];
        foreach ($map as $id => $name) {
            $pairs[] = [(int) $id, (string) $name];
        }
        return $pairs;
    }

    /**
     * Returns the options of an activity or grade item select.
     *
     * On display, only the selected option is returned (see $fulllists); the order and the
     * selected option are the same as with the full list.
     *
     * @param array $all Map of id => name of every selectable entry.
     * @param int $current The stored id.
     * @param string $emptylabel Label of the only option when $all is empty.
     * @param string $orphanlabel Label of the option added for a stored id missing from $all.
     * @return array Map of id => name.
     */
    private function select_options(array $all, int $current, string $emptylabel, string $orphanlabel): array {
        $options = self::keep_current(empty($all) ? [0 => $emptylabel] : $all, $current, $orphanlabel);
        if ($this->fulllists) {
            return $options;
        }

        $selected = isset($options[$current]) ? $current : array_key_first($options);
        return [$selected => $options[$selected]];
    }

    /**
     * Escapes the labels of select options.
     *
     * The core select templates print option labels as HTML, while the course lists hold plain
     * text (report_unlocker/option_lists inserts the same names as text).
     *
     * @param array $options Map of value => plain-text label.
     * @return array Map of value => HTML label.
     */
    private static function html_labels(array $options): array {
        return array_map('s', $options);
    }

    /**
     * Adds the stored value as its own option when it is missing from the options.
     *
     * A select always submits one of its options: without this, a stored value the list does not
     * offer (a deleted group, the "previous activity" of a completion condition) would show the
     * first option as selected, and saving the form for any other reason would write that option
     * into a condition the teacher never touched.
     *
     * @param array $options Map of value => label.
     * @param int|string $current The stored value; 0 or '' means none.
     * @param string $label Label of the added option.
     * @return array The options, with the stored value at the end if it was missing.
     */
    private static function keep_current(array $options, int|string $current, string $label): array {
        if ($current !== 0 && $current !== '' && !array_key_exists($current, $options)) {
            $options[$current] = $label;
        }
        return $options;
    }

    /**
     * Renders a single condition as one or more addGroup() rows with an inline remove checkbox.
     *
     * Using addGroup() with $appendName = false keeps each element's original name,
     * so the existing index.php save logic reads $fromform->fieldname correctly.
     *
     * @param string $prefix Element name prefix: 'mod_{cmid}' or 'sec_{sectionid}'.
     * @param array $cond Condition entry with keys: index, type, data.
     * @param array $groupoptions Select options for group conditions (id => name).
     * @param array $groupingoptions Select options for grouping conditions (id => name).
     * @param array $gradeitems Grade item options (id => name).
     * @param array $completioncms Course module options with completion tracking (id => name).
     * @param array $profilefields Profile field options (nested: optgroup => [value => label]).
     * @param array $playerhuddata PlayerHUD items and classes (['items' => [...], 'classes' => [...]]).
     * @return void
     */
    private function render_condition(
        string $prefix,
        array $cond,
        array $groupoptions,
        array $groupingoptions,
        array $gradeitems,
        array $completioncms,
        array $profilefields,
        array $playerhuddata
    ): void {
        $mform      = $this->_form;
        $index      = $cond['index'];
        $type       = $cond['type'];
        $data       = $cond['data'];
        $removename = $prefix . '_' . $index . '_remove';

        // A user who can only view the report, or may not change this entry, has nothing to remove.
        $removeelem = !$this->entryeditable
            ? $mform->createElement('static', 'lbl_' . $removename, '', '')
            : $mform->createElement('advcheckbox', $removename, '', get_string('removecondition', 'report_unlocker'));

        $showcname = $prefix . '_' . $index . '_showc';
        $showcelem = $mform->createElement(
            'advcheckbox',
            $showcname,
            '',
            get_string('showcondition', 'report_unlocker')
        );

        $mform->addElement('html', html_writer::start_tag('div', [
            'class'         => 'report-unlocker-condition',
            'data-condtype' => $type,
        ]));

        switch ($type) {
            case 'date':
                $fieldname = $prefix . '_' . $index;
                $label     = ($data['d'] ?? '>=') === '>='
                    ? get_string('dateafter', 'report_unlocker')
                    : get_string('datebefore', 'report_unlocker');
                $dtelem    = $mform->createElement('date_time_selector', $fieldname, '', $this->dateoptions);
                $mform->addGroup(
                    [$dtelem, $showcelem, $removeelem],
                    'grp_' . $fieldname,
                    $label,
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                $this->set_default($fieldname, $data['t'] ?? 0);
                break;

            case 'group':
                $fieldname  = $prefix . '_' . $index . '_group';
                $groupid    = (int) ($data['id'] ?? 0);
                $selectelem = $mform->createElement('select', $fieldname, '', self::html_labels(self::keep_current(
                    $groupoptions,
                    $groupid,
                    get_string('groupnotfound', 'report_unlocker', $groupid)
                )));
                $mform->addGroup(
                    [$selectelem, $showcelem, $removeelem],
                    'grp_' . $fieldname,
                    get_string('conditiontype_group', 'report_unlocker'),
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                $mform->setType($fieldname, PARAM_INT);
                $this->set_default($fieldname, $groupid);
                break;

            case 'grouping':
                $fieldname  = $prefix . '_' . $index . '_grouping';
                $groupingid = (int) ($data['id'] ?? 0);
                $selectelem = $mform->createElement('select', $fieldname, '', self::html_labels(self::keep_current(
                    $groupingoptions,
                    $groupingid,
                    get_string('groupingnotfound', 'report_unlocker', $groupingid)
                )));
                $mform->addGroup(
                    [$selectelem, $showcelem, $removeelem],
                    'grp_' . $fieldname,
                    get_string('conditiontype_grouping', 'report_unlocker'),
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                $mform->setType($fieldname, PARAM_INT);
                $this->set_default($fieldname, $groupingid);
                break;

            case 'grade':
                $this->render_grade_condition($prefix, $index, $data, $gradeitems, $showcelem, $removeelem);
                break;

            case 'completion':
                $this->render_completion_condition($prefix, $index, $data, $completioncms, $showcelem, $removeelem);
                break;

            case 'profile':
                $this->render_profile_condition($prefix, $index, $data, $profilefields, $showcelem, $removeelem);
                break;

            case 'playerhud':
                $this->render_playerhud_condition($prefix, $index, $data, $playerhuddata, $showcelem, $removeelem);
                break;

            case 'nested':
                $parts      = explode('_', $prefix, 2);
                $entitytype = $parts[0];
                $entityid   = (int) $parts[1];
                if ($entitytype === 'mod') {
                    $editurl = new \moodle_url('/course/modedit.php', ['update' => $entityid, 'return' => 1]);
                } else {
                    $editurl = new \moodle_url('/course/editsection.php', ['id' => $entityid]);
                }
                $subcondcount = count($data['c'] ?? []);
                $link = html_writer::link(
                    $editurl,
                    get_string('nestedgroup_editlink', 'report_unlocker'),
                    ['target' => '_blank', 'rel' => 'noopener noreferrer']
                );
                $staticelem = $mform->createElement(
                    'static',
                    'readonly_' . $prefix . '_' . $index,
                    '',
                    $link
                );
                $mform->addGroup(
                    [$staticelem, $showcelem, $removeelem],
                    'grp_readonly_' . $prefix . '_' . $index,
                    get_string('conditiontype_nested', 'report_unlocker') . ' (' . $subcondcount . ')',
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                break;

            default:
                $typelabel  = s(conditions::type_label($type));
                $staticelem = $mform->createElement(
                    'static',
                    'readonly_' . $prefix . '_' . $index,
                    '',
                    get_string('conditionreadonly', 'report_unlocker')
                );
                $mform->addGroup(
                    [$staticelem, $showcelem, $removeelem],
                    'grp_readonly_' . $prefix . '_' . $index,
                    $typelabel,
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                break;
        }

        $this->set_default($showcname, (int) ($cond['showc'] ?? 1));
        // Hidden while the entry's operator is "|" or "!&", by report_unlocker/toggles.
        $mform->setType($showcname, PARAM_INT);

        $this->set_default($removename, 0);
        $mform->setType($removename, PARAM_INT);

        $mform->addElement('html', html_writer::end_tag('div'));
    }

    /**
     * Renders the editable fields for a grade condition.
     *
     * Row 1: grade item select + remove checkbox.
     * Row 2: optional minimum % and maximum % text inputs.
     *
     * @param string $prefix Element name prefix.
     * @param int $index Condition index within the availability array.
     * @param array $data Raw condition data from the availability JSON.
     * @param array $gradeitems Grade item options (id => name).
     * @param object $showcelem The pre-created advcheckbox element for the showc toggle.
     * @param object $removeelem The pre-created advcheckbox element for removal.
     * @return void
     */
    private function render_grade_condition(
        string $prefix,
        int $index,
        array $data,
        array $gradeitems,
        object $showcelem,
        object $removeelem
    ): void {
        $mform    = $this->_form;
        $fnameid  = $prefix . '_' . $index . '_grade';
        $fnamemin = $prefix . '_' . $index . '_grade_min';
        $fnamemax = $prefix . '_' . $index . '_grade_max';

        // An activity's own grade items are not offered as a condition of it, as in the core restriction
        // form; report_unlocker/option_lists leaves them out of the full list too. A stored reference
        // to one of them is kept as its own option.
        $owncmid  = str_starts_with($prefix, 'mod_') ? (int) substr($prefix, 4) : 0;
        $ownitems = $this->_customdata['owngradeitems'][$owncmid] ?? [];
        $gradeitemid = (int) ($data['id'] ?? 0);
        if (in_array($gradeitemid, $ownitems, true) && isset($gradeitems[$gradeitemid])) {
            $orphanlabel = get_string('gradeitemself', 'report_unlocker', $gradeitems[$gradeitemid]);
        } else {
            $orphanlabel = get_string('gradeitemnotfound', 'report_unlocker', $gradeitemid);
        }
        $gradeopts = $this->select_options(
            array_diff_key($gradeitems, array_flip($ownitems)),
            $gradeitemid,
            get_string('nogradeitems', 'report_unlocker'),
            $orphanlabel
        );
        $gradeattributes = ['data-unlocker-list' => 'grade'];
        if ($ownitems) {
            $gradeattributes['data-unlocker-exclude'] = implode(',', $ownitems);
        }
        $selectelem = $mform->createElement(
            'select',
            $fnameid,
            '',
            self::html_labels($gradeopts),
            $gradeattributes
        );

        $mform->addGroup(
            [$selectelem, $showcelem, $removeelem],
            'grp_' . $fnameid,
            get_string('conditiontype_grade', 'report_unlocker'),
            ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
            false
        );
        $mform->setType($fnameid, PARAM_INT);
        $this->set_default($fnameid, $data['id'] ?? 0);

        $minlabel = $mform->createElement(
            'static',
            'lbl_gmin_' . $prefix . '_' . $index,
            '',
            get_string('grademin', 'report_unlocker') . ':&nbsp;'
        );
        $minelem  = $mform->createElement('text', $fnamemin, '', ['size' => '5']);
        $maxlabel = $mform->createElement(
            'static',
            'lbl_gmax_' . $prefix . '_' . $index,
            '',
            '&nbsp;&nbsp;' . get_string('grademax', 'report_unlocker') . ':&nbsp;'
        );
        $maxelem  = $mform->createElement('text', $fnamemax, '', ['size' => '5']);

        $mform->addGroup(
            [$minlabel, $minelem, $maxlabel, $maxelem],
            'grp_' . $fnamemin,
            '',
            ['', '', ''],
            false
        );
        $mform->setType($fnamemin, PARAM_TEXT);
        $this->set_default($fnamemin, isset($data['min']) ? (string) $data['min'] : '');
        $mform->setType($fnamemax, PARAM_TEXT);
        $this->set_default($fnamemax, isset($data['max']) ? (string) $data['max'] : '');
    }

    /**
     * Renders the editable fields for a completion condition.
     *
     * Single row: activity select + expected state select + remove checkbox.
     *
     * @param string $prefix Element name prefix.
     * @param int $index Condition index within the availability array.
     * @param array $data Raw condition data from the availability JSON.
     * @param array $completioncms Course module options (id => name).
     * @param object $showcelem The pre-created advcheckbox element for the showc toggle.
     * @param object $removeelem The pre-created advcheckbox element for removal.
     * @return void
     */
    private function render_completion_condition(
        string $prefix,
        int $index,
        array $data,
        array $completioncms,
        object $showcelem,
        object $removeelem
    ): void {
        $mform   = $this->_form;
        $fnamecm = $prefix . '_' . $index . '_completion';
        $fnamee  = $prefix . '_' . $index . '_completion_e';

        $stateoptions = [
            0 => get_string('completionstate_incomplete', 'report_unlocker'),
            1 => get_string('completionstate_complete', 'report_unlocker'),
            2 => get_string('completionstate_complete_pass', 'report_unlocker'),
            3 => get_string('completionstate_complete_fail', 'report_unlocker'),
        ];

        // An activity is not offered as a condition of itself, as in the core restriction form;
        // report_unlocker/option_lists leaves it out of the full list too.
        $owncmid = str_starts_with($prefix, 'mod_') ? (int) substr($prefix, 4) : 0;
        unset($completioncms[$owncmid]);

        // The "previous activity" option, a referenced activity that no longer tracks completion and
        // a stored reference to the activity itself are kept as their own option.
        $currentcm = (int) ($data['cm'] ?? 0);
        if ($currentcm === \availability_completion\condition::OPTION_PREVIOUS) {
            $orphanlabel = get_string('option_previous', 'availability_completion');
        } else if ($owncmid !== 0 && $currentcm === $owncmid) {
            $orphanlabel = get_string('completionself', 'report_unlocker');
        } else {
            $orphanlabel = get_string('activitynotfound', 'report_unlocker', $currentcm);
        }
        $cmopts = $this->select_options(
            $completioncms,
            $currentcm,
            get_string('nocompletionactivities', 'report_unlocker'),
            $orphanlabel
        );

        $cmattributes = ['data-unlocker-list' => 'completion'];
        if ($owncmid !== 0) {
            $cmattributes['data-unlocker-exclude'] = (string) $owncmid;
        }
        $cmselect    = $mform->createElement('select', $fnamecm, '', self::html_labels($cmopts), $cmattributes);
        $statelabel  = $mform->createElement(
            'static',
            'lbl_cst_' . $prefix . '_' . $index,
            '',
            '&nbsp;&nbsp;' . get_string('completionstate', 'report_unlocker') . ':&nbsp;'
        );
        $stateselect = $mform->createElement('select', $fnamee, '', $stateoptions);

        $mform->addGroup(
            [$cmselect, $statelabel, $stateselect, $showcelem, $removeelem],
            'grp_' . $fnamecm,
            get_string('conditiontype_completion', 'report_unlocker'),
            ['', '', '&nbsp;&nbsp;', '&nbsp;&nbsp;'],
            false
        );
        $mform->setType($fnamecm, PARAM_INT);
        $this->set_default($fnamecm, $data['cm'] ?? 0);
        $mform->setType($fnamee, PARAM_INT);
        $this->set_default($fnamee, $data['e'] ?? 1);
    }

    /**
     * Renders the editable fields for a user-profile condition.
     *
     * Row 1: field select + operator select + remove checkbox.
     * Row 2: value text input, hidden by report_unlocker/toggles when operator is 'isempty' or 'isnotempty'.
     *
     * @param string $prefix Element name prefix.
     * @param int $index Condition index within the availability array.
     * @param array $data Raw condition data from the availability JSON.
     * @param array $profilefields Nested options for the field select (optgroups).
     * @param object $showcelem The pre-created advcheckbox element for the showc toggle.
     * @param object $removeelem The pre-created advcheckbox element for removal.
     * @return void
     */
    private function render_profile_condition(
        string $prefix,
        int $index,
        array $data,
        array $profilefields,
        object $showcelem,
        object $removeelem
    ): void {
        $mform       = $this->_form;
        $fnamefield  = $prefix . '_' . $index . '_profile_field';
        $fnameop     = $prefix . '_' . $index . '_profile_op';
        $fnameval    = $prefix . '_' . $index . '_profile_val';

        $operators = [
            'contains'       => get_string('op_contains', 'report_unlocker'),
            'doesnotcontain' => get_string('op_doesnotcontain', 'report_unlocker'),
            'isequalto'      => get_string('op_isequalto', 'report_unlocker'),
            'startswith'     => get_string('op_startswith', 'report_unlocker'),
            'endswith'       => get_string('op_endswith', 'report_unlocker'),
            'isempty'        => get_string('op_isempty', 'report_unlocker'),
            'isnotempty'     => get_string('op_isnotempty', 'report_unlocker'),
        ];

        $currentfield = !empty($data['sf']) ? 'sf:' . $data['sf'] : (!empty($data['cf']) ? 'cf:' . $data['cf'] : '');
        $currentop    = $data['op'] ?? 'contains';

        // A deleted custom field is kept as its own option, in the group of its kind.
        $found = false;
        foreach ($profilefields as $fields) {
            $found = $found || array_key_exists($currentfield, $fields);
        }
        if ($currentfield !== '' && !$found) {
            $grouplabel = str_starts_with($currentfield, 'cf:')
                ? get_string('profilecustomfields', 'report_unlocker')
                : get_string('profilestandardfields', 'report_unlocker');
            $profilefields[$grouplabel][$currentfield] = get_string(
                'profilefieldnotfound',
                'report_unlocker',
                substr($currentfield, 3)
            );
        }
        $fieldselect = $mform->createElement('selectgroups', $fnamefield, '', array_map(
            fn(array $options): array => self::html_labels($options),
            $profilefields
        ));
        $oplabel     = $mform->createElement(
            'static',
            'lbl_op_' . $prefix . '_' . $index,
            '',
            '&nbsp;&nbsp;'
        );
        $opselect = $mform->createElement('select', $fnameop, '', $operators, ['data-unlocker-valuerow' => 'grp_' . $fnameval]);

        $mform->addGroup(
            [$fieldselect, $oplabel, $opselect, $showcelem, $removeelem],
            'grp_' . $fnamefield,
            get_string('conditiontype_profile', 'report_unlocker'),
            ['', '', '&nbsp;&nbsp;', '&nbsp;&nbsp;'],
            false
        );
        $mform->setType($fnamefield, PARAM_TEXT);
        $this->set_default($fnamefield, $currentfield);
        $mform->setType($fnameop, PARAM_ALPHA);
        $this->set_default($fnameop, $currentop);

        $valelem = $mform->createElement('text', $fnameval, '', ['size' => '30']);
        $mform->addGroup(
            [$valelem],
            'grp_' . $fnameval,
            get_string('profilevalue', 'report_unlocker'),
            [],
            false
        );
        $mform->setType($fnameval, PARAM_TEXT);
        $this->set_default($fnameval, $data['v'] ?? '');
    }

    /**
     * Renders the editable fields for a PlayerHUD condition.
     *
     * Dispatches by subtype:
     *   - level: numeric input for the minimum level.
     *   - item: item select + quantity input + operator select.
     *   - class: RPG class select.
     *   - gamification: read-only label (no editable fields).
     *
     * The subtype itself is never editable and is read from the original JSON.
     *
     * @param string $prefix Element name prefix.
     * @param int $index Condition index within the availability array.
     * @param array $data Raw condition data from the availability JSON.
     * @param array $playerhuddata Items and classes: ['items' => [id => name], 'classes' => [id => name]].
     * @param object $showcelem The pre-created advcheckbox element for the showc toggle.
     * @param object $removeelem The pre-created advcheckbox element for removal.
     * @return void
     */
    private function render_playerhud_condition(
        string $prefix,
        int $index,
        array $data,
        array $playerhuddata,
        object $showcelem,
        object $removeelem
    ): void {
        $mform   = $this->_form;
        $subtype = $data['subtype'] ?? '';
        $items   = $playerhuddata['items'];
        $classes = $playerhuddata['classes'];

        switch ($subtype) {
            case 'level':
                $fnamelevel = $prefix . '_' . $index . '_ph_level';
                $levelelem  = $mform->createElement('text', $fnamelevel, '', ['size' => '5']);
                $mform->addGroup(
                    [$levelelem, $showcelem, $removeelem],
                    'grp_' . $fnamelevel,
                    get_string('playerhudlevel', 'report_unlocker'),
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                $mform->setType($fnamelevel, PARAM_INT);
                $this->set_default($fnamelevel, $data['levelval'] ?? 1);
                break;

            case 'item':
                $fnameitemid = $prefix . '_' . $index . '_ph_itemid';
                $fnameqty    = $prefix . '_' . $index . '_ph_itemqty';
                $fnameop     = $prefix . '_' . $index . '_ph_itemop';

                $itemopts = empty($items)
                    ? [0 => get_string('playerhudnoitems', 'report_unlocker')]
                    : $items;

                if (!empty($data['itemid']) && !isset($itemopts[$data['itemid']])) {
                    $itemopts[$data['itemid']] = get_string(
                        'playerhuditemnotfound',
                        'report_unlocker',
                        $data['itemid']
                    );
                }

                $itopts = [
                    '>=' => get_string('itemop_gte', 'report_unlocker'),
                    '>'  => get_string('itemop_gt', 'report_unlocker'),
                    '<'  => get_string('itemop_lt', 'report_unlocker'),
                    '='  => get_string('itemop_eq', 'report_unlocker'),
                ];

                $itemselect = $mform->createElement('select', $fnameitemid, '', self::html_labels($itemopts));
                $qtylabel   = $mform->createElement(
                    'static',
                    'lbl_qty_' . $prefix . '_' . $index,
                    '',
                    '&nbsp;&nbsp;' . get_string('playerhuditemqty', 'report_unlocker') . ':&nbsp;'
                );
                $qtyelem    = $mform->createElement('text', $fnameqty, '', ['size' => '4']);
                $opselect   = $mform->createElement('select', $fnameop, '', $itopts);

                $mform->addGroup(
                    [$itemselect, $qtylabel, $qtyelem, $opselect, $showcelem, $removeelem],
                    'grp_' . $fnameitemid,
                    get_string('playerhuditem', 'report_unlocker'),
                    ['', '', '&nbsp;&nbsp;', '&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                $mform->setType($fnameitemid, PARAM_INT);
                $this->set_default($fnameitemid, $data['itemid'] ?? 0);
                $mform->setType($fnameqty, PARAM_INT);
                $this->set_default($fnameqty, $data['itemqty'] ?? 1);
                $mform->setType($fnameop, PARAM_RAW);
                $this->set_default($fnameop, $data['itemop'] ?? '>=');
                break;

            case 'class':
                $fnameclassid = $prefix . '_' . $index . '_ph_classid';

                $classopts = empty($classes)
                    ? [0 => get_string('playerhudnoclasses', 'report_unlocker')]
                    : $classes;

                if (!empty($data['classid']) && !isset($classopts[$data['classid']])) {
                    $classopts[$data['classid']] = get_string(
                        'playerhudclassnotfound',
                        'report_unlocker',
                        $data['classid']
                    );
                }

                $classselect = $mform->createElement('select', $fnameclassid, '', self::html_labels($classopts));
                $mform->addGroup(
                    [$classselect, $showcelem, $removeelem],
                    'grp_' . $fnameclassid,
                    get_string('playerhudclass', 'report_unlocker'),
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                $mform->setType($fnameclassid, PARAM_INT);
                $this->set_default($fnameclassid, $data['classid'] ?? 0);
                break;

            case 'gamification':
                $staticelem = $mform->createElement(
                    'static',
                    'ph_info_' . $prefix . '_' . $index,
                    '',
                    get_string('playerhudgamification', 'report_unlocker')
                );
                $mform->addGroup(
                    [$staticelem, $showcelem, $removeelem],
                    'grp_phinfo_' . $prefix . '_' . $index,
                    get_string('conditiontype_playerhud', 'report_unlocker'),
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                break;

            default:
                $staticelem = $mform->createElement(
                    'static',
                    'ph_info_' . $prefix . '_' . $index,
                    '',
                    get_string('conditionreadonly', 'report_unlocker')
                );
                $mform->addGroup(
                    [$staticelem, $showcelem, $removeelem],
                    'grp_phinfo_' . $prefix . '_' . $index,
                    get_string('conditiontype_playerhud', 'report_unlocker'),
                    ['&nbsp;&nbsp;', '&nbsp;&nbsp;'],
                    false
                );
                break;
        }
    }

    /**
     * Renders the operator selector row for an entry (activity or section).
     *
     * Shows a single select with the four availability operator combinations
     * corresponding to the JSON 'op' field: '&' (all), '|' (any), '!&' (not all),
     * '!|' (not any). For ops that use a global show flag ('|' and '!&'), a
     * visibility checkbox is also rendered; it is hidden for per-condition ops.
     *
     * @param string $prefix Element name prefix: 'mod_{cmid}' or 'sec_{sectionid}'.
     * @param string $op Current operator value read from the availability JSON.
     * @param bool $show Current global show value (used when op is '|' or '!&').
     * @return void
     */
    private function render_op_row(string $prefix, string $op, bool $show): void {
        // The show checkboxes follow the operator through report_unlocker/toggles instead of hideIf():
        // the core form dependency manager checks every rule against the whole page on load, which took
        // several seconds on courses with hundreds of restricted activities.
        $mform    = $this->_form;
        $fname    = $prefix . '_op';
        $showname = $prefix . '_show';
        $validop  = in_array($op, ['&', '|', '!&', '!|'], true) ? $op : '&';

        $opts = [
            '&'  => get_string('entryop_and', 'report_unlocker'),
            '|'  => get_string('entryop_or', 'report_unlocker'),
            '!&' => get_string('entryop_nand', 'report_unlocker'),
            '!|' => get_string('entryop_nor', 'report_unlocker'),
        ];

        $showelem   = $mform->createElement(
            'advcheckbox',
            $showname,
            '',
            get_string('showcondition', 'report_unlocker')
        );
        $selectelem = $mform->createElement('select', $fname, '', $opts, ['data-unlocker-entryop' => $prefix]);
        $suffixelem = $mform->createElement(
            'static',
            'sfx_op_' . $prefix,
            '',
            '&nbsp;' . get_string('entryop_suffix', 'report_unlocker')
        );

        $mform->addGroup(
            [$showelem, $selectelem, $suffixelem],
            'grp_op_' . $prefix,
            get_string('entryop_label', 'report_unlocker'),
            ['&nbsp;&nbsp;', ''],
            false
        );
        $mform->setType($fname, PARAM_RAW);
        $this->set_default($fname, $validop);
        $mform->setType($showname, PARAM_INT);
        $this->set_default($showname, (int) $show);
    }
}
