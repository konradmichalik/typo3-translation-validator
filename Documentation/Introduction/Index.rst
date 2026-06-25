..  include:: /Includes.rst.txt

..  _introduction:

============
Introduction
============

..  contents::
    :local:
    :depth: 2


What this extension does
========================

Translation Validator ships two CLI commands for the lifecycle of TYPO3 XLIFF
translations:

..  list-table::
    :header-rows: 1
    :widths: 35 65

    * - Command
      - Purpose
    * - :ref:`translations:validate <usage-validate>`
      - Checks XLIFF files for structural problems — missing keys, duplicates,
        empty values, schema violations, HTML drift, placeholder mismatches
        and naming conventions. See :ref:`Validators <reference-validators>`
        for the complete list.
    * - :ref:`translations:orphans <usage-orphans>`
      - Detects keys that are defined but never referenced (and references
        that point at undefined keys), by scanning Fluid templates, TCA
        configuration, PHP source code, the remaining ``Configuration/`` files,
        TypoScript / TSconfig, FlexForms and ``Resources/Public/`` JavaScript /
        JSON.

Both commands operate on **extension keys** (``my_extension``) instead of
absolute paths, integrate with TYPO3's own console at ``vendor/bin/typo3``
and ship CI-friendly output formats — CLI tables, JSON or GitHub Actions
annotations.


Why a TYPO3-specific extension?
===============================

The underlying validators come from
`move-elevator/composer-translation-validator
<https://move-elevator.github.io/composer-translation-validator/>`__, a generic
PHP library that operates on any XLIFF / JSON / YAML / PHP translation file.
This extension adds the pieces a TYPO3 project typically needs on top:

- **Extension-key resolution** — no more
  ``--path=vendor/…/Resources/Private/Language``
- **Multi-extension orchestration** — validate or scan many extensions at
  once via positional arguments or ``--vendor=…``
- **TYPO3-aware scanners** for orphan detection — covering Fluid, TCA, PHP,
  ``Configuration/``, TypoScript / TSconfig, FlexForms and
  ``Resources/Public/`` JavaScript / JSON (see :ref:`Scanners
  <reference-scanners>` for what each one detects)
- **Baseline / ratchet mode** (``--generate-baseline`` / ``--baseline``) to
  adopt CI gating on extensions with an existing backlog
- **Per-extension YAML configuration** at
  ``Configuration/TranslationValidator.yaml``


Orphan vs. missing references
=============================

``translations:orphans`` runs a bidirectional check:

..  list-table::
    :header-rows: 1
    :widths: 30 70

    * - Finding
      - Meaning
    * - **Orphan**
      - A key is defined in an XLIFF source file but never referenced
        anywhere in the extension's code (any of the
        :ref:`bundled scanners <reference-scanners>`). The key is a
        candidate for deletion — or for being added to ``suppressions:`` if
        it is referenced dynamically (e.g. concatenated at runtime).
    * - **Missing reference**
      - A reference exists in the extension's code but the key cannot be
        resolved against any XLIFF source file of the same extension. Usually
        a typo (``titel`` instead of ``title``) or a key that was renamed but
        not propagated to all call sites.

Enable the missing-reference check with ``--include-missing`` — it reports
each finding with the **file and line number** of the offending reference.


Next steps
==========

- :ref:`Install the extension <installation>`
- :ref:`Run translations:validate <usage-validate>`
- :ref:`Run translations:orphans <usage-orphans>`
- :ref:`Configure validators per extension <configuration>`
