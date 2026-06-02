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

use KonradMichalik\Typo3TranslationValidator\Utility\StringUtility;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_array;
use function is_string;
use function sprintf;

/**
 * ExtensionTargetSelector.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class ExtensionTargetSelector
{
    public function __construct(
        private ExtensionDiscoveryService $discovery,
    ) {}

    /**
     * Resolves the list of extension keys a command should operate on.
     *
     * Returns `null` on a configuration error (already reported through `$io`)
     * and an empty list when discovery yielded no candidates.
     *
     * @return list<string>|null
     */
    public function select(InputInterface $input, SymfonyStyle $io): ?array
    {
        $extensions = $this->normalizeArgument($input->getArgument('extensions'));
        $vendor = (string) ($input->getOption('vendor') ?? '');

        if ([] !== $extensions && '' !== $vendor) {
            $io->error('Cannot combine extension keys with --vendor. Use one or the other.');

            return null;
        }

        if ('' !== $vendor) {
            $found = array_keys($this->discovery->findOwnExtensions(StringUtility::splitCsv($vendor)));
            sort($found);

            if ([] === $found) {
                $io->warning(sprintf('No extensions found for vendor filter "%s".', $vendor));
            }

            return $found;
        }

        if ([] === $extensions) {
            $io->error('No extension specified. Pass one or more extension keys, or use --vendor=…');

            return null;
        }

        return $extensions;
    }

    /**
     * @return list<string>
     */
    private function normalizeArgument(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (is_string($item) && '' !== $item) {
                $result[] = $item;
            }
        }

        return $result;
    }
}
