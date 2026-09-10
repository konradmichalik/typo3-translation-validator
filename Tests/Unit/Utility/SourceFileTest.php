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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Utility;

use KonradMichalik\Typo3TranslationValidator\Utility\SourceFile;
use PHPUnit\Framework\TestCase;

/**
 * SourceFileTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class SourceFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/translation-validator-source-'.bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testReadsAnOrdinarySourceFile(): void
    {
        file_put_contents($this->path, "<?php\n// hello\n");

        self::assertSame("<?php\n// hello\n", SourceFile::read($this->path));
    }

    public function testReturnsNullForAMissingFile(): void
    {
        self::assertNull(SourceFile::read($this->path));
    }

    public function testSkipsFilesAboveTheSizeCap(): void
    {
        // A minified bundle under Resources/Public, or a generated PHP file,
        // would otherwise be slurped and (for PHP) expanded into an AST an
        // order of magnitude larger — an unrecoverable fatal, not a report.
        file_put_contents($this->path, str_repeat('x', SourceFile::MAX_SIZE + 1));

        self::assertNull(SourceFile::read($this->path));
    }

    public function testReadsAFileExactlyAtTheSizeCap(): void
    {
        file_put_contents($this->path, str_repeat('x', SourceFile::MAX_SIZE));

        self::assertNotNull(SourceFile::read($this->path));
    }
}
