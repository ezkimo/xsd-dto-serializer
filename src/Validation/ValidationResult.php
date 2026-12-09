<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

final readonly class ValidationResult
{
    /**
     * @param list<ValidationIssue> $issues
     */
    public function __construct(
        public bool $valid,
        public array $issues = [],
        public ?string $xml = null,
    ) {
    }

    public static function valid(?string $xml = null): self
    {
        return new self(true, [], $xml);
    }

    /**
     * @param list<ValidationIssue> $issues
     */
    public static function invalid(array $issues, ?string $xml = null): self
    {
        return new self(false, $issues, $xml);
    }

    /**
     * @return list<string>
     */
    public function messages(): array
    {
        return array_map(
            static fn (ValidationIssue $issue): string => $issue->message,
            $this->issues,
        );
    }

    /**
     * @return array{valid: bool, issues: list<array<string, int|string>>}
     */
    public function toArray(): array
    {
        return [
            'valid' => $this->valid,
            'issues' => array_map(
                static fn (ValidationIssue $issue): array => $issue->toArray(),
                $this->issues,
            ),
        ];
    }
}
