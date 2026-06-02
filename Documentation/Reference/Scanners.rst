..  include:: /Includes.rst.txt

..  _reference-scanners:

========
Scanners
========

:Used by:
    :ref:`translations:orphans <usage-orphans>`

The orphan detector is fed by a registered set of scanners, each focused on one
source layer of a TYPO3 extension. The shipped scanners cover ~75–85 % of the
statically resolvable cases.

Third-party developers can register custom scanners by implementing
``KonradMichalik\Typo3TranslationValidator\Scanner\ScannerInterface``. The DI tag
``typo3_translation_validator.scanner`` is auto-applied via ``_instanceof``, so
the ``CompositeScanner`` picks new scanners up without further configuration.


TcaScanner
==========

:Scope:     ``Configuration/TCA/**/*.php``
:Tech:      PHP tokenizer (no full AST, no regex on raw content)
:Detected:  every ``'LLL:EXT:...'`` literal that ends up in the parsed token
            stream — labels, descriptions, ``items`` arrays, dynamic select
            options, etc.
:Ignored:   ``//``, ``#``, ``/* */`` comments; variable interpolation
            (``"foo {$bar}"``); strings with concatenation.

The tokeniser-based approach gives the robustness of an AST visitor without
the cost of building the full parse tree — TCA files contain mostly static
configuration arrays, so this is the right cost/benefit point.

..  code-block:: php

    // Detected
    'label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:field.label',

    // Not detected (would require dynamic evaluation)
    'label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:' . $context,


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
