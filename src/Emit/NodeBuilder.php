<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar;

final class NodeBuilder
{
    private const SCALAR_TYPES = [
        'array' => true,
        'bool' => true,
        'callable' => true,
        'false' => true,
        'float' => true,
        'int' => true,
        'iterable' => true,
        'mixed' => true,
        'never' => true,
        'null' => true,
        'object' => true,
        'string' => true,
        'true' => true,
        'void' => true,
    ];

    public function __construct(private readonly Imports $imports)
    {
    }

    public function classNameNode(string $fqcn): Name
    {
        return $this->imports->name($fqcn);
    }

    public function typeNode(?string $type, bool $nullable): Identifier|Name|NullableType|null
    {
        if ($type === null || $type === '') {
            return null;
        }

        $node = isset(self::SCALAR_TYPES[$type])
            ? new Identifier($type)
            : $this->classNameNode($type);

        if (!$nullable || $type === 'mixed' || $type === 'null') {
            return $node;
        }

        return new NullableType($node);
    }

    /**
     * @param array<string, Expr> $arguments
     */
    public function attribute(string $fqcn, array $arguments = []): AttributeGroup
    {
        $args = [];

        foreach ($arguments as $name => $value) {
            $args[] = new Arg($value, name: new Identifier($name));
        }

        return new AttributeGroup([
            new Attribute($this->attributeName($fqcn), $args),
        ]);
    }

    public function string(string $value): Scalar\String_
    {
        return new Scalar\String_($value);
    }

    public function int(int $value): Scalar\Int_
    {
        return new Scalar\Int_($value);
    }

    public function bool(bool $value): Expr
    {
        return new Expr\ConstFetch(new Name($value ? 'true' : 'false'));
    }

    public function null(): Expr
    {
        return new Expr\ConstFetch(new Name('null'));
    }

    public function constant(string $name): Expr
    {
        return new Expr\ConstFetch(new Name($name));
    }

    public function classConstant(string $fqcn, string $constant = 'class'): Expr
    {
        return new Expr\ClassConstFetch($this->classNameNode($fqcn), $constant);
    }

    /**
     * @param list<Expr> $items
     */
    public function array(array $items): Expr
    {
        return new Expr\Array_(array_map(
            static fn (Expr $item): ArrayItem => new ArrayItem($item),
            $items,
        ));
    }

    public function enumCase(string $enumFqcn, string $case): Expr
    {
        return $this->classConstant($enumFqcn, $case);
    }

    public function newObject(string $fqcn): Expr
    {
        return new Expr\New_($this->classNameNode($fqcn));
    }

    public function docComment(?string $text): ?\PhpParser\Comment\Doc
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $text = str_replace('*/', '* /', trim($text));
        $lines = preg_split('/\R/u', $text) ?: [$text];

        $formatted = "/**\n";
        foreach ($lines as $line) {
            $formatted .= ' * ' . rtrim($line) . "\n";
        }
        $formatted .= ' */';

        return new \PhpParser\Comment\Doc($formatted);
    }

    private function attributeName(string $fqcn): Name
    {
        $fqcn = ltrim($fqcn, '\\');
        $prefix = 'MMNewmedia\\Xsd\\';

        if (str_starts_with($fqcn, $prefix)) {
            $root = $this->imports->add('MMNewmedia\\Xsd');

            return new Name($root . '\\' . substr($fqcn, strlen($prefix)));
        }

        return $this->imports->name($fqcn);
    }
}
