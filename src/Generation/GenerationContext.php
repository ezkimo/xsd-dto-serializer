<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Diagnostics\DiagnosticBag;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use MMNewmedia\XsdDtoSerializer\Support\NameConverter;

final class GenerationContext
{
    private const RESERVED_CLASS_NAMES = [
        'Abstract' => true,
        'Array' => true,
        'As' => true,
        'Bool' => true,
        'Break' => true,
        'Callable' => true,
        'Case' => true,
        'Catch' => true,
        'Class' => true,
        'Clone' => true,
        'Const' => true,
        'Continue' => true,
        'Declare' => true,
        'Default' => true,
        'Do' => true,
        'Echo' => true,
        'Else' => true,
        'Elseif' => true,
        'Empty' => true,
        'Enddeclare' => true,
        'Endfor' => true,
        'Endforeach' => true,
        'Endif' => true,
        'Endswitch' => true,
        'Endwhile' => true,
        'Eval' => true,
        'Exit' => true,
        'Extends' => true,
        'Final' => true,
        'Finally' => true,
        'Float' => true,
        'Fn' => true,
        'For' => true,
        'Foreach' => true,
        'Function' => true,
        'Global' => true,
        'Goto' => true,
        'If' => true,
        'Implements' => true,
        'Include' => true,
        'Instanceof' => true,
        'Insteadof' => true,
        'Int' => true,
        'Interface' => true,
        'Isset' => true,
        'Iterable' => true,
        'List' => true,
        'Match' => true,
        'Mixed' => true,
        'Namespace' => true,
        'Never' => true,
        'New' => true,
        'Null' => true,
        'Object' => true,
        'Parent' => true,
        'Print' => true,
        'Private' => true,
        'Protected' => true,
        'Public' => true,
        'Readonly' => true,
        'Require' => true,
        'Return' => true,
        'Static' => true,
        'String' => true,
        'Switch' => true,
        'Throw' => true,
        'Trait' => true,
        'Try' => true,
        'Unset' => true,
        'Use' => true,
        'Var' => true,
        'Void' => true,
        'While' => true,
        'Xor' => true,
        'Yield' => true,
    ];

    /**
     * @var array<string, string>
     */
    private array $namespaceCases = [];

    /**
     * @var array<string, string>
     */
    private array $folders = [];

    /**
     * @var array<string, string>
     */
    private array $typeClasses = [];

    /**
     * @var array<string, string>
     */
    private array $enumClasses = [];

    /**
     * @var array<string, string>
     */
    private array $rootClasses = [];

    /**
     * @var array<string, string>
     */
    private array $usedFqcns = [];

    private readonly NameConverter $names;

    /**
     * @param list<TypeDefinition> $types
     * @param list<\MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement> $roots
     */
    public function __construct(
        private readonly GenerationConfig $config,
        private readonly DiagnosticBag $diagnostics,
        array $types,
        array $roots,
    ) {
        $this->names = new NameConverter($config->stripTypePrefixes);

        $this->buildNamespaceMap($types, $roots);
        $this->assignTypeClasses($types);
        $this->assignEnumClasses($types);
        $this->assignRootClasses($roots);
    }

    public function names(): NameConverter
    {
        return $this->names;
    }

    public function namespacesClass(): string
    {
        return $this->config->modelNamespace . '\\' . $this->config->namespaceEnum;
    }

    public function manifestClass(): string
    {
        return $this->config->modelNamespace . '\\Manifest';
    }

    public function namespaceCase(string $namespaceUri): string
    {
        return $this->namespaceCases[$namespaceUri] ?? $this->deriveNamespaceCase($namespaceUri);
    }

    /**
     * @return array<string, string> namespace URI => enum case, sorted by case name
     */
    public function namespaces(): array
    {
        $namespaces = $this->namespaceCases;
        asort($namespaces, SORT_STRING);

        return $namespaces;
    }

    public function folder(string $namespaceUri): string
    {
        return $this->folders[$namespaceUri] ?? $this->deriveFolder($namespaceUri);
    }

    public function classFor(TypeDefinition|QName|string $type): ?string
    {
        $key = $type instanceof TypeDefinition
            ? $type->key()
            : ($type instanceof QName ? $type->key() : $type);

        return $this->typeClasses[$key] ?? null;
    }

    public function enumClassFor(TypeDefinition $type): ?string
    {
        return $this->enumClasses[$type->key()] ?? null;
    }

    public function rootClassFor(string $rootKey): ?string
    {
        return $this->rootClasses[$rootKey] ?? null;
    }

    public function classFqcn(string $folder, string $className): string
    {
        $parts = [$this->config->modelNamespace];

        if ($this->config->versionFolder !== '') {
            $parts[] = $this->config->versionFolder;
        }

        if ($folder !== '') {
            $parts[] = str_replace('/', '\\', trim($folder, '/'));
        }

        $parts[] = $className;

        return implode('\\', array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    public function enumFqcn(string $className): string
    {
        return $this->config->enumNamespace . '\\' . $className;
    }

    public function isAbstract(ComplexTypeDefinition $type, bool $materialize): bool
    {
        if (!$type->abstract) {
            return false;
        }

        return !$materialize;
    }

    /**
     * @param list<TypeDefinition> $types
     * @param list<\MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement> $roots
     */
    private function buildNamespaceMap(array $types, array $roots): void
    {
        $uris = [];

        foreach ($types as $type) {
            $uris[$type->name->namespace] = true;
        }

        foreach ($roots as $root) {
            $uris[$root->name->namespace] = true;
        }

        ksort($uris, SORT_STRING);

        $usedCases = [];
        $usedPrefixes = [];

        foreach (array_keys($uris) as $uri) {
            $case = $this->config->prefixMap[$uri] ?? $this->deriveNamespaceCase($uri);
            $case = $this->sanitizeCaseName($case);
            $base = $case;
            $suffix = 2;

            while (isset($usedCases[$case]) && $usedCases[$case] !== $uri) {
                $case = $base . '_' . $suffix;
                $suffix++;
            }

            // The serializer derives XML prefixes from the last underscore
            // segment of the enum case name. Keep those prefixes unique so two
            // namespaces cannot silently share one prefix.
            $prefix = $this->casePrefix($case);
            $suffix = 2;

            while (isset($usedPrefixes[$prefix])) {
                $case .= (string) $suffix;
                $prefix = $this->casePrefix($case);
                $suffix++;
            }

            $usedCases[$case] = $uri;
            $usedPrefixes[$prefix] = $uri;
            $this->namespaceCases[$uri] = $case;
            $this->folders[$uri] = $this->config->folderMap[$uri] ?? $this->deriveFolder($uri);
        }
    }

    private function casePrefix(string $case): string
    {
        $position = strrpos($case, '_');

        return $position === false ? $case : substr($case, $position + 1);
    }

    /**
     * @param list<TypeDefinition> $types
     */
    private function assignTypeClasses(array $types): void
    {
        usort($types, static fn (TypeDefinition $a, TypeDefinition $b): int => $a->key() <=> $b->key());

        foreach ($types as $type) {
            $folder = $this->folder($type->name->namespace);
            $base = $this->ensureClassIdentifier($this->names->className($type->name->localName));
            $className = $base;
            $suffix = 2;

            while (true) {
                $fqcn = $this->classFqcn($folder, $className);

                if (!isset($this->usedFqcns[$fqcn])) {
                    break;
                }

                $className = $base . $suffix;
                $suffix++;
            }

            $this->usedFqcns[$fqcn] = $type->key();
            $this->typeClasses[$type->key()] = $fqcn;
        }
    }

    /**
     * @param list<TypeDefinition> $types
     */
    private function assignEnumClasses(array $types): void
    {
        $enumTypes = array_values(array_filter(
            $types,
            static fn (TypeDefinition $type): bool => ($type instanceof SimpleTypeDefinition
                    || ($type instanceof ComplexTypeDefinition && $type->simpleContent))
                && $type->enumerationFacets() !== [],
        ));

        usort($enumTypes, static fn (TypeDefinition $a, TypeDefinition $b): int => $a->key() <=> $b->key());

        foreach ($enumTypes as $type) {
            $base = $this->ensureClassIdentifier($this->names->className($type->name->localName));
            $className = $base;
            $suffix = 2;

            while (true) {
                $fqcn = $this->enumFqcn($className);

                if (!isset($this->usedFqcns[$fqcn])) {
                    break;
                }

                $className = $base . '_' . $suffix;
                $suffix++;
            }

            $this->usedFqcns[$fqcn] = $type->key();
            $this->enumClasses[$type->key()] = $fqcn;
        }
    }

    /**
     * @param list<\MMNewmedia\XsdDtoSerializer\SchemaModel\GlobalElement> $roots
     */
    private function assignRootClasses(array $roots): void
    {
        usort($roots, static fn ($a, $b): int => $a->key() <=> $b->key());

        foreach ($roots as $root) {
            $folder = $this->folder($root->name->namespace);
            $base = $this->ensureClassIdentifier(ucfirst($this->names->className($root->name->localName)));
            $className = $base;
            $suffix = 2;

            while (true) {
                $fqcn = $this->classFqcn($folder, $className);

                if (!isset($this->usedFqcns[$fqcn])) {
                    break;
                }

                if ($className === $base) {
                    $className = $base . 'Root';
                } else {
                    $className = $base . 'Root' . $suffix;
                    $suffix++;
                }
            }

            $this->usedFqcns[$fqcn] = $root->key();
            $this->rootClasses[$root->key()] = $fqcn;
        }
    }

    private function deriveNamespaceCase(string $uri): string
    {
        $suffix = $this->namespaceSuffix($uri);

        if ($suffix === '') {
            return 'DEFAULT';
        }

        $case = preg_replace('/[^A-Za-z0-9]+/', '_', $suffix) ?? '';
        $case = strtoupper(trim($case, '_'));

        return $case === '' ? 'NS' : $case;
    }

    private function deriveFolder(string $uri): string
    {
        $suffix = $this->namespaceSuffix($uri);

        if ($suffix === '') {
            return '';
        }

        $segments = preg_split('#[\/:\-]+#', $suffix) ?: [];
        $folder = [];

        foreach ($segments as $segment) {
            $segment = preg_replace('/[^A-Za-z0-9_]/', '', $segment) ?? '';

            if ($segment === '') {
                continue;
            }

            $folder[] = ucfirst(strtolower($segment));
        }

        return implode('/', $folder);
    }

    private function namespaceSuffix(string $uri): string
    {
        $base = rtrim($this->config->namespaceUriBase, '/');

        if ($base !== '' && str_starts_with($uri, $base)) {
            return trim(substr($uri, strlen($base)), '/');
        }

        $path = parse_url($uri, PHP_URL_PATH);

        if (is_string($path) && $path !== '') {
            if (str_starts_with($uri, 'urn:')) {
                $segments = explode(':', $path);

                return implode(':', array_slice($segments, -2));
            }

            return trim($path, '/');
        }

        return '';
    }

    private function sanitizeCaseName(string $case): string
    {
        $case = preg_replace('/[^A-Za-z0-9_]/', '_', $case) ?? '';
        $case = strtoupper(trim($case, '_'));

        if ($case === '') {
            $case = 'NS';
        }

        if (ctype_digit($case[0])) {
            $case = 'NS_' . $case;
        }

        return $case;
    }

    private function ensureClassIdentifier(string $name): string
    {
        if ($name === '') {
            return 'AnonymousType';
        }

        if (isset(self::RESERVED_CLASS_NAMES[$name])) {
            return 'Type' . $name;
        }

        if (ctype_digit($name[0])) {
            return 'Type' . $name;
        }

        return $name;
    }
}
