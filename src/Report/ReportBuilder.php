<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Report;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Emit\GeneratedFile;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedModel;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use MMNewmedia\XsdDtoSerializer\Pass\ReachabilityResult;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;
use MMNewmedia\XsdDtoSerializer\Validation\ValidationReport;
use RuntimeException;

final class ReportBuilder
{
    public function __construct(
        private readonly GenerationConfig $config,
        private readonly SchemaSet $set,
        private readonly ReachabilityResult $reachability,
        private readonly ComposedModel $model,
        private readonly GenerationContext $context,
        private readonly DiagnosticBag $diagnostics,
    ) {
    }

    /**
     * @param list<GeneratedFile> $files
     * @param list<string> $writtenPaths
     * @return array<string, mixed>
     */
    public function build(array $files, array $writtenPaths, ?ValidationReport $validation = null): array
    {
        $complexTypes = 0;
        $simpleTypes = 0;
        $simpleContentTypes = 0;
        $enums = 0;

        foreach ($this->model->types as $type) {
            $definition = $type->definition;

            if ($definition instanceof SimpleTypeDefinition) {
                $simpleTypes++;

                if ($definition->enumerationFacets() !== []) {
                    $enums++;
                }

                continue;
            }

            if ($definition instanceof ComplexTypeDefinition) {
                if ($definition->simpleContent) {
                    $simpleContentTypes++;
                } else {
                    $complexTypes++;
                }

                if ($definition->enumerationFacets() !== []) {
                    $enums++;
                }
            }
        }

        $rootEntries = [];

        foreach ($this->model->roots as $root) {
            $rootEntries[] = [
                'namespace' => $root->namespaceUri,
                'name' => $root->element->name->localName,
                'class' => $root->classFqcn,
                'kind' => $root->valueable ? 'valueable' : ($root->anonymousType !== null ? 'anonymous-complex' : 'typed'),
            ];
        }

        usort($rootEntries, static fn (array $a, array $b): int => [$a['namespace'], $a['name']] <=> [$b['namespace'], $b['name']]);

        $fileEntries = [];

        foreach ($files as $file) {
            $fileEntries[] = [
                'path' => $file->relativePath,
                'kind' => $file->kind,
            ];
        }

        $report = [
            'generator' => [
                'name' => 'mmnewmedia/xsd-dto-serializer',
                'schemaSet' => $this->config->schemaSetName,
            ],
            'summary' => [
                'documents' => count($this->set->documents),
                'types' => count($this->model->types),
                'complexTypes' => $complexTypes,
                'simpleTypes' => $simpleTypes,
                'simpleContentTypes' => $simpleContentTypes,
                'enums' => $enums,
                'roots' => count($this->model->roots),
                'files' => count($files),
                'folders' => count(array_unique(array_map(
                    static fn (GeneratedFile $file): string => dirname($file->relativePath),
                    $files,
                ))),
                'written' => count($writtenPaths),
            ],
            'diagnostics' => [
                'counts' => $this->diagnostics->counts(),
                'items' => array_map(
                    static fn ($diagnostic): array => $diagnostic->toArray(),
                    $this->diagnostics->all(),
                ),
            ],
            'config' => $this->config->toArray(),
            'roots' => $rootEntries,
            'files' => $fileEntries,
        ];

        if ($validation !== null) {
            $report['validation'] = $validation->toArray();
        }

        return $report;
    }

    /**
     * @param array<string, mixed> $report
     */
    public function write(array $report): ?string
    {
        $path = $this->config->reportPath;

        if ($path === null) {
            return null;
        }

        $directory = dirname($path);

        if ($directory !== '' && !is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Cannot create report directory "%s".', $directory));
        }

        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if (file_put_contents($path, $json . "\n") === false) {
            throw new RuntimeException(sprintf('Cannot write report "%s".', $path));
        }

        return $path;
    }
}
