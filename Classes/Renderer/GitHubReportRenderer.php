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

namespace KonradMichalik\Typo3TranslationValidator\Renderer;

use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, OrphanReport};
use KonradMichalik\Typo3TranslationValidator\Utility\LllPath;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * GitHubReportRenderer.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class GitHubReportRenderer implements ReportRendererInterface
{
    public function __construct(
        private OutputInterface $output,
        private bool $includeMissing,
    ) {}

    public function renderReport(OrphanReport $report): void
    {
        foreach ($report->orphans as $orphan) {
            [$file, $shortKey] = LllPath::split($orphan->key);
            $this->output->writeln(sprintf(
                '::warning file=%s::Orphan translation key in %s: %s%s',
                $this->escape($file),
                $this->escape($report->extensionKey),
                $this->escape($shortKey),
                $this->dynamicCandidateSuffix($orphan->dynamicCandidates),
            ));
        }

        if (!$this->includeMissing) {
            return;
        }

        foreach ($report->missingReferences as $missing) {
            [, $shortKey] = LllPath::split($missing->key);
            foreach ($missing->occurrences as $occurrence) {
                $this->output->writeln(sprintf(
                    '::warning file=%s,line=%d::Missing translation key in %s: %s',
                    $this->escape($occurrence->file),
                    $occurrence->line,
                    $this->escape($report->extensionKey),
                    $this->escape($shortKey),
                ));
            }
        }
    }

    public function finish(): void {}

    /**
     * @param list<DynamicReferenceCandidate> $candidates
     */
    private function dynamicCandidateSuffix(array $candidates): string
    {
        $parts = [];
        foreach ($candidates as $candidate) {
            $parts[] = sprintf(
                ' (possibly referenced dynamically: %s:%d, suggested suppression: %s*)',
                $this->escape($candidate->file),
                $candidate->line,
                $this->escape($candidate->staticPrefix),
            );
        }

        return implode('', $parts);
    }

    /**
     * GitHub workflow commands use `::`, `%`, `\r` and `\n` as control
     * characters. They must be percent-encoded inside parameter values and
     * messages — see
     * https://docs.github.com/en/actions/reference/workflow-commands-for-github-actions.
     */
    private function escape(string $value): string
    {
        return strtr($value, [
            '%' => '%25',
            "\r" => '%0D',
            "\n" => '%0A',
            ':' => '%3A',
            ',' => '%2C',
        ]);
    }
}
