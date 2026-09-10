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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Renderer;

use KonradMichalik\Typo3TranslationValidator\Renderer\GitHubReportRenderer;
use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, MissingReferenceResult, OrphanReport, OrphanResult, ReferenceOccurrence};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * GitHubReportRendererTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class GitHubReportRendererTest extends TestCase
{
    public function testEmitsWarningAnnotationForEachOrphan(): void
    {
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 0,
            orphans: [
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:unused'),
            ],
        ));
        $renderer->finish();

        $text = $output->fetch();
        self::assertStringContainsString(
            '::warning file=Resources/Private/Language/locallang.xlf::Orphan translation key in my_ext: unused',
            $text,
        );
    }

    public function testAppendsDynamicCandidateHintToOrphanWarningMessage(): void
    {
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 0,
            orphans: [
                new OrphanResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:history.record.set',
                    [new DynamicReferenceCandidate('history.record.', 'Classes/Utility/DiffUtility.php', 42)],
                ),
            ],
        ));
        $renderer->finish();

        $text = $output->fetch();
        self::assertStringContainsString('possibly referenced dynamically', $text);
        self::assertStringContainsString('Classes/Utility/DiffUtility.php', $text);
        self::assertStringContainsString('history.record.*', $text);
    }

    public function testIncludesLineForMissingReferenceWhenIncludeMissing(): void
    {
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, true);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 0,
            totalReferenced: 1,
            orphans: [],
            missingReferences: [
                new MissingReferenceResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo',
                    [new ReferenceOccurrence('x', 'Templates/Demo.html', 12)],
                ),
            ],
        ));
        $renderer->finish();

        self::assertStringContainsString(
            '::warning file=Templates/Demo.html,line=12::Missing translation key in my_ext: typo',
            $output->fetch(),
        );
    }

    public function testSkipsMissingReferencesWhenIncludeMissingIsFalse(): void
    {
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 0,
            totalReferenced: 1,
            orphans: [],
            missingReferences: [
                new MissingReferenceResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo',
                    [new ReferenceOccurrence('x', 'Templates/Demo.html', 12)],
                ),
            ],
        ));
        $renderer->finish();

        self::assertSame('', trim($output->fetch()));
    }

    public function testPercentEncodesControlCharactersInMessage(): void
    {
        // Workflow commands treat `::`, `%`, `\r`, `\n`, `,` as control chars.
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 0,
            orphans: [
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:colon:in:key'),
            ],
        ));
        $renderer->finish();

        $text = $output->fetch();
        // The colons inside the key value must be encoded, otherwise GitHub
        // parses them as the end of the command preamble.
        self::assertStringContainsString('colon%3Ain%3Akey', $text);
    }
}
