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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Detector;

use KonradMichalik\Typo3TranslationValidator\Detector\LiteralHintMatcher;
use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, OrphanResult};
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * LiteralHintMatcherTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class LiteralHintMatcherTest extends TestCase
{
    private const FILE = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';

    private string $extPath;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/literal_hint_'.bin2hex(random_bytes(8));
        mkdir($this->extPath, 0o777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testAttachesTheLineOfAPlainStringLiteralEqualToTheBareKey(): void
    {
        $this->writeFile('Classes/Service.php', "<?php\n\n\$messageKey = 'event.message.ok';\n");

        $result = $this->annotate('event.message.ok');

        self::assertCount(1, $result[0]->literalHints);
        self::assertSame('Classes/Service.php', $result[0]->literalHints[0]->file);
        self::assertSame(3, $result[0]->literalHints[0]->line);
        self::assertTrue($result[0]->isUncertain());
    }

    public function testFindsLiteralsInConfigurationAndEntryFilesAndDoubleQuotes(): void
    {
        $this->writeFile('Configuration/Custom.php', "<?php\nreturn ['label' => \"tx_mask.max\"];\n");
        $this->writeFile('ext_localconf.php', "<?php\n\$x = 'tx_mask.max';\n");

        $hints = $this->annotate('tx_mask.max')[0]->literalHints;

        self::assertSame(['Configuration/Custom.php', 'ext_localconf.php'], array_map(static fn ($hint) => $hint->file, $hints));
    }

    public function testIgnoresCommentsPartialMatchesAndConcatenation(): void
    {
        $this->writeFile('Classes/Other.php', <<<'PHP'
<?php
// 'event.message.ok'
$a = 'event.message.ok.extra';
$b = 'event.' . 'message.ok';
$c = 'prefix event.message.ok';
PHP);

        $result = $this->annotate('event.message.ok');

        self::assertSame([], $result[0]->literalHints);
        self::assertFalse($result[0]->isUncertain());
    }

    public function testDoesNotScanTemplatesOrPublicResources(): void
    {
        $this->writeFile('Resources/Private/Templates/Page.php', "<?php\n\$k = 'event.message.ok';\n");

        self::assertSame([], $this->annotate('event.message.ok')[0]->literalHints);
    }

    public function testKeepsExistingDynamicCandidatesAndLeavesOtherOrphansAlone(): void
    {
        $this->writeFile('Classes/Service.php', "<?php\n\$k = 'a.b';\n");
        $candidate = new DynamicReferenceCandidate('c.', 'Classes/X.php', 1);
        $orphans = [
            new OrphanResult(self::FILE.'a.b', [$candidate]),
            new OrphanResult(self::FILE.'c.d'),
        ];

        $result = (new LiteralHintMatcher())->annotate($orphans, $this->extPath);

        self::assertSame([$candidate], $result[0]->dynamicCandidates);
        self::assertCount(1, $result[0]->literalHints);
        self::assertSame([], $result[1]->literalHints);
    }

    public function testAnOrphanWithOnlyADynamicCandidateIsUncertain(): void
    {
        self::assertTrue((new OrphanResult(self::FILE.'a', [new DynamicReferenceCandidate('a', 'x.php', 1)]))->isUncertain());
        self::assertFalse((new OrphanResult(self::FILE.'a'))->isUncertain());
    }

    /**
     * @return list<OrphanResult>
     */
    private function annotate(string $shortKey): array
    {
        return (new LiteralHintMatcher())->annotate([new OrphanResult(self::FILE.$shortKey)], $this->extPath);
    }

    private function writeFile(string $relativePath, string $content): void
    {
        $path = $this->extPath.'/'.$relativePath;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o777, true);
        }
        file_put_contents($path, $content);
    }

    private function removeDirectory(string $path): void
    {
        foreach (scandir($path) ?: [] as $item) {
            if ('.' === $item || '..' === $item) {
                continue;
            }
            is_dir($path.'/'.$item) ? $this->removeDirectory($path.'/'.$item) : unlink($path.'/'.$item);
        }
        rmdir($path);
    }
}
