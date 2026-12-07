<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\V1_0\Core;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\Namespaces;

#[Xsd\ComplexType(name: 'CT_AbstractEvent', abstract: true)]
#[Xsd\Schema(targetNamespace: Namespaces::M2_CORE, xmlns: Namespaces::M2_CORE)]
abstract readonly class AbstractEvent
{
    public function __construct(
        #[Xsd\Element(namespace: Namespaces::M2_CORE, name: 'EventId', type: 'xsd:string')]
        #[Xsd\Sequence(position: 1)]
        public string $eventId
    )
    {
    }
}
