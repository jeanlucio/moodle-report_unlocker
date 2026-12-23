# Changelog — report_unlocker

All notable changes to this plugin are documented here.

---

## [v1.1.1] — 2026-12-23

### Fixed
- Custom profile fields that Moodle cannot evaluate in a restriction, such as a text area, are
  no longer offered. A restriction on one of them was met by no student.
- Activities being deleted (waiting for cron) no longer appear in the report or in the AI
  assistant, and an AI change previewed before the deletion is not applied to them.
- The AI assistant no longer refuses a message, a summary or an activity name holding "<"
  followed by a character, as in "grade <60".
- An AI answer in an unexpected format no longer shows "Array" as the summary or points a change
  at another condition.

---

## [v1.1.0] — 2026-12-07

### Added
- Restriction changes, from the report or the AI assistant, are recorded in the course logs
  as editing the activity or section in Moodle records them.
- Users who may view the report but not edit restrictions (by default, non-editing teachers)
  see the restrictions read-only, without save or remove controls.
- The AI assistant asks for the site's AI usage policy to be accepted before it answers.
- Restrictions changed by someone else after the report was opened are no longer overwritten:
  those entries are kept and named in a warning, and the rest of the page is saved. An AI
  change is applied only if the restriction still matches what its preview showed.

### Changed
- The report respects Moodle's rights to edit each activity and section: entries the user may
  not change are shown frozen, are left out of the save and of "Remove all visible", and are
  not shown to the AI assistant.
- The course and activity "Allow AI tools" setting now turns the assistant off whatever AI
  source is configured, the AI Hub included.
- Profile restriction values are no longer sent to the AI provider.
- PlayerHUD items and classes are read through the PlayerHUD block's API (block v1.11.0 or
  later). A disabled item is listed and marked as such.
- The grade item list matches the core restriction form: course and category totals are
  offered, and an activity's own grade items are not.
- Section restrictions are saved through the course format API, and a subsection keeps the
  same restrictions on its activity and its section.
- The report loads much faster on large courses: a course with 400 restricted activities
  went from over 20 seconds and 16 MB of HTML to a few seconds.
- Restriction types, unnamed sections and the AI preview use the labels Moodle shows.

### Fixed
- Saving the report no longer changes conditions nobody touched: stored values missing from a
  list keep their own option, dates with seconds are kept, and unchanged activities are not
  rewritten.
- Grade bounds and profile values are checked as the core forms check them; an empty profile
  value is refused.
- AI changes are validated per condition type before the preview and again before they are
  written, and several changes to the same activity are all applied.
- "Remove all visible" counts only the restrictions the user may remove, and works when the
  global search is enabled.
- Names with "&" or multilang filters are shown correctly, and accented names can be searched.
- The AI assistant modal works on Moodle 4.5, keeps keyboard focus after a reply, and sends
  one request per message.

## [v1.0.6] — 2026-09-25

### Confirmed
- Tested and confirmed compatible with Moodle 5.3.

## [v1.0.5] — 2026-07-13

### Fixed
- The AI restriction assistant now respects a course's "Enable AI tools" setting when
  falling back to Moodle's core AI subsystem. Previously, turning AI tools off for a
  course had no effect on this plugin if a core AI provider was configured at the site
  level.

## [v1.0.4] — 2026-06-29

### Changed
- The AI restriction assistant now sources its API keys from the AI Hub
  (`local_aihub`) plugin, trying the user's personal key first and then the
  site key. A site with a `core_ai` provider keeps working without the hub
  installed, as before.

### Fixed
- AI-proposed date changes now resolve to the correct date. The assistant is
  told the current date and timezone, the model returns a plain local date,
  and the timestamp is computed on the server in the user's timezone, so the
  year is no longer guessed and the time is no longer off.
- The confirmation dialog now shows the proposed new value of each change in a
  dedicated column, so the result can be reviewed before it is applied.

## [v1.0.3] — 2026-06-20

### Changed
- The internal `locallib.php` library was replaced by autoloaded classes under
  `classes/local/`: `conditions` (reads availability conditions and the report's
  filter option data) and `condition_writer` (applies and saves condition
  changes). Behaviour is unchanged; this removes the legacy global-function
  library in favour of namespaced classes. Unit tests were reorganised to mirror
  the new classes under `tests/local/`.

## [v1.0.2] — 2026-06-15

### Added
- Add `github-release.yml` GitHub Actions workflow for automated GitHub Release
  creation from tags.

### Changed
- AI provider resolution order corrected: when an optional third-party hub is
  present, it now takes priority over the direct `core_ai` path. Previously
  `core_ai` was tried first, which could override a key already configured in
  the hub. Behaviour without the hub is unchanged.
- The Moodle `core_ai` manager is now retrieved through the dependency container
  (`\core\di::get(\core_ai\manager::class)`), the documented retrieval pattern,
  instead of a reflection-based constructor shim. Behaviour is unchanged.

---

## [v1.0.1] — 2026-06-09

- Add missing `COPYING.txt` (GPL v3 full license text) required by the Moodle Plugin Directory.
- Add `moodle-release.yml` GitHub Actions workflow for automated publishing to the Plugin Directory.

---

## [v1.0.0] — 2026-06-08

Initial public release.

### Features

- **Unified dashboard** — view all access restrictions (availability conditions) across activities, resources, and sections in a single, filterable page.
- **Inline editing** — edit every restriction type directly in the report without navigating to individual activity settings:
  - **Date** — date/time picker for "allow from" and "restrict until" conditions.
  - **Group** — select a specific Moodle group or "any group".
  - **Grouping** — select a grouping.
  - **Grade** — grade item selector with optional minimum % and maximum % inputs.
  - **Completion** — activity selector and expected completion state (incomplete / complete / pass / fail).
  - **User profile** — field selector (standard + custom profile fields), operator, and value input.
  - **PlayerHUD** — subtype-aware editing: minimum level, item + quantity + operator, or RPG class selector (requires `availability_playerhud` and `block_playerhud`).
  - **Nested restriction groups** — displayed read-only with a direct link to edit natively in the activity/section settings.
- **Remove checkbox** per condition — mark any restriction for deletion and save all at once.
- **Operator selector** per activity/section (`&` / `|` / `!&` / `!|`) — control whether the student must match all, any, not all, or not any of the listed conditions.
- **Per-condition visibility toggle** (`showc`) — controls whether a hidden condition is shown greyed-out or fully invisible to students (used with `&` and `!|` operators).
- **Global visibility toggle** (`show`) — single flag applied to the whole restriction group (used with `|` and `!&` operators).
- **AI Restriction Assistant** — describe changes in natural language; the assistant proposes a preview of affected conditions, and changes are applied only after explicit confirmation. Integrates with the Moodle `core_ai` subsystem (Moodle 4.5+); also compatible with optional third-party AI hubs that follow the ecosystem delegation pattern. The AI button is hidden when no provider is configured.
- **Remove all visible** — marks all restrictions matching the current filters for removal and saves after a confirmation dialog.
- **Advanced filter bar** — filter by section, by restriction type, and by activity name (with debounced live search); filters can be combined. A "Clear filters" button resets all at once.
- **Navigation integration** — a link to the report is injected automatically into the course navigation menu (visible only to users with `report/unlocker:view`).
- **Two capabilities**: `report/unlocker:view` (teachers, managers) and `report/unlocker:editconditions` (editing teachers, managers).
- **Privacy API** — null provider declared; the plugin stores no personal data.
- **Full English and Brazilian Portuguese** language support.
- **Comprehensive test suite** — 70 PHPUnit tests (parse, apply, save, integration, privacy) and 29 Behat scenarios (access, display, filters, remove-all, edit).
