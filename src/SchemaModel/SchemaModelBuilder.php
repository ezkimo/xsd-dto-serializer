<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\SchemaModel;

use DOMElement;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaDocument;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;
use MMNewmedia\XsdDtoSerializer\Schema\Xsd;

final class SchemaModelBuilder
{
    private const SUPPORTED_FACETS = [
        'enumeration',
        'pattern',
        'minLength',
        'maxLength',
        'length',
        'minInclusive',
        'maxInclusive',
        'minExclusive',
        'maxExclusive',
        'fractionDigits',
        'totalDigits',
        'whiteSpace',
    ];

    private ?SchemaSet $set = null;

    private int $choiceSequence = 0;

    public function __construct(private readonly DiagnosticBag $diagnostics)
    {
    }

    public function build(SchemaSet $set): void
    {
        $this->set = $set;

        foreach ($set->documents as $document) {
            $root = $document->dom->documentElement;

            if ($root === null) {
                continue;
            }

            foreach (Xsd::children($root, 'attributeGroup') as $node) {
                $name = Xsd::attr($node, 'name');

                if ($name === null) {
                    continue;
                }

                $set->attributeGroups[(new QName($document->targetNamespace, $name))->key()] = $node;
            }

            foreach (Xsd::children($root, 'simpleType') as $node) {
                $type = $this->buildSimpleType($node, $document);

                if ($type !== null && !$set->addType($type)) {
                    $this->diagnostics->error(
                        'duplicate-type',
                        sprintf('Duplicate type definition "%s".', $type->name),
                        $document->path,
                        (string) $type->name,
                    );
                }
            }

            foreach (Xsd::children($root, 'complexType') as $node) {
                $type = $this->buildComplexType($node, $document);

                if ($type !== null && !$set->addType($type)) {
                    $this->diagnostics->error(
                        'duplicate-type',
                        sprintf('Duplicate type definition "%s".', $type->name),
                        $document->path,
                        (string) $type->name,
                    );
                }
            }
        }

        foreach ($set->documents as $document) {
            $root = $document->dom->documentElement;

            if ($root === null) {
                continue;
            }

            foreach (Xsd::children($root, 'element') as $node) {
                $element = $this->buildGlobalElement($node, $document);

                if ($element !== null && !$set->addElement($element)) {
                    $this->diagnostics->error(
                        'duplicate-element',
                        sprintf('Duplicate global element definition "%s".', $element->name),
                        $document->path,
                        (string) $element->name,
                    );
                }
            }
        }

        $this->expandElementReferences($set);
    }

    private function buildSimpleType(
        DOMElement $node,
        SchemaDocument $document,
        ?QName $syntheticName = null,
        ?string $contextSymbol = null,
    ): ?SimpleTypeDefinition {
        $name = Xsd::attr($node, 'name');

        if ($name === null && $syntheticName === null) {
            $this->diagnostics->warning('type-without-name', 'Skipping simpleType without a name.', $document->path);

            return null;
        }

        $qName = $syntheticName ?? new QName($document->targetNamespace, $name);
        $symbol = (string) $qName;
        $documentation = Xsd::documentation($node);

        $restriction = Xsd::firstChild($node, 'restriction');
        $list = Xsd::firstChild($node, 'list');
        $union = Xsd::firstChild($node, 'union');

        $restrictionBase = null;
        $listItemType = null;
        $unionMemberTypes = [];
        $facets = [];
        $isList = false;
        $isUnion = false;

        if ($restriction !== null) {
            $restrictionBase = $this->resolveTypeReference(
                $restriction,
                'base',
                $document,
                $symbol,
            );
            $facets = $this->buildFacets($restriction, $document, $symbol);
        } elseif ($list !== null) {
            $isList = true;
            $listItemType = $this->resolveTypeReference($list, 'itemType', $document, $symbol);

            if ($listItemType === null) {
                $this->diagnostics->warning(
                    'xsd-list-without-item-type',
                    sprintf('Simple type "%s" uses xsd:list without an itemType; generated as xsd:string.', $symbol),
                    $document->path,
                    $symbol,
                );
            }
        } elseif ($union !== null) {
            $isUnion = true;

            foreach (preg_split('/\s+/', trim(Xsd::attr($union, 'memberTypes', '') ?? '')) ?: [] as $member) {
                if ($member === '') {
                    continue;
                }

                $resolved = $document->resolve($member);

                if ($resolved === null) {
                    $this->diagnostics->warning(
                        'unresolved-qname',
                        sprintf('Cannot resolve union member type "%s" of "%s".', $member, $symbol),
                        $document->path,
                        $symbol,
                    );

                    continue;
                }

                $unionMemberTypes[] = $resolved;
            }

            if ($unionMemberTypes === []) {
                $this->diagnostics->warning(
                    'xsd-union-without-member-types',
                    sprintf('Simple type "%s" uses xsd:union without memberTypes; generated as xsd:string.', $symbol),
                    $document->path,
                    $symbol,
                );
            }
        } else {
            $this->diagnostics->warning(
                'simple-type-without-derivation',
                sprintf('Simple type "%s" has no restriction/list/union; treated as xsd:string.', $symbol),
                $document->path,
                $symbol,
            );
        }

        return new SimpleTypeDefinition(
            name: $qName,
            sourceFile: $document->path,
            documentation: $documentation,
            restrictionBase: $restrictionBase,
            facets: $facets,
            isList: $isList,
            listItemType: $listItemType,
            isUnion: $isUnion,
            unionMemberTypes: $unionMemberTypes,
        );
    }

    private function buildComplexType(
        DOMElement $node,
        SchemaDocument $document,
        ?QName $syntheticName = null,
        ?string $contextSymbol = null,
    ): ?ComplexTypeDefinition {
        $name = Xsd::attr($node, 'name');
        $qName = $syntheticName ?? ($name === null ? null : new QName($document->targetNamespace, $name));

        if ($qName === null) {
            $this->diagnostics->warning(
                'complex-type-without-name',
                'Skipping anonymous complexType outside a global element.',
                $document->path,
                $contextSymbol,
            );

            return null;
        }

        $symbol = (string) $qName;
        $documentation = Xsd::documentation($node);
        $abstract = Xsd::boolAttr($node, 'abstract');
        $final = Xsd::attr($node, 'final');
        $block = Xsd::attr($node, 'block');
        $id = Xsd::attr($node, 'id');

        $mixed = Xsd::boolAttr($node, 'mixed');

        $simpleContent = false;
        $extensionBase = null;
        $restrictionBase = null;
        $elements = [];
        $facets = [];
        $wildcards = [];
        $anyAttribute = null;
        $unsupported = false;
        $all = false;
        $allMinOccurs = 1;
        $allMaxOccurs = 1;
        $this->choiceSequence = 0;

        $complexContent = Xsd::firstChild($node, 'complexContent');
        $simpleContentNode = Xsd::firstChild($node, 'simpleContent');

        if ($complexContent !== null) {
            $extension = Xsd::firstChild($complexContent, 'extension');
            $restriction = Xsd::firstChild($complexContent, 'restriction');

            if ($extension !== null) {
                $extensionBase = $this->resolveTypeReference($extension, 'base', $document, $symbol);
                $elements = $this->collectElements($extension, $document, $symbol, $unsupported, false, null, 1, 1, false, $wildcards);
                $allNode = Xsd::firstChild($extension, 'all');

                if ($allNode !== null) {
                    $all = true;
                    $allMinOccurs = (int) (Xsd::attr($allNode, 'minOccurs', '1') ?? '1');
                    $allMaxOccurs = $this->maxOccurs($allNode) ?? 1;
                }

                $anyAttribute = $this->buildAnyAttribute($extension, $document, $symbol);
            } elseif ($restriction !== null) {
                $restrictionBase = $this->resolveTypeReference($restriction, 'base', $document, $symbol);
                $elements = $this->collectElements($restriction, $document, $symbol, $unsupported, false, null, 1, 1, false, $wildcards);
                $unsupported = true;

                $this->diagnostics->warning(
                    'complex-content-restriction',
                    sprintf('Complex type "%s" restricts its base; generated by flattening the restricted content.', $symbol),
                    $document->path,
                    $symbol,
                );

                $anyAttribute = $this->buildAnyAttribute($restriction, $document, $symbol);
            }
        } elseif ($simpleContentNode !== null) {
            $simpleContent = true;
            $extension = Xsd::firstChild($simpleContentNode, 'extension');
            $restriction = Xsd::firstChild($simpleContentNode, 'restriction');

            if ($extension !== null) {
                $extensionBase = $this->resolveTypeReference($extension, 'base', $document, $symbol);
            } elseif ($restriction !== null) {
                $restrictionBase = $this->resolveTypeReference($restriction, 'base', $document, $symbol);
                $facets = $this->buildFacets($restriction, $document, $symbol);
            }
        } else {
            $elements = $this->collectElements($node, $document, $symbol, $unsupported, false, null, 1, 1, false, $wildcards);
            $allNode = Xsd::firstChild($node, 'all');

            if ($allNode !== null) {
                $all = true;
                $allMinOccurs = (int) (Xsd::attr($allNode, 'minOccurs', '1') ?? '1');
                $allMaxOccurs = $this->maxOccurs($allNode) ?? 1;
            }

            $anyAttribute = $this->buildAnyAttribute($node, $document, $symbol);
        }

        $attributes = $this->buildAttributes($node, $document, $symbol);

        return new ComplexTypeDefinition(
            name: $qName,
            sourceFile: $document->path,
            documentation: $documentation,
            abstract: $abstract,
            simpleContent: $simpleContent,
            extensionBase: $extensionBase,
            restrictionBase: $restrictionBase,
            elements: $elements,
            facets: $facets,
            attributes: $attributes,
            hasUnsupportedContent: $unsupported,
            anonymous: $syntheticName !== null,
            mixed: $mixed,
            all: $all,
            allMinOccurs: $allMinOccurs,
            allMaxOccurs: $allMaxOccurs,
            wildcards: $wildcards,
            anyAttribute: $anyAttribute,
            final: $final,
            block: $block,
            id: $id,
        );
    }

    private function buildGlobalElement(DOMElement $node, SchemaDocument $document): ?GlobalElement
    {
        $name = Xsd::attr($node, 'name');

        if ($name === null) {
            $this->diagnostics->warning(
                'global-element-without-name',
                'Skipping global element without a name.',
                $document->path,
            );

            return null;
        }

        $qName = new QName($document->targetNamespace, $name);
        $symbol = (string) $qName;

        $substitutionGroup = null;
        $substitutionLexical = Xsd::attr($node, 'substitutionGroup');

        if ($substitutionLexical !== null) {
            $substitutionGroup = $document->resolve($substitutionLexical);
        }

        $type = null;
        $typeLexical = Xsd::attr($node, 'type');

        if ($typeLexical !== null) {
            $type = $this->resolveTypeReference($node, 'type', $document, $symbol);
        }

        $anonymous = null;
        $anonymousNode = Xsd::firstChild($node, 'complexType');
        $anonymousSimple = Xsd::firstChild($node, 'simpleType');

        if ($anonymousNode !== null) {
            $anonymous = $this->buildComplexType($anonymousNode, $document, $qName, $symbol);
        } elseif ($anonymousSimple !== null) {
            $this->diagnostics->warning(
                'anonymous-simple-root-unsupported',
                sprintf('Root element "%s" declares an anonymous simple type; generated as string.', $symbol),
                $document->path,
                $symbol,
            );
        }

        if ($type === null && $anonymous === null) {
            $this->diagnostics->warning(
                'root-without-type',
                sprintf('Root element "%s" declares neither a type nor an anonymous complex type.', $symbol),
                $document->path,
                $symbol,
            );
        }

        return new GlobalElement(
            name: $qName,
            type: $type,
            anonymousType: $anonymous,
            documentation: Xsd::documentation($node),
            sourceFile: $document->path,
            abstract: Xsd::boolAttr($node, 'abstract'),
            nillable: Xsd::boolAttr($node, 'nillable'),
            default: Xsd::attr($node, 'default'),
            fixed: Xsd::attr($node, 'fixed'),
            substitutionGroup: $substitutionGroup,
        );
    }

    private function maxOccurs(DOMElement $node): ?int
    {
        $lexical = Xsd::attr($node, 'maxOccurs', '1') ?? '1';

        return $lexical === 'unbounded' ? null : (int) $lexical;
    }

    /**
     * @return list<string>
     */
    private function wildcardNamespaces(DOMElement $node): array
    {
        $lexical = trim(Xsd::attr($node, 'namespace', '##any') ?? '##any');

        if ($lexical === '') {
            return ['##any'];
        }

        return array_values(array_filter(preg_split('/\s+/', $lexical) ?: [], static fn (string $value): bool => $value !== ''));
    }

    private function buildWildcard(DOMElement $node): WildcardDefinition
    {
        return new WildcardDefinition(
            namespace: $this->wildcardNamespaces($node),
            processContents: Xsd::attr($node, 'processContents', 'strict') ?? 'strict',
            minOccurs: (int) (Xsd::attr($node, 'minOccurs', '1') ?? '1'),
            maxOccurs: $this->maxOccurs($node),
            id: Xsd::attr($node, 'id'),
        );
    }

    private function buildAnyAttribute(DOMElement $container, SchemaDocument $document, string $symbol): ?WildcardDefinition
    {
        $node = Xsd::firstChild($container, 'anyAttribute');

        if ($node === null) {
            return null;
        }

        return new WildcardDefinition(
            namespace: $this->wildcardNamespaces($node),
            processContents: Xsd::attr($node, 'processContents', 'strict') ?? 'strict',
            minOccurs: 0,
            maxOccurs: null,
            id: Xsd::attr($node, 'id'),
        );
    }

    /**
     * @param list<WildcardDefinition> $wildcards
     * @return list<ElementDefinition>
     */
    private function collectElements(
        DOMElement $container,
        SchemaDocument $document,
        string $symbol,
        bool &$unsupported,
        bool $forceOptional = false,
        ?string $choiceGroup = null,
        int $choiceMinOccurs = 1,
        ?int $choiceMaxOccurs = 1,
        bool $inAll = false,
        array &$wildcards = [],
    ): array {
        $elements = [];

        foreach ($container->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->namespaceURI !== QName::XSD_NAMESPACE) {
                continue;
            }

            switch ($child->localName) {
                case 'sequence':
                    array_push($elements, ...$this->collectElements(
                        $child,
                        $document,
                        $symbol,
                        $unsupported,
                        $forceOptional,
                        $choiceGroup,
                        $choiceMinOccurs,
                        $choiceMaxOccurs,
                        $inAll,
                        $wildcards,
                    ));
                    break;

                case 'all':
                    array_push($elements, ...$this->collectElements(
                        $child,
                        $document,
                        $symbol,
                        $unsupported,
                        $forceOptional,
                        $choiceGroup,
                        $choiceMinOccurs,
                        $choiceMaxOccurs,
                        true,
                        $wildcards,
                    ));
                    break;

                case 'choice':
                    $group = $symbol . '#choice' . (++$this->choiceSequence);
                    $minOccurs = (int) (Xsd::attr($child, 'minOccurs', '1') ?? '1');
                    $maxOccurs = $this->maxOccurs($child);

                    array_push($elements, ...$this->collectElements(
                        $child,
                        $document,
                        $symbol,
                        $unsupported,
                        $forceOptional || $minOccurs === 0,
                        $group,
                        $minOccurs,
                        $maxOccurs,
                        false,
                        $wildcards,
                    ));
                    break;

                case 'element':
                    $element = $this->buildElement(
                        $child,
                        $document,
                        $symbol,
                        $forceOptional,
                        $choiceGroup,
                        $choiceMinOccurs,
                        $choiceMaxOccurs,
                        $inAll,
                    );

                    if ($element !== null) {
                        $elements[] = $element;
                    }

                    break;

                case 'any':
                    $wildcards[] = $this->buildWildcard($child);
                    break;

                case 'group':
                    $unsupported = true;
                    $this->diagnostics->warning(
                        'unsupported-group',
                        sprintf('Type "%s" uses xsd:group; group references are not expanded.', $symbol),
                        $document->path,
                        $symbol,
                    );
                    break;
            }
        }

        return $elements;
    }

    private function buildElement(
        DOMElement $node,
        SchemaDocument $document,
        string $contextSymbol,
        bool $forceOptional = false,
        ?string $choiceGroup = null,
        int $choiceMinOccurs = 1,
        ?int $choiceMaxOccurs = 1,
        bool $inAll = false,
    ): ?ElementDefinition {
        $reference = Xsd::attr($node, 'ref');

        if ($reference !== null) {
            $resolved = $document->resolve($reference);

            if ($resolved === null) {
                $this->diagnostics->warning(
                    'unresolved-qname',
                    sprintf('Cannot resolve element reference "%s" in "%s".', $reference, $contextSymbol),
                    $document->path,
                    $contextSymbol,
                );

                return null;
            }

            $minOccurs = $forceOptional ? 0 : (int) (Xsd::attr($node, 'minOccurs', '1') ?? '1');
            $maxOccurs = $this->maxOccurs($node);

            return new ElementDefinition(
                name: $resolved->localName,
                minOccurs: $minOccurs,
                maxOccurs: $maxOccurs,
                nillable: Xsd::boolAttr($node, 'nillable'),
                default: Xsd::attr($node, 'default'),
                fixed: Xsd::attr($node, 'fixed'),
                documentation: Xsd::documentation($node),
                ref: $resolved,
                choiceGroup: $choiceGroup,
                choiceMinOccurs: $choiceMinOccurs,
                choiceMaxOccurs: $choiceMaxOccurs,
                inAllGroup: $inAll,
            );
        }

        $name = Xsd::attr($node, 'name');

        if ($name === null) {
            $this->diagnostics->warning(
                'element-without-name',
                sprintf('Skipping element without a name in "%s".', $contextSymbol),
                $document->path,
                $contextSymbol,
            );

            return null;
        }

        $type = null;
        $builtinType = null;
        $typeLexical = Xsd::attr($node, 'type');
        $anonymousComplex = Xsd::firstChild($node, 'complexType');
        $anonymousSimple = Xsd::firstChild($node, 'simpleType');

        if ($anonymousComplex !== null || $anonymousSimple !== null) {
            $syntheticName = $this->syntheticTypeName($contextSymbol, $name, $document);
            $anonymousType = $anonymousComplex !== null
                ? $this->buildComplexType($anonymousComplex, $document, $syntheticName, $contextSymbol)
                : $this->buildSimpleType($anonymousSimple, $document, $syntheticName, $contextSymbol);

            if ($anonymousType !== null) {
                $this->addSyntheticType($anonymousType, $document);
                $type = $syntheticName;
            }
        }

        if ($typeLexical !== null) {
            $type = $this->resolveTypeReference($node, 'type', $document, $contextSymbol);

            if ($type !== null && $type->isBuiltin()) {
                $builtinType = 'xsd:' . $type->localName;
                $type = null;
            } elseif ($type !== null && $type->namespace === QName::XMLMIME_NAMESPACE) {
                $this->diagnostics->warning(
                    'foreign-type-approximated',
                    sprintf('Element "%s" uses foreign type "%s"; generated as native string.', $name, $typeLexical),
                    $document->path,
                    $contextSymbol,
                );
                $builtinType = 'xsd:string';
                $type = null;
            }
        }

        if ($type === null && $builtinType === null) {
            $this->diagnostics->warning(
                'element-without-type',
                sprintf('Element "%s" in "%s" has no resolvable type; treated as xsd:string.', $name, $contextSymbol),
                $document->path,
                $contextSymbol,
            );
            $builtinType = 'xsd:string';
        }

        $minOccurs = $forceOptional ? 0 : (int) (Xsd::attr($node, 'minOccurs', '1') ?? '1');
        $maxOccurs = $this->maxOccurs($node);

        return new ElementDefinition(
            name: $name,
            type: $type,
            builtinType: $builtinType,
            minOccurs: $minOccurs,
            maxOccurs: $maxOccurs,
            nillable: Xsd::boolAttr($node, 'nillable'),
            default: Xsd::attr($node, 'default'),
            fixed: Xsd::attr($node, 'fixed'),
            documentation: Xsd::documentation($node),
            choiceGroup: $choiceGroup,
            choiceMinOccurs: $choiceMinOccurs,
            choiceMaxOccurs: $choiceMaxOccurs,
            inAllGroup: $inAll,
        );
    }

    /**
     * Collects the attributes declared directly by a type's own content model.
     *
     * Attributes of nested anonymous element types belong to those types and are
     * therefore not collected here.
     *
     * @return list<AttributeDefinition>
     */
    private function buildAttributes(DOMElement $node, SchemaDocument $document, string $symbol): array
    {
        $containers = [];

        $complexContent = Xsd::firstChild($node, 'complexContent');
        $simpleContent = Xsd::firstChild($node, 'simpleContent');
        $container = $complexContent ?? $simpleContent;

        if ($container !== null) {
            foreach (['extension', 'restriction'] as $tag) {
                $derivation = Xsd::firstChild($container, $tag);

                if ($derivation !== null) {
                    $containers[] = $derivation;
                }
            }
        } else {
            $containers[] = $node;
        }

        $attributes = [];
        $seenGroups = [];

        foreach ($containers as $containerNode) {
            foreach ($this->collectAttributeDefinitions($containerNode, $document, $symbol, $seenGroups) as $attribute) {
                $attributes[] = $attribute;
            }
        }

        return $attributes;
    }

    /**
     * @param array<string, true> $seenGroups
     * @return list<AttributeDefinition>
     */
    private function collectAttributeDefinitions(
        DOMElement $container,
        SchemaDocument $document,
        string $symbol,
        array &$seenGroups,
    ): array {
        $attributes = [];

        foreach ($container->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->namespaceURI !== QName::XSD_NAMESPACE) {
                continue;
            }

            if ($child->localName === 'attribute') {
                $attribute = $this->buildAttribute($child, $document, $symbol);

                if ($attribute !== null) {
                    $attributes[] = $attribute;
                }

                continue;
            }

            if ($child->localName === 'anyAttribute') {
                continue;
            }

            if ($child->localName !== 'attributeGroup') {
                continue;
            }

            $reference = Xsd::attr($child, 'ref');

            if ($reference === null) {
                continue;
            }

            $resolved = $document->resolve($reference);

            if ($resolved === null) {
                $this->diagnostics->warning(
                    'unresolved-qname',
                    sprintf('Cannot resolve attributeGroup reference "%s" in "%s".', $reference, $symbol),
                    $document->path,
                    $symbol,
                );

                continue;
            }

            $key = $resolved->key();

            if (isset($seenGroups[$key])) {
                continue;
            }

            $seenGroups[$key] = true;
            $group = $this->set?->attributeGroups[$key] ?? null;

            if ($group === null) {
                $this->diagnostics->warning(
                    'unresolved-attribute-group',
                    sprintf('Attribute group "%s" used by "%s" was not found.', (string) $resolved, $symbol),
                    $document->path,
                    $symbol,
                );

                continue;
            }

            array_push($attributes, ...$this->collectAttributeDefinitions($group, $document, $symbol, $seenGroups));
        }

        return $attributes;
    }

    private function buildAttribute(DOMElement $node, SchemaDocument $document, string $symbol): ?AttributeDefinition
    {
        $name = Xsd::attr($node, 'name');
        $reference = Xsd::attr($node, 'ref');

        if ($name === null && $reference !== null) {
            $resolved = $document->resolve($reference);

            if ($resolved !== null) {
                $name = $resolved->localName;
            }
        }

        if ($name === null) {
            $this->diagnostics->warning(
                'attribute-without-name',
                sprintf('Skipping attribute without a name in "%s".', $symbol),
                $document->path,
                $symbol,
            );

            return null;
        }

        $type = null;
        $builtinType = null;
        $typeLexical = Xsd::attr($node, 'type');

        if ($typeLexical !== null) {
            $type = $this->resolveTypeReference($node, 'type', $document, $symbol);

            if ($type !== null && $type->isBuiltin()) {
                $builtinType = 'xsd:' . $type->localName;
                $type = null;
            }
        }

        return new AttributeDefinition(
            name: $name,
            type: $type,
            builtinType: $builtinType,
            use: Xsd::attr($node, 'use', 'optional') ?? 'optional',
            default: Xsd::attr($node, 'default'),
            fixed: Xsd::attr($node, 'fixed'),
            form: Xsd::attr($node, 'form'),
            documentation: Xsd::documentation($node),
        );
    }

    private function expandElementReferences(SchemaSet $set): void
    {
        foreach ($set->types as $key => $type) {
            if (!$type instanceof ComplexTypeDefinition || $type->elements === []) {
                continue;
            }

            $elements = [];
            $changed = false;

            foreach ($type->elements as $element) {
                if ($element->ref === null) {
                    $elements[] = $element;
                    continue;
                }

                $changed = true;
                $elements[] = $this->resolveElementReference($element, $type);
            }

            if (!$changed) {
                continue;
            }

            $set->types[$key] = new ComplexTypeDefinition(
                name: $type->name,
                sourceFile: $type->sourceFile,
                documentation: $type->documentation,
                abstract: $type->abstract,
                simpleContent: $type->simpleContent,
                extensionBase: $type->extensionBase,
                restrictionBase: $type->restrictionBase,
                elements: $elements,
                facets: $type->facets,
                attributes: $type->attributes,
                hasUnsupportedContent: $type->hasUnsupportedContent,
                anonymous: $type->anonymous,
                mixed: $type->mixed,
                all: $type->all,
                allMinOccurs: $type->allMinOccurs,
                allMaxOccurs: $type->allMaxOccurs,
                wildcards: $type->wildcards,
                anyAttribute: $type->anyAttribute,
                final: $type->final,
                block: $type->block,
                id: $type->id,
            );
        }

        foreach ($set->elements as $key => $element) {
            if ($element->anonymousType === null) {
                continue;
            }

            $replacement = $set->type($element->anonymousType->name);

            if (!$replacement instanceof ComplexTypeDefinition || $replacement === $element->anonymousType) {
                continue;
            }

            $set->elements[$key] = new GlobalElement(
                name: $element->name,
                type: $element->type,
                anonymousType: $replacement,
                documentation: $element->documentation,
                sourceFile: $element->sourceFile,
                abstract: $element->abstract,
                nillable: $element->nillable,
                default: $element->default,
                fixed: $element->fixed,
                substitutionGroup: $element->substitutionGroup,
            );
        }
    }

    private function resolveElementReference(
        ElementDefinition $element,
        ComplexTypeDefinition $declaringType,
    ): ElementDefinition {
        $reference = $element->ref;
        $global = $reference !== null ? $this->set?->element($reference) : null;

        if ($global === null) {
            $this->diagnostics->warning(
                'unresolved-element-ref',
                sprintf(
                    'Element reference "%s" in "%s" was not found; generated as string.',
                    (string) $reference,
                    (string) $declaringType->name,
                ),
                $declaringType->sourceFile,
                (string) $declaringType->name,
            );

            return new ElementDefinition(
                name: $reference?->localName ?? $element->name,
                builtinType: 'xsd:string',
                minOccurs: $element->minOccurs,
                maxOccurs: $element->maxOccurs,
                nillable: $element->nillable,
                default: $element->default,
                fixed: $element->fixed,
                documentation: $element->documentation,
                namespaceUri: $reference?->namespace,
                choiceGroup: $element->choiceGroup,
                choiceMinOccurs: $element->choiceMinOccurs,
                choiceMaxOccurs: $element->choiceMaxOccurs,
                inAllGroup: $element->inAllGroup,
            );
        }

        $type = $global->type;
        $builtinType = null;

        if ($type !== null && $type->isBuiltin()) {
            $builtinType = 'xsd:' . $type->localName;
            $type = null;
        } elseif ($type !== null && $type->namespace === QName::XMLMIME_NAMESPACE) {
            $this->diagnostics->warning(
                'foreign-type-approximated',
                sprintf('Element reference "%s" uses foreign type "%s"; generated as native string.', (string) $reference, (string) $type),
                $declaringType->sourceFile,
                (string) $declaringType->name,
            );
            $builtinType = 'xsd:string';
            $type = null;
        } elseif ($type === null && $global->anonymousType !== null) {
            $type = $global->anonymousType->name;
        }

        if ($type === null && $builtinType === null) {
            $this->diagnostics->warning(
                'element-reference-without-type',
                sprintf(
                    'Element reference "%s" in "%s" has no resolvable type; generated as string.',
                    (string) $reference,
                    (string) $declaringType->name,
                ),
                $declaringType->sourceFile,
                (string) $declaringType->name,
            );
            $builtinType = 'xsd:string';
        }

        return new ElementDefinition(
            name: $global->name->localName,
            type: $type,
            builtinType: $builtinType,
            minOccurs: $element->minOccurs,
            maxOccurs: $element->maxOccurs,
            nillable: $element->nillable || $global->nillable,
            default: $element->default ?? $global->default,
            fixed: $element->fixed ?? $global->fixed,
            documentation: $element->documentation ?? $global->documentation,
            namespaceUri: $global->name->namespace,
            choiceGroup: $element->choiceGroup,
            choiceMinOccurs: $element->choiceMinOccurs,
            choiceMaxOccurs: $element->choiceMaxOccurs,
            inAllGroup: $element->inAllGroup,
        );
    }

    private function addSyntheticType(SimpleTypeDefinition|ComplexTypeDefinition $type, SchemaDocument $document): void
    {
        if ($this->set === null) {
            return;
        }

        if (!$this->set->addType($type)) {
            $this->diagnostics->error(
                'duplicate-type',
                sprintf('Duplicate synthetic type definition "%s".', $type->name),
                $document->path,
                (string) $type->name,
            );
        }
    }

    private function syntheticTypeName(
        string $contextSymbol,
        string $elementName,
        SchemaDocument $document,
    ): QName {
        $context = $contextSymbol;
        $brace = strrpos($context, '}');

        if ($brace !== false) {
            $context = substr($context, $brace + 1);
        }

        $context = preg_replace('/[^A-Za-z0-9_]/', '', $context) ?? '';
        $element = preg_replace('/[^A-Za-z0-9_]/', '', $elementName) ?? '';
        $base = ($context === '' ? 'Anonymous' : $context) . ($element === '' ? 'Type' : $element);
        $name = $base;
        $suffix = 2;

        while ($this->set !== null && $this->set->hasType(new QName($document->targetNamespace, $name))) {
            $name = $base . $suffix;
            $suffix++;
        }

        return new QName($document->targetNamespace, $name);
    }

    /**
     * @return list<Facet>
     */
    private function buildFacets(DOMElement $restriction, SchemaDocument $document, string $symbol): array
    {
        $facets = [];

        foreach ($restriction->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->namespaceURI !== QName::XSD_NAMESPACE) {
                continue;
            }

            if (!in_array($child->localName, self::SUPPORTED_FACETS, true)) {
                if ($child->localName === 'assertion') {
                    $this->diagnostics->warning(
                        'unsupported-facet',
                        sprintf('Type "%s" uses xsd:assertion; assertions are not generated.', $symbol),
                        $document->path,
                        $symbol,
                    );
                }

                continue;
            }

            $facets[] = new Facet(
                kind: $child->localName,
                value: Xsd::attr($child, 'value', '') ?? '',
                documentation: Xsd::documentation($child),
            );
        }

        return $facets;
    }

    private function resolveTypeReference(
        DOMElement $node,
        string $attribute,
        SchemaDocument $document,
        string $symbol,
    ): ?QName {
        $lexical = Xsd::attr($node, $attribute);

        if ($lexical === null || trim($lexical) === '') {
            return null;
        }

        $resolved = $document->resolve($lexical);

        if ($resolved === null) {
            $this->diagnostics->warning(
                'unresolved-qname',
                sprintf('Cannot resolve QName "%s" for "%s".', $lexical, $symbol),
                $document->path,
                $symbol,
            );
        }

        return $resolved;
    }
}
