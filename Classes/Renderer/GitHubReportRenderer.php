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

use KonradMichalik\Typo3TranslationValidator\Result\{DynamicReferenceCandidate, OrphanReport, ReferenceOccurrence};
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
                $this->escapeProperty($report->pathPrefix.$file),
                $this->escapeMessage($report->extensionKey),
                $this->escapeMessage($shortKey),
                $this->literalHintSuffix($orphan->literalHints).$this->dynamicCandidateSuffix($orphan->dynamicCandidates),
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
                    $this->escapeProperty($report->pathPrefix.$occurrence->file),
                    $occurrence->line,
                    $this->escapeMessage($report->extensionKey),
                    $this->escapeMessage($shortKey),
                ));
            }
        }
    }

    public function finish(): void {}

    /**
     * @param list<ReferenceOccurrence> $hints
     */
    private function literalHintSuffix(array $hints): string
    {
        $parts = [];
        foreach ($hints as $hint) {
            $parts[] = sprintf(' (possibly unused, also a string literal at %s:%d)', $this->escapeMessage($hint->file), $hint->line);
        }

        return implode('', $parts);
    }

    /**
     * @param list<DynamicReferenceCandidate> $candidates
     */
    private function dynamicCandidateSuffix(array $candidates): string
    {
        $parts = [];
        foreach ($candidates as $candidate) {
            $parts[] = sprintf(
                ' (possibly referenced dynamically: %s:%d, suggested suppression: %s*)',
                $this->escapeMessage($candidate->file),
                $candidate->line,
                $this->escapeMessage($candidate->staticPrefix),
            );
        }

        return implode('', $parts);
    }

    /**
     * Message payloads must percent-encode `%`, `\r` and `\n` — see
     * https://docs.github.com/en/actions/reference/workflow-commands-for-github-actions.
     * Encoding the line breaks is what prevents a crafted key from forging a
     * workflow command of its own; `strtr()` replaces in a single pass, so the
     * `%25` it emits is not re-encoded.
     */
    private function escapeMessage(string $value): string
    {
        return strtr($value, [
            '%' => '%25',
            "\r" => '%0D',
            "\n" => '%0A',
        ]);
    }

    /**
     * Parameter values (`file=`, `line=`) additionally have to encode `:` and
     * `,`, which delimit the parameter list itself.
     */
    private function escapeProperty(string $value): string
    {
        return strtr($this->escapeMessage($value), [
            ':' => '%3A',
            ',' => '%2C',
        ]);
    }
}
