..  include:: /Includes.rst.txt

..  _reference-missing-references:

==================
Missing references
==================

:Used by:
    :ref:`translations:orphans <usage-orphans>` (via ``--include-missing``)

By default the orphan detector reports keys that are *defined but never
referenced* — the **orphans**. With ``--include-missing`` it also reports the
reverse direction: keys that are *referenced but never defined* in any XLIFF
source file of the same extension. These are the **missing references**.

What this catches
=================

* Typos in ``<f:translate key="…" />`` calls — TYPO3 silently falls back to
  rendering the literal key string at runtime, so the mistake is easy to miss
  in development.
* References to keys that were renamed or deleted from the XLIFF source.
* Implicit-mode ``<f:translate key="foo" />`` resolving against
  ``locallang.xlf`` while the actual key lives in ``locallang_db.xlf`` or
  another variant — TYPO3's runtime would fail the lookup, so the report is
  correct.

Cross-extension references (``LLL:EXT:other_ext/…``) are intentionally
**filtered out** — their XLIFF sources are outside the current extension's
scope and would otherwise flood the report with false positives.

When to enable
==============

Use ``--include-missing`` interactively during development to surface broken
references with file and line numbers. In CI, use ``--fail-on=missing`` (or
``--fail-on=any``) to gate merges — that implicitly enables
``--include-missing``.

Output
======

Each finding is grouped by the source file containing the reference, with the
exact line number of the offending call:

..  code-block:: text

    Extension: my_extension
    -----------------------

    Resources/Private/Templates/Demo.html (1 missing reference)
        - line 12: welcom.title

    Classes/Service/Demo.php (1 missing reference)
        - line 34: typo

     [WARNING] Found 2 missing reference(s) across 2 occurrence(s) in 2 source file(s).

The :ref:`Scanners <reference-scanners>` page documents which call patterns
each scanner recognises as a reference.
