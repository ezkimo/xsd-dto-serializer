<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedAttribute;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedRoot;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedType;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;
use PhpParser\Modifiers;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\TraitUse;

final class ValueableClassEmitter
{
    public function __construct(
        private readonly GenerationConfig $config,
        private readonly GenerationContext $context,
        private readonly SchemaSet $set,
        private readonly DiagnosticBag $diagnostics,
        private readonly CodeRenderer $renderer,
    ) {
    }

    public function emitEnum(SimpleTypeDefinition|ComplexTypeDefinition $type): ?GeneratedFile
    {
        $fqcn = $this->context->enumClassFor($type);

        if ($fqcn === null) {
            return null;
        }

        $shortName = $this->shortName($fqcn);
        $namespace = $this->namespace($fqcn);
        $imports = new Imports($namespace, [$shortName]);
        $attributes = new AttributeFactory($this->context, $this->diagnostics, $imports);

        $cases = [];
        $used = [];
        $index = 1;

        foreach ($type->enumerationFacets() as $facet) {
            $name = $this->context->names()->enumCaseName($facet->value, $facet->documentation, $index);
            $base = $name;
            $suffix = 2;

            while (isset($used[$name])) {
                $name = $base . '_' . $suffix;
                $suffix++;
            }

            $used[$name] = true;
            $case = new EnumCase($name, $attributes->nodes()->string($facet->value));
            $doc = $attributes->nodes()->docComment($facet->documentation);

            if ($doc !== null) {
                $case->setDocComment($doc);
            }

            $cases[] = $case;
            $index++;
        }

        $enum = new Enum_($shortName, [
            'scalarType' => new Identifier('string'),
            'stmts' => $cases,
        ]);

        $doc = $attributes->nodes()->docComment($type->documentation);

        if ($doc !== null) {
            $enum->setDocComment($doc);
        }

        return $this->renderer->render($fqcn, $enum, $imports, 'enum');
    }

    public function emitSimpleType(SimpleTypeDefinition $type): GeneratedFile
    {
        $fqcn = (string) $this->context->classFor($type);
        $shortName = $this->shortName($fqcn);
        $namespace = $this->namespace($fqcn);
        $imports = new Imports($namespace, [$shortName]);
        $attributes = new AttributeFactory($this->context, $this->diagnostics, $imports);

        $base = $this->resolveBaseLexical($type->restrictionBase ?? $type->listItemType);

        $attrGroups = [
            $attributes->simpleType($type->name->localName),
        ];

        if ($type->isList && $type->listItemType !== null) {
            $attrGroups[] = $attributes->listType($this->typeReference($attributes, $type->listItemType));
        } elseif ($type->isUnion && $type->unionMemberTypes !== []) {
            $attrGroups[] = $attributes->unionType(array_map(
                fn (QName $member): Expr => $this->typeReference($attributes, $member),
                $type->unionMemberTypes,
            ));
        } else {
            $attrGroups[] = $attributes->restriction($base);
        }

        $enumFqcn = $this->context->enumClassFor($type);

        if ($enumFqcn !== null) {
            $attrGroups[] = $attributes->enumeration($enumFqcn, $type->name->localName, $base);
        }

        foreach ($type->facets as $facet) {
            if ($facet->kind === 'enumeration') {
                continue;
            }

            foreach ($attributes->facets($facet) as $attribute) {
                $attrGroups[] = $attribute;
            }
        }

        $class = new Class_($shortName, [
            'flags' => $type->abstract ? Modifiers::ABSTRACT : Modifiers::FINAL,
            'implements' => [$imports->name('MMNewmedia\\Model\\ValueableInterface')],
            'stmts' => [new TraitUse([$imports->name('MMNewmedia\\Model\\ValueableTrait')])],
            'attrGroups' => $attrGroups,
        ]);

        $doc = $attributes->nodes()->docComment($type->documentation);

        if ($doc !== null) {
            $class->setDocComment($doc);
        }

        return $this->renderer->render($fqcn, $class, $imports, 'simple-type');
    }

    public function emitSimpleContent(ComposedType $composed): GeneratedFile
    {
        $type = $composed->definition;

        if (!$type instanceof ComplexTypeDefinition) {
            throw new \LogicException(sprintf('Simple content requested for non-complex type "%s".', $type->key()));
        }

        $fqcn = (string) $this->context->classFor($type);
        $shortName = $this->shortName($fqcn);
        $namespace = $this->namespace($fqcn);
        $imports = new Imports($namespace, [$shortName]);
        $attributes = new AttributeFactory($this->context, $this->diagnostics, $imports);

        $base = $this->resolveBaseLexical($type->extensionBase ?? $type->restrictionBase);

        $attrGroups = [$attributes->simpleContent()];

        if ($type->extensionBase !== null) {
            $attrGroups[] = $attributes->extension($base);
        } else {
            $attrGroups[] = $attributes->restriction($base);
        }

        $enumFqcn = $this->context->enumClassFor($type);

        if ($enumFqcn !== null) {
            $attrGroups[] = $attributes->enumeration($enumFqcn, $type->name->localName, $base);
        }

        foreach ($type->facets as $facet) {
            if ($facet->kind === 'enumeration') {
                continue;
            }

            foreach ($attributes->facets($facet) as $attribute) {
                $attrGroups[] = $attribute;
            }
        }

        $stmts = [new TraitUse([$imports->name('MMNewmedia\\Model\\ValueableTrait')])];
        $params = $this->attributeParameters($attributes, $composed->constructorAttributes());

        if ($params !== []) {
            $stmts[] = new Stmt\ClassMethod('__construct', [
                'flags' => Modifiers::PUBLIC,
                'params' => $params,
            ]);
        }

        $class = new Class_($shortName, [
            'flags' => $type->abstract ? Modifiers::ABSTRACT : Modifiers::FINAL,
            'implements' => [$imports->name('MMNewmedia\\Model\\ValueableInterface')],
            'stmts' => $stmts,
            'attrGroups' => $attrGroups,
        ]);

        $doc = $attributes->nodes()->docComment(ExcludedDocumentation::append(
            $type->documentation,
            $composed->omittedMembers,
            $composed->fallbackMembers,
        ));

        if ($doc !== null) {
            $class->setDocComment($doc);
        }

        return $this->renderer->render($fqcn, $class, $imports, 'simple-content-type');
    }

    public function emitValueableRoot(ComposedRoot $root): GeneratedFile
    {
        $fqcn = $root->classFqcn;
        $shortName = $this->shortName($fqcn);
        $namespace = $this->namespace($fqcn);
        $imports = new Imports($namespace, [$shortName]);
        $attributes = new AttributeFactory($this->context, $this->diagnostics, $imports);

        $class = new Class_($shortName, [
            'flags' => Modifiers::FINAL,
            'implements' => [$imports->name('MMNewmedia\\Model\\ValueableInterface')],
            'stmts' => [new TraitUse([$imports->name('MMNewmedia\\Model\\ValueableTrait')])],
            'attrGroups' => [
                $attributes->rootElement($root->namespaceUri, $root->element->name->localName),
                $attributes->schema($root->namespaceUri),
            ],
        ]);

        $params = $this->attributeParameters($attributes, $root->ownAttributes);

        if ($params !== []) {
            $class->stmts[] = new Stmt\ClassMethod('__construct', [
                'flags' => Modifiers::PUBLIC,
                'params' => $params,
            ]);
        }

        $doc = $attributes->nodes()->docComment(ExcludedDocumentation::append(
            $root->element->documentation,
            $root->omittedMembers,
            $root->fallbackMembers,
        ));

        if ($doc !== null) {
            $class->setDocComment($doc);
        }

        return $this->renderer->render($fqcn, $class, $imports, 'root-element');
    }

    /**
     * @param list<ComposedAttribute> $composedAttributes
     * @return list<Param>
     */
    private function attributeParameters(AttributeFactory $attributes, array $composedAttributes): array
    {
        $members = [];

        foreach ($composedAttributes as $index => $attribute) {
            $default = $attributes->attributeDefault($attribute);

            $members[] = [
                'attribute' => $attribute,
                'index' => $index,
                'hasDefault' => $default !== null || !$attribute->required,
            ];
        }

        usort($members, static function (array $a, array $b): int {
            return ($a['hasDefault'] <=> $b['hasDefault']) ?: ($a['index'] <=> $b['index']);
        });

        $params = [];

        foreach ($members as $member) {
            /** @var ComposedAttribute $attribute */
            $attribute = $member['attribute'];
            $valueDefault = $attributes->attributeDefault($attribute);
            $nullable = $valueDefault === null && !$attribute->required;
            $default = $valueDefault ?? ($nullable ? $attributes->nodes()->null() : null);

            $params[] = new Param(
                new Expr\Variable($attribute->name),
                $default,
                $attributes->nodes()->typeNode($attribute->phpType, $nullable),
                false,
                false,
                [],
                Modifiers::PUBLIC,
                [$attributes->attribute($attribute)],
            );
        }

        return $params;
    }

    private function typeReference(AttributeFactory $attributes, QName $type): Expr
    {
        if ($type->isBuiltin()) {
            return $attributes->nodes()->string('xsd:' . $type->localName);
        }

        $class = $this->context->classFor($type);

        if ($class !== null) {
            return $attributes->nodes()->classConstant($class);
        }

        return $attributes->nodes()->string($this->resolveBaseLexical($this->set->type($type) ?? $type));
    }

    private function resolveBaseLexical(QName|TypeDefinition|null $base): string
    {
        $visited = [];

        return $this->resolveBaseLexicalInternal($base, $visited);
    }

    /**
     * @param array<string, true> $visited
     */
    private function resolveBaseLexicalInternal(QName|TypeDefinition|null $base, array $visited): string
    {
        if ($base === null) {
            return 'xsd:string';
        }

        if ($base instanceof QName) {
            if ($base->isBuiltin()) {
                return 'xsd:' . $base->localName;
            }

            $type = $this->set->type($base);

            return $type === null ? 'xsd:string' : $this->resolveBaseLexicalInternal($type, $visited);
        }

        if (isset($visited[$base->key()])) {
            return 'xsd:string';
        }

        $visited[$base->key()] = true;

        if ($base instanceof SimpleTypeDefinition) {
            return $this->resolveBaseLexicalInternal($base->restrictionBase ?? $base->listItemType, $visited);
        }

        if ($base instanceof ComplexTypeDefinition) {
            return $this->resolveBaseLexicalInternal($base->extensionBase ?? $base->restrictionBase, $visited);
        }

        return 'xsd:string';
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
