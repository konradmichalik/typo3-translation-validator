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
use TYPO3\CMS\Core\Package\{MetaData, PackageInterface, PackageManager};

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
        $path = $this->createPackageDir('vendor/typo3/cms-core', true);

        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('core', $path, 'typo3/cms-core', true),
            ]),
        );

        self::assertSame([], $service->findOwnExtensions());
    }

    public function testSkipsCorePackagesOfAClassicModeInstallation(): void
    {
        $path = $this->createPackageDir('typo3/sysext/core', true);

        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('core', $path, 'typo3/cms-core', true),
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
                $this->fakePackage('matched', $matched, 'acme/matched'),
                $this->fakePackage('skipped', $other, 'other/skipped'),
            ]),
        );

        $result = $service->findOwnExtensions(['acme']);

        self::assertArrayHasKey('matched', $result);
        self::assertArrayNotHasKey('skipped', $result);
    }

    public function testVendorFilterIgnoresADirectoryNamedLikeTheVendor(): void
    {
        $path = $this->createPackageDir('acme/vendor/georgringer/news', true);

        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('news', $path, 'georgringer/news'),
            ]),
        );

        self::assertSame([], $service->findOwnExtensions(['acme']));
    }

    public function testVendorFilterIgnoresTheCaseOfTheVendor(): void
    {
        $path = $this->createPackageDir('vendor/acme/matched', true);

        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('matched', $path, 'acme/matched'),
            ]),
        );

        self::assertArrayHasKey('matched', $service->findOwnExtensions(['ACME']));
    }

    public function testVendorFilterSkipsPackagesWithoutAComposerName(): void
    {
        $path = $this->createPackageDir('typo3conf/ext/legacy', true);

        $service = new ExtensionDiscoveryService(
            $this->packageManagerWith([
                $this->fakePackage('legacy', $path),
            ]),
        );

        self::assertSame([], $service->findOwnExtensions(['acme']));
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

    private function fakePackage(string $key, string $path, ?string $composerName = null, bool $framework = false): PackageInterface
    {
        $metaData = new MetaData($key);
        if ($framework) {
            $metaData->setPackageType('typo3-cms-framework');
        }

        $package = $this->createMock(PackageInterface::class);
        $package->method('getPackageKey')->willReturn($key);
        $package->method('getPackagePath')->willReturn(rtrim($path, '/').'/');
        $package->method('getPackageMetaData')->willReturn($metaData);
        $package->method('getValueFromComposerManifest')->with('name')->willReturn($composerName);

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
