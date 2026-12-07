<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\Fixture;

use MMNewmedia\XsdDtoSerializer\Tests\Generated\Fixture\V1_0\Common\CreateThing;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\Fixture\V1_0\Common\DerivedRoot;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\Fixture\V1_0\Other\Ping;

final class Manifest
{
    /**
     * @return array<string, class-string>
     */
    public static function rootClasses(): array
    {
        return ['createThing' => CreateThing::class, 'derived' => DerivedRoot::class, 'ping' => Ping::class];
    }
    /**
     * @return array<string, array<string, class-string>>
     */
    public static function rootClassesByNamespace(): array
    {
        return ['http://example.com/ns/common' => ['createThing' => CreateThing::class, 'derived' => DerivedRoot::class], 'http://example.com/ns/other' => ['ping' => Ping::class]];
    }
}
