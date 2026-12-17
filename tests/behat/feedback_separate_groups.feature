@mod @mod_questionnaire
Feature: Compare my feedback scores in separate groups
  In order to keep the results of separate groups apart
  As a student
  I can only compare my scores with those of my own groups

  @javascript
  Scenario: Students are compared with their own group only
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
      | student2 | Student   | 2        | student2@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | GA       |
      | Group B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
    And the following "activities" exist:
      | activity      | name               | description                    | course | idnumber       | groupmode |
      | questionnaire | Test questionnaire | Test questionnaire description | C1     | questionnaire0 | 1         |
    And I am on the "Test questionnaire" "mod_questionnaire > questions" page logged in as "teacher1"
    And I add a "Yes/No" question and I fill the form with:
      | Question Name | Q1               |
      | Yes           | y                |
      | Question Text | Do you own a car |
    And I navigate to "Feedback" in current page administration
    And I set the field "id_feedbacksections" to "Global Feedback"
    And I set the field "id_feedbackscores" to "Yes"
    And I press "Save settings"
    And I click on "Edit" "link" in the "Global Feedback" "table_row"
    And I set the field "id_sectionlabel" to "Car owner"
    And I set the field "id_sectionheading" to "Car owner heading"
    And I press "Save changes"
    And I log out
    # A student in a group is compared with that group, and cannot ask for another one.
    When I am on the "Test questionnaire" "mod_questionnaire > view" page logged in as "student1"
    And I navigate to "Answer the questions..." in current page administration
    And I click on "Yes" "radio"
    And I press "Submit questionnaire"
    And I press "Continue"
    Then I should see "Group A" in the "table.generaltable" "css_element"
    And I should see "100%" in the "Car owner" "table_row"
    And comparing my response to questionnaire "Test questionnaire" with group "Group B" is refused
    And I log out
    # A student in no group sees only their own score.
    And I am on the "Test questionnaire" "mod_questionnaire > view" page logged in as "student2"
    And I navigate to "Answer the questions..." in current page administration
    And I click on "No" "radio"
    And I press "Submit questionnaire"
    And I press "Continue"
    And I should see "Student 2" in the "table.generaltable" "css_element"
    And I should see "0%" in the "Car owner" "table_row"
    And I should not see "All participants"
