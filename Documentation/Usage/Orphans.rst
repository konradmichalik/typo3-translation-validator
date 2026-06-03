..  include:: /Includes.rst.txt

..  _usage-orphans:

================
Orphan detection
================

:Command:
    ``translations:orphans``

Detects orphan (unused) translation keys in one or more TYPO3 extensions by
comparing the keys defined in source-language XLIFF files against references
collected from the extension's Fluid templates, TCA configuration, PHP source
and the remaining ``Configuration/`` files.

A key is reported as orphan when it appears in an XLIFF source file but never
shows up in any registered scanner's output.

The XLIFF source-file discovery follows the conventions documented in the
`TYPO3 XLIFF format reference
<https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Localization/XliffFormat.html>`__
— ``locallang.xlf`` and the ``locallang_*.xlf`` variants are treated as source
files; filenames prefixed with a BCP-47 language tag (``de.locallang.xlf``,
``de-CH.locallang.xlf``, ``pt-br.locallang.xlf``, ``zh-Hant.locallang.xlf``,
etc.) are treated as translation variants and skipped, because they inherit
the source key set.

..  figure:: /Images/command-orphan.png
    :alt: Example output of translations:orphans
    :align: center

    Example output of ``translations:orphans`` with ``--include-missing``.

..  seealso::

    *   :ref:`Missing references <reference-missing-references>` — the
        ``--include-missing`` companion check
    *   :ref:`Scanners <reference-scanners>` — what each scanner sees as a
        reference
    *   :ref:`Limitations <reference-limitations>` — known gaps and how to
        suppress false positives

..  contents::
    :local:
    :depth: 2


Synopsis
========

..  code-block:: bash

    vendor/bin/typo3 translations:orphans [extensions...] [options]


Examples
========

..  code-block:: bash

    # Scan a single extension
    vendor/bin/typo3 translations:orphans my_extension

    # Scan several extensions (positional, space-separated)
    vendor/bin/typo3 translations:orphans ext_one ext_two ext_three

    # Scan all extensions of one or more vendors
    vendor/bin/typo3 translations:orphans --vendor=konradmichalik
    vendor/bin/typo3 translations:orphans --vendor=acme,konradmichalik

    # CI-mode: fail when any orphan is found
    vendor/bin/typo3 translations:orphans my_extension --fail-on=orphan

    # Bidirectional check: also report references that point at keys which
    # are not defined in any XLIFF source file.
    vendor/bin/typo3 translations:orphans my_extension --include-missing

    # CI-mode: fail when any missing reference is found (implies --include-missing)
    vendor/bin/typo3 translations:orphans my_extension --fail-on=missing

    # Fail on both finding kinds in one run
    vendor/bin/typo3 translations:orphans my_extension --fail-on=orphan,missing
    vendor/bin/typo3 translations:orphans my_extension --fail-on=any    # equivalent

    # Machine-readable JSON for custom tooling
    vendor/bin/typo3 translations:orphans my_extension --include-missing --format=json

    # GitHub Actions annotations (inline diff comments on PRs)
    vendor/bin/typo3 translations:orphans my_extension --include-missing --format=github


Options
=======

..  confval:: extensions

    :type: argument (one or more)
    :Default: -

    Extension keys to scan. Pass one or several space-separated keys, or
    omit when using ``--vendor``. Mutually exclusive with ``--vendor``.

..  confval:: --vendor

    :type: string (comma-separated)
    :Default: -

    Discover and scan every extension owned by the given vendor(s).
    Mutually exclusive with positional extension keys.

..  confval:: --include-missing

    :type: flag
    :Default: false

    Also report :ref:`missing references <reference-missing-references>` —
    keys referenced in Fluid/TCA/PHP/Configuration that do not exist in any
    XLIFF source file of the same extension.

..  confval:: --format, -f

    :type: string (``cli`` | ``json`` | ``github``)
    :Default: ``cli``

    Output format:

    *   ``cli`` — grouped human-readable output (default)
    *   ``json`` — single JSON document with ``{"extensions": [...]}`` shape;
        ideal for piping into custom tooling
    *   ``github`` — emits one ``::warning file=...,line=N::message`` per
        finding for inline display on pull-request diffs in GitHub Actions

    Mirrors the ``--format`` flag of :ref:`translations:validate
    <usage-validate>`.

..  confval:: --fail-on

    :type: string (``orphan`` | ``missing`` | ``any`` | comma-separated combination)
    :Default: -

    Comma-separated finding kinds that should cause a non-zero exit. Without
    this option the command always exits 0. Including ``missing`` implicitly
    enables ``--include-missing``.

    Examples:

    *   ``--fail-on=orphan`` — fail when at least one orphan is found
    *   ``--fail-on=missing`` — fail on any missing reference (implies
        ``--include-missing``)
    *   ``--fail-on=orphan,missing`` — fail on either finding kind
    *   ``--fail-on=any`` — alias for ``orphan,missing``


Output
======

Orphan findings are grouped by the XLIFF source file in which each unused
key lives:

..  code-block:: text

    Extension: my_extension
    -----------------------

    Resources/Private/Language/locallang.xlf (4 orphans)
        - welcome.title
        - welcome.subtitle
        - button.save
        - button.cancel

    Resources/Private/Language/locallang_db.xlf (1 orphan)
        - field.removed

     [WARNING] Found 5 orphan key(s) across 2 XLIFF file(s) — 12 defined, 7 referenced.


Exit codes
==========

==== ===========================================================================
Code Meaning
==== ===========================================================================
0    Clean run, or findings without a matching ``--fail-on`` flag
1    ``--fail-on`` includes ``orphan`` and at least one orphan was found, **or**
     ``--fail-on`` includes ``missing`` and at least one missing reference was
     found, **or** an unknown extension / invalid argument was passed
==== ===========================================================================
