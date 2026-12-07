<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

final class SimpleTypeDefinition extends TypeDefinition
{
    /**
     * @param list<Facet> $facets
     * @param list<QName> $unionMemberTypes
     */
    public function __construct(
        QName $name,
        string $sourceFile,
        ?string $documentation = null,
        bool $abstract = false,
        public readonly ?QName $restrictionBase = null,
        public readonly array $facets = [],
        public readonly bool $isList = false,
        public readonly ?QName $listItemType = null,
        public readonly bool $isUnion = false,
        public readonly array $unionMemberTypes = [],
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

    public function hasFacet(string $kind): bool
    {
        foreach ($this->facets as $facet) {
            if ($facet->kind === $kind) {
                return true;
            }
        }

        return false;
    }
}
