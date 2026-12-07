<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Schema;

use DOMElement;

/**
 * Small helpers for namespace-aware XSD DOM traversal.
 */
final class Xsd
{
    /**
     * @return list<DOMElement>
     */
    public static function children(DOMElement $element, string $localName): array
    {
        $result = [];

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement
                && $child->namespaceURI === QName::XSD_NAMESPACE
                && $child->localName === $localName
            ) {
                $result[] = $child;
            }
        }

        return $result;
    }

    public static function firstChild(DOMElement $element, string $localName): ?DOMElement
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement
                && $child->namespaceURI === QName::XSD_NAMESPACE
                && $child->localName === $localName
            ) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @return list<DOMElement>
     */
    public static function descendants(DOMElement $element, string $localName): array
    {
        $result = [];

        foreach ($element->getElementsByTagNameNS(QName::XSD_NAMESPACE, $localName) as $child) {
            $result[] = $child;
        }

        return $result;
    }

    public static function attr(DOMElement $element, string $name, ?string $default = null): ?string
    {
        if (!$element->hasAttribute($name)) {
            return $default;
        }

        return $element->getAttribute($name);
    }

    public static function boolAttr(DOMElement $element, string $name): bool
    {
        return self::attr($element, $name) === 'true';
    }

    public static function documentation(DOMElement $element): ?string
    {
        $annotation = self::firstChild($element, 'annotation');

        if ($annotation === null) {
            return null;
        }

        $documentation = self::firstChild($annotation, 'documentation');

        if ($documentation === null) {
            return null;
        }

        $text = preg_replace('/\s+/u', ' ', trim($documentation->textContent)) ?? '';

        return $text === '' ? null : $text;
    }
}
