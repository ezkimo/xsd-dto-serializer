<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Schema;

use DOMElement;
use MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement;
use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;

final class SchemaSet
{
    /**
     * @var list<SchemaDocument>
     */
    public array $documents = [];

    /**
     * @var array<string, SchemaDocument>
     */
    public array $documentsByNamespace = [];

    /**
     * @var array<string, TypeDefinition>
     */
    public array $types = [];

    /**
     * @var array<string, GlobalElement>
     */
    public array $elements = [];

    /**
     * @var array<string, DOMElement>
     */
    public array $attributeGroups = [];

    public function addDocument(SchemaDocument $document): void
    {
        $this->documents[] = $document;

        if (!isset($this->documentsByNamespace[$document->targetNamespace])) {
            $this->documentsByNamespace[$document->targetNamespace] = $document;
        }
    }

    public function addType(TypeDefinition $type): bool
    {
        $key = $type->key();

        if (isset($this->types[$key])) {
            return false;
        }

        $this->types[$key] = $type;

        return true;
    }

    public function addElement(GlobalElement $element): bool
    {
        $key = $element->key();

        if (isset($this->elements[$key])) {
            return false;
        }

        $this->elements[$key] = $element;

        return true;
    }

    public function type(QName $name): ?TypeDefinition
    {
        return $this->types[$name->key()] ?? null;
    }

    public function element(QName $name): ?GlobalElement
    {
        return $this->elements[$name->key()] ?? null;
    }

    public function hasType(QName $name): bool
    {
        return isset($this->types[$name->key()]);
    }
}
