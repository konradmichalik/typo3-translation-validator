# AGENTS.md

Guidance for coding agents working in this repository.

## Project overview

`konradmichalik/typo3-translation-validator` is a TYPO3 extension (`typo3_translation_validator`) that validates translation files and detects orphan and missing translation keys. It adds two CLI commands, `translations:validate` and `translations:orphans`, and builds on `move-elevator/composer-translation-validator`.

- PHP: `~8.2 || ~8.3 || ~8.4 || ~8.5`
- TYPO3: `^13.4 || ^14.3`
- Namespace: `KonradMichalik\Typo3TranslationValidator\` maps to `Classes/`

## Structure

- `Classes/Command/`: the console commands (`ValidateCommand`, `FindOrphansCommand`)
- `Classes/Scanner/`: reference scanners per source type (PHP, Fluid, TCA, TypoScript, FlexForm, JS, configuration)
- `Classes/Detector/`: orphan and missing reference detection, baseline and suppression matching
- `Classes/Service/`: config loading, extension discovery, baseline storage, report building
- `Classes/Renderer/`: report output (CLI, JSON, GitHub annotations)
- `Classes/Resolver/`, `Classes/Result/`, `Classes/Exception/`, `Classes/Utility/`: supporting code
- `Configuration/`: TYPO3 configuration
- `Tests/Unit/`, `Tests/Functional/`: PHPUnit suites
- `Tests/Acceptance/Fixtures/packages/translation_test`: fixture extension with intentionally broken translation files
- `Tests/CGL/`: separate Composer project holding the code style and static analysis tools
- `Documentation/`: TYPO3 documentation source
- `.ddev/`: multi-version DDEV setup (TYPO3 13 and 14 sandboxes)

## Development commands

Setup with DDEV:

```bash
ddev start
ddev composer install
ddev composer cgl install      # installs the tools from Tests/CGL
ddev 13 install                # TYPO3 v13 sandbox in .Build/13
ddev 14 install                # TYPO3 v14 sandbox in .Build/14
```

Run a command against a sandbox:

```bash
ddev 14 vendor/bin/typo3 translations:validate translation_test
ddev 14 vendor/bin/typo3 translations:orphans translation_test
ddev 14 vendor/bin/typo3 cache:flush   # after changing constructors or Services.yaml
```

Backslashes in arguments such as `--only` need to be doubled inside DDEV.

## Testing

```bash
composer test                  # unit + functional
composer test:unit
composer test:functional
composer test:coverage         # both suites with coverage (pcov via DDEV)
vendor/bin/phpunit --filter <name>
```

- Configs: `phpunit.xml` (unit), `phpunit-functional.xml` (functional)
- Functional tests boot a real TYPO3 via `typo3/testing-framework`. They default to SQLite locally, CI uses MySQL through the `typo3Database*` environment variables.
- CI (`.github/workflows/tests.yml`, reusable workflow) runs PHP 8.2 to 8.5 against TYPO3 13.4 and 14.3.

## Code style and static analysis

Tools live in `Tests/CGL/` and run through `composer cgl`:

```bash
composer cgl lint              # composer-normalize, editorconfig, php-cs-fixer (dry run)
composer cgl fix               # auto-fix
composer cgl sca               # PHPStan level 8
composer cgl migration         # Rector
composer cgl analyze           # composer-dependency-analyser
```

- Follow `.editorconfig`
- `composer.json` must stay normalized (`composer cgl fix:composer`)
- CI runs the CGL workflow (`.github/workflows/cgl.yml`) on every push

## Git workflow

- Commit format: `<type>: <description>` with type one of `feat`, `fix`, `refactor`, `docs`, `test`, `chore`, `perf`, `ci`
- Do not add co-author trailers
- Run lint, static analysis and tests before opening a pull request
