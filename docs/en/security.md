# 🔐 Security & Privacy

* **Capability-based access control:** Only users with `report/unlocker:view` can access the
  report. Changing restrictions also requires `report/unlocker:editconditions`; a user without it
  (by default, a non-editing teacher) sees the restrictions as read-only text.
* **Same rights as editing in Moodle:** The report never lets a user change what Moodle itself would not. An activity's restrictions can only be changed by a user who may edit that activity (`moodle/course:manageactivities` in the activity), and a section's by a user who may edit the course (`moodle/course:update`). Anything else is shown read-only, is not sent to the AI assistant, and is refused if a request asks to change it, so a permission override on a single activity is respected.
* **Session key verification:** All modifications (edit, delete) require a valid session key.
* **No lost updates:** If the restrictions of an activity or section change after the report page was opened (another tab, another teacher, the AI assistant), saving the page leaves them as they are and names them, instead of writing the page's old values over them.
* **Server-side validation:** Restriction changes are validated against the course context.
* **Audit-friendly:** No bulk deletions without explicit user confirmation. Every activity or
  section whose restrictions change is recorded in the course logs (`course_module_updated`,
  `course_section_updated`), with who changed it and when, as editing it in Moodle does.
* **Privacy:** This plugin stores no personal user data of its own. It implements Moodle's
  Privacy API (`null_provider`). Compliance with GDPR/LGPD rests with the institution that runs
  the site; the plugin's part is to describe accurately what it does with data.

### 🤖 AI Assistant

The optional AI assistant only activates once either Moodle's own `core_ai` (4.5+) or the
[AI Hub](https://moodle.org/plugins/local_aihub) plugin is configured with a provider key.
Before the first request, the teacher must accept the site's AI usage policy (Moodle's own
policy dialogue), and the server refuses requests from anyone who has not. A course (or
activity) whose "Allow AI tools for this course" setting is off (Moodle 5.1+) is not offered the assistant,
and the server sends nothing from it to any source, the AI Hub included.

What is sent to the AI provider: the teacher's request and the course's restrictions — activity
and section names, and each restriction's settings (dates, group and grouping IDs, grade
thresholds, completion requirements, PlayerHUD settings). The value of a user-profile
restriction (for example an e-mail address or ID number in "ID number is 2024123") is never
sent: the AI sees a placeholder, cannot change that value, and the stored value is always
kept. The assistant panel tells the teacher what is sent. It generates a preview and applies
nothing without explicit confirmation. The AI's reply is treated as untrusted: each proposed
change is checked on the server, both before the preview and again before it is written. Ids
must be items of the course, an activity cannot be made to depend on its own completion or on a
grade in itself, grade ranges must lie between 0 and 100 with the minimum below the maximum, and
a change that would leave a restriction unreadable by Moodle is dropped. If the
restrictions changed after the preview was made, nothing is applied and the teacher is asked to
run the assistant again.

The plugin does not call the AI provider itself: the request goes through `core_ai` or the AI
Hub, whose own Privacy API declarations cover the external destination and the request log.
