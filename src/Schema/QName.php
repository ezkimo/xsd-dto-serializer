<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Schema;

final readonly class QName
{
    public const XSD_NAMESPACE = 'http://www.w3.org/2001/XMLSchema';
    public const XMLMIME_NAMESPACE = 'http://www.w3.org/2005/05/xmlmime';
    public const XMLNS_NAMESPACE = 'http://www.w3.org/2000/xmlns/';

    public function __construct(
        public string $namespace,
        public string $localName,
    ) {
    }

    public function key(): string
    {
        return self::keyFor($this->namespace, $this->localName);
    }

    public static function keyFor(string $namespace, string $localName): string
    {
        return $namespace . '#' . $localName;
    }

    public function isBuiltin(): bool
    {
        return $this->namespace === self::XSD_NAMESPACE;
    }

    public function __toString(): string
    {
        return '{' . $this->namespace . '}' . $this->localName;
    }
}
