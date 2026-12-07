<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Diagnostics;

final readonly class Diagnostic
{
    public function __construct(
        public Severity $severity,
        public string $code,
        public string $message,
        public ?string $file = null,
        public ?string $symbol = null,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $data = [
            'severity' => $this->severity->value,
            'code' => $this->code,
            'message' => $this->message,
        ];

        if ($this->file !== null) {
            $data['file'] = $this->file;
        }

        if ($this->symbol !== null) {
            $data['symbol'] = $this->symbol;
        }

        return $data;
    }
}
