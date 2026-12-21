# Chris's Swim Training Progress and Evaluation

Chris's Swim Training Progress and Evaluation is a WordPress plugin for importing or manually recording, preserving, and evaluating swimming workout history.

The plugin supports FIT and supported CSV workout sources plus first-class manual pool-workout entry, normalized workout/lap/length storage, personal-best evaluation, events, locations, WordPress blocks, and front-end display shortcodes. Original workout source files are preserved so normalized and derived data can be rebuilt without discarding the historical source.

Historical release feature descriptions and earlier v1.3 development notes are preserved in [the readme feature history](docs/readme-feature-history.md). The WordPress readme keeps its standard sections and concise release changelog.

## Current development: v1.6-dev

### Goals and milestone improvements (v1.6-dev, unreleased)

The private Goals screen now supports recurring monthly swimming-distance goals, weekly swim-frequency goals (for example, three swim workouts per Monday-to-Sunday week), and personal-best improvement goals. Monthly distance totals include recorded pool and open-water swim distances in canonical meters and display in the selected course unit; each month is assessed separately. Frequency counts pool and open-water workout records once and excludes the non-preferred member of a reconciled duplicate pair. PB goals snapshot the fastest evaluated time for the exact distance, course and stroke when created, then assess only later performances against the requested improvement.

Each achieved period or PB improvement is written to owner-scoped milestone history. Corrections or removal of an underlying workout or performance do not rewrite recorded achievement dates or values. Schema 2.1 added the milestone table and nullable goal fields, then idempotently snapshots currently achieved legacy goals without changing goal rows. Existing goal types retain their existing target and progress calculations. No goals are exposed through public workout output. See [Goals and milestone history](docs/v1.6-goals-milestones.md).

The Goals page also accepts a batch of plain-text goal descriptions, previews every parsed target and date range, then creates the set together or saves none of them. Date-range swim distance, elapsed swim time, workout counts, single-workout distance/time, workout-duration and new-personal-best targets are supported. Pool and open-water workouts count; land activities do not. The schema 2.2 migration adds nullable duration and count target columns in place. Text parsing remains private to the Goals page; the existing owner-scoped app API accepts structured JSON for the same new goal types.

### Selectable swimming workout detail views (v1.6-dev, unreleased)

Private pool-workout details offer **Table** and **Graphical** views for recorded active lengths and rest. Table intervals can be expanded individually; the graphical view uses separate colors for freestyle (purple), mixed (green), breaststroke (red), butterfly (blue), and backstroke (orange). The views use stored length, stroke, distance, time, stroke-count and SWOLF readings, keep course units consistent, and leave unavailable measurements blank. Intervals are separated only by stored rest records; the display does not infer unrecorded set boundaries. No schema change is required.

### Unified synchronization health dashboard (v1.6-dev, unreleased)

A private **Sync Health** page is available from the Swim Training admin menu and the owner's training dashboard. It summarizes four independent pipelines: scheduled Garmin activities, scheduled Garmin health measurements, opt-in iHealth background measurements, and app-initiated Health Connect batch uploads.

Each card distinguishes **disabled**, **not yet recorded**, **running**, **needs attention**, **stale**, and **last sync succeeded** without treating a partial failure or a pending manual review as a completed clean scan. It shows the most recent attempt, retained most recent fully successful completion, next WordPress scheduled event where applicable, and bounded aggregate result counts. The display does not contact providers, restart jobs, infer missing provider data, or reveal source identifiers, personal measurements, health samples, GPS, API keys, tokens, or raw provider errors. Health Connect pushes are never judged against the hourly cron schedule.

Garmin measurement and iHealth background workers now retain a separate last fully successful completion across later failed/partial attempts; changes to their opt-in categories reset that retained checkpoint. Validated Health Connect upload batches store only aggregate processing counts and UTC timestamps in owner-scoped WordPress user metadata. No schema migration is required. See [Sync Health behavior and privacy](docs/v1.6-sync-health-dashboard.md).

### Import provenance and completeness diagnostics (v1.6-dev, unreleased)

The private recorded-workout detail page now has a read-only **Import provenance and completeness** section for swimming and all supported land sports. It lists owner-scoped attached import records with safe source/format labels, saved processing status, import timestamps and the authoritative import marker where known. For Health Connect, it shows the presence of a source detail payload and the existing possible-duplicate flag. Source labels describe record origin; they do not assert which device measured or populated each normalized field.

The diagnostics distinguish **missing**, **recorded zero**, and **recorded value** for summary metrics, and count stored laps, lengths, GPS points and Health Connect heart-rate samples. Health Connect detail coverage includes speed, cadence, power and exercise-segment sample counts plus availability of energy/elevation/floors summary fields. Missing data is not assumed to be zero, and absence from WordPress does not prove absence on the recording device or provider.

All diagnostics are owner-only, no-cache, read-only and exclude raw source keys, hashes, filenames, provider package IDs, notes, GPS positions and individual health samples. No schema change beyond the existing v1.6-dev 2.0 reconciliation migration is needed. See [Import provenance diagnostics](docs/v1.6-import-provenance-diagnostics.md).

### Owner-reviewed cross-platform duplicate reconciliation (v1.6-dev, unreleased)

The Workouts page now includes **Review possible duplicate workouts**. It compares same-sport recordings from Garmin FIT imports, Health Connect, manual entries and other preserved file sources using bounded start-time differences, overlapping recording intervals, and conservative distance tolerances. When distance or other measurements disagree, it presents the conflict rather than guessing. It displays provider labels and completeness (summary distance/duration/heart rate and counts of laps, lengths, route points, and available heart-rate samples), without including raw GPS positions, health samples, filenames or source identifiers.

An authenticated workout owner may explicitly **link** a pair and select a preferred recording, mark a pair **not duplicates**, or **undo** the review. Each review uses a per-pair nonce and optimistic revision. These decisions are stored only in a private, indexed, owner-scoped ledger; original workout rows, source files, laps, GPS tracks, measurements, photos and public-sharing permissions are never deleted or overwritten. A preferred recording contributes to private and public aggregate totals for the linked pair; the nonpreferred record is excluded from totals, goals and analytics. Both original workouts remain available as individual history and public workout rows, and their details, source files, routes and sharing permissions are not changed. No physical data merge is performed. Deleting a workout or account removes its review decisions, not another source's history. The idempotent schema migration to **2.0** adds the ledger without changing prior records.

See [Duplicate reconciliation and limitations](docs/v1.6-duplicate-reconciliation.md) for review rules and safeguards.

### Cycling parity (v1.6-dev, unreleased)

Cycling is supported in FIT uploads (FIT sport 2), Garmin discovery, optional hourly synchronization and historical imports, private manual entry, and Health Connect. Garmin activity type keys for common ride variants normalize to cycling; availability depends on actual provider records. Existing scheduled-sync selections remain unchanged, so cycling must be selected explicitly.

Health Connect workouts stay private by default. Owner-only workout visibility controls now allow explicit sharing (including cycling), guarded by the existing per-workout nonce/revision and global Public Results permission. Route geometry has separate consent controls; health measurements and raw Health Connect details are not included in public output.

The owner-authenticated, read-only data-portability API retains a swim-only default for compatibility. To include private land workouts, use `include_land=1` or filter `workout_type=cycling` (or another supported land type). Land access additionally requires the owner's land-management permission. Those summary endpoints do not return route geometry, notes, source identifiers or Health Connect detail samples. The Android app API has a separate, owner-scoped route endpoint protected by `location:read`.

### Android Health Connect export and route detail (v1.6-dev, unreleased)

The app API now provides `GET /health-connect/export-workouts`, a private cursor feed for changed workouts the connected owner may export to Health Connect. It excludes workouts whose source is Health Connect to prevent echo. The owner-scoped workout list/detail APIs provide UTC timestamps and the workout's site-timezone offsets so Android can preserve the original event time. Exact-file duplicate import responses include `workout_id` only when the matching completed workout can be safely identified; Android can queue that existing record without uploading the file again.

Trackpoint storage and the optional `GET /workouts/{id}/route` response now retain and return altitude, horizontal accuracy, and vertical accuracy in meters when supported by the source. FIT GPS accuracy and altitude, GPX/TCX elevation, and explicit metric accuracy extensions are preserved by import; missing values are left unset. These private route fields require the separate `location:read` scope and are never exposed through public workout output. The current authorization API supports `location:read` during initial optional consent but does not yet support adding it incrementally. Database schema version 2.4 adds nullable trackpoint columns while preserving existing history. See the [REST API reference](REST-API.md) for the cursor, timestamp, duplicate-response and route-field contracts.



The `develop` branch is the unreleased v1.6-dev line. Version 1.5 remains the current stable WordPress.org release; its release history and tag are unchanged.

## v1.4 release history

Version 1.4 was the previous WordPress.org stable release. Its release schema was 1.7; version 1.5 advances to schema 1.9. Additive upgrades preserve existing workout and measurement history.

The release adds private swimming goals for one-time pace targets, cumulative date-range distance and single-workout distance; completion dates and capped progress; per-swimmer primary/secondary unit display; private Health Connect imports; Garmin and iHealth personal-measurement workflows; separate running/walking logs and totals; canonical read-only workout visibility; and explicit planned/structured workout unlinking.

Garmin history imports use resumable owner-private background jobs with pause, resume, cancel and failed-item retry controls. Optional opt-in automatic measurement synchronization is separately configured and off by default.

Health Connect imports remain owner-private and require the per-owner app token. Supported workout types are pool/open-water swimming, running, walking and cycling. Available laps, segments, speed, active/total calories, elevation gain, floors climbed, step/cycling cadence, power, and route points are retained as private workout details; route access is consent-gated on Android. Same-source retries are idempotent and changed content under a known identity is rejected. Land activities do not contribute to swimming analytics.

Public workout output remains read-only and requires both the owner's explicit public-results permission and per-workout approval. Route sharing has separate per-workout and owner-consent gates. Measurements, private notes, photos, source identifiers and device/raw metadata are not exposed.

Garmin history availability and subtype coverage vary by account. Physical-device and complete live Garmin subtype-key acceptance were not established for this release. Do not infer missing activity types from absent GPS. See the [v1.4 release and validation record](docs/v1.4-release-checklist.md), [Garmin user guide](docs/v1.3-garmin-user-guide.md), [Health Connect REST contract](REST-API.md), [canonical visibility policy](docs/public-workout-visibility.md), and [swimming goals contract](docs/v1.3-swim-goals.md).

## v1.5 release

The stable v1.5 release uses private database schema 1.9. It has been tested on WordPress 7.2, and the PHP compatibility matrix covers PHP 7.4 through 8.6. The WordPress.org stable tag is 1.5 (SVN revision 3832298).

The WordPress readme's `Tested up to` value is 7.2.

Version 1.5 adds a browser-based authorization flow for the Android Health Connect app. The app opens the configured HTTPS WordPress site for sign-in and explicit consent, then exchanges a short-lived, single-use PKCE authorization code for the signed-in owner's token. The code is stored only as a hash and consumed atomically; the app never receives WordPress credentials. Real-device acceptance remains pending. See the [Health Connect API and authorization contract](REST-API.md).

Calendar updates highlight the current date in month, week, and mobile agenda views and show weekly activity totals. Related administration pages are grouped into Workouts, Training Plans, Analytics, Events, and Configuration workspaces while existing page URLs and capability checks are retained.

The owner-only printable health summary reports blood pressure, weight, pulse oximetry, Garmin daily resting heart rate, and workout average heart rate for a selected date range (30 days by default). Its Heart Rate column shows maximum, minimum, and average from Garmin's daily resting values only; workout averages remain distinct.

Activity support adds hiking and indoor rowing to FIT, Garmin, Health Connect, and manual workflows where supported, and corrects Garmin treadmill-running and indoor-rowing imports. Available Health Connect laps/splits, exercise segments, speed and calorie summaries, and routes are retained as private workout details. Cycling and other land activities remain separate from swimming totals.

Private Health Connect detail storage uses additive schema 1.9 validation and content hashing. iHealth blood-pressure import recognizes the provider's numeric mmHg unit code and reports safe diagnostics when a response cannot be imported. Optional hourly iHealth background sync is disabled by default and lets the administrator select weight/body composition and blood pressure/pulse categories. Each category continues independently if another fails. The worker refreshes expiring OAuth tokens, uses the existing private idempotent importers, stores only safe aggregate status, and relies on WordPress Cron (site traffic) unless system cron is configured.


## v1.2

Version 1.2 redesigns the dashboard with navigation tiles and training-volume/SWOLF charts, and adds private structured swimming workouts with sections, repeats, ladders, stroke, drill, equipment, pace and rest; training-plan PDF preview, review, selection and import; links to planned workouts; and recorded pool-swim conversion without changing recorded history. Download prescriptions as FIT Workout files, printable PDFs or text for copying to FORM. FIT destination support varies; TrainingPeaks planned-workout library import is not guaranteed. Calendar days expand in an accessible dialog on desktop and mobile, and the administration menu groups related tasks. Optional Twenty Twenty-Four layout templates improve wide-table presentation. PHP 7.4 through 8.5 is supported. The database schema remains 1.2; no new schema migration is required.

PDF conversion is conservative: unsupported or ambiguous notation requires review and correction before import. Confidential source PDFs are not shipped. See [functional validation](docs/v1.2-functional-validation.md) and the [structured transfer contract](docs/v1.2-structured-transfers.md) for tested behavior and export limitations.

## v1.2 changes since v1.1

- Redesign the owner-scoped dashboard with navigation tiles, selectable history ranges, training-volume and measured SWOLF charts, and keyboard/swipe chart controls.
- Add optional SwimLog Wide Content and SwimLog Full Width Page/Post templates for Twenty Twenty-Four, with scoped responsive styles and per-page table display preferences.
- Add private structured swimming workouts with ordered sections, steps, nested repeats and ladders; stroke, drill, equipment, pace and rest fields; and live distance/stroke totals.
- Add a responsive structured-workout editor, equipment checklist and detailed saved-workout list, with active/hidden/all filters, hide/unhide and history-protected deletion.
- Parse supported written swim notation conservatively, retaining meter/yard units, explicit totals, unknown versus zero rest and review flags for ambiguous instructions.
- Link planned workouts to private structures and preview explicitly approved regeneration from changed instructions, with stale-edit protection.
- Copy structured prescriptions independently with duplicated or recurring plans; preserve recorded-swim structures as immutable and prevent replacement or unlinking.
- Add private training-plan collections with source sequence/week metadata and individually assigned, nonconsecutive scheduling dates.
- Extract PDF text with bundled smalot/pdfparser 2.13.1; recognize supported workout headings, compact sets, table-header repeats, odd/even strokes, split lengths and equipment instructions.
- Provide editable PDF candidate previews, selection checkboxes, confirmed distance/unit and explicit review approval; reset approval after edits and reject incomplete submissions.
- Keep PDF previews available for 24 hours after upload. Retain private review provenance, preserve selected-only imports, reject duplicate imports and roll back partial failures.
- Convert supported recorded pool swims into independent private prescriptions through preview and confirmation, without changing source history or inventing timing, sets or personal-best evidence.
- Download standard FIT Workout files, printable Unicode PDFs using Dompdf 3.1.6, and text suitable for copying to FORM. FIT destination support varies; TrainingPeaks planned-library import is not guaranteed.
- Expand calendar dates into accessible day dialogs in month/week views and the mobile agenda, preserving existing workout/planning/event actions, privacy and normal navigation.
- Support empty/busy days, scrolling, keyboard focus containment, Escape/Close/outside-tap dismissal, focus restoration, phone rotation and authorized adjacent-day loading with retry handling.
- Reorder administration navigation around Dashboard, Calendar, workouts/import/planning, analytics, events/locations and configuration, with Settings last.
- Harden nonce/input validation, prepared SQL identifiers and values, owner-scoped query caching and invalidation, FORM import bindings and linked-post lookup freshness; retain individually justified database exceptions.
- Extend full-file PHP lint and regression validation through PHP 8.5. Run strict Plugin Check against production staging and exercise real WordPress/MariaDB persistence, permissions, rollback and desktop/mobile browsers.
- Use Node.js 24-compatible GitHub actions and manual-only ZIP packaging; retain the runtime Composer manifest/dependencies and exclude confidential PDFs, private extracted content and unnecessary development files.
- Keep WordPress minimum version 6.2, PHP minimum 7.4 and database schema version 1.2. Preserve existing data and backward compatibility; no new schema migration is required.

## Using training-plan PDF import

Upload a PDF from Structured Workouts and review each candidate against the source instructions and stated distance. Correct its structure, confirm the distance/unit, select the workouts to import and mark review complete. Editing invalidates approval. Previews last 24 hours after upload; an expired preview must be uploaded again. Unsupported or ambiguous notation remains subject to manual correction, and successful extraction counts alone do not establish correct imports. Imported collections preserve source order/week metadata and support individually chosen scheduling dates.

## Structured-workout history and exports

Written-instruction regeneration requires preview and explicit approval. Copied or recurring plans receive independent prescriptions. Recorded-swim structures cannot be edited, replaced or unlinked. Hide/unhide and history-protected deletion keep library management separate from recorded history. Recorded-swim conversion creates a separate prescription and leaves source recordings, performances and personal bests intact.

FIT downloads are Workout files, not fabricated Activity files. PDF exports are printable Unicode documents; text exports can be copied to FORM. See the [transfer contract](docs/v1.2-structured-transfers.md) for unsupported inputs and destination limitations. Dry-land and health/lifestyle tracking are future considerations, not v1.2 features.

## Page and post layout templates

For sites using the WordPress **Twenty Twenty-Four** block theme, **SwimLog Wide Content** and **SwimLog Full Width** are the preferred page templates for displaying SwimLog tables. Select either from the Page or Post editor's **Template** selector. Both retain the theme header and footer and render existing page content, including SwimLog blocks and shortcodes.

- **SwimLog Wide Content**: preferred for tables that need more horizontal space while retaining a bounded content area.
- **SwimLog Full Width**: preferred for the widest table layouts and multi-column SwimLog content.

Both templates were validated manually with Twenty Twenty-Four during v1.2 Phase 03. Their table layout, responsive behavior, and page rendering were confirmed working. They are optional; existing pages and other themes do not need to switch. The per-page SwimLog table density and font-size settings remain available.

## v1.2 release checkpoint

Version 1.2 is accepted and released through PR #10, annotated tag `v1.2`, and GitHub release at commit `01aa3162f1ca283142f1e6192b116110f0ab31bb`. WordPress.org trunk and tags/1.2 were deployed from the audited installation ZIP at release revision 3773729. All 18 user acceptance areas passed. Historical development evidence remains in the [v1.2 checklist](docs/v1.2-development-checklist.md); its pre-release authorization statements describe that earlier stage.

## v1.1

v1.1 adds **Planned Workouts** and expands the Swim Training Calendar into an interactive planning and completion-tracking surface. Plans preserve free-form multiline workout instructions and optional private notes while keeping structured workout parsing deferred for a later release.

Swimmers can create, edit, duplicate, repeat, skip, cancel, restore, and delete plans, duplicate a week, and explicitly match or unlink a recorded workout. Matching is never automatic. Planned-versus-actual summaries use straightforward recorded distance and duration differences plus weekly planned/recorded totals; the plugin does not generate adherence scores, TSS, recovery, readiness, or coaching conclusions.

The WordPress administration **Calendar** is another host for the same shared calendar used by the Gutenberg block rather than a second calendar implementation. Month/Week navigation, Previous/Next/Today, Go to Date, swimmer-configured Saturday/Sunday/Monday week boundaries, planning actions, privacy rules, responsive agenda, and accessibility behavior are shared.

Calendar REST remains read-only. Private planned-workout notes, GPS/trackpoints, device/source metadata, and import details remain outside the calendar client surface. v1.1 advances the internal database schema to **1.2** through additive, in-place, data-preserving migrations while preserving existing workout and historical data.

Additional v1.1 refinements include calendar drag-and-drop and Copy/Cut/Paste scheduling, matched-workout and personal-best indicators, primary stroke from active-length distance, measured SWOLF, editable event race results, and equivalent steps calculated from active swimming time (181 steps/minute) with provenance retained.

## v1.0

v1.0 adds the **Swim Training Calendar** as a native dynamic WordPress block. The calendar uses the existing normalized workout and event data rather than creating a duplicate calendar database.

Swimmers can use Month and Week views with Previous, Next, and Today navigation. Each swimmer may configure Saturday, Sunday, or Monday as the first day of the calendar week; the same preference controls natural week boundaries and weekly summaries. Weekly summaries use defensible recorded metrics: workout count, distance, active time, pool distance, and open-water distance. The plugin does not manufacture calories, TSS, physiological load, recovery, fitness, or injury-risk metrics.

Calendar access is intentionally private. The owner requires the existing own-results capability, while cross-user access requires the plugin's manage-all-users capability. Public Results, Public Open-Water Routes, and external REST API opt-in do not make the calendar public. The internal `GET /swimlog/v1/calendar` route follows the same calendar-specific authorization boundary and excludes GPS/trackpoints, notes, device/source metadata, and import details.

Workout cards can expose useful recorded details inside the calendar without navigating away. Narrow screens switch from the seven-column grid to a date-grouped agenda while retaining Month/Week navigation and workout details. Accessibility refinements include keyboard-operable workout controls, Escape-to-close details, focus restoration, busy/status announcements, visible focus treatment, reduced-motion handling, and forced-colors support.

v1.0 requires **no database schema migration**. The plugin release version advances to 1.0 while the internal database schema remains version 0.9.



## v0.9

v0.9 begins a pool performance and efficiency analytics layer built from the normalized active-length data the plugin already preserves. The first implementation adds a dedicated **Pool Analytics** administration screen with course, stroke, and rolling lookback filters.

The analytics keep meter and yard courses, pool lengths, and strokes separate. They derive distance-weighted average pace per 100 native units, fastest single-length pace, per-length pace consistency, average recorded stroke count, normalized strokes per 25 native units, SWOLF, stroke-count coverage, and monthly trends. Missing timing or stroke-count data remains missing rather than being estimated. SWOLF is explicitly treated as pool-length dependent and should only be compared within the same pool length and similar recording conventions.

These metrics are derived from existing normalized workout/length data, so this initial v0.9 analytics work requires no database schema change and applies to both imported and structured manual workouts when qualifying active-length data is available.

The second v0.9 analytics milestone adds a **Training Trends / Training Load** administration dashboard. It provides weekly and monthly workout volume, workout frequency, active swim time, pool/open-water distance splits, four-week rolling averages, equal-period comparisons, pool course volume, and distance by stroke. Combined longitudinal distance is normalized to meters while course-specific pool analytics retain native meter/yard units.

Training load in this dashboard means recorded training volume only. The plugin does not infer physiological stress, recovery status, fitness, or injury risk. Active time uses recorded moving time when available and otherwise recorded elapsed time; stroke-specific active time is derived only from normalized active pool lengths. This milestone also uses the existing schema and requires no database-version change.

The third v0.9 analytics milestone adds **Race Readiness 2.0** for upcoming events. It combines the swimmer's current personal best, exact-distance recent best, exact-distance recent pace evidence, recent performance count and change, matching course/stroke training volume and session count, longest recent evaluated distance, and time remaining until the event. The default evidence window remains 42 days.

Race Readiness 2.0 is deliberately descriptive rather than predictive. It does not calculate a readiness score, forecast a race time, infer fitness or recovery, or state that a swimmer is ready or unready to race. Missing exact-distance performance evidence remains missing rather than being estimated. This milestone also uses the existing normalized workout/performance data and requires no database schema change.

The fourth v0.9 milestone expands the authenticated, opt-in, read-only **REST API and data-portability surface**. Pool workout detail now exposes preserved normalized lap/length offsets and source indexes when available, including per-length stroke counts. New GET endpoints expose current personal bests, exact-distance progression, upcoming events with descriptive Race Readiness 2.0 evidence, Pool Analytics, and Training Trends.

The API remains owner-scoped to the authenticated swimmer and still requires explicit per-user REST API opt-in. It continues to exclude workout notes, preserved source files/paths, import records, open-water coordinates, and GPS trackpoints. This historical v0.9 milestone adds no write routes or schema changes.

The v1.4 Health Connect import receiver provides one HTTPS-only owner-bound batch import route and one-time app-token management in Swimmer Configuration. It accepts private pool/open-water swimming, running and walking summaries, within-session heart-rate samples, and supported personal measurements; it excludes cycling and GPS payloads. Same-source retries are idempotent, changed content under a known identity is rejected, and cross-source possible duplicates remain separate. Private receiver tables advance the database schema to 1.7.

The v1.6-dev API adds a separate browser-authorized PKCE token for the native app, `GET /me`, and a scoped `PATCH /me/preferences`. Its additional owner-bound scopes support private workout create/edit/delete, goal progress and management, planned and structured workouts, and event/race-result management through the existing service layers. The API token is separate from the Health Connect import credential, requires REST API Access to be enabled, and can be revoked from Swimmer Configuration. Achievement history remains protected, and no database schema change is required.

The v0.9 administration architecture was also refactored from the former monolithic Admin class into focused components for workouts, manual workouts, analytics, personal bests, events/locations, shortcode help, Garmin, settings, Race Readiness presentation, and shared UI helpers. The refactor preserves existing menu slugs, permissions, nonces, URLs, and behavior while making future development more maintainable.

A standalone **[REST-API.md](REST-API.md)** developer reference documents the complete v0.9 REST surface, WordPress Application Password authentication, parameters, response fields, privacy boundaries, pagination, examples, and error handling. Regression coverage checks that every registered REST route remains represented in the reference.

v0.9 requires **no new database schema migration**. The internal database schema remains version 0.9 from the v0.8 per-length stroke-count migration.

## v0.8

Version 0.8 adds first-class manual pool-workout creation and editing for swimmers who do not use an automatic recording device. Manual workouts use the same canonical workout history, training totals, public display, blocks, shortcodes, post workflow, personal-best records, progress views, and read-only REST API as imported workouts.

Manual entry supports coarse workouts with only distance and duration, or ordered sets with repetitions, distance, stroke, notes, and optional timing. Timing provenance is preserved: measured repetition times may qualify as performance evidence, while set totals, intervals/send-offs, derived values, overall workout duration, and unknown timing are never divided or treated as invented personal-best times. Untimed structure contributes training volume without manufacturing elapsed times.

Manual workouts are explicitly identified as manual rather than inferred from missing import data. Their authoritative entered document is stored separately from normalized workout/lap/length projections, and they do not create import records or pretend to be device recordings. Editing and rebuilding are owner-scoped, imported workouts cannot be rewritten as manual workouts, and the complete manual save—including derived performance evaluation—is transactional.

v0.8 also improves imported-workout fidelity and administration. Compatible Apple Watch, Garmin, and FORM FIT pool swims retain per-length stroke counts; Workout Details shows those counts and an available total-strokes value. Pool FIT session heart-rate/cadence metrics are preserved, Apple Watch device identification is improved, and FIT Activity local timestamps are used when available for historical local workout times.

Compressed workout sources are supported transparently for FIT gzip and supported FORM ZIP exports, with expanded-size/path validation and preservation of the original archive in protected source storage. Workout Details also supports up to three photos with replacement and deletion.

The v0.8 manual-entry feature remains limited to pool workouts; it does not create manual open-water GPS routes. The REST API remains read-only. The internal database schema is version 0.9 to add normalized per-length stroke counts with existing-installation upgrade handling.

v0.6 expands the plugin with:

- hardened canonical pool/open-water matching, timestamp handling, type-aware queries, annual totals, administration filters, and public presentation;
- expanded open-water analytics including 1 km splits, estimated moving-time splits, heart-rate/cadence charts, sparse/corrected GPS handling, and more efficient trackpoint processing;
- transactional workout rebuilds from preserved FIT, CSV, GPX, and TCX sources;
- configurable rolling pool stroke training-volume analytics with a per-swimmer 1–24 month period (3-month default), separate meter/yard sections ranked by total distance, and current event-readiness summaries;
- explicit opt-in public open-water route privacy controls plus improved self-contained geographic route context;
- scheduled Garmin synchronization, including automatic open-water import when the first valid GPS fix safely matches a saved location;
- saved open-water location reference coordinates with conservative 500 m proximity matching and ambiguity protection;
- defensive GPX and TCX open-water import through the normalized importer;
- hardened FIT recording-device identity and normalized device presentation;
- an authenticated, read-only `swimlog/v1` REST API for external integrations that excludes private source data and open-water GPS coordinates;
- complete admin documentation and drill-down help for all six registered public shortcodes, including `[swimlog_progress]`;
- expanded deterministic regression coverage for open-water import and presentation while keeping private/original activity files out of the public repository; and
- repaired release-package automation with PHP 7.4–8.4 regression testing;
- corrected REST swimmer authorization and hardened v0.5 upgrade behavior;
- deterministic and persisted preserved-source authority for normalized workout rebuilds;
- Garmin scheduled-sync health telemetry including attempts, successes, errors, and the next scheduled check;
- corrected open-water chart time origin plus numeric location-matching boundary coverage; and
- explicit event-readiness policy and open-water analytics unit/provenance metadata.

Open-water workouts remain isolated from pool personal-best evaluation.


## v0.7 Block Editor support

v0.7 adds native WordPress Block Editor integration for all six existing public display features. The legacy shortcodes remain supported public API; the blocks do not replace or deprecate them. Each block is dynamic/server-rendered and uses the same PHP query, authorization, privacy, and rendering path as its corresponding shortcode.

| Block | Legacy shortcode | Editor controls |
| --- | --- | --- |
| Latest Workouts | `[swimlog_latest]` | swimmer override, workout count (1–20), heading |
| Personal Bests | `[swimlog_bests]` | swimmer, course, stroke, distance, lifetime/age-group bests, age-group mode, heading |
| Upcoming Events | `[swimlog_upcoming_events]` | swimmer, site-default or explicit event count (1–50), heading |
| Workout | `[swimlog_workout]` | workout ID and heading; workout ownership determines the swimmer |
| Training Log | `[swimlog_log]` | swimmer, monthly/annual mode, month/year, heading |
| Progress | `[swimlog_progress]` | swimmer, course, stroke, distance, heading |

The Training Log block preserves the shortcode distinction between a monthly log and annual totals: annual mode supplies a year without a month. The Progress block continues to use the existing PHP progression calculation and front-end chart implementation rather than duplicating progression logic in editor JavaScript.

Version 0.7 also adds workout-number visibility in administration, a Create Post/Edit Post workflow from Workout Details that creates a draft containing the native Workout block, and improved responsive public tables. All six native blocks advertise Wide and Full alignment support.\n\nPublic-results privacy behavior is unchanged. When a swimmer override is not supplied, applicable blocks resolve the swimmer from the page/post author; there is no logged-in-viewer fallback. The Workout block does not accept a swimmer override because ownership comes from the selected workout. Open-water GPS routes remain separately opt-in through Public Open-Water Routes, and GPS coordinates/trackpoints are not stored in block attributes or editor scripts.

## Private Workout File Storage

Original uploaded FIT and CSV workout files are preserved in private server storage. These files may contain detailed workout history and must not be directly accessible from the public web.

### Default storage location

By default, the plugin uses the site's `DOCUMENT_ROOT` to determine the public web root and attempts to create a directory named:

```text
swim-log-evaluation-private
```

one directory above the public web root.

For example, if the public web root is:

```text
/var/www/example.com/public
```

the default private storage location would be:

```text
/var/www/example.com/swim-log-evaluation-private
```

The selected directory must be writable by the PHP/WordPress process. The plugin validates that the storage directory is outside the public web root and refuses to preserve workout source files in a web-accessible location.

The plugin also creates an `index.php` file in the private directory as an additional precaution. This file is not the primary security mechanism; the directory itself should remain outside the public web root.

### Configuring a custom private directory

Some hosting environments do not permit WordPress to create or write to a directory adjacent to the site's document root. Administrators can configure another private storage location on the plugin's **Swim Training Settings** screen using **Private Workout Storage Directory**. The setting accepts an absolute server filesystem path and is validated before it is saved.

For advanced or managed hosting deployments, `SWIMLOG_PRIVATE_STORAGE_DIR` may still be defined in `wp-config.php`. When the constant is defined it takes precedence over the Settings value and the field is displayed as locked.

For example:

```php
define( 'SWIMLOG_PRIVATE_STORAGE_DIR', '/path/outside/public/webroot/swim-log-evaluation-private' );
```

The configured path must:

- be outside the site's public web root;
- be writable by the PHP/WordPress process; and
- remain protected from direct web access.

Do not solve permission problems by making broad server directories world-writable (for example, mode `777`). Configure ownership and permissions appropriate for the web server/PHP environment instead.

### Backups and data preservation

The private directory contains the original uploaded workout source files. Because preservation of historical workout sources is part of the plugin's data-retention design, include this directory in an appropriate server backup strategy.

Database backups alone do not contain the original FIT and CSV file contents.

Deactivating or updating the plugin does not intentionally remove preserved workout history or these source files.

### Troubleshooting private storage

If an import reports that the private workout source directory cannot be determined, created, initialized, or written:

1. Confirm that PHP/WordPress can determine the site's document root.
2. Confirm that the intended private directory is outside the public web root.
3. Confirm that the PHP/WordPress process has permission to create and write files in that directory.
4. If the automatically selected location is unsuitable, enter an appropriate absolute path in **Swim Training Settings → Private Workout Storage Directory**. Server administrators may instead define `SWIMLOG_PRIVATE_STORAGE_DIR` as an override.

Do not move the source directory under `public_html`, `htdocs`, the WordPress installation directory, or another publicly served directory merely to resolve a permissions problem.

## Development and Release Checks

Build a local development ZIP from the repository root with `bash scripts/build-plugin.sh`. The output is `dist/chriss-swim-training-progress-evaluation-<commit>.zip`, with a `-dirty` suffix when the checkout has changes. The ignored `dist/` directory is never packaged. Use `-release MAJOR.MINOR.PATCH` for a version-named ZIP or pass an explicit output path. Composer, zip and unzip are required. The existing `bash build-release.sh --stage-only DIRECTORY` interface remains available for staging. See [build instructions](docs/plugin-build.md).


Development and release-candidate builds are checked with WordPress Plugin Check. See [PLUGIN-CHECK.md](PLUGIN-CHECK.md) for the reviewed Plugin Check baseline and the project's handling of expected custom-table database warnings.


## External Integration API

Authenticated WordPress clients may read swimmer-owned normalized and derived data through the read-only `swimlog/v1` REST namespace. REST API Access is an explicit per-swimmer opt-in and is independent of Public Results and Public Open-Water Routes.

See **[REST-API.md](REST-API.md)** for the complete developer reference, including WordPress Application Password authentication, authorization requirements, every endpoint and parameter, response fields, units/provenance, privacy exclusions, pagination, request examples, and error handling.

The API deliberately excludes preserved source files/paths, import records, workout notes, original uploaded filenames, and open-water GPS coordinates/trackpoints.


## Canonical workout sharing and goals

Version 1.4 includes canonical read-only workout visibility, separate route consent, server-side owner controls, private swimming goals and completion-date progress rules. The visibility table was added in schema 1.5 and the goals table in 1.6; Health Connect added private receiver tables in 1.7. The single-workout goal mode reuses the existing goal schema. See the [visibility contract](docs/public-workout-visibility.md), [standalone integration handoff](docs/standalone-public-visibility-handoff.md), and [goals contract](docs/v1.3-swim-goals.md).

