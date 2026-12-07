<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\V1_0\Core;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\Namespaces;
use SplObjectStorage;

#[Xsd\ComplexType(name: 'CT_Leaf')]
#[Xsd\Extension(base: Middle::class)]
#[Xsd\Schema(targetNamespace: Namespaces::M2_CORE, xmlns: Namespaces::M2_CORE)]
readonly class Leaf extends Middle
{
    public function __construct(
        string $id,
        #[Xsd\Element(namespace: Namespaces::M2_CORE, name: 'RequiredAfter', type: 'xsd:int')]
        #[Xsd\Sequence(position: 4)]
        public int $requiredAfter,
        ?string $middleNote = null,
        #[Xsd\Element(namespace: Namespaces::M2_CORE, name: 'OptionalFirst', type: 'xsd:string', minOccurs: 0)]
        #[Xsd\Sequence(position: 3)]
        public ?string $optionalFirst = null,
        #[Xsd\Element(namespace: Namespaces::M2_CORE, name: 'Item', type: Middle::class, maxOccurs: PHP_INT_MAX, minOccurs: 0)]
        #[Xsd\Sequence(position: 5)]
        public SplObjectStorage $item = new SplObjectStorage()
    )
    {
        parent::__construct(id: $id, middleNote: $middleNote);
    }
}
