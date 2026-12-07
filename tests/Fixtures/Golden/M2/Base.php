<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\V1_0\Core;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\Namespaces;

/**
 * Wurzel der dreistufigen Vererbung.
 */
#[Xsd\ComplexType(name: 'CT_Base')]
#[Xsd\Schema(targetNamespace: Namespaces::M2_CORE, xmlns: Namespaces::M2_CORE)]
readonly class Base
{
    public function __construct(
        #[Xsd\Element(namespace: Namespaces::M2_CORE, name: 'Id', type: 'xsd:string')]
        #[Xsd\Sequence(position: 1)]
        public string $id
    )
    {
    }
}
