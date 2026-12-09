<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

use DOMDocument;

/**
 * Validates an XML document string against an XSD schema file.
 */
final class XmlSchemaValidator
{
    public function validate(string $xml, string $schemaPath): ValidationResult
    {
        if (!is_file($schemaPath)) {
            return ValidationResult::invalid([
                new ValidationIssue(sprintf('Schema file "%s" does not exist.', $schemaPath)),
            ], $xml);
        }

        if ($xml === '') {
            return ValidationResult::invalid([
                new ValidationIssue('XML document is empty.'),
            ], $xml);
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new DOMDocument();

            if (!$document->loadXML($xml, LIBXML_NONET)) {
                return ValidationResult::invalid(
                    $this->collectIssues('XML parse error: '),
                    $xml,
                );
            }

            $valid = $document->schemaValidate($schemaPath);

            if ($valid) {
                return ValidationResult::valid($xml);
            }

            $issues = $this->collectIssues('Schema validation error: ');

            if ($issues === []) {
                $issues[] = new ValidationIssue('XML does not conform to the schema.');
            }

            return ValidationResult::invalid($issues, $xml);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @return list<ValidationIssue>
     */
    private function collectIssues(string $prefix): array
    {
        $issues = [];

        foreach (libxml_get_errors() as $error) {
            $issues[] = new ValidationIssue(
                $prefix . trim($error->message),
                $error->line > 0 ? $error->line : null,
                $error->column > 0 ? $error->column : null,
            );
        }

        return $issues;
    }
}
