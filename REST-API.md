# REST API Reference

This is the developer reference for the owner-scoped REST API provided by **Chris's Swim Training Progress and Evaluation**. Existing data-portability `GET` routes remain read-only. Android can use a separate PKCE-authorized owner token for those reads, a scoped `PATCH` for display preferences, and narrowly scoped operations on the authenticated swimmer’s own workouts, goals, plans, structured workouts, events, and race results. The Health Connect receiver is a restricted import route that accepts either a legacy Health Connect token or the general app API token with its optional upload scope.

## Base URL and version

All routes use the WordPress REST namespace `swimlog/v1`:

```text
https://example.com/wp-json/swimlog/v1
```

The existing data-portability **GET-only read routes** are unchanged. General app writes use separate owner-bound scopes and existing domain services. The **POST** Health Connect import receiver accepts only legacy Health Connect upload tokens or app API tokens explicitly granted `health_connect:write`; the latter permission is optional and is added through incremental browser consent.

## Authorization

WordPress/Application Password requests to the external data-portability routes require three checks:

1. WordPress authenticates the request as a user.
2. That user has the `swimlog_view_own_results` capability.
3. That swimmer has explicitly enabled **REST API Access** under **Swim Training → Swimmer Configuration**.

The Android app can instead use the dedicated PKCE-authorized bearer token described below. That token is also owner-bound, requires the same capability and REST API Access opt-in, and grants only its listed scopes. REST API Access defaults to OFF and is independent of **Public Results** and **Public Open-Water Routes**. With WordPress authentication, the owner is `get_current_user_id()`; with the app bearer, the owner is bound to the token. In either mode, clients cannot select another swimmer.

`GET /calendar` is an internal authenticated calendar-data route and deliberately uses a separate permission callback. A swimmer with `swimlog_view_own_results` can read their own calendar without enabling REST API Access. A different swimmer ID is accepted only for a user with `swimlog_manage_all_users`. Public Results, Public Open-Water Routes, and REST API Access do not make another swimmer's calendar accessible. An Android app bearer token must also carry the `read` scope and the owner's REST API Access setting must remain enabled.

### Application Password example

For an external application, use a WordPress Application Password over HTTPS:

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/workouts"
```

Do not store Application Passwords in source control, client-side JavaScript, public configuration, logs, or documentation. Never transmit them over unencrypted HTTP.

## Common conventions

- Fields ending in `_ms` are milliseconds.
- `distance_m` and `total_distance_m` are normalized meters.
- Course units use `m` or `yd`.
- Stroke codes are `FR`, `BR`, `BACK`, `FLY`, `MIXED`, and where applicable `UNKNOWN`.
- Optional source measurements can be `null`; missing measurements are not manufactured.
- Data-portability workout list/detail projections exclude workout notes, preserved source files/paths, original uploaded filenames, import records, open-water coordinates, and GPS trackpoints. The owner-only manual-workout editing document and the owner’s own goal, plan, structured-workout, event, and race-result resources include only the notes/instructions needed to manage those records.

## Android app API authorization

The Android app uses one owner-bound app API token for its Swim Log account connection. REST API Access must be enabled first. The initial PKCE consent grants the general app scopes; Health Connect upload permission is absent unless the swimmer enables it later. The app opens this consent page in the device browser after sign-in:

```text
https://example.com/wp-admin/admin.php?page=swimlog-app-api-authorize
```

It supplies `response_type=code`, `client_id=swimlog_android_api`, the fixed redirect URI `com.cmolnar65.swimlog:/oauth2redirect`, a PKCE S256 `code_challenge`, and random `state`. Consent is granted only by the authenticated swimmer. The authorization code is high-entropy, stored only as a hash, expires after five minutes, and is consumed once.

Exchange the code over HTTPS:

```text
POST /wp-json/swimlog/v1/app-api/token
Content-Type: application/json
```

The JSON body requires `grant_type=authorization_code`, `client_id=swimlog_android_api`, the exact redirect URI, the returned `code`, and the original `code_verifier`. Extra fields, including `owner_id`, are rejected. A successful response contains `access_token`, `token_type=Bearer`, and the granted scopes. Send the token only in an HTTPS `Authorization: Bearer` header. It is stored only as a keyed hash and remains active until it is replaced or revoked in **Swim Training → Swimmer Configuration**. When `health_connect:write` is granted, this same token can also upload Health Connect records; older app versions can continue using a separate legacy Health Connect token. REST API Access being turned off also revokes it.

New account connections receive the fixed base scopes below. The initial consent can optionally grant `health:read` and `location:read`; both are unchecked by default. Health Connect upload and manual health entry are not requested during initial account connection. Reauthorizing a new account connection replaces its token. To add Health Connect later without reconnecting, the signed-in app opens the same PKCE browser authorization URL with `scope=health_connect:write`; manual health entry uses `scope=health:write`. Incremental authorization currently does not accept `scope=location:read`, so an existing connection must already have received that optional scope during initial consent to read precise routes. The authenticated WordPress browser session must belong to the owner of the existing app token. After consent, the app exchanges the code at `/app-api/token` with its current `Authorization: Bearer <app-token>` header; the server adds only the selected scope to that same token and preserves every previously granted scope. The app does not replace its stored token. If the user cancels, denies the checkbox, the code exchange fails, or owner/PKCE validation fails, the existing app token and permissions remain usable. The app can remove only Health Connect permission with `DELETE /me/health-connect-access` or manual-health permission with `DELETE /me/manual-health-access`; each retains the account token and every other scope. The swimmer may also revoke the entire app token under Swimmer Configuration, and disabling REST API Access revokes it.

- `read`: the existing owner-scoped workout, calendar, personal-best, event, and analytics read routes, plus `GET /me`.
- `preferences:write`: `PATCH /me/preferences` only.
- `workouts:write`: create, update, and delete the authenticated owner’s workouts; create owner-only locations for workout selection.
- `goals:write`: create goals and delete goals that have no achievement history.
- `planning:write`: create, update, move, recur, associate, and delete planned workouts; create, edit, hide, unhide, and delete structured workouts.
- `events:write`: create, edit, and delete the owner’s events and update their race results.
- `sync:read`: `GET /sync/health`, a provider status projection without credentials or raw provider errors.
- `imports:read`: `GET /workouts/{id}/import-diagnostics`, a source and completeness inventory for an owned workout.
- `reconciliation:read`: `GET /workout-reconciliation/candidates`, a paged comparison of possible cross-source duplicates.
- `reconciliation:write`: `POST /workout-reconciliation/review`, to link, dismiss, or clear the owner’s review decision without merging workouts.
- `health:read` (optional): `GET /app/health-measurements`, private provider measurement records. Requires checking the health-measurement consent box.
- `health:write` (optional, added by incremental consent): `GET /app/manual-health-measurements` reads only manually entered records; `POST` adds one owner-entered reading. It does not grant provider measurement access.
- `location:read` (optional): `GET /workouts/{id}/route`, precise GPS coordinates for an owned workout. Requires checking the precise-route consent box.
- `health_connect:write` (optional, added by incremental consent): `POST /health-connect/import-batch` only. It is not included in a new account connection by default.

Write scopes never allow choosing another owner. Application Password authentication remains read-only. Imported source files and WordPress administration remain unavailable to app tokens.

## DELETE /me/health-connect-access

Requires the authenticated app API token's `read` scope. Revokes only `health_connect:write` from that token, preserving the same token and every other granted scope. No owner or scope may be supplied in the request; the owner is derived from the bearer token. If the scope is removed, the server clears the Health Connect batch checkpoint so the next enabled sync can safely resume without relying on stale progress. The response is private and no-store and returns the removed scope plus remaining scopes.

```http
DELETE /wp-json/swimlog/v1/me/health-connect-access
Authorization: Bearer <app-token>
```

## GET /me

Returns the authenticated swimmer's account identity, site timezone, app-visible capabilities, and editable preferences:

```json
{
  "user": {"id": 341, "display_name": "Swimmer"},
  "timezone": "America/Denver",
  "capabilities": {"land_activities": true},
  "preferences": {
    "units": {
      "swim_course": "m",
      "running": "mi",
      "walking": "km",
      "cycling": "km",
      "hiking": "km",
      "indoor_rowing": "m",
      "weight": "kg",
      "show_secondary": false
    },
    "calendar_first_day": "sunday",
    "training_volume_months": 3
  }
}
```

The response omits email, birth date, other user records, and health measurements. A WordPress-authenticated request with REST API Access may also call this route.

## PATCH /me/preferences

Requires the Android app token's `preferences:write` scope. WordPress Application Passwords and ordinary read tokens cannot write preferences. The body accepts any non-empty subset of:

- `units`: partial update of `swim_course` (`m` or `yd`), land distance units (`km` or `mi`; indoor rowing also supports `m`), `weight` (`kg` or `lb`), and `show_secondary` (boolean).
- `calendar_first_day`: `saturday`, `sunday`, or `monday`.
- `training_volume_months`: whole number from 1 to 24.

Omitted fields remain unchanged. Unknown fields, invalid values, and an empty update return HTTP 400. The response is the updated `GET /me` representation. Stored workout and measurement values are not converted.

```json
{
  "units": {"swim_course": "yd", "weight": "lb"},
  "calendar_first_day": "monday",
  "training_volume_months": 6
}
```

## Legacy Health Connect Android authorization

The legacy Health Connect authorization flow issues an import-only `slhc_` token. It remains supported for existing app versions and manually generated tokens. New Android app connections should use the general app API token and request `health_connect:write` only when the swimmer enables Health Connect sync. The Android app uses WordPress sign-in in the device browser; it never collects or receives the WordPress password. The browser consent page is:

```text
https://example.com/wp-admin/admin.php?page=swimlog-health-connect-authorize
```

The app adds `response_type=code`, `client_id=swimlog_android`, `redirect_uri=com.cmolnar65.swimlog:/oauth2redirect`, `code_challenge=<base64url-SHA256-of-verifier>`, `code_challenge_method=S256`, and a random `state`. This is an OAuth authorization-code flow protected by PKCE S256. WordPress requires an authenticated user with `swimlog_manage_own_workouts`, displays the data scope, and issues a code only after the user selects **Authorize Swim Log Android**. **Cancel** returns `error=access_denied` and the same state. The app must verify state before continuing. The consent POST is processed by the authenticated `admin-post.php` action before WordPress outputs admin-page markup. The response attempts to open the custom-scheme callback automatically and shows a **Return to Swim Log Android** link if the browser does not hand off automatically. The owner comes from the WordPress login session; clients cannot supply an owner ID. The redirect URI and client ID are fixed; no client secret is used.

The authorization code is high-entropy, expires after five minutes, is stored only as a hash, and is atomically consumed once. The app exchanges it immediately over HTTPS:

```text
POST /wp-json/swimlog/v1/health-connect/token
Content-Type: application/json
```

Request fields are `grant_type` (`authorization_code`), `client_id`, the exact `redirect_uri`, the returned `code`, and the original `code_verifier` (43–128 RFC 7636 unreserved characters). Extra fields, including `owner_id`, are rejected. The server checks S256, code expiry, client and redirect binding, and one-time use, then returns `access_token` and `token_type` in a private no-store response. The token is the same owner-scoped token accepted by the import-batch route; the server keeps only its keyed hash. Only one token is active per owner, so a successful authorization replaces the previous token. Revoke it under **Swim Training → Swimmer Configuration → Health Connect App Sync**. The existing manual generate/revoke controls remain available.

The token endpoint accepts only HTTPS requests. Invalid, expired, replayed, or mismatched codes return 401; non-HTTPS requests return 403. Never log the authorization code, verifier, token, WordPress cookies, or Health Connect values.

## Health Connect app receiver

`POST /health-connect/import-batch` accepts batches from the Swim Log Android app using either (1) a legacy `slhc_` Health Connect token, or (2) the general `slapi_` app API token when that token has `health_connect:write`. An app token without the scope is rejected. The general token receives this scope only after explicit incremental consent; it is absent on new account connections. A swimmer can revoke only this scope with `DELETE /me/health-connect-access`, keeping the account token and other app scopes active. Legacy manual token generation/revocation remains available under **Swim Training → Swimmer Configuration → Health Connect App Sync**; the legacy plaintext one-time token is shown once. Both token types are owner-bound, and the server stores only keyed hashes. Send either only over HTTPS in the `Authorization: Bearer …` header; the route rejects non-HTTPS requests.

The token can write only to the swimmer who generated it. The request has no owner ID, and an owner ID in the payload is rejected. Records are private by default; Health Connect measurements are accessible only through the owner's existing private calendar measurement view. The receiver never returns measurement values or heart-rate sample values in its response.

The contract is version 1, with a 2 MiB maximum body, at most 50 workouts, and at most 500 measurement observations. Each workout supports up to 2,000 heart-rate samples, 1,000 laps, 1,000 segments, 5,000 route points, and up to 2,000 samples per bounded metric series. Unsupported records are rejected individually; successful records in the same batch remain successful. The Android app sends one workout per request and can retry it safely.

```json
{
  "contract_version": 1,
  "batch_id": "batch-20261103-0001",
  "workouts": [{
    "record_id": "stable-source-record-id",
    "origin": "com.example.healthprovider",
    "activity": "pool_swimming",
    "start_time": "2026-11-03T07:00:00-07:00",
    "end_time": "2026-11-03T07:45:00-07:00",
    "distance_m": 1800,
    "pool_length_value": 25,
    "pool_length_unit": "m",
    "heart_rate_samples": [{"record_id":"sample-1","origin":"com.example.healthprovider","time":"2026-11-03T07:01:00-07:00","bpm":120}]
  }],
  "measurements": [{
    "record_id": "stable-source-measurement-id",
    "origin": "com.example.healthprovider",
    "category": "weight",
    "time": "2026-11-03T06:50:00-07:00",
    "values": {"weight":{"value":"72.5","unit":"kg"}}
  }]
}
```

Workout `activity` must be exactly `pool_swimming`, `open_water_swimming`, `running`, `running_treadmill`, `walking`, `cycling`, `hiking`, or `indoor_rowing`. These are explicit classifications; missing GPS never changes them. Treadmill running, stationary cycling, and indoor rowing are stored as indoor; hiking has no environment, and generic cycling does not assume one. Swimming, running, walking, cycling, hiking, and indoor rowing remain separate activity totals. Distance is meters. Pool length carries its original `m` or `yd` value/unit and is normalized to meters for storage; absent course information stays unclassified. Optional `details` contains validated lap intervals and segments (including recognized segment labels), speed samples/summary, total and active energy in kcal, elevation gain in meters, floors climbed, step-cadence samples, cycling-cadence samples in rpm, power samples in watts, and GPS route points with optional altitude/accuracy. All time intervals must be inside the session. Metric samples are attached only when their source and time identify one supported workout. Invalid coordinates, excessive counts, or out-of-range values reject that workout. The receiver includes optional details in the source content hash, so changed details under the same record identity conflict instead of overwriting an existing import. Details are stored only in the owner's private Health Connect activity row and shown on the owner's private activity page; the importer does not create a public post or public route. Android requests route access in the foreground through Health Connect's route consent contract; background imports omit routes that require consent. Heart-rate samples must have the same data origin as their workout and lie within its session interval. The receiver does not invent average or maximum heart-rate summaries from samples.

Measurements accept `weight` (`weight` in kg), `body_composition` (`weight` in kg, `body_fat` in %, `lean_body_mass` in kg), and `blood_pressure` (`systolic` and `diastolic` in mmHg). Timestamps must include `Z` or an explicit UTC offset, with at most microsecond precision. The source local date and offset are retained with UTC time. Unknown measurement types, fields, or units are rejected; no medical interpretation or conflicting-record merge is performed.

The source record ID is never stored in plaintext. Per-owner source-key hashes prevent same-source duplicates; a repeat with identical content is reported as `duplicate`, while a changed record under the same source key is a conflict. Cross-source workout matches are retained and marked as possible duplicates. Measurement records are also retained; Health Connect readings are flagged as possible cross-provider duplicates instead of replacing another source.

Successful HTTP 200 responses contain `contract_version`, the echoed `batch_id`, and per-record status/code entries, never health or sample values. Per-record `duplicate` means an identical prior import, `conflict` means changed content under a known identity and requires review, `retry` means transient storage contention, and `rejected` means invalid/unsupported data. Retry only `retry` items; do not retry a conflict as a new identity. Top-level errors use HTTP 400 for malformed contracts, 401 for a missing/invalid token, 403 for non-HTTPS, and 413 for size/count limits. Do not log request bodies, bearer headers, or health values.

## GET /workouts

Lists the authenticated swimmer's workouts, newest first.

| Parameter | Required | Values/default | Description |
| --- | --- | --- | --- |
| `page` | No | integer ≥1; default 1 | Results page. |
| `per_page` | No | 1–100; default 20 | Workouts per page; clamped to range. |
| `workout_type` | No | `pool`, `open_water`, `running`, `walking`, `cycling`, `hiking`, `indoor_rowing` | Workout-type filter; land filters additionally require the owner's land-management capability. |
| `include_land` | No | `0` (default) or `1` | Include all land activity types only when the authenticated workout owner is also authorized to manage land workouts. A land `workout_type` filter also opts in to that type. Omitting this parameter preserves the existing swim-only default. |
| `date_from` | No | normally `YYYY-MM-DD` | Local workout date on/after value. |
| `date_to` | No | normally `YYYY-MM-DD` | Local workout date on/before value. |

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/workouts?workout_type=pool&date_from=2026-01-01&per_page=10&page=1"
```

Response fields:

- `workouts[]`: workout rows.
- `page`, `per_page`, `total`, `pages`: pagination.
- Each workout row: `id`, `workout_type`, `source_type`, `activity_environment`, `workout_start`, `workout_end`, `location`, `total_distance_m`, `original_distance`, `original_distance_unit`, `elapsed_time_ms`, `moving_time_ms`, `total_calories_kcal`, `pool_length_m`, `original_pool_length`, `pool_length_unit`, `primary_stroke`, `average_heart_rate`, `max_heart_rate`, `average_cadence`, `max_cadence`, `device_manufacturer`, `device_model`.

Example shape:

```json
{
  "workouts": [{"id":341,"workout_type":"pool","source_type":"fit","workout_start":"2026-10-20 07:00:00","total_distance_m":2800,"pool_length_unit":"m","primary_stroke":"BR"}],
  "page": 1,
  "per_page": 10,
  "total": 1,
  "pages": 1
}
```

## GET /health-connect/export-workouts

Returns changed, owner-owned swim workouts and, when the swimmer is authorized for land activity data, land workouts for Android to send to Health Connect. This incremental feed uses the ordinary app API `read` scope, returns a UTC `updated_at_gmt` cursor for each item, and excludes workouts whose `source_type` is `health_connect` so an imported Health Connect workout cannot echo back to its source. The client should advance its `(updated_at_gmt, id)` cursor only after handling each item. Historical backfills use the date filters on `GET /workouts` instead.

| Parameter | Required | Values/default | Description |
| --- | --- | --- | --- |
| `updated_after` | Yes | UTC `YYYY-MM-DD HH:MM:SS` | Return rows changed strictly after this time, plus same-time IDs greater than `after_id`. |
| `after_id` | No | integer; default 0 | ID tie-breaker for rows with the same update time. |
| `limit` | No | 1–100; default 100 | Maximum number of rows. |

The response contains `workouts[]`, each with the normal workout summary plus `updated_at_gmt`, `workout_start_gmt`, and optional `workout_end_gmt`, and `limit`. The GMT timestamps avoid interpreting site-local workout times as the phone's timezone. It is private and `no-store`. Detail should be loaded through the existing owner-scoped `GET /workouts/{id}` route. The feed never exposes notes, routes, raw source IDs, or files and excludes `source_type=health_connect` records so Android does not echo imported Health Connect workouts back to their source.

## GET /workouts/{id}

Returns one workout owned by the authenticated swimmer. Land activities additionally require the current owner's land-management capability; an authorized cross-user administrator cannot use this endpoint to obtain someone else's land workouts. Unauthorized or missing records return 404.

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/workouts/341"
```

The response includes all workout-summary fields plus `updated_at_gmt`, `workout_start_gmt`, optional `workout_end_gmt`, `workout_start_offset_seconds`, optional `workout_end_offset_seconds`, and `laps`. The offsets are the WordPress site's UTC offsets at the stored workout start and end times; Android uses them when creating Health Connect records so the phone's current timezone does not change the displayed workout time. Swimming includes `performances` and either pool `lengths` or open-water `analytics`; land workouts return recorded `laps` and `performances: []` without swimming evaluation. Existing REST API Access opt-in and authenticated owner scoping are unchanged. The workout list, detail, and Health Connect export feed set `Cache-Control: private, no-store`. They do not expose GPS routes, timestamps from trackpoints, Health Connect detail JSON, raw heart-rate samples, notes, source IDs or uploaded files.

### laps[]

Fields: `sequence_no`, `start_time`, `start_offset_ms`, `distance_m`, `elapsed_time_ms`, `moving_time_ms`, `stroke`, `source_lap_index`.

### Pool lengths[]

Fields: `sequence_no`, `start_time`, `start_offset_ms`, `distance_m`, `elapsed_time_ms`, `stroke`, `stroke_count`, `length_type`, `source_length_index`.

`stroke_count` is the recorded per-length count when a compatible source supplies it; it is otherwise `null`. `length_type` is normally `active` or `rest`.

### performances[]

Fields: `workout_id`, `course_unit`, `distance_value`, `stroke`, `duration_ms`, `achieved_at`, `is_personal_best`.

### Open-water analytics

Fields: `elapsed_pace_100m_ms`, `moving_pace_100m_ms`, `non_moving_time_ms`, `active_percent`, `cadence_point_count`, and `splits`.

Split fields can include `distance_m`, `split_time_ms`, `cumulative_time_ms`, `moving_split_time_ms`, `moving_cumulative_time_ms`, and `moving_estimated`. GPS coordinates and trackpoint rows are never returned.

If the workout does not exist or is not owned by the authenticated swimmer:

```json
{"code":"swimlog_rest_not_found","message":"Workout not found.","data":{"status":404}}
```

## Swimming analytics access and privacy

The private analytics routes in this section are available to the authenticated swimmer using either the existing REST API access permission or an owner-bound app token with the ordinary `read` scope. These routes do not accept a swimmer ID; analytics are calculated for the authenticated owner. Every successful response uses `Cache-Control: private, no-store`. App analytics access does not grant the separately consented `health:read` or `location:read` scopes.

The routes reuse the plugin's existing records, Race Readiness, `Pool_Analytics`, and `Training_Trends` services. The API presents their existing calculations and does not estimate missing source readings.

## GET /personal-bests

Returns personal bests for a course and record period. Omitting `period` preserves the original lifetime-PB response for existing clients. Clients can request the current or a historical age group explicitly.

| Parameter | Required | Values/default |
| --- | --- | --- |
| `course` | No | `m` or `yd`; the swimmer's saved default course if omitted (the site default is the initial fallback); unsupported values fall back to `m`. |
| `period` | No | `current`, `lifetime`, or `historical`; defaults to `lifetime` for backward compatibility. `current` falls back to lifetime if the owner has no current age group. |
| `age_group` | No | Required only to select a particular `historical` age group; must be a group with recorded performances for this owner and course. If omitted, the most recent historical group with performances is selected. |

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/personal-bests?course=m&period=historical&age_group=60%E2%80%9364"
```

Response:

```json
{"course_unit":"m","period":"historical","current_age_group":"60–64","age_groups":["60–64","55–59"],"selected_age_group":"55–59","personal_bests":[{"distance_value":100,"course_unit":"m","stroke":"BR","duration_ms":90000,"achieved_at":"2026-10-07 09:15:00","workout_id":341,"is_lifetime_best":false}]}
```

The response includes the effective `period`, `current_age_group`, available `age_groups`, and `selected_age_group`. It exposes age-group labels only; the swimmer's birth date and numeric age are never returned. Each PB row contains `distance_value`, `course_unit`, `stroke`, `duration_ms`, `achieved_at`, `workout_id`, and `is_lifetime_best`. An `OVERALL` stroke row can represent the fastest stored performance at a distance across strokes.

Invalid periods return HTTP 400 with code `swimlog_rest_pb_period`. An unavailable historical group returns HTTP 400 with code `swimlog_rest_pb_age_group`.

This is private, owner-scoped data and the response uses `Cache-Control: private, no-store`.

## GET /progression

Returns chronological PB progression for an exact distance/course and optional stroke.

| Parameter | Required | Values |
| --- | --- | --- |
| `distance` | Yes | positive integer in native course units |
| `course` | Yes | `m` or `yd` |
| `stroke` | No | `FR`, `BR`, `BACK`, `FLY`, `MIXED` |

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/progression?distance=100&course=m&stroke=BR"
```

Response fields: `distance_value`, `course_unit`, `stroke`, and `progression[]`. Each progression row uses the performance fields documented above.

Invalid course returns HTTP 400 with code `swimlog_rest_course`. Invalid stroke returns HTTP 400 with code `swimlog_rest_stroke`. WordPress REST validation handles missing required parameters.

The response is private, owner-scoped, and uses `Cache-Control: private, no-store`.

## GET /events

Returns upcoming events plus descriptive Race Readiness 2.0 evidence.

| Parameter | Required | Values/default |
| --- | --- | --- |
| `limit` | No | 1–50; default 10 |

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/events?limit=5"
```

Each `events[]` row contains `id`, `event_name`, `event_date`, `event_time`, `location`, `distance_value`, `course_unit`, `stroke`, and `readiness`.

The top level also returns `lookback_days` (currently 42).

The readiness object contains: `lookback_days`, `course_unit`, `stroke`, `event_distance`, `days_until_event`, `workout_count`, `length_count`, `distance_native`, `active_time_ms`, `last_workout_start`, `longest_recent_distance`, `longest_recent_duration_ms`, `longest_recent_workout_id`, `event_distance_or_longer`, `lifetime_pb_duration_ms`, `lifetime_pb_achieved_at`, `lifetime_pb_workout_id`, `recent_performance_count`, `recent_best_duration_ms`, `recent_best_achieved_at`, `recent_best_workout_id`, `recent_best_pace_100_ms`, `recent_average_pace_100_ms`, `latest_duration_ms`, `latest_achieved_at`, `latest_pace_100_ms`, `recent_change_ms`, `recent_change_percent`, `recent_best_vs_pb_ms`, `recent_best_vs_pb_percent`, and `descriptive_only`.

Race Readiness is descriptive evidence, not a readiness score, race-time prediction, fitness estimate, or recovery assessment.

The response is private, owner-scoped, and uses `Cache-Control: private, no-store`.

## GET /calendar

An authorized Android app connection can request its own land workouts and summary fields with `include_land=1`. The `includes_land` response flag confirms whether the records and totals include land activities. Each weekly bucket includes counts, known distance totals in meters, and distance sample counts by activity. Linked nonpreferred duplicate workouts are excluded from the totals.


Returns the private calendar model for an inclusive local date range.

| Parameter | Required | Values/default |
| --- | --- | --- |
| `start` | Yes | strict `YYYY-MM-DD` |
| `end` | Yes | strict `YYYY-MM-DD`; on/after `start` |
| `user` | No | swimmer ID; omitted means the authenticated swimmer; another swimmer requires `swimlog_manage_all_users` |

The requested range is limited to 367 inclusive days. The response contains the normalized calendar `range`, `workouts`, `events`, `weeks`, and `metric_metadata` produced by the shared Calendar service. Week boundaries honor the swimmer's configured Saturday, Sunday, or Monday first day of week.

Calendar workout data excludes notes, source/import details, device fields, coordinates, and GPS trackpoints. Public Results and Public Open-Water Routes do not grant calendar access.

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/calendar?start=2026-10-01&end=2026-10-31"
```

Invalid dates or reversed ranges return HTTP 400. Requests exceeding the range limit return code `swimlog_calendar_range_too_large`.

## GET /analytics/pool

Returns pool performance/efficiency analytics from normalized active lengths.

| Parameter | Required | Values/default |
| --- | --- | --- |
| `course` | No | `m` or `yd`; default `m` |
| `stroke` | No | `FR`, `BR`, `BACK`, `FLY`, `MIXED`, `UNKNOWN` |
| `months` | No | 1–24; default 6 |

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/analytics/pool?course=m&stroke=BR&months=6"
```

Top-level fields are `filters`, `groups`, `repeat_trends`, and `source_row_count`. `filters` reports the effective `course`, `stroke`, `months`, `start`, and `end`; an unsupported course falls back to meters, an unsupported stroke removes the stroke filter, and months are clamped to 1–24. `source_row_count` counts the normalized active lengths selected by the effective course/stroke and date window.

Each `groups[]` row contains `course_unit`, `pool_length`, `stroke`, `workout_count`, `active_lengths`, `distance_native`, `timed_lengths`, `avg_pace_100_ms`, `best_pace_100_ms`, `pace_consistency_cv`, `stroke_count_lengths`, `stroke_count_coverage_percent`, `avg_stroke_count`, `normalized_strokes_per_25`, `swolf_lengths`, `avg_swolf`, `metric_metadata`, and `months`. Each `months[]` row contains the same metrics plus `month`.

`repeat_trends` compares measured repetitions within like-for-like groups and has two fields:

- `rows[]`: one row per course, measured pool length, repeat distance, stroke, and month. Fields are `course_unit`, `pool_length`, `repeat_distance`, `stroke`, `month`, `full_month`, `repeat_workout_count`, `timed_repetition_count`, `avg_pace_100_ms`, `avg_workout_pace_cv`, `stroke_count_workout_count`, `stroke_count_samples`, `avg_stroke_count`, `previous_month`, `pace_change_ms`, `pace_change_percent`, `pace_cv_change_percentage_points`, and `stroke_count_change`.
- `excluded`: counts for `inactive_length`, `missing_workout`, `invalid_course`, `missing_pool_length`, `missing_stroke`, `unknown_stroke`, `mixed_stroke`, `invalid_repeat_distance`, `missing_month`, `untimed_repetition`, `missing_stroke_count`, and `single_timed_repeat_workout`.

Repeat pace requires at least two timed repetitions in a workout with the same measured course, pool length, repeat distance, and recognized individual stroke. Stroke-count averages use measured counts from eligible rows only. Month-to-month changes are provided only for adjacent complete calendar months; otherwise the comparison fields are `null`. Pace consistency is the average of each qualifying workout's pace coefficient of variation. Exclusion counts explain missing or incomparable readings and are not imputed.

Meters/yards, pool lengths, repeat distances, and strokes are kept separate. `avg_pace_100_ms` and `best_pace_100_ms` are milliseconds per 100 native course units. `pace_consistency_cv` and repeat pace CV are percentages. Missing timing/stroke counts remain `null` or are represented in exclusions; they are never estimated. `metric_metadata` documents units and provenance. This private owner-scoped response uses `Cache-Control: private, no-store`.

## GET /analytics/training-trends

Returns longitudinal training-volume trends.

| Parameter | Required | Values/default |
| --- | --- | --- |
| `months` | No | 1–24; default 6 |

```bash
curl --user "wordpress_username:APPLICATION_PASSWORD" \
  "https://example.com/wp-json/swimlog/v1/analytics/training-trends?months=6"
```

Top-level fields:

- `window`: effective current/previous period boundaries.
- `current` and `previous`: equal-period summaries.
- `comparison`: `distance_percent`, `workouts_percent`, `active_time_percent`, `frequency_percent`.
- `weekly`: weekly summaries plus `rolling_4_week_avg_distance_m` and `rolling_4_week_avg_workouts`.
- `monthly`: monthly summaries.
- `stroke_volume`: active pool-length distance/time/count by course and stroke.
- `pool_course`: active pool-length totals by course.
- `metric_metadata`: units/provenance.

Summary rows can contain `workout_count`, `distance_m`, `active_time_ms`, `pool_distance_m`, `open_water_distance_m`, `pool_workouts`, `open_water_workouts`, and `workouts_per_week`.

A percentage comparison is `null` when the previous period is zero and the current period is nonzero. Training load means recorded volume only, not physiological stress, fitness, recovery, or injury risk.

The response is private, owner-scoped, and uses `Cache-Control: private, no-store`. Analytics routes use the app token's ordinary `read` scope. They do not grant access to `/app/health-measurements` (`health:read`) or `/workouts/{id}/route` (`location:read`); those remain separate optional consents.

## Error handling

Exact WordPress authentication error codes/messages can depend on WordPress and the authentication mechanism. Clients should primarily handle HTTP status.

| HTTP status | Meaning |
| --- | --- |
| `400 Bad Request` | Invalid route parameter or missing required REST parameter. |
| `401 Unauthorized` | WordPress did not authenticate the request, such as an absent/invalid Application Password. |
| `403 Forbidden` | Authenticated user failed the route permission callback, such as a missing capability, REST API Access being OFF for portability routes, or attempting to read another swimmer's calendar without `swimlog_manage_all_users`. |
| `404 Not Found` | Owned workout not found/not owned, or route unavailable. |

Do not make client logic depend on a particular WordPress-generated authentication error message.

## Client guidance

1. Use HTTPS. For Android, store the revocable app bearer token in secure storage; for other clients, store Application Passwords as secrets.
2. Treat HTTP status as authoritative before parsing a success payload.
3. Expect optional measurements to be `null`.
4. Preserve units; do not mix meter and yard analytics.
5. Honor `moving_estimated`, `descriptive_only`, and metric provenance.
6. Page through `/workouts` using `page`, `pages`, and `per_page`.
7. Do not infer REST GPS access from Public Open-Water Routes.
8. Treat `swimlog/v1` as the compatibility boundary for this API version.

## Route summary

| Method | Route | Purpose |
| --- | --- | --- |
| POST | `/app-api/token` | Exchange a browser-authorized PKCE code for the scoped app API token. |
| GET | `/me` | Account identity, capabilities, timezone, and preferences. |
| PATCH | `/me/preferences` | Update only the scoped display preferences. |
| GET | `/workouts` | Paginated workout summaries. |
| GET | `/health-connect/export-workouts` | Incremental owner-only pool/open-water workout feed for Android Health Connect export; omits Health Connect sourced records. |
| GET | `/workouts/{id}` | Owned workout detail. |
| GET | `/personal-bests` | Current personal bests. |
| GET | `/progression` | PB progression. |
| GET | `/events` | Upcoming events plus Race Readiness 2.0. |
| GET | `/calendar` | Private calendar data and weekly summaries. |
| GET | `/analytics/pool` | Pool performance/efficiency analytics. |
| GET | `/analytics/training-trends` | Training-volume trends. |
| GET / POST | `/locations` | Owner's locations; create a location with `workouts:write`. |
| POST / PATCH / DELETE | `/workouts`, `/workouts/{id}` | Owner-only manual workout creation, metadata/manual-pool edits, and deletion; requires `workouts:write`. |
| POST | `/workouts/import` | Owner-only multipart workout file import through the existing importer; requires `workouts:write`. |
| GET | `/workouts/{id}/manual-document` | Editable source document for an owned manual pool workout. |
| GET / POST | `/app/manual-health-measurements` | Read only manual readings, or add a manually entered private blood pressure, heart rate, or weight record with `health:write`. |
| GET / POST | `/goals` | List owner goals or create a goal. |
| GET / PATCH / DELETE | `/goals/{id}` | Read, edit, or delete an owner goal; achievement history cannot be edited or deleted. |
| GET / POST / PATCH / DELETE | `/planned-workouts`, `/planned-workouts/{id}` | Owner’s planned workouts and completion links. |
| POST / PATCH | `/planned-workouts/{id}/move`, `/planned-workouts/{id}/duplicate`, `/planned-workouts/{id}/recurrence`, `/planned-workouts/{id}/status`, `/planned-workouts/{id}/completion-candidates`, `/planned-workouts/{id}/completed-workout`, `/planned-workouts/{id}/structure`, `/planned-workouts/duplicate-week` | Existing plan move, copy, recurrence, lifecycle, matching, and structured-workout association operations. |
| GET / POST / PATCH / DELETE | `/structured-workouts`, `/structured-workouts/{id}` | Owner’s structured prescriptions. |
| POST | `/structured-workouts/{id}/lifecycle` | Hide, unhide, or delete an eligible prescription. |
| GET / POST / PATCH / DELETE | `/event-records`, `/event-records/{id}`, `/event-records/{id}/result` | Owner’s event definitions and race results. |


## Owner resource management

All routes in this section require the matching app bearer write scope. They use the token-bound swimmer as owner. Application Passwords and read-only tokens cannot mutate records. Send JSON objects; unsupported fields are rejected. Successful responses use `Cache-Control: private, no-store`.

### Workouts

`POST /workouts` accepts a manual pool workout document with `workout` and `segments`, or a supported manual land activity with `activity`, local `start` (`YYYY-MM-DDTHH:MM`), optional `distance`, `distance_unit` (`m`, `km`, `mi`), and `duration_minutes`. Swim documents use the existing manual-workout schema and are validated by the same service as the web form.

`POST /workouts/import` accepts `multipart/form-data` with exactly one `file` part and requires the app token's `workouts:write` scope. It calls the existing private workout importer, preserving its per-account allowed-type settings, validation, source preservation, workout matching, and duplicate detection. Supported filename extensions are `.fit`, `.csv`, `.gpx`, `.tcx`, `.zip`, and `.gz`; archives must contain exactly one supported workout file. The uploaded file and expanded archive content may not exceed 10 MB. The original filename and workout payload are not returned. A new import returns HTTP 201 with `status: imported`; a repeated file or already-imported provider activity returns HTTP 200 with `status: duplicate`. When the exact file hash resolves to one completed workout owned by the authenticated user, the duplicate response also includes that `workout_id`; otherwise the field is omitted. Android may enqueue that existing record for Health Connect export without uploading the file again. A plausible existing-workout match returns HTTP 202 with `status: review_required` and the owner-scoped import ID; the source is preserved for review. Transient import contention or persistence failures return HTTP 503 so the client can retry the same file; existing file-hash duplicate detection makes that retry safe. Successful and duplicate responses are private and no-store.

`GET /workouts/import-reviews` lists the owner's uploads waiting for review. `GET /workouts/import-reviews/{id}` adds a limited incoming-workout summary for comparison. `POST` to that review accepts a `choice` of `attach` or `separate`, with an optional owned `location_id`. These routes require `workouts:write`. They omit raw files and stored paths.

`GET /training-plan-collections` lists the owner's recent private imported collections. `GET /training-plan-collections/{id}/schedule` returns the member prescriptions and their scheduling status. `POST` to that route requires `planning:write` and accepts `assignments`, an object keyed by prescription ID with ISO calendar dates. It returns the created `planned_ids`.

`GET /workouts/{id}/manual-document` returns the source document only for an owner’s manual pool workout. `PATCH /workouts/{id}` accepts either `{"document": {...}}` for an owner’s manual pool workout or a subset of `location_id` and `notes` for any owned workout. Imported workout source fields cannot be rewritten. `DELETE /workouts/{id}` removes only the owner’s selected workout through the existing cleanup service.

### Locations

`GET /workouts/{id}/visibility` returns the workout owner's stored preferences, effective sharing state, revision and a workout-specific nonce. `PATCH` accepts `visibility` (`private` or `public`), boolean `route_public`, integer `revision`, and the returned `nonce`. Both require `workouts:write`. The canonical visibility service rejects stale revisions and private workouts with public routes. Account-level Public Results and route consent still govern effective sharing.

`GET /workouts/{id}/source-history` requires `imports:read` and lists an owned workout's import types, import dates, statuses, and whether each import is authoritative. Filenames, paths, and source content are omitted.

`GET /workouts/{id}/associations` returns the matched plan and its linked prescription, if present. `POST` requires `planning:write` and accepts `kind` (`plan` or `structure`), integer `plan_id`, and integer `structure_id` when unlinking a prescription. A changed association returns HTTP 409. Unlinking retains the underlying records and uses the same history protections as the WordPress editor.

`GET /workouts/{id}/edit-metadata` returns current notes and the assigned location ID for the token owner's workout. It requires `workouts:write` and returns a private, no-store response. Use `PATCH /workouts/{id}` with a `notes` string to edit them or an empty string to clear them. For an owned indoor rowing workout, this response also includes `distance_m` (number or null). Send `{"distance_m": 5000}` by itself to correct the workout's total distance in meters. The correction is retained when rebuilding from preserved sources. Original source files, recorded laps, and original distance values remain unchanged. Other workout types reject this field.

`GET /workouts/{id}/rebuild` returns `eligible` when readable, completed FIT, CSV, GPX, or TCX sources are available. `POST` on the same route rebuilds the owner's workout from those sources, retaining its notes, location, and photo associations. Both methods require `workouts:write`. A missing or unsupported preserved source returns HTTP 409 on POST.

`GET /workouts/{id}/photos` returns the owned workout's attachment IDs. `GET /workouts/{id}/photos/{photo_id}` returns a base64 preview only for an owner-authored attachment linked to that workout. Both use private, no-store API responses and omit Media Library URLs.

`POST /workouts/{id}/photos` requires `workouts:write` and accepts `image` (base64 JPEG, up to 4 MiB and 2048 pixels per side) and an optional integer `replace_id` identifying a currently linked attachment. A workout can have up to three photos. `DELETE /workouts/{id}/photos/{photo_id}` removes the association and requires the same scope. Removed and replaced images stay in the Media Library. The underlying files follow the site's WordPress media URL access rules.

`GET /locations` lists only the authenticated swimmer’s locations with venue names and pool measurements for workout/event selection. It omits coordinates and private location notes.

`POST /locations` requires `workouts:write` and creates a location for the token-bound owner using the same validation and persistence service as the private Swim Log location form. The JSON object requires `name` and optionally accepts `pool_length` plus `pool_unit` (`m` or `yd`). Coordinates and private notes are not accepted from the app. The response returns the new owner-only location's `id`, name, and pool measurement fields with HTTP 201; it omits coordinates and notes. This scope does not permit updating or deleting locations.

```json
{"name":"Travel pool","pool_length":25,"pool_unit":"m"}
```

### Goals

`GET /goals` returns every supported goal type with current progress, status, and completion date. `POST /goals` accepts structured goal definitions through the owner-scoped `goals:write` token. In addition to existing one-time performance, date-range distance, recurring monthly distance, weekly frequency, and personal-best improvement goals, clients can create `single_workout_distance`, `period_duration`, `single_duration`, `period_count`, and `single_workout_pb` goals. Supply `target_distance` in the selected `course_unit` for distance goals, `target_duration_ms` for elapsed-time targets, and `target_count` for workout-count targets. `start_date` and `end_date` are inclusive. A single-workout distance goal can include `target_duration_ms` as its time limit; a single-workout PB goal records the swimmer's baseline at creation. Single-workout goals remain at zero progress and `not_started` until one qualifying workout meets the full goal; workouts that fall short do not count as partial progress. The request is validated by the same goal service used by the private WordPress Goals page. The API accepts only structured JSON; text parsing remains private to the WordPress page.

`GET /goals/{id}` returns one owner goal and its computed progress. `PATCH /goals/{id}` accepts the same editable goal fields as goal creation and revalidates the complete goal. It returns HTTP 409 when any achievement record exists; goal type and achievement history cannot be rewritten. `GET /goals/{id}/achievements` returns the owner’s immutable milestone snapshots, including recurring-period achievements. `DELETE /goals/{id}` returns HTTP 409 when any achievement record exists. The API never deletes or rewrites recorded milestone history.

### Planned workouts and structured workouts

Plans support `pool`, `open_water`, and `indoor_rowing` workout types. Indoor rowing accepts timed section instructions with M:SS steps, SPM and RPE targets, optional rounds, and a total time. The service validates the section and total times and calculates `planned_duration_ms` when omitted. Pool length, course, and swimming stroke must be empty for rowing. Use `notes` for private technique cues. No distance is inferred. A rowing plan can be matched to an owned recorded indoor rowing workout. Swimming prescriptions cannot be linked to rowing plans.

`GET /planned-workouts?start=YYYY-MM-DD&end=YYYY-MM-DD` uses an inclusive start and exclusive end, limited to 366 days per request. `POST /planned-workouts` creates a plan. `PATCH /planned-workouts/{id}` updates supplied plan fields and retains omitted fields. `DELETE` uses the existing structure-history preservation rule.

`GET /me/heart-rate-zones` returns the owner's five zone thresholds in `starts`, or an empty list. `PATCH` requires `preferences:write` and accepts five strictly increasing whole BPM values from 30 to 240, or an empty list to clear them.

`GET /workouts/{id}/heart-rate-zones` returns `configured` and the owned workout's aggregate `analysis`. It uses the same measured time calculation as the WordPress workout view, excludes long sample gaps, and never returns individual samples.

`GET /workouts/{id}/heart-rate-samples` returns only timestamped BPM samples from that workout's own trackpoint source, as `samples[]` with `time_utc` and `beats_per_minute`. It does not include samples stored from Health Connect, preventing an export from echoing imported Health Connect values back to Health Connect. Access is owner-scoped and requires the ordinary app `read` permission.

`GET /planned-workouts/{id}/regenerate-structure` previews the current and proposed documents and returns a `preview_hash`. `POST` requires `planning:write` and accepts that hash. It rechecks the current instructions and linked prescription before saving. Changed previews and prescriptions locked by recorded workout history are rejected with HTTP 409.

`GET /planned-workouts/from-swim/{id}` previews conversion of an owned recorded pool swim. It returns the prescription document, a suggested title, warnings, and a source hash. `POST` on the same route requires `planning:write` and accepts `source_hash`, `title`, and `planned_date` (today or later). It checks that the preview still matches the recording, then creates a private prescription and linked planned workout. The response contains `structure_id` and `planned_id`.

Plan actions are `POST /planned-workouts/{id}/move` with `date`, `POST /duplicate` with optional `planned_date`, `POST /recurrence` with weekday numbers and `end_date` (maximum 366-day span), `POST /planned-workouts/duplicate-week` with `source_start` and `target_start`, and `PATCH /status` with a supported status. `GET /completion-candidates` lists same-day matching workouts. `PATCH /completed-workout` accepts an owned `workout_id` or `null` to clear the match. `GET /structure` returns the attached owner prescription document, or `null` when none is linked. `PATCH /structure` accepts an owned `structure_id` or `null` to link or unlink a prescription.

`GET /structured-workouts?filter=active|hidden|all` lists the owner’s prescriptions. `POST /structured-workouts` accepts `title` and a validated `document`. `PATCH /structured-workouts/{id}` updates the title and/or document. `DELETE /structured-workouts/{id}` deletes only when no plan or recorded swim references it. `POST /structured-workouts/{id}/lifecycle` accepts `hide`, `unhide`, or `delete`; recorded or referenced structures remain protected by existing service rules.

`GET /structured-workouts/{id}/export/{format}` returns an owner-only export with `filename` and base64 `content`. Formats are `fit`, `pdf`, and `txt`. FIT uses the same prescription validation and encoding as the WordPress editor.

`POST /structured-workouts/pdf/preview` accepts a multipart PDF in `file` (10 MiB maximum) and requires `planning:write`. The response includes an owner-bound `preview_token` and candidate workouts with source lines, parsed documents, and review flags. The uploaded PDF is request-scoped. Extracted text expires after 24 hours.

`POST /structured-workouts/pdf/import` requires the same scope. Submit `preview_token`, the collection `name`, integer workout sequences in `selected`, and `reviews` keyed by sequence. Each selected review includes `reviewed: "1"`, the edited `document` as a JSON string, reviewed `total` as a decimal string, and `unit` (`m` or `yd`). The server reparses the original text, validates all selected reviews and their totals, and imports them as a private collection. Success returns `plan_id` and `count` and consumes the preview.


### Events and race results

`GET /event-records?view=upcoming|past|all` lists the owner’s event records. `POST /event-records` creates one; `PATCH /event-records/{id}` updates supplied event fields; `DELETE` removes that owner’s event. `PATCH /event-records/{id}/result` updates `time` (race time string or `null`), `placement` (positive integer or `null`), and/or `notes`. The existing `GET /events` readiness route remains unchanged.

## Private app data routes

These routes require the matching app bearer scope and use the token-bound swimmer as the only owner. They return `Cache-Control: private, no-store`. They do not accept an owner ID.

### GET /app/health-measurements

Requires the optional `health:read` scope. Required query parameters are exact `start` and `end` dates in `YYYY-MM-DD` format, at most 62 inclusive days. It returns the same private, normalized measurement calendar projection as the internal cookie-and-nonce route. More than 500 reports or 2,000 observations returns HTTP 413. No provider payloads, account IDs, or arbitrary provenance are exposed.

### GET /app/manual-health-measurements

Requires the separately consented `health:write` scope. Required query parameters are exact `start` and `end` dates in `YYYY-MM-DD` format, at most 62 inclusive days. The response uses the private calendar measurement projection but includes only readings whose source is `Manual`; it does not reveal Garmin, iHealth, or Health Connect records.

### POST /app/manual-health-measurements

Requires the same `health:write` scope and saves one measurement entered by the authenticated swimmer. No owner ID, provider source ID, provenance, or arbitrary fields are accepted. `observed_at` must be an RFC 3339 timestamp with an explicit UTC offset; its local date, local time, offset, and UTC instant are retained. A weight accepts a positive `value` and `unit` (`kg` or `lb`) and is stored in kilograms. A blood-pressure entry accepts positive integer `systolic` and `diastolic` values in mmHg with systolic greater than diastolic. A heart-rate entry accepts an integer `value` and `unit=bpm`. Exact retries at the same time and value are idempotent. The response contains only a saved/already-saved status and bounded counts, never measurement values. Entries are private and labeled `Manual`.

### GET /sync/health

Requires `sync:read`. Returns the current swimmer’s provider cards with enabled state, classified health, attempt/success/completed/partial timestamps, bounded counts, and safe status details. Credentials, provider error strings, and health samples are excluded.

### GET /workouts/{id}/import-diagnostics

Requires `imports:read`. Returns the existing owner-scoped provenance and completeness inventory: source labels and statuses, normalized field availability, lap/length/GPS/heart-rate counts, Health Connect detail inventory, and safe notices. It omits filenames, source identifiers, hashes, raw payloads, and route coordinates.

### GET /workout-reconciliation/candidates

Requires `reconciliation:read`. Accepts optional `page` (default 1) and `per_page` (default 20, maximum 30). Each pair contains two limited workout summaries, comparison metrics, source labels, completeness flags/counts, and the current decision with its revision. Private notes, coordinates, user IDs, and arbitrary import metadata are not returned.

### POST /workout-reconciliation/review

Requires `reconciliation:write`. JSON fields: `a`, `b` (distinct positive workout IDs), `action` (`link`, `dismiss`, or `clear`), `revision` (nonnegative integer), and for `link`, `preferred_workout_id` (one of the two IDs). The server binds the existing review service to the authenticated owner and applies its optimistic revision check. This records only the owner’s review choice; it never merges, edits, hides, or deletes either workout.

### GET /workouts/{id}/route

Requires the optional `location:read` scope and returns only valid latitude/longitude points, their UTC `time_utc` when recorded, and route distance and sequence number when stored. `altitude_m`, `horizontal_accuracy_m`, and `vertical_accuracy_m` are optional metric fields and appear only when the importer retained valid source values. FIT altitude/GPS accuracy, GPX/TCX elevation, and explicit metric accuracy extensions are supported; values such as GPX `hdop` are not converted into meters. Missing route metadata is not estimated. It excludes heart rate, cadence, source payloads, and workout notes. The workout must belong to the authenticated swimmer. Precise coordinates may identify home or other sensitive locations, so this permission is presented separately and unchecked by default.

## GET /calendar/measurements

Internal health-calendar projection only. This route requires the current owner's valid WordPress logged-in cookie AND an X-WP-Nonce header verified for wp_rest, plus swimlog_view_own_results and swimlog_manage_own_workouts. Application Password or other noncookie authentication alone is insufficient. No external REST opt-in or public-results setting grants access. A user parameter may only identify the current owner; swimlog_manage_all_users does not authorize another owner's health records.

Required start/end: exact YYYY-MM-DD, at most 62 inclusive days (enough for a full calendar grid). Unknown or unassigned measurement dates are not inferred from UTC. Queries use stored calendar_date/provider_date and half-open indexed boundaries. More than 500 report rows or 2,000 observations returns HTTP 413, requesting a smaller range; no silent truncation.

Response: range (start/end/date_policy), days (date, reports, readings, aggregates) and invalid_records. Provider reports expose named summary roles and verified reporting/sleep windows. Readings expose approved grouped values/units, source label, UTC/local time and verified offset, date_basis and conflict flag. Non-sample observations remain in aggregates. No averaging or clinical interpretation is performed.

Observation IDs identify only owner-authorized internal records. External measurement/account IDs, owner IDs, hashes, arbitrary provenance/context, devices and raw payloads are excluded. Unknown/malformed numeric envelopes are counted and omitted. Responses use Cache-Control: private, no-store.

This separate route does not change GET /calendar or existing portability responses. No visible measurement indicators are added until the calendar presentation phase.

## Canonical public workout reads (development)

These separate **GET-only** routes allow anonymous reads of the canonical whitelist:

- `/swimlog/v1/public/workouts?user={owner_id}&page=1&per_page=20` (`/public/workouts`): eligible workouts, `total`, `pages`, `page`, `per_page`. Optional `workout_type`, `date_from`, `date_to` filters. Counts and pagination exclude private history.
- `/swimlog/v1/public/workouts/{id}` (`/public/workouts/{id}`): a single projected workout, or 404 for private/missing/unsupported records.

Both require explicit owner Public Results and the per-workout public grant. Responses are `private, no-store`; public embeds also disable caching. Supported types are pool, open_water, running, walking, cycling, hiking and indoor_rowing. This does not open the authenticated portability or calendar/measurement routes above. No public route accepts writes.

Public fields: ID, date without start clock, type, distance/native units, elapsed/moving durations, pool course, stroke, SWOLF/equivalent swimming steps, recorded active lengths, safe splits and performance durations. Notes, photos, location labels, device/source details, files, raw metadata, health/sensor fields and stored personal-best flags are excluded. `route` is null unless the additional workout route flag and applicable explicit owner route consent permit geometry. When allowed, it contains `segments` of latitude/longitude pairs, without timestamps or sensor values. A public workout grants no management permission.

See [canonical contract](docs/public-workout-visibility.md) and [standalone implementation prompt](docs/standalone-public-visibility-handoff.md). The legacy authenticated API remains separate and excludes GPS trackpoints even when route sharing is enabled.

