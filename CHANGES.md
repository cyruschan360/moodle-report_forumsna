# Changes

## 0.1.0 (2026-12-04)

First release, for Moodle 4.5 to 5.3.

- Course report that draws forum replies as an interactive network with Cytoscape.js:
  - one Tutor node for all teaching staff;
  - students coloured by tutorial group.
- Headline figures: connections, network density and students flagged for a check-in.
- Flagging rule with admin settings: few peer connections, or few active days in a recent window.
- Week slider with play button; nodes keep their place while connections fade in and out.
- Detail card for each student, with a weekly active-day sparkline and links to their profile and forum posts.
- Group selector, forum selector and colour-by-group toggle.
- Accessible table, keyboard navigation, live announcements, reduced-motion support and colour-blind-safe palettes for light and dark themes.
- Respects forum visibility, private replies, separate groups, timed discussions and Q and A forums.
- Results are cached per audience, with a configurable lifetime.
- No external requests; no personal data stored.
