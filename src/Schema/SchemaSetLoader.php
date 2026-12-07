<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Schema;

use DOMDocument;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;

final class SchemaSetLoader
{
    /**
     * @var array<string, SchemaDocument>
     */
    private array $loaded = [];

    public function __construct(private readonly DiagnosticBag $diagnostics)
    {
    }

    /**
     * @param list<string> $patterns
     */
    public function load(array $patterns): SchemaSet
    {
        $files = [];

        foreach ($patterns as $pattern) {
            $matches = glob($pattern, GLOB_BRACE);

            if ($matches === false || $matches === []) {
                if (is_file($pattern)) {
                    $files[] = $pattern;
                } else {
                    $this->diagnostics->warning(
                        'source-empty',
                        sprintf('Source pattern "%s" did not match any files.', $pattern),
                    );
                }

                continue;
            }

            foreach ($matches as $match) {
                $files[] = $match;
            }
        }

        $files = array_values(array_unique($files));
        sort($files, SORT_STRING);

        foreach ($files as $file) {
            $this->loadFile($file);
        }

        $set = new SchemaSet();

        foreach ($this->loaded as $document) {
            $set->addDocument($document);
        }

        return $set;
    }

    private function loadFile(string $path): void
    {
        $realPath = realpath($path);

        if ($realPath === false || !is_file($realPath)) {
            $this->diagnostics->warning('file-missing', sprintf('Schema file "%s" does not exist.', $path));

            return;
        }

        if (isset($this->loaded[$realPath])) {
            return;
        }

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $ok = $dom->load($realPath, LIBXML_NONET | LIBXML_COMPACT);
        $errors = libxml_get_errors();

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$ok) {
            foreach ($errors as $error) {
                $this->diagnostics->error(
                    'schema-parse',
                    sprintf('XML parse error: %s', trim($error->message)),
                    $realPath,
                );
            }

            return;
        }

        $root = $dom->documentElement;

        if ($root === null
            || $root->namespaceURI !== QName::XSD_NAMESPACE
            || $root->localName !== 'schema'
        ) {
            $this->diagnostics->warning(
                'schema-root-invalid',
                'File is not an XML Schema document.',
                $realPath,
            );

            return;
        }

        $targetNamespace = Xsd::attr($root, 'targetNamespace', '') ?? '';
        $document = new SchemaDocument($realPath, $dom, $targetNamespace);
        $this->loaded[$realPath] = $document;

        foreach (Xsd::children($root, 'include') as $include) {
            $this->loadReference($include, $realPath);
        }

        foreach (Xsd::children($root, 'import') as $import) {
            $this->loadReference($import, $realPath);
        }
    }

    private function loadReference(\DOMElement $reference, string $baseFile): void
    {
        $location = Xsd::attr($reference, 'schemaLocation');

        if ($location === null || trim($location) === '') {
            return;
        }

        $candidate = dirname($baseFile) . DIRECTORY_SEPARATOR . $location;

        if (!is_file($candidate)) {
            $this->diagnostics->info(
                'schema-location-missing',
                sprintf('Referenced schema "%s" is not available locally.', $location),
                $baseFile,
            );

            return;
        }

        $this->loadFile($candidate);
    }
}
