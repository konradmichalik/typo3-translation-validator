..  include:: /Includes.rst.txt

..  _reference:

=========
Reference
=========

Background material for the two CLI commands — the detection units behind the
scenes, the second-direction check, and the known limits of static analysis:

..  list-table::
    :header-rows: 1
    :widths: 30 70

    * - Page
      - What you'll find
    * - :ref:`Validators <reference-validators>`
      - The 11 checks ``translations:validate`` runs against XLIFF source and
        translation files: mismatches, duplicate keys, encoding, placeholders,
        schema compliance, naming conventions and more.
    * - :ref:`Scanners <reference-scanners>`
      - The seven reference collectors ``translations:orphans`` uses to build
        its "used keys" set: TcaScanner, FluidScanner, PhpScanner,
        ConfigurationScanner, TypoScriptScanner, FlexFormScanner and JsScanner
        (covering Fluid, TCA, PHP, the rest of ``Configuration/``, TypoScript /
        TSconfig, FlexForms and ``Resources/Public/`` JavaScript / JSON).
    * - :ref:`Missing references <reference-missing-references>`
      - The ``--include-missing`` companion check — what it catches, when to
        enable it, and how cross-extension references are filtered out.
    * - :ref:`Limitations <reference-limitations>`
      - Known gaps of the orphan/missing detector and how to silence false
        positives via ``suppressions`` and ``ignorePaths``.

..  toctree::
    :titlesonly:

    Validators
    Scanners
    MissingReferences
    Limitations
