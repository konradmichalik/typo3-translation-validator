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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Functional\Scanner;

use KonradMichalik\Typo3TranslationValidator\Scanner\{ClassConstantIndexFactory, CompositeScanner, ConfigurationScanner, DomainReferenceScanner, PhpScanner, ScannerInterface, TcaScanner};
use ReflectionProperty;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * ScannerWiringTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ScannerWiringTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'konradmichalik/typo3-translation-validator',
    ];

    /**
     * The three PHP-aware scanners declare `ClassConstantIndexFactory` with a
     * `new` default so they stay constructible in unit tests. In production the
     * container has to inject the *shared* service instead, otherwise its cache
     * is per-scanner and the extension-wide constant index gets built three
     * times per extension rather than once.
     */
    public function testThePhpScannersShareOneClassConstantIndexFactory(): void
    {
        $shared = $this->get(ClassConstantIndexFactory::class);

        foreach ([PhpScanner::class, TcaScanner::class, ConfigurationScanner::class] as $scanner) {
            self::assertSame($shared, $this->readFactoryOf($this->get($scanner)));
        }
    }

    public function testEveryTaggedScannerIsPickedUpByTheCompositeScanner(): void
    {
        $scanners = (new ReflectionProperty(CompositeScanner::class, 'scanners'))
            ->getValue($this->get(CompositeScanner::class));
        self::assertIsIterable($scanners);

        $names = [];
        foreach ($scanners as $scanner) {
            self::assertInstanceOf(ScannerInterface::class, $scanner);
            $names[] = $scanner::class;
        }

        self::assertCount(8, $names, 'expected all eight tagged scanners, got: '.implode(', ', $names));
        self::assertContains(PhpScanner::class, $names);
        self::assertContains(DomainReferenceScanner::class, $names);
    }

    private function readFactoryOf(object $scanner): ClassConstantIndexFactory
    {
        $value = (new ReflectionProperty($scanner, 'constantIndexFactory'))->getValue($scanner);
        self::assertInstanceOf(ClassConstantIndexFactory::class, $value);

        return $value;
    }
}
