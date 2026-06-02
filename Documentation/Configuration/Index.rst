..  include:: /Includes.rst.txt

..  _configuration:

=============
Configuration
=============

Per-extension configuration
===========================

Place a ``Configuration/TranslationValidator.yaml`` file inside the extension you
want to scan. Settings declared there override the global defaults for that
extension only. The file is **optional** — without it the defaults apply.

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/TranslationValidator.yaml

    # TYPO3 v14 domain-syntax mapping
    domainNamingScheme: locallang_prefix    # or: direct

    # Orphan / missing-reference suppression list
    suppressions:
      - 'form.error.*'
      - 'plugin.tx_myext.flexform.*'
      - 'LLL:EXT:my_extension/Resources/Private/Language/locallang_dynamic.xlf:*'

    # Validator selection (CLI --only / --skip override these)
    only:
      - MoveElevator\ComposerTranslationValidator\Validator\MismatchValidator
      - MoveElevator\ComposerTranslationValidator\Validator\DuplicateKeysValidator
    skip:
      - MoveElevator\ComposerTranslationValidator\Validator\HtmlTagValidator

    # File-path globs to exclude from validation (CLI --exclude overrides)
    exclude:
      - "**/backup/**"
      - "**/*.bak"

    # Validator-specific options
    validators:
      KeyCountValidator:
        threshold: 500
      KeyNamingConventionValidator:
        convention: camelCase

Available keys:

..  confval:: domainNamingScheme

    :type: string (``locallang_prefix`` | ``direct``)
    :Default: auto-detected from the extension's ``Resources/Private/Language/`` directory

    Controls how TYPO3 v14 domain syntax (``<f:translate domain="ext.file" key="..." />``)
    maps to an actual XLIFF filename:

    * ``locallang_prefix`` — ``ext.messages`` → ``locallang_messages.xlf``
      (TYPO3 convention; matches ``locallang_db.xlf``, ``locallang_be.xlf`` style)
    * ``direct`` — ``ext.messages`` → ``messages.xlf``

    The ``DomainResolver`` auto-detects the dominant scheme from the filesystem
    when no explicit value is provided. Set this explicitly when your extension
    mixes both schemes or when auto-detection produces the wrong result.

..  confval:: suppressions

    :type: list of strings (glob patterns)
    :Default: ``[]``

    Glob patterns that exclude matching keys from orphan and missing-reference
    detection. Patterns are evaluated against both the bare key
    (``form.error.required``) and the full LLL path
    (``LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.error.required``),
    so the shorter form is usually enough.

    Glob syntax:

    * ``*`` — matches any sequence of characters (including dots)
    * ``?`` — matches a single character
    * Everything else is literal (regex metacharacters are escaped)

    Patterns are **anchored** — a pattern like ``form`` does not match
    ``form.error.required``. Use ``form.*`` or ``form*`` instead.

    Typical use cases:

    * Dynamically constructed keys: ``'form.error.*'`` for
      ``LocalizationUtility::translate('form.error.' . $code, ...)``
    * Database-backed key namespaces: ``'plugin.tx_myext.flexform.*'``
    * Whole-file suppressions: ``'LLL:EXT:my_ext/.../locallang_dynamic.xlf:*'``

..  confval:: only

    :type: list of strings (FQCNs)
    :Default: ``[]`` (run all available validators)

    Default ``--only`` value for ``translations:validate`` on this extension.
    Each entry is the fully-qualified class name of a validator (e.g.
    ``MoveElevator\ComposerTranslationValidator\Validator\MismatchValidator``).
    The CLI flag overrides this list when supplied.

..  confval:: skip

    :type: list of strings (FQCNs)
    :Default: ``[]`` (run all available validators)

    Default ``--skip`` value for ``translations:validate``. Same FQCN format as
    ``only``. The CLI flag overrides this list when supplied.

..  confval:: exclude

    :type: list of strings (glob patterns)
    :Default: ``[]``

    File-path globs that ``translations:validate`` skips during file collection
    (e.g. ``**/backup/**``, ``**/*.bak``). Useful when an extension ships
    template / reference XLIFFs that should not count as live translations.
    The CLI flag ``--exclude`` overrides this list when supplied.

..  confval:: validators

    :type: array

    Map of validator class basename to validator-specific options. Keys
    correspond to the ``setValidatorSettings()`` interface of the underlying
    composer-translation-validator library — see its
    `validator reference <https://move-elevator.github.io/composer-translation-validator/reference/validators.html>`__
    for the full list of per-validator options. The full upstream
    `configuration file reference
    <https://move-elevator.github.io/composer-translation-validator/configuration/config-file.html>`__
    documents all available settings — note that ``translation_validator``
    only honours the subset listed on this page; ``paths``, ``format``,
    ``recursive`` and similar are derived from the TYPO3 extension context or
    CLI flags instead.

Custom scanners
===============

For cases where glob suppressions or YAML settings are not enough — for example
emitting synthetic references derived from database values — write a class
implementing
``KonradMichalik\Typo3TranslationValidator\Scanner\ScannerInterface`` and
register it with the ``typo3_translation_validator.scanner`` DI tag in your
project's ``Configuration/Services.yaml``. The ``CompositeScanner`` picks it up
automatically and merges its findings with the bundled scanners. No additional
PSR-14 event surface is provided — custom scanners cover the same extension
points with less API churn.
