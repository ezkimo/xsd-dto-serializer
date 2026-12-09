<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

use MMNewmedia\XsdDtoSerializer\Generation\ComposedAttribute;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedModel;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedProperty;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedRoot;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedType;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use ReflectionClass;
use SplObjectStorage;

/**
 * Builds minimal but schema-valid sample DTOs for generated root classes.
 */
final class SampleDtoFactory
{
    /**
     * @var array<class-string, ComposedType>
     */
    private array $typesByClass = [];

    /**
     * @var array<string, class-string>
     */
    private array $classByTypeKey = [];

    public function __construct(
        ComposedModel $model,
        GenerationContext $context,
        private readonly SampleValueGenerator $values,
    ) {
        foreach ($model->types as $composed) {
            $class = $context->classFor($composed->definition);

            if ($class === null) {
                continue;
            }

            /** @var class-string $class */
            $this->typesByClass[$class] = $composed;
            $this->classByTypeKey[$composed->definition->key()] = $class;
        }
    }

    public function create(ComposedRoot $root): object
    {
        /** @var class-string $class */
        $class = $root->classFqcn;
        $this->ensureClass($class);

        if ($root->anonymousType !== null) {
            $this->assertSupported($root->anonymousType, $root->parent);
        } elseif ($root->parent !== null) {
            $this->assertComposedSupported($root->parent);
        }

        $stack = [$class => true];

        if ($root->parent !== null) {
            $stack[$root->parent->definition->key()] = true;
        }

        if ($root->anonymousType !== null) {
            $stack[$root->anonymousType->key()] = true;
        }

        $arguments = $this->buildArguments(
            $root->constructorProperties(),
            $root->constructorAttributes(),
            $stack,
        );

        /** @psalm-suppress MixedMethodCall The class is generated at runtime. */
        return new $class(...$arguments);
    }

    /**
     * @param list<ComposedProperty> $properties
     * @param list<ComposedAttribute> $attributes
     * @param array<string, true> $stack
     * @return array<string, mixed>
     */
    private function buildArguments(array $properties, array $attributes, array $stack): array
    {
        /** @var array<string, mixed> $arguments */
        $arguments = [];
        $groups = [];

        foreach ($properties as $property) {
            $group = $property->element->choiceGroup;

            if ($group !== null) {
                $groups[$group][] = $property;
            }
        }

        /** @var list<ComposedProperty> $members */
        foreach ($groups as $group => $members) {
            $first = $members[0];

            if ($first->element->choiceMinOccurs <= 0) {
                continue;
            }

            $needed = $first->element->choiceMinOccurs;

            if ($first->element->choiceMaxOccurs !== null) {
                $needed = min($needed, $first->element->choiceMaxOccurs);
            }

            $generated = 0;
            $lastFailure = null;

            foreach ($members as $member) {
                if ($generated >= $needed) {
                    break;
                }

                try {
                    /** @psalm-suppress MixedAssignment Sample values are intentionally dynamic. */
                    $arguments[$member->name] = $this->buildPropertyValue($member, $stack);
                    $generated++;
                } catch (SampleGenerationException $exception) {
                    $lastFailure = $exception;
                }
            }

            if ($generated < $needed) {
                throw new SampleGenerationException(sprintf(
                    'Choice group "%s" requires %d selected alternative(s) but only %d could be generated%s',
                    $group,
                    $needed,
                    $generated,
                    $lastFailure !== null ? ': ' . $lastFailure->getMessage() : '.',
                ));
            }
        }

        foreach ($properties as $property) {
            if ($property->element->choiceGroup !== null) {
                continue;
            }

            if (!$property->element->hasRequiredOccurrence()) {
                continue;
            }

            try {
                /** @psalm-suppress MixedAssignment Sample values are intentionally dynamic. */
                $arguments[$property->name] = $this->buildPropertyValue($property, $stack);
            } catch (SampleGenerationException $exception) {
                throw new SampleGenerationException(sprintf(
                    'Required element "%s" could not be generated: %s',
                    $property->element->name,
                    $exception->getMessage(),
                ));
            }
        }

        foreach ($attributes as $attribute) {
            if (!$attribute->required) {
                continue;
            }

            try {
                /** @psalm-suppress MixedAssignment Sample values are intentionally dynamic. */
                $arguments[$attribute->name] = $this->buildAttributeValue($attribute);
            } catch (SampleGenerationException $exception) {
                throw new SampleGenerationException(sprintf(
                    'Required attribute "%s" could not be generated: %s',
                    $attribute->definition->name,
                    $exception->getMessage(),
                ));
            }
        }

        return $arguments;
    }

    /**
     * @param array<string, true> $stack
     */
    private function buildPropertyValue(ComposedProperty $property, array $stack): mixed
    {
        $value = $this->buildElementValue($property, $stack);

        if (!$property->collection) {
            return $value;
        }

        if (!is_object($value)) {
            throw new SampleGenerationException(sprintf(
                'Collection element "%s" is scalar; the runtime serializer requires objects in collections.',
                $property->element->name,
            ));
        }

        $collection = new SplObjectStorage();
        $collection->offsetSet($value, null);

        return $collection;
    }

    /**
     * @param array<string, true> $stack
     */
    private function buildElementValue(ComposedProperty $property, array $stack): mixed
    {
        $fixed = $property->element->fixed ?? $property->element->default;

        if ($property->builtinType !== null) {
            $lexical = $fixed ?? $this->values->lexicalValue($property->builtinType);

            return $this->values->phpFromLexical($property->builtinType, $lexical);
        }

        $phpType = $property->phpType;

        if ($phpType === null) {
            throw new SampleGenerationException(sprintf(
                'Element "%s" has no generated PHP type.',
                $property->element->name,
            ));
        }

        $composed = $this->typesByClass[$phpType] ?? null;

        if ($composed === null) {
            throw new SampleGenerationException(sprintf(
                'No composed type found for element "%s" type "%s".',
                $property->element->name,
                $phpType,
            ));
        }

        $definition = $composed->definition;

        if ($definition instanceof SimpleTypeDefinition) {
            /** @var class-string $class */
            $class = $phpType;
            $this->ensureClass($class);
            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract()) {
                throw new SampleGenerationException(sprintf(
                    'Value type "%s" is abstract.',
                    $class,
                ));
            }

            /** @psalm-suppress MixedMethodCall The class is generated at runtime. */
            $object = new $class();
            /** @psalm-suppress MixedMethodCall The generated value class implements ValueableInterface. */
            $object->setValue($this->values->sampleLexical($definition->name, $fixed));

            return $object;
        }

        if ($definition instanceof ComplexTypeDefinition && $definition->simpleContent) {
            $object = $this->buildComplexObject($composed, $stack);
            /** @psalm-suppress MixedMethodCall The generated type implements ValueableInterface. */
            $object->setValue($this->values->sampleLexical($definition->name, $fixed));

            return $object;
        }

        return $this->buildComplexObject($composed, $stack);
    }

    /**
     * @param array<string, true> $stack
     */
    private function buildComplexObject(ComposedType $composed, array $stack): object
    {
        $key = $composed->definition->key();

        if (isset($stack[$key])) {
            throw new SampleGenerationException(sprintf(
                'Type "%s" is recursive and cannot be terminated for a required element.',
                (string) $composed->definition->name,
            ));
        }

        $class = $this->classByTypeKey[$key] ?? null;

        if ($class === null) {
            throw new SampleGenerationException(sprintf(
                'No generated class found for type "%s".',
                (string) $composed->definition->name,
            ));
        }

        $this->ensureClass($class);
        $reflection = new ReflectionClass($class);

        if ($reflection->isAbstract()) {
            throw new SampleGenerationException(sprintf(
                'Type "%s" is abstract and has no concrete sample instance.',
                (string) $composed->definition->name,
            ));
        }

        $this->assertComposedSupported($composed);

        $stack[$key] = true;
        $arguments = $this->buildArguments(
            $composed->constructorProperties(),
            $composed->constructorAttributes(),
            $stack,
        );

        /** @psalm-suppress MixedMethodCall The class is generated at runtime. */
        return new $class(...$arguments);
    }

    private function buildAttributeValue(ComposedAttribute $attribute): mixed
    {
        $definition = $attribute->definition;
        $fixed = $definition->fixed ?? $definition->default;

        if ($fixed !== null) {
            return $this->values->phpFromLexical($attribute->serializerType, $fixed);
        }

        if ($definition->type === null) {
            $builtin = $definition->builtinType ?? $attribute->serializerType;
            $lexical = $this->values->lexicalValue($builtin);
        } else {
            $lexical = $this->values->sampleLexical($definition->type);
        }

        return $this->values->phpFromLexical($attribute->serializerType, $lexical);
    }

    /**
     * @param class-string $class
     */
    private function ensureClass(string $class): void
    {
        if (!class_exists($class)) {
            throw new SampleGenerationException(sprintf('Generated class "%s" could not be loaded.', $class));
        }
    }

    private function assertComposedSupported(ComposedType $composed): void
    {
        $definition = $composed->definition;

        if (!$definition instanceof ComplexTypeDefinition) {
            return;
        }

        $this->assertSupported($definition, $composed->parent);
    }

    private function assertSupported(ComplexTypeDefinition $definition, ?ComposedType $parent): void
    {
        $current = $definition;
        $currentParent = $parent;
        $visited = [];

        while (!isset($visited[$current->key()])) {
            $visited[$current->key()] = true;

            if ($current->hasUnsupportedContent) {
                throw new SampleGenerationException(sprintf(
                    'Type "%s" contains unsupported content (xsd:group references are not expanded).',
                    (string) $current->name,
                ));
            }

            foreach ($current->wildcards as $wildcard) {
                if ($wildcard->minOccurs >= 1) {
                    throw new SampleGenerationException(sprintf(
                        'Type "%s" requires an xsd:any wildcard element that the generator does not emit.',
                        (string) $current->name,
                    ));
                }
            }

            if ($currentParent === null) {
                return;
            }

            $parentDefinition = $currentParent->definition;

            if (!$parentDefinition instanceof ComplexTypeDefinition) {
                return;
            }

            $current = $parentDefinition;
            $currentParent = $currentParent->parent;
        }
    }
}
