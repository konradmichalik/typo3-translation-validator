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

namespace KonradMichalik\Typo3TranslationValidator\Result;

/**
 * OrphanResult.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class OrphanResult
{
    public function __construct(
        public string $key,
        /**
         * Dynamic-key construction sites whose static prefix matches this
         * orphan's key — a hint that this may be a false positive from a
         * runtime-assembled reference rather than a genuinely dead key.
         *
         * @var list<DynamicReferenceCandidate>
         */
        public array $dynamicCandidates = [],
    ) {}
}
