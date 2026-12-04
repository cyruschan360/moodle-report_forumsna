# Moodle plugins directory listing

Text and links to paste into the plugin's page on moodle.org/plugins when you submit it.

## Basic details

| Field | Value |
|---|---|
| Plugin name | Forum interaction network |
| Component | `report_forumnetwork` |
| Plugin type | Reports (`report`) |
| Short description | See below |
| Source control URL | https://github.com/cyruschan360/moodle-forum-network |
| Bug tracker URL | https://github.com/cyruschan360/moodle-forum-network/issues |
| Documentation URL | https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/ |
| Discussion URL | (optional: a thread in the moodle.org *General plugins* forum) |
| Licence | GNU GPL v3 or later |
| Maintainer | Gigantic Work |

Tags: `learning analytics`, `forum`, `social network analysis`, `SNA`, `student engagement`, `at-risk students`, `early warning`, `visualisation`, `network`, `report`.

## Short description

A forum social network analysis report. It shows who replies to whom in a course, and flags students who are isolated or have gone quiet, so tutors can check in early.

## Full description

**Forum interaction network** turns a course's forum replies into an interactive network diagram. Each student is a node; all teaching staff are merged into one Tutor node. A line joins two people who have replied to each other, and gets thicker with every reply.

**Find students who need a check-in.** Students with few peer connections, or few active days in recent weeks, are flagged in red. Teachers can then contact them before they fall behind. Site administrators set the thresholds.

**Replay the course week by week.** A slider and a play button show how the network grew. Nodes keep their place while connections fade in, so you can see when a student dropped out of the conversation.

**See the detail.** Click any student to see:
- replies posted and received;
- peers connected;
- active days;
- a weekly activity sparkline;
- links to their profile and forum posts.

Three headline figures summarise the course: connections, network density and students flagged.

**Built for real courses:**
- **Permissions:** respects forum visibility, private replies, separate groups, timed discussions and Q and A forums. A teacher only sees what they can already see in the forums.
- **Filters:** works with the course group selector and can focus on a single forum.
- **Speed:** results are cached, and very large courses switch to the table view.
- **Accessibility:**
  - an accessible table with the same information;
  - full keyboard support and screen-reader announcements;
  - reduced-motion support;
  - colour-blind-safe palettes for light and dark themes.
- **Privacy:** no personal data is stored and no external services are called. The diagram library, [Cytoscape.js](https://js.cytoscape.org/), is bundled.

See it in action in the [Moodle learning analytics demo](https://gigantic.work/demos/moodle-learning-analytics/). The [forum network methodology guide](https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/) explains how to read it.

Developed by [Gigantic Work](https://gigantic.work/). Need a custom report or integration? See [Moodle plugin development](https://gigantic.work/moodle-plugin-development/).

## Screenshots

Upload these from `docs/screenshots/`, in this order:

1. `forum-network.png`: The forum interaction network, coloured by tutorial group, with flagged students in red.
2. `student-detail.png`: Selecting a student shows their replies, connections and weekly active days.
3. `early-weeks.png`: The week slider replays the course; here, the network at week 6.
4. `table.png`: The same information as an accessible table.
5. `dark-mode.png`: The report in dark mode, on themes that support it.

## Release notes for 0.1.0

First release, for Moodle 4.5 to 5.3. See `CHANGES.md`.

## Before submitting

- **Repository name.** The directory prefers repositories named `moodle-report_forumnetwork`. Renaming the GitHub repository is optional; GitHub redirects the old URL.
- **Release ZIP.** Create it from a tag (for example `v0.1.0`). The ZIP must contain one top-level folder named `forumnetwork`.
- **Approval checklist.** The plugin already covers the items the directory reviewers check:
  - GPL v3+ headers in every file;
  - a privacy provider;
  - `thirdpartylibs.xml` for Cytoscape.js;
  - English language strings only;
  - no external CDN or tracking;
  - Behat and PHPUnit tests;
  - a CI workflow.
