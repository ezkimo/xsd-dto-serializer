<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Pass;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;

final class ReachabilityPass
{
    public function __construct(
        private readonly SchemaSet $set,
        private readonly GenerationConfig $config,
        private readonly DiagnosticBag $diagnostics,
    ) {
    }

    public function build(): ReachabilityResult
    {
        $result = new ReachabilityResult();
        $roots = $this->selectRoots();

        foreach ($roots as $root) {
            $result->roots[] = $root;

            if ($root->anonymousType !== null) {
                $this->markComplexChildren($root->anonymousType, $result);
                continue;
            }

            if ($root->type === null) {
                $this->diagnostics->warning(
                    'root-without-resolvable-type',
                    sprintf('Root element "%s" has no resolvable type; no wrapper members are generated.', (string) $root->name),
                    $root->sourceFile,
                    (string) $root->name,
                );
                continue;
            }

            if ($root->type->isBuiltin()) {
                $this->diagnostics->warning(
                    'root-builtin-type-unsupported',
                    sprintf('Root element "%s" uses builtin type "%s"; the generated root has no members.', (string) $root->name, (string) $root->type),
                    $root->sourceFile,
                    (string) $root->name,
                );
                continue;
            }

            $this->markType($root->type, $result, true);
        }

        $this->ensureConcreteElementTypes($result);

        usort($result->types, static fn (TypeDefinition $a, TypeDefinition $b): int => $a->key() <=> $b->key());
        usort($result->roots, static fn (GlobalElement $a, GlobalElement $b): int => $a->key() <=> $b->key());

        return $result;
    }

    /**
     * @return list<GlobalElement>
     */
    private function selectRoots(): array
    {
        $roots = array_values($this->set->elements);

        if ($this->config->roots === '*') {
            return $this->withoutExcludedRoots($roots);
        }

        $selected = [];
        $wanted = array_fill_keys($this->config->roots, true);

        foreach ($roots as $root) {
            if (isset($wanted[$root->key()])) {
                $selected[] = $root;
                unset($wanted[$root->key()]);
            }
        }

        foreach (array_keys($wanted) as $missing) {
            $this->diagnostics->warning(
                'root-not-found',
                sprintf('Configured root "%s" does not exist in the schema set.', $missing),
            );
        }

        return $this->withoutExcludedRoots($selected);
    }

    /**
     * @param list<GlobalElement> $roots
     * @return list<GlobalElement>
     */
    private function withoutExcludedRoots(array $roots): array
    {
        $result = [];

        foreach ($roots as $root) {
            if (!$this->config->isExcluded($root->name)) {
                $result[] = $root;

                continue;
            }

            $this->diagnostics->info(
                'excluded-namespace-root',
                sprintf(
                    'Global element "%s" was skipped because namespace "%s" is excluded.',
                    (string) $root->name,
                    $root->name->namespace,
                ),
                $root->sourceFile,
                $root->key(),
            );
        }

        return $result;
    }

    private function markType(QName $name, ReachabilityResult $result, bool $asElementType): void
    {
        if ($name->isBuiltin() || $this->config->isExcluded($name)) {
            return;
        }

        $type = $this->set->type($name);

        if ($type === null) {
            $this->diagnostics->warning(
                'unresolved-type-reference',
                sprintf('Referenced type "%s" was not found in the schema set.', (string) $name),
                null,
                (string) $name,
            );

            return;
        }

        $key = $type->key();
        $isNew = !isset($result->typeKeys[$key]);

        if ($asElementType) {
            $result->usedAsElementType[$key] = true;
        }

        if (!$isNew) {
            return;
        }

        $result->typeKeys[$key] = true;
        $result->types[] = $type;

        if ($type instanceof SimpleTypeDefinition) {
            $this->markTypeReference($type->restrictionBase, $result);
            $this->markTypeReference($type->listItemType, $result);

            return;
        }

        if ($type instanceof ComplexTypeDefinition) {
            $this->markTypeReference($type->extensionBase, $result);
            $this->markTypeReference($type->restrictionBase, $result);
            $this->markComplexChildren($type, $result);
        }
    }

    /**
     * Abstract element types can only be serialised through a concrete
     * descendant selected with xsi:type. Make sure every generated abstract
     * element slot has at least one concrete descendant available, reusing an
     * already reachable descendant whenever possible.
     */
    private function ensureConcreteElementTypes(ReachabilityResult $result): void
    {
        $processed = [];
        $changed = true;

        while ($changed) {
            $changed = false;

            foreach ([...$result->types] as $type) {
                if (
                    !$type instanceof ComplexTypeDefinition
                    || !$type->abstract
                    || !isset($result->usedAsElementType[$type->key()])
                    || isset($processed[$type->key()])
                ) {
                    continue;
                }

                $processed[$type->key()] = true;

                if ($this->hasConcreteDescendantIn($type, $result)) {
                    continue;
                }

                if ($this->markConcreteDescendants($type, $result)) {
                    $changed = true;
                }
            }
        }
    }

    private function hasConcreteDescendantIn(ComplexTypeDefinition $abstract, ReachabilityResult $result): bool
    {
        foreach ($result->types as $candidate) {
            if (
                $candidate instanceof ComplexTypeDefinition
                && !$candidate->abstract
                && $candidate->key() !== $abstract->key()
                && $this->isDescendantOf($candidate, $abstract)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generates one representative concrete descendant in the abstract type's
     * namespace.
     */
    private function markConcreteDescendants(ComplexTypeDefinition $abstract, ReachabilityResult $result): bool
    {
        $sameNamespace = [];
        $otherNamespace = [];

        foreach ($this->set->types as $candidate) {
            if (
                !$candidate instanceof ComplexTypeDefinition
                || $candidate->abstract
                || $candidate->anonymous
                || $candidate->key() === $abstract->key()
                || $this->config->isExcluded($candidate->name)
            ) {
                continue;
            }

            if (!$this->isDescendantOf($candidate, $abstract)) {
                continue;
            }

            if ($candidate->name->namespace === $abstract->name->namespace) {
                $sameNamespace[$candidate->key()] = $candidate;
            } else {
                $otherNamespace[$candidate->key()] = $candidate;
            }
        }

        $candidates = $sameNamespace !== [] ? $sameNamespace : $otherNamespace;

        if ($candidates === []) {
            return false;
        }

        ksort($candidates, SORT_STRING);
        $chosen = array_values($candidates)[0];

        $this->markType($chosen->name, $result, false);

        return true;
    }

    private function isDescendantOf(ComplexTypeDefinition $definition, ComplexTypeDefinition $ancestor): bool
    {
        $visited = [$definition->key() => true];
        $base = $definition->extensionBase ?? $definition->restrictionBase;

        while ($base !== null && !$base->isBuiltin() && !isset($visited[$base->key()])) {
            if ($base->key() === $ancestor->key()) {
                return true;
            }

            $visited[$base->key()] = true;
            $type = $this->set->type($base);

            if (!$type instanceof ComplexTypeDefinition) {
                return false;
            }

            $base = $type->extensionBase ?? $type->restrictionBase;
        }

        return false;
    }

    private function markComplexChildren(ComplexTypeDefinition $type, ReachabilityResult $result): void
    {
        $this->markTypeReference($type->extensionBase, $result);
        $this->markTypeReference($type->restrictionBase, $result);

        foreach ($type->elements as $element) {
            if ($element->type !== null) {
                $this->markType($element->type, $result, true);
            }
        }
    }

    private function markTypeReference(?QName $name, ReachabilityResult $result): void
    {
        if ($name === null || $name->isBuiltin()) {
            return;
        }

        $this->markType($name, $result, false);
    }
}
