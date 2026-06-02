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

defined('TYPO3') || exit;

$GLOBALS['TCA']['tt_content']['types']['translation_test_demo'] = [
    'showitem' => 'header, bodytext',
    'columnsOverrides' => [
        'header' => [
            'label' => 'LLL:EXT:translation_test/Resources/Private/Language/locallang_orphans.xlf:referenced.tca.label',
            'description' => 'LLL:EXT:translation_test/Resources/Private/Language/locallang_orphans.xlf:referenced.tca.description',
        ],
    ],
];
