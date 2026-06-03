..  include:: /Includes.rst.txt

..  _reference-scanners:

========
Scanners
========

:Used by:
    :ref:`translations:orphans <usage-orphans>`

The orphan detector is fed by a registered set of scanners, each focused on one
source layer of a TYPO3 extension. Four scanners ship with the extension —
:ref:`TcaScanner <tca-scanner>` for ``Configuration/TCA``, :ref:`FluidScanner
<fluid-scanner>` for templates, :ref:`PhpScanner <php-scanner>` for
``Classes/`` and :ref:`ConfigurationScanner <configuration-scanner>` for the
rest of ``Configuration/`` plus the ``ext_*.php`` entry files.

Third-party developers can register custom scanners by implementing
``KonradMichalik\Typo3TranslationValidator\Scanner\ScannerInterface``. The DI tag
``typo3_translation_validator.scanner`` is auto-applied via ``_instanceof``, so
the ``CompositeScanner`` picks new scanners up without further configuration.


..  _tca-scanner:

TcaScanner
==========

:Scope:     ``Configuration/TCA/**/*.php``
:Tech:      PHP tokenizer for direct literals plus AST-based resolution of the
            classic ``$ll`` concat pattern (via ``LllConcatVisitor``).
:Detected:  every ``'LLL:EXT:...'`` literal in the parsed token stream — labels,
            descriptions, ``items`` arrays, dynamic select options — **and**
            keys built by concatenating a prefix variable with a key fragment
            (``$ll = 'LLL:EXT:my_ext/.../locallang_db.xlf:'; $ll . 'field.label'``).
:Ignored:   ``//``, ``#``, ``/* */`` comments; variable interpolation
            (``"foo {$bar}"``); concatenations with non-string operands
            (``'error.' . $code``).

The tokeniser handles the common case at near-zero cost; the AST pass kicks in
only when a prefix-concat pattern is detected, which is the convention TYPO3
core itself uses in larger TCA files.

..  code-block:: php

    // Detected: plain literal
    'label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:field.label',

    // Detected: $ll prefix concat
    $ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';
    return [
        'label' => $ll . 'field.label',
    ];

    // Skipped: dynamic right-hand side
    'label' => 'LLL:EXT:my_ext/.../locallang_db.xlf:' . $context,


..  _fluid-scanner:

FluidScanner
============

:Scope:     ``Resources/Private/**/*.{html,xhtml}``
:Tech:      Regex over comment-stripped content for ``<ns:translate>``
            attribute syntax and ``{ns:translate(...)}`` inline syntax.
:Detected:  six ``f:translate`` forms (any namespace prefix matches —
            ``<my:translate>`` works the same as ``<f:translate>``):

            - **Full LLL** — ``<f:translate key="LLL:EXT:foo/locallang.xlf:bar" />``
            - **id alias** — ``<f:translate id="LLL:EXT:..." />`` (Fluid treats
              ``id`` as an alias for ``key``)
            - **Implicit mode** — ``<f:translate key="button.submit" />``
              resolves to ``LLL:EXT:<scanned-ext>/Resources/Private/Language/locallang.xlf:button.submit``
            - **extensionName attribute** — ``<f:translate key="error" extensionName="OtherExt" />``
              normalises ``OtherExt`` to ``other_ext`` (snake_case)
            - **v14 domain attribute** — ``<f:translate domain="ext.messages" key="hello" />``
              resolves via :ref:`domainNamingScheme <configuration>` to
              ``LLL:EXT:ext/Resources/Private/Language/locallang_messages.xlf:hello``
              (or ``messages.xlf`` for ``direct`` scheme)
            - **v14 domain short-form** — ``<f:translate key="ext.messages:hello" />``
              identical to the attribute form above

:Ignored:   ``<f:comment>...</f:comment>``, HTML comments and CDATA blocks are
            stripped before matching; variable keys
            (``<f:translate key="{dynamic}" />``) are skipped.

..  code-block:: html

    <!-- Detected: full LLL -->
    <f:translate key="LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:welcome" />

    <!-- Detected: implicit resolves against scanned extension's locallang.xlf -->
    <f:translate key="button.submit" />

    <!-- Detected: extensionName overrides target extension -->
    <f:translate key="error.required" extensionName="OtherExt" />

    <!-- Skipped: variable key -->
    <f:translate key="{dynamicKey}" />


..  _php-scanner:

PhpScanner
==========

:Scope:     ``Classes/**/*.php``
:Tech:      Full AST via `nikic/php-parser <https://github.com/nikic/PHP-Parser>`__
            (``ParserFactory::createForHostVersion()``) with a single ``NodeVisitor``
            walking ``StaticCall`` and ``MethodCall`` nodes.
:Detected:  two call patterns:

            - ``LocalizationUtility::translate('key', 'extName')`` — short form
              (with ``use ...\\LocalizationUtility``) and fully-qualified
              (``\TYPO3\CMS\Extbase\Utility\LocalizationUtility::translate(...)``).
              The second argument is treated as ``extensionName`` and normalised
              like the Fluid attribute.
            - ``$languageService->sL('LLL:EXT:...')`` — any receiver works
              (``$GLOBALS['LANG']->sL(...)``, ``$this->getLanguageService()->sL(...)``,
              custom variable names). The argument must start with ``LLL:EXT:`` to be
              counted, since ``sL`` is occasionally used for plain text.

:Ignored:   docblocks, line comments and loose string literals
            (the AST never visits them as call arguments); variable arguments
            (``LocalizationUtility::translate($key, 'ext')``); concatenation
            (``'error.' . $code``); ``sprintf`` and other dynamic constructs.

The AST approach is more expensive than tokenisation but eliminates false
positives in commented-out code and prevents subtle bugs around heredoc syntax,
which is worth the cost given that ``LocalizationUtility`` calls are typically
nested several layers deep in real code.

..  code-block:: php

    // Detected: short form
    use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
    return LocalizationUtility::translate('greeting', 'my_ext');

    // Detected: fully-qualified
    return \TYPO3\CMS\Extbase\Utility\LocalizationUtility::translate('error', 'my_ext');

    // Detected: $languageService->sL with explicit LLL
    return $GLOBALS['LANG']->sL('LLL:EXT:my_ext/.../locallang_be.xlf:module.title');

    // Skipped: dynamic concatenation
    return LocalizationUtility::translate('error.' . $code, 'my_ext');


..  _configuration-scanner:

ConfigurationScanner
====================

:Scope:     ``Configuration/**/*.{php,yaml,yml}`` (excluding
            ``Configuration/TCA/`` — that is :ref:`TcaScanner <tca-scanner>`'s
            territory) plus the two root entry files ``ext_localconf.php`` and
            ``ext_tables.php``.
:Tech:      Tokeniser-based literal extraction for PHP, plain-string matching
            for YAML, plus optional AST-based detection of configured
            :ref:`translationHelperMethods <configuration>`.
:Detected:  ``LLL:EXT:...`` literals in PHP arrays (Backend modules, AJAX
            routes, Dashboard widgets, custom service definitions) and in
            YAML files (``Services.yaml``, ``Site/Set/<set>/config.yaml``,
            ``Backend/Routes.yaml``); when ``translationHelperMethods`` is
            configured, helper calls like ``TranslateUtility::getLll('key')``
            are resolved via AST.
:Ignored:   ``Configuration/TCA/**`` (delegated to :ref:`TcaScanner
            <tca-scanner>`); variable arguments; concatenation with non-string
            operands.

The split between TcaScanner and ConfigurationScanner reflects the way TYPO3
extensions are laid out: TCA carries the bulk of database-bound labels and
warrants its own concat-resolution pass, while the rest of ``Configuration/``
holds smaller, mostly literal label references that the lighter
extractor handles efficiently.

..  code-block:: php

    // Detected in Configuration/Backend/Modules.php
    return [
        'web_demo' => [
            'title' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:module.title',
        ],
    ];

..  code-block:: yaml

    # Detected in Configuration/Site/Set/my_set/config.yaml
    label: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:set.label'
