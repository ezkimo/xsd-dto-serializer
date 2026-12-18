<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Config;

use MMNewmedia\XsdDtoSerializer\Schema\QName;

/**
 * Immutable generator configuration.
 *
 * Defaults are schema-set agnostic: no vendor namespace base or type prefixes
 * are assumed. Configure those values for the schema set being generated.
 *
 * All list values are replaced (not merged) by CLI overrides.
 */
final readonly class GenerationConfig
{
    /**
     * @param list<string> $sources
     * @param '*'|list<string> $roots
     * @param array<string, string> $prefixMap namespace URI => enum case name
     * @param array<string, string> $folderMap namespace URI => relative folder
     * @param list<string> $stripTypePrefixes
     * @param list<string> $excludedNamespaces namespace URIs whose definitions are not generated
     */
    public function __construct(
        public array $sources,
        public string $outputDir,
        public array|string $roots = '*',
        public string $modelNamespace = 'MMNewmedia\\Model',
        public string $versionFolder = 'V1_0',
        public string $enumNamespace = 'MMNewmedia\\Enum',
        public string $namespaceEnum = 'Namespaces',
        public array $prefixMap = [],
        public array $folderMap = [],
        public array $stripTypePrefixes = [],
        public string $abstractTypes = 'materialize-when-used',
        public bool $immutable = true,
        public bool $strict = false,
        public ?string $reportPath = null,
        public string $namespaceUriBase = '',
        public string $schemaSetName = 'XSD schema set',
        public bool $validate = false,
        public array $excludedNamespaces = [],
        public bool $skipExcludedRequired = false,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $roots = self::normaliseRoots($data['roots'] ?? '*');

        return new self(
            sources: self::stringList($data['sources'] ?? []),
            outputDir: (string) ($data['outputDir'] ?? 'build/generated'),
            roots: $roots,
            modelNamespace: self::trimNamespace((string) ($data['modelNamespace'] ?? 'MMNewmedia\\Model')),
            versionFolder: (string) ($data['versionFolder'] ?? 'V1_0'),
            enumNamespace: self::trimNamespace((string) ($data['enumNamespace'] ?? 'MMNewmedia\\Enum')),
            namespaceEnum: (string) ($data['namespaceEnum'] ?? 'Namespaces'),
            prefixMap: self::stringMap($data['prefixMap'] ?? []),
            folderMap: self::stringMap($data['folderMap'] ?? []),
            stripTypePrefixes: self::stringList($data['stripTypePrefixes'] ?? []),
            abstractTypes: (string) ($data['abstractTypes'] ?? 'materialize-when-used'),
            immutable: (bool) ($data['immutable'] ?? true),
            strict: (bool) ($data['strict'] ?? false),
            reportPath: isset($data['reportPath']) && $data['reportPath'] !== '' ? (string) $data['reportPath'] : null,
            namespaceUriBase: (string) ($data['namespaceUriBase'] ?? ''),
            schemaSetName: (string) ($data['schemaSetName'] ?? 'XSD schema set'),
            validate: (bool) ($data['validate'] ?? false),
            excludedNamespaces: self::stringList($data['excludedNamespaces'] ?? []),
            skipExcludedRequired: (bool) ($data['skipExcludedRequired'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'sources' => $this->sources,
            'outputDir' => $this->outputDir,
            'roots' => $this->roots,
            'modelNamespace' => $this->modelNamespace,
            'versionFolder' => $this->versionFolder,
            'enumNamespace' => $this->enumNamespace,
            'namespaceEnum' => $this->namespaceEnum,
            'prefixMap' => $this->prefixMap,
            'folderMap' => $this->folderMap,
            'stripTypePrefixes' => $this->stripTypePrefixes,
            'abstractTypes' => $this->abstractTypes,
            'immutable' => $this->immutable,
            'strict' => $this->strict,
            'reportPath' => $this->reportPath,
            'namespaceUriBase' => $this->namespaceUriBase,
            'schemaSetName' => $this->schemaSetName,
            'validate' => $this->validate,
            'excludedNamespaces' => $this->excludedNamespaces,
            'skipExcludedRequired' => $this->skipExcludedRequired,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public function withOverrides(array $overrides): self
    {
        $overrides = array_filter(
            $overrides,
            static fn (mixed $value): bool => $value !== null,
        );

        return self::fromArray(array_replace($this->toArray(), $overrides));
    }

    public function isNamespaceExcluded(string $namespace): bool
    {
        return $namespace === QName::XSD_NAMESPACE
            || in_array($namespace, $this->excludedNamespaces, true);
    }

    public function isExcluded(QName $name): bool
    {
        return $this->isNamespaceExcluded($name->namespace);
    }

    /**
     * @return list<string>
     */
    public function validate(): array
    {
        $errors = [];

        if ($this->sources === []) {
            $errors[] = 'At least one XSD source pattern is required.';
        }

        if (trim($this->outputDir) === '') {
            $errors[] = 'outputDir must not be empty.';
        }

        /** @psalm-suppress DocblockTypeContradiction Direct constructor callers may bypass fromArray() normalisation. */
        if (is_string($this->roots)) {
            if ($this->roots !== '*') {
                $errors[] = 'roots must be "*" or a list of "namespace#localName" entries.';
            }
        } else {
            if ($this->roots === []) {
                $errors[] = 'roots must not be an empty list; use "*" to select all global elements.';
            }

            foreach ($this->roots as $root) {
                if (!str_contains($root, '#')) {
                    $errors[] = sprintf('Root "%s" must use the form "namespace#localName".', $root);
                }
            }
        }

        if (!in_array($this->abstractTypes, ['materialize-when-used', 'materialize-all', 'preserve'], true)) {
            $errors[] = 'abstractTypes must be one of: materialize-when-used, materialize-all, preserve.';
        }

        foreach ($this->excludedNamespaces as $namespace) {
            if (trim($namespace) === '') {
                $errors[] = 'excludedNamespaces must not contain empty namespace URIs.';
                break;
            }
        }

        foreach ($this->prefixMap as $uri => $case) {
            if (preg_match('/^[A-Z_][A-Z0-9_]*$/', $case) !== 1) {
                $errors[] = sprintf('Namespace case "%s" for "%s" is not a valid PHP enum case name.', $case, $uri);
            }
        }

        if ($this->modelNamespace === '' || $this->enumNamespace === '') {
            $errors[] = 'modelNamespace and enumNamespace must not be empty.';
        }

        return $errors;
    }

    private static function trimNamespace(string $namespace): string
    {
        return trim($namespace, " \t\n\r\0\x0B\\");
    }

    /**
     * @param mixed $value
     * @return array<string, string>
     */
    private static function stringMap(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $map = [];
        foreach (array_keys($value) as $key) {
            $map[(string) $key] = self::stringValue($value[$key]);
        }

        return $map;
    }

    /**
     * @param mixed $value
     * @return '*'|list<string>
     */
    private static function normaliseRoots(mixed $value): array|string
    {
        if (is_string($value)) {
            return $value === '*' ? '*' : [$value];
        }

        return self::stringList($value);
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return is_scalar($value) ? [(string) $value] : [];
        }

        $list = [];
        foreach (array_keys($value) as $key) {
            $list[] = self::stringValue($value[$key]);
        }

        return $list;
    }

    private static function stringValue(mixed $value): string
    {
        if (is_scalar($value) || $value === null || (is_object($value) && method_exists($value, '__toString'))) {
            return (string) $value;
        }

        return '';
    }
}
