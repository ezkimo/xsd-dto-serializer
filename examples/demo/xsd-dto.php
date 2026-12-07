<?php

declare(strict_types=1);

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;

$root = dirname(__DIR__, 2);

return new GenerationConfig(
    sources: [
        __DIR__ . '/schema/*.xsd',
    ],
    outputDir: $root . '/build/demo',
    roots: '*',
    modelNamespace: 'App\\Dto',
    versionFolder: 'V1_0',
    enumNamespace: 'App\\Enum',
    namespaceEnum: 'Namespaces',
    prefixMap: [
        'http://example.com/ns/order' => 'ORDER',
    ],
    folderMap: [
        'http://example.com/ns/order' => 'Order',
    ],
    stripTypePrefixes: ['ST_', 'CT_'],
    abstractTypes: 'materialize-when-used',
    immutable: true,
    strict: false,
    reportPath: $root . '/build/demo-report.json',
    namespaceUriBase: 'http://example.com/ns/',
    schemaSetName: 'Demo',
);
