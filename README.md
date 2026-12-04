# Forum interaction network for Moodle

**A social network analysis (SNA) report for Moodle forums.** It shows who replies to whom in a course and flags the students who are isolated or have gone quiet, so tutors can check in early.

[![Moodle 4.5–5.3](https://img.shields.io/badge/Moodle-4.5%E2%80%935.3-f98012)](https://moodle.org/)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPLv3%2B-blue)](LICENSE)
[![CI](https://github.com/cyruschan360/moodle-forum-network/actions/workflows/ci.yml/badge.svg)](https://github.com/cyruschan360/moodle-forum-network/actions/workflows/ci.yml)

`report_forumnetwork` is a course report plugin. It recreates the forum interaction network from the [Moodle learning analytics demo](https://gigantic.work/demos/moodle-learning-analytics/) by Gigantic Work, using your course's own forum replies and activity logs. The [forum network methodology guide](https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/) explains how the network is built and how to read it.

![Forum interaction network: the Tutor and students coloured by tutorial group, with flagged students in red](docs/screenshots/forum-network.png)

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
  - active days;
  - a weekly activity sparkline;
  - links to their profile and forum posts.
- **Filters:**
  - colour by tutorial group;
  - the standard Moodle group selector;
  - one forum or all forums.

| Select a student | Replay the early weeks |
|---|---|
| ![A flagged student selected, with the detail card showing their replies, peers and weekly active days](docs/screenshots/student-detail.png) | ![The network at week 6, with fewer connections and more students flagged](docs/screenshots/early-weeks.png) |

## Requirements

- Moodle 4.5 to 5.3.
- PHP 8.1 or later, as required by your Moodle version.
- The standard log, or another internal log store, for the active-day figures. Without one, the report still works and flags students on connections only.

## Installation

**From the Moodle plugins directory:** go to *Site administration › Plugins › Install plugins* and search for *Forum interaction network*.

**From a ZIP file:**
1. Download the ZIP from the [releases page](https://github.com/cyruschan360/moodle-forum-network/releases).
2. Upload it at *Site administration › Plugins › Install plugins*.

**With git:**
1. Clone the repository into the `report/forumnetwork` folder of your Moodle code. On Moodle 5.1 and later, that folder is `public/report/forumnetwork`.

   ```bash
   git clone https://github.com/cyruschan360/moodle-forum-network.git report/forumnetwork
   ```

2. Visit *Site administration › Notifications* to complete the installation.

## Using the report

1. Open a course and go to **More › Reports › Forum interaction network**.
2. Drag the week slider, or press play, to see how the network grew over the course.
3. Click a node, or a name in the table, to see that student's figures.
4. Open **Show as table** to see the same information as an accessible table.

### Keyboard use

Tab to the diagram, then:

| Key | Action |
|---|---|
| Arrow keys | Move between people |
| Enter or Space | Select |
| Escape | Clear the selection |
| `+`, `-`, `0` | Zoom in, zoom out, fit to view |

A screen reader announces each person and each week change.

## Settings

*Site administration › Plugins › Reports › Forum interaction network*

| Setting | Default | What it does |
|---|---|---|
| Connection threshold | 2 | Flag students with this many peer connections or fewer. The Tutor counts as one. |
| Active-day threshold | 2 | Flag students with this many active days or fewer in the activity window. |
| Activity window | 3 weeks | The weeks, ending at the selected week, over which active days are counted. |
| Largest network to draw | 300 people | Bigger courses show the table only, so the page stays fast. |
| Reuse results for | 5 minutes | How long a computed network is cached. |
| Show credit link | On | A small "by Gigantic Work" credit and methodology link below the report. |

The capability `report/forumnetwork:view` controls who can see the report. By default, it's teachers, non-editing teachers and managers.

## How the network is built

- **Students** are users with an active enrolment and one of the site's *graded roles* (usually Student).
- **The Tutor** node merges everyone else who replied and holds a staff role in the course, or is a site administrator.
- **A connection** is made when one person replies to another person's forum post. Opening posts and replies to yourself don't count.
- **Active days** are the days on which a student did something in the course that Moodle logs as participation (for example viewing, posting or submitting). Each day counts once, however much happened.
- **Weeks** run from the course start date to its end date, or to today if it has none. The slider covers up to the latest 52 weeks.

The [methodology guide](https://gigantic.work/tutorials/moodle-learning-analytics-forum-network/) explains the measures and how to act on them.

## Privacy and security

- **The report only shows what the viewer may already see:**
  - forums they can open;
  - private replies only where they may read them;
  - only their own groups in separate-groups forums;
  - timed discussions and Q and A forums follow the forum's own rules.
- **No personal data is stored.** The plugin has no database tables; the privacy API reports this.
- **Cached results are per audience.** Each viewer's network is stored under a key built from everything that decides what they can see, so two people with different access never share a cached result.
- **Every view is logged** with a *Forum interaction network viewed* event.
- **No external requests.** Cytoscape.js is bundled with the plugin. Nothing is loaded from a CDN, and there's no tracking.

## Performance

- **Server:**
  - about four indexed database queries per page;
  - replies are aggregated in PHP;
  - results are cached for five minutes by default.
- **Browser:**
  - the layout is computed once and is the same on every load;
  - moving the slider only recolours and resizes existing elements.
- **Large courses:** above the *Largest network to draw* setting, only the table is shown.

## Accessibility

- **Colour is never the only cue.** Group names appear in the legend, the tooltip, the detail card and the table, and flags carry a "Check in" label.
- **Colour-blind safe palettes.** The group colours and the flag red were checked for common colour-vision deficiencies, with separate colours for dark mode.
- **Keyboard and screen readers.** The diagram can be used from the keyboard, and announces changes through a live region.
- **Reduced motion.** Animations are turned off when the user's system asks for reduced motion.

## FAQ

**Why are so many students flagged early in the course?**
In the first weeks most students haven't replied to anyone yet. Move the slider to the current week, or adjust the thresholds in the settings.

**Why do some posts not count?**
Only replies to *another person's* post count. Opening posts of discussions and replies to yourself are left out. Deleted posts are left out too.

**Why only three group colours?**
More colours become hard to tell apart, especially for colour-blind users. The first three groups, by name, get their own colour; the rest share "Other or no group". You can also use the group selector to focus on one group.

**Does it work with Moodle's dark mode?**
Yes. The report follows the theme's colours, and switches to its own dark-mode palette on themes that support it.

![The forum interaction network in dark mode](docs/screenshots/dark-mode.png)

## Development

- **Unit tests:**

  ```bash
  vendor/bin/phpunit --testsuite report_forumnetwork_testsuite
  ```

- **Behat:**

  ```bash
  vendor/bin/behat --config <behat dataroot>/behatrun/behat/behat.yml --tags=@report_forumnetwork
  ```

- **JavaScript:** after changing it, rebuild with `npx grunt amd --root=report/forumnetwork` from the Moodle root.

Continuous integration runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on Moodle 4.5 to 5.3.

## Credits

- [Cytoscape.js](https://js.cytoscape.org/) 3.35.0 (MIT licence) draws the diagram.
- Built by [Gigantic Work](https://gigantic.work/).

## About Gigantic Work

[Gigantic Work](https://gigantic.work/) designs and builds digital learning platforms. Its services include:
- [Moodle plugin development](https://gigantic.work/moodle-plugin-development/);
- [learning platform projects](https://gigantic.work/learning-platforms/);
- learning analytics like this report.

If you would like a custom report, an integration, or help reading your course data, [get in touch](https://gigantic.work/).

## License

Copyright 2026 Gigantic Work.

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. See [LICENSE](LICENSE).
