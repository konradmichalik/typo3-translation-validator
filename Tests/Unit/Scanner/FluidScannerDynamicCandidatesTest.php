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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Scanner;

use KonradMichalik\Typo3TranslationValidator\Resolver\{DomainResolver, ReferenceNormalizer};
use KonradMichalik\Typo3TranslationValidator\Scanner\{DynamicCandidateProviderInterface, FluidScanner};
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionConfigLoader;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * FluidScannerDynamicCandidatesTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FluidScannerDynamicCandidatesTest extends TestCase
{
    private string $extPath;
    private FluidScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-fluid-dyn-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Resources/Private/Templates', 0o775, true);
        $this->scanner = new FluidScanner(
            new ReferenceNormalizer(),
            new DomainResolver(new ExtensionConfigLoader()),
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testImplementsDynamicCandidateProviderInterface(): void
    {
        self::assertInstanceOf(DynamicCandidateProviderInterface::class, $this->scanner);
    }

    public function testReportsStaticPrefixForVariableInterpolatedAttributeKey(): void
    {
        $this->writeTemplate('Templates/Dynamic.html', <<<'HTML'
<f:translate key="comment.actions.{status}.title" />
HTML);

        $candidates = $this->scanner->scanDynamicCandidates('my_ext', $this->extPath);

        self::assertCount(1, $candidates);
        self::assertSame('comment.actions.', $candidates[0]->staticPrefix);
        self::assertSame('Resources/Private/Templates/Dynamic.html', $candidates[0]->file);
    }

    public function testReportsStaticPrefixForVariableInterpolatedInlineKey(): void
    {
        $this->writeTemplate('Templates/DynamicInline.html', <<<'HTML'
<p>{f:translate(key: 'comment.actions.{status}.title')}</p>
HTML);

        $candidates = $this->scanner->scanDynamicCandidates('my_ext', $this->extPath);

        self::assertCount(1, $candidates);
        self::assertSame('comment.actions.', $candidates[0]->staticPrefix);
    }

    public function testIgnoresPureVariableKeyWithNoStaticPrefix(): void
    {
        $this->writeTemplate('Templates/NoPrefix.html', <<<'HTML'
<f:translate key="{dynamicKey}" />
HTML);

        self::assertSame([], $this->scanner->scanDynamicCandidates('my_ext', $this->extPath));
    }

    private function writeTemplate(string $relativePath, string $content): void
    {
        $absolute = $this->extPath.'/Resources/Private/'.$relativePath;
        $dir = dirname($absolute);
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }
        file_put_contents($absolute, $content);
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
