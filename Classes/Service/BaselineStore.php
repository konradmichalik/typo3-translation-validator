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

namespace KonradMichalik\Typo3TranslationValidator\Service;

use JsonException;
use KonradMichalik\Typo3TranslationValidator\Result\{Baseline, OrphanReport};
use RuntimeException;

use function dirname;
use function is_array;
use function is_string;
use function sprintf;

/**
 * BaselineStore.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class BaselineStore
{
    public function load(string $path): ?Baseline
    {
        if (!is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if (false === $raw) {
            throw new RuntimeException(sprintf('Baseline file "%s" is not readable.', $path), 1673989880);
        }

        try {
            $data = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(sprintf('Baseline file "%s" is not valid JSON: %s', $path, $exception->getMessage()), 1553291005, $exception);
        }

        if (!is_array($data)) {
            throw new RuntimeException(sprintf('Baseline file "%s" does not contain a JSON object.', $path), 1788928389);
        }

        return new Baseline(
            $this->parseOrphans($data['orphans'] ?? null),
            $this->parseMissingReferences($data['missingReferences'] ?? null),
        );
    }

    public function write(string $path, OrphanReport $report, string $generatedAt): void
    {
        $orphans = array_map(static fn ($orphan): string => $orphan->key, $report->orphans);
        sort($orphans);

        $payload = [
            'generatedAt' => $generatedAt,
            'orphans' => $orphans,
            'missingReferences' => $this->flattenMissingReferences($report),
        ];

        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create baseline directory "%s".', $directory), 1258849509);
        }

        // Keys originate in third-party XLIFF and PHP sources, so an invalid
        // UTF-8 byte must not abort the write with a JsonException.
        $json = json_encode($payload, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR);

        // A package can ship its baseline path as a symlink; file_put_contents
        // would follow it and write outside the extension.
        if (is_link($path)) {
            throw new RuntimeException(sprintf('Baseline path "%s" is a symbolic link; refusing to write through it.', $path), 1261255230);
        }

        if (false === @file_put_contents($path, $json."\n")) {
            throw new RuntimeException(sprintf('Unable to write baseline file "%s".', $path), 1054163927);
        }
    }

    /**
     * The baseline is line-independent, so each key/file pair is recorded once.
     * Sorted so the committed file diffs cleanly between runs.
     *
     * @return list<array{key: string, file: string}>
     */
    private function flattenMissingReferences(OrphanReport $report): array
    {
        $missing = [];
        $seen = [];
        foreach ($report->missingReferences as $result) {
            foreach ($result->occurrences as $occurrence) {
                $identity = $result->key."\0".$occurrence->file;
                if (isset($seen[$identity])) {
                    continue;
                }
                $seen[$identity] = true;
                $missing[] = ['key' => $result->key, 'file' => $occurrence->file];
            }
        }
        usort($missing, static fn (array $a, array $b): int => [$a['key'], $a['file']] <=> [$b['key'], $b['file']]);

        return $missing;
    }

    /**
     * @return list<string>
     */
    private function parseOrphans(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $orphans = [];
        foreach ($value as $entry) {
            if (is_string($entry) && '' !== $entry) {
                $orphans[] = $entry;
            }
        }

        return $orphans;
    }

    /**
     * @return list<array{key: string, file: string}>
     */
    private function parseMissingReferences(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $references = [];
        foreach ($value as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $key = $entry['key'] ?? null;
            $file = $entry['file'] ?? null;
            if (is_string($key) && '' !== $key && is_string($file) && '' !== $file) {
                $references[] = ['key' => $key, 'file' => $file];
            }
        }

        return $references;
    }
}
