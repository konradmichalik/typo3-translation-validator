<div align="center">

![Extension icon](Resources/Public/Icons/Extension.png)

# TYPO3 extension `typo3_translation_validator`

[![Latest Stable Version](https://typo3-badges.dev/badge/typo3_translation_validator/version/shields.svg)](https://extensions.typo3.org/extension/typo3_translation_validator)
[![Supported TYPO3 versions](https://typo3-badges.dev/badge/typo3_translation_validator/typo3/shields.svg)](https://extensions.typo3.org/extension/typo3_translation_validator)
[![Supported PHP Versions](https://img.shields.io/packagist/dependency-v/konradmichalik/typo3-translation-validator/php?logo=php)](https://packagist.org/packages/konradmichalik/typo3-translation-validator)
![Stability](https://typo3-badges.dev/badge/typo3_translation_validator/stability/shields.svg)
[![Coverage](https://img.shields.io/coverallsCoverage/github/konradmichalik/typo3-translation-validator?logo=coveralls)](https://coveralls.io/github/konradmichalik/typo3-translation-validator)
[![CGL](https://img.shields.io/github/actions/workflow/status/konradmichalik/typo3-translation-validator/cgl.yml?label=cgl&logo=github)](https://github.com/konradmichalik/typo3-translation-validator/actions/workflows/cgl.yml)
[![Tests](https://img.shields.io/github/actions/workflow/status/konradmichalik/typo3-translation-validator/tests.yml?label=tests&logo=github)](https://github.com/konradmichalik/typo3-translation-validator/actions/workflows/tests.yml)
[![License](https://poser.pugx.org/konradmichalik/typo3-translation-validator/license)](LICENSE.md)

</div>

Validates TYPO3 XLIFF translation files and detects orphan or missing
translation keys — with TYPO3-native CLI ergonomics, CI-gate support, and
file/line-level diagnostics for `<f:translate>`, TCA, and PHP code.

> [!WARNING]
> This package is in early development stage and may change significantly in the future. I am working steadily to release a stable version as soon as possible.

## ✨ Features

### `translations:validate` — translation file validation

![command-validate.png](Documentation/Images/command-validate.png)

Keeps the XLIFF translation files of one or more TYPO3 extensions structurally
healthy — catching missing keys, duplicates, broken HTML, placeholder drift and
schema violations before they ship to production or reach a translator.

Powered by [`move-elevator/composer-translation-validator`](https://move-elevator.github.io/composer-translation-validator/) — this extension wires its [11 upstream validators](https://move-elevator.github.io/composer-translation-validator/reference/validators.html) into TYPO3-native ergonomics:

| Validator | Detects |
|-----------|---------|
| [Mismatch](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#mismatchvalidator) | Missing / extra keys between source and target |
| [DuplicateKeys](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#duplicatekeysvalidator) | Duplicate `trans-unit` ids within a file |
| [DuplicateValues](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#duplicatevaluesvalidator) | Identical translation text under different keys *(off by default — opt in via `--only=…DuplicateValuesValidator`)* |
| [EmptyValues](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#emptyvaluesvalidator) | Missing or whitespace-only translations |
| [Encoding](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#encodingvalidator) | Non-UTF-8 / BOM issues |
| [HtmlTag](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#htmltagvalidator) | Dropped or broken inline HTML |
| [KeyCount](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keycountvalidator) | Excessive key count per file |
| [KeyDepth](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keydepthvalidator) | Excessive nesting depth |
| [KeyNamingConvention](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keynamingconventionvalidator) | Mixed `lowerCamelCase` / `snake_case` / dotted styles |
| [PlaceholderConsistency](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#placeholderconsistencyvalidator) | Placeholder mismatch and renamed tokens |
| [XliffSchema](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#xliffschemavalidator) | XLIFF DTD / schema violations |

- Accepts **extension keys** or `--vendor=…` for batch validation across whole vendors
- CI-ready output (`cli` / `json` / `github`) with `--fail-on=warning|error` gates
- Per-extension YAML [configuration](Documentation/Configuration/Index.rst) with selective `only` / `skip` and per-validator settings
- See [`Documentation/Reference/Validators.rst`](Documentation/Reference/Validators.rst) for the full validator reference

### `translations:orphans` — orphan + missing-reference detection

![command-orphan.png](Documentation/Images/command-orphan.png)

Keeps the translation catalog in sync with the actual code — surfaces XLIFF
keys that are no longer referenced anywhere, and references that point at keys
which don't exist, before they cause silent fallback labels in production.

| Direction | What it reports |
|-----------|-----------------|
| **Orphans** | Keys defined in XLIFF but never referenced anywhere |
| **Missing references** | Code references to undefined keys — with **file and line** |

- Seven scanners cover **Fluid** (`<f:translate>`), **TCA**, **PHP** (`LocalizationUtility::translate`, `->sL` + configurable helpers), **`Configuration/`** files, **TypoScript/TSconfig**, **FlexForms** and **JS/JSON** (`LLL:` literals + `TYPO3.lang[...]`)
- CI gates via unified `--fail-on=orphan,missing,any`
- **Baseline / ratchet** (`--generate-baseline` + `--baseline`) to adopt CI gating on legacy extensions — fails only on findings introduced after the snapshot
- Per-extension YAML [configuration](Documentation/Configuration/Index.rst) with `orphans.suppressions` (key globs) and `orphans.ignorePaths` (source-path globs)
- See [`Documentation/Reference/Scanners.rst`](Documentation/Reference/Scanners.rst) for the full scanner matrix

> [!IMPORTANT]
> Static scanners can produce **false positives** for keys referenced via
> dynamic strings, TypoScript, database values, or generated code. Use
> `orphans.suppressions` / `orphans.ignorePaths` in `Configuration/TranslationValidator.yaml`
> to silence known cases.

## 🔥 Installation

### Requirements

| TYPO3       | PHP        |
|-------------|------------|
| 13.4 / 14.3 | 8.2 – 8.5  |

### Composer

```bash
composer require --dev konradmichalik/typo3-translation-validator
```

## 🚀 Quickstart

```bash
# Validate one or more extensions
vendor/bin/typo3 translations:validate my_extension
vendor/bin/typo3 translations:validate ext_a ext_b ext_c

# Validate every extension of a given vendor (or vendors)
vendor/bin/typo3 translations:validate --vendor=konradmichalik
vendor/bin/typo3 translations:validate --vendor=acme,konradmichalik

# Strict CI mode with GitHub Actions annotations
vendor/bin/typo3 translations:validate my_extension --fail-on=warning --format=github

# Detect orphan (unused) translation keys
vendor/bin/typo3 translations:orphans my_extension

# Bidirectional: also report references to undefined keys (with file/line)
vendor/bin/typo3 translations:orphans my_extension --include-missing

# CI gate: fail when any finding appears
vendor/bin/typo3 translations:orphans my_extension --fail-on=any

# Adopt CI gating on a legacy extension: freeze the backlog, then fail only on new findings
vendor/bin/typo3 translations:orphans my_extension --generate-baseline
vendor/bin/typo3 translations:orphans my_extension --baseline --fail-on=any
```

## 📙 Documentation

| Topic | Location |
|-------|----------|
| Introduction & concepts            | [`Documentation/Introduction/Index.rst`](Documentation/Introduction/Index.rst) |
| `translations:validate` reference  | [`Documentation/Usage/Validate.rst`](Documentation/Usage/Validate.rst) |
| `translations:orphans` reference   | [`Documentation/Usage/Orphans.rst`](Documentation/Usage/Orphans.rst) |
| Per-extension configuration        | [`Documentation/Configuration/Index.rst`](Documentation/Configuration/Index.rst) |
| Validators (this extension)        | [`Documentation/Reference/Validators.rst`](Documentation/Reference/Validators.rst) · [upstream](https://move-elevator.github.io/composer-translation-validator/reference/validators.html) |
| Scanners                           | [`Documentation/Reference/Scanners.rst`](Documentation/Reference/Scanners.rst) |
| Upstream getting started           | [composer-translation-validator docs](https://move-elevator.github.io/composer-translation-validator/getting-started/) |
| Upstream configuration schema      | [upstream](https://move-elevator.github.io/composer-translation-validator/configuration/) |
| Local development                  | [`DEVELOPMENT.md`](DEVELOPMENT.md) |

> [!NOTE]
> Will be published on [docs.typo3.org](https://docs.typo3.org/) after the
> first stable release.

## 🧑‍💻 Contributing

See [`CONTRIBUTING.md`](CONTRIBUTING.md).

## ⭐ License

[GNU General Public License 2.0 (or later)](LICENSE.md).
