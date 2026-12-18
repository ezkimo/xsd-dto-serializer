<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

final readonly class ExcludedMember
{
    public function __construct(
        public string $ownerClass,
        public string $propertyName,
        public QName $name,
        public ?QName $type,
        public string $excludedNamespace,
        public string $sourceFile,
        public int $minOccurs = 1,
    ) {
    }

    public function label(): string
    {
        return (string) $this->name;
    }

    public function typeLabel(): string
    {
        return $this->type === null ? 'unknown' : (string) $this->type;
    }

    public function description(): string
    {
        return sprintf(
            'Element "%s" (property "%s") in class "%s" references excluded namespace "%s" via type "%s" and has minOccurs="%d".',
            $this->label(),
            $this->propertyName,
            $this->ownerClass,
            $this->excludedNamespace,
            $this->typeLabel(),
            $this->minOccurs,
        );
    }
}
