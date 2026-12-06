# Forum SNA for Moodle

**A social network analysis (SNA) report for Moodle forums.** It shows who replies to whom in a course and flags the students who are isolated or have gone quiet, so tutors can check in early.

[![Moodle 4.5–5.3](https://img.shields.io/badge/Moodle-4.5%E2%80%935.3-f98012)](https://moodle.org/)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPLv3%2B-blue)](LICENSE)
[![CI](https://github.com/giganticwork/moodle-report_forumsna/actions/workflows/ci.yml/badge.svg)](https://github.com/giganticwork/moodle-report_forumsna/actions/workflows/ci.yml)

> Maintained by Gigantic Work. For institutional deployment, custom report exports, feature sponsorship, or SLA support for Forum SNA, see [https://gigantic.work/plugins/forum-sna/](https://gigantic.work/plugins/forum-sna/).

Forum SNA (`report_forumsna`) is a course report plugin. It draws a course's forum interaction network, as in the [Moodle learning analytics demo](https://gigantic.work/demos/moodle-learning-analytics/) by Gigantic Work, from the course's own forum replies and activity logs. The [forum network methodology guide](https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/) explains how the network is built and how to read it.

**Plugin page and documentation:** [gigantic.work/plugins/forum-sna](https://gigantic.work/plugins/forum-sna/)

![Forum SNA: the Tutor and students coloured by tutorial group, with flagged students in red](docs/screenshots/forum-network.png)

## Contents

- [What it shows](#what-it-shows)
- [Requirements](#requirements)
- [Installation](#installation)
- [Setting up](#setting-up)
- [Using the report](#using-the-report)
- [Settings](#settings)
- [How the network is built](#how-the-network-is-built)
- [Privacy and security](#privacy-and-security)
- [Performance](#performance)
- [Accessibility](#accessibility)
- [Translating](#translating)
- [Upgrading](#upgrading)
- [Uninstalling](#uninstalling)
- [Troubleshooting](#troubleshooting)
- [FAQ](#faq)
- [Roadmap](#roadmap)
- [Development](#development)
- [Institutional Support & Custom Extensions](#institutional-support--custom-extensions)

## What it shows

- **A live network diagram**, drawn with [Cytoscape.js](https://js.cytoscape.org/):
  - each student is a node; all teaching staff are merged into one **Tutor** node;
  - a line joins two people who have replied to each other, and gets thicker with every reply;
  - node size grows with the number of peers a student is connected to.
- **Three headline figures:**
  - *connections*: pairs of people who have exchanged replies;
  - *network density*: the share of all possible pairs that are connected;
  - *students flagged*.
- **Flags for a friendly check-in.** A student is flagged in red with a dashed halo when either:
  - they have replied to or from two people or fewer; or
  - they were active in the course on two days or fewer over the last three weeks.

  All three numbers can be changed in the settings.
- **A week slider** ("Show activity up to week N") to replay the course week by week:
  - nodes stay in place while connections fade in, so you can see when a student dropped out of the conversation;
  - the play button animates the weeks.
- **A detail card** for any student. It shows:
  - replies posted and received;
  - peers connected;
  - their *bridging* score: how much they link other students together (see [How the network is built](#how-the-network-is-built));
  - active days;
  - how many times they visited the course: up to the week shown, and over the activity window;
  - about how long they spent in the course (see [Course visits and time in the course](#course-visits-and-time-in-the-course));
  - when they last accessed the course;
  - a weekly activity sparkline;
  - links to their profile and forum posts.

  Hover over a figure's name for how it is worked out.
- **Filters**, in menus above the report. A menu only appears when it has something to offer, and changing one keeps the others.
  - **Forum:** one forum, or all forums.
  - **Group:** Moodle's group menu. In courses set to *No groups*, where Moodle shows no group menu, the report offers the course's groups in a menu of its own.
  - **Cohort:** the students in one cohort. The menu lists the site and category cohorts with members in the course.
  - **Colour by tutorial group**, a switch on the diagram.
  - **Show who replies to whom**, a switch that adds arrows to the lines: an arrow points at the person who was replied to.
- **Find a student**, a search field above the diagram: type part of a name to ring the people who match, fade everyone else, and show only their rows in the table. Press Enter to select the first of them.
- **The table**, under **Show as table**, with the same figures for every student. **Download** it as CSV, Excel, ODS or any other format your site offers, for the week on the slider. The download adds each student's last access to the course, course visits and time in the course (in minutes), over the activity window and since the start.
- **A category overview** for programme leaders: every course in a category at its current week, and the students flagged in two or more of them. See [Category overview](#category-overview).
- **Weekly summaries** for tutors who ask for them: a message every Monday listing the students to check in with. See [Weekly summaries](#weekly-summaries).

| Select a student | Replay the early weeks |
|---|---|
| ![A flagged student selected, with the detail card showing their replies, peers, bridging score, active days, course visits, time in the course, last access and weekly active days](docs/screenshots/student-detail.png) | ![The network at week 6, with fewer connections and fewer students flagged](docs/screenshots/early-weeks.png) |
| **Find a student** | **Show who replies to whom** |
| ![A search for "keiko" rings Keiko Tanaka in the diagram and fades everyone else](docs/screenshots/find-student.png) | ![Arrows on the replies of a selected student who links the tutorial groups](docs/screenshots/reply-arrows.png) |

![The table under "Show as table", with a Bridging column and a Download button below it](docs/screenshots/table.png)

## Requirements

| | |
|---|---|
| **Moodle** | 4.5 to 5.3. Your version is shown at the bottom of *Site administration › Notifications*. |
| **PHP** | 8.1 or later, as required by your Moodle version. |
| **Database** | Any database your Moodle version supports. CI tests PostgreSQL and MariaDB. |
| **Log store** | Optional. The standard log, or another internal log store, gives the active-day figures. Without one, the report still works and flags students on connections only. |
| **Browser** | Any browser Moodle supports. The diagram needs JavaScript; without it, the report shows the same figures as a table. |
| **Cron** | Only for the weekly summaries: Moodle's cron must run, as it should on any site. |

**Support for Moodle releases.** Each release supports the Moodle versions in the table above. The tests run every week against them and against Moodle's development branch, so problems with a new Moodle release show up before it comes out. A new Moodle version is added once it is released and the tests pass on it.

## Installation

You need to be a site administrator. Choose one of the four ways below to put the code in place, then [finish the installation](#finish-the-installation).

**Where the plugin goes.** Whichever way you install, the plugin's folder must be named `forumsna` and sit in the `report` folder of your Moodle code. Below, `<moodle>` is the folder that holds Moodle's `config.php`.

| Moodle version | Plugin folder |
|---|---|
| 4.5 and 5.0 | `<moodle>/report/forumsna` |
| 5.1 and later | `<moodle>/public/report/forumsna` |

### Option A: from the Moodle plugins directory

Once the plugin is listed in the [Moodle plugins directory](https://moodle.org/plugins/):

1. Go to *Site administration › Plugins › Install plugins*.
2. Choose to install from the Moodle plugins directory, search for *Forum SNA*, and select **Install now** for your site.

### Option B: upload a ZIP file

This needs a web server that can write to the `report` folder, and `$CFG->disableupdateautodeploy` must not be set to `true` in `config.php`. Otherwise, use option C or D.

1. Get a ZIP file:
   - a release ZIP from the [releases page](https://github.com/giganticwork/moodle-report_forumsna/releases), once one is published; or
   - the latest code, from the repository's **Code › Download ZIP** button on GitHub.
2. Go to *Site administration › Plugins › Install plugins*.
3. Drop the ZIP file into **ZIP package**.
4. **For a GitHub "Download ZIP" file only:** select **Show more...** and type `forumsna` in **Rename the root directory**. GitHub names the folder inside the ZIP after the repository and branch (`moodle-report_forumsna-master`), and Moodle needs it to be named after the plugin.
5. Select **Install plugin from the ZIP file**. Check the validation report, then select **Continue**.

### Option C: with git

Use this if you deploy Moodle with git: updating is then a `git pull`. From the `<moodle>` folder:

- Moodle 4.5 and 5.0:

  ```bash
  git clone https://github.com/giganticwork/moodle-report_forumsna.git report/forumsna
  ```

- Moodle 5.1 and later:

  ```bash
  git clone https://github.com/giganticwork/moodle-report_forumsna.git public/report/forumsna
  ```

If your Moodle code is itself a git checkout, tell it to ignore the plugin, so the plugin's files don't show up as changes to Moodle (use `/public/report/forumsna/` on Moodle 5.1 and later):

```bash
echo '/report/forumsna/' >> .git/info/exclude
```

### Option D: copy the files

1. Download and unzip the code, as in option B.
2. Rename the unzipped folder to `forumsna`.
3. Copy it to the plugin folder shown in the table above, so that `version.php` ends up at `report/forumsna/version.php` (or `public/report/forumsna/version.php`).
4. Make sure the web server's user can read the files.

### Finish the installation

Do one of these:

- **In the browser:** log in as an administrator and go to *Site administration › Notifications*. Moodle lists *Forum SNA* under the plugins to install. Select **Upgrade Moodle database now**. Moodle then shows the plugin's settings: you can keep the defaults and change them later.
- **From the command line:** in the `<moodle>` folder (the CLI scripts stay there on every version, including 5.1 and later), run the upgrade as your web server's user. Replace `www-data` with that user. The settings get their default values.

  ```bash
  sudo -u www-data php admin/cli/upgrade.php --non-interactive
  ```

### Check the installation

1. Go to *Site administration › Plugins › Plugins overview* and search for `forumsna`. *Forum SNA* should be listed under *Reports*, with release 1.0.0 or later.
2. Open a course where you are a teacher. **More › Reports** should now list **Forum SNA**.

## Setting up

The report works straight after installation with sensible defaults. Go through these checks once for the site, then once for each course that uses it.

### For the site

1. **Review the flagging rule** at *Site administration › Plugins › Reports › Forum SNA*. By default a student is flagged with two peer connections or fewer, or two active days or fewer over the last three weeks. See [Settings](#settings) for every option.
2. **Check who counts as a student** at *Site administration › Grades › General settings › Graded roles*. The report treats users who hold one of these roles as students; on most sites this is *Student*. If no role is ticked, the report says so and has no students to show.
3. **Keep a log store enabled** for the active-day figures:
   - At *Site administration › Plugins › Logging › Manage log stores*, enable the *Standard log*. The *External database log* can't be used: the report reads Moodle's own log table.
   - At *Site administration › Plugins › Logging › Standard log*, check **Keep logs for**. Logs deleted before a course ends no longer count as active days. Keep them for at least as long as your longest course, or at least for the activity window if you only need the flags.
4. **Decide who can see the report.** The capability is `report/forumsna:view`:
   - By default, it's given to teachers, non-editing teachers and managers. When the plugin is installed, it copies the permissions of `report/participation:view` (the course participation report), so roles you had already allowed to see that report can see this one too.
   - To change it for the whole site, go to *Site administration › Users › Permissions › Define roles*, edit the role and search for `forumsna`.
   - To change it for one course, go to the course's *Participants* page and choose **Permissions** from the menu at the top.
   - The report shows named students' activity, so the capability carries a personal-data risk. Give it only to staff who support students. Whatever their role, viewers only see forum data they could already see in the forums.
   - The **category overview** needs `report/forumsna:viewcategory` in the category, which only managers have by default, **and** `report/forumsna:view` in each course it lists. To give programme leaders the overview, assign them a role with both in their category, for example *Manager*, or a role of your own based on *Non-editing teacher* with `report/forumsna:viewcategory` allowed.
5. **Weekly summaries (optional).** They are on by default: teachers see an **Email me a weekly summary** button on the report. The scheduled task *Send Forum SNA weekly summaries* sends them every Monday at about 6:00, in the server's time zone. To change the day or time, edit the task at *Site administration › Server › Tasks › Scheduled tasks*. To turn summaries off, untick **Allow weekly summaries** in the plugin's settings. People choose how they get them (notification, email or both) in their own *Notification preferences*, under *Weekly summary of students to check in with*.
6. **Sites with several web servers:** computed networks are kept in Moodle's application cache, as *Computed forum networks*. Make sure application caches are shared between your servers, as Moodle requires anyway. You can map the cache to a store, such as Redis, at *Site administration › Plugins › Caching › Configuration*.

### For each course

1. **Set the course dates** in the course settings. Week 1 starts on the **Course start date**. The slider ends at the **Course end date**, or today if the course has none. Courses longer than 52 weeks show their latest 52 weeks; earlier replies are counted in the first week shown.
2. **Add tutorial groups (optional)** under *Participants › Groups*. The first three groups, by name, each get their own colour; the rest share *Other or no group*. To choose which groups are coloured, put them in a grouping and choose it as the **Default grouping** in the course settings. The **Group** menu lists the same groups, whatever the course's group mode.
3. **Check the group mode.** In *Separate groups* forums, staff without *Access all groups* (by default, non-editing teachers) only see their own groups' discussions. If the course itself uses separate groups, they must belong to a group to open the report.
4. **Cohorts (optional).** Cohorts of the site or the course's categories that have members in the course appear in the **Cohort** menu. Teachers see visible cohorts. Hidden cohorts are only listed for people with `moodle/cohort:view` in the cohort's category or on the site, such as managers. Manage cohorts at *Site administration › Users › Accounts › Cohorts*.
5. **Use forums with replies.** The report counts replies in every forum the viewer can see. Opening posts of discussions don't count, so a forum where students only start discussions adds no connections.

### Scripted set-up

Settings can be changed from the command line, from the `<moodle>` folder. The names are listed under [Settings](#settings).

```bash
sudo -u www-data php admin/cli/cfg.php --component=report_forumsna --name=activitywindow --set=4
```

To fix values so they can't be changed on the settings page, add them to `config.php`:

```php
$CFG->forced_plugin_settings = [
    'report_forumsna' => [
        'connectionthreshold' => 2,
        'showcredit' => 0,
    ],
];
```

## Using the report

1. Open a course and go to **More › Reports › Forum SNA**.
2. To focus on part of the course, choose from the **Forum**, **Group** and **Cohort** menus above the report.
3. Drag the week slider, or press play, to see how the network grew over the course.
4. Click a node, or a name in the table, to see that student's figures. To find someone, type part of their name in **Find a student**, then press Enter to select them; press Escape to clear the search.
5. Turn on **Show who replies to whom** to see the direction of the replies.
6. Open **Show as table** to see the same information as an accessible table. To save it, choose a format under the table and select **Download**. The file is for the week on the slider, with the forum, group and cohort chosen in the menus.
7. To get the flagged students by message every week, select **Email me a weekly summary**.

### Category overview

Programme leaders and managers can see every course of a category at once:

1. Go to the category, for example from *Site administration › Courses › Manage courses and categories*, or the course index.
2. Choose **Forum SNA** from the category's **More** menu.

The overview lists the courses of the category and its subcategories, each at its current week:

- the week, students, connections, density, students flagged, and the share flagged, with a link to the course's report;
- then the **students flagged in two or more courses**, with those courses.

By default it shows the courses **in progress**: started, and with no end date or one still to come. Choose **All** in the **Courses** menu to include the others. Both tables can be downloaded.

![The category overview: four courses with their figures, then three students flagged in two or more courses](docs/screenshots/category-overview.png)

A course is only listed if you can see its report. If you only see some of its groups, because it uses separate groups and you can't access all groups, it is listed without figures: open its report for your groups' figures. Above the **Largest category overview** setting, the overview links to the subcategories instead.

### Weekly summaries

Select **Email me a weekly summary** on a course's report to get, every week, a message listing the students the report flags there, each with the reason: few connections, few active days, or both. Each person subscribes for themselves, course by course; select **Stop weekly summaries** to stop.

- The summary uses the course's current week and the site's flagging rule, and shows what the report would show you: if you only see your own groups, it covers those groups.
- It only comes when someone is flagged, and only while the course is in progress.
- If you lose access to the report, for example when your enrolment ends, summaries stop; they start again if your access comes back.

![A weekly summary in Moodle's notifications: five students, each with the reason they are flagged](docs/screenshots/weekly-summary.png)

### Keyboard use

Tab to the diagram, then:

| Key | Action |
|---|---|
| Arrow keys | Move between people |
| Enter or Space | Select |
| Escape | Clear the selection |

In **Find a student**, Enter selects the first person found and Escape clears the search.
| `+`, `-`, `0` | Zoom in, zoom out, fit to view |

A screen reader announces each person and each week change.

## Settings

*Site administration › Plugins › Reports › Forum SNA*

| Setting | Name | Default | What it does |
|---|---|---|---|
| Connection threshold | `connectionthreshold` | 2 | Flag students with this many peer connections or fewer (0 to 10). The Tutor counts as one. |
| Active-day threshold | `activitythreshold` | 2 | Flag students with this many active days or fewer in the activity window (0 to 20). |
| Activity window | `activitywindow` | 3 weeks | The weeks, ending at the selected week, over which active days are counted (1 to 8). Course visits and time in the course are also given over this window. |
| A visit ends after | `visitgap` | 30 minutes | A pause longer than this between two of a student's actions in the course starts a new visit, and isn't counted as time in the course (5 minutes to 2 hours, in seconds: `1800`). |
| Largest network to draw | `maxnodes` | 300 people | Bigger courses show the table only, so the page stays fast. Bridging scores are only computed for networks this size or smaller. |
| Largest category overview | `maxcourses` | 50 courses | Above this number of courses (25, 50, 100 or 200), the category overview links to the subcategories instead of building every course's network. |
| Reuse results for | `cachettl` | 5 minutes | How long a computed network is cached, in seconds (`300`). `0` turns the cache off. |
| Show credit link | `showcredit` | On | A small "by Gigantic Work" credit and methodology link below the report. |
| Allow weekly summaries | `summaries` | On | Lets people subscribe to a weekly summary of a course's flagged students. Turning it off stops all summaries and hides the button; subscriptions are kept. |

Threshold values outside their range, for example set from the command line, are brought back into range.

The capability `report/forumsna:view` controls who can see the report, download it and subscribe to its summary. By default, it's teachers, non-editing teachers and managers. `report/forumsna:viewcategory` controls the category overview; by default, it's managers.

## How the network is built

- **Students** are users with an active enrolment and one of the site's *graded roles* (usually Student). Suspended, expired or not-yet-started enrolments, and enrolment methods that are turned off, don't count. Someone with both a student role and a staff role counts as a student.
- **The Tutor** node merges everyone else who replied and holds a staff role in the course, or is a site administrator.
- **A connection** is made when one person replies to another person's forum post. Opening posts and replies to yourself don't count. Replies to or from people who are neither students nor staff (for example, former students) are left out.
- **Active days** are the days on which a student did something in the course that Moodle logs as participation (for example viewing, posting or submitting). Each day counts once, however much happened. Actions done through *Log in as* don't count.
- **Weeks** run from the course start date to its end date, or to today if it has none. The slider covers up to the latest 52 weeks.
- **Bridging** is a student's *betweenness centrality* in the students' own network, as a percentage. Take every pair of other students who are connected, directly or through others: bridging is the share of the shortest paths between them that pass through this student. The Tutor is left out, so a high score means a student who links other students who would otherwise be apart. With fewer than three students, every score is 0. It is computed for the week on the slider, and only when the diagram is drawn.
- **Direction** counts each reply from the person who wrote it to the person they replied to. The arrows are a visual aid: the table gives replies posted and received.
- **Peers connected and density include the Tutor.** A student who has only exchanged replies with staff has one connection, and *network density* counts the Tutor node among the people who could be connected.
- **"Up to week N"** includes week N itself: everything up to the end of that week.
- **Days and weeks are counted from the start of the window** (normally the course start date) in blocks of 24 hours and 7 days, not by calendar dates in your time zone. Around a daylight-saving change, a day boundary can move by an hour.
- **Replies and activity at the edges of the window.** Replies from before the window count in its first week, and replies after it in its last, so the network at the last week includes every reply. Active days, visits and time only count actions inside the window. The two differ only for courses longer than 52 weeks, or with replies after the course end date.

### Course visits and time in the course

Moodle doesn't record how long people spend in a course, so the report works it out from the same log entries as active days (actions logged as participation, not through *Log in as*):

- **Last access to course** is the time of the student's latest action in the course, up to the end of the week shown.
- **Course visits** are runs of actions with no pause longer than *A visit ends after* (30 minutes by default) between them. A longer pause starts a new visit. A visit counts in the week it starts.
- **Time in the course** adds up the pauses between consecutive actions within each visit. A visit with a single action adds no time, and time spent reading a page before leaving isn't seen, so the estimate errs on the low side. Each pause counts in the week of the action that ends it.

Visits and time are given up to the week shown, and over the activity window (the last three weeks by default). The detail card shows last access in your language's short date and time format. In downloads, time is in whole minutes, rounded half up, and last access is written as `YYYY-MM-DD HH:MM` in your time zone, so it sorts as text.


The [methodology guide](https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/) explains the measures and how to act on them.

## Privacy and security

- **The report only shows what the viewer may already see:**
  - forums they can open;
  - private replies only where they may read them;
  - only their own groups in separate-groups forums;
  - only the cohorts Moodle would list for them in the course: visible ones, and hidden ones only with `moodle/cohort:view`;
  - timed discussions and Q and A forums follow the forum's own rules.
- **One thing is stored: weekly summary subscriptions.** The table `report_forumsna_subs` records who asked for a summary of which course, and when. The privacy API exports and deletes these records, and they are deleted with the course or the person. The summaries are sent as Moodle notifications, which Moodle's messaging keeps and its own privacy provider covers.
- **Summaries are built as their recipient.** Each person's summary is built with their own access to the course, in their own language, and stops when they can no longer see the report.
- **Downloads hold the same data as the page.** They need the same capability as the report. Names that start like a spreadsheet formula (`=`, `+`, `-`, `@`) are prefixed with an apostrophe in CSV, Excel and ODS files, so opening a file never runs one.
- **Last access follows Moodle's hidden user fields.** If *Hide user fields* (`hiddenuserfields`) includes *Last access*, only people with `moodle/course:viewhiddenuserfields` see last access times, in the detail card and the download, as on the course's Participants page. Visits and time in the course stay visible: they come from the same course log as active days.
- **Cached results are per audience.** Each viewer's network is stored under a key built from everything that decides what they can see, so two people with different access never share a cached result.
- **Every view and download is logged**, with the events *Forum SNA report viewed*, *Forum SNA report downloaded* and *Forum SNA category overview viewed*.
- **No external requests.** Cytoscape.js is bundled with the plugin. Nothing is loaded from a CDN, and there's no tracking.

## Performance

- **Server:**
  - about five indexed database queries per page; visits and time are aggregated by the database, one row per student and week;
  - replies are aggregated in PHP;
  - results are cached for five minutes by default.
- **Browser:**
  - the layout is computed once and is the same on every load;
  - moving the slider only recolours and resizes existing elements.
- **Large courses:** above the *Largest network to draw* setting, only the table is shown, without the bridging scores. Bridging takes time proportional to students times connections, so it is only computed for networks that are drawn.
- **Category overview:** each course's network is built as for its own report, and shares its cache. Above *Largest category overview*, the overview links to the subcategories instead.
- **Weekly summaries:** the task builds one network per subscriber and course, from the same cache, once a week.

## Accessibility

- **Colour is never the only cue.** Group names appear in the legend, the tooltip, the detail card and the table, and flags carry a "Check in" label.
- **Colour-blind safe palettes.** The group colours and the flag red were checked for common colour-vision deficiencies, with separate colours for dark mode.
- **Keyboard and screen readers.** The diagram can be used from the keyboard, and announces changes through a live region, including how many people a search finds.
- **Reduced motion.** Animations are turned off when the user's system asks for reduced motion.

## Translating

Forum SNA's text is in English, in `lang/en/report_forumsna.php`. Once the plugin is in the [Moodle plugins directory](https://moodle.org/plugins/), it can be translated in [AMOS](https://lang.moodle.org/), Moodle's translation tool, like any other plugin:

1. Log in to [lang.moodle.org](https://lang.moodle.org/) and open the translator.
2. Choose your language and the component `report_forumsna`, and translate the strings.
3. Once approved, the translations reach sites in Moodle's language packs. Sites get them with *Site administration › Language › Language packs*, or when the packs update.

Please translate in AMOS rather than sending `lang/xx` files in pull requests: AMOS is where language-pack maintainers review them. From 1.0.0, a string whose meaning changes gets a new identifier, so existing translations are never wrong.

## Upgrading

1. Back up your site, as for any plugin upgrade.
2. Replace the code, the same way you installed it:
   - **Git:** run `git pull` in the plugin folder.
   - **ZIP upload:** upload the new ZIP as in [option B](#option-b-upload-a-zip-file). Moodle replaces the existing folder.
   - **Copied files:** delete the old `forumsna` folder first, then copy in the new one, so no old files are left behind.
3. Go to *Site administration › Notifications*, or run `php admin/cli/upgrade.php --non-interactive`. Moodle purges its caches as part of the upgrade, so no old networks are shown.

### From 1.0.0

The upgrade adds the setting **A visit ends after** (30 minutes). Cached networks from 1.0.0 are not reused, because the network format changed (version 3).

### From 0.2.0

The upgrade creates the plugin's first database table, for weekly summary subscriptions, and adds:

- the settings **Allow weekly summaries** (on) and **Largest category overview** (50), with their defaults;
- the capability `report/forumsna:viewcategory`, for managers;
- the notification *Weekly summary of students to check in with*, and the scheduled task *Send Forum SNA weekly summaries*.

Cached networks from 0.2.0 are not reused, because the network format changed.

### From 0.1.0 (*Forum interaction network*)

Release 0.1.0 was published as *Forum interaction network*, component `report_forumnetwork`, in the folder `report/forumnetwork`. From 0.2.0 the plugin is *Forum SNA*, component `report_forumsna`, so Moodle treats it as a new plugin and keeps nothing from the old one:

1. Note your settings, and any role overrides for `report/forumnetwork:view`.
2. Uninstall *Forum interaction network* as described in [Uninstalling](#uninstalling), with `--plugins=report_forumnetwork` on the command line, and delete the `forumnetwork` folder.
3. Install Forum SNA as a new plugin, then enter the settings again, and the role overrides for `report/forumsna:view`.

## Uninstalling

1. Go to *Site administration › Plugins › Plugins overview*, find *Forum SNA* and select **Uninstall**, then confirm. From the command line, in the `<moodle>` folder:

   ```bash
   sudo -u www-data php admin/cli/uninstall_plugins.php --plugins=report_forumsna --run
   ```

2. Delete the plugin folder, if Moodle didn't offer to do it for you.

This removes the plugin's table of summary subscriptions, its settings, capabilities, notification, scheduled task and cache. Past events stay in the logs, and summaries already sent stay in people's notifications, like other events and messages.

## Troubleshooting

| What you see | Likely cause | What to do |
|---|---|---|
| No *Forum SNA* under *More › Reports* | The installation isn't finished, or your role lacks `report/forumsna:view`. | Visit *Site administration › Notifications*. Check the role's permissions in the course. |
| "Sorry, but you need to be part of a group to see this page." | The course uses separate groups, you can't access all groups, and you aren't in a group. | Add yourself to a group, or give your role *Access all groups*. |
| "There are no forums in this course that you can see." | The course has no forums, or they are hidden from you or restricted. | Add a forum, or check its visibility and access restrictions. |
| "No roles are set as graded roles, so the report cannot tell who the students are." | The *Graded roles* setting is empty. | Tick *Student* at *Site administration › Grades › General settings › Graded roles*. |
| "There are no active students to show." | Nobody in the course, or the selected group, has an active enrolment and a graded role. | Check *Participants*: enrolments may be suspended, expired, not started yet, or through a disabled enrolment method. Try another group. |
| "Activity data is not available because no internal log store (such as the standard log) is enabled." | No internal log store is enabled. | Enable the *Standard log*. Until the cached network expires (*Reuse results for*), the notice may still show. |
| "This network has N people, more than the M the diagram is set to draw." | The course is bigger than *Largest network to draw*. | Raise that setting, or narrow the report with the group or forum selector. |
| New replies don't appear yet | Results are reused for the time in *Reuse results for*. | Wait, lower the setting, or purge caches at *Site administration › Development › Purge caches*. |
| Active days are lower than expected | Logs were deleted by *Keep logs for*, the log store was enabled recently, or the activity was done through *Log in as*. | Check the log settings in step 3 of [Setting up](#for-the-site). |
| No *Cohort* menu, or a cohort is missing from it | The cohort has no members with an active enrolment in the course, or it's hidden and you don't have `moodle/cohort:view`. Cohorts of other categories are never listed. | Add the students to the cohort, or make the cohort visible, at *Site administration › Users › Accounts › Cohorts*. |
| The weeks don't match the teaching calendar | The course start or end date is wrong. | Correct them in the course settings. |
| A member of staff appears as a student | They also hold a student role in the course. | Remove their student role, if it isn't needed. |
| Someone who replied isn't in the diagram | They aren't a current student or staff: for example, a suspended or unenrolled student. | Nothing: this is expected. |
| The diagram area stays empty | JavaScript is blocked, or the browser has old JavaScript after an upgrade. | Purge caches, reload the page, and check the browser console. |
| No **Download** under the table, or no format to choose | All data formats are turned off. | Enable at least one at *Site administration › Plugins › Data formats › Manage data formats*. |
| No *Bridging* column | The course is bigger than *Largest network to draw*. | Raise that setting, or narrow the report with the group or forum selector. |
| No **Email me a weekly summary** button | Summaries are turned off. | Tick **Allow weekly summaries** in the plugin's settings. |
| A weekly summary doesn't arrive | Nobody was flagged; the course hasn't started or has ended; the task hasn't run; or the person turned the notification off. | Check the course dates, the task's last run at *Site administration › Server › Tasks › Scheduled tasks*, and the person's *Notification preferences*. Run the task by hand with `php admin/cli/scheduled_task.php --execute='\report_forumsna\task\send_summaries'`. |
| No **Forum SNA** in a category's **More** menu | Your role lacks `report/forumsna:viewcategory` in the category. | Assign a role with it, such as *Manager*, in the category. |
| A course is missing from the category overview | It isn't in progress, or you can't see its report. | Choose **All** in the **Courses** menu, or check your role in the course. |
| "You see only some groups of this course." | The course uses separate groups, and you can't access all groups. | Open the course's report for your groups' figures. |
| "This overview would cover N courses, more than the M it is set to show at once." | The category has more courses than *Largest category overview*. | Open a subcategory, show only courses in progress, or raise the setting. |

## FAQ

**Why are so many students flagged early in the course?**
In the first weeks most students haven't replied to anyone yet. Move the slider to the current week, or adjust the thresholds in the settings.

**Why do some posts not count?**
Only replies to *another person's* post count. Opening posts of discussions and replies to yourself are left out. Deleted posts are left out too.

**What does a high bridging score mean?**
That many of the shortest reply paths between other students go through this student: they link people who would otherwise be apart, often across groups. A student who bridges two groups that don't talk to each other is worth knowing about, both to encourage and because the groups lose their link if they go quiet.

**Why only three group colours?**
More colours become hard to tell apart, especially for colour-blind users. The first three groups, by name, get their own colour; the rest share "Other or no group". You can also use the **Group** menu to focus on one group.

**Does it work with Moodle's dark mode?**
Yes. The report follows the theme's colours, and switches to its own dark-mode palette on themes that support it.

![Forum SNA in dark mode](docs/screenshots/dark-mode.png)

## Roadmap

Plans, not promises. Dates depend on feedback and on [sponsorship](#institutional-support--custom-extensions). Suggestions are welcome in the [issue tracker](https://github.com/giganticwork/moodle-report_forumsna/issues).

**Delivered in 1.0 (stable)**
- Download the table as CSV, Excel, ODS, or any data format the site offers.
- Translation-ready strings, frozen for [AMOS](https://lang.moodle.org/) (see [Translating](#translating)).
- Tests every week against the supported Moodle versions and Moodle's development branch.
- A *bridging* score (betweenness centrality), to find students who link others together.
- Arrows showing who replies to whom.
- A category overview for programme leaders.
- Weekly summaries of flagged students, for tutors who ask for them.

**Ongoing**
- Support for each new Moodle release, as it comes out.
- Translations, as translators contribute them in AMOS.
- Feedback from courses on the flagging rule and its defaults.

## Development

### Test environment

You need a Moodle 4.5 or later checkout with the plugin installed as above, its Composer dependencies (`composer install` in `<moodle>`), and a database.

1. Add the test settings to `config.php`. The data folders must be empty folders of their own, outside the web root:

   ```php
   $CFG->phpunit_prefix = 'phpu_';
   $CFG->phpunit_dataroot = '/var/www/phpu_moodledata';
   $CFG->behat_prefix = 'bht_';
   $CFG->behat_dataroot = '/var/www/bht_moodledata';
   $CFG->behat_wwwroot = 'http://127.0.0.1:8000';
   ```

2. Set up the PHPUnit environment, then run the plugin's tests. Commands run in `<moodle>`; on Moodle 5.1 and later, the `admin/tool` scripts are under `public/`, so the first command is `php public/admin/tool/phpunit/cli/init.php`.

   ```bash
   php admin/tool/phpunit/cli/init.php
   ```

   ```bash
   vendor/bin/phpunit --testsuite report_forumsna_testsuite
   ```

   To run one file, give its path from `<moodle>` (on Moodle 5.1 and later, it starts with `public/`):

   ```bash
   vendor/bin/phpunit report/forumsna/tests/local/network_builder_test.php
   ```

   The set-up needs the `en_AU.UTF-8` locale on the server, and `max_input_vars` of at least 5000 in PHP's command-line settings.

3. Set up Behat, serve Moodle's web root at `behat_wwwroot` in a second terminal, and run the plugin's features. On Moodle 5.1 and later, the first command is `php public/admin/tool/behat/cli/init.php` and the web root is `-t public`.

   ```bash
   php admin/tool/behat/cli/init.php
   ```

   ```bash
   php -S 127.0.0.1:8000 -t .
   ```

   ```bash
   vendor/bin/behat --config <behat dataroot>/behatrun/behat/behat.yml --tags=@report_forumsna
   ```

   Scenarios tagged `@javascript` need Selenium and Chrome. To run the others without a browser, use `--tags='@report_forumsna&&~@javascript'`.

Continuous integration runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on Moodle 4.5 to 5.3: PHP lint, the Moodle code and PHPDoc checkers, Mustache and JavaScript lint, PHPUnit and Behat. See [`.github/workflows/ci.yml`](.github/workflows/ci.yml).

### What the tests cover

| Test | Covers |
|---|---|
| `tests/local/network_builder_test.php` | Building the network and its statistics: node order and ids, reply aggregation, reply directions, flags at their exact thresholds, density rounding, bridging scores, visits, time and last access by week and window, empty and staff-only networks, ids given as strings, JSON round trips. |
| `tests/local/student_table_test.php` | The table and its downloads: columns, rows, the week asked for, last access, visits and minutes in the course, escaping for HTML formats, defusing spreadsheet formulas, a CSV file, file names and percentages. |
| `tests/local/course_summary_test.php` | A course's headline figures, the students flagged and why, and the share flagged. |
| `tests/local/viewer_groups_test.php` | Which groups a person may see, with separate groups and a default grouping. |
| `tests/local/category_report_test.php` | The category overview: subcategories, courses in progress, restricted groups, missing permissions, students flagged in several courses, and its downloads. |
| `tests/local/subscriptions_test.php` | Subscribing and unsubscribing, and deleting by course or person. |
| `tests/task/send_summaries_test.php` | The weekly summaries: their content, own groups only, subscribers only, nobody flagged, the setting, course dates and lost access. |
| `tests/observer_test.php` | Subscriptions go when their course or person is deleted. |
| `tests/local/week_range_test.php` | The week window: missing or inconsistent course dates, week boundaries, and the 52-week cap. |
| `tests/local/course_data_test.php` | Database queries and permissions: hidden forums, separate and forced group modes, private replies, timed discussions, Q and A forums, enrolment states, graded roles, groupings, cohort membership and visibility, log time boundaries, and course visits split at the visit gap. |
| `tests/local/report_test.php` | The report and its cache: the forum, group and cohort filters, expiry to the second, sharing between viewers with the same access, cached notices, empty groups, courses without forums, courses longer than 52 weeks, visits and the visit gap, hidden last access, and week labels in each viewer's time zone. |
| `tests/local/thresholds_test.php` | Reading the flagging rule from the settings, with defaults and clamping. |
| `tests/local/links_test.php` | Credit links and their campaign parameters. |
| `tests/output/network_report_test.php` | Template data and rendering: names with markup or invalid UTF-8, density format, bridging, the download form, whole-sentence strings, week labels, legend, and table-only mode. |
| `tests/event/*_test.php` | The view, download and category overview events, their URLs and their validation. |
| `tests/lib_test.php` | The course and category navigation links, default permissions, block page types, supported log stores and the cache definition. |
| `tests/privacy/provider_test.php` | The privacy API: metadata, contexts, users, export and the three kinds of deletion. |
| `tests/behat/report_forumsna.feature` | The whole page: figures, navigation, permissions, groups, the forum, group and cohort menus, notices, table-only mode, the credit link, bridging, the download form, the week slider, the reply arrows and finding a student. |
| `tests/behat/category.feature` | The category overview: figures, students flagged in several courses, courses not in progress, navigation and permissions. |
| `tests/behat/summaries.feature` | Subscribing and unsubscribing, the setting, and a summary arriving as a notification. |

### JavaScript

The built AMD modules in `amd/build` are committed, so installing needs no build step. After changing `amd/src`, rebuild from `<moodle>` (after `npm install` there):

```bash
npx grunt amd --root=report/forumsna
```

`amd/src/stats.js` mirrors `network_builder::compute_stats()` and `network_builder::compute_bridging()` in PHP, operation for operation, so the table and the diagram always agree to the last digit. Change both together.

## Institutional Support & Custom Extensions

Maintained by Gigantic Work. For institutional deployment, custom report exports, feature sponsorship, or SLA support for Forum SNA, see [https://gigantic.work/plugins/forum-sna/](https://gigantic.work/plugins/forum-sna/).

- **Institutional deployment:** installing, configuring and rolling out the report across faculties, with staff guidance.
- **Custom report exports:** the network and its figures in your own formats, or fed into your analytics.
- **Feature sponsorship:** fund an item on the [roadmap](#roadmap), or one of your own. Sponsored features are released to everyone under the GPL.
- **SLA support:** agreed response times for upgrades and issues.

**Funding.** The **Sponsor** button at the top of this repository links to the same page. Bug reports and questions are free, in the [issue tracker](https://github.com/giganticwork/moodle-report_forumsna/issues).

## Credits

- [Cytoscape.js](https://js.cytoscape.org/) 3.35.0 (MIT licence) draws the diagram.
- Built by [Gigantic Work](https://gigantic.work/), which also offers [Moodle plugin development](https://gigantic.work/moodle-plugin-development/).

## License

Copyright 2026 Gigantic Work.

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. See [LICENSE](LICENSE).
