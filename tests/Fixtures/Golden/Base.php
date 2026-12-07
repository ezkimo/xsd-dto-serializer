<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\Fixture\V1_0\Common;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\Fixture\Namespaces;

/**
 * Basis-Datentyp.
 */
#[Xsd\ComplexType(name: 'CT_Base')]
#[Xsd\Schema(targetNamespace: Namespaces::COMMON, xmlns: Namespaces::COMMON)]
readonly class Base
{
    public function __construct(
        #[Xsd\Element(namespace: Namespaces::COMMON, name: 'Id', type: 'xsd:string')]
        #[Xsd\Sequence(position: 1)]
        public string $id
    )
    {
    }
}
