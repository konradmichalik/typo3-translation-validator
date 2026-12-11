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

    public function testAppendsLiteralHintToOrphanWarningMessage(): void
    {
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport('my_ext', 1, 0, [new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:event.ok', [], [new ReferenceOccurrence('event.ok', 'Classes/Service.php', 7)])]));

        self::assertStringContainsString('possibly unused, also a string literal at Classes/Service.php:7', $output->fetch());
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

    public function testEncodesColonsInPropertyValuesButNotInTheMessage(): void
    {
        // Matches @actions/core: `escapeProperty` encodes `:` and `,` because
        // they delimit the parameter list; `escapeData` (the message) does not,
        // so keys stay readable in the annotation text.
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 0,
            orphans: [
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang,db.xlf:colon:in:key'),
            ],
        ));
        $renderer->finish();

        $text = $output->fetch();
        self::assertStringContainsString('file=Resources/Private/Language/locallang%2Cdb.xlf::', $text);
        self::assertStringContainsString('colon:in:key', $text);
    }

    public function testEncodesNewlinesSoAKeyCannotForgeAWorkflowCommand(): void
    {
        // XLIFF ids can carry `&#10;`. Left unescaped, the line break would let
        // a translation file emit arbitrary workflow commands into the job log.
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, false);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 0,
            orphans: [
                new OrphanResult("LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:evil\n::error::forged"),
            ],
        ));
        $renderer->finish();

        $text = $output->fetch();
        self::assertStringContainsString('evil%0A::error::forged', $text);
        self::assertSame(1, substr_count(trim($text), "\n") + 1, 'annotation must stay on a single line');
    }

    public function testPrependsThePathPrefixSoAnnotationsResolveFromTheWorkspaceRoot(): void
    {
        $output = new BufferedOutput();
        $renderer = new GitHubReportRenderer($output, true);

        $renderer->renderReport(new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 1,
            totalReferenced: 1,
            orphans: [
                new OrphanResult('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:orphan.key'),
            ],
            missingReferences: [
                new MissingReferenceResult(
                    'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:missing.key',
                    [new ReferenceOccurrence('Resources/Private/Templates/Demo.html', 'Resources/Private/Templates/Demo.html', 7)],
                ),
            ],
            pathPrefix: 'packages/my_ext/',
        ));
        $renderer->finish();

        $text = $output->fetch();
        self::assertStringContainsString('file=packages/my_ext/Resources/Private/Language/locallang.xlf::', $text);
        self::assertStringContainsString('file=packages/my_ext/Resources/Private/Templates/Demo.html,line=7::', $text);
    }
}
