<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

abstract class TypeDefinition
{
    public function __construct(
        public readonly QName $name,
        public readonly string $sourceFile,
        public readonly ?string $documentation = null,
        public readonly bool $abstract = false,
        public readonly ?string $final = null,
        public readonly ?string $block = null,
        public readonly ?string $id = null,
    ) {
    }

    public function key(): string
    {
        return $this->name->key();
    }
}
