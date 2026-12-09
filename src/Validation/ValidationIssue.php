<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

final readonly class ValidationIssue
{
    public function __construct(
        public string $message,
        public ?int $line = null,
        public ?int $column = null,
    ) {
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        $data = ['message' => $this->message];

        if ($this->line !== null) {
            $data['line'] = $this->line;
        }

        if ($this->column !== null) {
            $data['column'] = $this->column;
        }

        return $data;
    }
}
