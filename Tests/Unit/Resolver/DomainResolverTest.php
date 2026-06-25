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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Resolver;

use KonradMichalik\Typo3TranslationValidator\Resolver\DomainResolver;
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionConfigLoader;
use PHPUnit\Framework\TestCase;

/**
 * DomainResolverTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DomainResolverTest extends TestCase
{
    private string $extPath;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-domain-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Resources/Private/Language', 0o775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsNullForMalformedDomain(): void
    {
        $resolver = new DomainResolver(new ExtensionConfigLoader());

        self::assertNull($resolver->resolveToLll('no_dot', 'foo', $this->extPath));
        self::assertNull($resolver->resolveToLll('too.many.dots', 'foo', $this->extPath));
    }

    public function testDefaultSchemeProducesLocallangPrefixFilename(): void
    {
        // No yaml, no filesystem hints → default locallang_prefix
        $resolver = new DomainResolver(new ExtensionConfigLoader());

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_messages.xlf:hello',
            $resolver->resolveToLll('my_ext.messages', 'hello', $this->extPath),
        );
    }

    public function testExplicitDirectSchemeFromYamlOverridesAutoDetection(): void
    {
        mkdir($this->extPath.'/Configuration', 0o775, true);
        file_put_contents(
            $this->extPath.'/Configuration/TranslationValidator.yaml',
            "orphans:\n  domainNamingScheme: direct\n",
        );

        $resolver = new DomainResolver(new ExtensionConfigLoader());

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/messages.xlf:hello',
            $resolver->resolveToLll('my_ext.messages', 'hello', $this->extPath),
        );
    }

    public function testAutoDetectsLocallangPrefixSchemeFromFilesystem(): void
    {
        // No file maps to the "toolbar" domain on disk, so resolution falls back
        // to the scheme auto-detected from the locallang_-prefixed files present.
        touch($this->extPath.'/Resources/Private/Language/locallang.xlf');
        touch($this->extPath.'/Resources/Private/Language/locallang_db.xlf');
        touch($this->extPath.'/Resources/Private/Language/locallang_be.xlf');

        $resolver = new DomainResolver(new ExtensionConfigLoader());

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_toolbar.xlf:hello',
            $resolver->resolveToLll('my_ext.toolbar', 'hello', $this->extPath),
        );
    }

    public function testMessagesDomainResolvesToExistingLocallangXlfWhenPrefixFileIsAbsent(): void
    {
        // Mirrors core TranslationDomainMapper: locallang.xlf maps to the "messages"
        // domain. When neither messages.xlf nor locallang_messages.xlf exists, the
        // "messages" domain must resolve to the existing locallang.xlf — the common
        // pattern in extensions like sf_event_mgt that keep keys in locallang.xlf.
        touch($this->extPath.'/Resources/Private/Language/locallang.xlf');
        touch($this->extPath.'/Resources/Private/Language/locallang_db.xlf');

        $resolver = new DomainResolver(new ExtensionConfigLoader());

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:hello',
            $resolver->resolveToLll('my_ext.messages', 'hello', $this->extPath),
        );
    }

    public function testNoPrefixFileTakesPrecedenceOverLocallangXlfForMessages(): void
    {
        // Core precedence: a file without the "locallang" prefix wins over locallang.xlf.
        touch($this->extPath.'/Resources/Private/Language/messages.xlf');
        touch($this->extPath.'/Resources/Private/Language/locallang.xlf');

        $resolver = new DomainResolver(new ExtensionConfigLoader());

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/messages.xlf:hello',
            $resolver->resolveToLll('my_ext.messages', 'hello', $this->extPath),
        );
    }

    public function testAutoDetectsDirectSchemeWhenItDominates(): void
    {
        touch($this->extPath.'/Resources/Private/Language/messages.xlf');
        touch($this->extPath.'/Resources/Private/Language/forms.xlf');
        touch($this->extPath.'/Resources/Private/Language/toolbar.xlf');

        $resolver = new DomainResolver(new ExtensionConfigLoader());

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/messages.xlf:hello',
            $resolver->resolveToLll('my_ext.messages', 'hello', $this->extPath),
        );
    }

    public function testTranslationVariantsDoNotInfluenceSchemeDetection(): void
    {
        // A handful of translation variants should not flip detection
        touch($this->extPath.'/Resources/Private/Language/locallang_db.xlf');
        touch($this->extPath.'/Resources/Private/Language/de.locallang_db.xlf');
        touch($this->extPath.'/Resources/Private/Language/pt-br.locallang_db.xlf');

        $resolver = new DomainResolver(new ExtensionConfigLoader());

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_messages.xlf:hello',
            $resolver->resolveToLll('my_ext.messages', 'hello', $this->extPath),
        );
    }

    public function testIgnoresUnknownSchemeValueFromYaml(): void
    {
        mkdir($this->extPath.'/Configuration', 0o775, true);
        file_put_contents(
            $this->extPath.'/Configuration/TranslationValidator.yaml',
            "orphans:\n  domainNamingScheme: nonsense\n",
        );

        $resolver = new DomainResolver(new ExtensionConfigLoader());

        // Falls through to auto-detection → default scheme
        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_messages.xlf:hello',
            $resolver->resolveToLll('my_ext.messages', 'hello', $this->extPath),
        );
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
