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

namespace KonradMichalik\Typo3TranslationValidator\Service;

use KonradMichalik\Typo3TranslationValidator\Utility\StringUtility;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function is_string;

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
     * and an empty list when discovery yielded no candidates (caller decides
     * whether that's success or a warning).
     *
     * @return list<string>|null
     */
    public function select(InputInterface $input, SymfonyStyle $io): ?array
    {
        $extension = $input->getArgument('extension');
        $all = (bool) $input->getOption('all');
        $include = (string) ($input->getOption('include') ?? '');

        if ($all && null !== $extension) {
            $io->error('Cannot combine the "extension" argument with --all.');

            return null;
        }

        if ('' !== $include) {
            return StringUtility::splitCsv($include);
        }

        if ($all) {
            $extensions = array_keys($this->discovery->findOwnExtensions(
                $this->resolveVendorFilter((string) ($input->getOption('vendor') ?? '')),
            ));
            sort($extensions);

            return $extensions;
        }

        if (!is_string($extension) || '' === $extension) {
            $io->error('No extension specified. Pass an extension key, use --all or --include.');

            return null;
        }

        return [$extension];
    }

    /**
     * @return list<string>
     */
    private function resolveVendorFilter(string $vendor): array
    {
        if ('' !== $vendor) {
            return StringUtility::splitCsv($vendor);
        }

        $detected = $this->discovery->detectDefaultVendor();

        return null !== $detected ? [$detected] : [];
    }
}
