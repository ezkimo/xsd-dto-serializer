<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\V1_0\Core;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\Namespaces;

#[Xsd\ComplexType(name: 'CT_ConcreteEvent')]
#[Xsd\Extension(base: AbstractEvent::class)]
#[Xsd\XsiType(name: 'CT_ConcreteEvent', namespace: Namespaces::M2_CORE)]
#[Xsd\Schema(targetNamespace: Namespaces::M2_CORE, xmlns: Namespaces::M2_CORE)]
readonly class ConcreteEvent extends AbstractEvent
{
    public function __construct(
        string $eventId,
        #[Xsd\Element(namespace: Namespaces::M2_CORE, name: 'Payload', type: 'xsd:string', minOccurs: 0)]
        #[Xsd\Sequence(position: 2)]
        public ?string $payload = null
    )
    {
        parent::__construct(eventId: $eventId);
    }
}
