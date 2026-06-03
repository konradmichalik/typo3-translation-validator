..  include:: /Includes.rst.txt

..  _reference-limitations:

===========
Limitations
===========

:Applies to:
    :ref:`translations:orphans <usage-orphans>` (orphan and missing-reference
    detection)

The detector is intentionally conservative — false positives (a real key
flagged as orphan) are weighted more heavily than false negatives. The table
below lists known gaps and the recommended workaround.

..  list-table::
    :header-rows: 1
    :widths: 40 60

    * - Limitation
      - Resolution
    * - Custom scanners or runtime-injected references
      - Implement
        ``KonradMichalik\Typo3TranslationValidator\Scanner\ScannerInterface``
        and register the class with the
        ``typo3_translation_validator.scanner`` DI tag. Custom scanners can
        emit synthetic references (e.g. derived from database values) and
        join the existing :ref:`Fluid / TCA / PHP / Configuration
        <reference-scanners>` pipeline.
    * - Binary detection only (no confidence levels)
      - A future version may add a ``Confidence`` axis (high/medium/low) plus
        a prefix-cluster heuristic for dynamic patterns
        (``'error.' . $code`` etc.).
    * - No scanners for FlexForm / TypoScript / ``ext_conf_template.txt``
      - May be added on demand, driven by real-world reports.

False-positive handling
=======================

When the detector flags a key that is in fact referenced (for example, via a
dynamic call that the static scanners cannot resolve), use the
:ref:`per-extension configuration <configuration>` to silence it:

* ``orphans.suppressions`` — glob patterns matching translation **keys** to
  ignore
* ``orphans.ignorePaths`` — glob patterns matching **source files** whose
  references should not produce missing-reference findings

These two axes cover most legitimate false-positive cases without needing a
custom scanner.
