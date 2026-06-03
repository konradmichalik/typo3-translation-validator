# Local Development

Setup, tests, code quality, and CLI exercises against the bundled fixture
extension.

## Requirements

- [DDEV](https://ddev.readthedocs.io/) (multi-version setup for TYPO3 v13 + v14)
- Composer 2 on the host (PHP is provided by DDEV)

## Setup

```bash
ddev start
ddev composer install                          # root dependencies
ddev composer cgl install                      # php-cs-fixer, phpstan, rector
ddev 13 install                                # TYPO3 v13 sandbox in .Build/13
ddev 14 install                                # TYPO3 v14 sandbox in .Build/14
```

`ddev 13 install` / `ddev 14 install` provision a full TYPO3 instance, symlink
this extension and the fixture extension under
`Tests/Acceptance/Fixtures/packages/`, and `composer require` it so the CLI
commands have a real target.

## Tests

```bash
ddev composer test                             # unit + functional
ddev composer test:unit                        # PHPUnit unit suite
ddev composer test:functional                  # PHPUnit functional suite (SQLite default)
ddev composer test:coverage                    # both suites with coverage (pcov)
ddev exec vendor/bin/phpunit Tests/Unit/Service/ConfigBridgeTest.php
ddev exec vendor/bin/phpunit --filter testBuildsConfigWithDefaultsFromInput
ddev exec vendor/bin/phpunit --testdox         # readable test names
ddev exec vendor/bin/phpunit --order-by=defects --stop-on-defect
```

Functional tests bootstrap a real TYPO3 instance via
`typo3/testing-framework` and exercise both CLI commands end-to-end against
the bundled fixture extension at
`Tests/Acceptance/Fixtures/packages/translation_test`. They default to an
in-memory SQLite database for speed; CI overrides this with MySQL via env
vars (`typo3DatabaseHost`, `typo3DatabaseName`, …).

Coverage uses **pcov** (preconfigured via `.ddev/config.yaml` and
`.ddev/php/pcov.ini`). If pcov is missing after cloning, run
`ddev poweroff && ddev start` to rebuild the webimage. Reports land under
`.Build/coverage/` (HTML at `.Build/coverage/html/index.html`).

## Code Quality

```bash
ddev composer cgl lint                         # composer-normalize + editorconfig + php-cs-fixer dry-run
ddev composer cgl fix                          # auto-fix
ddev composer cgl sca                          # PHPStan level 8
ddev composer cgl migration                    # Rector
```

## Exercising `translations:validate`

The fixture extension `translation_test` ships intentionally broken translation
files — one validator per file so you can isolate failure modes with
`--only` / `--skip`.

| File | Validator demonstrated |
|------|------------------------|
| `locallang.xlf` + `de.locallang.xlf` | Clean baseline — no findings |
| `locallang_mismatch.xlf` + `de.…` | `MismatchValidator` |
| `locallang_empty.xlf` + `de.…` | `EmptyValuesValidator` |
| `locallang_duplicates.xlf` | `DuplicateKeysValidator` |
| `locallang_html.xlf` + `de.…` | `HtmlTagValidator` |
| `locallang_placeholders.xlf` + `de.…` | `PlaceholderConsistencyValidator` |
| `locallang_naming.xlf` | `KeyNamingConventionValidator` |

```bash
# Single extension
ddev 14 vendor/bin/typo3 translations:validate translation_test
ddev 13 vendor/bin/typo3 translations:validate translation_test

# Output formats
ddev 14 vendor/bin/typo3 translations:validate translation_test --format=json
ddev 14 vendor/bin/typo3 translations:validate translation_test --format=github

# Strict mode (fail on warnings)
ddev 14 vendor/bin/typo3 translations:validate translation_test --fail-on=warning

# Filter validators (FQCN — note doubled backslashes, see Troubleshooting)
ddev 14 vendor/bin/typo3 translations:validate translation_test \
    --only='MoveElevator\\ComposerTranslationValidator\\Validator\\MismatchValidator'

# Multi-extension
ddev 14 vendor/bin/typo3 translations:validate translation_test sitepackage
ddev 14 vendor/bin/typo3 translations:validate --vendor=test
```

## Exercising `translations:orphans`

The fixture seeds orphan-detection demo content in
`locallang_orphans.xlf` (referenced via `Templates/Demo.html`,
`TCA/Overrides/tx_translation_test_demo.php`, `Service/DemoService.php`) plus
deliberately broken references in `Templates/Missing.html`,
`TCA/Overrides/tx_translation_test_missing.php`, and `Service/MissingService.php`
to exercise the missing-reference path.

```bash
ddev 14 vendor/bin/typo3 translations:orphans translation_test
ddev 14 vendor/bin/typo3 translations:orphans translation_test --include-missing
ddev 14 vendor/bin/typo3 translations:orphans translation_test --fail-on=orphan
ddev 14 vendor/bin/typo3 translations:orphans translation_test --fail-on=any
ddev 14 vendor/bin/typo3 translations:orphans --vendor=test
ddev 14 vendor/bin/typo3 translations:orphans translation_test -v          # per-extension + total timing
ddev 14 vendor/bin/typo3 translations:orphans translation_test --format=json
```

### Per-extension configuration

`Tests/Acceptance/Fixtures/packages/translation_test/Configuration/TranslationValidator.yaml`
is loaded automatically by `ConfigBridge`. Tweak validator settings or
suppressions there — e.g. enforce TYPO3's recommended **lowerCamelCase**:

```yaml
validate:
  validators:
    KeyNamingConventionValidator:
      convention: camelCase
orphans:
  suppressions:
    - 'form.error.*'
```

The [TYPO3 XLIFF format reference](https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Localization/XliffFormat.html)
allows `snake_case` for keys mirroring DB identifiers (`fe_users.first_name`).

## Testing against external extensions

Use `ddev check-ext` to install a Packagist-hosted extension into the v14
(or v13) sandbox and run both validators against it in one shot:

```bash
# Install georgringer/news in the v14 sandbox and validate it
ddev check-ext georgringer/news

# Forward extra flags to BOTH translations:validate and translations:orphans
ddev check-ext georgringer/news --fail-on=warning

# Use the v13 sandbox instead
ddev check-ext --v=13 some/extension
```

The extension key is derived from `extra.typo3/cms.extension-key` in the
installed package's `composer.json`. Re-runs against the same package are
cheap — `composer require` is idempotent. To clean up, run
`ddev <version> composer remove <vendor/package>`.

## DDEV Cheat Sheet

| Command | Purpose |
|---------|---------|
| `ddev start` / `ddev stop` | Start / stop the environment |
| `ddev composer install` | Install root dependencies |
| `ddev 13 install` / `ddev 14 install` | Bootstrap a TYPO3 sandbox |
| `ddev 14 vendor/bin/typo3 <cmd>` | Run a TYPO3 CLI command against the v14 sandbox |
| `ddev 14 vendor/bin/typo3 cache:flush` | Flush DI cache after constructor changes |
| `ddev check-ext <vendor/package>` | Install + validate an external extension in the sandbox |
| `ddev ssh` | Open a container shell (avoids backslash escaping) |

## Troubleshooting

### `composer-translation-validator` plugin blocked during install

The DDEV multi-version addon writes a fresh `composer.json` under
`.Build/$VERSION/` with a minimal `allow-plugins` list. The `.install-13` /
`.install-14` scripts add `move-elevator/composer-translation-validator: true`
before the first `composer require`. If you change those scripts, keep that
step.

### Backslashes in `--only` / `--skip` are eaten

DDEV strips one level of backslashes from arguments. Always double them in
single quotes:

```bash
ddev 14 vendor/bin/typo3 translations:validate translation_test \
    --only='MoveElevator\\ComposerTranslationValidator\\Validator\\MismatchValidator'
```

If the echo line shows the FQCN without backslashes, the escaping was
insufficient. Workaround without escaping: `ddev ssh`, `cd .Build/14`, then use
single backslashes.

### `Too few arguments to function …` after constructor changes

TYPO3 caches the DI container. After editing a service constructor or
`Services.yaml`, flush:

```bash
ddev 14 vendor/bin/typo3 cache:flush
# or re-provision:
ddev 14 install
```

### Fixture extension not picked up automatically

The fixture lives under vendor `test`. Either pass the extension key
explicitly (`translations:orphans translation_test`) or scan the vendor
(`translations:orphans --vendor=test`).
