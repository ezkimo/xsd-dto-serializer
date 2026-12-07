<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\V1_0\A;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\Namespaces;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M2\V1_0\B\Thing as Thing2;

#[Xsd\ComplexType(name: 'CT_Bundle')]
#[Xsd\Schema(targetNamespace: Namespaces::M2_A, xmlns: Namespaces::M2_A)]
readonly class Bundle
{
    public function __construct(
        #[Xsd\Element(namespace: Namespaces::M2_A, name: 'LocalThing', type: Thing::class)]
        #[Xsd\Sequence(position: 1)]
        public Thing $localThing,
        #[Xsd\Element(namespace: Namespaces::M2_A, name: 'RemoteThing', type: Thing2::class)]
        #[Xsd\Sequence(position: 2)]
        public Thing2 $remoteThing
    )
    {
    }
}
