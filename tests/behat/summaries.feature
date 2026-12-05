@report @report_forumsna
Feature: Weekly summaries of the students to check in with
  In order to keep up with isolated students without opening the report
  As a teacher
  I need to get a weekly message listing the students the report flags

  Background:
    Given the following "courses" exist:
      | fullname | shortname | startdate       | enddate      |
      | Course 1 | C1        | ##4 weeks ago## | ##+4 weeks## |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tia       | Teacher  |
      | student1 | Ada       | Adams    |
      | student2 | Bea       | Brown    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity | name              | course | idnumber |
      | forum    | Weekly discussion | C1     | forum1   |
    And the following "mod_forum > discussions" exist:
      | user     | forum  | name   | message        |
      | teacher1 | forum1 | Week 1 | Introduce you. |
    And the following "mod_forum > posts" exist:
      | user     | parentsubject | subject    | message    |
      | student1 | Week 1        | Ada answer | Hello all. |
    # Generated posts leave no logs, so without a log store students are flagged on connections only.
    And the following config values are set as admin:
      | enabled_stores      |   | tool_log        |
      | connectionthreshold | 0 | report_forumsna |

  Scenario: A teacher subscribes to the weekly summary, and unsubscribes
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    When I press "Email me a weekly summary"
    Then I should see "You will get a weekly summary of this course."
    When I press "Stop weekly summaries"
    Then I should see "You will no longer get weekly summaries of this course."
    And "Email me a weekly summary" "button" should exist

  Scenario: Administrators can turn the summaries off
    Given the following config values are set as admin:
      | summaries | 0 | report_forumsna |
    When I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    Then "Email me a weekly summary" "button" should not exist

  @javascript
  Scenario: A subscribed teacher gets the students to check in with
    Given I am on the "Course 1" "report_forumsna > Course" page logged in as "teacher1"
    And I press "Email me a weekly summary"
    When I run the scheduled task "\report_forumsna\task\send_summaries"
    And I reload the page
    And I open the notification popover
    Then I should see "Students to check in with in Course 1: 1" in the "#nav-notification-popover-container" "css_element"
