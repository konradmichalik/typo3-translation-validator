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
 * ReferenceOccurrence.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class ReferenceOccurrence
{
    public function __construct(
        public string $key,
        public string $file,
        public int $line,
        /**
         * True when the reference carries an explicit fallback (e.g. a Fluid
         * `f:translate` `default` argument) or names a key a framework reads
         * only if it exists (the conventional keys of a backend module label
         * file). Such references cannot fail at runtime, so an undefined key
         * behind them is intentional rather than a missing reference.
         */
        public bool $hasDefault = false,
        /**
         * True when the reference comes from a `translate` ViewHelper that is not
         * the core `f:` one (e.g. `{freeCap:translate(...)}`). It resolves by its
         * own rules, so an undefined key is no evidence of a missing reference.
         */
        public bool $foreignViewHelper = false,
    ) {}
}
