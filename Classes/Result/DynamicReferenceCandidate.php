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
 * DynamicReferenceCandidate.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class DynamicReferenceCandidate
{
    public function __construct(
        /**
         * Bare-key prefix a scanner could resolve up to before giving up on a
         * runtime-assembled or variable-driven key, e.g. `history.record.` from
         * `'history.record.'.$actiontype` or `comment.actions.` from
         * `comment.actions.{status}.title`.
         */
        public string $staticPrefix,
        public string $file,
        public int $line,
    ) {}
}
