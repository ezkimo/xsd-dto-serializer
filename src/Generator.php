<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer;

use MMNewmedia\XsdDtoSerializer\Cli\CliExcludedMemberDecision;
use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\Diagnostic;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Diagnostics\Severity;
use MMNewmedia\XsdDtoSerializer\Emit\Emitter;
use MMNewmedia\XsdDtoSerializer\Generation\ExcludedMemberDecision;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use MMNewmedia\XsdDtoSerializer\Generation\ModelComposer;
use MMNewmedia\XsdDtoSerializer\Generation\SkipExcludedRequiredDecision;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SchemaModelBuilder;
use MMNewmedia\XsdDtoSerializer\Pass\ReachabilityPass;
use MMNewmedia\XsdDtoSerializer\Report\ReportBuilder;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSetLoader;
use MMNewmedia\XsdDtoSerializer\Validation\GenerationValidation;
use MMNewmedia\XsdDtoSerializer\Writer\FileWriter;
use Throwable;

final class Generator
{
    public function __construct(
        private readonly GenerationConfig $config,
        private readonly ?ExcludedMemberDecision $decision = null,
    ) {
    }

    public function run(): int
    {
        $diagnostics = new DiagnosticBag();

        try {
            $loader = new SchemaSetLoader($diagnostics);
            $set = $loader->load($this->config->sources);

            $schemaModelBuilder = new SchemaModelBuilder($diagnostics);
            $schemaModelBuilder->build($set);

            $reachability = (new ReachabilityPass($set, $this->config, $diagnostics))->build();
            $context = new GenerationContext(
                $this->config,
                $diagnostics,
                $reachability->types,
                $reachability->roots,
            );
            $decision = $this->decision ?? ($this->config->skipExcludedRequired
                ? new SkipExcludedRequiredDecision()
                : new CliExcludedMemberDecision());

            $model = (new ModelComposer(
                $set,
                $reachability,
                $context,
                $this->config,
                $diagnostics,
                $decision,
            ))->compose();

            $files = (new Emitter(
                $this->config,
                $context,
                $set,
                $diagnostics,
            ))->emit($model);

            $written = [];

            if (!$diagnostics->hasErrors()) {
                $written = (new FileWriter($this->config->outputDir))->write($files);
            }

            $validation = null;

            if ($this->config->validate && !$diagnostics->hasErrors() && $written !== []) {
                $validation = (new GenerationValidation(
                    $this->config,
                    $set,
                    $model,
                    $context,
                    $diagnostics,
                ))->run();
            }

            $reportBuilder = new ReportBuilder(
                $this->config,
                $set,
                $reachability,
                $model,
                $context,
                $diagnostics,
            );
            $report = $reportBuilder->build($files, $written, $validation);
            $reportPath = $reportBuilder->write($report);

            $this->printSummary($report, $reportPath);
            $this->printDiagnostics($diagnostics);

            if ($diagnostics->hasErrors()) {
                return 1;
            }

            if ($this->config->strict && $diagnostics->hasWarnings()) {
                fwrite(STDERR, "Strict mode: warnings are treated as errors.\n");

                return 1;
            }

            return 0;
        } catch (Throwable $exception) {
            fwrite(STDERR, sprintf("Generation failed: %s\n", $exception->getMessage()));
            fwrite(STDERR, $exception->getTraceAsString() . "\n");

            return 1;
        }
    }

    /**
     * @param array<string, mixed> $report
     */
    private function printSummary(array $report, ?string $reportPath): void
    {
        /** @var array<string, int> $summary */
        $summary = $report['summary'];
        /** @var array{counts: array<string, int>} $diagnostics */
        $diagnostics = $report['diagnostics'];
        /** @var array<string, int> $counts */
        $counts = $diagnostics['counts'];

        printf(
            "Loaded %d schema document(s).\n",
            $summary['documents'],
        );
        printf(
            "Types: %d (%d complex, %d simple, %d simple-content); enums: %d; roots: %d.\n",
            $summary['types'],
            $summary['complexTypes'],
            $summary['simpleTypes'],
            $summary['simpleContentTypes'],
            $summary['enums'],
            $summary['roots'],
        );
        printf(
            "Generated %d file(s) in %d folder(s).\n",
            $summary['files'],
            $summary['folders'],
        );

        if ($summary['written'] > 0) {
            $outputDir = realpath($this->config->outputDir);
            printf("Output: %s\n", $outputDir === false ? $this->config->outputDir : $outputDir);
        }

        printf(
            "Diagnostics: %d error(s), %d warning(s), %d info.\n",
            $counts['error'],
            $counts['warning'],
            $counts['info'],
        );

        if (isset($report['validation'])) {
            /** @var array{checked: int, valid: int, invalid: int, skipped: int, errors: int} $validation */
            $validation = $report['validation'];

            printf(
                "Validation: %d checked, %d valid, %d invalid, %d error(s), %d skipped.\n",
                $validation['checked'],
                $validation['valid'],
                $validation['invalid'],
                $validation['errors'],
                $validation['skipped'],
            );
        }

        if ($reportPath !== null) {
            printf("Report: %s\n", $reportPath);
        }
    }

    private function printDiagnostics(DiagnosticBag $diagnostics): void
    {
        foreach ($diagnostics->all() as $diagnostic) {
            if ($diagnostic->severity === Severity::Info) {
                continue;
            }

            $location = $this->location($diagnostic);
            $symbol = $diagnostic->symbol !== null ? sprintf(' [%s]', $diagnostic->symbol) : '';

            fwrite(
                STDERR,
                sprintf(
                    "[%s] %s%s%s: %s\n",
                    $diagnostic->severity->value,
                    $diagnostic->code,
                    $symbol,
                    $location,
                    $diagnostic->message,
                ),
            );
        }
    }

    private function location(Diagnostic $diagnostic): string
    {
        if ($diagnostic->file === null) {
            return '';
        }

        return ' (' . $diagnostic->file . ')';
    }
}
