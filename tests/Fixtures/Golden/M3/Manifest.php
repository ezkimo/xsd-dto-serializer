<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Generated\M3;

use MMNewmedia\XsdDtoSerializer\Tests\Generated\M3\V1_0\Core\Anonymous;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M3\V1_0\Core\ReachableRoot;
use MMNewmedia\XsdDtoSerializer\Tests\Generated\M3\V1_0\Core\ThingRoot;

final class Manifest
{
    /**
     * @return array<string, class-string>
     */
    public static function rootClasses(): array
    {
        return ['anonymous' => Anonymous::class, 'reachable' => ReachableRoot::class, 'thing' => ThingRoot::class];
    }
    /**
     * @return array<string, array<string, class-string>>
     */
    public static function rootClassesByNamespace(): array
    {
        return ['http://example.com/ns/m3/core' => ['anonymous' => Anonymous::class, 'reachable' => ReachableRoot::class, 'thing' => ThingRoot::class]];
    }
}
