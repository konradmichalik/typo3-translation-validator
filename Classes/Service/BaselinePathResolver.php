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

use RuntimeException;

use function dirname;
use function sprintf;

/**
 * BaselinePathResolver.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class BaselinePathResolver
{
    public const DEFAULT_RELATIVE_PATH = 'Configuration/TranslationValidator.baseline.json';

    public function __construct(
        private ExtensionConfigLoader $configLoader,
    ) {}

    /**
     * `--baseline-file` is operator intent and stays unconstrained: the operator
     * could write that file themselves. `orphans.baseline` is not — it comes out
     * of the *scanned* extension, which under `--vendor` is every third-party
     * package in the installation. Left unchecked, a package shipping
     * `baseline: ../../../public/typo3conf/x.php` would make
     * `--generate-baseline` write a file of its own choosing anywhere the CLI
     * user can write.
     *
     * @throws RuntimeException when the configured path leaves the extension root
     */
    public function resolve(string $extensionPath, ?string $override = null): string
    {
        if (null !== $override) {
            return $override;
        }

        $root = rtrim($extensionPath, '/');
        $relative = $this->configLoader->loadBaselinePath($extensionPath);
        if (null === $relative) {
            return $root.'/'.self::DEFAULT_RELATIVE_PATH;
        }

        $this->assertContained($root, $relative);

        return $root.'/'.$relative;
    }

    private function assertContained(string $root, string $relative): void
    {
        if (str_starts_with($relative, '/') || 1 === preg_match('#(^|/)\.\.(/|$)#', $relative)) {
            throw new RuntimeException(sprintf('Configured orphans.baseline "%s" must be a relative path inside the extension.', $relative), 1251743088);
        }

        // Symlinked intermediate directories escape the string check above. The
        // target directory may not exist yet and is created by the write, so the
        // nearest existing ancestor decides. Unresolvable means refused.
        $resolvedRoot = realpath($root);
        $resolvedAncestor = $this->resolveNearestExistingAncestor(dirname($root.'/'.$relative));
        if (false === $resolvedRoot
            || null === $resolvedAncestor
            || ($resolvedAncestor !== $resolvedRoot && !str_starts_with($resolvedAncestor, $resolvedRoot.'/'))
        ) {
            throw new RuntimeException(sprintf('Configured orphans.baseline "%s" resolves outside the extension root or cannot be resolved.', $relative), 1116620266);
        }
    }

    /**
     * A dangling symlink counts as existing: `file_exists()` follows it and
     * reports false, so without `is_link()` the walk would skip past it.
     */
    private function resolveNearestExistingAncestor(string $path): ?string
    {
        while (!is_link($path) && !file_exists($path)) {
            $parent = dirname($path);
            if ($parent === $path) {
                return null;
            }
            $path = $parent;
        }

        $resolved = realpath($path);

        return false === $resolved ? null : $resolved;
    }
}
