<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

use MMNewmedia\Serializer\XmlDtoSerializer;

/**
 * Serializes a DTO with XmlDtoSerializer and validates the result against an XSD.
 *
 * Serialization errors are not converted into a ValidationResult; callers that
 * want to treat them as validation failures should catch the thrown exception.
 */
final class DtoXmlValidator
{
    private readonly XmlSchemaValidator $schemaValidator;

    private readonly XmlDtoSerializer $serializer;

    public function __construct(
        ?XmlDtoSerializer $serializer = null,
        ?XmlSchemaValidator $schemaValidator = null,
    ) {
        $this->serializer = $serializer ?? new XmlDtoSerializer();
        $this->schemaValidator = $schemaValidator ?? new XmlSchemaValidator();
    }

    public function validate(object $dto, string $schemaPath): ValidationResult
    {
        $xml = $this->serializer->serialize($dto);

        return $this->schemaValidator->validate($xml, $schemaPath);
    }
}
