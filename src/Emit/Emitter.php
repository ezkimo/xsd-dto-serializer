<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedModel;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedRoot;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedType;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;

final class Emitter
{
    private readonly CodeRenderer $renderer;

    private readonly ComplexClassEmitter $complexEmitter;

    private readonly ValueableClassEmitter $valueableEmitter;

    public function __construct(
        private readonly GenerationConfig $config,
        private readonly GenerationContext $context,
        private readonly SchemaSet $set,
        private readonly DiagnosticBag $diagnostics,
    ) {
        $this->renderer = new CodeRenderer($config->modelNamespace);
        $this->complexEmitter = new ComplexClassEmitter($config, $context, $diagnostics, $this->renderer);
        $this->valueableEmitter = new ValueableClassEmitter($config, $context, $set, $diagnostics, $this->renderer);
    }

    /**
     * @return list<GeneratedFile>
     */
    public function emit(ComposedModel $model): array
    {
        $files = [];

        $files[] = (new NamespacesEmitter($this->context, $this->diagnostics, $this->renderer))->emit();

        $types = array_values($model->types);
        usort($types, static fn (ComposedType $a, ComposedType $b): int => $a->key() <=> $b->key());

        foreach ($types as $composed) {
            $definition = $composed->definition;

            if ($definition instanceof SimpleTypeDefinition) {
                $enum = $this->valueableEmitter->emitEnum($definition);

                if ($enum !== null) {
                    $files[] = $enum;
                }

                $files[] = $this->valueableEmitter->emitSimpleType($definition);
                continue;
            }

            if ($definition instanceof ComplexTypeDefinition && $definition->simpleContent) {
                $enum = $this->valueableEmitter->emitEnum($definition);

                if ($enum !== null) {
                    $files[] = $enum;
                }

                $files[] = $this->valueableEmitter->emitSimpleContent($composed);
                continue;
            }

            $files[] = $this->complexEmitter->emitType($composed);
        }

        $roots = array_values($model->roots);
        usort($roots, static fn (ComposedRoot $a, ComposedRoot $b): int => $a->element->key() <=> $b->element->key());

        foreach ($roots as $root) {
            $files[] = $root->valueable
                ? $this->valueableEmitter->emitValueableRoot($root)
                : $this->complexEmitter->emitRoot($root);
        }

        $files[] = (new ManifestEmitter($this->context, $this->diagnostics, $this->renderer, $roots))->emit();

        $unique = [];
        $result = [];

        foreach ($files as $file) {
            if (isset($unique[$file->relativePath])) {
                $this->diagnostics->error(
                    'duplicate-output-file',
                    sprintf('Two generated declarations map to the same file "%s".', $file->relativePath),
                );

                continue;
            }

            $unique[$file->relativePath] = true;
            $result[] = $file;
        }

        usort($result, static fn (GeneratedFile $a, GeneratedFile $b): int => $a->relativePath <=> $b->relativePath);

        return $result;
    }
}
