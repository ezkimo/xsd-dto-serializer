<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement;
use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;
use MMNewmedia\XsdDtoSerializer\Schema\QName;

final class ComposedModel
{
    /**
     * @param array<string, ComposedType> $types
     * @param array<string, ComposedRoot> $roots
     */
    public function __construct(
        public readonly array $types,
        public readonly array $roots,
    ) {
    }

    public function typeFor(TypeDefinition|QName|string $type): ?ComposedType
    {
        $key = $type instanceof TypeDefinition
            ? $type->key()
            : ($type instanceof QName ? $type->key() : $type);

        return $this->types[$key] ?? null;
    }

    public function rootFor(GlobalElement|string $root): ?ComposedRoot
    {
        $key = $root instanceof GlobalElement ? $root->key() : $root;

        return $this->roots[$key] ?? null;
    }
}
