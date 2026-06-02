<?php

declare(strict_types=1);

/*
 * This file is part of the "translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3TranslationValidator\Command;

use KonradMichalik\Typo3TranslationValidator\Detector\{MissingReferenceDetector, OrphanDetector};
use KonradMichalik\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use KonradMichalik\Typo3TranslationValidator\Renderer\{CliReportRenderer, GitHubReportRenderer, JsonReportRenderer, ReportRendererInterface};
use KonradMichalik\Typo3TranslationValidator\Result\{OrphanReport, ReferenceOccurrence, ReportStats};
use KonradMichalik\Typo3TranslationValidator\Scanner\CompositeScanner;
use KonradMichalik\Typo3TranslationValidator\Service\{DefinedKeyCollector, ExtensionConfigLoader, ExtensionPathResolver, ExtensionTargetSelector};
use KonradMichalik\Typo3TranslationValidator\Utility\{LllPath, StringUtility};
use MoveElevator\ComposerTranslationValidator\Result\FormatType;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
use function in_array;
use function sprintf;

/**
 * FindOrphansCommand.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FindOrphansCommand extends Command
{
    public function __construct(
        private readonly ExtensionPathResolver $pathResolver,
        private readonly ExtensionTargetSelector $targetSelector,
        private readonly DefinedKeyCollector $definedKeyCollector,
        private readonly CompositeScanner $scanner,
        private readonly OrphanDetector $orphanDetector,
        private readonly MissingReferenceDetector $missingDetector,
        private readonly ExtensionConfigLoader $configLoader,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Detect orphan (unused) translation keys in TYPO3 extensions.')
            ->addArgument(
                'extension',
                InputArgument::OPTIONAL,
                'Extension key to scan (omit when using --all or --include).',
            )
            ->addOption('all', null, InputOption::VALUE_NONE, 'Scan all own extensions (outside vendor/typo3/*).')
            ->addOption('vendor', null, InputOption::VALUE_REQUIRED, 'Comma-separated vendor filter for --all.')
            ->addOption('include', null, InputOption::VALUE_REQUIRED, 'Explicit comma-separated extension list.')
            ->addOption('include-missing', null, InputOption::VALUE_NONE, 'Also report references (Fluid/TCA/PHP) that point to undefined translation keys.')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: cli, json or github.', 'cli')
            ->addOption(
                'fail-on',
                null,
                InputOption::VALUE_REQUIRED,
                'Comma-separated finding kinds that should cause a non-zero exit: orphan, missing, any. '
                .'Including "missing" implies --include-missing.',
            )
            ->addUsage('my_extension')
            ->addUsage('--all --vendor=acme')
            ->addUsage('my_extension --include-missing')
            ->addUsage('my_extension --fail-on=orphan')
            ->addUsage('my_extension --fail-on=any')
            ->addUsage('my_extension --format=github')
            ->addUsage('my_extension --include-missing --format=json');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $format = $this->resolveFormat($input, $io);
        if (null === $format) {
            return Command::FAILURE;
        }

        $extensions = $this->resolveExtensions($input, $io, $format);
        if (null === $extensions) {
            return Command::FAILURE;
        }
        if ([] === $extensions) {
            return Command::SUCCESS;
        }

        $failOn = $this->parseFailOn((string) ($input->getOption('fail-on') ?? ''), $io);
        if (null === $failOn) {
            return Command::FAILURE;
        }

        $failOnOrphans = in_array('orphan', $failOn, true);
        $failOnMissing = in_array('missing', $failOn, true);
        $includeMissing = (bool) $input->getOption('include-missing') || $failOnMissing;

        $renderer = $this->createRenderer($format, $io, $output, $includeMissing);
        $startNs = hrtime(true);
        $totals = $this->runScans($extensions, $includeMissing, $renderer, $io);
        if (null === $totals) {
            return Command::FAILURE;
        }

        $renderer->finish();

        if (FormatType::CLI === $format && $io->isVerbose()) {
            $io->writeln(sprintf(
                '<fg=gray>Scanned %d extension(s) in %d ms total.</>',
                count($extensions),
                (int) round((hrtime(true) - $startNs) / 1_000_000),
            ));
        }

        [$totalOrphans, $totalMissing] = $totals;
        $orphanFail = $failOnOrphans && $totalOrphans > 0;
        $missingFail = $failOnMissing && $totalMissing > 0;

        return $orphanFail || $missingFail ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param list<string> $extensions
     *
     * @return array{0: int, 1: int}|null [totalOrphans, totalMissing] or null on scan failure
     */
    private function runScans(array $extensions, bool $includeMissing, ReportRendererInterface $renderer, SymfonyStyle $io): ?array
    {
        $totalOrphans = 0;
        $totalMissing = 0;

        foreach ($extensions as $extensionKey) {
            $report = $this->scanExtension($extensionKey, $includeMissing, $io);
            if (null === $report) {
                return null;
            }

            $renderer->renderReport($report);
            $totalOrphans += count($report->orphans);
            $totalMissing += count($report->missingReferences);
        }

        return [$totalOrphans, $totalMissing];
    }

    private function resolveFormat(InputInterface $input, SymfonyStyle $io): ?FormatType
    {
        $format = FormatType::tryFrom((string) ($input->getOption('format') ?? 'cli'));
        if (null === $format) {
            $io->error('Invalid --format value. Allowed: cli, json, github.');

            return null;
        }

        if (FormatType::CLI === $format) {
            $io->title('Orphan Detection');
        }

        return $format;
    }

    /**
     * @return list<string>|null null = configuration error, [] = no extensions matched (success)
     */
    private function resolveExtensions(InputInterface $input, SymfonyStyle $io, FormatType $format): ?array
    {
        $extensions = $this->targetSelector->select($input, $io);
        if (null === $extensions) {
            return null;
        }
        if ([] === $extensions && FormatType::CLI === $format) {
            $io->warning('No extensions to scan.');
        }

        return $extensions;
    }

    private function createRenderer(
        FormatType $format,
        SymfonyStyle $io,
        OutputInterface $output,
        bool $includeMissing,
    ): ReportRendererInterface {
        return match ($format) {
            FormatType::JSON => new JsonReportRenderer($output, $includeMissing),
            FormatType::GITHUB => new GitHubReportRenderer($output, $includeMissing),
            FormatType::CLI => new CliReportRenderer($io, $includeMissing),
        };
    }

    /**
     * Parse `--fail-on=orphan,missing` (or `any`) into a normalised list.
     *
     * @return list<string>|null returns null when an invalid value was provided (already reported)
     */
    private function parseFailOn(string $raw, SymfonyStyle $io): ?array
    {
        $levels = StringUtility::splitCsv($raw);
        if (in_array('any', $levels, true)) {
            $levels = ['orphan', 'missing'];
        }

        foreach ($levels as $level) {
            if (!in_array($level, ['orphan', 'missing'], true)) {
                $io->error(sprintf('Invalid --fail-on value "%s". Allowed: orphan, missing, any.', $level));

                return null;
            }
        }

        return $levels;
    }

    private function scanExtension(string $extensionKey, bool $includeMissing, SymfonyStyle $io): ?OrphanReport
    {
        try {
            $extensionPath = $this->pathResolver->resolve($extensionKey);
        } catch (ExtensionNotFoundException $exception) {
            $io->error($exception->getMessage());

            return null;
        }

        $startNs = hrtime(true);

        $definedKeys = $this->definedKeyCollector->collect($extensionKey, $extensionPath);
        $occurrences = $this->scanner->scan($extensionKey, $extensionPath);
        $referencedKeys = array_values(array_unique(array_map(static fn ($occurrence) => $occurrence->key, $occurrences)));
        $suppressions = $this->configLoader->loadSuppressions($extensionPath);

        $orphans = $this->orphanDetector->detect($definedKeys, $referencedKeys, $suppressions);
        $missing = $includeMissing
            ? $this->missingDetector->detect($extensionKey, $definedKeys, $occurrences, $suppressions)
            : [];

        $stats = new ReportStats(
            durationMs: (int) round((hrtime(true) - $startNs) / 1_000_000),
            xliffFileCount: $this->countDistinctXliffFiles($definedKeys),
            referenceSourceFileCount: $this->countDistinctSourceFiles($occurrences),
        );

        return new OrphanReport(
            extensionKey: $extensionKey,
            totalDefined: count($definedKeys),
            totalReferenced: count($referencedKeys),
            orphans: $orphans,
            missingReferences: $missing,
            stats: $stats,
        );
    }

    /**
     * @param list<string> $definedKeys
     */
    private function countDistinctXliffFiles(array $definedKeys): int
    {
        $files = [];
        foreach ($definedKeys as $key) {
            [$file] = LllPath::split($key);
            if ('' !== $file) {
                $files[$file] = true;
            }
        }

        return count($files);
    }

    /**
     * @param list<ReferenceOccurrence> $occurrences
     */
    private function countDistinctSourceFiles(array $occurrences): int
    {
        $files = [];
        foreach ($occurrences as $occurrence) {
            $files[$occurrence->file] = true;
        }

        return count($files);
    }
}
