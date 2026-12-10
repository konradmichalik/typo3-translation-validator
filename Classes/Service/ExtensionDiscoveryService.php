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

use TYPO3\CMS\Core\Package\{PackageInterface, PackageManager};

use function in_array;
use function is_string;

/**
 * ExtensionDiscoveryService.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
readonly class ExtensionDiscoveryService
{
    public function __construct(
        private PackageManager $packageManager,
    ) {}

    /**
     * @param list<string> $vendorFilter empty = no vendor filter (used by tests)
     *
     * @return array<string, string> extKey => absolute path
     */
    public function findOwnExtensions(array $vendorFilter = []): array
    {
        $result = [];
        foreach ($this->packageManager->getActivePackages() as $package) {
            if ($package->getPackageMetaData()->isFrameworkType()) {
                continue;
            }
            if ([] !== $vendorFilter && !$this->matchesVendor($package, $vendorFilter)) {
                continue;
            }
            $path = $package->getPackagePath();
            if (!is_dir($path.'Resources/Private/Language')) {
                continue;
            }
            $result[$package->getPackageKey()] = rtrim($path, '/');
        }

        return $result;
    }

    /**
     * Decided on the composer name, never on the path: the project or a parent
     * directory can carry any name, including that of a vendor.
     *
     * @param list<string> $vendors
     */
    private function matchesVendor(PackageInterface $package, array $vendors): bool
    {
        $name = $package->getValueFromComposerManifest('name');
        if (!is_string($name) || !str_contains($name, '/')) {
            return false;
        }

        return in_array(strstr($name, '/', true), array_map(strtolower(...), $vendors), true);
    }
}
