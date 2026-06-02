<?php

declare(strict_types=1);

/*
 * This file is part of the "translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3TranslationValidator\Service;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Package\PackageManager;

use function is_array;
use function is_string;

/**
 * ExtensionDiscoveryService.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class ExtensionDiscoveryService
{
    public function __construct(
        private PackageManager $packageManager,
    ) {}

    /**
     * @param list<string> $vendorFilter empty = all extensions outside vendor/typo3/*
     *
     * @return array<string, string> extKey => absolute path
     */
    public function findOwnExtensions(array $vendorFilter = []): array
    {
        $result = [];
        foreach ($this->packageManager->getActivePackages() as $package) {
            $path = $package->getPackagePath();
            if ($this->isTypo3Core($path)) {
                continue;
            }
            if ([] !== $vendorFilter && !$this->matchesVendor($path, $vendorFilter)) {
                continue;
            }
            if (!is_dir($path.'Resources/Private/Language')) {
                continue;
            }
            $result[$package->getPackageKey()] = rtrim($path, '/');
        }

        return $result;
    }

    public function detectDefaultVendor(): ?string
    {
        $rootComposer = Environment::getProjectPath().'/composer.json';
        if (!is_file($rootComposer)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($rootComposer), true);
        if (!is_array($data)) {
            return null;
        }

        $name = $data['name'] ?? null;

        return is_string($name) && str_contains($name, '/')
            ? explode('/', $name, 2)[0]
            : null;
    }

    private function isTypo3Core(string $path): bool
    {
        return str_contains($path, '/vendor/typo3/');
    }

    /**
     * @param list<string> $vendors
     */
    private function matchesVendor(string $path, array $vendors): bool
    {
        foreach ($vendors as $vendor) {
            if (str_contains($path, '/vendor/'.$vendor.'/') || str_contains($path, '/'.$vendor.'/')) {
                return true;
            }
        }

        return false;
    }
}
