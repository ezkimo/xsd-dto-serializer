<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

final readonly class GlobalElement
{
    public function __construct(
        public QName $name,
        public ?QName $type = null,
        public ?ComplexTypeDefinition $anonymousType = null,
        public ?string $documentation = null,
        public string $sourceFile = '',
        public bool $abstract = false,
        public bool $nillable = false,
        public ?string $default = null,
        public ?string $fixed = null,
        public ?QName $substitutionGroup = null,
    ) {
    }

    public function key(): string
    {
        return $this->name->key();
    }
}
