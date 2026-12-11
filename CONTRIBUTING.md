# Contributing

Thank you for considering contributing to this project! Every contribution is welcome and helps improve the quality of the project. To ensure a smooth process and maintain high code quality, please follow the steps below.

## Requirements

- [DDEV](https://ddev.readthedocs.io/en/stable/)

## Preparation

```bash
# Clone repository
git clone https://github.com/konradmichalik/typo3-translation-validator.git
cd typo3-translation-validator

# Start the project with DDEV
ddev start

# Install dependencies
ddev composer install
```

## Run linters

```bash
# All linters
ddev composer cgl lint

# Specific linters
ddev composer cgl lint:composer
ddev composer cgl lint:editorconfig
ddev composer cgl lint:language
ddev composer cgl lint:php

# Fix all CGL issues
ddev composer cgl fix

# Fix specific CGL issues
ddev composer cgl fix:composer
ddev composer cgl fix:editorconfig
ddev composer cgl fix:php
```

## Run static code analysis

```bash
# All static code analyzers
ddev composer cgl sca

# Specific static code analyzers
ddev composer cgl sca:php

# Composer dependency analysis
ddev composer cgl analyze
```

## Run migrations

```bash
# Rector, dry run first
ddev composer cgl migration:rector -- --dry-run
ddev composer cgl migration
```

## Run tests

```bash
# Unit tests
ddev composer test:unit

# Functional tests
ddev composer test:functional

# Full suite with code coverage (pcov)
ddev composer test:coverage

# Single file or test
ddev exec vendor/bin/phpunit Tests/Unit/Service/ConfigBridgeTest.php
ddev exec vendor/bin/phpunit --filter testBuildsConfigWithDefaultsFromInput
```

Functional tests boot a real TYPO3 instance through `typo3/testing-framework` and run both CLI commands end-to-end against the fixture extension in `Tests/Acceptance/Fixtures/packages/translation_test`.

Coverage uses pcov, which `.ddev/config.yaml` installs through `webimage_extra_packages` (`php<version>-pcov`, matching `php_version`). Without pcov, enable Xdebug and run `ddev exec "XDEBUG_MODE=coverage composer test:coverage"`, because `ddev composer` always runs with `XDEBUG_MODE=off`.

Coverage is measured on `Classes/` only.

## TYPO3 Setup

For testing the extension, you need to set up the TYPO3 instances.

```bash
# Install all TYPO3 versions, which are supported by the extension
ddev install all

# Or install specific TYPO3 versions
ddev install 13
ddev install 14

# Open the overview page
ddev launch

# Run TYPO3 specific commands
ddev 14 typo3 cache:flush
ddev all typo3 database:updateschema
```

## Exercise `translations:validate`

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
| `locallang_naming.xlf` | `KeyNamingConventionValidator` (opt-in, enable with `--only`) |

```bash
# Single extension
ddev 14 typo3 translations:validate translation_test
ddev 13 typo3 translations:validate translation_test

# Output formats
ddev 14 typo3 translations:validate translation_test --format=json
ddev 14 typo3 translations:validate translation_test --format=github

# Strict mode (fail on warnings)
ddev 14 typo3 translations:validate translation_test --fail-on=warning

# Filter validators (FQCN — note doubled backslashes, see Troubleshooting)
ddev 14 typo3 translations:validate translation_test \
    --only='MoveElevator\\ComposerTranslationValidator\\Validator\\MismatchValidator'

# Multi-extension
ddev 14 typo3 translations:validate translation_test sitepackage
ddev 14 typo3 translations:validate --vendor=test
```

## Exercise `translations:orphans`

The fixture seeds orphan-detection demo content in
`locallang_orphans.xlf` (referenced via `Templates/Demo.html`,
`TCA/Overrides/tx_translation_test_demo.php`, `Service/DemoService.php`) plus
deliberately broken references in `Templates/Missing.html`,
`TCA/Overrides/tx_translation_test_missing.php`, and `Service/MissingService.php`
to exercise the missing-reference path.

```bash
ddev 14 typo3 translations:orphans translation_test
ddev 14 typo3 translations:orphans translation_test --include-missing
ddev 14 typo3 translations:orphans translation_test --fail-on=orphan
ddev 14 typo3 translations:orphans translation_test --fail-on=any
ddev 14 typo3 translations:orphans --vendor=test
ddev 14 typo3 translations:orphans translation_test -v          # per-extension + total timing
ddev 14 typo3 translations:orphans translation_test --format=json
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

## Test against external extensions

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

## Troubleshooting

### Backslashes in `--only` / `--skip` are eaten

DDEV strips one level of backslashes from arguments. Always double them in
single quotes:

```bash
ddev 14 typo3 translations:validate translation_test \
    --only='MoveElevator\\ComposerTranslationValidator\\Validator\\MismatchValidator'
```

If the echo line shows the FQCN without backslashes, the escaping was
insufficient. Workaround without escaping: `ddev ssh`, `cd .Build/14`, then use
single backslashes.

### `Too few arguments to function …` after constructor changes

TYPO3 caches the DI container. After editing a service constructor or
`Services.yaml`, flush:

```bash
ddev 14 typo3 cache:flush
# or re-provision:
ddev install 14
```

### Fixture extension not picked up automatically

The fixture lives under vendor `test`. Either pass the extension key
explicitly (`translations:orphans translation_test`) or scan the vendor
(`translations:orphans --vendor=test`).

## Submit a pull request

After completing your work, **open a pull request** and provide a description of your changes. Ideally, your PR should reference an issue that explains the problem you are addressing.

All mentioned code quality tools will run automatically on every pull request. For more details, see the relevant [workflows][1].

[1]: .github/workflows
