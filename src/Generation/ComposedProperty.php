<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use MMNewmedia\XsdDtoSerializer\SchemaModel\ElementDefinition;

final readonly class ComposedProperty
{
    public function __construct(
        public ElementDefinition $element,
        public string $name,
        public int $position,
        public string $namespaceUri,
        public ?string $phpType,
        public ?string $builtinType,
        public bool $collection,
        public bool $required,
        public bool $inherited,
        public string $declaringTypeKey,
    ) {
    }

    public function attributeType(): string
    {
        return $this->builtinType ?? $this->phpType ?? 'string';
    }

    public function isObjectType(): bool
    {
        return $this->builtinType === null && $this->phpType !== null;
    }
}
