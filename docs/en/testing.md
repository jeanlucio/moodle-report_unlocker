# 🧪 Automated Tests

Unlocker ships with **225 PHPUnit test cases** and a **27-scenario Behat suite**, run on every
CI push across the full matrix (Moodle 4.5 → 5.x, PostgreSQL & MariaDB).

### PHPUnit — Unit & Integration Tests

| Test file | Cases | What is covered |
|-----------|------:|----------------|
| `ai/assistant_test.php` | 21 | The assistant class can be constructed against a real course's condition set without error; a user-profile restriction's value never reaches the prompt sent to the AI (only a placeholder does); the preview keeps only the updates each restriction type allows, so a new profile value proposed by the AI is never shown or applied; the AI response is read with or without a code fence, invalid changes are skipped and a non-JSON reply is refused; and the date the AI writes is read in the teacher's timezone, with anything other than an exact `YYYY-MM-DD[ HH:MM[:SS]]` date refused (11 data-set cases); and the preview names the group, grade item or activity a restriction refers to instead of showing its id, and shows a "from" date as "from"; activity and section names reach the preview as plain text, and each change carries the fingerprint of the restriction it was built from, and the preview table template escapes those names once; the preview shows the labels and values the report form shows (an expected completion state, a profile operator, a removed grade bound), not the stored keys and codes, and a profile condition by its field's label. An activity the user's role may not edit is not sent to the AI and a change to it is dropped from the preview. The call to the AI provider itself is verified by hand against a real provider, not unit-mocked here; a value of an unexpected type in the answer is left out, without warnings |
| `ai/service_test.php` | 2 | The "Allow AI tools for this course" switch (Moodle 5.1+; skipped on 4.5): it turns the AI off for the course and its activities and for no other course, and a course with it off is not offered the assistant and sends nothing to any source, the AI Hub included (the hub is replaced by a test client that counts the requests) |
| `external/ai_apply_test.php` | 9 | The web service that applies AI changes: a stored profile value is never overwritten; text values (a date's direction, a profile operator) are written as text; fields a restriction type does not have are ignored and its own fields cannot be removed; and several changes to one activity in the same request are all applied, with indices referring to the restrictions as they were; and changes that would break a restriction (a group of another course, a profile operator that would need the hidden value, a backward grade range) are not written while a valid change in the same request is; and a change is refused, with nothing applied, when the restriction at its index is no longer the one previewed or the change carries no fingerprint, so applying the same deletion twice removes one restriction, not two; and a change to an activity the user's role may not edit (or to a section without the right to edit the course) applies nothing, not even the other changes in the request; and a change previewed before its activity was deleted is dropped while the deletion waits for cron |
| `external/ai_chat_test.php` | 1 | The web service that receives the teacher's message accepts it, and returns the AI summary and the preview, with "<" in the text |
| `form/conditions_form_test.php` | 39 | The report form: each activity select is sent with only its selected option and the page carries each list once, in course order; a submitted activity outside the displayed options is still accepted; stored values are shown as defaults and the date selector offers only the years around the course's dates; the operator selects name the fields the page hides while they do not apply (the "show" checkboxes, a profile value under "is empty"); an activity that no longer tracks completion keeps its own option; and a stored value the lists do not offer (the "previous activity" of a completion condition, a deleted grade item, group, grouping, custom profile field, PlayerHUD item or PlayerHUD class, each labelled as what it is) keeps its own option, selected, so saving the form as displayed gives it back unchanged (7 data-set cases); and grade bounds are checked as the core grade condition form checks them, from 0 to 100 with the minimum below the maximum and a decimal comma read as such (9 data-set cases); and names reach the page escaped once, with the search attribute holding the lowercase plain name, accented capitals included (2 data-set cases, one per value of `formatstringstriptags`); a user who can only view the report gets the restrictions as text and disabled checkboxes, without a save button, remove boxes or the option lists; and no completion select offers the activity it belongs to, while a stored condition on the activity's own completion keeps its option and is refused on save unless removed; and a profile operator that compares a value is refused with an empty or blank value, as the core profile condition form refuses it (8 data-set cases); and a save tells which entries changed after the page was built, so the report leaves them as they are instead of writing the page's old values over them; and an activity the user's role may not edit is shown frozen, with a note and nothing to remove, and sends no values even when they are forged; a grade select offers the course total but not the activity's own grade item (left out of the shared list too), and a stored condition on that item is shown as the activity itself and refused on save |
| `local/ai_policy_test.php` | 4 | The AI usage policy check: a user who has not accepted the policy is refused and let through once they have; a request with no user behind it is let through; one user's answer does not count for another; and the AI service refuses to send anything for a user who has not accepted |
| `local/ai_updates_test.php` | 44 | Validation of AI-proposed updates per restriction type (41 data-set cases): integer, number-or-null and fixed-choice fields; "from"/"until" mapped to the stored date direction; out-of-range, fractional, boolean and non-numeric values dropped; ids that are not items of the course (group, grouping, grade item, activity, PlayerHUD item and class) dropped, and so is an activity depending on its own completion; a profile operator cannot switch between comparing a value and checking for emptiness; grade bounds stay within 0-100 with the minimum below the maximum, stored bounds included; PlayerHUD fields of another subtype dropped; the profile value and field never changeable; nested groups and other plugins' restrictions not editable. The validator built for a course knows that course's items by name and no other course's, and drops a grade condition moved to one of the restricted activity's own grade items |
| `local/condition_writer_test.php` | 53 | The pure parse-and-rewrite logic behind every inline edit and bulk removal: malformed/empty/`c`-key-missing JSON is left untouched; field updates (date, group, grade min/max, profile operator/value), `null`-value field unsetting, single/middle/all condition removal with index reindexing, and combined update+removal in one pass; the four-operator `opchange` (`&`/`|`/`!&`/`!|`) including no-op and preserve-existing cases; per-condition `showc` flips and reindexing after removal; the global `showchange` flag and its interaction with per-condition `showc`; both AND→OR and OR→AND operator transitions correctly switching between the global-`show` and per-condition-`showc` visibility mechanisms; and the full `save_module_conditions()`/`save_section_conditions()` DB-persistence path — field/`op`/`showc`/global-`show` writes, cross-course isolation (an activity or section ID from another course is silently ignored), and batched independent updates across several activities in one call; and the `course_module_updated`/`course_section_updated` events triggered for each activity or section whose restrictions changed (and none for one that came out the same), as editing it in Moodle does; and a subsection's activity and section keep the same restrictions whichever of the two is saved, sections being saved through the course format's section API; and a restriction written by Moodle's own form (accented letters and slashes left unescaped, an integer grade bound) saved back with the values it holds is no change, keeps its stored text and triggers no event, while a profile value is still compared as text |
| `local/conditions_test.php` | 49 | Reading and shaping restriction data for the report: empty/malformed/missing-`c`-key input returns no conditions (6 data-set variants); every supported condition type is parsed with its original array index preserved and all raw fields kept under `data`; nested AND/OR groups are returned as the distinct `nested` type instead of being expanded; per-condition `showc` is read with its `true` default when absent; the `groups`/`groupings`/profile-fields lookups return course-scoped id→name maps that never leak another course's groups; filter-panel section list generation with sequential section numbers; module- and section-level condition discovery (empty course, single restriction, multiple restrictions, and type deduplication for the filter dropdown); and completion-tracked activity discovery excluding modules with tracking disabled; and every course list (groups, groupings, activities, grade items, sections, custom profile fields) holds plain text with filters such as multilang applied (2 data-set cases, one per value of `formatstringstriptags`); and a subsection's restrictions are listed once, under its activity; a nameless section shows the course format's default name (the dates of a weekly section); a restriction type the report has no label for is shown by its availability plugin's name, not its internal name (the third-party case is skipped where no such plugin is installed); and a grade item whose activity is missing is named after the module type; and each entry says whether core lets the user edit it (`moodle/course:manageactivities` in the module, `moodle/course:update` for a section); the grade items are the ones the core restriction form offers (course and category totals and a workshop's assessment grade included, an activity being deleted left out), and each activity's own grade items are mapped to it; every PlayerHUD item is listed, as the availability_playerhud form lists them, with a disabled one marked as such, read only through the block's API: a block older than `get_enabled_names()` marks nothing and one older than its API lists nothing (skipped where block_playerhud is not installed); a profile field core cannot evaluate and an activity being deleted are not listed |
| `privacy/provider_test.php` | 3 | Privacy API: the class implements Moodle's `null_provider` interface, and `get_reason()` returns a non-empty language-string key that actually resolves through `get_string()` |
| **Total** | **225** | |

```bash
vendor/bin/phpunit --testsuite report_unlocker
```

**Line coverage by file** (`moodle-coverage`, PHPUnit + Xdebug, 07/12/2026). The figures count
every line the suite executes, not only what each test's `@covers` names:

| File | Line coverage | Methods run |
|------|:-------------:|:-----------:|
| `local\ai_updates` | 100% (66/66) | 6/6 |
| `local\text` | 100% (2/2) | 1/1 |
| `privacy\provider` | 100% (1/1) | 1/1 |
| `local\condition_writer` | 99% (121/122) | 3/4\* |
| `local\conditions` | 97% (199/205) | 13/18 |
| `external\ai_apply` | 85% (95/112) | 2/5\* |
| `form\conditions_form` | 81% (506/626) | 15/19 |
| `local\ai_policy` | 80% (4/5) | 1/2 |
| `ai\assistant` | 70% (270/385) | 6/15 |
| `ai\service` | 30% (18/60) | 0/5 |
| `external\ai_chat` | 0% (0/51) | 0/3 |
| `lib.php` | 0% (0/10) | 0/1 |
| `db/upgrade.php` | 0% (0/1) | 0/1 |
| **Total (13 files)** | **77.9% (1282/1646)** | |

\* A method counts only when every one of its lines runs, so a method with one untested branch
is not counted even though most of its lines are.

The total is pulled down by code that needs a browser or an AI provider. The report form
(`form\conditions_form`) is unit-tested for its defaults, date range and option lists, while its
per-type rendering, the course menu entry (`lib.php`) and the page itself (`index.php`, not
measured by PHPUnit) are exercised by the Behat suite. The call to the AI provider
(`ai\service`, `external\ai_chat`, and `ai\assistant::process()`) has no automated test: it is
verified by hand against a real provider. Only the "Allow AI tools for this course" switch is tested
there, with the AI Hub replaced by a test client. Everything around that call is unit-tested: the
prompt (including the hidden profile value), the reading of the AI response and its dates,
the preview, the per-type validation of the changes, and the web service that applies them.

### Behat — Acceptance Tests

PHPUnit covers the plugin's business logic; these scenarios exercise the actual rendered UI end
to end — things a unit test cannot see, like the filter panel, inline editing forms, and the
bulk-removal confirmation modal.

| Feature file | Scenarios | What is covered |
|---------------|----------:|----------------|
| `access.feature` | 3 | Navigation link visibility per role; the `report/unlocker:view` capability gates access to the report itself |
| `display.feature` | 5 | Empty-course message; activity listing with date conditions rendered as human-readable text; filter controls are present on the page |
| `edit.feature` | 4 | Saving with no changes is a no-op; single and selective condition removal across several activities; section-level conditions are editable the same way as module-level ones |
| `filters.feature` | 8 | Section, restriction-type, and name-search filters work independently and combined; the no-results message; the Clear filters control resets every filter at once |
| `remove_all.feature` | 7 | The bulk-removal confirmation modal shows the correct condition count for the active filter; confirming removes only the filtered set; cancelling leaves every condition intact; restrictions the teacher may not change are left out of the count and kept, and a notice replaces the modal when none can be removed |
| **Total** | **27** | |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@report_unlocker --profile=chrome
```
