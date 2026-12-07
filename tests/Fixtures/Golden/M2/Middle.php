<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\V1_0\Core;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\Namespaces;

#[Xsd\ComplexType(name: 'CT_Middle')]
#[Xsd\Extension(base: Base::class)]
#[Xsd\Schema(targetNamespace: Namespaces::M2_CORE, xmlns: Namespaces::M2_CORE)]
readonly class Middle extends Base
{
    public function __construct(
        string $id,
        #[Xsd\Element(namespace: Namespaces::M2_CORE, name: 'MiddleNote', type: 'xsd:string', minOccurs: 0)]
        #[Xsd\Sequence(position: 2)]
        public ?string $middleNote = null
    )
    {
        parent::__construct(id: $id);
    }
}
