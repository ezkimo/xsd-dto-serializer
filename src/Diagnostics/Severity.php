<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Diagnostics;

enum Severity: string
{
    case Error = 'error';
    case Warning = 'warning';
    case Info = 'info';
}
