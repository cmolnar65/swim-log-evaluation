# Swim Log frontend

The plugin serves the integrated interface at home_url('/swimlog/').
WordPress owns the browser session, permissions, database, private source
storage and migrations. No separate application configuration, login handoff
or database is required.

## Routes

The calendar is the landing page. Navigation links use the WordPress site path,
including on subdirectory installations. Existing query parameters are retained
within the new prefix. Readable routes are also available.

| Route | Screen |
| --- | --- |
| /swimlog/calendar/, /swimlog/plans/ | Calendar and planned workouts |
| /swimlog/workouts/ | Workout log |
| /swimlog/goals/ | Goals and text import |
| /swimlog/events/ | Events |
| /swimlog/prescriptions/ | Structured workouts |
| /swimlog/personal-bests/ | Personal bests |
| /swimlog/settings/ | Swimmer configuration |
| /swimlog/integrations/ | Data integrations |

Other screens and actions remain accessible through navigation and
/swimlog/?screen=... . Public workout links use
/swimlog/?public_workout=ID and the plugin's existing visibility and consent
rules. Private views require a valid WordPress browser session and the
swimmer capability. Writes additionally require the appropriate capability,
owner checks and action-specific nonces.

## Hosting

Use HTTPS and configure WordPress to recognize HTTPS behind any reverse proxy.
The frontend permits HTTP on loopback for local development. Pretty permalinks
and normal WordPress rewrite handling must be available. The plugin registers
its rewrite rule on activation and refreshes it once when needed. The prefix
takes precedence over a WordPress page with the same slug.

Exclude /swimlog/ and its descendants from full-page and CDN caching. The
frontend sends no-store headers, but a cache that responds before WordPress
must also be configured to bypass these routes. Existing private storage and
its web-root checks still apply.

This integration does not redirect or modify the separately hosted standalone
application. Site administrators can decide when to retire that installation
after testing the new interface.

## Source and license

The interface is adapted from cmolnar65/swimlog-standalone at
f75037e5ec85eeb4de19c209411206b3eb68b830. The original GPL version 3
license is included in frontend/LICENSE. The plugin's existing code remains
GPL-2.0-or-later, with the combined distribution available under GPLv3.
