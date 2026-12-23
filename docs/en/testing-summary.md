# 🧪 Automated Tests

Unlocker ships with **225 PHPUnit test cases** and a **27-scenario Behat suite**, run on every
CI push across the full matrix (Moodle 4.5 → 5.x, PostgreSQL & MariaDB).

### PHPUnit — Unit & Integration Tests

| Test file | Cases |
|-----------|------:|
| `tests/ai/assistant_test.php` | 21 |
| `tests/ai/service_test.php` | 2 |
| `tests/external/ai_apply_test.php` | 9 |
| `tests/external/ai_chat_test.php` | 1 |
| `tests/form/conditions_form_test.php` | 39 |
| `tests/local/ai_policy_test.php` | 4 |
| `tests/local/ai_updates_test.php` | 44 |
| `tests/local/condition_writer_test.php` | 53 |
| `tests/local/conditions_test.php` | 49 |
| `tests/privacy/provider_test.php` | 3 |
| **Total** | **225** |

```bash
vendor/bin/phpunit --testsuite report_unlocker
```

**Line coverage** (`moodle-coverage`, PHPUnit + Xdebug) is 77.9% overall and uneven by design:
the classes that read, validate and save restrictions are between 85% and 100%, while the report
form and page are exercised by Behat and the call to the AI provider is verified by hand. See the
full breakdown for the per-file figures.

### Behat — Acceptance Tests

| Feature file | Scenarios |
|--------------|----------:|
| `access.feature` | 3 |
| `display.feature` | 5 |
| `edit.feature` | 4 |
| `filters.feature` | 8 |
| `remove_all.feature` | 7 |
| **Total** | **27** |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@report_unlocker --profile=chrome
```

[Full test-by-test breakdown and coverage table →]({{ '/testing.html' | relative_url }})
