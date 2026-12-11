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

use KonradMichalik\Typo3TranslationValidator\Scanner\ClassConstantIndexFactory;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * ClassConstantIndexFactoryTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ClassConstantIndexFactoryTest extends TestCase
{
    private string $extPath;
    private ClassConstantIndexFactory $factory;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-const-'.bin2hex(random_bytes(8));
        mkdir($this->extPath, 0o775, true);
        $this->factory = new ClassConstantIndexFactory();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testBuildsIndexFromClassesDirectory(): void
    {
        $this->writePhpFile('Classes/Domain/Model/Answer.php', <<<'PHP'
<?php
namespace In2code\Powermail\Domain\Model;
class Answer {
    public const TABLE_NAME = 'tx_powermail_domain_model_answer';
}
PHP);

        $index = $this->factory->forExtension($this->extPath);

        self::assertSame('tx_powermail_domain_model_answer', $index->lookup('Answer', 'TABLE_NAME'));
    }

    public function testSkipsNodeModulesAndVendorDirectories(): void
    {
        $this->writePhpFile('Classes/node_modules/pkg/Third.php', "<?php\nclass Third { public const X = 'third'; }");
        $this->writePhpFile('Classes/Own.php', "<?php\nclass Own { public const X = 'own'; }");

        $index = $this->factory->forExtension($this->extPath);

        self::assertSame('own', $index->lookup('Own', 'X'));
        self::assertNull($index->lookup('Third', 'X'));
    }

    public function testCachesIndexPerExtensionPath(): void
    {
        $this->writePhpFile('Classes/Demo.php', "<?php class Demo { public const X = 'y'; }");

        self::assertSame(
            $this->factory->forExtension($this->extPath),
            $this->factory->forExtension($this->extPath),
        );
    }

    public function testReturnsEmptyIndexWhenNoPhpPresent(): void
    {
        self::assertNull($this->factory->forExtension($this->extPath)->lookup('Demo', 'X'));
    }

    private function writePhpFile(string $relativePath, string $content): void
    {
        $absolute = $this->extPath.'/'.$relativePath;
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
