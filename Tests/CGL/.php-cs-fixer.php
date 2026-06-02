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

use KonradMichalik\PhpCsFixerPreset\Config;
use KonradMichalik\PhpCsFixerPreset\Rules\Header;
use KonradMichalik\PhpCsFixerPreset\Rules\Set\RuleSet;
use KonradMichalik\PhpDocBlockHeaderFixer\Generators\DocBlockHeader;
use KonradMichalik\PhpDocBlockHeaderFixer\Rules\DocBlockHeaderFixer;
use Symfony\Component\Finder\Finder;

$rootPath = dirname(__DIR__, 2);

return Config::create()
    ->registerCustomFixers([
        new DocBlockHeaderFixer(),
    ])
    ->withRule(
        Header::fromComposer($rootPath.'/composer.json'),
    )
    ->withRule(
        RuleSet::fromArray(
            DocBlockHeader::fromComposer($rootPath.'/composer.json')->__toArray(),
        ),
    )
    ->withFinder(
        static fn (Finder $finder) => $finder
            ->in($rootPath)
            ->exclude(['.ddev', '.Build', '.idea', '.claude', 'public', 'var', 'vendor', 'Tests/CGL/vendor'])
            ->notPath(['ext_emconf.php']),
    )
;
