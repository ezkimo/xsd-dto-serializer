<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\SchemaModel\AttributeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ElementDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;
use MMNewmedia\XsdDtoSerializer\Pass\ReachabilityResult;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;

final class ModelComposer
{
    /**
     * @var array<string, ComposedType>
     */
    private array $types = [];

    /**
     * @var array<string, ComposedRoot>
     */
    private array $roots = [];

    /**
     * @var array<string, true>
     */
    private array $inProgress = [];

    /**
     * Type keys used as extension or restriction base by another reachable type.
     *
     * @var array<string, true>
     */
    private array $extendedKeys = [];

    public function __construct(
        private readonly SchemaSet $set,
        private readonly ReachabilityResult $reachability,
        private readonly GenerationContext $context,
        private readonly GenerationConfig $config,
        private readonly DiagnosticBag $diagnostics,
        private readonly ExcludedMemberDecision $decision,
    ) {
    }

    public function compose(): ComposedModel
    {
        $this->collectExtendedKeys();

        foreach ($this->reachability->types as $type) {
            $this->composeType($type);
        }

        foreach ($this->reachability->roots as $root) {
            $this->composeRoot($root);
        }

        return new ComposedModel($this->types, $this->roots);
    }

    private function collectExtendedKeys(): void
    {
        foreach ($this->reachability->types as $type) {
            if (!$type instanceof ComplexTypeDefinition) {
                continue;
            }

            foreach ([$type->extensionBase, $type->restrictionBase] as $base) {
                if ($base !== null && !$base->isBuiltin() && !$this->config->isExcluded($base)) {
                    $this->extendedKeys[$base->key()] = true;
                }
            }
        }

        foreach ($this->reachability->roots as $root) {
            $anonymous = $root->anonymousType;

            if ($anonymous === null) {
                // A typed root wrapper extends the complex type; it must not be final.
                if ($root->type !== null && !$root->type->isBuiltin() && !$this->config->isExcluded($root->type)) {
                    $this->extendedKeys[$root->type->key()] = true;
                }

                continue;
            }

            foreach ([$anonymous->extensionBase, $anonymous->restrictionBase] as $base) {
                if ($base !== null && !$base->isBuiltin() && !$this->config->isExcluded($base)) {
                    $this->extendedKeys[$base->key()] = true;
                }
            }
        }
    }

    private function composeType(TypeDefinition $definition): ComposedType
    {
        if (isset($this->types[$definition->key()])) {
            return $this->types[$definition->key()];
        }

        if (isset($this->inProgress[$definition->key()])) {
            $this->diagnostics->error(
                'inheritance-cycle',
                sprintf('Inheritance cycle detected at type "%s".', (string) $definition->name),
                $definition->sourceFile,
                (string) $definition->name,
            );

            return new ComposedType($definition, simple: $definition instanceof SimpleTypeDefinition);
        }

        $this->inProgress[$definition->key()] = true;

        if ($definition instanceof SimpleTypeDefinition) {
            $composed = new ComposedType($definition, simple: true);
            $this->types[$definition->key()] = $composed;
            unset($this->inProgress[$definition->key()]);

            return $composed;
        }

        /** @var ComplexTypeDefinition $definition */
        $omittedMembers = [];
        $fallbackMembers = [];
        $ownerClass = $this->context->classFor($definition) ?? (string) $definition->name;

        if ($definition->simpleContent) {
            $usedNames = [];
            $baseAttributes = $this->simpleContentBaseAttributes($definition);
            $ownDefinitions = [];

            foreach ($definition->attributes as $attribute) {
                $ownDefinitions[$attribute->name] = true;
            }

            foreach ($baseAttributes as $attribute) {
                if (!isset($ownDefinitions[$attribute->definition->name])) {
                    $usedNames[$attribute->name] = true;
                }
            }

            $ownAttributes = $this->buildAttributes($definition->attributes, $definition->key(), $usedNames);
            $allAttributes = $this->mergeAttributes($baseAttributes, $ownAttributes);

            $composed = new ComposedType(
                definition: $definition,
                ownAttributes: $allAttributes,
                allAttributes: $allAttributes,
                simple: true,
                omittedMembers: $omittedMembers,
                fallbackMembers: $fallbackMembers,
            );
            $this->types[$definition->key()] = $composed;
            unset($this->inProgress[$definition->key()]);

            return $composed;
        }

        $parent = null;
        $parentFqcn = null;

        if ($definition->extensionBase !== null) {
            $base = $this->set->type($definition->extensionBase);
            $excludedBase = !$definition->extensionBase->isBuiltin()
                && $this->config->isExcluded($definition->extensionBase);

            if ($base !== null && $excludedBase) {
                $base = null;
            }

            if ($base === null) {
                if (!$definition->extensionBase->isBuiltin() && !$excludedBase) {
                    $this->diagnostics->warning(
                        'unresolved-extension-base',
                        sprintf('Base type "%s" of "%s" was not found; the class is generated without a parent.', (string) $definition->extensionBase, (string) $definition->name),
                        $definition->sourceFile,
                        (string) $definition->name,
                    );
                }
            } elseif ($base instanceof ComplexTypeDefinition) {
                if ($base->simpleContent) {
                    $this->diagnostics->warning(
                        'extends-simple-content-unsupported',
                        sprintf('Type "%s" extends simple-content type "%s"; the base value is not inherited.', (string) $definition->name, (string) $base->name),
                        $definition->sourceFile,
                        (string) $definition->name,
                    );
                } else {
                    $parent = $this->composeType($base);
                    $parentFqcn = $this->context->classFor($base);
                }
            } elseif ($base instanceof SimpleTypeDefinition) {
                $this->diagnostics->warning(
                    'extends-simple-type-unsupported',
                    sprintf('Complex type "%s" extends simple type "%s"; the class is generated without a parent.', (string) $definition->name, (string) $base->name),
                    $definition->sourceFile,
                    (string) $definition->name,
                );
            }
        }

        $inheritedProperties = $parent?->allProperties ?? [];
        $inheritedAttributes = $parent?->allAttributes ?? [];
        $usedNames = [];

        foreach ($inheritedProperties as $property) {
            $usedNames[$property->name] = true;
        }

        foreach ($inheritedAttributes as $attribute) {
            $usedNames[$attribute->name] = true;
        }

        $ownProperties = $this->buildProperties(
            $definition->elements,
            $definition->name->namespace,
            $definition->key(),
            $ownerClass,
            $definition->sourceFile,
            count($inheritedProperties) + 1,
            $omittedMembers,
            $fallbackMembers,
            $usedNames,
        );
        $ownAttributes = $this->buildAttributes($definition->attributes, $definition->key(), $usedNames);
        $allAttributes = $this->mergeAttributes($inheritedAttributes, $ownAttributes);

        $abstract = $definition->abstract && !$this->shouldMaterialize($definition->name);

        $composed = new ComposedType(
            definition: $definition,
            parentFqcn: $parentFqcn,
            parent: $parent,
            ownProperties: $ownProperties,
            allProperties: [...$inheritedProperties, ...$ownProperties],
            ownAttributes: $ownAttributes,
            allAttributes: $allAttributes,
            abstract: $abstract,
            extended: isset($this->extendedKeys[$definition->key()]),
            xsiType: $this->xsiTypeFor($definition, $definition->abstract && !$abstract),
            omittedMembers: $omittedMembers,
            fallbackMembers: $fallbackMembers,
        );

        $this->types[$definition->key()] = $composed;
        unset($this->inProgress[$definition->key()]);

        return $composed;
    }

    private function composeRoot(GlobalElement $root): ComposedRoot
    {
        $classFqcn = $this->context->rootClassFor($root->key());

        if ($classFqcn === null) {
            throw new \LogicException(sprintf('No root class assigned for "%s".', (string) $root->name));
        }

        $folder = $this->context->folder($root->name->namespace);

        if ($root->anonymousType !== null) {
            $parent = null;

            if ($root->anonymousType->extensionBase !== null) {
                $base = $this->set->type($root->anonymousType->extensionBase);

                if (
                    $base !== null
                    && !$root->anonymousType->extensionBase->isBuiltin()
                    && $this->config->isExcluded($root->anonymousType->extensionBase)
                ) {
                    $base = null;
                }

                if ($base instanceof ComplexTypeDefinition && !$base->simpleContent) {
                    $parent = $this->composeType($base);
                }
            }

            $inheritedProperties = $parent?->allProperties ?? [];
            $inheritedAttributes = $parent?->allAttributes ?? [];
            $omittedMembers = [];
            $fallbackMembers = [];
            $usedNames = [];

            foreach ($inheritedProperties as $property) {
                $usedNames[$property->name] = true;
            }

            foreach ($inheritedAttributes as $attribute) {
                $usedNames[$attribute->name] = true;
            }

            $ownProperties = $this->buildProperties(
                $root->anonymousType->elements,
                $root->name->namespace,
                $root->anonymousType->key(),
                $classFqcn,
                $root->sourceFile,
                count($inheritedProperties) + 1,
                $omittedMembers,
                $fallbackMembers,
                $usedNames,
            );
            $ownAttributes = $this->buildAttributes(
                $root->anonymousType->attributes,
                $root->anonymousType->key(),
                $usedNames,
            );
            $allAttributes = $this->mergeAttributes($inheritedAttributes, $ownAttributes);

            $composed = new ComposedRoot(
                element: $root,
                classFqcn: $classFqcn,
                folder: $folder,
                namespaceUri: $root->name->namespace,
                parent: $parent,
                anonymousType: $root->anonymousType,
                ownProperties: $ownProperties,
                allProperties: [...$inheritedProperties, ...$ownProperties],
                ownAttributes: $ownAttributes,
                allAttributes: $allAttributes,
                omittedMembers: $omittedMembers,
                fallbackMembers: $fallbackMembers,
            );

            $this->roots[$root->key()] = $composed;

            return $composed;
        }

        $type = $root->type !== null ? $this->set->type($root->type) : null;

        if ($type !== null && $root->type !== null && $this->config->isExcluded($root->type)) {
            $type = null;
        }

        if ($type === null) {
            $composed = new ComposedRoot(
                element: $root,
                classFqcn: $classFqcn,
                folder: $folder,
                namespaceUri: $root->name->namespace,
            );

            $this->roots[$root->key()] = $composed;

            return $composed;
        }

        if ($type instanceof SimpleTypeDefinition || ($type instanceof ComplexTypeDefinition && $type->simpleContent)) {
            $this->diagnostics->warning(
                'simple-root-unsupported',
                sprintf('Root element "%s" has a simple type; XML serialization of simple roots is not supported by the runtime serializer.', (string) $root->name),
                $root->sourceFile,
                (string) $root->name,
            );

            $attributes = $type instanceof ComplexTypeDefinition
                ? $this->composeType($type)->allAttributes
                : [];

            $composed = new ComposedRoot(
                element: $root,
                classFqcn: $classFqcn,
                folder: $folder,
                namespaceUri: $root->name->namespace,
                ownAttributes: $attributes,
                allAttributes: $attributes,
                valueable: true,
            );

            $this->roots[$root->key()] = $composed;

            return $composed;
        }

        /** @var ComplexTypeDefinition $type */
        $parent = $this->composeType($type);

        $composed = new ComposedRoot(
            element: $root,
            classFqcn: $classFqcn,
            folder: $folder,
            namespaceUri: $root->name->namespace,
            parent: $parent,
            allProperties: $parent->allProperties,
            allAttributes: $parent->allAttributes,
            omittedMembers: $parent->omittedMembers,
            fallbackMembers: $parent->fallbackMembers,
        );

        $this->roots[$root->key()] = $composed;

        return $composed;
    }

    /**
     * @param list<ElementDefinition> $elements
     * @param list<ExcludedMember> $omittedMembers
     * @param list<ExcludedMember> $fallbackMembers
     * @param array<string, true> $usedNames
     * @return list<ComposedProperty>
     */
    private function buildProperties(
        array $elements,
        string $namespaceUri,
        string $declaringTypeKey,
        string $ownerClass,
        string $sourceFile,
        int $startPosition,
        array &$omittedMembers,
        array &$fallbackMembers,
        array $usedNames = [],
    ): array {
        $properties = [];
        $position = $startPosition;

        foreach ($elements as $element) {
            $name = $this->context->names()->propertyName($element->name);

            if ($name === 'this') {
                $name = 'thisValue';
            }

            $base = $name;
            $suffix = 2;

            while (isset($usedNames[$name])) {
                $name = $base . $suffix;
                $suffix++;
            }

            $usedNames[$name] = true;

            $elementNamespace = $element->namespaceUri ?? $namespaceUri;
            $excludedNamespace = null;

            if ($this->config->isNamespaceExcluded($elementNamespace)) {
                $excludedNamespace = $elementNamespace;
            }

            if (
                $element->type !== null
                && !$element->type->isBuiltin()
                && $this->config->isExcluded($element->type)
            ) {
                $excludedNamespace = $element->type->namespace;
            }

            $implementAsString = false;

            if ($excludedNamespace !== null) {
                $member = new ExcludedMember(
                    ownerClass: $ownerClass,
                    propertyName: $name,
                    name: new QName($excludedNamespace, $element->name),
                    type: $element->type,
                    excludedNamespace: $excludedNamespace,
                    sourceFile: $sourceFile,
                    minOccurs: $element->minOccurs,
                );

                $implementAsString = $element->hasRequiredOccurrence()
                    && !$this->config->skipExcludedRequired
                    && $this->decision->shouldImplementAsString($member);

                if ($implementAsString) {
                    $fallbackMembers[] = $member;
                    $this->diagnostics->info(
                        'excluded-namespace-member',
                        sprintf(
                            'Element "%s" in "%s" is implemented as xsd:string because namespace "%s" is excluded.',
                            $member->label(),
                            $ownerClass,
                            $excludedNamespace,
                        ),
                        $sourceFile,
                        $member->label(),
                    );
                } else {
                    $omittedMembers[] = $member;
                    $this->diagnostics->info(
                        'excluded-namespace-member',
                        sprintf(
                            'Element "%s" in "%s" was omitted because namespace "%s" is excluded.',
                            $member->label(),
                            $ownerClass,
                            $excludedNamespace,
                        ),
                        $sourceFile,
                        $member->label(),
                    );

                    continue;
                }
            }

            $phpType = null;
            $builtinType = $implementAsString ? 'xsd:string' : $element->builtinType;

            if (!$implementAsString && $builtinType === null && $element->type !== null) {
                if ($element->type->isBuiltin()) {
                    $builtinType = 'xsd:' . $element->type->localName;
                } else {
                    $type = $this->set->type($element->type);

                    if ($type === null) {
                        $this->diagnostics->warning(
                            'unresolved-element-type',
                            sprintf('Element "%s" references unknown type "%s"; generated as string.', $element->name, (string) $element->type),
                            null,
                            $declaringTypeKey,
                        );
                        $builtinType = 'xsd:string';
                    } else {
                        $phpType = $this->context->classFor($type);

                        if ($phpType === null) {
                            $this->diagnostics->warning(
                                'missing-generated-class',
                                sprintf('No generated class found for type "%s"; element "%s" is generated as string.', (string) $type->name, $element->name),
                                null,
                                $declaringTypeKey,
                            );
                            $builtinType = 'xsd:string';
                        }
                    }
                }
            }

            if ($builtinType === null && $phpType === null) {
                $builtinType = 'xsd:string';
            }

            if ($builtinType !== null) {
                $phpType = $this->mapBuiltinType($builtinType);
            }

            // An excluded namespace has no generated enum case. For string
            // fallbacks of elements declared in such a namespace, keep the
            // declaring namespace in the emitted attribute so the generated
            // attribute argument remains a valid enum case.
            $propertyNamespace = $this->config->isNamespaceExcluded($elementNamespace)
                ? $namespaceUri
                : $elementNamespace;

            $collection = $element->isCollection();

            if ($collection && $builtinType !== null) {
                $this->diagnostics->warning(
                    'scalar-collection-approximated',
                    sprintf('Element "%s" repeats a scalar type; the runtime serializer expects objects in collections.', $element->name),
                    null,
                    $declaringTypeKey,
                );
            }

            $properties[] = new ComposedProperty(
                element: $element,
                name: $name,
                position: $position,
                namespaceUri: $propertyNamespace,
                phpType: $phpType,
                builtinType: $builtinType,
                collection: $collection,
                // Members of an xs:choice are alternatives, so no single one is
                // required in the constructor even when the group itself requires
                // a selection. ChoiceValidator enforces the group cardinality.
                required: $element->choiceGroup === null
                    && $element->hasRequiredOccurrence()
                    && !$element->nillable,
                inherited: false,
                declaringTypeKey: $declaringTypeKey,
            );

            $position++;
        }

        return $properties;
    }

    /**
     * Collects the attributes inherited through a simple-content base type.
     *
     * @return list<ComposedAttribute>
     */
    private function simpleContentBaseAttributes(ComplexTypeDefinition $definition): array
    {
        $base = $definition->extensionBase ?? $definition->restrictionBase;

        if ($base === null || $base->isBuiltin() || $this->config->isExcluded($base)) {
            return [];
        }

        $type = $this->set->type($base);

        if (!$type instanceof ComplexTypeDefinition) {
            return [];
        }

        return $this->composeType($type)->allAttributes;
    }

    /**
     * @param list<AttributeDefinition> $definitions
     * @param array<string, true> $usedNames
     * @return list<ComposedAttribute>
     */
    private function buildAttributes(array $definitions, string $declaringTypeKey, array &$usedNames): array
    {
        $attributes = [];

        foreach ($definitions as $definition) {
            if ($definition->isProhibited()) {
                continue;
            }

            [$phpType, $serializerType] = $this->resolveAttributeType($definition, $declaringTypeKey);
            $name = $this->context->names()->propertyName($definition->name);

            if ($name === 'this') {
                $name = 'thisValue';
            }

            $base = $name;
            $suffix = 2;

            while (isset($usedNames[$name])) {
                $name = $base . $suffix;
                $suffix++;
            }

            $usedNames[$name] = true;

            $attributes[] = new ComposedAttribute(
                definition: $definition,
                name: $name,
                phpType: $phpType,
                serializerType: $serializerType,
                required: $definition->isRequired(),
                inherited: false,
            );
        }

        return $attributes;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveAttributeType(AttributeDefinition $attribute, string $declaringTypeKey): array
    {
        $lexical = 'xsd:string';

        if ($attribute->builtinType !== null) {
            $lexical = $attribute->builtinType;
        } elseif ($attribute->type !== null) {
            if ($attribute->type->isBuiltin()) {
                $lexical = 'xsd:' . $attribute->type->localName;
            } else {
                $type = $this->set->type($attribute->type);
                $resolved = $this->resolveTypeLexical($type, []);

                if ($resolved !== null) {
                    $lexical = $resolved;
                } else {
                    $this->diagnostics->warning(
                        'unresolved-attribute-type',
                        sprintf('Attribute "%s" references type "%s" without a resolvable builtin base; generated as xsd:string.', $attribute->name, (string) $attribute->type),
                        null,
                        $declaringTypeKey,
                    );
                }
            }
        }

        return [$this->mapBuiltinType($lexical), $lexical];
    }

    /**
     * @param array<string, true> $visited
     */
    private function resolveTypeLexical(?TypeDefinition $type, array $visited): ?string
    {
        if ($type === null || isset($visited[$type->key()])) {
            return null;
        }

        $visited[$type->key()] = true;

        if ($type instanceof SimpleTypeDefinition) {
            $base = $type->restrictionBase ?? $type->listItemType;
        } elseif ($type instanceof ComplexTypeDefinition) {
            $base = $type->extensionBase ?? $type->restrictionBase;
        } else {
            return null;
        }

        if ($base === null) {
            return null;
        }

        if ($base->isBuiltin()) {
            return 'xsd:' . $base->localName;
        }

        return $this->resolveTypeLexical($this->set->type($base), $visited);
    }

    /**
     * @param list<ComposedAttribute> $inherited
     * @param list<ComposedAttribute> $own
     * @return list<ComposedAttribute>
     */
    private function mergeAttributes(array $inherited, array $own): array
    {
        if ($own === []) {
            return $inherited;
        }

        $overridden = [];

        foreach ($own as $attribute) {
            $overridden[$attribute->definition->name] = true;
        }

        $result = [];

        foreach ($inherited as $attribute) {
            if (!isset($overridden[$attribute->definition->name])) {
                $result[] = $attribute;
            }
        }

        return [...$result, ...$own];
    }

    private function shouldMaterialize(QName $name): bool
    {
        return match ($this->config->abstractTypes) {
            'materialize-all' => true,
            'preserve' => false,
            default => $this->reachability->isUsedAsElementType($name),
        };
    }

    /**
     * Determines whether an xsi:type annotation is required for a complex type.
     *
     * Concrete descendants of abstract XSD types must identify themselves with
     * xsi:type whenever they appear in a slot declared with the abstract base.
     * Materialised abstract types are instantiable (the generator does not make
     * them PHP abstract), so they use a concrete descendant as their xsi:type to
     * keep the serialized document schema-valid.
     */
    private function xsiTypeFor(ComplexTypeDefinition $definition, bool $materializedAbstract): ?QName
    {
        if ($definition->anonymous) {
            return null;
        }

        if ($definition->abstract) {
            // Abstract XSD types are materialised as instantiable PHP classes so
            // callers can construct them, but they must not claim a concrete
            // xsi:type. Choosing an arbitrary descendant would emit a type from
            // a schema that the validating document may not import.
            return null;
        }

        return $this->hasAbstractAncestor($definition) ? $definition->name : null;
    }

    private function hasAbstractAncestor(ComplexTypeDefinition $definition): bool
    {
        $visited = [$definition->key() => true];
        $base = $definition->extensionBase ?? $definition->restrictionBase;

        while ($base !== null && !$base->isBuiltin() && !$this->config->isExcluded($base) && !isset($visited[$base->key()])) {
            $visited[$base->key()] = true;
            $type = $this->set->type($base);

            if (!$type instanceof ComplexTypeDefinition) {
                return false;
            }

            if ($type->abstract) {
                return true;
            }

            $base = $type->extensionBase ?? $type->restrictionBase;
        }

        return false;
    }

    private function mapBuiltinType(string $type): string
    {
        $local = str_starts_with($type, 'xsd:') ? substr($type, 4) : $type;

        return match ($local) {
            'boolean' => 'bool',
            'decimal', 'float', 'double' => 'float',
            'integer', 'int', 'long', 'short', 'byte',
            'nonNegativeInteger', 'positiveInteger', 'nonPositiveInteger', 'negativeInteger',
            'unsignedLong', 'unsignedInt', 'unsignedShort', 'unsignedByte' => 'int',
            'date', 'dateTime' => 'DateTimeImmutable',
            'anyType' => 'mixed',
            default => 'string',
        };
    }
}
