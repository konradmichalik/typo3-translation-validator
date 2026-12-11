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
use Symfony\Component\Finder\{Finder, SplFileInfo};

use function sprintf;

/**
 * DefinedKeyCollector.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class DefinedKeyCollector
{
    /**
     * Where TYPO3 looks for label files, which file names count there and at
     * which depth. Set labels only live in `Configuration/Sets/<Name>/labels.xlf`.
     */
    private const LABEL_SOURCES = [
        'Resources/Private/Language' => [['*.xlf', '*.xliff'], '>= 0'],
        'Configuration/Sets' => [['labels.xlf'], '== 1'],
    ];

    public function __construct(
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    /**
     * @return list<string> fully-qualified `LLL:EXT:<ext>/<path>/<file>.xlf:<key>` strings
     */
    public function collect(string $extensionKey, string $extensionPath): array
    {
        $keys = [];
        foreach (self::LABEL_SOURCES as $relativeDir => [$names, $depth]) {
            $directory = rtrim($extensionPath, '/').'/'.$relativeDir;
            if (!is_dir($directory)) {
                continue;
            }

            // No depth limit: extensions may organise language files into
            // subdirectories (e.g. friendsoftypo3/tt-address ships `db/` and
            // `ff/` folders under `Resources/Private/Language/`). TYPO3's
            // `LLL:EXT:` resolution is path-based and handles this fine, so the
            // collector must not silently drop these files.
            $finder = (new Finder())
                ->files()
                ->in($directory)
                ->depth($depth)
                ->name($names)
                ->sortByName()
            ;

            foreach ($finder as $file) {
                foreach ($this->keysOf($file) as $key) {
                    $keys[] = sprintf('LLL:EXT:%s/%s/%s:%s', $extensionKey, $relativeDir, $file->getRelativePathname(), $key);
                }
            }
        }

        return $keys;
    }

    /**
     * @return list<string>
     */
    private function keysOf(SplFileInfo $file): array
    {
        if (LllPath::isLanguageVariantFilename($file->getFilename())) {
            return [];
        }

        try {
            return array_values((new XliffParser($file->getRealPath()))->extractKeys() ?? []);
        } catch (InvalidArgumentException $exception) {
            $this->logger->notice(sprintf('Skipping unparsable XLIFF file %s: %s', $file->getRealPath(), $exception->getMessage()));

            return [];
        }
    }
}
