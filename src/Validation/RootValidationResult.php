<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

/**
 * Outcome of validating the serialized XML of one generated root element.
 */
final readonly class RootValidationResult
{
    public const STATUS_VALID = 'valid';
    public const STATUS_INVALID = 'invalid';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_ERROR = 'error';

    /**
     * @param list<ValidationIssue> $issues
     */
    public function __construct(
        public string $namespace,
        public string $name,
        public string $class,
        public string $status,
        public array $issues = [],
        public ?string $message = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'namespace' => $this->namespace,
            'name' => $this->name,
            'class' => $this->class,
            'status' => $this->status,
        ];

        if ($this->message !== null) {
            $data['message'] = $this->message;
        }

        if ($this->issues !== []) {
            $data['issues'] = array_map(
                static fn (ValidationIssue $issue): array => $issue->toArray(),
                $this->issues,
            );
        }

        return $data;
    }
}
