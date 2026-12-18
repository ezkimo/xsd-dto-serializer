<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;
use MMNewmedia\XsdDtoSerializer\Schema\QName;

final class ComposedType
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
        public readonly TypeDefinition $definition,
        public readonly ?string $parentFqcn = null,
        public readonly ?self $parent = null,
        public readonly array $ownProperties = [],
        public readonly array $allProperties = [],
        public readonly array $ownAttributes = [],
        public readonly array $allAttributes = [],
        public readonly bool $abstract = false,
        public readonly bool $simple = false,
        public readonly bool $extended = false,
        public readonly ?QName $xsiType = null,
        public readonly array $omittedMembers = [],
        public readonly array $fallbackMembers = [],
    ) {
    }

    public function key(): string
    {
        return $this->definition->key();
    }

    public function hasOwnElements(): bool
    {
        return $this->ownProperties !== [];
    }

    public function hasInheritedElements(): bool
    {
        return $this->parent !== null && $this->parent->allProperties !== [];
    }

    /**
     * All inherited element properties from the ancestor chain.
     *
     * @return list<ComposedProperty>
     */
    public function inheritedProperties(): array
    {
        return $this->parent?->allProperties ?? [];
    }

    /**
     * Constructor parameters for a class that adds own elements.
     *
     * @return list<ComposedProperty>
     */
    public function constructorProperties(): array
    {
        return [...$this->inheritedProperties(), ...$this->ownProperties];
    }

    /**
     * All inherited attribute properties from the ancestor chain.
     *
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
