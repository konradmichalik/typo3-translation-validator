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

use KonradMichalik\Typo3TranslationValidator\Detector\MissingReferenceDetector;
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use PHPUnit\Framework\TestCase;

/**
 * MissingReferenceDetectorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class MissingReferenceDetectorTest extends TestCase
{
    private MissingReferenceDetector $detector;

    protected function setUp(): void
    {
        $this->detector = new MissingReferenceDetector();
    }

    public function testReturnsEmptyListWhenEveryReferenceIsDefined(): void
    {
        $defined = [
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b',
        ];
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:a', 'a.html', 1),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:b', 'b.html', 1),
        ];

        self::assertSame([], $this->detector->detect('my_ext', $defined, $occurrences));
    }

    public function testReportsReferencesNotPresentInDefinitionsWithSourceLocations(): void
    {
        $defined = ['LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:exists'];
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:exists', 'a.html', 1),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', 'Templates/Demo.html', 5),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:also.missing', 'Classes/Service/Demo.php', 12),
        ];

        $missing = $this->detector->detect('my_ext', $defined, $occurrences);

        // Findings are keyed and sorted by LLL path, so `also.missing` precedes
        // `typo` regardless of the order the scanners produced them in.
        self::assertCount(2, $missing);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:also.missing', $missing[0]->key);
        self::assertCount(1, $missing[0]->occurrences);
        self::assertSame('Classes/Service/Demo.php', $missing[0]->occurrences[0]->file);
        self::assertSame(12, $missing[0]->occurrences[0]->line);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', $missing[1]->key);
        self::assertSame('Templates/Demo.html', $missing[1]->occurrences[0]->file);
        self::assertSame(5, $missing[1]->occurrences[0]->line);
    }

    public function testDoesNotReportReferencesThatCarryAFluidDefaultArgument(): void
    {
        // A `f:translate` with an explicit `default` cannot fail at runtime, so an
        // undefined key behind such a reference is intentional, not a missing reference.
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:mail.signature', 'Layouts/Email.html', 55, hasDefault: true),
        ];

        self::assertSame([], $this->detector->detect('my_ext', [], $occurrences));
    }

    public function testDoesNotReportReferencesOfForeignViewHelpers(): void
    {
        // `{freeCap:translate(...)}` resolves by the other extension's rules, which are unknown here.
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:notice', 'Templates/Form.html', 3, foreignViewHelper: true),
        ];

        self::assertSame([], $this->detector->detect('my_ext', [], $occurrences));
    }

    public function testStillReportsKeyWhenAnotherOccurrenceLacksADefault(): void
    {
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:shared', 'Layouts/Email.html', 55, hasDefault: true),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:shared', 'Templates/Other.html', 7),
        ];

        $missing = $this->detector->detect('my_ext', [], $occurrences);

        self::assertCount(1, $missing);
        self::assertCount(1, $missing[0]->occurrences);
        self::assertSame('Templates/Other.html', $missing[0]->occurrences[0]->file);
    }

    public function testFiltersOutCrossExtensionReferences(): void
    {
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:other_ext/Resources/Private/Language/locallang.xlf:x', 'a.html', 1),
            new ReferenceOccurrence('LLL:EXT:typo3/cms-backend/Resources/Private/Language/locallang.xlf:y', 'b.html', 2),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:local.typo', 'c.html', 3),
        ];

        $missing = $this->detector->detect('my_ext', [], $occurrences);

        self::assertCount(1, $missing);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:local.typo', $missing[0]->key);
    }

    public function testHonoursSuppressionPatterns(): void
    {
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.error.required', 'Demo.html', 4),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', 'Demo.html', 9),
        ];

        $missing = $this->detector->detect('my_ext', [], $occurrences, ['form.error.*']);

        // form.error.required swallowed — only typo remains
        self::assertCount(1, $missing);
        self::assertSame('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo', $missing[0]->key);
    }

    public function testSuppressesUndefinedReferencesInsideMultiWordExtensionSubdirInTemplates(): void
    {
        // bootstrap-package style: templates under Resources/Private/Templates/IndexedSearch/
        // ship layout overrides for the indexed_search extension. Their bare keys resolve
        // against indexed_search at runtime, not bootstrap_package — so an undefined-in-current-ext
        // reference should not be flagged as missing.
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:bootstrap_package/Resources/Private/Language/locallang.xlf:form.legend',
                'Resources/Private/Templates/IndexedSearch/Search/Search.html',
                20,
            ),
        ];

        $missing = $this->detector->detect('bootstrap_package', [], $occurrences);

        self::assertSame([], $missing);
    }

    public function testSuppressesUndefinedReferencesInsideMultiWordExtensionSubdirInPartials(): void
    {
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:bootstrap_package/Resources/Private/Language/locallang.xlf:result.size',
                'Resources/Private/Partials/IndexedSearch/Searchresult.html',
                13,
            ),
        ];

        $missing = $this->detector->detect('bootstrap_package', [], $occurrences);

        self::assertSame([], $missing);
    }

    public function testReportsUndefinedReferencesInSingleWordControllerSubdir(): void
    {
        // powermail's Templates/Module/CheckBe.html uses bare keys that ARE defined in
        // powermail's own XLIFFs. A typo there is a real bug — single-word PascalCase
        // dirs are ambiguous (controller name vs. extension key) and must not trigger
        // cross-extension suppression.
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:powermail/Resources/Private/Language/locallang.xlf:BackendCheckTitl',
                'Resources/Private/Templates/Module/CheckBe.html',
                9,
            ),
        ];

        $missing = $this->detector->detect('powermail', [], $occurrences);

        self::assertCount(1, $missing);
        self::assertSame(
            'LLL:EXT:powermail/Resources/Private/Language/locallang.xlf:BackendCheckTitl',
            $missing[0]->key,
        );
    }

    public function testReportsUndefinedReferencesAtTemplateRootWithoutSubdir(): void
    {
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:typo',
                'Resources/Private/Templates/Demo.html',
                3,
            ),
        ];

        $missing = $this->detector->detect('my_ext', [], $occurrences);

        self::assertCount(1, $missing);
    }

    public function testDoesNotSuppressWhenSubdirMatchesCurrentExtension(): void
    {
        // When scanning a multi-word extension that has its own controller of the same name
        // (e.g. indexed_search scanning its own Templates/IndexedSearch/), suppression must
        // not kick in — otherwise we'd silence the extension's own typos.
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:indexed_search/Resources/Private/Language/locallang.xlf:form.typo',
                'Resources/Private/Templates/IndexedSearch/Search/Search.html',
                10,
            ),
        ];

        $missing = $this->detector->detect('indexed_search', [], $occurrences);

        self::assertCount(1, $missing);
    }

    public function testIgnorePathsSuppressesOccurrencesUnderMatchingGlob(): void
    {
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:undefined',
                'Resources/Private/Templates/Calendar/Day.html',
                15,
            ),
            new ReferenceOccurrence(
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:undefined',
                'Classes/Service/Controller.php',
                42,
            ),
        ];

        // The Calendar/* path is ignored — only the Classes/ occurrence stays.
        $missing = $this->detector->detect(
            'my_ext',
            [],
            $occurrences,
            [],
            ['Resources/Private/Templates/Calendar/*'],
        );

        self::assertCount(1, $missing);
        self::assertCount(1, $missing[0]->occurrences);
        self::assertSame('Classes/Service/Controller.php', $missing[0]->occurrences[0]->file);
    }

    public function testIgnorePathsDropsEntireFindingIfAllOccurrencesMatch(): void
    {
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:undefined',
                'Resources/Private/Templates/Calendar/Day.html',
                15,
            ),
            new ReferenceOccurrence(
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:undefined',
                'Resources/Private/Templates/Calendar/Month.html',
                30,
            ),
        ];

        $missing = $this->detector->detect(
            'my_ext',
            [],
            $occurrences,
            [],
            ['Resources/Private/Templates/Calendar/*'],
        );

        self::assertSame([], $missing);
    }

    public function testIgnorePathsAcceptsRecursiveGlobs(): void
    {
        // Single `*` already matches `/` since we don't pass FNM_PATHNAME,
        // so users writing `**` get the same recursive semantics intuitively.
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:undefined',
                'Resources/Private/Templates/Calendar/Subfolder/Deep.html',
                10,
            ),
        ];

        $missing = $this->detector->detect(
            'my_ext',
            [],
            $occurrences,
            [],
            ['Resources/Private/Templates/Calendar/**'],
        );

        self::assertSame([], $missing);
    }

    public function testIgnorePathsDoesNotAffectOccurrencesOutsidePattern(): void
    {
        $occurrences = [
            new ReferenceOccurrence(
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:undefined',
                'Resources/Private/Templates/News/Detail.html',
                5,
            ),
        ];

        $missing = $this->detector->detect(
            'my_ext',
            [],
            $occurrences,
            [],
            ['Resources/Private/Templates/Calendar/*'],
        );

        self::assertCount(1, $missing);
    }

    public function testGroupsMultipleOccurrencesUnderSameKey(): void
    {
        $occurrences = [
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dup', 'one.html', 3),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dup', 'two.html', 8),
            new ReferenceOccurrence('LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:dup', 'three.php', 42),
        ];

        $missing = $this->detector->detect('my_ext', [], $occurrences);

        self::assertCount(1, $missing);
        self::assertCount(3, $missing[0]->occurrences);
        self::assertSame(['one.html', 'two.html', 'three.php'], array_map(static fn (ReferenceOccurrence $o) => $o->file, $missing[0]->occurrences));
    }
}
