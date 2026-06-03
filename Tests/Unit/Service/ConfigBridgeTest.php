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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Service;

use KonradMichalik\Typo3TranslationValidator\Service\{ConfigBridge, ExtensionConfigLoader, ExtensionPathResolver};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\InputInterface;

/**
 * ConfigBridgeTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ConfigBridgeTest extends TestCase
{
    private string $extPath;
    private ConfigBridge $bridge;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-test-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Resources/Private/Language', 0o775, true);

        $resolver = $this->createConfiguredMock(ExtensionPathResolver::class, [
            'resolve' => $this->extPath,
            'getLanguageDirectory' => $this->extPath.'/Resources/Private/Language',
        ]);

        $this->bridge = new ConfigBridge($resolver, new ExtensionConfigLoader());
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testBuildsConfigWithDefaultsFromInput(): void
    {
        $input = $this->createInputMock([
            'strict' => false,
            'format' => 'cli',
            'only' => null,
            'skip' => null,
            'exclude' => null,
        ]);

        $config = $this->bridge->buildConfig('my_ext', $input);

        self::assertSame([$this->extPath.'/Resources/Private/Language'], $config->getPaths());
        self::assertFalse($config->getStrict());
        self::assertSame('cli', $config->getFormat());
        self::assertSame([], $config->getOnly());
    }

    public function testPassesStrictAndFormatFromInput(): void
    {
        $input = $this->createInputMock([
            'strict' => true,
            'format' => 'github',
            'only' => null,
            'skip' => null,
            'exclude' => null,
        ]);

        $config = $this->bridge->buildConfig('my_ext', $input);

        self::assertTrue($config->getStrict());
        self::assertSame('github', $config->getFormat());
    }

    public function testParsesCommaSeparatedOnlyAndSkip(): void
    {
        $input = $this->createInputMock([
            'strict' => false,
            'format' => 'cli',
            'only' => 'Vendor\Foo, Vendor\Bar',
            'skip' => 'Vendor\Baz',
            'exclude' => null,
        ]);

        $config = $this->bridge->buildConfig('my_ext', $input);

        self::assertSame(['Vendor\Foo', 'Vendor\Bar'], $config->getOnly());
        self::assertSame(['Vendor\Baz'], $config->getSkip());
    }

    public function testLoadsValidatorSettingsFromPerExtensionConfig(): void
    {
        mkdir($this->extPath.'/Configuration', 0o775, true);
        file_put_contents(
            $this->extPath.'/Configuration/TranslationValidator.yaml',
            "validate:\n  validators:\n    KeyCountValidator:\n      threshold: 500\n",
        );

        $input = $this->createInputMock([
            'strict' => false,
            'format' => 'cli',
            'only' => null,
            'skip' => null,
            'exclude' => null,
        ]);

        $config = $this->bridge->buildConfig('my_ext', $input);

        self::assertSame(['threshold' => 500], $config->getValidatorSettings('KeyCountValidator'));
    }

    public function testFallsBackToYamlOnlySkipExcludeWhenCliFlagsEmpty(): void
    {
        mkdir($this->extPath.'/Configuration', 0o775, true);
        file_put_contents(
            $this->extPath.'/Configuration/TranslationValidator.yaml',
            <<<'YAML'
validate:
  only:
    - Vendor\OnlyA
    - Vendor\OnlyB
  skip:
    - Vendor\Skipped
  exclude:
    - "**/backup/**"
    - "**/*.bak"
YAML,
        );

        $input = $this->createInputMock([
            'strict' => false,
            'format' => 'cli',
            'only' => null,
            'skip' => null,
            'exclude' => null,
        ]);

        $config = $this->bridge->buildConfig('my_ext', $input);

        self::assertSame(['Vendor\OnlyA', 'Vendor\OnlyB'], $config->getOnly());
        self::assertSame(['Vendor\Skipped'], $config->getSkip());
        self::assertSame(['**/backup/**', '**/*.bak'], $config->getExclude());
    }

    public function testCliOptionsOverrideYamlLists(): void
    {
        mkdir($this->extPath.'/Configuration', 0o775, true);
        file_put_contents(
            $this->extPath.'/Configuration/TranslationValidator.yaml',
            <<<'YAML'
validate:
  only:
    - Vendor\YamlOnly
  exclude:
    - "**/yaml-pattern"
YAML,
        );

        $input = $this->createInputMock([
            'strict' => false,
            'format' => 'cli',
            'only' => 'Vendor\CliOnly',
            'skip' => null,
            'exclude' => '**/cli-pattern',
        ]);

        $config = $this->bridge->buildConfig('my_ext', $input);

        // CLI wins for both
        self::assertSame(['Vendor\CliOnly'], $config->getOnly());
        self::assertSame(['**/cli-pattern'], $config->getExclude());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function createInputMock(array $options): InputInterface
    {
        $input = $this->createMock(InputInterface::class);
        $input
            ->method('getOption')
            ->willReturnCallback(static fn (string $name) => $options[$name] ?? null);

        return $input;
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if (false === $items) {
            return;
        }

        foreach ($items as $item) {
            if ('.' === $item || '..' === $item) {
                continue;
            }

            $full = $path.'/'.$item;
            if (is_dir($full)) {
                $this->removeDirectory($full);
            } else {
                unlink($full);
            }
        }

        rmdir($path);
    }
}
