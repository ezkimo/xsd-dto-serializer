<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

/**
 * Autoloads just-generated classes from the output directory.
 *
 * Generated file paths mirror the class FQCN with the first namespace segment
 * removed (see CodeRenderer::relativePath()).
 */
final class GeneratedClassLoader
{
    private bool $registered = false;

    private readonly string $namespaceRoot;

    /**
     * @var list<string>
     */
    private readonly array $prefixes;

    /**
     * @param list<string> $namespaces
     */
    public function __construct(
        private readonly string $outputDir,
        string $modelNamespace,
        array $namespaces,
    ) {
        $rootParts = explode('\\', trim($modelNamespace, '\\'));
        $this->namespaceRoot = $rootParts[0];

        $prefixes = [];

        foreach ($namespaces as $namespace) {
            $namespace = trim($namespace, '\\');

            if ($namespace !== '') {
                $prefixes[] = $namespace . '\\';
            }
        }

        $this->prefixes = array_values(array_unique($prefixes));
    }

    public function register(): void
    {
        if ($this->registered) {
            return;
        }

        spl_autoload_register([$this, 'load']);
        $this->registered = true;
    }

    public function unregister(): void
    {
        if (!$this->registered) {
            return;
        }

        spl_autoload_unregister([$this, 'load']);
        $this->registered = false;
    }

    public function load(string $class): void
    {
        if (!$this->isGeneratedClass($class)) {
            return;
        }

        $file = $this->generatedFile($class);

        if ($file === null) {
            return;
        }

        /** @psalm-suppress UnresolvableInclude The path is derived from the generated output directory. */
        require $file;
    }

    /**
     * @psalm-taint-escape include
     */
    private function generatedFile(string $class): ?string
    {
        $parts = explode('\\', trim($class, '\\'));

        if ($parts[0] === $this->namespaceRoot) {
            array_shift($parts);
        }

        $file = rtrim($this->outputDir, '/\\') . '/' . implode('/', $parts) . '.php';

        return is_file($file) ? $file : null;
    }

    private function isGeneratedClass(string $class): bool
    {
        foreach ($this->prefixes as $prefix) {
            if (str_starts_with($class, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
