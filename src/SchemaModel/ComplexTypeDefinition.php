<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

final class ComplexTypeDefinition extends TypeDefinition
{
    /**
     * @param list<ElementDefinition> $elements
     * @param list<Facet> $facets
     * @param list<AttributeDefinition> $attributes
     * @param list<WildcardDefinition> $wildcards
     */
    public function __construct(
        QName $name,
        string $sourceFile,
        ?string $documentation = null,
        bool $abstract = false,
        public readonly bool $simpleContent = false,
        public readonly ?QName $extensionBase = null,
        public readonly ?QName $restrictionBase = null,
        public readonly array $elements = [],
        public readonly array $facets = [],
        public readonly array $attributes = [],
        public readonly bool $hasUnsupportedContent = false,
        public readonly bool $anonymous = false,
        public readonly bool $mixed = false,
        public readonly bool $all = false,
        public readonly int $allMinOccurs = 1,
        public readonly int $allMaxOccurs = 1,
        public readonly array $wildcards = [],
        public readonly ?WildcardDefinition $anyAttribute = null,
        ?string $final = null,
        ?string $block = null,
        ?string $id = null,
    ) {
        parent::__construct($name, $sourceFile, $documentation, $abstract, $final, $block, $id);
    }

    /**
     * @return list<Facet>
     */
    public function facetsOf(string $kind): array
    {
        return array_values(array_filter(
            $this->facets,
            static fn (Facet $facet): bool => $facet->kind === $kind,
        ));
    }

    /**
     * @return list<Facet>
     */
    public function enumerationFacets(): array
    {
        return $this->facetsOf('enumeration');
    }
}
