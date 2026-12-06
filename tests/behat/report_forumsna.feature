@report @report_forumsna
Feature: Forum SNA report
  In order to find students who are isolated in course discussions
  As a teacher
  I need to see who replies to whom in the forums

  Background:
    Given the following "courses" exist:
      | fullname | shortname | groupmode | startdate            | enddate              |
      | Course 1 | C1        | 1         | ##4 weeks ago##      | ##+1 week##         |
    And the following "users" exist:
      | username | firstname | lastname  |
      | teacher1 | Tia       | Teacher   |
      | teacher2 | Tom       | Assistant |
      | student1 | Ada       | Adams     |
      | student2 | Bea       | Brown     |
      | student3 | Cy        | Clark     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | teacher        |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "groups" exist:
      | name       | course | idnumber |
      | Tutorial A | C1     | GA       |
      | Tutorial B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | teacher2 | GA    |
      | student1 | GA    |
      | student2 | GB    |
      | student3 | GB    |
    And the following "activities" exist:
      | activity | name              | course | idnumber | groupmode |
      | forum    | Weekly discussion | C1     | forum1   | 0         |
      | forum    | Group work        | C1     | forum2   | 1         |
    And the following "mod_forum > discussions" exist:
      | user     | forum  | name   | message        |
      | teacher1 | forum1 | Week 1 | Introduce you. |
    And the following "mod_forum > discussions" exist:
      | user     | forum  | name         | message        | group |
      | teacher1 | forum2 | Group B task | Plan the task. | GB    |
    And the following "mod_forum > posts" exist:
      | user     | parentsubject | subject     | message      | created          |
      | student1 | Week 1        | Ada answer  | Hello all.   | ##3 weeks ago##  |
      | student3 | Group B task  | Cy answer   | Shall we?    | ##2 weeks ago##  |
      | student2 | Ada answer    | Bea answer  | Hi Ada.      | ##now##          |

  Scenario: A teacher sees the network figures and the table
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    Then I should see "Forum SNA"
    And I should see "3" in the "[data-region='kpi-connections']" "css_element"
    And I should see "50%" in the "[data-region='kpi-density']" "css_element"
    And I should see "3" in the "[data-region='kpi-flagged']" "css_element"
    And I should see "Tutorial A" in the "Ada Adams" "table_row"
    And I should see "Tutorial B" in the "Cy Clark" "table_row"

  Scenario: The table can be downloaded, with a bridging score for each student
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    Then I should see "Bridging" in the "table.rfn-table" "css_element"
    And I should see "0.0%" in the "Ada Adams" "table_row"
    And "Download" "button" should exist in the "[data-region='download']" "css_element"
    And "[data-region='download'] select[name='dataformat']" "css_element" should exist
    And "[data-region='download'] input[name='week']" "css_element" should exist
    And "[data-region='download'] input[name='id']" "css_element" should exist

  Scenario: A teacher finds the report in the course reports
    Given I am on the "Course 1" course page logged in as "teacher1"
    When I navigate to "Reports" in current page administration
    And I click on "Forum SNA" "link"
    Then I should see "3" in the "[data-region='kpi-connections']" "css_element"

  Scenario: Users without permission to view the report do not get a link to it
    Given the following "permission overrides" exist:
      | capability           | permission | role           | contextlevel | reference |
      | report/forumsna:view | Prohibit   | editingteacher | Course       | C1        |
    When I am on the "Course 1" course page logged in as "teacher1"
    And I navigate to "Reports" in current page administration
    Then "Forum SNA" "link" should not exist

  Scenario: Separate groups limit what a teacher without access to all groups sees
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher2"
    Then I should see "1" in the "[data-region='kpi-connections']" "css_element"
    And I should see "Ada Adams" in the "table.rfn-table" "css_element"
    And I should not see "Bea Brown"
    And I should not see "Cy Clark"

  Scenario: A single forum can be selected
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    When I select "Group work" from the "Forum" singleselect
    Then I should see "1" in the "[data-region='kpi-connections']" "css_element"

  Scenario: A cohort can be selected, and stays selected when the forum changes
    Given the following "cohorts" exist:
      | name   | idnumber | visible |
      | Year 2 | Y2       | 1       |
      | Hidden | HID      | 0       |
    And the following "cohort members" exist:
      | user     | cohort |
      | student1 | Y2     |
      | student3 | Y2     |
      | student2 | HID    |
    When I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    Then the "Cohort" select box should not contain "Hidden"
    When I select "Year 2" from the "Cohort" singleselect
    Then I should see "2" in the "[data-region='kpi-connections']" "css_element"
    And I should see "Ada Adams" in the "table.rfn-table" "css_element"
    And I should see "Cy Clark" in the "table.rfn-table" "css_element"
    And I should not see "Bea Brown" in the "table.rfn-table" "css_element"
    When I select "Weekly discussion" from the "Forum" singleselect
    Then I should see "1" in the "[data-region='kpi-connections']" "css_element"
    And the field "Cohort" matches value "Year 2"
    And I should not see "Bea Brown" in the "table.rfn-table" "css_element"

  Scenario: Courses without a group mode still offer their groups as a filter
    Given the following "courses" exist:
      | fullname | shortname | groupmode |
      | Course 2 | C2        | 0         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher2 | C2     | teacher        |
      | student1 | C2     | student        |
      | student2 | C2     | student        |
    And the following "groups" exist:
      | name       | course | idnumber |
      | Tutorial C | C2     | GC       |
    And the following "group members" exist:
      | user     | group |
      | student2 | GC    |
    And the following "activities" exist:
      | activity | name        | course | idnumber |
      | forum    | Course chat | C2     | forum3   |
    And the following "mod_forum > discussions" exist:
      | user     | forum  | name   | message |
      | teacher2 | forum3 | Hello  | Hi all. |
    And the following "mod_forum > posts" exist:
      | user     | parentsubject | subject   | message |
      | student1 | Hello         | Ada hello | Hi Tom. |
      | student2 | Ada hello     | Bea hello | Hi Ada. |
    When I am on the "Course 2" "report_forumsna > Course" page logged in as "teacher2"
    Then I should see "2" in the "[data-region='kpi-connections']" "css_element"
    When I select "Tutorial C" from the "Group" singleselect
    Then I should see "Bea Brown" in the "table.rfn-table" "css_element"
    And I should not see "Ada Adams" in the "table.rfn-table" "css_element"
    And I should see "0" in the "[data-region='kpi-connections']" "css_element"
    When I select "Course chat" from the "Forum" singleselect
    Then the field "Group" matches value "Tutorial C"
    And I should not see "Ada Adams" in the "table.rfn-table" "css_element"

  Scenario: Flags use connections only when activity data is not available
    Given the following config values are set as admin:
      | enabled_stores      |   | tool_log        |
      | connectionthreshold | 1 | report_forumsna |
    When I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    Then I should see "Activity data is not available"
    And I should see "2" in the "[data-region='kpi-flagged']" "css_element"

  Scenario: A course without forums explains why there is no network
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 2 | C2        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C2     | editingteacher |
      | student1 | C2     | student        |
    When I am on the "Course 2" "report_forumsna > Course" page logged in as "teacher1"
    Then I should see "There are no forums in this course that you can see."
    And "[data-region='kpi-connections']" "css_element" should not exist

  Scenario: Without graded roles the report explains that it cannot find the students
    Given the following config values are set as admin:
      | gradebookroles | |
    When I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    Then I should see "No roles are set as graded roles"
    And I should see "There are no active students to show."
    And "[data-region='kpi-connections']" "css_element" should not exist

  Scenario: A course above the size limit shows the table without the diagram
    Given the following config values are set as admin:
      | maxnodes | 2 | report_forumsna |
    When I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    Then I should see "This network has 4 people, more than the 2 the diagram is set to draw."
    And "[data-region='graph']" "css_element" should not exist
    And I should not see "Bridging" in the "table.rfn-table" "css_element"
    And "Download" "button" should exist in the "[data-region='download']" "css_element"
    And I should see "3" in the "[data-region='kpi-connections']" "css_element"
    And I should see "Tutorial A" in the "Ada Adams" "table_row"

  Scenario: Administrators can hide the credit link
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    And I should see "Gigantic Work"
    When the following config values are set as admin:
      | showcredit | 0 | report_forumsna |
    And I reload the page
    Then I should not see "Gigantic Work"

  @javascript
  Scenario: Moving the week slider and selecting a student update the report
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    And the forum network diagram is ready
    Then I should see "3" in the "[data-region='kpi-connections']" "css_element"
    When I set the forum network week to "2"
    Then I should see "1" in the "[data-region='kpi-connections']" "css_element"
    And I should see "week 2" in the "[data-region='week-label']" "css_element"
    When I set the forum network week to "3"
    Then I should see "2" in the "[data-region='kpi-connections']" "css_element"
    When I click on "Show as table" "text"
    And I click on "Ada Adams" "button"
    Then I should see "Peers connected" in the "[data-region='detail']" "css_element"
    And I should see "Ada Adams" in the "[data-region='detail']" "css_element"
    # Generated data leaves no course log for students: Ada has never visited the course.
    And I should see "Last access to course" in the "[data-region='detail']" "css_element"
    And I should see "Never" in the "[data-region='detail']" "css_element"
    And I should see "Course visits (to week 3)" in the "[data-region='detail']" "css_element"
    And I should see "Course visits (last 3 weeks)" in the "[data-region='detail']" "css_element"
    And I should see "Time in course (to week 3)" in the "[data-region='detail']" "css_element"
    And I should see "0 min" in the "[data-region='detail']" "css_element"
    When I click on "Colour by tutorial group" "checkbox"
    Then the field "Colour by tutorial group" matches value "0"
    When I click on "Show who replies to whom" "checkbox"
    Then the field "Show who replies to whom" matches value "1"
    And ".report-forumsna [data-region='graph'] canvas" "css_element" should exist

  @javascript
  Scenario: Finding a student highlights them and narrows the table
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    And the forum network diagram is ready
    And I click on "Show as table" "text"
    When I set the field "Find a student" to "bea"
    Then I should see "Bea Brown" in the ".rfn-table" "css_element"
    And I should not see "Ada Adams" in the ".rfn-table" "css_element"
    And I should not see "Cy Clark" in the ".rfn-table" "css_element"
    And ".report-forumsna [data-region='graph'] canvas" "css_element" should exist
    When I press the enter key
    Then I should see "Bea Brown" in the "[data-region='detail']" "css_element"
    And I should see "Peers connected" in the "[data-region='detail']" "css_element"
    When I press the escape key
    Then I should see "Ada Adams" in the ".rfn-table" "css_element"
    And I should see "Cy Clark" in the ".rfn-table" "css_element"
    And the field "Find a student" matches value ""
    When I set the field "Find a student" to "nobody here"
    Then I should not see "Ada Adams" in the ".rfn-table" "css_element"
    And I should not see "Bea Brown" in the ".rfn-table" "css_element"

  @javascript
  Scenario: The download is for the week on the slider
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    And the forum network diagram is ready
    When I set the forum network week to "2"
    Then the "value" attribute of "[data-region='download'] input[name='week']" "css_element" should contain "2"
    When I click on "Show as table" "text"
    Then I should see "0.0%" in the "Ada Adams" "table_row"
