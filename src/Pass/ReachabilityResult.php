<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Pass;

use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;

final class ReachabilityResult
{
    /**
     * @var list<TypeDefinition>
     */
    public array $types = [];

    /**
     * @var array<string, true>
     */
    public array $typeKeys = [];

    /**
     * @var array<string, true>
     */
    public array $usedAsElementType = [];

    /**
     * @var list<GlobalElement>
     */
    public array $roots = [];

    public function isUsedAsElementType(QName $type): bool
    {
        return isset($this->usedAsElementType[$type->key()]);
    }
}
