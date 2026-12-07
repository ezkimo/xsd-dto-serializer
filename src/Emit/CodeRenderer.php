<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use PhpParser\Node\Stmt\ClassLike;

final class CodeRenderer
{
    private readonly CodePrinter $printer;

    private readonly string $namespaceRoot;

    public function __construct(string $modelNamespace)
    {
        $this->printer = new CodePrinter();
        $parts = explode('\\', trim($modelNamespace, '\\'));
        $this->namespaceRoot = $parts[0];
    }

    public function render(string $fqcn, ClassLike $class, Imports $imports, string $kind): GeneratedFile
    {
        $fqcn = trim($fqcn, '\\');
        $position = strrpos($fqcn, '\\');
        $namespace = $position === false ? '' : substr($fqcn, 0, $position);

        $code = "<?php\n\ndeclare(strict_types=1);\n\n";

        if ($namespace !== '') {
            $code .= 'namespace ' . $namespace . ";\n\n";
        }

        $uses = $imports->useStatements();

        if ($uses !== []) {
            $code .= implode("\n", $uses) . "\n\n";
        }

        $code .= $this->printer->prettyPrint([$class]) . "\n";

        return new GeneratedFile($this->relativePath($fqcn), $code, $kind);
    }

    public function relativePath(string $fqcn): string
    {
        $fqcn = trim($fqcn, '\\');
        $parts = explode('\\', $fqcn);

        if ($this->namespaceRoot !== '' && $parts[0] === $this->namespaceRoot) {
            array_shift($parts);
        }

        return implode('/', $parts) . '.php';
    }
}
