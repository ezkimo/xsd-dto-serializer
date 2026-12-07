<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

final readonly class Facet
{
    public function __construct(
        public string $kind,
        public string $value,
        public ?string $documentation = null,
    ) {
    }
}
