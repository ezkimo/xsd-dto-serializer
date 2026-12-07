<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

final readonly class AttributeDefinition
{
    public function __construct(
        public string $name,
        public ?QName $type = null,
        public ?string $builtinType = null,
        public string $use = 'optional',
        public ?string $default = null,
        public ?string $fixed = null,
        public ?string $form = null,
        public ?string $documentation = null,
    ) {
    }

    public function isRequired(): bool
    {
        return $this->use === 'required';
    }

    public function isProhibited(): bool
    {
        return $this->use === 'prohibited';
    }
}
