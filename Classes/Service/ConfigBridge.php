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
use MoveElevator\ComposerTranslationValidator\Config\TranslationValidatorConfig;
use Symfony\Component\Console\Input\InputInterface;

use function is_array;
use function is_string;

/**
 * ConfigBridge.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class ConfigBridge
{
    public function __construct(
        private ExtensionPathResolver $pathResolver,
        private ExtensionConfigLoader $configLoader,
    ) {}

    public function buildConfig(string $extensionKey, InputInterface $input): TranslationValidatorConfig
    {
        $extPath = $this->pathResolver->resolve($extensionKey);
        $perExtConfig = $this->configLoader->load($extPath);
        $validateConfig = is_array($perExtConfig['validate'] ?? null) ? $perExtConfig['validate'] : [];

        $config = (new TranslationValidatorConfig())
            ->setPaths([$this->pathResolver->getLanguageDirectory($extensionKey)])
            ->setStrict((bool) $input->getOption('strict'))
            ->setFormat((string) ($input->getOption('format') ?? 'cli'));

        $only = $this->resolveList($input->getOption('only'), $validateConfig['only'] ?? null);
        if ([] !== $only) {
            $config->setOnly($only);
        }

        $skip = $this->resolveList($input->getOption('skip'), $validateConfig['skip'] ?? null);
        if ([] !== $skip) {
            $config->setSkip($skip);
        }

        $exclude = $this->resolveList($input->getOption('exclude'), $validateConfig['exclude'] ?? null);
        if ([] !== $exclude) {
            $config->setExclude($exclude);
        }

        $validatorSettings = $validateConfig['validators'] ?? null;
        if (is_array($validatorSettings)) {
            /* @var array<string, array<string, mixed>> $validatorSettings */
            $config->setValidatorSettings($validatorSettings);
        }

        return $config;
    }

    /**
     * CLI flag wins; YAML list is the fallback; empty otherwise.
     *
     * @return list<string>
     */
    private function resolveList(mixed $cliValue, mixed $yamlValue): array
    {
        $fromCli = StringUtility::splitCsv((string) ($cliValue ?? ''));
        if ([] !== $fromCli) {
            return $fromCli;
        }

        if (!is_array($yamlValue)) {
            return [];
        }

        $result = [];
        foreach ($yamlValue as $item) {
            if (is_string($item) && '' !== $item) {
                $result[] = $item;
            }
        }

        return $result;
    }
}
