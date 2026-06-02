..  include:: /Includes.rst.txt

..  _reference:

=========
Reference
=========

Background material for the two CLI commands — the detection units behind the
scenes and how they interact:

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
      - The three reference collectors ``translations:orphans`` uses to build
        its "used keys" set: TcaScanner (PHP tokenizer), FluidScanner (regex)
        and PhpScanner (AST via nikic/php-parser).

..  toctree::
    :titlesonly:

    Validators
    Scanners
