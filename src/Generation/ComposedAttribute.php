<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use MMNewmedia\XsdDtoSerializer\SchemaModel\AttributeDefinition;

final readonly class ComposedAttribute
{
    public function __construct(
        public AttributeDefinition $definition,
        public string $name,
        public string $phpType,
        public string $serializerType,
        public bool $required,
        public bool $inherited,
    ) {
    }
}
