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

namespace KonradMichalik\Typo3TranslationValidator\Scanner;

use KonradMichalik\Typo3TranslationValidator\Result\DynamicReferenceCandidate;

/**
 * DynamicCandidateProviderInterface.
 *
 * Not part of the public API: the way dynamic-key candidates are collected may change
 * between releases. Custom scanners implement {@see ScannerInterface} only.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
interface DynamicCandidateProviderInterface
{
    /**
     * @return list<DynamicReferenceCandidate>
     */
    public function scanDynamicCandidates(string $extensionKey, string $extensionPath): array;
}
