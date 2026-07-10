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

namespace KonradMichalik\Typo3TranslationValidator\Command;

use KonradMichalik\Typo3TranslationValidator\Detector\{BaselineFilter, DynamicCandidateMatcher, MissingReferenceDetector, OrphanDetector};
use KonradMichalik\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use KonradMichalik\Typo3TranslationValidator\Renderer\{CliReportRenderer, GitHubReportRenderer, JsonReportRenderer, ReportRendererInterface};
use KonradMichalik\Typo3TranslationValidator\Result\{OrphanReport, ReferenceOccurrence, ReportStats};
use KonradMichalik\Typo3TranslationValidator\Scanner\CompositeScanner;
use KonradMichalik\Typo3TranslationValidator\Service\{BaselineStore, DefinedKeyCollector, ExtensionConfigLoader, ExtensionPathResolver, ExtensionTargetSelector};
use KonradMichalik\Typo3TranslationValidator\Utility\{LllPath, StringUtility};
use MoveElevator\ComposerTranslationValidator\Result\FormatType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
use function date;
use function in_array;
use function is_string;
use function sprintf;

/**
 * FindOrphansCommand.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
#[AsCommand(name: 'translations:orphans', description: 'Detect orphan (unused) translation keys in TYPO3 extensions.')]
final class FindOrphansCommand extends Command
{
    private const DEFAULT_BASELINE_RELATIVE_PATH = 'Configuration/TranslationValidator.baseline.json';

    public function __construct(
        private readonly ExtensionPathResolver $pathResolver,
        private readonly ExtensionTargetSelector $targetSelector,
        private readonly DefinedKeyCollector $definedKeyCollector,
        private readonly CompositeScanner $scanner,
        private readonly OrphanDetector $orphanDetector,
        private readonly DynamicCandidateMatcher $dynamicCandidateMatcher,
        private readonly MissingReferenceDetector $missingDetector,
        private readonly ExtensionConfigLoader $configLoader,
        private readonly BaselineStore $baselineStore,
        private readonly BaselineFilter $baselineFilter,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'extensions',
                InputArgument::IS_ARRAY | InputArgument::OPTIONAL,
                'One or more extension keys to scan (omit when using --vendor).',
            )
            ->addOption('vendor', null, InputOption::VALUE_REQUIRED, 'Discover all extensions under the given vendor(s) (comma-separated).')
            ->addOption('include-missing', null, InputOption::VALUE_NONE, 'Also report references (Fluid/TCA/PHP) that point to undefined translation keys.')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: cli, json or github.', 'cli')
            ->addOption(
                'fail-on',
                null,
                InputOption::VALUE_REQUIRED,
                'Comma-separated finding kinds that should cause a non-zero exit: orphan, missing, any. '
                .'Including "missing" implies --include-missing.',
            )
            ->addOption('baseline', null, InputOption::VALUE_NONE, 'Ignore findings recorded in the baseline file; fail only on findings introduced afterwards.')
            ->addOption('generate-baseline', null, InputOption::VALUE_NONE, 'Write the current findings to the baseline file and exit successfully.')
            ->addOption('baseline-file', null, InputOption::VALUE_REQUIRED, 'Override the baseline file path (default: <ext>/Configuration/TranslationValidator.baseline.json or orphans.baseline from YAML).')
            ->addUsage('my_extension')
            ->addUsage('ext_a ext_b ext_c')
            ->addUsage('--vendor=acme')
            ->addUsage('my_extension --include-missing')
            ->addUsage('my_extension --fail-on=orphan')
            ->addUsage('my_extension --fail-on=any')
            ->addUsage('my_extension --format=github')
            ->addUsage('my_extension --include-missing --format=json')
            ->addUsage('my_extension --generate-baseline')
            ->addUsage('my_extension --baseline --fail-on=any');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $format = $this->resolveFormat($input, $io);
        if (null === $format) {
            return Command::FAILURE;
        }

        $extensions = $this->targetSelector->select($input, $io);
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

        $includeMissing = (bool) $input->getOption('include-missing') || in_array('missing', $failOn, true);
        $baselineFileOverride = $this->stringOption($input, 'baseline-file');

        if ((bool) $input->getOption('generate-baseline')) {
            return $this->generateBaselines($extensions, $includeMissing, $baselineFileOverride, $io);
        }

        $renderer = $this->createRenderer($format, $io, $output, $includeMissing);
        $startNs = hrtime(true);
        $totals = $this->runScans($extensions, $includeMissing, (bool) $input->getOption('baseline'), $baselineFileOverride, $format, $renderer, $io);
        if (null === $totals) {
            return Command::FAILURE;
        }

        $renderer->finish();
        $this->reportTiming($format, $io, count($extensions), $startNs);

        return $this->exitCode($totals, $failOn);
    }

    private function reportTiming(FormatType $format, SymfonyStyle $io, int $extensionCount, int $startNs): void
    {
        if (FormatType::CLI !== $format || !$io->isVerbose()) {
            return;
        }

        $io->writeln(sprintf(
            '<fg=gray>Scanned %d extension(s) in %d ms total.</>',
            $extensionCount,
            (int) round((hrtime(true) - $startNs) / 1_000_000),
        ));
    }

    /**
     * @param array{0: int, 1: int} $totals
     * @param list<string>          $failOn
     */
    private function exitCode(array $totals, array $failOn): int
    {
        [$totalOrphans, $totalMissing] = $totals;
        $orphanFail = in_array('orphan', $failOn, true) && $totalOrphans > 0;
        $missingFail = in_array('missing', $failOn, true) && $totalMissing > 0;

        return $orphanFail || $missingFail ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param list<string> $extensions
     *
     * @return array{0: int, 1: int}|null [totalOrphans, totalMissing] or null on scan failure
     */
    private function runScans(
        array $extensions,
        bool $includeMissing,
        bool $useBaseline,
        ?string $baselineFileOverride,
        FormatType $format,
        ReportRendererInterface $renderer,
        SymfonyStyle $io,
    ): ?array {
        $totalOrphans = 0;
        $totalMissing = 0;

        foreach ($extensions as $extensionKey) {
            $extensionPath = $this->resolvePath($extensionKey, $io);
            if (null === $extensionPath) {
                return null;
            }

            $report = $this->scan($extensionKey, $extensionPath, $includeMissing);

            if ($useBaseline) {
                $report = $this->applyBaseline($report, $extensionPath, $baselineFileOverride, $format, $io);
                if (null === $report) {
                    return null;
                }
            }

            $renderer->renderReport($report);
            $totalOrphans += count($report->orphans);
            $totalMissing += count($report->missingReferences);
        }

        return [$totalOrphans, $totalMissing];
    }

    private function applyBaseline(
        OrphanReport $report,
        string $extensionPath,
        ?string $baselineFileOverride,
        FormatType $format,
        SymfonyStyle $io,
    ): ?OrphanReport {
        $baselinePath = $this->resolveBaselinePath($extensionPath, $baselineFileOverride);
        $baseline = $this->baselineStore->load($baselinePath);
        if (null === $baseline) {
            $io->error(sprintf('Baseline file "%s" not found. Run with --generate-baseline first.', $baselinePath));

            return null;
        }

        $filterResult = $this->baselineFilter->apply($report, $baseline);

        if (FormatType::CLI === $format && $filterResult->staleCount() > 0) {
            $io->writeln(sprintf(
                '<fg=gray>%d stale baseline entr%s no longer detected — run --generate-baseline to prune.</>',
                $filterResult->staleCount(),
                1 === $filterResult->staleCount() ? 'y' : 'ies',
            ));
        }

        return $filterResult->report;
    }

    /**
     * @param list<string> $extensions
     */
    private function generateBaselines(array $extensions, bool $includeMissing, ?string $baselineFileOverride, SymfonyStyle $io): int
    {
        foreach ($extensions as $extensionKey) {
            $extensionPath = $this->resolvePath($extensionKey, $io);
            if (null === $extensionPath) {
                return Command::FAILURE;
            }

            $report = $this->scan($extensionKey, $extensionPath, $includeMissing);
            $baselinePath = $this->resolveBaselinePath($extensionPath, $baselineFileOverride);
            $this->baselineStore->write($baselinePath, $report, date('Y-m-d'));

            $io->success(sprintf(
                'Wrote baseline for "%s": %d orphan(s), %d missing reference(s) → %s',
                $extensionKey,
                count($report->orphans),
                count($report->missingReferences),
                $baselinePath,
            ));
        }

        return Command::SUCCESS;
    }

    private function resolvePath(string $extensionKey, SymfonyStyle $io): ?string
    {
        try {
            return $this->pathResolver->resolve($extensionKey);
        } catch (ExtensionNotFoundException $exception) {
            $io->error($exception->getMessage());

            return null;
        }
    }

    private function resolveBaselinePath(string $extensionPath, ?string $override): string
    {
        if (null !== $override) {
            return $override;
        }

        $relative = $this->configLoader->loadBaselinePath($extensionPath) ?? self::DEFAULT_BASELINE_RELATIVE_PATH;

        return rtrim($extensionPath, '/').'/'.$relative;
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) && '' !== $value ? $value : null;
    }

    private function resolveFormat(InputInterface $input, SymfonyStyle $io): ?FormatType
    {
        $format = FormatType::tryFrom((string) ($input->getOption('format') ?? 'cli'));
        if (null === $format) {
            $io->error('Invalid --format value. Allowed: cli, json, github.');

            return null;
        }

        if (FormatType::CLI === $format) {
            $io->title('Translation Validator — Orphan Detection');
        }

        return $format;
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

    private function scan(string $extensionKey, string $extensionPath, bool $includeMissing): OrphanReport
    {
        $startNs = hrtime(true);

        $definedKeys = $this->definedKeyCollector->collect($extensionKey, $extensionPath);
        $occurrences = $this->scanner->scan($extensionKey, $extensionPath);
        $referencedKeys = array_values(array_unique(array_map(static fn ($occurrence) => $occurrence->key, $occurrences)));
        $suppressions = $this->configLoader->loadSuppressions($extensionPath);
        $ignorePaths = $this->configLoader->loadIgnorePaths($extensionPath);

        $orphans = $this->orphanDetector->detect($definedKeys, $referencedKeys, $suppressions);
        $dynamicCandidates = $this->scanner->scanDynamicCandidates($extensionKey, $extensionPath);
        $orphans = $this->dynamicCandidateMatcher->annotate($orphans, $dynamicCandidates);
        $missing = $includeMissing
            ? $this->missingDetector->detect($extensionKey, $definedKeys, $occurrences, $suppressions, $ignorePaths)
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
