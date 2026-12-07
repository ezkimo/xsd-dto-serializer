<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Schema;

use DOMDocument;
use DOMXPath;

final class SchemaDocument
{
    /**
     * @var array<string, string> prefix => namespace URI ('' is the default namespace)
     */
    private array $prefixes = [];

    public function __construct(
        public readonly string $path,
        public readonly DOMDocument $dom,
        public readonly string $targetNamespace,
    ) {
        $this->collectPrefixes();
    }

    public function resolve(string $lexical): ?QName
    {
        $lexical = trim($lexical);

        if ($lexical === '') {
            return null;
        }

        if (str_contains($lexical, ':')) {
            $parts = explode(':', $lexical, 2);
            $prefix = $parts[0];
            $localName = $parts[1] ?? '';
        } else {
            $prefix = '';
            $localName = $lexical;
        }

        if ($prefix === 'xsd' || $prefix === 'xs') {
            return new QName(QName::XSD_NAMESPACE, $localName);
        }

        if ($prefix === '') {
            $namespace = $this->prefixes[''] ?? $this->targetNamespace;

            return $namespace === '' ? null : new QName($namespace, $localName);
        }

        $namespace = $this->prefixes[$prefix] ?? null;

        return $namespace === null ? null : new QName($namespace, $localName);
    }

    /**
     * @return array<string, string>
     */
    public function prefixes(): array
    {
        return $this->prefixes;
    }

    public function isTargetNamespace(string $uri): bool
    {
        return $uri === $this->targetNamespace;
    }

    private function collectPrefixes(): void
    {
        $root = $this->dom->documentElement;

        if ($root === null) {
            return;
        }

        $xpath = new DOMXPath($this->dom);
        $nodes = $xpath->query('namespace::*', $root);

        if ($nodes === false) {
            return;
        }

        foreach ($nodes as $node) {
            $name = $node->nodeName;
            $uri = (string) $node->nodeValue;

            if ($name === 'xmlns') {
                $this->prefixes[''] = $uri;
                continue;
            }

            if (str_starts_with($name, 'xmlns:')) {
                $this->prefixes[substr($name, 6)] = $uri;
            }
        }
    }
}
