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

use KonradMichalik\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use KonradMichalik\Typo3TranslationValidator\Service\{ConfigBridge, ExtensionTargetSelector};
use MoveElevator\ComposerTranslationValidator\Result\{FormatType, Output};
use MoveElevator\ComposerTranslationValidator\Service\ValidationOrchestrationService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function sprintf;

/**
 * ValidateCommand.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ValidateCommand extends Command
{
    public function __construct(
        private readonly ExtensionTargetSelector $targetSelector,
        private readonly ConfigBridge $configBridge,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Validate translation files of one or more TYPO3 extensions.')
            ->addArgument(
                'extension',
                InputArgument::OPTIONAL,
                'Extension key to validate (omit when using --all or --include).',
            )
            ->addOption('all', null, InputOption::VALUE_NONE, 'Validate all own extensions (outside vendor/typo3/*).')
            ->addOption('vendor', null, InputOption::VALUE_REQUIRED, 'Comma-separated vendor filter for --all.')
            ->addOption('include', null, InputOption::VALUE_REQUIRED, 'Explicit comma-separated extension list.')
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Treat warnings as errors.')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: cli, json or github.', 'cli')
            ->addOption('fail-on', null, InputOption::VALUE_REQUIRED, 'Fail level: error or warning.', 'error')
            ->addOption('only', 'o', InputOption::VALUE_REQUIRED, 'Run only listed validators (FQCN, comma-separated).')
            ->addOption('skip', 's', InputOption::VALUE_REQUIRED, 'Skip listed validators (FQCN, comma-separated).')
            ->addOption('exclude', 'e', InputOption::VALUE_REQUIRED, 'Exclude files matching glob patterns (comma-separated, e.g. "**/backup/**,**/*.bak").')
            ->addOption('recursive', 'r', InputOption::VALUE_NONE, 'Search recursively in language directories.')
            ->addUsage('my_extension')
            ->addUsage('--all')
            ->addUsage('--all --vendor=acme,konradmichalik')
            ->addUsage('my_extension --strict --format=github')
            ->addUsage('my_extension --fail-on=warning');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Translation Validation');
        $logger = new ConsoleLogger($output);

        $extensions = $this->targetSelector->select($input, $io);
        if (null === $extensions) {
            return Command::FAILURE;
        }
        if ([] === $extensions) {
            $io->warning('No extensions to validate.');

            return Command::SUCCESS;
        }

        $format = FormatType::tryFrom((string) $input->getOption('format'));
        if (null === $format) {
            $io->error('Invalid output format. Use "cli", "json" or "github".');

            return Command::FAILURE;
        }

        $strict = (bool) $input->getOption('strict') || 'warning' === $input->getOption('fail-on');
        $recursive = (bool) $input->getOption('recursive');
        $orchestrator = new ValidationOrchestrationService($logger);

        $aggregateExit = Command::SUCCESS;

        foreach ($extensions as $extensionKey) {
            $exit = $this->validateExtension(
                $extensionKey,
                $input,
                $output,
                $io,
                $logger,
                $orchestrator,
                $format,
                $strict,
                $recursive,
            );

            if ($exit > $aggregateExit) {
                $aggregateExit = $exit;
            }
        }

        return $aggregateExit;
    }

    private function validateExtension(
        string $extensionKey,
        InputInterface $input,
        OutputInterface $output,
        SymfonyStyle $io,
        LoggerInterface $logger,
        ValidationOrchestrationService $orchestrator,
        FormatType $format,
        bool $strict,
        bool $recursive,
    ): int {
        $io->section(sprintf('Extension: %s', $extensionKey));

        try {
            $config = $this->configBridge->buildConfig($extensionKey, $input);
        } catch (ExtensionNotFoundException $exception) {
            $io->error($exception->getMessage());
            $logger->error($exception->getMessage());

            return Command::FAILURE;
        }

        $paths = $config->getPaths();
        $validators = $orchestrator->resolveValidators(null, null, $config);

        $result = $orchestrator->executeValidation(
            $paths,
            $config->getExclude(),
            $recursive,
            $orchestrator->resolveFileDetector($config),
            $validators,
            $config,
        );

        if (null === $result) {
            $io->warning(sprintf('No translation files found for extension "%s".', $extensionKey));

            return Command::SUCCESS;
        }

        return (new Output(
            $logger,
            $output,
            $input,
            $format,
            $result,
            false,
            $strict,
        ))->summarize();
    }
}
