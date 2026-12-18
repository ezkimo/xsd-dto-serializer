<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

use MMNewmedia\Serializer\XmlDtoSerializer;
use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedModel;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedRoot;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;
use Throwable;

/**
 * Generate-time self-check: builds a minimal sample for every generated root,
 * serializes it with the runtime serializer and validates the XML against the
 * schema that declared the root element.
 */
final class GenerationValidation
{
    public function __construct(
        private readonly GenerationConfig $config,
        private readonly SchemaSet $set,
        private readonly ComposedModel $model,
        private readonly GenerationContext $context,
        private readonly DiagnosticBag $diagnostics,
    ) {
    }

    public function run(): ValidationReport
    {
        $loader = new GeneratedClassLoader(
            $this->config->outputDir,
            $this->config->modelNamespace,
            [$this->config->modelNamespace, $this->config->enumNamespace],
        );
        $loader->register();

        try {
            $factory = new SampleDtoFactory(
                $this->model,
                $this->context,
                new SampleValueGenerator($this->set),
            );
            $serializer = new XmlDtoSerializer();
            $serializer->setNamespaces($this->context->namespacesClass());
            $serializer->setUsePropertyNamespaces(true);
            $validator = new DtoXmlValidator($serializer);

            $roots = array_values($this->model->roots);
            usort(
                $roots,
                static fn (ComposedRoot $a, ComposedRoot $b): int => $a->element->key() <=> $b->element->key(),
            );

            $results = [];

            foreach ($roots as $root) {
                $results[] = $this->validateRoot($root, $factory, $validator);
            }

            return new ValidationReport($results);
        } finally {
            $loader->unregister();
        }
    }

    private function validateRoot(
        ComposedRoot $root,
        SampleDtoFactory $factory,
        DtoXmlValidator $validator,
    ): RootValidationResult {
        $name = $root->element->name->localName;
        $namespace = $root->element->name->namespace;
        $file = $root->element->sourceFile;
        $symbol = $root->element->key();

        if ($root->element->abstract) {
            return $this->skip($root, 'the global element is abstract');
        }

        if ($root->omittedMembers !== [] || $root->fallbackMembers !== []) {
            return $this->skip($root, 'excluded namespace members were omitted or implemented as xsd:string');
        }

        if ($root->valueable) {
            return $this->skip($root, 'simple and simple-content root elements are not supported by the runtime serializer');
        }

        try {
            $dto = $factory->create($root);
        } catch (SampleGenerationException $exception) {
            return $this->skip($root, $exception->getMessage());
        } catch (Throwable $exception) {
            $this->diagnostics->error(
                'validation-error',
                sprintf('Could not build a sample DTO for root "%s": %s', $name, $exception->getMessage()),
                $file,
                $symbol,
            );

            return new RootValidationResult(
                namespace: $namespace,
                name: $name,
                class: $root->classFqcn,
                status: RootValidationResult::STATUS_ERROR,
                message: $exception->getMessage(),
            );
        }

        try {
            $result = $validator->validate($dto, $root->element->sourceFile);
        } catch (Throwable $exception) {
            $this->diagnostics->error(
                'validation-error',
                sprintf('Could not serialize root "%s" for XML validation: %s', $name, $exception->getMessage()),
                $file,
                $symbol,
            );

            return new RootValidationResult(
                namespace: $namespace,
                name: $name,
                class: $root->classFqcn,
                status: RootValidationResult::STATUS_ERROR,
                message: $exception->getMessage(),
            );
        }

        if ($result->valid) {
            return new RootValidationResult(
                namespace: $namespace,
                name: $name,
                class: $root->classFqcn,
                status: RootValidationResult::STATUS_VALID,
            );
        }

        foreach ($result->issues as $issue) {
            $location = $issue->line !== null
                ? sprintf(' (line %d, column %d)', $issue->line, $issue->column ?? 0)
                : '';

            $this->diagnostics->error(
                'validation-invalid',
                sprintf('Root "%s" serializes to schema-invalid XML: %s%s', $name, $issue->message, $location),
                $file,
                $symbol,
            );
        }

        if ($result->issues === []) {
            $this->diagnostics->error(
                'validation-invalid',
                sprintf('Root "%s" serializes to schema-invalid XML.', $name),
                $file,
                $symbol,
            );
        }

        return new RootValidationResult(
            namespace: $namespace,
            name: $name,
            class: $root->classFqcn,
            status: RootValidationResult::STATUS_INVALID,
            issues: $result->issues,
        );
    }

    private function skip(ComposedRoot $root, string $reason): RootValidationResult
    {
        $name = $root->element->name->localName;
        $reason = rtrim($reason, '.');

        $this->diagnostics->warning(
            'validation-skipped',
            sprintf('XML validation skipped for root "%s": %s.', $name, $reason),
            $root->element->sourceFile,
            $root->element->key(),
        );

        return new RootValidationResult(
            namespace: $root->element->name->namespace,
            name: $name,
            class: $root->classFqcn,
            status: RootValidationResult::STATUS_SKIPPED,
            message: $reason,
        );
    }
}
