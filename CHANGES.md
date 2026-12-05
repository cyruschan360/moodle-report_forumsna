# Changes

## 1.0.0 (2026-12-05)

First stable release, for Moodle 4.5 to 5.3. It delivers the whole roadmap: the 1.0 items and those that were under consideration.

### Features

- **Download the table** under **Show as table**, in any data format the site has enabled (CSV, Excel, ODS, JSON, HTML, PDF). The file is for the week on the slider, with the forum, group and cohort chosen, and has the same columns as the table. Each download is logged as a *Forum SNA report downloaded* event.
- **Bridging**, a new measure: each student's betweenness centrality in the students' own network, as a percentage. It shows students who link others together. It appears in the table, the download and the detail card, for networks small enough to draw.
- **Show who replies to whom**: a switch that adds arrows to the diagram's lines, pointing at the person replied to.
- **Find a student**: a search field above the diagram. Typing part of a name rings the people who match, fades everyone else and shows only their rows in the table; Enter selects the first of them, Escape clears the search. Accents and capitals are ignored, and a screen reader hears how many people were found. Without the diagram, it narrows the table.
- **Category overview**, from a category's **More › Forum SNA**, for programme leaders: every course in the category and its subcategories at its current week (students, connections, density, students flagged and the share flagged), then the students flagged in two or more courses. It shows courses in progress, or all of them, and both tables can be downloaded.
  - New capability `report/forumsna:viewcategory`, for managers by default. Each course is listed only for people who can see its report; people who see only some of its groups get no course-wide figures for it.
  - New setting **Largest category overview** (`maxcourses`, 50 courses by default). Above it, the overview links to the subcategories instead.
  - Viewing or downloading it is logged as a *Forum SNA category overview viewed* event.
- **Weekly summaries**: an **Email me a weekly summary** button on the report. Each person subscribes for themselves, course by course, and gets the course's flagged students, with the reasons, every Monday.
  - Summaries are built as their recipient: with their access, their groups and their language. They are only sent while the course is in progress, and only when someone is flagged.
  - New notification *Weekly summary of students to check in with* (web and email by default), new scheduled task *Send Forum SNA weekly summaries*, and new setting **Allow weekly summaries** (`summaries`, on by default).

### Translations

- Every sentence is now one string, ready for [AMOS](https://lang.moodle.org/): the slider label (*Show activity up to {$a}*), the credit (*Forum SNA by {$a}*) and percentages (*{$a}%*) no longer join pieces of text or hard-code a symbol.
- Unused strings were removed. From 1.0.0, a string whose meaning changes gets a new identifier.

### Privacy

- The plugin now stores data: weekly summary subscriptions, in its first database table, `report_forumsna_subs` (person, course, time). The privacy provider describes, exports and deletes them, and links to Moodle's messaging for the summaries themselves.
- Subscriptions are deleted with their course or person.
- In CSV, Excel and ODS downloads, names that start like a formula are prefixed with an apostrophe, so a spreadsheet never runs them.

### Upgrading

- From 0.2.0, the upgrade creates the subscriptions table and adds the new settings, capability, notification and scheduled task. Cached networks are rebuilt, because their format changed (version 2).

### Development

- The network's JSON contract is version 2: student nodes carry their user id, and edges count replies in each direction (`[a, b, weight, ab, ba]`). `amd/src/stats.js` mirrors the PHP, including the new `computeBridging`.
- CI also runs every Monday, and against Moodle's development branch (`main`) as an experimental job that may fail, so new Moodle releases are prepared for in advance.
- New PHPUnit tests for the table and downloads, bridging, the course summary, groups, the category overview, subscriptions, the weekly summaries, the observers, both new events and the full privacy provider. New Behat features for the category overview and the weekly summaries, and scenarios for downloads, bridging, the reply arrows and finding a student.
- New screenshots in `docs/screenshots/`, from a demo course, for every feature.

## 0.2.0 (2026-12-05)

### Renamed

- The plugin is now **Forum SNA**, component `report_forumsna`. It was *Forum interaction network*, `report_forumnetwork`.
  - Moodle treats it as a new plugin: settings and role overrides are not carried over. See *Upgrading › From 0.1.0* in the README.
  - The capability is now `report/forumsna:view`, and the report is at `/report/forumsna/index.php`.
  - The view event is now called *Forum SNA report viewed*.
- The GitHub repository is now `giganticwork/moodle-report_forumsna`, following the plugins directory's naming.

### Features

- Cohort menu: limits the report to the students in one cohort. It lists the site and category cohorts with members in the course, following Moodle's rules: visible cohorts, and hidden ones only for people with `moodle/cohort:view`.
- Group menu in courses set to *No groups*. Moodle shows no group menu there, so the report offers the course's groups in a menu of its own.
- The forum, group and cohort menus combine, and changing one keeps the others.
- The view event records the selected cohort.

### Documentation

- README: the plugin page at <https://gigantic.work/plugins/forum-sna/>, a roadmap, and an *Institutional Support & Custom Extensions* section. The GitHub Sponsor button links to the same page.
- The text and screenshots for the Moodle plugins directory listing, in `docs/plugin-directory-listing.md`.
- Release ZIPs made with `git archive` leave out `.github` and `docs`.
- README: a full installation guide (plugins directory, ZIP upload including GitHub ZIPs, git, manual copy, browser or command-line finish), set-up checklists for the site and for each course, scripted settings, upgrading, uninstalling, troubleshooting, and how to set up a test environment.

### Fixes

- The network cache now has a name on *Site administration › Plugins › Caching › Configuration*, instead of `[[cachedef_network]]`.

### Development

- Edge-case tests:
  - new tests for the flagging rule, the credit links, the view event, the `lib.php` callbacks, default permissions, the cache definition and the report template;
  - more cases for course dates and week boundaries, empty and staff-only networks, flag and density boundaries, hidden and timed forums, forced group modes, enrolment states, groupings, log boundaries, cache expiry and sharing, and long courses;
  - Behat scenarios for courses without forums, sites without graded roles, and networks above the size limit.
- Tests for the cohort filter (membership, visibility, validation and caching) and Behat scenarios for the cohort menu and the group menu in courses without a group mode.

## 0.1.0 (2026-12-04)

First release, for Moodle 4.5 to 5.3. Beta.

### Features

- Course report that draws forum replies as an interactive network with Cytoscape.js:
  - one Tutor node for all teaching staff;
  - students coloured by tutorial group.
- Headline figures: connections, network density and students flagged for a check-in.
- Flagging rule with admin settings: few peer connections, or few active days in a recent window.
- Week slider with play button; nodes keep their place while connections fade in and out.
- Detail card for each student, with a weekly active-day sparkline and links to their profile and forum posts.
- Group selector, forum selector and colour-by-group toggle.
- Zoom buttons, hover tooltips and click-to-select, with the table and diagram kept in sync.
- Accessible table, keyboard navigation, live announcements, reduced-motion support and colour-blind-safe palettes for light and dark themes.
- Large courses show the table only, above a configurable size (300 people by default).
- Works without an internal log store: students are then flagged on connections only, with a notice.
- Optional credit link to Gigantic Work and the methodology guide below the report. On by default; admins can hide it.

### Privacy and security

- Respects forum visibility, private replies, separate groups, timed discussions and Q and A forums.
- Results are cached per audience, with a configurable lifetime. Viewers whose access depends on their own posts get their own cache entry.
- Each view is logged with a *Forum interaction network viewed* event.
- No external requests; no personal data stored. Cytoscape.js 3.35.0 is bundled.

### Development

- PHPUnit and Behat tests, passing on Moodle 4.5 and 5.2.
- GitHub Actions workflow running moodle-plugin-ci on Moodle 4.5 to 5.3. It checks out with `git clone`, so it works on SHA-256 repositories.
- Licensed under the GNU GPL v3 or later.
