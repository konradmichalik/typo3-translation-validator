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

use InvalidArgumentException;
use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;
use MoveElevator\ComposerTranslationValidator\Parser\XliffParser;
use Psr\Log\{LoggerInterface, NullLogger};
use Symfony\Component\Finder\Finder;

use function sprintf;

/**
 * DefinedKeyCollector.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class DefinedKeyCollector
{
    private const LANGUAGE_RELATIVE_PATH = 'Resources/Private/Language';

    public function __construct(
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    /**
     * @return list<string> fully-qualified `LLL:EXT:<ext>/Resources/Private/Language/<file>.xlf:<key>` strings
     */
    public function collect(string $extensionKey, string $extensionPath): array
    {
        $languageDir = rtrim($extensionPath, '/').'/'.self::LANGUAGE_RELATIVE_PATH;
        if (!is_dir($languageDir)) {
            return [];
        }

        $keys = [];
        // No depth limit: extensions may organise language files into
        // subdirectories (e.g. friendsoftypo3/tt-address ships `db/` and
        // `ff/` folders under `Resources/Private/Language/`). TYPO3's
        // `LLL:EXT:` resolution is path-based and handles this fine, so the
        // collector must not silently drop these files.
        $finder = (new Finder())
            ->files()
            ->in($languageDir)
            ->name('*.xlf')
            ->name('*.xliff')
            ->sortByName()
        ;

        foreach ($finder as $file) {
            if (LllPath::isLanguageVariantFilename($file->getFilename())) {
                continue;
            }

            try {
                $parser = new XliffParser($file->getRealPath());
            } catch (InvalidArgumentException $exception) {
                $this->logger->notice(sprintf('Skipping unparsable XLIFF file %s: %s', $file->getRealPath(), $exception->getMessage()));
                continue;
            }

            foreach ($parser->extractKeys() ?? [] as $key) {
                $keys[] = sprintf(
                    'LLL:EXT:%s/%s/%s:%s',
                    $extensionKey,
                    self::LANGUAGE_RELATIVE_PATH,
                    $file->getRelativePathname(),
                    $key,
                );
            }
        }

        return $keys;
    }
}
