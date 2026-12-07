<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use PhpParser\Node;

final class Imports
{
    /**
     * @var array<string, string>
     */
    private array $fqcnToAlias = [];

    /**
     * @var array<string, string>
     */
    private array $aliasToFqcn = [];

    /**
     * @var array<string, true>
     */
    private array $sameNamespace = [];

    /**
     * @param list<string> $reservedAliases
     */
    public function __construct(
        private readonly string $namespace,
        array $reservedAliases = [],
    ) {
        foreach ($reservedAliases as $alias) {
            $this->aliasToFqcn[$alias] = '';
        }
    }

    public function add(string $fqcn, ?string $suggestedAlias = null): string
    {
        $fqcn = ltrim($fqcn, '\\');

        if (isset($this->fqcnToAlias[$fqcn])) {
            return $this->fqcnToAlias[$fqcn];
        }

        $short = $this->shortName($fqcn);

        if ($this->isSameNamespace($fqcn)) {
            $this->fqcnToAlias[$fqcn] = $short;
            $this->aliasToFqcn[$short] = $fqcn;
            $this->sameNamespace[$fqcn] = true;

            return $short;
        }

        $alias = $suggestedAlias ?? $short;
        $base = $alias;
        $suffix = 2;

        while (isset($this->aliasToFqcn[$alias]) && $this->aliasToFqcn[$alias] !== $fqcn) {
            $alias = $base . $suffix;
            $suffix++;
        }

        $this->fqcnToAlias[$fqcn] = $alias;
        $this->aliasToFqcn[$alias] = $fqcn;

        return $alias;
    }

    public function name(string $fqcn): Node\Name
    {
        return new Node\Name($this->add($fqcn));
    }

    /**
     * @return list<string>
     */
    public function useStatements(): array
    {
        $imports = [];

        foreach ($this->fqcnToAlias as $fqcn => $alias) {
            if (isset($this->sameNamespace[$fqcn])) {
                continue;
            }

            $short = $this->shortName($fqcn);
            $imports[$fqcn] = $alias === $short
                ? sprintf('use %s;', $fqcn)
                : sprintf('use %s as %s;', $fqcn, $alias);
        }

        ksort($imports, SORT_STRING);

        return array_values($imports);
    }

    private function shortName(string $fqcn): string
    {
        $position = strrpos($fqcn, '\\');

        return $position === false ? $fqcn : substr($fqcn, $position + 1);
    }

    private function isSameNamespace(string $fqcn): bool
    {
        if ($this->namespace === '') {
            return false;
        }

        $prefix = $this->namespace . '\\';

        if (!str_starts_with($fqcn, $prefix)) {
            return false;
        }

        return !str_contains(substr($fqcn, strlen($prefix)), '\\');
    }
}
