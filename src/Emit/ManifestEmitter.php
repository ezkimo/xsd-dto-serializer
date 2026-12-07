<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedRoot;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use PhpParser\Modifiers;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;

final class ManifestEmitter
{
    /**
     * @param list<ComposedRoot> $roots
     */
    public function __construct(
        private readonly GenerationContext $context,
        private readonly DiagnosticBag $diagnostics,
        private readonly CodeRenderer $renderer,
        private readonly array $roots,
    ) {
    }

    public function emit(): GeneratedFile
    {
        $fqcn = $this->context->manifestClass();
        $shortName = $this->shortName($fqcn);
        $namespace = $this->namespace($fqcn);
        $imports = new Imports($namespace, [$shortName]);

        $simpleItems = [];
        $byNamespace = [];
        $nameCounts = [];

        foreach ($this->roots as $root) {
            $localName = $root->element->name->localName;
            $nameCounts[$localName] = ($nameCounts[$localName] ?? 0) + 1;
        }

        $seenLocal = [];

        foreach ($this->roots as $root) {
            $classFqcn = $root->classFqcn;
            $localName = $root->element->name->localName;

            // Keep the local name for the first occurrence so existing JSON
            // lookups keep working. Duplicate local names also get a
            // namespace-qualified key so every root remains addressable.
            if (!isset($seenLocal[$localName])) {
                $seenLocal[$localName] = true;
                $simpleItems[] = new ArrayItem(
                    new Expr\ClassConstFetch($imports->name($classFqcn), 'class'),
                    new Scalar\String_($localName),
                );
            }

            if (($nameCounts[$localName] ?? 0) > 1) {
                $simpleItems[] = new ArrayItem(
                    new Expr\ClassConstFetch($imports->name($classFqcn), 'class'),
                    new Scalar\String_($this->context->namespaceCase($root->namespaceUri) . ':' . $localName),
                );
            }

            $byNamespace[$root->namespaceUri][] = new ArrayItem(
                new Expr\ClassConstFetch($imports->name($classFqcn), 'class'),
                new Scalar\String_($localName),
            );
        }

        $rootClasses = new ClassMethod('rootClasses', [
            'flags' => Modifiers::PUBLIC | Modifiers::STATIC,
            'returnType' => new \PhpParser\Node\Identifier('array'),
            'stmts' => [
                new Stmt\Return_(new Expr\Array_($simpleItems)),
            ],
        ]);

        $namespaceItems = [];

        foreach ($byNamespace as $uri => $items) {
            $namespaceItems[] = new ArrayItem(new Expr\Array_($items), new Scalar\String_($uri));
        }

        $rootClassesByNamespace = new ClassMethod('rootClassesByNamespace', [
            'flags' => Modifiers::PUBLIC | Modifiers::STATIC,
            'returnType' => new \PhpParser\Node\Identifier('array'),
            'stmts' => [
                new Stmt\Return_(new Expr\Array_($namespaceItems)),
            ],
        ]);

        $class = new Class_($shortName, [
            'flags' => Modifiers::FINAL,
            'stmts' => [$rootClasses, $rootClassesByNamespace],
        ]);

        $returnDoc = new \PhpParser\Comment\Doc("/**\n * @return array<string, class-string>\n */");
        $rootClasses->setDocComment($returnDoc);
        $byNamespaceDoc = new \PhpParser\Comment\Doc("/**\n * @return array<string, array<string, class-string>>\n */");
        $rootClassesByNamespace->setDocComment($byNamespaceDoc);

        return $this->renderer->render($fqcn, $class, $imports, 'manifest');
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
