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
 * Baseline.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class Baseline
{
    /** @var array<string, true> */
    private array $orphanLookup;

    /** @var array<string, true> */
    private array $missingLookup;

    /**
     * @param list<string>                           $orphanKeys        full LLL paths
     * @param list<array{key: string, file: string}> $missingReferences key + relative source file (line-independent)
     */
    public function __construct(
        public array $orphanKeys = [],
        public array $missingReferences = [],
    ) {
        $orphanLookup = [];
        foreach ($orphanKeys as $key) {
            $orphanLookup[$key] = true;
        }
        $this->orphanLookup = $orphanLookup;

        $missingLookup = [];
        foreach ($missingReferences as $reference) {
            $missingLookup[self::missingIdentity($reference['key'], $reference['file'])] = true;
        }
        $this->missingLookup = $missingLookup;
    }

    public function isEmpty(): bool
    {
        return [] === $this->orphanKeys && [] === $this->missingReferences;
    }

    public function containsOrphan(string $key): bool
    {
        return isset($this->orphanLookup[$key]);
    }

    public function containsMissingReference(string $key, string $file): bool
    {
        return isset($this->missingLookup[self::missingIdentity($key, $file)]);
    }

    private static function missingIdentity(string $key, string $file): string
    {
        return $key."\0".$file;
    }
}
