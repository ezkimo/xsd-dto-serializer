<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

/**
 * Aggregated validation outcome for all generated root elements.
 */
final readonly class ValidationReport
{
    /**
     * @param list<RootValidationResult> $roots
     */
    public function __construct(public array $roots = [])
    {
    }

    /**
     * @return array{valid: int, invalid: int, skipped: int, error: int, checked: int}
     */
    public function counts(): array
    {
        $counts = [
            RootValidationResult::STATUS_VALID => 0,
            RootValidationResult::STATUS_INVALID => 0,
            RootValidationResult::STATUS_SKIPPED => 0,
            RootValidationResult::STATUS_ERROR => 0,
        ];

        foreach ($this->roots as $root) {
            $counts[$root->status]++;
        }

        return [
            'valid' => $counts[RootValidationResult::STATUS_VALID],
            'invalid' => $counts[RootValidationResult::STATUS_INVALID],
            'skipped' => $counts[RootValidationResult::STATUS_SKIPPED],
            'error' => $counts[RootValidationResult::STATUS_ERROR],
            'checked' => $counts[RootValidationResult::STATUS_VALID]
                + $counts[RootValidationResult::STATUS_INVALID]
                + $counts[RootValidationResult::STATUS_ERROR],
        ];
    }

    public function hasFailures(): bool
    {
        $counts = $this->counts();

        return $counts['invalid'] > 0 || $counts['error'] > 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $counts = $this->counts();

        return [
            'enabled' => true,
            'checked' => $counts['checked'],
            'valid' => $counts['valid'],
            'invalid' => $counts['invalid'],
            'skipped' => $counts['skipped'],
            'errors' => $counts['error'],
            'roots' => array_map(
                static fn (RootValidationResult $root): array => $root->toArray(),
                $this->roots,
            ),
        ];
    }
}
