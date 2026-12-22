@mod @mod_teamready @javascript @accessibility
Feature: Team readiness pages meet accessibility standards
  In order to take part whatever my abilities
  As a student or teacher
  I need every page to work with assistive technology

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Hana      | Lee      |
      | ana      | Ana       | Silva    |
      | eli      | Eli       | Novak    |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
      | ana     | C1     | student        |
      | eli     | C1     | student        |
    And the following "groups" exist:
      | name  | course | idnumber |
      | Alder | C1     | G1       |
    And the following "group members" exist:
      | user | group |
      | ana  | G1    |
    And the following "activities" exist:
      | activity  | name        | course | idnumber |
      | teamready | Readiness 1 | C1     | tr1      |
    And the following "mod_teamready > question sets" exist:
      | teamready   | number |
      | Readiness 1 | 2      |

  Scenario: The teacher's pages before the test
    When I am on the "Readiness 1" "teamready activity" page logged in as teacher
    Then the page should meet accessibility standards
    And I navigate to "Questions" in current page administration
    And the page should meet accessibility standards
    And I navigate to "Teams" in current page administration
    And the page should meet accessibility standards

  Scenario: The individual test
    Given the following "mod_teamready > phases" exist:
      | teamready   | phase      |
      | Readiness 1 | individual |
    When I am on the "Readiness 1" "teamready activity" page logged in as ana
    And I press "Start"
    Then the page should meet accessibility standards

  Scenario: The scratch card, the appeals and the results
    Given the following "mod_teamready > phases" exist:
      | teamready   | phase |
      | Readiness 1 | team  |
    And the following "mod_teamready > scratches" exist:
      | teamready   | user | question | option |
      | Readiness 1 | ana  | 1        | B      |
      | Readiness 1 | ana  | 1        | A      |
    When I am on the "Readiness 1" "teamready activity" page logged in as ana
    And I click on "Scratch C, Question 2" "button"
    Then the page should meet accessibility standards
    And the following "mod_teamready > phases" exist:
      | teamready   | phase   |
      | Readiness 1 | appeals |
    And I reload the page
    And I click on "Appeal this question" "text" in the "Question 1" "mod_teamready > Question"
    And I set the field with xpath "//textarea[@id='mod-teamready-reason1']" to "Page 12 says otherwise."
    And the page should meet accessibility standards
    And I click on "Send the appeal" "button" in the "Question 1" "mod_teamready > Question"
    And I log out
    And I am on the "Readiness 1" "teamready activity" page logged in as teacher
    And I navigate to "Appeals" in current page administration
    And the page should meet accessibility standards
    And I am on the "Readiness 1" "mod_teamready > Results" page
    And the page should meet accessibility standards
