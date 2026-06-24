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

use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Scanner\TcaScanner;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * TcaScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class TcaScannerTest extends TestCase
{
    private string $extPath;
    private TcaScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-tca-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Configuration/TCA/Overrides', 0o775, true);
        $this->scanner = new TcaScanner();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsEmptyListWhenTcaDirectoryIsMissing(): void
    {
        $bare = sys_get_temp_dir().'/translation-validator-tca-bare-'.bin2hex(random_bytes(8));
        mkdir($bare, 0o775, true);

        try {
            self::assertSame([], $this->scanner->scan('my_ext', $bare));
        } finally {
            rmdir($bare);
        }
    }

    public function testCollectsLabelReferenceWithFileAndLine(): void
    {
        $this->writePhpFile('Configuration/TCA/tx_my_ext_demo.php', <<<'PHP'
<?php
return [
    'ctrl' => [
        'title' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tx_demo',
    ],
];
PHP);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(1, $occurrences);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tx_demo', $occurrences[0]->key);
        self::assertSame('Configuration/TCA/tx_my_ext_demo.php', $occurrences[0]->file);
        self::assertSame(4, $occurrences[0]->line);
    }

    public function testCollectsNestedItemsArrayReferences(): void
    {
        $this->writePhpFile('Configuration/TCA/Overrides/tx_my_ext.php', <<<'PHP'
<?php
$GLOBALS['TCA']['tt_content']['columns']['my_field'] = [
    'label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:field.label',
    'description' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:field.description',
    'config' => [
        'type' => 'select',
        'items' => [
            ['label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:select.option_one', 'value' => 'one'],
            ['label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:select.option_two', 'value' => 'two'],
        ],
    ],
];
PHP);

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));
        sort($keys);

        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:field.description',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:field.label',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:select.option_one',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:select.option_two',
            ],
            $keys,
        );
    }

    public function testIgnoresLllReferencesInsideComments(): void
    {
        $this->writePhpFile('Configuration/TCA/tx_commented.php', <<<'PHP'
<?php
// LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:comment.line
/* LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:comment.block */
# LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:comment.hash

return [
    'ctrl' => [
        'title' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:real_title',
    ],
];
PHP);

        self::assertSame(
            ['LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:real_title'],
            $this->keysOf($this->scanner->scan('my_ext', $this->extPath)),
        );
    }

    public function testResolvesClassicLlPrefixedConcatPattern(): void
    {
        // The canonical TCA idiom: `$ll = 'LLL:…:'; … $ll . 'real.key'`
        $this->writePhpFile('Configuration/TCA/tx_my_ext_demo.php', <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';
return [
    'ctrl' => [
        'title' => $ll . 'tx_demo',
        'descr' => $ll . 'tx_demo.descr',
    ],
];
PHP);

        $keys = $this->keysOf($this->scanner->scan('my_ext', $this->extPath));
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tx_demo',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:tx_demo.descr',
            ],
            $keys,
        );
    }

    public function testResolvesCrossFileClassConstantInTcaLabel(): void
    {
        // The pervasive TYPO3 idiom: a TCA label built from a model's TABLE_NAME
        // constant defined in a *different* file under Classes/.
        $this->writePhpFile('Classes/Domain/Model/Answer.php', <<<'PHP'
<?php
namespace In2code\Powermail\Domain\Model;
class Answer {
    public const TABLE_NAME = 'tx_powermail_domain_model_answer';
}
PHP);
        $this->writePhpFile('Configuration/TCA/tx_powermail_domain_model_answer.php', <<<'PHP'
<?php
use In2code\Powermail\Domain\Model\Answer;
return [
    'columns' => [
        'value_type' => [
            'label' => 'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:' . Answer::TABLE_NAME . '.value_type.0',
        ],
    ],
];
PHP);

        $keys = $this->keysOf($this->scanner->scan('powermail', $this->extPath));

        self::assertContains(
            'LLL:EXT:powermail/Resources/Private/Language/locallang_db.xlf:tx_powermail_domain_model_answer.value_type.0',
            $keys,
        );
    }

    public function testSkipsBareLlPrefixWithoutSubsequentConcat(): void
    {
        // A standalone prefix literal (no use site) is a concat-artefact and
        // must not surface as a finding even though it starts with LLL:EXT:.
        $this->writePhpFile('Configuration/TCA/tx_concat.php', <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:';
return [];
PHP);

        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testSkipsLllReferenceWithPartialKeySuffixEndingInDot(): void
    {
        $this->writePhpFile('Configuration/TCA/tx_partial.php', <<<'PHP'
<?php
foreach (['list', 'detail'] as $plugin) {
    $title = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_be.xlf:plugin.' . $plugin . '.title';
}
PHP);

        // The literal "...locallang_be.xlf:plugin." is also a partial key
        // produced by concatenation — skip it.
        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testKeepsAllOccurrencesAcrossMultipleFiles(): void
    {
        $this->writePhpFile('Configuration/TCA/Overrides/file_a.php', <<<'PHP'
<?php
$GLOBALS['TCA']['x']['columns']['c']['label'] = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:shared';
PHP);

        $this->writePhpFile('Configuration/TCA/Overrides/file_b.php', <<<'PHP'
<?php
$GLOBALS['TCA']['x']['columns']['d']['label'] = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:shared';
$GLOBALS['TCA']['x']['columns']['e']['label'] = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:other';
PHP);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);
        $byFile = [];
        foreach ($occurrences as $occurrence) {
            $byFile[$occurrence->file][] = $occurrence->key;
        }

        // Each occurrence retained — three total, each with its source file.
        self::assertCount(3, $occurrences);
        self::assertSame(['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:shared'], $byFile['Configuration/TCA/Overrides/file_a.php']);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:shared',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:other',
            ],
            $byFile['Configuration/TCA/Overrides/file_b.php'],
        );
    }

    /**
     * @param list<ReferenceOccurrence> $occurrences
     *
     * @return list<string>
     */
    private function keysOf(array $occurrences): array
    {
        return array_map(static fn (ReferenceOccurrence $o) => $o->key, $occurrences);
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
