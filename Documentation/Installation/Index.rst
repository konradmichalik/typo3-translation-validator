..  include:: /Includes.rst.txt

..  _installation:

============
Installation
============

Requirements
============

*   **TYPO3**: 13.4 / 14.3
*   **PHP**: 8.2 – 8.6

Composer
========

Install the extension as a dev dependency:

..  code-block:: bash

    composer require --dev konradmichalik/typo3-translation-validator

Classic mode (TER)
==================

The TER package bundles the libraries TYPO3 does not ship
(``move-elevator/composer-translation-validator`` and its dependencies) under
``Resources/Private/Libs`` and registers them in the extension's autoload
configuration, so the extension also works in installations without Composer.
Composer remains the recommended way to install it. Without Composer the
CLI entry point is ``typo3/sysext/core/bin/typo3`` instead of
``vendor/bin/typo3``.

Usage
=====

Both CLI commands are automatically registered via TYPO3's service container
and become available through ``vendor/bin/typo3``:

..  code-block:: bash

    vendor/bin/typo3 translations:validate <extension_key>
    vendor/bin/typo3 translations:orphans <extension_key>

See :ref:`Usage <usage>` for the full command reference.
