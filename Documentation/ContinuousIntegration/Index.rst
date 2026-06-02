..  include:: /Includes.rst.txt

..  _ci:

======================
Continuous Integration
======================

The extension ships with three CLI output formats designed for CI use:

*   ``cli`` — human-readable tables (default)
*   ``json`` — machine-parseable output for custom integrations
*   ``github`` — GitHub Actions ``::error`` / ``::warning`` annotations

Use ``--fail-on=warning`` (or the equivalent ``--strict``) to fail the build on warnings.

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
          - run: vendor/bin/typo3 translations:validate --all --fail-on=warning --format=github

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
        - vendor/bin/typo3 translations:validate --all --fail-on=warning
