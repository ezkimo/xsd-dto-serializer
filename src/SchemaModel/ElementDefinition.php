<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

final readonly class ElementDefinition
{
    public function __construct(
        public string $name,
        public ?QName $type = null,
        public ?string $builtinType = null,
        public int $minOccurs = 1,
        public ?int $maxOccurs = 1,
        public bool $nillable = false,
        public ?string $default = null,
        public ?string $fixed = null,
        public ?string $documentation = null,
        public ?QName $ref = null,
        public ?string $namespaceUri = null,
        public ?string $choiceGroup = null,
        public int $choiceMinOccurs = 1,
        public ?int $choiceMaxOccurs = 1,
        public bool $inAllGroup = false,
    ) {
    }

    public function isCollection(): bool
    {
        return $this->maxOccurs === null || $this->maxOccurs > 1;
    }

    public function isRequired(): bool
    {
        return $this->hasRequiredOccurrence() && !$this->isCollection() && !$this->nillable;
    }

    public function hasRequiredOccurrence(): bool
    {
        return $this->minOccurs >= 1;
    }
}
