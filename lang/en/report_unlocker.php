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
 * English strings for report_unlocker.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activitynotfound'] = 'Activity not found (#{$a})';
$string['ai_action_delete'] = 'Remove';
$string['ai_action_update'] = 'Update';
$string['ai_assistant'] = 'AI Assistant';
$string['ai_changes_outdated'] = 'The restrictions changed after this preview was made, so nothing was applied. Ask the assistant again.';
$string['ai_col_action'] = 'Action';
$string['ai_col_activity'] = 'Activity / Section';
$string['ai_col_condition'] = 'Current condition';
$string['ai_col_condtype'] = 'Type';
$string['ai_col_newvalue'] = 'New value';
$string['ai_col_section'] = 'Section';
$string['ai_confirm'] = 'Apply changes';
$string['ai_disabledincourse'] = 'The AI tools are turned off in this course.';
$string['ai_empty_message'] = 'Please enter a message before sending.';
$string['ai_input_placeholder'] = 'Describe the changes you want to make to the restrictions...';
$string['ai_invalid_changes'] = 'Invalid change data received.';
$string['ai_labelvalue'] = '{$a->label}: {$a->value}';
$string['ai_modal_title'] = 'AI Restriction Assistant';
$string['ai_no_changes'] = 'The AI did not identify any changes to propose.';
$string['ai_no_conditions'] = 'This course has no restrictions to manage.';
$string['ai_parse_failed'] = 'The AI response could not be interpreted. Please try again.';
$string['ai_policy_notrecorded'] = 'Your acceptance of the AI usage policy could not be confirmed. Please try again.';
$string['ai_preview_title'] = 'Proposed changes';
$string['ai_privacy_notice'] = 'What you type here and the course restrictions (activity and section names, dates, groups, grades) are sent to the AI provider configured for your site. Profile field values are not sent. Do not include personal data of students.';
$string['ai_request_failed'] = 'The AI request failed. Please try again.';
$string['ai_send'] = 'Send';
$string['ai_usage'] = 'Restriction assistant - {$a}';
$string['allsections'] = 'All sections';
$string['alltypes'] = 'All types';
$string['anygroup'] = 'Any group';
$string['changedsinceopened'] = 'Your other changes were saved, but the restrictions of these activities or sections changed after you opened this page, so they were left as they are: {$a}. Review them and save again.';
$string['clearfilters'] = 'Clear filters';
$string['close'] = 'Close';
$string['completionself'] = 'This activity itself';
$string['completionstate'] = 'Expected state';
$string['completionstate_complete'] = 'Completed';
$string['completionstate_complete_fail'] = 'Completed with failing grade';
$string['completionstate_complete_pass'] = 'Completed with passing grade';
$string['completionstate_incomplete'] = 'Not completed';
$string['conditionreadonly'] = 'This restriction type cannot be edited here. Use the activity or section settings to modify it.';
$string['conditiontype_completion'] = 'Completion';
$string['conditiontype_date'] = 'Date';
$string['conditiontype_grade'] = 'Grade';
$string['conditiontype_group'] = 'Group';
$string['conditiontype_grouping'] = 'Grouping';
$string['conditiontype_nested'] = 'Nested restriction group';
$string['conditiontype_playerhud'] = 'PlayerHUD';
$string['conditiontype_profile'] = 'User profile';
$string['conditiontype_unknownname'] = 'Unknown ({$a})';
$string['dateafter'] = 'Allow from';
$string['datebefore'] = 'Restrict until';
$string['entrylocked'] = 'Your role does not allow changing these restrictions.';
$string['entryop_and'] = 'must match all';
$string['entryop_label'] = 'Student';
$string['entryop_nand'] = 'must not match all';
$string['entryop_nor'] = 'must not match any';
$string['entryop_or'] = 'must match any';
$string['entryop_suffix'] = 'of the following:';
$string['error_aipolicy'] = 'You have not accepted this site\'s AI usage policy yet. Reload the page and accept it to use the AI features.';
$string['error_completionself'] = 'An activity cannot depend on its own completion. Choose another activity or remove this restriction.';
$string['error_gradeself'] = 'An activity cannot require a grade in itself: no student could open it to earn that grade. Choose another grade item or remove this restriction.';
$string['filterbysection'] = 'Filter by section';
$string['filterbytype'] = 'Filter by type';
$string['gradeitemnotfound'] = 'Grade item not found (#{$a})';
$string['gradeitemself'] = 'This activity itself ({$a})';
$string['grademax'] = 'Maximum (%)';
$string['grademin'] = 'Minimum (%)';
$string['groupingnotfound'] = 'Grouping not found (#{$a})';
$string['groupnotfound'] = 'Group not found (#{$a})';
$string['heading_modules'] = 'Activities and Resources';
$string['heading_sections'] = 'Sections';
$string['itemop_eq'] = 'Exactly (=)';
$string['itemop_gt'] = 'More than (>)';
$string['itemop_gte'] = 'At least (≥)';
$string['itemop_lt'] = 'Less than (<)';
$string['nestedgroup_editlink'] = 'Edit in activity settings ↗';
$string['nocompletionactivities'] = 'No activities with completion tracking';
$string['nodateconditions'] = 'No access restrictions were found in this course.';
$string['nodateconditions_filtered'] = 'No access restrictions match the current filter.';
$string['nogradeitems'] = 'No grade items available';
$string['op_contains'] = 'Contains';
$string['op_doesnotcontain'] = 'Does not contain';
$string['op_endswith'] = 'Ends with';
$string['op_isempty'] = 'Is empty';
$string['op_isequalto'] = 'Is equal to';
$string['op_isnotempty'] = 'Is not empty';
$string['op_startswith'] = 'Starts with';
$string['playerhudclass'] = 'PlayerHUD (RPG class)';
$string['playerhudclassnotfound'] = 'Class not found (#{$a})';
$string['playerhudgamification'] = 'Gamification enabled';
$string['playerhuditem'] = 'PlayerHUD (Item)';
$string['playerhuditemdisabled'] = '{$a} (disabled)';
$string['playerhuditemnotfound'] = 'Item not found (#{$a})';
$string['playerhuditemqty'] = 'Quantity';
$string['playerhudlevel'] = 'PlayerHUD (Minimum level)';
$string['playerhudnoclasses'] = 'No classes available';
$string['playerhudnoitems'] = 'No items available';
$string['pluginname'] = 'Unlocker — Access Restrictions';
$string['privacy:metadata'] = 'The Unlocker report does not store any personal data. It only reads and updates access conditions stored in existing course structure tables.';
$string['profilecustomfields'] = 'Custom profile fields';
$string['profilefieldnotfound'] = 'Profile field not found ({$a})';
$string['profilestandardfields'] = 'Standard user fields';
$string['profilevalue'] = 'Value';
$string['removeallnoneeditable'] = 'None of the visible restrictions can be removed: you may not change these activities or sections.';
$string['removeallvisible'] = 'Remove all visible';
$string['removeallvisibleconfirm'] = 'Mark {count} visible restriction(s) for removal and save all changes?';
$string['removecondition'] = 'Remove this restriction';
$string['saveall'] = 'Save all changes';
$string['savedsuccessfully'] = 'Access conditions updated successfully.';
$string['search'] = 'Search';
$string['searchplaceholder'] = 'Search by activity name...';
$string['section'] = 'Section {$a}';
$string['showcondition'] = 'Show to student';
$string['unlocker:editconditions'] = 'Edit access conditions in bulk';
$string['unlocker:view'] = 'View the Unlocker report';
$string['viewonly'] = 'You can view these restrictions, but you do not have permission to change them.';
