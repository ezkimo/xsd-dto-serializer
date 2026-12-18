<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Cli;

use MMNewmedia\XsdDtoSerializer\Config\ConfigException;
use MMNewmedia\XsdDtoSerializer\Config\ConfigLoader;
use MMNewmedia\XsdDtoSerializer\Generation\SkipExcludedRequiredDecision;
use MMNewmedia\XsdDtoSerializer\Generator;

final class GenerateCommand
{
    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        array_shift($argv); // script name
        $command = $argv[0] ?? 'help';

        if ($command === 'help' || $command === '--help' || $command === '-h') {
            $this->printHelp();

            return 0;
        }

        if ($command !== 'generate') {
            fwrite(STDERR, sprintf("Unknown command \"%s\".\n", $command));
            $this->printHelp();

            return 2;
        }

        $args = array_slice($argv, 1);
        $configPath = null;
        $outputDir = null;
        $strict = null;
        $reportPath = null;
        $validate = null;
        $sources = [];

        for ($i = 0; $i < count($args); $i++) {
            $arg = $args[$i];

            if ($arg === '--config' || $arg === '-c') {
                $configPath = $args[++$i] ?? null;
                continue;
            }

            if (str_starts_with($arg, '--config=')) {
                $configPath = substr($arg, strlen('--config='));
                continue;
            }

            if ($arg === '--output' || $arg === '-o') {
                $outputDir = $args[++$i] ?? null;
                continue;
            }

            if (str_starts_with($arg, '--output=')) {
                $outputDir = substr($arg, strlen('--output='));
                continue;
            }

            if ($arg === '--report') {
                $reportPath = $args[++$i] ?? null;
                continue;
            }

            if (str_starts_with($arg, '--report=')) {
                $reportPath = substr($arg, strlen('--report='));
                continue;
            }

            if ($arg === '--strict') {
                $strict = true;
                continue;
            }

            if ($arg === '--no-strict') {
                $strict = false;
                continue;
            }

            if ($arg === '--validate') {
                $validate = true;
                continue;
            }

            if ($arg === '--no-validate') {
                $validate = false;
                continue;
            }

            if ($arg === '--source' || $arg === '--sources') {
                $sources[] = $args[++$i] ?? '';
                continue;
            }

            if (str_starts_with($arg, '--source=')) {
                $sources[] = substr($arg, strlen('--source='));
                continue;
            }
        }

        try {
            $loader = new ConfigLoader();
            /** @var array<string, mixed> $overrides */
            $overrides = [];

            if ($outputDir !== null) {
                $overrides['outputDir'] = $outputDir;
            }

            if ($strict !== null) {
                $overrides['strict'] = $strict;
            }

            if ($reportPath !== null) {
                $overrides['reportPath'] = $reportPath;
            }

            if ($validate !== null) {
                $overrides['validate'] = $validate;
            }

            if ($sources !== []) {
                $overrides['sources'] = $sources;
            }

            $config = $loader->load($configPath, $overrides);
            $decision = $config->skipExcludedRequired
                ? new SkipExcludedRequiredDecision()
                : new CliExcludedMemberDecision();
            $generator = new Generator($config, $decision);

            return $generator->run();
        } catch (ConfigException $exception) {
            fwrite(STDERR, $exception->getMessage() . "\n");

            return 2;
        } catch (\Throwable $exception) {
            fwrite(STDERR, sprintf("Generation failed: %s\n", $exception->getMessage()));

            return 1;
        }
    }

    private function printHelp(): void
    {
        echo "Usage: xsd-dto <command> [options]\n\n";
        echo "Commands:\n";
        echo "  generate    Generate PHP DTOs from XSD schemas\n";
        echo "  help        Show this help message\n\n";
        echo "Options for generate:\n";
        echo "  -c, --config <file>    Path to configuration file (returns array or GenerationConfig)\n";
        echo "  -o, --output <dir>     Output directory\n";
        echo "      --report <file>    Write diagnostics report JSON\n";
        echo "      --strict           Fail on warnings\n";
        echo "      --validate         Validate sample XML against the source XSD\n";
        echo "      --no-validate      Disable XML validation (overrides config)\n";
        echo "      --source <pattern> XSD source pattern (can be repeated)\n";
        echo "\n";
        echo "Required elements referencing excludedNamespaces are asked interactively\n";
        echo "unless skipExcludedRequired is true in the configuration.\n";
    }
}
