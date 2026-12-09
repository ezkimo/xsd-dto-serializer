<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

use RuntimeException;

/**
 * Raised when a minimal sample DTO cannot be constructed for a root element.
 */
final class SampleGenerationException extends RuntimeException
{
}
