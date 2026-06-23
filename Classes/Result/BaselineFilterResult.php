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

use function count;

/**
 * BaselineFilterResult.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class BaselineFilterResult
{
    /**
     * @param OrphanReport                           $report                 report reduced to findings not in the baseline
     * @param list<string>                           $staleOrphanKeys        baselined orphans no longer detected
     * @param list<array{key: string, file: string}> $staleMissingReferences baselined missing refs no longer detected
     */
    public function __construct(
        public OrphanReport $report,
        public array $staleOrphanKeys,
        public array $staleMissingReferences,
    ) {}

    public function staleCount(): int
    {
        return count($this->staleOrphanKeys) + count($this->staleMissingReferences);
    }
}
