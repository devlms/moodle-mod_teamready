@mod @mod_teamready
Feature: A team readiness test from the first question to the gradebook
  In order to see what students know alone and together
  As a teacher
  I need to lead a class through the individual test, the team test and the appeals

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Hana      | Lee      |
      | ana      | Ana       | Silva    |
      | ben      | Ben       | Okafor   |
      | eli      | Eli       | Novak    |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
      | ana     | C1     | student        |
      | ben     | C1     | student        |
      | eli     | C1     | student        |
    And the following "groups" exist:
      | name  | course | idnumber |
      | Alder | C1     | G1       |
    And the following "group members" exist:
      | user | group |
      | ana  | G1    |
      | ben  | G1    |
    And the following "activities" exist:
      | activity  | name        | course | idnumber |
      | teamready | Readiness 1 | C1     | tr1      |

  @javascript
  Scenario: A class goes through all four phases
    Given the following "mod_teamready > question sets" exist:
      | teamready   | number |
      | Readiness 1 | 2      |
    # The teacher opens the individual test.
    When I am on the "Readiness 1" "teamready activity" page logged in as teacher
    And I should see "One student has no team."
    And I press "Open the individual test"
    And I should see "Handed in: 0 of 2 students in a team."
    And I log out
    # Ana answers alone. The page never says whether an answer is right.
    And I am on the "Readiness 1" "teamready activity" page logged in as ana
    And I press "Start"
    And I click on "answer_1" "radio"
    And I should see "Saved. Answered: 1 of 2"
    And I reload the page
    And I should see "Answered: 1 of 2"
    And I press "Hand in"
    And I should see "You handed in at"
    And I should not see "Right answer"
    And I log out
    # The team test.
    And I am on the "Readiness 1" "teamready activity" page logged in as teacher
    And I should see "Handed in: 1 of 2 students in a team."
    And I press "Open the team test"
    And I log out
    And I am on the "Readiness 1" "teamready activity" page logged in as ana
    And I should see "0 of 8 points"
    And I click on "Scratch B, Question 1" "button"
    And I should see "Scratch B? A right answer earns 4 now."
    And I press "Cancel"
    And I should not see "Not this one"
    And I click on "Scratch B, Question 1" "button"
    And I press "Scratch B"
    And I should see "Not this one"
    And I should see "Scratched by Ana Silva"
    And I should not see "Right answer"
    # A team mate scratches in another browser; the card on this screen follows.
    And the following "mod_teamready > scratches" exist:
      | teamready   | user | question | option |
      | Readiness 1 | ben  | 1        | A      |
    And I wait until "Right answer" "text" exists
    And I should see "2 of 8 points"
    And I click on "Scratch C, Question 2" "button"
    And I press "Scratch C"
    And I click on "Scratch D, Question 2" "button"
    And I should see "Scratch D? A right answer earns 2 now."
    And I log out
    # A student in no group is told what to do.
    And I am on the "Readiness 1" "teamready activity" page logged in as eli
    And I should see "You are not in a team yet."
    And I log out
    # Appeals.
    And I am on the "Readiness 1" "teamready activity" page logged in as teacher
    And I press "Open appeals"
    And I log out
    And I am on the "Readiness 1" "teamready activity" page logged in as ben
    And I click on "Appeal this question" "text" in the "Question 2" "mod_teamready > Question"
    And I set the field with xpath "//textarea[@id='mod-teamready-reason2']" to "Page 12 says otherwise."
    And I click on "Send the appeal" "button" in the "Question 2" "mod_teamready > Question"
    And I should see "Your team's appeal was sent."
    And I log out
    And I am on the "Readiness 1" "teamready activity" page logged in as teacher
    And I should see "One appeal is waiting for you."
    And I navigate to "Appeals" in current page administration
    And I should see "Page 12 says otherwise."
    And I set the field "Reply to the team (optional)" to "You are right."
    And I press "Accept and give full points"
    And I should see "Your decision was saved."
    # Closing sends both grades: half of the individual test, 2 + 4 of 8 team points.
    And I am on the "Readiness 1" "teamready activity" page
    And I press "Close and send grades"
    And I should see "Grades were sent to the gradebook"
    And I am on the "Course 1" "grades > Grader report > View" page
    Then the following should exist in the "user-grades" table:
      | -1-       | -3-   | -4-   |
      | Ana Silva | 50.00 | 75.00 |
    And I log out
    And I am on the "Readiness 1" "teamready activity" page logged in as ana
    And I should see "Your individual test: 1 of 2 right."
    And I should see "You are right."

  Scenario: The individual test works without JavaScript
    Given the following "mod_teamready > question sets" exist:
      | teamready   | number |
      | Readiness 1 | 2      |
    And the following "mod_teamready > phases" exist:
      | teamready   | phase      |
      | Readiness 1 | individual |
    When I am on the "Readiness 1" "teamready activity" page logged in as ana
    And I press "Start"
    And I set the field "answer_2" to "0"
    And I press "Save without handing in"
    Then I should see "Answered: 1 of 2"
    And I press "Hand in"
    And I should see "You handed in at"

  Scenario: A teacher picks questions and spreads students over new teams
    Given the following "question categories" exist:
      | contextlevel    | reference | name  |
      | Activity module | tr1       | Bones |
    And the following "questions" exist:
      | questioncategory | qtype       | name   | questiontext    | template    |
      | Bones            | multichoice | First  | First question  | one_of_four |
      | Bones            | multichoice | Second | Second question | one_of_four |
      | Bones            | multichoice | Many   | Two are right   | two_of_four |
      | Bones            | truefalse   | Truth  | True or false   | true        |
    When I am on the "Readiness 1" "teamready activity" page logged in as teacher
    And the "Open the individual test" "button" should be disabled
    And I follow "Pick questions"
    And I should not see "Two are right"
    And I should not see "True or false"
    And I set the field with xpath "//li[contains(., 'First question')]//input[@type='checkbox']" to "1"
    And I set the field with xpath "//li[contains(., 'Second question')]//input[@type='checkbox']" to "1"
    And I press "Add the ticked questions"
    And I should see "Questions added: 2."
    And I press "Move question 2 up"
    And "Second question" "text" should appear before "First question" "text"
    And I navigate to "Teams" in current page administration
    And I should see "Students without a team: 1"
    And I set the field "Number of new teams" to "1"
    And I press "Spread them at random"
    Then I should see "One new team."
    And I should see "Team 1"
    And I should see "Eli Novak" in the "Team 1" "table_row"
    And I am on the "Readiness 1" "teamready activity" page
    And the "Open the individual test" "button" should be enabled
