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

use KonradMichalik\Typo3TranslationValidator\Service\ExtensionConfigLoader;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * ExtensionConfigLoaderTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ExtensionConfigLoaderTest extends TestCase
{
    private string $sandbox;

    private ExtensionConfigLoader $loader;

    protected function setUp(): void
    {
        $this->sandbox = sys_get_temp_dir().'/typo3_translation_validator_cfg_'.bin2hex(random_bytes(8));
        mkdir($this->sandbox.'/Configuration', 0o777, true);
        $this->loader = new ExtensionConfigLoader();
    }

    protected function tearDown(): void
    {
        @unlink($this->sandbox.'/Configuration/TranslationValidator.yaml');
        @rmdir($this->sandbox.'/Configuration');
        @rmdir($this->sandbox);
    }

    public function testParsesTheFileOnlyOncePerUnchangedPath(): void
    {
        $file = $this->sandbox.'/Configuration/TranslationValidator.yaml';
        file_put_contents($file, "orphans:\n  suppressions: ['a.*']\n");
        $messages = [];
        $loader = new ExtensionConfigLoader(new class($messages) extends AbstractLogger {
            /**
             * @param list<string> $messages
             */
            public function __construct(private array &$messages) {}

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        });

        // Unparsable: every parse would log a warning, a cached result logs one.
        file_put_contents($file, "orphans: [unclosed\n");
        $loader->loadSuppressions($this->sandbox);
        $loader->loadTranslationHelperMethods($this->sandbox);
        $loader->loadIgnorePaths($this->sandbox);

        self::assertCount(1, $messages);
    }

    public function testReloadsWhenTheFileChanges(): void
    {
        $file = $this->sandbox.'/Configuration/TranslationValidator.yaml';
        file_put_contents($file, "orphans:\n  suppressions: ['a.*']\n");
        self::assertSame(['a.*'], $this->loader->loadSuppressions($this->sandbox));

        file_put_contents($file, "orphans:\n  suppressions: ['b.*', 'c.*']\n");

        self::assertSame(['b.*', 'c.*'], $this->loader->loadSuppressions($this->sandbox));
    }

    public function testReturnsEmptyArrayWhenConfigFileMissing(): void
    {
        self::assertSame([], $this->loader->load($this->sandbox));
    }

    public function testParsesYamlContentsIntoArray(): void
    {
        $this->writeConfig("foo: bar\nlist:\n  - a\n  - b\n");

        self::assertSame(['foo' => 'bar', 'list' => ['a', 'b']], $this->loader->load($this->sandbox));
    }

    public function testReturnsEmptyArrayForNonAssociativeYamlScalar(): void
    {
        $this->writeConfig("just-a-string\n");

        self::assertSame([], $this->loader->load($this->sandbox));
    }

    public function testLoadSuppressionsReturnsEmptyListWhenKeyMissing(): void
    {
        $this->writeConfig("foo: bar\n");

        self::assertSame([], $this->loader->loadSuppressions($this->sandbox));
    }

    public function testLoadSuppressionsFiltersNonStringEntries(): void
    {
        $this->writeConfig("orphans:\n  suppressions:\n    - 'form.error.*'\n    - ''\n    - 42\n    - 'plugin.tx_myext.*'\n");

        self::assertSame(
            ['form.error.*', 'plugin.tx_myext.*'],
            $this->loader->loadSuppressions($this->sandbox),
        );
    }

    public function testLoadSuppressionsReturnsEmptyListWhenValueIsNotArray(): void
    {
        $this->writeConfig("orphans:\n  suppressions: 'not-a-list'\n");

        self::assertSame([], $this->loader->loadSuppressions($this->sandbox));
    }

    public function testLoadBaselinePathReturnsNullWhenNotConfigured(): void
    {
        $this->writeConfig("orphans:\n  suppressions:\n    - 'foo.*'\n");

        self::assertNull($this->loader->loadBaselinePath($this->sandbox));
    }

    public function testLoadBaselinePathReturnsConfiguredRelativePath(): void
    {
        $this->writeConfig("orphans:\n  baseline: 'Tests/translation-baseline.json'\n");

        self::assertSame('Tests/translation-baseline.json', $this->loader->loadBaselinePath($this->sandbox));
    }

    public function testLoadBaselinePathReturnsNullForNonStringValue(): void
    {
        $this->writeConfig("orphans:\n  baseline:\n    - 'a'\n");

        self::assertNull($this->loader->loadBaselinePath($this->sandbox));
    }

    public function testDegradesToAnEmptyConfigurationForUnparsableYaml(): void
    {
        // One broken settings file in one package must not abort a --vendor
        // sweep across every other package.
        $this->writeConfig("orphans:\n  suppressions:\n  - 'unclosed\n\tbad: tab\n");

        self::assertSame([], $this->loader->load($this->sandbox));
        self::assertSame([], $this->loader->loadSuppressions($this->sandbox));
    }

    public function testDegradesToAnEmptyConfigurationForCustomYamlTags(): void
    {
        $this->writeConfig("orphans:\n  baseline: !evil payload\n");

        self::assertSame([], $this->loader->load($this->sandbox));
    }

    public function testIgnoresAnOversizedConfigurationFile(): void
    {
        // A 250-byte alias bomb expands to hundreds of megabytes; the size cap
        // stops the parse before the memory limit turns into a fatal error.
        $this->writeConfig("orphans:\n  suppressions:\n".str_repeat("    - 'x'\n", 8000));

        self::assertSame([], $this->loader->load($this->sandbox));
    }

    private function writeConfig(string $contents): void
    {
        file_put_contents($this->sandbox.'/Configuration/TranslationValidator.yaml', $contents);
    }
}
