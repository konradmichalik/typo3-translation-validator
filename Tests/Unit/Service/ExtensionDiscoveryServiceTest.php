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

use KonradMichalik\Typo3TranslationValidator\Service\ExtensionDiscoveryService;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Package\{PackageInterface, PackageManager};

/**
 * ExtensionDiscoveryServiceTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ExtensionDiscoveryServiceTest extends TestCase
{
    private string $sandbox;

    protected function setUp(): void
    {
        $this->sandbox = sys_get_temp_dir().'/translation-validator-discovery-'.bin2hex(random_bytes(8));
        mkdir($this->sandbox, 0o775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->sandbox);
    }

    public function testSkipsCorePackages(): void
    {
        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('typo3_core_extension', '/var/www/vendor/typo3/cms-core/'),
            ]),
        );

        self::assertSame([], $service->findOwnExtensions());
    }

    public function testSkipsPackagesWithoutLanguageDirectory(): void
    {
        $path = $this->createPackageDir('no_lang');

        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('no_lang', $path),
            ]),
        );

        self::assertSame([], $service->findOwnExtensions());
    }

    public function testReturnsPackagesWithLanguageDirectory(): void
    {
        $path = $this->createPackageDir('my_ext', true);

        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('my_ext', $path),
            ]),
        );

        self::assertSame(['my_ext' => rtrim($path, '/')], $service->findOwnExtensions());
    }

    public function testAppliesVendorFilter(): void
    {
        $matched = $this->createPackageDir('vendor/acme/matched', true);
        $other = $this->createPackageDir('vendor/other/skipped', true);

        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('matched', $matched),
                $this->fakePackage('skipped', $other),
            ]),
        );

        $result = $service->findOwnExtensions(['acme']);

        self::assertArrayHasKey('matched', $result);
        self::assertArrayNotHasKey('skipped', $result);
    }

    /**
     * @param list<PackageInterface> $packages
     */
    private function packageManagerWith(array $packages): PackageManager
    {
        $manager = $this->createMock(PackageManager::class);
        $manager
            ->method('getActivePackages')
            ->willReturn($packages);

        return $manager;
    }

    private function fakePackage(string $key, string $path): PackageInterface
    {
        $package = $this->createMock(PackageInterface::class);
        $package->method('getPackageKey')->willReturn($key);
        $package->method('getPackagePath')->willReturn(rtrim($path, '/').'/');

        return $package;
    }

    private function createPackageDir(string $relative, bool $withLanguage = false): string
    {
        $path = $this->sandbox.'/'.$relative;
        mkdir($path, 0o775, true);
        if ($withLanguage) {
            mkdir($path.'/Resources/Private/Language', 0o775, true);
        }

        return $path.'/';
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
