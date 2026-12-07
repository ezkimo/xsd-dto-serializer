<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

final readonly class WildcardDefinition
{
    /**
     * @param list<string> $namespace
     */
    public function __construct(
        public array $namespace = ['##any'],
        public string $processContents = 'strict',
        public int $minOccurs = 1,
        public ?int $maxOccurs = 1,
        public ?string $id = null,
    ) {
    }

    public function isCollection(): bool
    {
        return $this->maxOccurs === null || $this->maxOccurs > 1;
    }
}
