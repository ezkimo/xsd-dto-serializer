<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Enum_;

final class NamespacesEmitter
{
    public function __construct(
        private readonly GenerationContext $context,
        private readonly DiagnosticBag $diagnostics,
        private readonly CodeRenderer $renderer,
    ) {
    }

    public function emit(): GeneratedFile
    {
        $fqcn = $this->context->namespacesClass();
        $shortName = $this->shortName($fqcn);
        $namespace = $this->namespace($fqcn);
        $imports = new Imports($namespace, [$shortName]);

        $cases = [];

        foreach ($this->context->namespaces() as $uri => $case) {
            $cases[] = new EnumCase($case, new Scalar\String_($uri));
        }

        $enum = new Enum_($shortName, [
            'scalarType' => new Identifier('string'),
            'stmts' => $cases,
        ]);

        return $this->renderer->render($fqcn, $enum, $imports, 'namespace-enum');
    }

    private function shortName(string $fqcn): string
    {
        $position = strrpos($fqcn, '\\');

        return $position === false ? $fqcn : substr($fqcn, $position + 1);
    }

    private function namespace(string $fqcn): string
    {
        $position = strrpos($fqcn, '\\');

        return $position === false ? '' : substr($fqcn, 0, $position);
    }
}
