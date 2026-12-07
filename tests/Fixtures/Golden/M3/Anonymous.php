<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M3\V1_0\Core;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M3\Namespaces;

#[Xsd\RootElement(namespace: Namespaces::M3_CORE, name: 'anonymous')]
#[Xsd\Schema(targetNamespace: Namespaces::M3_CORE, xmlns: Namespaces::M3_CORE)]
final readonly class Anonymous
{
    public function __construct(
        #[Xsd\Element(namespace: Namespaces::M3_CORE, name: 'Inner', type: Reachable::class)]
        #[Xsd\Sequence(position: 1)]
        public Reachable $inner,
        #[Xsd\Element(namespace: Namespaces::M3_CORE, name: 'Flag', type: 'xsd:boolean', minOccurs: 0)]
        #[Xsd\Sequence(position: 2)]
        public ?bool $flag = null
    )
    {
    }
}
