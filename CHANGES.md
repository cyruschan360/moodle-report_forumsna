# Changes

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
