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

namespace KonradMichalik\Typo3TranslationValidator\Tests\Functional\Command;

use KonradMichalik\Typo3TranslationValidator\Command\FindOrphansCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * FindOrphansCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FindOrphansCommandTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'konradmichalik/typo3-translation-validator',
        '../Tests/Acceptance/Fixtures/packages/translation_test',
    ];

    private CommandTester $commandTester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->commandTester = new CommandTester($this->get(FindOrphansCommand::class));
    }

    public function testScansSingleExtensionAndReportsOrphans(): void
    {
        $exitCode = $this->commandTester->execute(['extensions' => ['translation_test']]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $this->commandTester->getDisplay();
        self::assertStringContainsString('Extension: translation_test', $display);
        self::assertStringContainsString('orphan.legacy.title', $display);
    }

    public function testReportsOrphansFromXliff20Files(): void
    {
        // locallang_v2_orphans.xlf uses the TYPO3 v14 XLIFF 2.0 schema
        // (<unit><segment><source>) — orphan keys defined there must surface
        // alongside the v1.2 ones, proving the upstream parser's isVersion2
        // path is wired through DefinedKeyCollector end-to-end.
        $this->commandTester->execute(['extensions' => ['translation_test']]);

        $display = $this->commandTester->getDisplay();
        self::assertStringContainsString('orphan.v2.legacy.title', $display);
        self::assertStringContainsString('orphan.v2.deprecated.button', $display);
    }

    public function testFailsWhenFailOnOrphanIsSetAndOrphansExist(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--fail-on' => 'orphan',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
    }

    public function testIncludeMissingReportsBrokenReferencesWithFileAndLine(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--include-missing' => true,
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $this->commandTester->getDisplay();
        self::assertMatchesRegularExpression('/missing reference/i', $display);
    }

    public function testReturnsFailureForInvalidFormat(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--format' => 'xml',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Invalid --format', $this->commandTester->getDisplay());
    }

    public function testCustomTranslationHelperKeyIsCountedAsReferenced(): void
    {
        // referenced.helper.title is referenced via $this->translate('…') in
        // HelperService.php. With `translationHelperMethods: [translate]` in
        // the fixture YAML this key must NOT appear as orphan.
        $this->commandTester->execute(['extensions' => ['translation_test']]);

        $display = $this->commandTester->getDisplay();
        self::assertStringNotContainsString('referenced.helper.title', $display);
    }

    public function testIgnorePathsSuppressesMissingReferencesFromMatchingFiles(): void
    {
        // SilencedService.php deliberately references a key that does not exist.
        // The fixture's `ignorePaths: ['Classes/Service/Ignored/**']` keeps that
        // finding out of the missing-reference report.
        $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--include-missing' => true,
        ]);

        $display = $this->commandTester->getDisplay();
        self::assertStringNotContainsString('does.not.exist.silenced', $display);
        self::assertStringNotContainsString('SilencedService.php', $display);
    }

    public function testEmitsJsonPayloadWhenFormatIsJson(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--format' => 'json',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $payload = json_decode($this->commandTester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertArrayHasKey('extensions', $payload);
        self::assertSame('translation_test', $payload['extensions'][0]['extension']);
    }
}
