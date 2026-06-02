# Contributing

Thank you for considering contributing to this project! Every contribution is welcome and helps improve the quality of the project.

## Preparation

```bash
git clone https://github.com/konradmichalik/typo3-translation-validator.git
cd typo3-translation-validator
composer install
```

## Run linters

```bash
# All linters
composer cgl lint

# Specific linters
composer cgl lint:composer
composer cgl lint:editorconfig
composer cgl lint:php

# Fix all CGL issues
composer cgl fix

# Fix specific CGL issues
composer cgl fix:composer
composer cgl fix:editorconfig
composer cgl fix:php
```

## Run static code analysis

```bash
composer cgl sca
composer cgl sca:php
```

## Run tests

```bash
# All tests
composer test

# All tests with code coverage
composer test:coverage
```

## Submit a pull request

After completing your work, **open a pull request** and provide a description of your changes. Ideally, your PR should reference an issue that explains the problem you are addressing.

All code quality tools run automatically on every pull request. See the [workflows][1] for details.

[1]: .github/workflows
