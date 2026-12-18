<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedAttribute;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedProperty;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedRoot;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedType;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use PhpParser\Modifiers;
use PhpParser\Node\Arg;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;

final class ComplexClassEmitter
{
    public function __construct(
        private readonly GenerationConfig $config,
        private readonly GenerationContext $context,
        private readonly DiagnosticBag $diagnostics,
        private readonly CodeRenderer $renderer,
    ) {
    }

    public function emitType(ComposedType $composed): GeneratedFile
    {
        $fqcn = $this->context->classFor($composed->definition);

        if ($fqcn === null) {
            throw new \LogicException(sprintf('No class assigned for type "%s".', $composed->definition->key()));
        }

        $shortName = $this->shortName($fqcn);
        $namespace = $this->namespace($fqcn);
        $imports = new Imports($namespace, [$shortName]);
        $attributes = new AttributeFactory($this->context, $this->diagnostics, $imports);

        $attrGroups = [
            $attributes->complexType(
                $composed->definition->name->localName,
                $composed->abstract || $composed->definition->abstract,
            ),
        ];

        if ($composed->parentFqcn !== null) {
            $attrGroups[] = $attributes->extension($composed->parentFqcn);
        }

        if ($composed->xsiType !== null) {
            $attrGroups[] = $attributes->xsiType($composed->xsiType);
        }

        if ($composed->definition instanceof ComplexTypeDefinition) {
            if ($composed->definition->all) {
                $attrGroups[] = $attributes->all(
                    $composed->definition->allMinOccurs,
                    $composed->definition->allMaxOccurs,
                );
            }

            if ($composed->definition->mixed) {
                $attrGroups[] = $attributes->mixedContent();
            }
        }

        $attrGroups[] = $attributes->schema($composed->definition->name->namespace);

        $ownNames = [];

        foreach ($composed->ownProperties as $property) {
            $ownNames[$property->name] = true;
        }

        foreach ($composed->ownAttributes as $attribute) {
            $ownNames[$attribute->name] = true;
        }

        $stmts = [];

        if ($composed->hasOwnMembers()) {
            $stmts[] = $this->constructor(
                $attributes,
                $composed->constructorProperties(),
                $composed->constructorAttributes(),
                $ownNames,
            );
        }

        $class = new Class_($shortName, [
            'flags' => $this->classFlags($composed->abstract, $composed->extended),
            'extends' => $composed->parentFqcn !== null ? $imports->name($composed->parentFqcn) : null,
            'stmts' => $stmts,
            'attrGroups' => $attrGroups,
        ]);

        $doc = $attributes->nodes()->docComment(ExcludedDocumentation::append(
            $composed->definition->documentation,
            $composed->omittedMembers,
            $composed->fallbackMembers,
        ));

        if ($doc !== null) {
            $class->setDocComment($doc);
        }

        return $this->renderer->render($fqcn, $class, $imports, 'complex-type');
    }

    public function emitRoot(ComposedRoot $root): GeneratedFile
    {
        $fqcn = $root->classFqcn;
        $shortName = $this->shortName($fqcn);
        $namespace = $this->namespace($fqcn);
        $imports = new Imports($namespace, [$shortName]);
        $attributes = new AttributeFactory($this->context, $this->diagnostics, $imports);

        $attrGroups = [
            $attributes->rootElement($root->namespaceUri, $root->element->name->localName),
            $attributes->schema($root->namespaceUri),
        ];

        $parentFqcn = null;

        if ($root->parent !== null) {
            $parentFqcn = $this->context->classFor($root->parent->definition);
        }

        $ownNames = [];

        foreach ($root->ownProperties as $property) {
            $ownNames[$property->name] = true;
        }

        foreach ($root->ownAttributes as $attribute) {
            $ownNames[$attribute->name] = true;
        }

        $stmts = [];

        if ($root->hasOwnMembers()) {
            $stmts[] = $this->constructor(
                $attributes,
                $root->constructorProperties(),
                $root->constructorAttributes(),
                $ownNames,
            );
        }

        $class = new Class_($shortName, [
            'flags' => $this->classFlags(false, false),
            'extends' => $parentFqcn !== null ? $imports->name($parentFqcn) : null,
            'stmts' => $stmts,
            'attrGroups' => $attrGroups,
        ]);

        $docText = $root->element->documentation ?? $root->anonymousType?->documentation;
        $doc = $attributes->nodes()->docComment(ExcludedDocumentation::append(
            $docText,
            $root->omittedMembers,
            $root->fallbackMembers,
        ));

        if ($doc !== null) {
            $class->setDocComment($doc);
        }

        return $this->renderer->render($fqcn, $class, $imports, 'root-element');
    }

    /**
     * @param list<ComposedProperty> $properties
     * @param list<ComposedAttribute> $composedAttributes
     * @param array<string, true> $ownNames
     */
    private function constructor(
        AttributeFactory $attributes,
        array $properties,
        array $composedAttributes,
        array $ownNames,
    ): Stmt\ClassMethod {
        $members = [];

        foreach ($properties as $index => $property) {
            $members[] = [
                'kind' => 'property',
                'property' => $property,
                'attribute' => null,
                'index' => $index,
                'hasDefault' => !$property->required,
            ];
        }

        $offset = count($properties);

        foreach ($composedAttributes as $index => $attribute) {
            $default = $attributes->attributeDefault($attribute);

            $members[] = [
                'kind' => 'attribute',
                'property' => null,
                'attribute' => $attribute,
                'index' => $offset + $index,
                'hasDefault' => $default !== null || !$attribute->required,
            ];
        }

        usort($members, static function (array $a, array $b): int {
            return ($a['hasDefault'] <=> $b['hasDefault']) ?: ($a['index'] <=> $b['index']);
        });

        $params = [];
        $inherited = [];

        foreach ($members as $member) {
            if ($member['kind'] === 'property') {
                /** @var ComposedProperty $property */
                $property = $member['property'];
                $isOwn = isset($ownNames[$property->name]);
                $type = $property->collection ? 'SplObjectStorage' : $property->phpType;
                $nullable = !$property->collection && !$property->required;

                if ($property->collection) {
                    $default = $property->required ? null : $attributes->nodes()->newObject('SplObjectStorage');
                } elseif ($property->required) {
                    $default = null;
                } else {
                    $default = $attributes->nodes()->null();
                }

                $propertyAttributes = [];

                if ($isOwn) {
                    $propertyAttributes[] = $attributes->element($property);
                    $propertyAttributes[] = $attributes->sequence($property->position);

                    if ($property->element->choiceGroup !== null) {
                        $propertyAttributes[] = $attributes->choice(
                            $property->element->choiceGroup,
                            $property->element->choiceMinOccurs,
                            $property->element->choiceMaxOccurs,
                        );
                    }
                }

                $params[] = new Param(
                    new Expr\Variable($property->name),
                    $default,
                    $attributes->nodes()->typeNode($type, $nullable),
                    false,
                    false,
                    [],
                    $isOwn ? Modifiers::PUBLIC : 0,
                    $propertyAttributes,
                );

                if (!$isOwn) {
                    $inherited[] = $property->name;
                }

                continue;
            }

            /** @var ComposedAttribute $attribute */
            $attribute = $member['attribute'];
            $isOwn = isset($ownNames[$attribute->name]);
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
                $isOwn ? Modifiers::PUBLIC : 0,
                $isOwn ? [$attributes->attribute($attribute)] : [],
            );

            if (!$isOwn) {
                $inherited[] = $attribute->name;
            }
        }

        $stmts = [];

        if ($inherited !== []) {
            $arguments = [];

            foreach ($inherited as $name) {
                $arguments[] = new Arg(
                    new Expr\Variable($name),
                    name: new Identifier($name),
                );
            }

            $stmts[] = new Stmt\Expression(new Expr\StaticCall(new Name('parent'), '__construct', $arguments));
        }

        return new Stmt\ClassMethod('__construct', [
            'flags' => Modifiers::PUBLIC,
            'params' => $params,
            'stmts' => $stmts,
        ]);
    }

    private function classFlags(bool $abstract, bool $extended): int
    {
        $flags = 0;

        if ($abstract) {
            $flags |= Modifiers::ABSTRACT;
        } elseif ($this->config->immutable && !$extended) {
            $flags |= Modifiers::FINAL;
        }

        if ($this->config->immutable) {
            $flags |= Modifiers::READONLY;
        }

        return $flags;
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
