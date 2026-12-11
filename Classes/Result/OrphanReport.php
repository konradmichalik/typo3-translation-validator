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
 * OrphanReport.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class OrphanReport
{
    /**
     * @param list<OrphanResult>           $orphans
     * @param list<MissingReferenceResult> $missingReferences
     * @param string                       $pathPrefix        the extension root relative to the
     *                                                        working directory (with trailing slash),
     *                                                        or `''` when the extension *is* the
     *                                                        working directory. File paths inside the
     *                                                        report are extension-relative; renderers
     *                                                        that must address files from the process
     *                                                        working directory — GitHub Actions
     *                                                        annotations — prepend this prefix
     */
    public function __construct(
        public string $extensionKey,
        public int $totalDefined,
        public int $totalReferenced,
        public array $orphans,
        public array $missingReferences = [],
        public ?ReportStats $stats = null,
        public string $pathPrefix = '',
    ) {}

    public function hasOrphans(): bool
    {
        return [] !== $this->orphans;
    }

    public function uncertainOrphanCount(): int
    {
        return count(array_filter($this->orphans, static fn (OrphanResult $orphan): bool => $orphan->isUncertain()));
    }

    public function unusedOrphanCount(): int
    {
        return count($this->orphans) - $this->uncertainOrphanCount();
    }

    public function hasMissingReferences(): bool
    {
        return [] !== $this->missingReferences;
    }
}
