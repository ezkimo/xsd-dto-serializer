<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement;

final class ComposedRoot
{
    /**
     * @param list<ComposedProperty> $ownProperties
     * @param list<ComposedProperty> $allProperties
     * @param list<ComposedAttribute> $ownAttributes
     * @param list<ComposedAttribute> $allAttributes
     * @param list<ExcludedMember> $omittedMembers
     * @param list<ExcludedMember> $fallbackMembers
     */
    public function __construct(
        public readonly GlobalElement $element,
        public readonly string $classFqcn,
        public readonly string $folder,
        public readonly string $namespaceUri,
        public readonly ?ComposedType $parent = null,
        public readonly ?ComplexTypeDefinition $anonymousType = null,
        public readonly array $ownProperties = [],
        public readonly array $allProperties = [],
        public readonly array $ownAttributes = [],
        public readonly array $allAttributes = [],
        public readonly bool $valueable = false,
        public readonly array $omittedMembers = [],
        public readonly array $fallbackMembers = [],
    ) {
    }

    public function hasOwnElements(): bool
    {
        return $this->ownProperties !== [];
    }

    /**
     * @return list<ComposedProperty>
     */
    public function inheritedProperties(): array
    {
        return $this->parent?->allProperties ?? [];
    }

    /**
     * @return list<ComposedProperty>
     */
    public function constructorProperties(): array
    {
        return [...$this->inheritedProperties(), ...$this->ownProperties];
    }

    /**
     * @return list<ComposedAttribute>
     */
    public function inheritedAttributes(): array
    {
        return $this->parent?->allAttributes ?? [];
    }

    /**
     * @return list<ComposedAttribute>
     */
    public function constructorAttributes(): array
    {
        return [...$this->inheritedAttributes(), ...$this->ownAttributes];
    }

    public function hasOwnMembers(): bool
    {
        return $this->ownProperties !== [] || $this->ownAttributes !== [];
    }
}
