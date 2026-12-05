@report @report_forumsna
Feature: Forum SNA overview of a course category
  In order to see how discussions go across a programme
  As a programme leader
  I need the Forum SNA figures of every course in a category, and the students flagged in several

  Background:
    Given the following "categories" exist:
      | name    | category | idnumber |
      | Biology | 0        | CAT1     |
      | Year 2  | CAT1     | CAT2     |
    And the following "courses" exist:
      | fullname      | shortname | category | startdate       | enddate         |
      | Cell biology  | C1        | CAT1     | ##4 weeks ago## | ##+4 weeks##    |
      | Genetics      | C2        | CAT2     | ##4 weeks ago## | ##+4 weeks##    |
      | Old course    | C3        | CAT1     | ##1 year ago##  | ##10 months ago## |
    And the following "users" exist:
      | username | firstname | lastname |
      | manager1 | Mia       | Manager  |
      | teacher1 | Tia       | Teacher  |
      | student1 | Ada       | Adams    |
      | student2 | Bea       | Brown    |
      | student3 | Cy        | Clark    |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | Category     | CAT1      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher1 | C2     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
      | student1 | C2     | student        |
      | student3 | C2     | student        |
    And the following "activities" exist:
      | activity | name         | course | idnumber |
      | forum    | Cell forum   | C1     | forum1   |
      | forum    | Gene forum   | C2     | forum2   |
    And the following "mod_forum > discussions" exist:
      | user     | forum  | name       | message   |
      | teacher1 | forum1 | Cells week | Hello.    |
      | teacher1 | forum2 | Genes week | Welcome.  |
    And the following "mod_forum > posts" exist:
      | user     | parentsubject | subject     | message     |
      | student1 | Cells week    | Ada cells   | Hi.         |
      | student2 | Ada cells     | Bea cells   | Hi Ada.     |
      | student1 | Genes week    | Ada genes   | Hello.      |
    # Generated posts leave no logs, so without a log store students are flagged on connections only.
    And the following config values are set as admin:
      | enabled_stores      |   | tool_log        |
      | connectionthreshold | 0 | report_forumsna |

  Scenario: A manager sees each course's figures and the students flagged in several courses
    Given I am on the "CAT1" "report_forumsna > Category" page logged in as "manager1"
    Then I should see "Courses in Biology"
    And I should see "3" in the "Cell biology" "table_row"
    And I should see "2" in the "Genetics" "table_row"
    And I should not see "Old course"
    And I should see "Students flagged in two or more courses"
    And I should see "2" in the "Cy Clark" "table_row"
    And I should see "Genetics" in the "Cy Clark" "table_row"
    And I should not see "Ada Adams"
    And "Download" "button" should exist in the "[data-region='category-download-courses']" "css_element"

  Scenario: Courses that are not in progress can be included
    Given I am on the "CAT1" "report_forumsna > Category" page logged in as "manager1"
    When I select "All" from the "Courses" singleselect
    Then I should see "Old course"
    And I should see "No forums you can see." in the "Old course" "table_row"

  Scenario: A manager finds the overview in the category's navigation
    Given I am on the "CAT1" "category" page logged in as "manager1"
    When I navigate to "Forum SNA" in current page administration
    Then I should see "Courses in Biology"

  Scenario: Teachers do not get the overview of their courses' category
    When I am on the "CAT1" "category" page logged in as "teacher1"
    Then "Forum SNA" "link" should not exist

  Scenario: Courses whose report the viewer cannot see are left out
    Given the following "permission overrides" exist:
      | capability           | permission | role    | contextlevel | reference |
      | report/forumsna:view | Prohibit   | manager | Course       | C2        |
    When I am on the "CAT1" "report_forumsna > Category" page logged in as "manager1"
    Then I should see "Cell biology"
    And I should not see "Genetics"
    And I should see "No student is flagged in more than one of these courses."
