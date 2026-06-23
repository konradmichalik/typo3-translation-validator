..  include:: /Includes.rst.txt

..  _ci:

======================
Continuous Integration
======================

The extension ships with three CLI output formats designed for CI use:

*   ``cli`` — human-readable tables (default)
*   ``json`` — machine-parseable output for custom integrations
*   ``github`` — GitHub Actions ``::error`` / ``::warning`` annotations

Both commands accept positional extension keys or ``--vendor=<name>`` to fan
out across every extension owned by one or more vendors. The fail-gate
grammar differs:

*   ``translations:validate`` — ``--fail-on=warning|error`` (or the equivalent
    ``--strict`` for warning level)
*   ``translations:orphans`` — ``--fail-on=orphan|missing|any``

Adopting orphan detection on an existing extension
==================================================

Extensions with a backlog of orphans would fail ``--fail-on`` from day one.
Freeze the current findings into a committed baseline and let CI fail only on
findings introduced *afterwards* (the PHPStan/Psalm ratchet pattern):

..  code-block:: bash

    # Once: snapshot current findings and commit the generated file
    vendor/bin/typo3 translations:orphans my_extension --generate-baseline

    # In CI: only new findings fail the build
    vendor/bin/typo3 translations:orphans my_extension --baseline --fail-on=any

See the :ref:`baseline workflow <usage-orphans-baseline>` for the file format
and stale-entry handling.

GitHub Actions
==============

..  code-block:: yaml
    :caption: .github/workflows/translations.yml

    name: Translations
    on:
      push:
        branches: ['**']
      pull_request:

    jobs:
      validate:
        runs-on: ubuntu-latest
        steps:
          - uses: actions/checkout@v4
          - uses: shivammathur/setup-php@v2
            with:
              php-version: '8.3'
              tools: composer:v2
          - run: composer install --no-progress
          - run: vendor/bin/typo3 translations:validate --vendor=my_vendor --fail-on=warning --format=github
          - run: vendor/bin/typo3 translations:orphans --vendor=my_vendor --include-missing --fail-on=any --format=github

Replace ``--vendor=my_vendor`` with a comma-separated list
(``--vendor=acme,my_vendor``) or list extension keys explicitly
(``translations:validate ext_a ext_b ext_c``).

GitLab CI
=========

..  code-block:: yaml
    :caption: .gitlab-ci.yml

    translations:
      image: php:8.3-cli
      stage: test
      before_script:
        - apt-get update && apt-get install -y unzip git
        - curl -sS https://getcomposer.org/installer | php
        - php composer.phar install --no-progress
      script:
        - vendor/bin/typo3 translations:validate --vendor=my_vendor --fail-on=warning
        - vendor/bin/typo3 translations:orphans --vendor=my_vendor --include-missing --fail-on=any
