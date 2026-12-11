<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

return [
    // Matched literally against the actual entry names, so the casing has to
    // be this repository's — `tests`/`.build` would never match `Tests`/`.Build`
    // and would ship two full TYPO3 installations plus every dev dependency.
    'directories' => [
        '.Build',
        '.claude',
        '.ddev',
        '.git',
        '.github',
        '.idea',
        'bin',
        'build',
        'node_modules',
        'public',
        'tailor-version-artefact',
        'tailor-version-upload',
        'Tests',
        'var',
        'vendor',
    ],
    'files' => [
        'CODE_OF_CONDUCT.md',
        'CODEOWNERS',
        'composer.lock',
        'composer-require-checker.json',
        'CONTRIBUTING.md',
        'DEVELOPMENT.md',
        'docker-compose.yml',
        '.DS_Store',
        '.editorconfig',
        '.env',
        '.gitattributes',
        '.gitignore',
        'package.json',
        'package-lock.json',
        'packaging_exclude.php',
        '.php-cs-fixer.cache',
        '.php-cs-fixer.php',
        'phpstan.neon',
        'phpstan-baseline.neon',
        'phpunit.xml',
        'phpunit-functional.xml',
        'rector.php',
        'renovate.json',
        'SECURITY.md',
        'typo3-vendor-bundler.yaml',
        'version-bumper.yaml',
    ],
];
