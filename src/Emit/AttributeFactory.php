<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedAttribute;
use MMNewmedia\XsdDtoSerializer\Generation\ComposedProperty;
use MMNewmedia\XsdDtoSerializer\Generation\GenerationContext;
use MMNewmedia\XsdDtoSerializer\SchemaModel\Facet;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;

final class AttributeFactory
{
    private readonly NodeBuilder $nodes;

    public function __construct(
        private readonly GenerationContext $context,
        private readonly DiagnosticBag $diagnostics,
        private readonly Imports $imports,
    ) {
        $this->nodes = new NodeBuilder($imports);
    }

    public function nodes(): NodeBuilder
    {
        return $this->nodes;
    }

    public function imports(): Imports
    {
        return $this->imports;
    }

    public function schema(string $namespaceUri): AttributeGroup
    {
        $case = $this->context->namespaceCase($namespaceUri);
        $namespaces = $this->context->namespacesClass();

        return $this->nodes->attribute('MMNewmedia\\Xsd\\Schema', [
            'targetNamespace' => $this->nodes->classConstant($namespaces, $case),
            'xmlns' => $this->nodes->classConstant($namespaces, $case),
        ]);
    }

    public function complexType(string $name, bool $abstract): AttributeGroup
    {
        $arguments = ['name' => $this->nodes->string($name)];

        if ($abstract) {
            $arguments['abstract'] = $this->nodes->bool(true);
        }

        return $this->nodes->attribute('MMNewmedia\\Xsd\\ComplexType', $arguments);
    }

    public function extension(string $baseFqcn): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\Extension', [
            'base' => $this->baseValue($baseFqcn),
        ]);
    }

    private function baseValue(string $base): Expr
    {
        if (str_starts_with($base, 'xsd:')) {
            return $this->nodes->string($base);
        }

        return $this->nodes->classConstant($base);
    }

    public function simpleContent(): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\SimpleContent');
    }

    public function simpleType(string $name): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\SimpleType', [
            'name' => $this->nodes->string($name),
        ]);
    }

    public function restriction(string $base): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\Restriction', [
            'base' => $this->nodes->string($base),
        ]);
    }

    public function enumeration(string $enumFqcn, ?string $name = null, string $base = 'xsd:string'): AttributeGroup
    {
        $arguments = [
            'enum' => $this->nodes->classConstant($enumFqcn),
            'base' => $this->nodes->string($base),
        ];

        if ($name !== null) {
            $arguments['name'] = $this->nodes->string($name);
        }

        return $this->nodes->attribute('MMNewmedia\\Xsd\\Enumeration', $arguments);
    }

    public function element(ComposedProperty $property): AttributeGroup
    {
        $case = $this->context->namespaceCase($property->namespaceUri);
        $namespaces = $this->context->namespacesClass();
        $type = $property->builtinType !== null
            ? $this->nodes->string($property->builtinType)
            : $this->nodes->classConstant((string) $property->phpType);

        $arguments = [
            'namespace' => $this->nodes->classConstant($namespaces, $case),
            'name' => $this->nodes->string($property->element->name),
            'type' => $type,
        ];

        if ($property->collection) {
            $arguments['maxOccurs'] = $this->nodes->constant('PHP_INT_MAX');
        } elseif ($property->element->maxOccurs !== null && $property->element->maxOccurs !== 1) {
            $arguments['maxOccurs'] = $this->nodes->int($property->element->maxOccurs);
        }

        if ($property->element->minOccurs !== 1) {
            $arguments['minOccurs'] = $this->nodes->int($property->element->minOccurs);
        }

        return $this->nodes->attribute('MMNewmedia\\Xsd\\Element', $arguments);
    }

    public function xsiType(QName $type): AttributeGroup
    {
        $case = $this->context->namespaceCase($type->namespace);

        return $this->nodes->attribute('MMNewmedia\\Xsd\\XsiType', [
            'name' => $this->nodes->string($type->localName),
            'namespace' => $this->nodes->classConstant($this->context->namespacesClass(), $case),
        ]);
    }

    public function sequence(int $position): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\Sequence', [
            'position' => $this->nodes->int($position),
        ]);
    }

    public function choice(string $group, int $minOccurs, ?int $maxOccurs): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\Choice', [
            'group' => $this->nodes->string($group),
            'minOccurs' => $this->nodes->int($minOccurs),
            'maxOccurs' => $this->nodes->int($maxOccurs ?? PHP_INT_MAX),
        ]);
    }

    public function all(int $minOccurs, ?int $maxOccurs): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\All', [
            'minOccurs' => $this->nodes->int($minOccurs),
            'maxOccurs' => $this->nodes->int($maxOccurs ?? 1),
        ]);
    }

    public function mixedContent(): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\MixedContent');
    }

    public function listType(Expr $itemType): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\ListType', [
            'itemType' => $itemType,
        ]);
    }

    /**
     * @param list<Expr> $memberTypes
     */
    public function unionType(array $memberTypes): AttributeGroup
    {
        return $this->nodes->attribute('MMNewmedia\\Xsd\\UnionType', [
            'memberTypes' => $this->nodes->array($memberTypes),
        ]);
    }

    public function attribute(ComposedAttribute $attribute): AttributeGroup
    {
        $definition = $attribute->definition;
        $arguments = [
            'name' => $this->nodes->string($definition->name),
            'type' => $this->nodes->string($attribute->serializerType),
            'use' => $this->nodes->classConstant(
                'MMNewmedia\\Xsd\\AttributeUseType',
                $attribute->required ? 'REQUIRED' : 'OPTIONAL',
            ),
        ];

        if ($definition->fixed !== null) {
            $arguments['fixed'] = $this->nodes->string($definition->fixed);
        } elseif ($definition->default !== null) {
            $arguments['default'] = $this->nodes->string($definition->default);
        }

        return $this->nodes->attribute('MMNewmedia\\Xsd\\Attribute', $arguments);
    }

    public function attributeDefault(ComposedAttribute $attribute): ?Expr
    {
        $value = $attribute->definition->fixed ?? $attribute->definition->default;

        if ($value === null) {
            return null;
        }

        return match ($attribute->phpType) {
            'bool' => $this->nodes->bool(in_array(strtolower($value), ['1', 'true'], true)),
            'int' => $this->nodes->int((int) $value),
            'float' => new Scalar\Float_((float) $value),
            'string' => $this->nodes->string($value),
            default => null,
        };
    }

    public function rootElement(string $namespaceUri, string $localName): AttributeGroup
    {
        $case = $this->context->namespaceCase($namespaceUri);

        return $this->nodes->attribute('MMNewmedia\\Xsd\\RootElement', [
            'namespace' => $this->nodes->classConstant($this->context->namespacesClass(), $case),
            'name' => $this->nodes->string($localName),
        ]);
    }

    /**
     * @return list<AttributeGroup>
     */
    public function facets(Facet $facet): array
    {
        $value = $facet->value;

        return match ($facet->kind) {
            'pattern' => [
                $this->nodes->attribute('MMNewmedia\\Xsd\\Pattern', [
                    'value' => $this->nodes->string($value),
                ]),
            ],
            'minLength' => [$this->nodes->attribute('MMNewmedia\\Xsd\\MinLength', ['value' => $this->nodes->int((int) $value)])],
            'maxLength' => [$this->nodes->attribute('MMNewmedia\\Xsd\\MaxLength', ['value' => $this->nodes->int((int) $value)])],
            'fractionDigits' => [$this->nodes->attribute('MMNewmedia\\Xsd\\FractionDigits', ['value' => $this->nodes->int((int) $value)])],
            'totalDigits' => [$this->nodes->attribute('MMNewmedia\\Xsd\\TotalDigits', ['value' => $this->nodes->int((int) $value)])],
            'minInclusive' => [$this->nodes->attribute('MMNewmedia\\Xsd\\MinInclusive', ['value' => $this->numeric($value)])],
            'maxInclusive' => [$this->nodes->attribute('MMNewmedia\\Xsd\\MaxInclusive', ['value' => $this->numeric($value)])],
            'minExclusive' => [$this->nodes->attribute('MMNewmedia\\Xsd\\MinExclusive', ['value' => $this->numeric($value)])],
            'maxExclusive' => [$this->nodes->attribute('MMNewmedia\\Xsd\\MaxExclusive', ['value' => $this->numeric($value)])],
            'whiteSpace' => [
                $this->nodes->attribute('MMNewmedia\\Xsd\\Whitespace', [
                    'value' => $this->nodes->enumCase(
                        'MMNewmedia\\Xsd\\WhitespaceType',
                        strtoupper($value),
                    ),
                ]),
            ],
            'length' => $this->unsupportedFacet('length'),
            default => [],
        };
    }

    private function numeric(string $value): Expr
    {
        if (preg_match('/^-?\d+$/', $value) === 1) {
            return $this->nodes->int((int) $value);
        }

        if (is_numeric($value)) {
            return new Scalar\Float_((float) $value);
        }

        return $this->nodes->string($value);
    }

    /**
     * @return list<AttributeGroup>
     */
    private function unsupportedFacet(string $kind): array
    {
        $this->diagnostics->warning(
            'facet-without-attribute',
            sprintf('Facet xsd:%s has no matching serializer attribute and is omitted.', $kind),
        );

        return [];
    }
}
