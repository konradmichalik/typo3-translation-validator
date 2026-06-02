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

use KonradMichalik\Typo3TranslationValidator\Service\{ExtensionDiscoveryService, ExtensionTargetSelector};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\{ArrayInput, InputArgument, InputDefinition, InputOption};
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * ExtensionTargetSelectorTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ExtensionTargetSelectorTest extends TestCase
{
    private BufferedOutput $output;

    private SymfonyStyle $io;

    protected function setUp(): void
    {
        $this->output = new BufferedOutput();
        $this->io = new SymfonyStyle(new ArrayInput([]), $this->output);
    }

    public function testReturnsPositionalExtensionsAsIs(): void
    {
        $selector = new ExtensionTargetSelector($this->discoveryReturning([]));

        self::assertSame(['ext_a', 'ext_b'], $selector->select($this->inputWith(['ext_a', 'ext_b']), $this->io));
    }

    public function testReturnsDiscoveredExtensionsForVendorOption(): void
    {
        $selector = new ExtensionTargetSelector($this->discoveryReturning([
            'ext_b' => '/path/b',
            'ext_a' => '/path/a',
        ]));

        $result = $selector->select($this->inputWith([], 'acme'), $this->io);

        self::assertSame(['ext_a', 'ext_b'], $result);
    }

    public function testWarnsAndReturnsEmptyListWhenVendorMatchesNothing(): void
    {
        $selector = new ExtensionTargetSelector($this->discoveryReturning([]));

        $result = $selector->select($this->inputWith([], 'unknown'), $this->io);

        self::assertSame([], $result);
        self::assertStringContainsString('No extensions found for vendor filter "unknown"', $this->output->fetch());
    }

    public function testReturnsNullWhenExtensionsAndVendorCombined(): void
    {
        $selector = new ExtensionTargetSelector($this->discoveryReturning([]));

        $result = $selector->select($this->inputWith(['ext_a'], 'acme'), $this->io);

        self::assertNull($result);
        self::assertStringContainsString('Cannot combine extension keys with --vendor', $this->output->fetch());
    }

    public function testReturnsNullWhenNoArgumentAndNoVendor(): void
    {
        $selector = new ExtensionTargetSelector($this->discoveryReturning([]));

        $result = $selector->select($this->inputWith([], ''), $this->io);

        self::assertNull($result);
        self::assertStringContainsString('No extension specified', $this->output->fetch());
    }

    /**
     * @param list<string> $extensions
     */
    private function inputWith(array $extensions, string $vendor = ''): ArrayInput
    {
        $definition = new InputDefinition([
            new InputArgument('extensions', InputArgument::IS_ARRAY | InputArgument::OPTIONAL),
            new InputOption('vendor', null, InputOption::VALUE_REQUIRED),
        ]);

        $params = [];
        if ([] !== $extensions) {
            $params['extensions'] = $extensions;
        }
        if ('' !== $vendor) {
            $params['--vendor'] = $vendor;
        }

        return new ArrayInput($params, $definition);
    }

    /**
     * @param array<string, string> $extensions
     */
    private function discoveryReturning(array $extensions): ExtensionDiscoveryService
    {
        $mock = $this->createMock(ExtensionDiscoveryService::class);
        $mock->method('findOwnExtensions')->willReturn($extensions);

        return $mock;
    }
}
