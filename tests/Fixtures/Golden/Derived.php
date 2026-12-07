<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\Fixture\V1_0\Common;

use MMNewmedia\Xsd;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\Fixture\Namespaces;
use SplObjectStorage;

#[Xsd\ComplexType(name: 'CT_Derived')]
#[Xsd\Extension(base: Base::class)]
#[Xsd\Schema(targetNamespace: Namespaces::COMMON, xmlns: Namespaces::COMMON)]
readonly class Derived extends Base
{
    public function __construct(
        string $id,
        #[Xsd\Element(namespace: Namespaces::COMMON, name: 'Color', type: Color::class)]
        #[Xsd\Sequence(position: 2)]
        public Color $color,
        #[Xsd\Element(namespace: Namespaces::COMMON, name: 'Code', type: Code::class, maxOccurs: PHP_INT_MAX, minOccurs: 0)]
        #[Xsd\Sequence(position: 3)]
        public SplObjectStorage $code = new SplObjectStorage(),
        #[Xsd\Element(namespace: Namespaces::COMMON, name: 'Note', type: 'xsd:string', minOccurs: 0)]
        #[Xsd\Sequence(position: 4)]
        public ?string $note = null,
        #[Xsd\Element(namespace: Namespaces::COMMON, name: 'Count', type: 'xsd:int', minOccurs: 0)]
        #[Xsd\Sequence(position: 5)]
        public ?int $count = null
    )
    {
        parent::__construct(id: $id);
    }
}
