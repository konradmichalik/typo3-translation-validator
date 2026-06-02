..  include:: /Includes.rst.txt

..  _installation:

============
Installation
============

Requirements
============

*   TYPO3 ``^13.4`` or ``^14.0``
*   PHP ``8.2``, ``8.3``, ``8.4`` or ``8.5``

Composer
========

Install the extension as a dev dependency:

..  code-block:: bash

    composer require --dev konradmichalik/typo3-translation-validator

The CLI command ``translations:validate`` is automatically registered via TYPO3's
service container and becomes available through:

..  code-block:: bash

    vendor/bin/typo3 translations:validate <extension_key>
