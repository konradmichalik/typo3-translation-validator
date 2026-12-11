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

use KonradMichalik\Typo3TranslationValidator\Command\ValidateCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * ValidateCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ValidateCommandTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'konradmichalik/typo3-translation-validator',
        '../Tests/Acceptance/Fixtures/packages/translation_test',
    ];

    private CommandTester $commandTester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->commandTester = new CommandTester($this->get(ValidateCommand::class));
    }

    public function testValidatesSingleExtensionAndReportsFindings(): void
    {
        $exitCode = $this->commandTester->execute(['extensions' => ['translation_test']]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Extension: translation_test', $this->commandTester->getDisplay());
    }

    public function testReturnsFailureForInvalidFormat(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--format' => 'xml',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Invalid output format', $this->commandTester->getDisplay());
    }

    public function testReturnsFailureWhenExtensionNotInstalled(): void
    {
        $exitCode = $this->commandTester->execute(['extensions' => ['does_not_exist']]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('does_not_exist', $this->commandTester->getDisplay());
    }

    public function testJsonOutputIsParseableAndFreeOfHumanReadableDecorations(): void
    {
        // The title banner and per-extension section headings must not be
        // written when a machine-readable format was requested — they would
        // make the payload unparseable for `jq` and friends.
        // Warnings of the validator library go to stderr, so capture it separately.
        $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--format' => 'json',
        ], ['capture_stderr_separately' => true]);

        $display = $this->commandTester->getDisplay();
        self::assertStringNotContainsString('Translation Validator', $display);
        self::assertStringNotContainsString('Extension: translation_test', $display);
        self::assertIsArray(json_decode($display, true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testFiltersValidatorsViaOnlyOption(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--only' => \MoveElevator\ComposerTranslationValidator\Validator\MismatchValidator::class,
        ]);

        // Mismatch validator produces findings against the fixture
        self::assertSame(Command::FAILURE, $exitCode);
    }

    public function testRejectsAnUnknownClassInOnlyInsteadOfAborting(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--only' => 'Foo\\Bar',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('The "only" setting contains no valid validators', $this->commandTester->getDisplay());
    }

    public function testRejectsAClassInOnlyThatIsNotAValidator(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--only' => 'ArrayObject',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('The "only" setting contains no valid validators', $this->commandTester->getDisplay());
    }

    public function testRunsTheValidOnlyEntriesAndReportsTheRejectedOne(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--only' => 'MoveElevator\\ComposerTranslationValidator\\Validator\\MismatchValidator,Foo\\Bar',
        ]);

        $display = $this->commandTester->getDisplay();
        self::assertStringContainsString('The class "Foo\\Bar" does not exist', $display);
        self::assertStringNotContainsString('contains no valid validators', $display);
        self::assertStringContainsString('MismatchValidator', $display);
        self::assertSame(Command::FAILURE, $exitCode);
    }

    public function testKeepsStdoutFreeOfTheValidatorErrorForMachineReadableFormats(): void
    {
        $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--only' => 'Foo\\Bar',
            '--format' => 'json',
        ], ['capture_stderr_separately' => true]);

        self::assertSame('', $this->commandTester->getDisplay());
        self::assertStringContainsString('contains no valid validators', $this->commandTester->getErrorOutput());
    }

    public function testRejectsASkipListWithoutAnyValidValidator(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--skip' => 'Foo\\Bar',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('The "skip" setting contains no valid validators', $this->commandTester->getDisplay());
    }

    public function testRejectsAnUnknownFailOnValue(): void
    {
        $exitCode = $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--fail-on' => 'waring',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Invalid --fail-on value "waring"', $this->commandTester->getDisplay());
    }

    public function testAcceptsTheWarningFailOnValue(): void
    {
        $this->commandTester->execute([
            'extensions' => ['translation_test'],
            '--fail-on' => 'warning',
        ]);

        self::assertStringNotContainsString('Invalid --fail-on value', $this->commandTester->getDisplay());
    }

    public function testVendorOptionSelectsExtensionsByTheVendorOfTheComposerName(): void
    {
        $this->commandTester->execute(['--vendor' => 'test']);

        self::assertStringContainsString('Extension: translation_test', $this->commandTester->getDisplay());
    }

    public function testVendorOptionDoesNotMatchADirectoryNameInThePackagePath(): void
    {
        $this->commandTester->execute(['--vendor' => 'html']);

        self::assertStringContainsString('No extensions found for vendor filter "html"', $this->commandTester->getDisplay());
    }
}
