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
 * Text helpers.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_unlocker\local;

/**
 * Text helpers.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text {
    /**
     * Returns a stored name as plain text, with filters such as multilang applied.
     *
     * format_string() returns HTML: its "&amp;" would show literally wherever the value is escaped
     * again (a Mustache tag, JavaScript that escapes before inserting). Use this for values that
     * leave PHP as data, and format_string() for values printed as HTML.
     *
     * @param string $text The stored name.
     * @param \context $context The context the name belongs to, for the filters.
     * @return string
     */
    public static function plain_string(string $text, \context $context): string {
        $formatted = format_string($text, true, ['context' => $context]);
        return html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
