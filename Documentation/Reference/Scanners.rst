..  include:: /Includes.rst.txt

..  _reference-scanners:

========
Scanners
========

:Used by:
    :ref:`translations:orphans <usage-orphans>`

The orphan detector is fed by a registered set of scanners, each focused on one
source layer of a TYPO3 extension. Seven scanners ship with the extension —
:ref:`TcaScanner <tca-scanner>` for ``Configuration/TCA``, :ref:`FluidScanner
<fluid-scanner>` for templates, :ref:`PhpScanner <php-scanner>` for
``Classes/``, :ref:`ConfigurationScanner <configuration-scanner>` for the
rest of ``Configuration/`` plus the ``ext_*.php`` entry files,
:ref:`TypoScriptScanner <typoscript-scanner>` for ``*.typoscript`` /
``*.tsconfig``, :ref:`FlexFormScanner <flexform-scanner>` for FlexForm data
structures and :ref:`JsScanner <js-scanner>` for ``Resources/Public/``
JavaScript and JSON.

Third-party developers can register custom scanners by implementing
``KonradMichalik\Typo3TranslationValidator\Scanner\ScannerInterface``. The DI tag
``typo3_translation_validator.scanner`` is auto-applied via ``_instanceof``, so
the ``CompositeScanner`` picks new scanners up without further configuration.


..  _tca-scanner:

TcaScanner
==========

:Scope:     ``Configuration/TCA/**/*.php``
:Tech:      PHP tokenizer for direct literals plus AST-based resolution of
            concatenations (via ``LllConcatVisitor``).
:Detected:  every ``'LLL:EXT:...'`` literal in the parsed token stream — labels,
            descriptions, ``items`` arrays, dynamic select options — **and**
            concatenations whose fragments are **statically resolvable**:

            - a string-prefix variable
              (``$ll = 'LLL:EXT:my_ext/.../locallang_db.xlf:'; $ll . 'field.label'``)
            - the pervasive ``'LLL:EXT:' . self::EXT_KEY . '/…:key'`` idiom —
              the class constant in the extension-key slot (directly after the
              ``LLL:EXT:`` prefix) cannot be evaluated statically, so the scanned
              extension's own key is substituted there.
            - **cross-file class constants** in the key fragment — the pervasive
              ``Model::TABLE_NAME . '.field'`` idiom. Constants are resolved via
              an extension-wide index built once from ``Classes/`` and
              ``Configuration/``, so the value is found even when defined in a
              different file.
            - **static properties** used as a prefix —
              ``self::$LLL . 'name'`` (and ``OtherClass::$LLL . 'name'``), the
              idiom select-item label builders use. ``self``/``static`` resolve
              against the enclosing class.

:Ignored:   ``//``, ``#``, ``/* */`` comments; variable interpolation
            (``"foo {$bar}"``); concatenations whose key fragment is only known
            at **runtime** (``'LLL:EXT:…:' . $code``,
            ``'…:' . $this->getValidation()``).

The tokeniser handles the common case at near-zero cost; the AST pass resolves
the prefix-variable, class-constant and static-property patterns that TYPO3
extensions commonly use in larger TCA files.

..  code-block:: php

    // Detected: plain literal
    'label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:field.label',

    // Detected: $ll prefix concat
    $ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';
    return [
        'label' => $ll . 'field.label',
    ];

    // Detected: 'LLL:EXT:' . CONST . '/…:key' — the extension key fills the constant slot
    'label' => 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang_db.xlf:field.label',

    // Detected: cross-file class constant in the key (Model::TABLE_NAME defined elsewhere)
    'label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:' . Field::TABLE_NAME . '.field',

    // Skipped: runtime key fragment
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
            (``ParserFactory::createForHostVersion()``). A ``NodeVisitor`` walks
            ``StaticCall`` / ``MethodCall`` nodes for translation calls, **and** a
            second pass collects loose ``LLL:EXT:`` literals and resolved
            concatenations (tokenizer + ``LllConcatVisitor``). Duplicate
            occurrences at the same ``(key, file, line)`` are removed.
:Detected:  three patterns:

            - ``LocalizationUtility::translate('key', 'extName')`` — short form
              (with ``use ...\\LocalizationUtility``) and fully-qualified
              (``\TYPO3\CMS\Extbase\Utility\LocalizationUtility::translate(...)``).
              The second argument is treated as ``extensionName`` and normalised
              like the Fluid attribute.
            - ``$languageService->sL('LLL:EXT:...')`` — any receiver works
              (``$GLOBALS['LANG']->sL(...)``, ``$this->getLanguageService()->sL(...)``,
              custom variable names). The argument must start with ``LLL:EXT:`` to be
              counted, since ``sL`` is occasionally used for plain text.
            - **loose ``LLL:EXT:`` literals and concatenations** in plain code —
              array configs, flash-message definitions and registration arrays
              that are not ``translate()`` calls — including the
              ``'LLL:EXT:' . self::EXT_KEY . '/…:key'`` idiom (same extension-key
              substitution as the :ref:`TcaScanner <tca-scanner>`), cross-file
              class constants (``Model::TABLE_NAME . '.field'``) and static
              properties (``self::$LLL . 'name'``) resolved via the same
              extension-wide constant index.

:Ignored:   docblocks and comments (never string-literal nodes); variable
            arguments (``LocalizationUtility::translate($key, 'ext')``); a
            **runtime** key fragment (``'error.' . $code``); ``sprintf`` and
            other dynamic constructs.

The AST approach eliminates false positives from commented-out code (comments
are never string-literal nodes) and prevents subtle bugs around heredoc syntax.

..  code-block:: php

    // Detected: short form
    use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
    return LocalizationUtility::translate('greeting', 'my_ext');

    // Detected: $languageService->sL with explicit LLL
    return $GLOBALS['LANG']->sL('LLL:EXT:my_ext/.../locallang_be.xlf:module.title');

    // Detected: loose literal / concat in a config array (not a translate() call)
    $flash = ['title' => 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang_be.xlf:message.saved'];

    // Detected: static-property prefix + literal suffix (select-item label builder)
    public static string $LLL = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:autocomplete_token.';
    $items[] = ['label' => self::$LLL . 'name'];

    // Skipped: runtime key fragment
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


..  _typoscript-scanner:

TypoScriptScanner
=================

:Scope:     ``Configuration/**/*.{typoscript,tsconfig}``
:Tech:      Anchored regex for keyed ``LLL:EXT:...:<key>`` references over the
            raw file content.
:Detected:  ``LLL:EXT:`` references in TypoScript setup/constants and page/user
            TSconfig — plugin titles, ``templateLayouts``, backend-layout labels,
            ``mod.*`` wizard and module labels.
:Ignored:   legacy ``.ts`` / ``.txt`` TypoScript files (use the modern
            ``.typoscript`` / ``.tsconfig`` extensions); whole-file references
            without a ``:key`` suffix.

..  code-block:: typoscript

    # Detected in Configuration/TypoScript/setup.typoscript
    plugin.tx_my.view.templateLayouts.1 = LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:layout.default


..  _flexform-scanner:

FlexFormScanner
===============

:Scope:     ``Configuration/FlexForms/**/*.xml``
:Tech:      Anchored regex for keyed ``LLL:EXT:...:<key>`` references over the
            raw XML; the pattern terminates at the closing ``<`` so element
            text and attribute values are both covered.
:Detected:  sheet titles, field labels and item labels referenced via
            ``LLL:EXT:`` in FlexForm data structures.
:Ignored:   whole-file references without a ``:key`` suffix.

..  code-block:: xml

    <!-- Detected in Configuration/FlexForms/flexform_main.xml -->
    <label>LLL:EXT:my_ext/Resources/Private/Language/locallang_flex.xlf:field.title</label>


..  _js-scanner:

JsScanner
=========

:Scope:     ``Resources/Public/**/*.{js,mjs,json}``
:Tech:      Anchored regex for keyed ``LLL:EXT:`` literals (all file types) plus
            a dedicated pattern for ``TYPO3.lang['key']`` bracket accesses
            (``.js`` / ``.mjs`` only).
:Detected:  explicit ``LLL:EXT:`` literals, and ``TYPO3.lang['key']`` accesses —
            the bare key is resolved against the scanned extension's default
            ``locallang.xlf`` (the same implicit-mode convention used by the
            Fluid and PHP scanners).
:Ignored:   dot-notation ``TYPO3.lang.key`` access; dynamic keys
            (``TYPO3.lang[variable]``); whole-file references without a ``:key``
            suffix.

..  code-block:: javascript

    // Detected: explicit LLL literal
    const label = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:btn.save';

    // Detected: bracket access resolves against the extension's locallang.xlf
    alert(TYPO3.lang['confirm.delete']);

    // Skipped: dynamic key
    alert(TYPO3.lang[dynamicKey]);
