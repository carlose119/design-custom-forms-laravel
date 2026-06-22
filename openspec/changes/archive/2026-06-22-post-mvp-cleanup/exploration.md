## Exploration: post-mvp-cleanup

### Current State

This is a **cleanup change** for `design-custom-forms-laravel`, a Laravel 12 + Filament + Livewire SaaS where the MVP (Fases 0-5) is already shipped and archived in `openspec/changes/archive/`. Two pre-existing problems block a clean trunk:

1. **Flaky test** in `tests/Unit/Models/ResponseTest.php:76` — the assertion `$values->pluck('value')->all()->toBe(['first', 'second'])` fails intermittently.
2. **Pint style debt** — `vendor/bin/pint --test app/ tests/ config/` reports **18 style issues across 18 files** (the estimate was 19/17; actual is 18/18). All issues are style-only rules from PHP-CS-Fixer; none alter behavior.

`strict_tdd: true` in `openspec/config.yaml` means every applied fix needs a red→green test path. The Pint pass is exempt from that rule because Pint IS the verification step (formatters are authoritative by definition). The flaky-test fix DOES need to follow TDD: a failing test today, then the seeding change makes it pass.

### Affected Areas

**Issue 1 — Flaky `ResponseTest.php:76`**
- `tests/Unit/Models/ResponseTest.php` — the test at lines 51-77 ("has many response values ordered by creation") uses `$field = FormField::factory()->for($form)->create();` at line 53 without pinning `type`, then creates two `ResponseValue` rows with raw string values `'first'` and `'second'`. The assertion at line 76 reads back through the `value` accessor.
- `app/Models/ResponseValue.php` — `getValueAttribute()` at lines 65-79 branch on `$this->formField?->type === FormFieldType::Checkbox` and run `json_decode($value, true)` on the raw column. With 1/8 probability the randomized type is `Checkbox`; for that seed, `json_decode('first', true)` returns `null`, the collection yields `[null, null]`, and `toBe(['first', 'second'])` fails.
- `database/factories/FormFieldFactory.php` — line 28 sets `'type' => fake()->randomElement(FormFieldType::cases())`. Randomization is the trigger.
- `app/Enums/FormFieldType.php` — eight cases; `Checkbox` is one of them.
- `tests/Unit/Models/ResponseValueTest.php` — does NOT have this bug because the existing checkbox-specific tests pin `type` explicitly (lines 32, 53, 74, 119), and the relationship-only test at line 92 (line that would hit the same path: `allows a null value to persist`) doesn't pluck on a non-null value.

**Issue 2 — Pint style debt (18 files)**
- `app/Enums/FormFieldType.php` — `types_spaces`
- `app/Exports/ResponseExport.php` — `fully_qualified_strict_types, braces_position, single_line_empty_body, ordered_imports, ...`
- `app/Filament/Pages/Dashboard.php` — `ordered_imports`
- `app/Models/FormField.php` — `fully_qualified_strict_types, ordered_imports`
- `app/Models/Response.php` — `fully_qualified_strict_types, ordered_imports`
- `app/Models/ResponseValue.php` — `fully_qualified_strict_types, types_spaces, ordered_imports`
- `app/Models/User.php` — `ordered_imports`
- `config/excel.php` — `binary_operator_spaces`
- `tests/Feature/Filament/ExportActionTest.php` — `braces_position, no_unused_imports`
- `tests/Feature/Filament/FieldBuilderRepeaterTest.php` — `concat_space`
- `tests/Feature/Filament/FormResourceTest.php` — `concat_space`
- `tests/Feature/Filament/RealtimePollTest.php` — `fully_qualified_strict_types, ordered_imports`
- `tests/Feature/Livewire/PublicFormTest.php` — `fully_qualified_strict_types, ordered_imports`
- `tests/Pest.php` — `fully_qualified_strict_types, single_line_after_imports`
- `tests/Unit/Models/FormFieldTest.php` — `new_with_parentheses`
- `tests/Unit/Models/FormTest.php` — `new_with_parentheses, no_unused_imports`
- `tests/Unit/Models/ResponseTest.php` — `new_with_parentheses`
- `tests/Unit/Models/ResponseValueTest.php` — `new_with_parentheses`

All triggered fixers (`types_spaces`, `fully_qualified_strict_types`, `braces_position`, `single_line_empty_body`, `ordered_imports`, `binary_operator_spaces`, `no_unused_imports`, `concat_space`, `single_line_after_imports`, `new_with_parentheses`) are pure style; none alter program behavior, AST, or runtime semantics. The repo has no `pint.json` — Laravel's default `laravel` preset is active, which is the project convention.

### Approaches

**Issue 1 — Flaky test fix**

| Approach | Pros | Cons | Side effects | Effort |
|----------|------|------|--------------|--------|
| **(A) Seed the test** — `FormField::factory()->for($form)->create(['type' => FormFieldType::Text])` on line 53 | Surgical; matches the pattern already used in `ResponseValueTest.php:32,53,74,119`; preserves the contract that the accessor DOES json-decode checkboxes (which is the intent) | Doesn't prevent the same class of bug in future tests that forget to pin type | None — only touches one line in one test | Low |
| **(B) Defensive accessor** — when `json_decode` returns `null` and the value is a non-empty string, return the raw string | More robust to malformed data; would also fix this test "by accident" | Silently masks a real production bug (someone stored a string in a checkbox column); the test would still appear to "pass for the wrong reason" if a future developer never pinned the type; changes production behavior for an edge case the spec doesn't sanction | Changes the contract: a checkbox field can now return a non-array; could surprise downstream formatters | Medium |
| **(C) Default factory to Text, randomize only on demand** | Removes the foot-gun for the entire test suite | Largest blast radius; would force every test that needs a non-text type to opt in explicitly, which is the inverse of the existing test ergonomics; ripple risk of test changes in every spec | Affects every consumer of `FormField::factory()` | High |

**Recommendation: (A) seed the test.** It is the minimum, targeted change. The test's intent is the `has many values ordered by creation` relationship, not checkbox serialization. Pinning `type => Text` is the same defensive pattern already established in `ResponseValueTest.php`. Approach (B) is a real product decision (it changes a corner-case of the production contract) and should be a separate change with its own spec if anyone wants it. Approach (C) is over-scoped cleanup.

**Issue 2 — Pint application**

| Approach | Pros | Cons | Risk | Effort |
|----------|------|------|------|--------|
| **(A) Wholesale** — `vendor/bin/pint app/ tests/ config/` | One command, no per-file review overhead; matches the project convention (default `laravel` preset, no overrides); the diff is guaranteed style-only | Larger diff (~18 files, but only style lines) | Low — Pint is an auto-formatter built on PHP-CS-Fixer; the entire category of triggered rules is style-only | Low |
| **(B) Scoped per directory** — apply to `app/`, then `tests/`, then `config/` separately | Cleaner individual PR slices if you want a chained delivery | Adds 3x the process overhead for zero behavior benefit; risks merge conflicts if someone touches the same files between slices | Low | Medium |
| **(C) Manual review each violation** | Maximum control; could skip rules that the team dislikes | Defeats the purpose of having a formatter; the `no_unused_imports` and `ordered_imports` items alone touch ~10 files and would take real time; risk of human error | Low (style) / Medium (process) | High |

**Recommendation: (A) wholesale.** Pint is a formatter, not a linter. The triggered ruleset is exclusively style. Reviewing each violation by hand is busywork and would be inconsistent with the way the rest of the codebase was originally formatted. Standard practice: run the formatter, commit the diff, run the test suite to confirm nothing broke (Pint cannot change semantics, but the guard is cheap). One commit covering all 18 files keeps `git blame` clean for a single fixup.

### Recommendation

Two clean tasks, applied in this order:

1. **Flaky test** — change one line in `tests/Unit/Models/ResponseTest.php:53` from `FormField::factory()->for($form)->create()` to `FormField::factory()->for($form)->create(['type' => FormFieldType::Text])`. Add `use App\Enums\FormFieldType;` to the file's imports. Run the test 10+ times to prove the flakiness is gone. This is the only TDD-required step.
2. **Pint pass** — run `vendor/bin/pint app/ tests/ config/` and commit the resulting diff. Run `php artisan test` to confirm green.

Both are post-MVP, non-feature, low-risk changes. The whole change should fit in one small PR (well under the 400-line review budget; the Pint pass touches style lines only, not logic).

### Risks

- **Pint might reformat a file the team is actively editing** — Low probability but worth a `git status` + `git pull` before running. Mitigated by running on a clean tree.
- **The seeded test fix changes the public contract of `FormField::factory()`'s default state** — It does not; it only overrides the type for this one test. The factory still randomizes by default.
- **Pint passes can sometimes fail to apply on Windows due to line-ending quirks** — The repo appears to be using LF line endings; no observed issue. The `--test` mode ran cleanly.
- **The defensive-accessor idea (Approach B) is tempting but wrong here** — It would mask real production bugs where someone stores a non-array in a checkbox column. If a future change needs that defensive behavior, it should be a spec on its own.
- **No `pint.json` exists in the repo** — The project is using the default Laravel preset. If the team wants to lock specific rules (e.g. enforce `array` short syntax everywhere), that is a separate, larger decision; not in scope for this cleanup.

### Ready for Proposal

**Yes.** The proposal can present a single change with two atomic tasks:

- Task 1 (TDD): fix `ResponseTest.php:53` to pin `type` → `Text`; verify with repeated test runs.
- Task 2 (formatter): apply Pint wholesale to `app/ tests/ config/`; verify with `php artisan test`.

No product questions need to go to the user before the proposal. The two interesting product decisions to surface during the proposal-question round are:

- **Q1 (flaky test):** seed the test (recommended) vs. defensive accessor. The orchestrator should ask the user to confirm seeding over the defensive accessor, since "the test pins the type" is the more conservative choice and matches existing patterns in the suite.
- **Q2 (Pint):** wholesale (recommended) vs. per-directory slice. The orchestrator should ask the user to confirm wholesale; chained PRs are overkill for style-only diffs.

Both recommended defaults are sound and reversible; user override is fine either way.
