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
        $finder = (new Finder())
            ->files()
            ->in($languageDir)
            ->depth(0)
            ->name('*.xlf')
            ->name('*.xliff')
        ;

        foreach ($finder as $file) {
            if ($this->isTranslationVariant($file->getFilename())) {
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
                    $file->getFilename(),
                    $key,
                );
            }
        }

        return $keys;
    }

    /**
     * Recognises BCP-47 language tags in front of the actual filename, matching
     * the convention documented in the
     * {@link https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Localization/XliffFormat.html TYPO3 XLIFF format reference}.
     *
     * Matches `de.`, `eng.` (ISO 639-3), `de-CH.`, `pt-br.`, `zh-Hant.` and
     * chained tags such as `de-Latn-DE.`. Underscores are also accepted because
     * TYPO3 occasionally normalises tags that way internally.
     */
    private function isTranslationVariant(string $filename): bool
    {
        return 1 === preg_match('/^[a-z]{2,3}(?:[-_][a-zA-Z0-9]{2,8})*\./i', $filename);
    }
}
