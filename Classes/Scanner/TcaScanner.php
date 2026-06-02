<?php

declare(strict_types=1);

/*
 * This file is part of the "translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3TranslationValidator\Scanner;

use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;

use function is_array;
use function strlen;

/**
 * TcaScanner.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class TcaScanner extends AbstractScanner
{
    private const TCA_RELATIVE_PATH = 'Configuration/TCA';
    private const LLL_PREFIX = 'LLL:EXT:';

    public function scan(string $extensionKey, string $extensionPath): array
    {
        $extensionRoot = $this->normalizeExtensionRoot($extensionPath);

        $occurrences = [];
        foreach ($this->findFiles($extensionRoot.'/'.self::TCA_RELATIVE_PATH, ['php']) as $file) {
            $relativePath = $this->relativePath($extensionRoot, $file->getRealPath());
            foreach ($this->extractReferences($file->getRealPath()) as [$key, $line]) {
                $occurrences[] = new ReferenceOccurrence($key, $relativePath, $line);
            }
        }

        return $occurrences;
    }

    /**
     * @return iterable<array{0: string, 1: int}>
     */
    private function extractReferences(string $filePath): iterable
    {
        $content = @file_get_contents($filePath);
        if (false === $content) {
            return;
        }

        foreach (token_get_all($content) as $token) {
            if (!is_array($token)) {
                continue;
            }
            if (\T_CONSTANT_ENCAPSED_STRING !== $token[0]) {
                continue;
            }

            $value = $this->unquoteStringLiteral($token[1]);
            if (null === $value) {
                continue;
            }
            if (str_starts_with($value, self::LLL_PREFIX)) {
                yield [$value, $token[2]];
            }
        }
    }

    private function unquoteStringLiteral(string $raw): ?string
    {
        if (strlen($raw) < 2) {
            return null;
        }

        $quote = $raw[0];
        $inner = substr($raw, 1, -1);

        return match ($quote) {
            "'" => str_replace(['\\\\', "\\'"], ['\\', "'"], $inner),
            '"' => stripcslashes($inner),
            default => null,
        };
    }
}
