..  include:: /Includes.rst.txt

..  _usage-orphans:

================
Orphan detection
================

:Command:
    ``translations:orphans``

Detects orphan (unused) translation keys in one or more TYPO3 extensions by
comparing the keys defined in source-language XLIFF files against references
collected from the extension's Fluid templates, TCA configuration and PHP source.

A key is reported as orphan when it appears in an XLIFF source file but never
shows up in any registered scanner's output.

The XLIFF source-file discovery follows the conventions documented in the
`TYPO3 XLIFF format reference
<https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Localization/XliffFormat.html>`__
— ``locallang.xlf`` (and the ``locallang_*.xlf`` variants) are treated as
source files; filenames prefixed with a BCP-47 language tag
(``de.locallang.xlf``, ``de-CH.locallang.xlf``, ``pt-br.locallang.xlf``,
``zh-Hant.locallang.xlf``, etc.) are treated as translation variants and
skipped, because they inherit the source key set.

..  figure:: /Images/command-orphan.png
    :alt: Example output of translations:orphans
    :align: center

    Example output of ``translations:orphans`` with ``--include-missing``.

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

    # Bidirectional check: also report references (Fluid/TCA/PHP) that point at
    # translation keys which are not defined in any XLIFF source file.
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

    Also report **missing references** — keys referenced in Fluid/TCA/PHP that
    do not exist in any XLIFF source file of the same extension. See
    :ref:`Missing references <usage-orphans-missing>` for details.

..  confval:: --format, -f

    :type: string (``cli`` | ``json`` | ``github``)
    :Default: ``cli``

    Output format:

    * ``cli`` — grouped human-readable output (default)
    * ``json`` — single JSON document with ``{"extensions": [...]}`` shape;
      ideal for piping into custom tooling
    * ``github`` — emits one ``::warning file=...,line=N::message`` per finding
      for inline display on pull-request diffs in GitHub Actions

    Mirrors the ``--format`` flag of :ref:`translations:validate <usage-validate>`.

..  confval:: --fail-on

    :type: string (``orphan`` | ``missing`` | ``any`` | comma-separated combination)
    :Default: -

    Comma-separated finding kinds that should cause a non-zero exit. Without
    this option the command always exits 0. Including ``missing`` implicitly
    enables ``--include-missing``.

    Examples:

    * ``--fail-on=orphan`` — fail when at least one orphan is found
    * ``--fail-on=missing`` — fail on any missing reference (implies ``--include-missing``)
    * ``--fail-on=orphan,missing`` — fail on either finding kind
    * ``--fail-on=any`` — alias for ``orphan,missing``

    Mirrors the ``--fail-on=error|warning`` shape of ``translations:validate``.


..  _usage-orphans-missing:

Missing references
==================

By default the detector reports keys that are *defined but never referenced*
(the **orphans**). With ``--include-missing`` it also reports the reverse:
keys that are *referenced but never defined* in any XLIFF source file of the
same extension (the **missing references**).

This catches:

* Typos in ``<f:translate key="…" />`` calls (TYPO3 silently falls back to
  rendering the literal key string at runtime, so the mistake is easy to miss
  in dev)
* References to keys that were renamed or deleted from the XLIFF
* Implicit-mode ``<f:translate key="foo" />`` resolving against
  ``locallang.xlf`` while the actual key lives in ``locallang_db.xlf`` or
  another variant — technically TYPO3's runtime would fail to look the key up
  in that case, so reporting it is the right call

Cross-extension references (``LLL:EXT:other_ext/...``) are intentionally
**filtered out** — their XLIFF sources are outside our scope and would
otherwise produce a flood of false positives.

Use ``--include-missing`` in dev, ``--fail-on=missing`` (or ``--fail-on=any``)
in CI to gate merges.

Each finding is shown with its **source location** — file (relative to the
extension root) and line number — grouped by the file the reference lives in
so you can jump straight to the typo:

..  code-block:: text

    Extension: my_extension
    -----------------------

    Resources/Private/Templates/Demo.html (1 missing reference)
        - line 12: welcom.title

    Classes/Service/Demo.php (1 missing reference)
        - line 34: typo

     [WARNING] Found 2 missing reference(s) across 2 occurrence(s) in 2 source file(s).

     [INFO] Some entries may be false positives. See …Orphans.rst#missing-references

The orphan table is grouped analogously — by the XLIFF source file in which
each unused key lives:

..  code-block:: text

    Resources/Private/Language/locallang.xlf (4 orphans)
        - welcome.title
        - welcome.subtitle
        - button.save
        - button.cancel

    Resources/Private/Language/locallang_db.xlf (1 orphan)
        - field.removed

     [WARNING] Found 5 orphan key(s) across 2 XLIFF file(s) — 12 defined, 7 referenced.

     [INFO] Some entries may be false positives. See …Orphans.rst#limitations


Scanners
========

..  seealso::

    The :ref:`Scanners reference <reference-scanners>` page documents the three
    bundled scanners (TcaScanner, FluidScanner, PhpScanner) with their scope,
    technical approach, recognised patterns and ignored constructs — plus the
    six ``f:translate`` forms (LLL, ``id``-alias, implicit, ``extensionName``,
    v14 domain attribute, v14 domain short-form).


Limitations
===========

The v0.2 detector is intentionally conservative — false positives (a real key
flagged as orphan) are weighted more heavily than false negatives. Known gaps
that land in later versions:

..  list-table::
    :header-rows: 1

    * - Limitation
      - Resolution
    * - Custom scanners or runtime-injected references
      - Implement
        ``KonradMichalik\Typo3TranslationValidator\Scanner\ScannerInterface``
        and register it via the ``typo3_translation_validator.scanner`` DI tag.
        Custom scanners can emit synthetic references (e.g. derived from
        database values) and join the existing :ref:`Fluid / TCA / PHP
        <usage-orphans>` pipeline.
    * - Binary detection only (no confidence levels)
      - v0.4 adds ``Confidence`` (high/medium/low) plus a prefix-cluster
        heuristic for dynamic patterns (``'error.' . $code`` etc.).
    * - No scanners for FlexForm / TypoScript / YAML / ext_conf_template
      - v0.5 — on demand, only if real-world reports show the need.


Performance budget
==================

The SPEC sets a budget of **< 5 s** for ``translations:orphans`` against a
500-file extension. The current implementation hits that comfortably:

- TCA scanner — PHP tokeniser is essentially free
- Fluid scanner — regex over comment-stripped content, single pass per file
- PHP scanner — ``nikic/php-parser`` is the dominant cost (~1–3 ms per file)

A 500-file extension with ~150 PHP files therefore lands well below the budget.
Caching is intentionally deferred to v0.5 — premature optimisation given the
current scan times.

Run with ``-v`` to see per-extension and total timing:

..  code-block:: text

    vendor/bin/typo3 translations:orphans my_extension -v
    # …
    Scanned 4 XLIFF file(s), 18 reference source(s) in 142 ms — 87 keys defined, 73 referenced.
    Scanned 1 extension(s) in 156 ms total.

``--format=json`` always includes a ``stats`` block per extension:

..  code-block:: json

    {
      "extensions": [
        {
          "extension": "my_extension",
          "totalDefined": 87,
          "totalReferenced": 73,
          "orphans": [],
          "stats": {
            "durationMs": 142,
            "xliffFileCount": 4,
            "referenceSourceFileCount": 18
          }
        }
      ]
    }


Exit codes
==========

==== ===========================================================================
Code Meaning
==== ===========================================================================
0    Clean run, or findings without a matching ``--fail-on-*`` flag
1    ``--fail-on`` includes ``orphan`` and at least one orphan was found, **or**
     ``--fail-on`` includes ``missing`` and at least one missing reference was found
2    Configuration error (unknown extension, missing argument, ...)
==== ===========================================================================
