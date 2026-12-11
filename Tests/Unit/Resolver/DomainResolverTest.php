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

use KonradMichalik\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use KonradMichalik\Typo3TranslationValidator\Resolver\DomainResolver;
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionPathResolver;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * DomainResolverTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DomainResolverTest extends TestCase
{
    private const LANGUAGE_DIR = 'Resources/Private/Language';

    private string $extPath;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-domain-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/'.self::LANGUAGE_DIR, 0o775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsNullForMalformedDomain(): void
    {
        $resolver = $this->resolver();

        self::assertNull($resolver->resolveToLll('no_dot', 'foo', 'my_ext', $this->extPath));
        self::assertNull($resolver->resolveToLll('My_Ext.messages', 'foo', 'my_ext', $this->extPath));
        self::assertNull($resolver->resolveToLll('my_ext.mess-ages', 'foo', 'my_ext', $this->extPath));
    }

    public function testResolveKnownOnlyAnswersForDomainsWithALabelFile(): void
    {
        $this->touch(self::LANGUAGE_DIR.'/locallang.xlf');
        $resolver = $this->resolver();

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:hello',
            $resolver->resolveKnown('my_ext.messages', 'hello', 'my_ext', $this->extPath),
        );
        self::assertNull($resolver->resolveKnown('my_ext.unknown', 'hello', 'my_ext', $this->extPath));
        self::assertNull($resolver->resolveKnown('example.com', 'hello', 'my_ext', $this->extPath));
    }

    public function testMapsLocallangXlfToTheMessagesDomain(): void
    {
        $this->touch(self::LANGUAGE_DIR.'/locallang.xlf');

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:hello',
            $this->resolver()->resolveToLll('my_ext.messages', 'hello', 'my_ext', $this->extPath),
        );
    }

    public function testStripsTheLocallangPrefixFromTheDomain(): void
    {
        $this->touch(self::LANGUAGE_DIR.'/locallang_toolbar.xlf');

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_toolbar.xlf:save',
            $this->resolver()->resolveToLll('my_ext.toolbar', 'save', 'my_ext', $this->extPath),
        );
    }

    /**
     * Real-world case from core: `form.database` is `Database.xlf`, a guessed
     * lowercase `database.xlf` does not exist.
     */
    public function testConvertsUpperCamelCaseFileNamesToSnakeCase(): void
    {
        $this->touch(self::LANGUAGE_DIR.'/Database.xlf');
        $this->touch(self::LANGUAGE_DIR.'/SudoMode.xlf');

        $resolver = $this->resolver();

        self::assertSame(
            'LLL:EXT:form/Resources/Private/Language/Database.xlf:formManager.headline',
            $resolver->resolveToLll('form.database', 'formManager.headline', 'form', $this->extPath),
        );
        self::assertSame(
            'LLL:EXT:form/Resources/Private/Language/SudoMode.xlf:title',
            $resolver->resolveToLll('form.sudo_mode', 'title', 'form', $this->extPath),
        );
    }

    public function testMapsSubdirectoriesToDomainSegments(): void
    {
        $this->touch(self::LANGUAGE_DIR.'/Modules/overview.xlf');
        $this->touch(self::LANGUAGE_DIR.'/Form/locallang_tabs.xlf');
        $this->touch(self::LANGUAGE_DIR.'/ContentBlocks/Labels.xlf');

        $resolver = $this->resolver();

        self::assertSame(
            'LLL:EXT:fx/Resources/Private/Language/Modules/overview.xlf:title',
            $resolver->resolveToLll('fx.modules.overview', 'title', 'fx', $this->extPath),
        );
        self::assertSame(
            'LLL:EXT:fx/Resources/Private/Language/Form/locallang_tabs.xlf:general',
            $resolver->resolveToLll('fx.form.tabs', 'general', 'fx', $this->extPath),
        );
        self::assertSame(
            'LLL:EXT:fx/Resources/Private/Language/ContentBlocks/Labels.xlf:a',
            $resolver->resolveToLll('fx.content_blocks.labels', 'a', 'fx', $this->extPath),
        );
    }

    public function testMapsSiteSetLabelsToTheSetsDomain(): void
    {
        $this->touch('Configuration/Sets/MySet/labels.xlf');

        self::assertSame(
            'LLL:EXT:my_ext/Configuration/Sets/MySet/labels.xlf:title',
            $this->resolver()->resolveToLll('my_ext.sets.my_set', 'title', 'my_ext', $this->extPath),
        );
    }

    public function testFileWithoutLocallangPrefixWinsOverLocallangFiles(): void
    {
        $this->touch(self::LANGUAGE_DIR.'/locallang.xlf');
        $this->touch(self::LANGUAGE_DIR.'/locallang_messages.xlf');
        $this->touch(self::LANGUAGE_DIR.'/messages.xlf');

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/messages.xlf:hello',
            $this->resolver()->resolveToLll('my_ext.messages', 'hello', 'my_ext', $this->extPath),
        );
    }

    public function testLocallangPrefixFileWinsOverPlainLocallang(): void
    {
        $this->touch(self::LANGUAGE_DIR.'/locallang.xlf');
        $this->touch(self::LANGUAGE_DIR.'/locallang_messages.xlf');

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_messages.xlf:hello',
            $this->resolver()->resolveToLll('my_ext.messages', 'hello', 'my_ext', $this->extPath),
        );
    }

    public function testTranslationVariantsDoNotCreateDomains(): void
    {
        $this->touch(self::LANGUAGE_DIR.'/locallang_toolbar.xlf');
        $this->touch(self::LANGUAGE_DIR.'/de.locallang_toolbar.xlf');

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_toolbar.xlf:save',
            $this->resolver()->resolveToLll('my_ext.toolbar', 'save', 'my_ext', $this->extPath),
        );
    }

    /**
     * No label file maps to the domain, so TYPO3's naming convention gives the
     * file that is missing. That keeps the reference reportable.
     */
    public function testFallsBackToTheNamingConventionWhenNoFileMapsToTheDomain(): void
    {
        $resolver = $this->resolver();

        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:hello',
            $resolver->resolveToLll('my_ext.messages', 'hello', 'my_ext', $this->extPath),
        );
        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_toolbar.xlf:save',
            $resolver->resolveToLll('my_ext.toolbar', 'save', 'my_ext', $this->extPath),
        );
        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/Form/locallang_tabs.xlf:general',
            $resolver->resolveToLll('my_ext.form.tabs', 'general', 'my_ext', $this->extPath),
        );
    }

    public function testLooksUpTheDomainInTheExtensionItNames(): void
    {
        $other = $this->extPath.'/other';
        mkdir($other.'/'.self::LANGUAGE_DIR, 0o775, true);
        touch($other.'/'.self::LANGUAGE_DIR.'/Database.xlf');

        $pathResolver = $this->createMock(ExtensionPathResolver::class);
        $pathResolver->method('resolve')->with('other_ext')->willReturn($other);

        self::assertSame(
            'LLL:EXT:other_ext/Resources/Private/Language/Database.xlf:title',
            (new DomainResolver($pathResolver))->resolveToLll('other_ext.database', 'title', 'my_ext', $this->extPath),
        );
    }

    public function testReturnsNullWhenTheNamedExtensionIsNotInstalled(): void
    {
        $pathResolver = $this->createMock(ExtensionPathResolver::class);
        $pathResolver->method('resolve')->willThrowException(new ExtensionNotFoundException('not loaded', 1));

        self::assertNull(
            (new DomainResolver($pathResolver))->resolveToLll('missing_ext.messages', 'title', 'my_ext', $this->extPath),
        );
    }

    private function resolver(): DomainResolver
    {
        return new DomainResolver($this->createMock(ExtensionPathResolver::class));
    }

    private function touch(string $relative): void
    {
        $path = $this->extPath.'/'.$relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o775, true);
        }
        touch($path);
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
