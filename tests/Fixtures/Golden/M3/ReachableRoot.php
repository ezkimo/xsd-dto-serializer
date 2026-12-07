<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M3\V1_0\Core;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M3\Namespaces;

#[Xsd\RootElement(namespace: Namespaces::M3_CORE, name: 'reachable')]
#[Xsd\Schema(targetNamespace: Namespaces::M3_CORE, xmlns: Namespaces::M3_CORE)]
final readonly class ReachableRoot extends Reachable
{
}
