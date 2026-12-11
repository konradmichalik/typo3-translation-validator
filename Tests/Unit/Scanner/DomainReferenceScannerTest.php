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

use KonradMichalik\Typo3TranslationValidator\Resolver\DomainResolver;
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Scanner\DomainReferenceScanner;
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionPathResolver;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * DomainReferenceScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class DomainReferenceScannerTest extends TestCase
{
    private const BASE = 'LLL:EXT:my_ext/Resources/Private/Language/';

    private string $extPath;

    private DomainReferenceScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-domain-scan-'.bin2hex(random_bytes(8));
        $this->writeFile('Resources/Private/Language/locallang.xlf', '<xliff/>');
        $this->writeFile('Resources/Private/Language/Backend/modules.xlf', '<xliff/>');
        $this->scanner = new DomainReferenceScanner(new DomainResolver(new ExtensionPathResolver()));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testFindsDomainKeyStringsInPhpTcaYamlTypoScriptAndFlexForm(): void
    {
        $this->writeFile('Classes/Service/Labels.php', "<?php\n\$a = \$languageService->label('my_ext.messages:button.save');\n");
        $this->writeFile('Configuration/TCA/tx_demo.php', "<?php\nreturn ['ctrl' => ['title' => 'my_ext.backend.modules:tca.title']];\n");
        $this->writeFile('Configuration/Services.yaml', "label: 'my_ext.messages:yaml.label'\n");
        $this->writeFile('Configuration/TypoScript/setup.typoscript', "plugin.tx.label = my_ext.messages:ts.label\n");
        $this->writeFile('Configuration/FlexForms/Plugin.xml', "<label>my_ext.messages:flex.label</label>\n");

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));

        self::assertEqualsCanonicalizing([
            self::BASE.'locallang.xlf:button.save',
            self::BASE.'Backend/modules.xlf:tca.title',
            self::BASE.'locallang.xlf:yaml.label',
            self::BASE.'locallang.xlf:ts.label',
            self::BASE.'locallang.xlf:flex.label',
        ], $keys);
    }

    public function testFindsTheTwoArgumentTranslateForm(): void
    {
        $this->writeFile('Classes/Be.php', "<?php\n\$t = \$languageService->translate('administration.message-1.title', 'my_ext.messages');\n");

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertSame([self::BASE.'locallang.xlf:administration.message-1.title'], $this->keysOf($occurrences));
        self::assertSame(2, $occurrences[0]->line);
    }

    public function testIgnoresStringsWhoseDomainHasNoLabelFile(): void
    {
        $this->writeFile('Classes/Noise.php', <<<'PHP'
<?php
$url = 'localhost:8080';
$time = 'my_ext.unknown:key';
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:already.handled';
$class = Foo\Bar::BAZ;
PHP);

        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testIgnoresKeyPrefixesCompletedAtRuntime(): void
    {
        $this->writeFile('Classes/Dynamic.php', <<<'PHP'
<?php
$a = 'my_ext.messages:status.' . $state;
$b = 'my_ext.messages:label_' . $name;
PHP);

        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testIgnoresTemplatesAndPublicAssets(): void
    {
        $this->writeFile('Resources/Private/Templates/Page.html', '<f:translate key="my_ext.messages:from.fluid" />');
        $this->writeFile('Resources/Public/JavaScript/module.js', "x('my_ext.messages:from.js');");

        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    /**
     * @param list<ReferenceOccurrence> $occurrences
     *
     * @return list<string>
     */
    private function keysOf(array $occurrences): array
    {
        return array_values(array_unique(array_map(static fn (ReferenceOccurrence $o) => $o->key, $occurrences)));
    }

    private function writeFile(string $relativePath, string $content): void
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
