# Moodle plugins directory listing

Text, links and screenshots to paste into the plugin's page on [moodle.org/plugins](https://moodle.org/plugins/) when you submit it. The plugin's own page, <https://gigantic.work/plugins/forum-sna/>, is its documentation, and the listing links there.

## Basic details

| Field | Value |
|---|---|
| Plugin name | Forum SNA |
| Component | `report_forumsna` |
| Plugin type | Reports (`report`) |
| Icon | `docs/icon.png` (512 × 512 px PNG; vector source `docs/icon.svg`) |
| Short description | See [below](#short-description) |
| Documentation URL | https://gigantic.work/plugins/forum-sna/ |
| Website URL (if the form has one) | https://gigantic.work/plugins/forum-sna/ |
| Source control URL | https://github.com/giganticwork/moodle-report_forumsna |
| Bug tracker URL | https://github.com/giganticwork/moodle-report_forumsna/issues |
| Discussion URL | Optional: a thread in the moodle.org *General plugins* forum |
| Licence | GNU GPL v3 or later |
| Maintainer | Gigantic Work |

Tags: `social network analysis`, `SNA`, `learning analytics`, `forum`, `student engagement`, `at-risk students`, `early warning`, `visualisation`, `report`, `betweenness centrality`.

## Short description

Visualise who replies to whom in course forums as an interactive social network, flagging isolated or quiet students so tutors can check in early. Includes week-by-week replay, downloadable tables, a category overview and weekly summaries.

## Full description

The description field takes formatted text. Paste the text between the lines as Markdown, or copy it from this page as GitHub shows it.

---

Forum SNA is a course report that applies social network analysis (SNA) to a course's forum replies. It draws who replies to whom as an interactive network diagram, gives headline figures for the course, and flags students who may need a check-in. Teachers open it from **More › Reports › Forum SNA** in a course.

**The network**

- Nodes are students. All teaching staff in the course are merged into one *Tutor* node.
- An edge joins two people who have replied to each other's forum posts. It gets wider with each reply. Opening posts and replies to yourself don't count.
- Node size grows with the number of peers a student is connected to. Nodes can be coloured by tutorial group.
- Headline figures: connections (pairs of people who have exchanged replies), network density (connected pairs out of all possible pairs), and students flagged.
- A week slider, with a play button, replays the course from its start date. Nodes keep their place while edges appear, so changes over time are easy to follow.
- Selecting a student shows their replies posted and received, peers connected, bridging score, active days, course visits, time in the course, last access to the course, a weekly activity sparkline, and links to their profile and forum posts.
- Course visits and time in the course are estimated from the course log, like active days: a pause of more than 30 minutes between two actions (a setting) ends a visit.
- *Bridging* is each student's betweenness centrality among the students: the share of shortest reply paths between other students that pass through them. It finds students who link others together.
- A switch adds arrows showing who replies to whom.
- A **Find a student** field rings the people whose name matches what you type, in the diagram and the table.
- The table can be downloaded in any data format the site offers (CSV, Excel, ODS and more), for the week on the slider. The download adds each student's last access, course visits and time in the course.

**For programme leaders: the category overview**

- From a category's **More** menu: every course in the category and its subcategories, at its current week, with students, connections, density, students flagged and the share flagged.
- The students flagged in two or more of those courses, with links to each course's report.
- Courses in progress by default, or all courses. Both tables can be downloaded.

**For tutors: weekly summaries**

- An **Email me a weekly summary** button on the report. Each person subscribes for themselves, course by course.
- Every Monday, a Moodle notification (and email, by default) lists the course's flagged students, with the reason for each. It is built with the recipient's own access, groups and language, and only sent when someone is flagged.

**The flagging rule**

A student is flagged, at the week selected on the slider, when either applies:

- they have exchanged replies with N people or fewer (default 2; the Tutor counts as one); or
- they were active in the course on N days or fewer over the last N weeks (default 2 days in 3 weeks).

Site administrators set the three numbers. Active days come from an internal log store, such as the standard log. Without an internal log store, students are flagged on connections only, and the report says so.

**Data and permissions**

- Students are users with an active enrolment and one of the site's *graded roles*. The Tutor node is everyone else who replied and has a staff role in the course.
- Viewers only see forum data they can already see. The report respects forum visibility, private replies, separate groups, timed discussions and Q and A forums.
- Menus above the report limit it to one forum, one group or one cohort, in any combination. In courses without a group mode, the report offers the course's groups in a menu of its own. The cohort menu lists the site and category cohorts with members in the course, by Moodle's own visibility rules.
- The capability `report/forumsna:view` controls access to the report, its download and its summary. By default, teachers, non-editing teachers and managers have it. On installation it also copies the permissions of the course participation report.
- The capability `report/forumsna:viewcategory` controls the category overview; by default, managers have it. A course is only listed for people who can see its report.

**Requirements and performance**

- Moodle 4.5 to 5.3, PHP 8.1 or later, and any database Moodle supports. No other software is needed. The weekly summaries need Moodle's cron.
- Tested every week against the supported Moodle versions and Moodle's development branch.
- About four indexed database queries per view. Results are cached per audience in Moodle's application cache, for 5 minutes by default.
- The diagram is laid out in the browser with the bundled [Cytoscape.js](https://js.cytoscape.org/) 3.35.0 (MIT licence). Courses above a size limit (300 people by default) show the table only.

**Accessibility**

- The same data is shown in an accessible table.
- The diagram can be used from the keyboard, and announces changes to screen readers.
- Animations stop when the user's system asks for reduced motion.
- The palettes are safe for colour-blind users, with separate colours for dark mode. Colour is never the only cue.

**Privacy**

- One table, `report_forumsna_subs`, records who subscribed to which course's weekly summary, and when. The privacy API describes, exports and deletes these records, and they are deleted with the course or the person. The summaries are Moodle notifications, covered by Moodle's messaging.
- No external requests, CDNs or tracking. An optional credit link below the report can be turned off.
- Each view and download is logged, as *Forum SNA report viewed*, *Forum SNA report downloaded* or *Forum SNA category overview viewed*.
- Downloads defuse names that start like a spreadsheet formula.
- Last access follows Moodle's hidden user fields: when *Last access* is hidden, only people with `moodle/course:viewhiddenuserfields` see it, as on the Participants page.

**Documentation and support**

- Plugin page and documentation: <https://gigantic.work/plugins/forum-sna/>
- How to read the network: the [forum network methodology guide](https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/)
- Source code, installation guide and issue tracker: [GitHub](https://github.com/giganticwork/moodle-report_forumsna)

Maintained by Gigantic Work. For institutional deployment, custom report exports, feature sponsorship, or SLA support for Forum SNA, see https://gigantic.work/plugins/forum-sna/.

---

## Screenshots

Upload these from `docs/screenshots/`, in this order, so the network comes first. Use the caption wherever a caption can be given, and the alt text wherever the image is shown on the web, such as the plugin page. They come from a demo course: the names are made up.

| # | File | Caption | Alt text |
|---|---|---|---|
| 1 | `forum-network.png` | The forum network of a course, coloured by tutorial group, with flagged students in red. | Forum SNA report: a search field and two switches above a network diagram of 24 students around a Tutor node, coloured by tutorial group, with five flagged students in red, and the headline figures beside it. |
| 2 | `student-detail.png` | Selecting a student shows their replies, peer connections, bridging score, active days, course visits, time in the course and last access. | A flagged student selected in the network, with a detail card listing replies posted and received, peers connected, bridging, active days, course visits, time in the course, a last access in mid-November, and a weekly sparkline that stops after week 9. |
| 3 | `reply-arrows.png` | Arrows show who replies to whom. This student links the tutorial groups. | The network with arrows on its lines, and a selected student whose highlighted replies reach every tutorial group, with a bridging score of 12% in the detail card. |
| 4 | `find-student.png` | Find a student: type part of a name to ring them in the diagram. | The search field holds "keiko"; Keiko Tanaka is ringed and labelled in the diagram, the lines to and from that node stay clear, and everyone else is faded. |
| 5 | `early-weeks.png` | The week slider replays the course: here, the network at week 6. | The same network at week 6, with fewer connections and three students flagged instead of five. |
| 6 | `table.png` | The same information as an accessible table, ready to download. | A table listing each student's group, replies posted and received, peers connected, bridging, active days and check-in status, with a download form below it. |
| 7 | `category-overview.png` | The category overview, for programme leaders. | Forum SNA for a category: four courses in progress with their week, students, connections, density, students flagged and share flagged, then three students flagged in two or more courses, with links to those courses. |
| 8 | `weekly-summary.png` | A weekly summary, for tutors who ask for one. | A Moodle notification titled "Students to check in with in Cell biology: 5", listing five students with the reason each is flagged, the flagging rule, and a link to the report. |
| 9 | `dark-mode.png` | The report in dark mode, on themes that support it. | The Forum SNA report in dark mode, with its dark-mode palette. |

All are PNG files, about 2,000 pixels wide.

## Release notes for 1.1.0

For Moodle 4.5 to 5.3.

- The detail card shows each student's course visits, time in the course and last access to the course, following the week slider.
- Downloads add the same figures: last access, course visits and time in the course in minutes.
- Visits and time are estimated from the course log. A new setting, *A visit ends after*, sets the pause that ends a visit (30 minutes by default).
- Last access follows Moodle's hidden user fields.
- The dates on the week slider are always in the viewer's own time zone.
- The statistics were checked against an independent reference on 1,500 random networks.

Upgrading from 1.0.0 adds the new setting and rebuilds cached networks. See `CHANGES.md` for everything in this release.

## Release notes for 1.0.0

First stable release, for Moodle 4.5 to 5.3.

- Download the table in any data format the site offers.
- *Bridging* (betweenness centrality), to find students who link others together.
- Arrows showing who replies to whom.
- **Find a student**: a search field that highlights students by name.
- A category overview for programme leaders, with the students flagged in several courses.
- Weekly summaries of flagged students, for tutors who subscribe.
- Strings ready for translation in AMOS.

Upgrading from 0.2.0 creates the plugin's first database table, for summary subscriptions. Sites with 0.1.0, *Forum interaction network* (`report_forumnetwork`), should uninstall it, then install Forum SNA as a new plugin. See `CHANGES.md` for everything in this release.

## Before submitting

- **Plugin page.** Publish <https://gigantic.work/plugins/forum-sna/> first: the Documentation URL and the README link to it.
- **Release ZIP.** Tag the release on `master` (for example `v1.1.0`), then build the ZIP from the tag. The ZIP must hold one top folder named `forumsna`, which the command below creates. `.gitattributes` leaves out `.github` and `docs`.

  ```bash
  git archive --format=zip --prefix=forumsna/ -o report_forumsna_v1.1.0.zip v1.1.0
  ```

  Attach the same ZIP to a GitHub release, so the README's *releases page* link has something to offer.
- **Approval checklist.** The plugin covers what the directory reviewers check:
  - the repository is named `moodle-report_forumsna`, and the plugin folder `forumsna`;
  - GPL v3 or later headers in every file;
  - a full privacy provider for the subscriptions table, with tests;
  - `thirdpartylibs.xml` for Cytoscape.js;
  - English language strings only, in `lang/en`;
  - no external CDN or tracking;
  - Behat and PHPUnit tests, and a CI workflow on Moodle 4.5 to 5.3, run weekly and against Moodle's development branch;
  - after approval, translations come through AMOS: no `lang/xx` files in the repository.
