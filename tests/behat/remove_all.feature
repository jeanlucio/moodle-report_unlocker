@report @report_unlocker @javascript
Feature: Remove all visible restrictions in the Unlocker report
  In order to bulk-remove access restrictions efficiently
  As a teacher
  I need to confirm removal of all visible conditions and see the result immediately

  Background:
    Given the following "courses" exist:
      | fullname | shortname | format |
      | Course 1 | C1        | topics |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    # Global search puts its own form in the navbar, ahead of the report form.
    And the following config values are set as admin:
      | enableglobalsearch | 1        |
      | searchengine       | simpledb |

  Scenario: Remove all visible removes the single condition and shows success message
    Given the following "activities" exist:
      | activity | name     | course | section | availability                                                            |
      | page     | Page One | C1     | 1       | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
    And I am on the "Course 1" course page logged in as "teacher1"
    And I navigate to "Reports > Unlocker — Access Restrictions" in current page administration
    When I click on "Remove all visible" "button"
    Then I should see "Mark 1 visible restriction(s) for removal and save all changes?" in the "Remove all visible" "dialogue"
    When I click on "Yes" "button" in the "Remove all visible" "dialogue"
    Then I should see "Access conditions updated successfully."
    And I should see "No access restrictions were found in this course."

  Scenario: Modal body shows the correct count of visible conditions
    Given the following "activities" exist:
      | activity | name       | course | section | availability                                                            |
      | page     | Page Alpha | C1     | 1       | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
      | page     | Page Beta  | C1     | 1       | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
    And I am on the "Course 1" course page logged in as "teacher1"
    And I navigate to "Reports > Unlocker — Access Restrictions" in current page administration
    When I click on "Remove all visible" "button"
    Then I should see "Mark 2 visible restriction(s) for removal and save all changes?" in the "Remove all visible" "dialogue"

  Scenario: Cancelling the modal leaves all conditions untouched
    Given the following "activities" exist:
      | activity | name     | course | section | availability                                                            |
      | page     | Page One | C1     | 1       | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
    And I am on the "Course 1" course page logged in as "teacher1"
    And I navigate to "Reports > Unlocker — Access Restrictions" in current page administration
    When I click on "Remove all visible" "button"
    And I click on "Cancel" "button" in the "Remove all visible" "dialogue"
    Then I should see "Page One"
    And I should see "Allow from"
    And I should not see "Access conditions updated successfully."

  Scenario: Remove all visible respects the active section filter
    Given the following "activities" exist:
      | activity | name       | course | section | availability                                                            |
      | page     | Page Alpha | C1     | 1       | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
      | page     | Page Beta  | C1     | 2       | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
    And I am on the "Course 1" course page logged in as "teacher1"
    And I navigate to "Reports > Unlocker — Access Restrictions" in current page administration
    When I set the field "Filter by section" to "1"
    And I click on "Remove all visible" "button"
    Then I should see "Mark 1 visible restriction(s) for removal and save all changes?" in the "Remove all visible" "dialogue"
    When I click on "Yes" "button" in the "Remove all visible" "dialogue"
    Then I should see "Access conditions updated successfully."
    And I should see "Page Beta"
    And ".report-unlocker-entry[data-name='page alpha']" "css_element" should not exist

  Scenario: Remove all visible respects the active type filter
    Given the following "activities" exist:
      | activity | name       | course | section | availability                                                            |
      | page     | Page Alpha | C1     | 1       | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
      | page     | Page Beta  | C1     | 1       | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
    And I am on the "Course 1" course page logged in as "teacher1"
    And I navigate to "Reports > Unlocker — Access Restrictions" in current page administration
    When I set the field "Filter by type" to "Date"
    And I click on "Remove all visible" "button"
    Then I should see "Mark 2 visible restriction(s) for removal and save all changes?" in the "Remove all visible" "dialogue"
    When I click on "Yes" "button" in the "Remove all visible" "dialogue"
    Then I should see "Access conditions updated successfully."
    And I should see "No access restrictions were found in this course."

  Scenario: Remove all visible counts only the restrictions the teacher may remove
    Given the following "activities" exist:
      | activity | name       | course | section | idnumber | availability                                                            |
      | page     | Page Alpha | C1     | 1       | alpha    | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
      | page     | Page Beta  | C1     | 1       | beta     | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
    And the following "permission overrides" exist:
      | capability                     | permission | role           | contextlevel    | reference |
      | moodle/course:manageactivities | Prohibit   | editingteacher | Activity module | alpha     |
    And I am on the "Course 1" course page logged in as "teacher1"
    And I navigate to "Reports > Unlocker — Access Restrictions" in current page administration
    When I click on "Remove all visible" "button"
    And I should see "Mark 1 visible restriction(s) for removal and save all changes?" in the "Remove all visible" "dialogue"
    And I click on "Yes" "button" in the "Remove all visible" "dialogue"
    Then I should see "Access conditions updated successfully."
    And I should see "Page Alpha"
    And ".report-unlocker-entry[data-name='page beta']" "css_element" should not exist

  Scenario: Remove all visible says so when no visible restriction may be removed
    Given the following "activities" exist:
      | activity | name       | course | section | idnumber | availability                                                            |
      | page     | Page Alpha | C1     | 1       | alpha    | {"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]} |
    And the following "permission overrides" exist:
      | capability                     | permission | role           | contextlevel    | reference |
      | moodle/course:manageactivities | Prohibit   | editingteacher | Activity module | alpha     |
    And I am on the "Course 1" course page logged in as "teacher1"
    And I navigate to "Reports > Unlocker — Access Restrictions" in current page administration
    When I click on "Remove all visible" "button"
    Then I should see "None of the visible restrictions can be removed: you may not change these activities or sections." in the "Remove all visible" "dialogue"
    And I should not see "Access conditions updated successfully."
