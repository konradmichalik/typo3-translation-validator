<div align="center">

![Extension icon](Resources/Public/Icons/Extension.png)

# TYPO3 extension `typo3_translation_validator`

[![Packagist Version](https://img.shields.io/packagist/v/konradmichalik/typo3-translation-validator?label=version&logo=packagist)](https://packagist.org/packages/konradmichalik/typo3-translation-validator)
[![CGL](https://img.shields.io/github/actions/workflow/status/konradmichalik/typo3-translation-validator/cgl.yml?label=cgl&logo=github)](https://github.com/konradmichalik/typo3-translation-validator/actions/workflows/cgl.yml)
[![Tests](https://img.shields.io/github/actions/workflow/status/konradmichalik/typo3-translation-validator/tests.yml?label=tests&logo=github)](https://github.com/konradmichalik/typo3-translation-validator/actions/workflows/tests.yml)
[![License](https://poser.pugx.org/konradmichalik/typo3-translation-validator/license)](LICENSE.md)

</div>

Validates TYPO3 XLIFF translation files and detects orphan or missing
translation keys — with TYPO3-native CLI ergonomics, CI-gate support, and
file/line-level diagnostics for `<f:translate>`, TCA, and PHP code.

> [!NOTE]
> Built on top of [`move-elevator/composer-translation-validator`](https://move-elevator.github.io/composer-translation-validator/) — extends it with TYPO3 extension-key resolution, Fluid/TCA/PHP scanners for orphan detection, and out-of-the-box CI integration.

## ✨ Features

### `translations:validate` — translation file validation

![command-validate.png](Documentation/Images/command-validate.png)

Wraps [11 upstream validators](https://move-elevator.github.io/composer-translation-validator/reference/validators.html) with TYPO3-native ergonomics:

| Validator | Detects |
|-----------|---------|
| [Mismatch](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#mismatchvalidator) | Missing / extra keys between source and target |
| [DuplicateKeys](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#duplicatekeysvalidator) | Duplicate `trans-unit` ids within a file |
| [DuplicateValues](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#duplicatevaluesvalidator) | Identical translation text under different keys |
| [EmptyValues](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#emptyvaluesvalidator) | Missing or whitespace-only translations |
| [Encoding](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#encodingvalidator) | Non-UTF-8 / BOM issues |
| [HtmlTag](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#htmltagvalidator) | Dropped or broken inline HTML |
| [KeyCount](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keycountvalidator) | Excessive key count per file |
| [KeyDepth](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keydepthvalidator) | Excessive nesting depth |
| [KeyNamingConvention](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keynamingconventionvalidator) | Mixed `lowerCamelCase` / `snake_case` / dotted styles |
| [PlaceholderConsistency](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#placeholderconsistencyvalidator) | Placeholder mismatch and renamed tokens |
| [XliffSchema](https://move-elevator.github.io/composer-translation-validator/reference/validators.html#xliffschemavalidator) | XLIFF DTD / schema violations |

- Pass one or more **extension keys** instead of absolute paths
- `--vendor=…` discovers every extension owned by the listed vendors
- Output as `cli`, `json`, or `github` (GitHub Actions annotations)
- CI gates: `--strict` / `--fail-on=warning|error` ([upstream](https://move-elevator.github.io/composer-translation-validator/configuration/schema.html#strict))
- Per-extension YAML [configuration](Documentation/Configuration/Index.rst) at `Configuration/TranslationValidator.yaml`

### `translations:orphans` — orphan + missing-reference detection

![command-orphan.png](Documentation/Images/command-orphan.png)

Bidirectional scan: compares XLIFF source keys against references collected by
four scanners.

| Direction | What it reports |
|-----------|-----------------|
| **Orphans** | Keys defined in XLIFF but never referenced anywhere |
| **Missing references** | Code references to undefined keys — with **file and line** |

- **Fluid** — `<f:translate>` (key, inline, implicit mode, `extensionName`, **TYPO3 v14 `domain` syntax**, nested inline with `\'`-escapes)
- **TCA** — `Configuration/TCA/**/*.php` via [`nikic/php-parser`](https://github.com/nikic/PHP-Parser) AST, resolves classic `$ll = 'LLL:…:'; $ll . 'key'` patterns
- **PHP** — `LocalizationUtility::translate`, `->sL`, plus configurable custom translation helpers ([`translationHelperMethods`](Documentation/Configuration/Index.rst))
- **Configuration** — `Configuration/**/*.{php,yaml,yml}` + `ext_localconf.php` / `ext_tables.php` for `Services.yaml`, Dashboard presets, Backend modules
- CI gates via unified `--fail-on=orphan,missing,any`
- `-v` adds per-extension and total timing stats
- Two suppression axes in `Configuration/TranslationValidator.yaml`:
  [`suppressions`](Documentation/Configuration/Index.rst) (key globs) and
  [`ignorePaths`](Documentation/Configuration/Index.rst) (source-path globs)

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
```

> [!TIP]
> `--include-missing` catches translation-key typos (`titel` instead of `title`)
> in Fluid / TCA / PHP code before they reach production.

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
