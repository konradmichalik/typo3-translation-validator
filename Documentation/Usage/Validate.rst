..  include:: /Includes.rst.txt

..  _usage-validate:

==========
Validation
==========

:Command:
    ``translations:validate``

Validates translation files of one or more TYPO3 extensions using the
underlying `composer-translation-validator <https://github.com/move-elevator/composer-translation-validator>`__
validators (mismatches, duplicate keys, schema, encoding, placeholders, etc.).

..  contents::
    :local:
    :depth: 2


Synopsis
========

..  code-block:: bash

    vendor/bin/typo3 translations:validate [extension] [options]

Examples
========

..  code-block:: bash

    # Validate a single extension
    vendor/bin/typo3 translations:validate my_extension

    # Strict CI mode with GitHub annotations
    vendor/bin/typo3 translations:validate my_extension --fail-on=warning --format=github

    # Validate all your extensions (auto-discovers vendor from root composer.json)
    vendor/bin/typo3 translations:validate --all

    # Restrict --all to specific vendors
    vendor/bin/typo3 translations:validate --all --vendor=acme,konradmichalik

    # Validate an explicit list of extensions
    vendor/bin/typo3 translations:validate --include=ext_one,ext_two

Options
=======

..  confval:: extension

    :type: argument
    :Default: -

    Extension key to validate. Omit when using ``--all`` or ``--include``.

..  confval:: --all

    :type: flag
    :Default: false

    Validate all extensions outside ``vendor/typo3/*``.

..  confval:: --vendor

    :type: string
    :Default: auto-detected from root ``composer.json``

    Comma-separated vendor filter for ``--all``.

..  confval:: --include

    :type: string
    :Default: -

    Explicit comma-separated extension list (overrides ``--all`` discovery).

..  confval:: --strict

    :type: flag
    :Default: false

    Treat warnings as errors (alias for ``--fail-on=warning``).

..  confval:: --fail-on

    :type: string (``error`` | ``warning``)
    :Default: ``error``

    Lowest severity that causes a non-zero exit code.

..  confval:: --format, -f

    :type: string (``cli`` | ``json`` | ``github``)
    :Default: ``cli``

    Output format. ``github`` emits GitHub Actions annotations.

..  confval:: --only, -o

    :type: string
    :Default: -

    Comma-separated FQCN list — run only the listed validators. See
    :ref:`Validators reference <reference-validators>` for the available
    fully-qualified class names.

..  confval:: --skip, -s

    :type: string
    :Default: -

    Comma-separated FQCN list — skip the listed validators. See
    :ref:`Validators reference <reference-validators>` for the available
    fully-qualified class names.

..  confval:: --exclude, -e

    :type: string
    :Default: -

    Comma-separated glob patterns — exclude matching files from the validation
    run (e.g. ``"**/backup/**,**/*.bak"``). Can also be set per extension via
    the ``exclude:`` key in ``Configuration/TranslationValidator.yaml``; the
    CLI flag overrides the YAML list.

..  confval:: --recursive, -r

    :type: flag
    :Default: false

    Search recursively in the language directory.


Validators
==========

..  seealso::

    The :ref:`Validators reference <reference-validators>` page lists the 11
    shipped checks (mismatches, duplicates, encoding, placeholders, HTML drift,
    schema, naming, key count, key depth, duplicate values) with one-line
    descriptions and deep-links into the upstream
    ``composer-translation-validator`` documentation.

Quick reminder: validators live in the
``MoveElevator\ComposerTranslationValidator\Validator\`` namespace. Pass the
fully-qualified class name to ``--only`` / ``--skip``.

Configure validator-specific settings via the per-extension config file —
see :ref:`Configuration <configuration>` for the YAML schema and the
:ref:`Validators reference <reference-validators>` for the per-validator
options that the upstream library exposes.


Exit codes
==========

==== =======================
Code Meaning
==== =======================
0    no findings
1    one or more findings at or above ``--fail-on`` threshold
==== =======================
