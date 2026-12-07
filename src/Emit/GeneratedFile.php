<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

final readonly class GeneratedFile
{
    public function __construct(
        public string $relativePath,
        public string $code,
        public string $kind,
    ) {
    }
}
