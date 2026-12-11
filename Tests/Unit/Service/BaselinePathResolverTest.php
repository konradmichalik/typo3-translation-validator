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

use KonradMichalik\Typo3TranslationValidator\Service\{BaselinePathResolver, ExtensionConfigLoader};
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * BaselinePathResolverTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class BaselinePathResolverTest extends TestCase
{
    private string $extPath;
    private BaselinePathResolver $resolver;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-baseline-path-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Configuration', 0o775, true);
        $this->resolver = new BaselinePathResolver(new ExtensionConfigLoader());
    }

    protected function tearDown(): void
    {
        @unlink($this->extPath.'/Configuration/TranslationValidator.yaml');
        @rmdir($this->extPath.'/Configuration');
        @rmdir($this->extPath);
    }

    public function testFallsBackToTheConventionalPathWithoutConfiguration(): void
    {
        self::assertSame(
            $this->extPath.'/Configuration/TranslationValidator.baseline.json',
            $this->resolver->resolve($this->extPath),
        );
    }

    public function testCliOverrideWinsAndIsNotConstrained(): void
    {
        $this->writeConfig('Configuration/from-yaml.json');

        self::assertSame('/tmp/operator-chosen.json', $this->resolver->resolve($this->extPath, '/tmp/operator-chosen.json'));
    }

    public function testUsesTheConfiguredRelativePath(): void
    {
        $this->writeConfig('Configuration/custom-baseline.json');

        self::assertSame($this->extPath.'/Configuration/custom-baseline.json', $this->resolver->resolve($this->extPath));
    }

    /**
     * The YAML lives in the *scanned* extension, i.e. a third-party package
     * under `--vendor`. It must not be able to redirect the write.
     */
    public function testRejectsATraversingConfiguredPath(): void
    {
        $this->writeConfig('../../../public/typo3conf/pwn.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must be a relative path inside the extension');
        $this->resolver->resolve($this->extPath);
    }

    public function testRejectsAnAbsoluteConfiguredPath(): void
    {
        $this->writeConfig('/etc/cron.d/pwn');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must be a relative path inside the extension');
        $this->resolver->resolve($this->extPath);
    }

    public function testRejectsAPathEscapingThroughASymlinkedDirectory(): void
    {
        $outside = sys_get_temp_dir().'/translation-validator-outside-'.bin2hex(random_bytes(8));
        mkdir($outside, 0o775, true);
        symlink($outside, $this->extPath.'/Configuration/Escape');
        $this->writeConfig('Configuration/Escape/baseline.json');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('resolves outside the extension root');
            $this->resolver->resolve($this->extPath);
        } finally {
            @unlink($this->extPath.'/Configuration/Escape');
            @rmdir($outside);
        }
    }

    public function testRejectsASymlinkedParentEvenWhenTheSubdirectoryDoesNotExistYet(): void
    {
        $outside = sys_get_temp_dir().'/translation-validator-outside-'.bin2hex(random_bytes(8));
        mkdir($outside, 0o775, true);
        symlink($outside, $this->extPath.'/link');
        $this->writeConfig('link/newdir/x.json');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('resolves outside the extension root');
            $this->resolver->resolve($this->extPath);
        } finally {
            @unlink($this->extPath.'/link');
            @rmdir($outside);
        }
    }

    public function testRejectsADanglingSymlinkInTheParentChain(): void
    {
        symlink($this->extPath.'/does-not-exist', $this->extPath.'/link');
        $this->writeConfig('link/newdir/x.json');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('resolves outside the extension root');
            $this->resolver->resolve($this->extPath);
        } finally {
            @unlink($this->extPath.'/link');
        }
    }

    public function testAllowsANonExistentSubdirectoryInsideTheExtension(): void
    {
        $this->writeConfig('Configuration/newdir/x.json');

        self::assertSame($this->extPath.'/Configuration/newdir/x.json', $this->resolver->resolve($this->extPath));
    }

    private function writeConfig(string $baseline): void
    {
        file_put_contents(
            $this->extPath.'/Configuration/TranslationValidator.yaml',
            "orphans:\n  baseline: '".$baseline."'\n",
        );
    }
}
