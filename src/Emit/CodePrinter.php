<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\PrettyPrinter\Standard;

/**
 * Pretty printer with the reference model's enum spelling (`enum Foo: string`)
 * and readable multi-line arrays for large manifests.
 *
 * @psalm-suppress PropertyNotSetInConstructor Initialised by the parent pretty printer before use.
 */
final class CodePrinter extends Standard
{
    private const MULTILINE_ARRAY_THRESHOLD = 8;

    #[\Override]
    protected function pStmt_Enum(Enum_ $node): string
    {
        if ($node->name === null) {
            throw new \LogicException('Enum declarations must have a name.');
        }

        return $this->pAttrGroups($node->attrGroups)
            . 'enum ' . $node->name->toString()
            . ($node->scalarType ? ': ' . $this->p($node->scalarType) : '')
            . (!empty($node->implements) ? ' implements ' . $this->pCommaSeparated($node->implements) : '')
            . $this->nl . '{' . $this->pStmts($node->stmts) . $this->nl . '}';
    }

    #[\Override]
    protected function pExpr_Array(Expr\Array_ $node): string
    {
        if ($node->getAttribute('kind', Expr\Array_::KIND_SHORT) === Expr\Array_::KIND_LONG) {
            return 'array(' . $this->pMaybeMultiline($node->items, true) . ')';
        }

        if (count($node->items) > self::MULTILINE_ARRAY_THRESHOLD && !$this->hasNodeWithComments($node->items)) {
            return '[' . $this->pCommaSeparatedMultiline($node->items, true) . $this->nl . ']';
        }

        return '[' . $this->pMaybeMultiline($node->items, true) . ']';
    }
}
