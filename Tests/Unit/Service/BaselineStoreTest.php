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

use KonradMichalik\Typo3TranslationValidator\Result\{MissingReferenceResult, OrphanReport, OrphanResult, ReferenceOccurrence};
use KonradMichalik\Typo3TranslationValidator\Service\BaselineStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * BaselineStoreTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class BaselineStoreTest extends TestCase
{
    private string $sandbox;

    private BaselineStore $store;

    protected function setUp(): void
    {
        $this->sandbox = sys_get_temp_dir().'/typo3_translation_validator_baseline_'.bin2hex(random_bytes(8));
        mkdir($this->sandbox, 0o777, true);
        $this->store = new BaselineStore();
    }

    protected function tearDown(): void
    {
        @unlink($this->sandbox.'/baseline.json');
        @unlink($this->sandbox.'/nested/baseline.json');
        @rmdir($this->sandbox.'/nested');
        @rmdir($this->sandbox);
    }

    public function testLoadReturnsNullWhenFileDoesNotExist(): void
    {
        self::assertNull($this->store->load($this->sandbox.'/baseline.json'));
    }

    public function testWriteThenLoadRoundTripsOrphansAndMissingReferences(): void
    {
        $path = $this->sandbox.'/baseline.json';

        $this->store->write($path, $this->report(
            orphans: ['LLL:EXT:my_ext/.../locallang.xlf:legacy'],
            missing: [['LLL:EXT:my_ext/.../locallang.xlf:typo', 'Classes/Foo.php', 12]],
        ), '2026-06-23');

        $baseline = $this->store->load($path);

        self::assertNotNull($baseline);
        self::assertTrue($baseline->containsOrphan('LLL:EXT:my_ext/.../locallang.xlf:legacy'));
        self::assertTrue($baseline->containsMissingReference('LLL:EXT:my_ext/.../locallang.xlf:typo', 'Classes/Foo.php'));
    }

    public function testWriteProducesDeterministicSortedOutput(): void
    {
        $path = $this->sandbox.'/baseline.json';

        $this->store->write($path, $this->report(
            orphans: ['LLL:EXT:my_ext/.../locallang.xlf:b', 'LLL:EXT:my_ext/.../locallang.xlf:a'],
            missing: [],
        ), '2026-06-23');

        $data = json_decode((string) file_get_contents($path), true);

        self::assertSame('2026-06-23', $data['generatedAt']);
        self::assertSame([
            'LLL:EXT:my_ext/.../locallang.xlf:a',
            'LLL:EXT:my_ext/.../locallang.xlf:b',
        ], $data['orphans']);
    }

    public function testWriteDeduplicatesMissingReferenceOccurrencesPerFile(): void
    {
        $path = $this->sandbox.'/baseline.json';

        $this->store->write($path, $this->report(
            orphans: [],
            missing: [
                ['LLL:EXT:my_ext/.../locallang.xlf:typo', 'Classes/Foo.php', 12],
                ['LLL:EXT:my_ext/.../locallang.xlf:typo', 'Classes/Foo.php', 34],
            ],
        ), '2026-06-23');

        $data = json_decode((string) file_get_contents($path), true);

        self::assertSame([
            ['key' => 'LLL:EXT:my_ext/.../locallang.xlf:typo', 'file' => 'Classes/Foo.php'],
        ], $data['missingReferences']);
    }

    public function testWriteCreatesMissingParentDirectories(): void
    {
        $path = $this->sandbox.'/nested/baseline.json';

        $this->store->write($path, $this->report(orphans: [], missing: []), '2026-06-23');

        self::assertFileExists($path);
    }

    public function testLoadThrowsOnMalformedJson(): void
    {
        $path = $this->sandbox.'/baseline.json';
        file_put_contents($path, '{ this is not json');

        $this->expectException(RuntimeException::class);

        $this->store->load($path);
    }

    public function testLoadThrowsWhenJsonRootIsNotAnObject(): void
    {
        $path = $this->sandbox.'/baseline.json';
        file_put_contents($path, '"just a string"');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1788928389);

        $this->store->load($path);
    }

    public function testLoadReturnsEmptyBaselineWhenOrphansAndMissingReferencesAreMissing(): void
    {
        $path = $this->sandbox.'/baseline.json';
        file_put_contents($path, json_encode(['generatedAt' => '2026-06-23']));

        $baseline = $this->store->load($path);

        self::assertNotNull($baseline);
        self::assertFalse($baseline->containsOrphan('any.key'));
    }

    public function testLoadFiltersNonStringOrphanEntries(): void
    {
        $path = $this->sandbox.'/baseline.json';
        file_put_contents($path, json_encode([
            'orphans' => ['valid.key', 42, '', null, 'another.key'],
            'missingReferences' => [],
        ]));

        $baseline = $this->store->load($path);

        self::assertNotNull($baseline);
        self::assertTrue($baseline->containsOrphan('valid.key'));
        self::assertTrue($baseline->containsOrphan('another.key'));
        self::assertFalse($baseline->containsOrphan(''));
    }

    public function testLoadFiltersMalformedMissingReferenceEntries(): void
    {
        $path = $this->sandbox.'/baseline.json';
        file_put_contents($path, json_encode([
            'orphans' => [],
            'missingReferences' => [
                ['key' => 'valid.key', 'file' => 'Classes/Foo.php'],
                'not-an-array',
                ['key' => '', 'file' => 'Classes/Bar.php'],
                ['file' => 'Classes/Baz.php'],
                ['key' => 'no-file'],
            ],
        ]));

        $baseline = $this->store->load($path);

        self::assertNotNull($baseline);
        self::assertTrue($baseline->containsMissingReference('valid.key', 'Classes/Foo.php'));
        self::assertFalse($baseline->containsMissingReference('', 'Classes/Bar.php'));
    }

    public function testRefusesToWriteThroughASymlinkedBaselinePath(): void
    {
        // A scanned package can commit its baseline path as a symlink;
        // file_put_contents would follow it and write outside the extension.
        $outside = sys_get_temp_dir().'/translation-validator-symlink-target-'.bin2hex(random_bytes(8));
        $link = sys_get_temp_dir().'/translation-validator-symlink-'.bin2hex(random_bytes(8)).'.json';
        symlink($outside, $link);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('is a symbolic link');
            $this->store->write($link, $this->report(['LLL:EXT:my_ext/x.xlf:a'], []), '2026-01-01');
        } finally {
            @unlink($link);
            @unlink($outside);
        }
    }

    public function testSubstitutesInvalidUtf8InKeysInsteadOfAbortingTheWrite(): void
    {
        $path = sys_get_temp_dir().'/translation-validator-utf8-'.bin2hex(random_bytes(8)).'.json';

        try {
            $this->store->write($path, new OrphanReport(
                extensionKey: 'my_ext',
                totalDefined: 1,
                totalReferenced: 0,
                orphans: [new OrphanResult("LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:bad\xFFkey")],
            ), '2026-01-01');

            $decoded = json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
            self::assertCount(1, $decoded['orphans']);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param list<string>                         $orphans
     * @param list<array{0:string,1:string,2:int}> $missing [key, file, line]
     */
    private function report(array $orphans, array $missing): OrphanReport
    {
        $byKey = [];
        foreach ($missing as [$key, $file, $line]) {
            $byKey[$key][] = new ReferenceOccurrence($key, $file, $line);
        }

        $missingResults = [];
        foreach ($byKey as $key => $occurrences) {
            $missingResults[] = new MissingReferenceResult($key, $occurrences);
        }

        return new OrphanReport(
            extensionKey: 'my_ext',
            totalDefined: 10,
            totalReferenced: 5,
            orphans: array_map(static fn (string $k): OrphanResult => new OrphanResult($k), $orphans),
            missingReferences: $missingResults,
        );
    }
}
