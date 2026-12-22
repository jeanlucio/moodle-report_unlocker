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
 * AI assistant for bulk restriction management in report_unlocker.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\ai;

use report_unlocker\local\ai_updates;
use report_unlocker\local\conditions;
use report_unlocker\local\text;

/**
 * Processes a natural-language teacher request, calls the AI provider,
 * and returns a structured preview of proposed condition changes.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assistant {
    /** @var string Placeholder sent to the AI instead of a profile condition's comparison value. */
    public const HIDDEN_VALUE = '[hidden]';

    /** @var int The course ID. */
    private int $courseid;

    /** @var array Module entries from conditions::get_module_conditions() the user may change. */
    private array $modules;

    /** @var array Section entries from conditions::get_section_conditions() the user may change. */
    private array $sections;

    /** @var array|null Profile field labels keyed by "sf:shortname" or "cf:shortname", loaded on first use. */
    private ?array $profilelabels = null;

    /** @var array Completion state values mapped to their label string. */
    private const COMPLETION_STATES = [
        0 => 'completionstate_incomplete',
        1 => 'completionstate_complete',
        2 => 'completionstate_complete_pass',
        3 => 'completionstate_complete_fail',
    ];

    /** @var array PlayerHUD item comparisons mapped to their label string. */
    private const ITEM_OPS = ['>=' => 'itemop_gte', '>' => 'itemop_gt', '<' => 'itemop_lt', '=' => 'itemop_eq'];

    /** @var array PlayerHUD subtypes mapped to their label string. */
    private const PLAYERHUD_SUBTYPES = [
        'level'        => 'playerhudlevel',
        'item'         => 'playerhuditem',
        'class'        => 'playerhudclass',
        'gamification' => 'playerhudgamification',
    ];

    /**
     * Initialises the assistant for the given course.
     *
     * @param int $courseid Course ID.
     */
    public function __construct(int $courseid) {
        $this->courseid = $courseid;
        // Only what the user may change is sent to the AI and can appear in the preview.
        $editable = static fn(array $entry): bool => !empty($entry['editable']);
        $this->modules  = array_values(array_filter(conditions::get_module_conditions($courseid), $editable));
        $this->sections = array_values(array_filter(conditions::get_section_conditions($courseid), $editable));
    }

    /**
     * Processes the teacher's message and returns a preview or an error.
     *
     * @param string $message The teacher's natural-language request.
     * @return array With keys: success (bool), summary (string), preview (array), changes (array), error (string).
     */
    public function process(string $message): array {
        $context = $this->build_context();

        if (empty($context)) {
            return [
                'success'   => false,
                'errorcode' => 'ai_no_conditions',
                'summary'   => '',
                'preview'   => [],
                'changes'   => [],
            ];
        }

        $prompt = $this->build_prompt($message, $context);
        $coursename = get_course($this->courseid)->shortname;
        $description = get_string('ai_usage', 'report_unlocker', $coursename);
        $coursecontext = \context_course::instance($this->courseid);
        $result = service::send($prompt, $description, $coursecontext);

        if (!$result['success']) {
            return [
                'success'   => false,
                'errorcode' => 'ai_request_failed',
                'summary'   => '',
                'preview'   => [],
                'changes'   => [],
            ];
        }

        try {
            [$summary, $changes] = $this->parse_response($result['data']);
        } catch (\Throwable $e) {
            return [
                'success'   => false,
                'errorcode' => 'ai_parse_failed',
                'summary'   => '',
                'preview'   => [],
                'changes'   => [],
            ];
        }

        $preview = $this->build_preview($changes);
        // The changes sent back for confirmation are exactly the previewed ones.
        $confirmed = array_map(static function (array $row): array {
            $change = [
                'target'          => $row['target'],
                'id'              => $row['id'],
                'condition_index' => $row['condition_index'],
                'action'          => $row['action'],
                'fingerprint'     => $row['fingerprint'],
            ];
            if ($row['action'] === 'update') {
                $change['updates'] = $row['updates'];
            }
            return $change;
        }, $preview);

        return [
            'success'  => true,
            'summary'  => $summary,
            'preview'  => $preview,
            'changes'  => $confirmed,
            'error'    => '',
        ];
    }

    /**
     * Builds a compact JSON-serialisable context of all course restrictions.
     *
     * @return array
     */
    private function build_context(): array {
        $items = [];

        foreach ($this->modules as $mod) {
            $item = [
                'target'     => 'module',
                'id'         => $mod['id'],
                'name'       => $mod['name'],
                'section'    => $mod['sectionnum'],
                'conditions' => [],
            ];
            foreach ($mod['conditions'] as $cond) {
                $item['conditions'][] = $this->compact_condition($cond);
            }
            $items[] = $item;
        }

        foreach ($this->sections as $sec) {
            $item = [
                'target'     => 'section',
                'id'         => $sec['id'],
                'name'       => $sec['name'],
                'section'    => $sec['sectionnum'],
                'conditions' => [],
            ];
            foreach ($sec['conditions'] as $cond) {
                $item['conditions'][] = $this->compact_condition($cond);
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * Returns a compact array representation of a single condition for the AI context.
     *
     * @param array $cond Condition entry from conditions::parse_all().
     * @return array
     */
    private function compact_condition(array $cond): array {
        $compact = [
            'index' => $cond['index'],
            'type'  => $cond['type'],
        ];

        $data = $cond['data'];

        switch ($cond['type']) {
            case 'date':
                $compact['direction'] = $data['d'] ?? 'from';
                $compact['timestamp'] = $data['t'] ?? 0;
                $compact['readable']  = userdate((int) ($data['t'] ?? 0), get_string('strftimedatetimeshort', 'langconfig'));
                break;

            case 'group':
                $compact['group_id'] = $data['id'] ?? 0;
                break;

            case 'grouping':
                $compact['grouping_id'] = $data['id'] ?? 0;
                break;

            case 'grade':
                $compact['grade_item_id'] = $data['id'] ?? 0;
                if (isset($data['min'])) {
                    $compact['min'] = $data['min'];
                }
                if (isset($data['max'])) {
                    $compact['max'] = $data['max'];
                }
                break;

            case 'completion':
                $compact['cm_id']  = $data['cm'] ?? 0;
                $compact['status'] = $data['e'] ?? 1;
                break;

            case 'profile':
                $compact['field']    = isset($data['sf']) ? 'sf:' . $data['sf'] : 'cf:' . ($data['cf'] ?? '');
                $compact['operator'] = $data['op'] ?? '';
                // The value often identifies one student (an e-mail, an ID number), so it never
                // leaves the site. The AI does not need it, and ai_updates::clean() drops any
                // attempt to change it, so the stored value is always kept.
                $compact['value']    = self::HIDDEN_VALUE;
                break;

            case 'playerhud':
                $compact['subtype'] = $data['subtype'] ?? '';
                if (isset($data['levelval'])) {
                    $compact['levelval'] = $data['levelval'];
                }
                if (isset($data['itemid'])) {
                    $compact['item_id'] = $data['itemid'];
                    $compact['item_qty'] = $data['itemqty'] ?? 1;
                    $compact['item_op']  = $data['itemop'] ?? '>=';
                }
                if (isset($data['classid'])) {
                    $compact['class_id'] = $data['classid'];
                }
                break;

            case 'nested':
                $compact['child_count'] = count($data['c'] ?? []);
                break;
        }

        return $compact;
    }

    /**
     * Builds the full prompt to send to the AI.
     *
     * @param string $message Teacher's request.
     * @param array $context Compact context array.
     * @return string
     */
    private function build_prompt(string $message, array $context): string {
        $contextjson = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $outputformat = json_encode([
            'summary' => 'Short human-readable summary of what will change (in the same language as the teacher request)',
            'changes' => [
                ['target' => 'module or section', 'id' => 'integer id', 'condition_index' => 'integer', 'action' => 'delete'],
                [
                    'target' => 'module',
                    'id' => 45,
                    'condition_index' => 1,
                    'action' => 'update',
                    'updates' => ['datetime' => '2026-06-30 15:40'],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $now = new \DateTime('now', \core_date::get_user_timezone_object());
        $nowline = 'Current date and time: ' . $now->format('Y-m-d H:i')
            . ' (timezone ' . \core_date::get_user_timezone() . ').'
            . ' Resolve every date the teacher mentions relative to this moment, in this timezone.';

        $rules = implode("\n", [
            '- Only propose changes to conditions that exist in the context.',
            '- Use "delete" to remove a condition entirely.',
            '- Use "update" with an "updates" object to change specific fields of a condition.',
            '- For date conditions, set "datetime" to the new local date and time as "YYYY-MM-DD HH:MM"'
                . ' (24-hour). Never output a Unix timestamp. Field "d" is ">=" (from) or "<" (until).',
            '- Ids (group, grouping, grade item, course module, PlayerHUD item and class) must be ids that already'
                . ' appear in the context. Never invent an id: changes to an id that is not an item of the course'
                . ' are discarded.',
            '- For grade conditions: fields are "id" (grade item id), "min" (float or null), "max" (float or null).'
                . ' Bounds are percentages from 0 to 100, and "min" must be lower than "max".',
            '- For group conditions: field "id" is the group id.',
            '- For grouping conditions: field "id" is the grouping id.',
            '- For completion conditions: field "cm" is the course module id, field "e" is the status integer'
                . ' (0 not complete, 1 complete, 2 complete with pass grade, 3 complete with fail grade).',
            '- For profile conditions: field "op" is one of "contains", "doesnotcontain", "isequalto",'
                . ' "startswith", "endswith", "isempty", "isnotempty". The comparison "value" is hidden for'
                . ' privacy and cannot be changed here, so an operator that compares a value cannot become'
                . ' "isempty" or "isnotempty", nor the other way round.',
            '- For playerhud conditions: subtype "level" has "levelval"; subtype "item" has "itemid", "itemqty"'
                . ' (integers) and "itemop" (">=", ">", "<" or "="); subtype "class" has "classid".',
            '- Do NOT propose changes to "nested" type conditions — they cannot be edited here.',
            '- If the teacher request is ambiguous, propose nothing and explain in "summary".',
            '- Reply ONLY with a valid JSON object. No markdown, no code fences, no extra text.',
        ]);

        return implode("\n\n", [
            'You are a Moodle course assistant helping a teacher manage activity access restrictions.',
            'Below is the full list of current restrictions in the course (JSON):',
            $contextjson,
            $nowline,
            'Teacher request: "' . $message . '"',
            'Reply ONLY with a valid JSON object in this exact format:',
            $outputformat,
            'Rules:',
            $rules,
        ]);
    }

    /**
     * Parses the AI text response into a summary string and a changes array.
     *
     * @param string $responsetext Raw text from the AI provider.
     * @return array [string $summary, array $changes]
     * @throws \moodle_exception If the response cannot be parsed.
     */
    private function parse_response(string $responsetext): array {
        $cleaned = preg_replace('/^\x60\x60\x60(?:json)?\s*/im', '', $responsetext);
        $cleaned = preg_replace('/\x60\x60\x60\s*$/m', '', $cleaned);
        $cleaned = trim($cleaned);

        $decoded = json_decode($cleaned, true);
        if ($decoded === null || !is_array($decoded)) {
            throw new \moodle_exception('ai_parse_failed', 'report_unlocker');
        }

        // The model may answer with valid JSON of another shape: take only the expected types.
        $summary = is_string($decoded['summary'] ?? null) ? $decoded['summary'] : '';
        $rawchanges = is_array($decoded['changes'] ?? null) ? $decoded['changes'] : [];
        $changes = [];

        foreach ($rawchanges as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $target = $raw['target'] ?? '';
            $id     = self::to_int($raw['id'] ?? 0);
            $index  = self::to_int($raw['condition_index'] ?? 0);
            $action = $raw['action'] ?? '';

            if ($index === null || !in_array($target, ['module', 'section'], true)) {
                continue;
            }
            if ($id <= 0) {
                continue;
            }
            if (!in_array($action, ['delete', 'update'], true)) {
                continue;
            }
            if ($action === 'update' && (empty($raw['updates']) || !is_array($raw['updates']))) {
                continue;
            }

            $change = [
                'target'          => $target,
                'id'              => $id,
                'condition_index' => $index,
                'action'          => $action,
            ];
            if ($action === 'update') {
                $updates = $raw['updates'];
                // Convert the AI's human date into a Unix timestamp server-side, so the
                // model never has to compute an epoch. An unparseable date drops the change.
                if (isset($updates['datetime'])) {
                    $datetime = $updates['datetime'];
                    $timestamp = is_string($datetime) ? $this->datetime_to_timestamp($datetime) : null;
                    unset($updates['datetime']);
                    if ($timestamp === null) {
                        continue;
                    }
                    $updates['t'] = $timestamp;
                }
                $change['updates'] = $updates;
            }
            $changes[] = $change;
        }

        return [$summary, $changes];
    }

    /**
     * Reads an integer from decoded JSON, without PHP's casts (an array would become 1).
     *
     * @param mixed $value The decoded value.
     * @return int|null The integer, or null when the value is not an integer or a string of digits.
     */
    public static function to_int(mixed $value): ?int {
        if (is_int($value)) {
            return $value;
        }
        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * Converts an "YYYY-MM-DD HH:MM" local date string into a Unix timestamp.
     *
     * The value is interpreted in the current user's timezone. Date-only values
     * ("YYYY-MM-DD") are accepted and treated as midnight. Anything that does not
     * match exactly returns null so a malformed AI date is never persisted.
     *
     * @param string $value The local date string produced by the AI.
     * @return int|null The Unix timestamp, or null when the value is invalid.
     */
    private function datetime_to_timestamp(string $value): ?int {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $timezone = \core_date::get_user_timezone_object();
        foreach (['Y-m-d H:i', 'Y-m-d H:i:s', 'Y-m-d'] as $format) {
            $datetime = \DateTime::createFromFormat('!' . $format, $value, $timezone);
            if ($datetime !== false && $datetime->format($format) === $value) {
                return $datetime->getTimestamp();
            }
        }
        return null;
    }

    /**
     * Builds the preview rows shown to the teacher before confirmation.
     *
     * Each row contains display information about what will change.
     *
     * @param array $changes Parsed changes array from parse_response().
     * @return array List of preview rows.
     */
    private function build_preview(array $changes): array {
        $modindex = [];
        foreach ($this->modules as $mod) {
            $modindex[$mod['id']] = $mod;
        }
        $secindex = [];
        foreach ($this->sections as $sec) {
            $secindex[$sec['id']] = $sec;
        }

        $validator     = ai_updates::for_course($this->courseid);
        $coursecontext = \context_course::instance($this->courseid);
        $modinfo       = get_fast_modinfo($this->courseid);
        $course    = $modinfo->get_course();
        $sectionnames = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $sectionnames[(int) $section->section] = get_section_name($course, $section);
        }

        $rows = [];
        foreach ($changes as $change) {
            $target = $change['target'];
            $id     = $change['id'];
            $index  = $change['condition_index'];

            $entry = $target === 'module' ? ($modindex[$id] ?? null) : ($secindex[$id] ?? null);
            if ($entry === null) {
                continue;
            }

            $condentry = null;
            foreach ($entry['conditions'] as $c) {
                if ($c['index'] === $index) {
                    $condentry = $c;
                    break;
                }
            }
            if ($condentry === null) {
                continue;
            }

            $updates = [];
            if ($change['action'] === 'update') {
                $updates = $validator->clean($condentry, $change['updates'] ?? [], $target === 'module' ? $id : 0);
                if (empty($updates)) {
                    continue;
                }
            }

            $sectionnum  = $entry['sectionnum'];
            // The section name comes formatted, as HTML; the preview is plain text.
            $sectionname = text::plain_string(
                $sectionnames[$sectionnum] ?? get_string('section', 'report_unlocker', $sectionnum),
                $coursecontext
            );

            $rows[] = [
                'target'          => $target,
                'id'              => $id,
                'condition_index' => $index,
                'action'          => $change['action'],
                'fingerprint'     => conditions::fingerprint($condentry),
                'entry_name'      => text::plain_string($entry['name'], $coursecontext),
                'section_num'     => $sectionnum,
                'section_name'    => $sectionname,
                'cond_label'      => conditions::type_label((string) $condentry['type']),
                'cond_summary'    => $this->describe_condition($condentry, $validator),
                'new_summary'     => $change['action'] === 'update'
                    ? $this->describe_updates($condentry, $updates, $validator)
                    : '',
                'updates'         => $updates,
            ];
        }

        return $rows;
    }

    /**
     * Returns a short human-readable description of a condition for the preview table.
     *
     * @param array $cond Condition entry.
     * @param ai_updates $validator Validator for the course, which knows the names of its items.
     * @return string
     */
    private function describe_condition(array $cond, ai_updates $validator): string {
        $data = $cond['data'];

        switch ($cond['type']) {
            case 'date':
                return $this->describe_date((string) ($data['d'] ?? '>='), (int) ($data['t'] ?? 0));

            case 'group':
            case 'grouping':
                return self::label_value(
                    get_string('conditiontype_' . $cond['type'], 'report_unlocker'),
                    $this->describe_id($validator, $cond['type'], 'id', (int) ($data['id'] ?? 0))
                );

            case 'grade':
                $desc = self::label_value(
                    get_string('conditiontype_grade', 'report_unlocker'),
                    $this->describe_id($validator, 'grade', 'id', (int) ($data['id'] ?? 0))
                );
                if (isset($data['min'])) {
                    $desc .= ' ≥' . $data['min'] . '%';
                }
                if (isset($data['max'])) {
                    $desc .= ' <' . $data['max'] . '%';
                }
                return $desc;

            case 'completion':
                return self::label_value(
                    get_string('conditiontype_completion', 'report_unlocker'),
                    $this->describe_id($validator, 'completion', 'cm', (int) ($data['cm'] ?? 0))
                );

            case 'profile':
                $key = isset($data['sf']) ? 'sf:' . $data['sf'] : 'cf:' . ($data['cf'] ?? '');
                return self::label_value(
                    get_string('conditiontype_profile', 'report_unlocker'),
                    $this->get_profile_labels()[$key] ?? substr($key, 3)
                );

            case 'playerhud':
                $subtype = (string) ($data['subtype'] ?? '');
                $label   = isset(self::PLAYERHUD_SUBTYPES[$subtype])
                    ? get_string(self::PLAYERHUD_SUBTYPES[$subtype], 'report_unlocker')
                    : get_string('conditiontype_playerhud', 'report_unlocker');
                foreach (['itemid', 'classid'] as $field) {
                    if (isset($data[$field])) {
                        return self::label_value($label, $this->describe_id($validator, 'playerhud', $field, (int) $data[$field]));
                    }
                }
                if (isset($data['levelval'])) {
                    return self::label_value($label, (string) (int) $data['levelval']);
                }
                return $label;

            case 'nested':
                return get_string('conditiontype_nested', 'report_unlocker');

            default:
                return conditions::type_label((string) $cond['type']);
        }
    }

    /**
     * Returns a short human-readable description of the proposed new value for an update.
     *
     * Date conditions render the resulting direction and date/time; other fields are listed with
     * the labels the report form uses and the name of the item an id refers to, so the teacher can
     * verify the change before applying.
     *
     * @param array $cond The current condition entry.
     * @param array $updates The proposed updates (already normalised, dates as "t").
     * @param ai_updates $validator Validator for the course, which knows the names of its items.
     * @return string
     */
    private function describe_updates(array $cond, array $updates, ai_updates $validator): string {
        if (empty($updates)) {
            return '';
        }

        if ($cond['type'] === 'date') {
            return $this->describe_date(
                (string) ($updates['d'] ?? $cond['data']['d'] ?? '>='),
                (int) ($updates['t'] ?? $cond['data']['t'] ?? 0)
            );
        }

        $bits = [];
        foreach ($updates as $field => $value) {
            $bits[] = $this->describe_field($cond['type'], (string) $field, $value, $validator);
        }
        return implode(', ', $bits);
    }

    /**
     * Describes one proposed field value with the label the report form shows for it.
     *
     * @param string $type Condition type.
     * @param string $field Field name.
     * @param mixed $value The proposed value; null removes the field.
     * @param ai_updates $validator Validator for the course, which knows the names of its items.
     * @return string
     */
    private function describe_field(string $type, string $field, $value, ai_updates $validator): string {
        // Operators read on their own ("Does not contain", "At least (≥)").
        if ($type === 'profile' && $field === 'op') {
            return get_string('op_' . $value, 'report_unlocker');
        }
        if ($type === 'playerhud' && $field === 'itemop' && isset(self::ITEM_OPS[$value])) {
            return get_string(self::ITEM_OPS[$value], 'report_unlocker');
        }

        $labels = [
            'group'      => ['id' => ['conditiontype_group', 'report_unlocker']],
            'grouping'   => ['id' => ['conditiontype_grouping', 'report_unlocker']],
            'grade'      => [
                'id'  => ['conditiontype_grade', 'report_unlocker'],
                'min' => ['grademin', 'report_unlocker'],
                'max' => ['grademax', 'report_unlocker'],
            ],
            'completion' => [
                'cm' => ['label_cm', 'availability_completion'],
                'e'  => ['completionstate', 'report_unlocker'],
            ],
            'playerhud'  => [
                'levelval' => ['playerhudlevel', 'report_unlocker'],
                'itemid'   => ['playerhuditem', 'report_unlocker'],
                'itemqty'  => ['playerhuditemqty', 'report_unlocker'],
                'classid'  => ['playerhudclass', 'report_unlocker'],
            ],
        ];
        $label = isset($labels[$type][$field]) ? get_string(...$labels[$type][$field]) : $field;

        if ($value === null) {
            $text = get_string('none');
        } else if ($type === 'completion' && $field === 'e' && isset(self::COMPLETION_STATES[$value])) {
            $text = get_string(self::COMPLETION_STATES[$value], 'report_unlocker');
        } else if (is_int($value) && $validator->get_name($type, $field, $value) !== null) {
            $text = $this->describe_id($validator, $type, $field, $value);
        } else {
            $text = (string) $value;
        }
        return self::label_value($label, $text);
    }

    /**
     * Joins a label and its value for the preview.
     *
     * @param string $label The label.
     * @param string $value The value.
     * @return string
     */
    private static function label_value(string $label, string $value): string {
        return get_string('ai_labelvalue', 'report_unlocker', (object) ['label' => $label, 'value' => $value]);
    }

    /**
     * Returns the labels of the profile fields, as the report form shows them.
     *
     * @return array Map of "sf:shortname" or "cf:shortname" => label.
     */
    private function get_profile_labels(): array {
        if ($this->profilelabels === null) {
            $this->profilelabels = array_merge(...array_values(conditions::get_profile_fields()));
        }
        return $this->profilelabels;
    }

    /**
     * Describes a date condition: its direction and its date and time.
     *
     * @param string $direction The stored direction, ">=" (from) or "<" (until).
     * @param int $time The timestamp.
     * @return string
     */
    private function describe_date(string $direction, int $time): string {
        $label = $direction === '<'
            ? get_string('datebefore', 'report_unlocker')
            : get_string('dateafter', 'report_unlocker');
        return self::label_value($label, userdate($time, get_string('strftimedatetimeshort', 'langconfig')));
    }

    /**
     * Describes the course item an id field refers to by its name, keeping the id.
     *
     * @param ai_updates $validator Validator for the course, which knows the names of its items.
     * @param string $type Condition type.
     * @param string $field Field name.
     * @param int $id The id.
     * @return string The name and the id, or only the id when the item is not in the course.
     */
    private function describe_id(ai_updates $validator, string $type, string $field, int $id): string {
        if ($type === 'completion' && $id === \availability_completion\condition::OPTION_PREVIOUS) {
            return get_string('option_previous', 'availability_completion');
        }
        $name = $validator->get_name($type, $field, $id);
        if ($name === null) {
            return '#' . $id;
        }
        return $name . ' (#' . $id . ')';
    }
}
