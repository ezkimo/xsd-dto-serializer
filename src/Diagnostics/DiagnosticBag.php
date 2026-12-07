<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Diagnostics;

final class DiagnosticBag
{
    /**
     * @var array<string, Diagnostic>
     */
    private array $items = [];

    public function add(
        Severity $severity,
        string $code,
        string $message,
        ?string $file = null,
        ?string $symbol = null,
    ): void {
        $key = implode('|', [
            $severity->value,
            $code,
            $file ?? '',
            $symbol ?? '',
            $message,
        ]);

        if (!isset($this->items[$key])) {
            $this->items[$key] = new Diagnostic($severity, $code, $message, $file, $symbol);
        }
    }

    public function error(string $code, string $message, ?string $file = null, ?string $symbol = null): void
    {
        $this->add(Severity::Error, $code, $message, $file, $symbol);
    }

    public function warning(string $code, string $message, ?string $file = null, ?string $symbol = null): void
    {
        $this->add(Severity::Warning, $code, $message, $file, $symbol);
    }

    public function info(string $code, string $message, ?string $file = null, ?string $symbol = null): void
    {
        $this->add(Severity::Info, $code, $message, $file, $symbol);
    }

    /**
     * @return list<Diagnostic>
     */
    public function all(): array
    {
        return array_values($this->items);
    }

    /**
     * @return array{error: int, warning: int, info: int}
     */
    public function counts(): array
    {
        $counts = [
            Severity::Error->value => 0,
            Severity::Warning->value => 0,
            Severity::Info->value => 0,
        ];

        foreach ($this->items as $item) {
            $counts[$item->severity->value]++;
        }

        return [
            'error' => $counts[Severity::Error->value],
            'warning' => $counts[Severity::Warning->value],
            'info' => $counts[Severity::Info->value],
        ];
    }

    public function hasErrors(): bool
    {
        return $this->counts()['error'] > 0;
    }

    public function hasWarnings(): bool
    {
        return $this->counts()['warning'] > 0;
    }
}
