# xsd-dto-serializer

A build-time **XSD → PHP DTO code generator** for
[`mmnewmedia/dto-xml-serializer`](https://packagist.org/packages/mmnewmedia/dto-xml-serializer).

The generated classes use the XSD attributes understood by `XmlDtoSerializer` and
`JsonDtoSerializer`, so the resulting model can be:

- serialized to XML with `XmlDtoSerializer`,
- serialized to and restored from JSON with `JsonDtoSerializer`.

The generator does not map XML to DTOs at runtime. XML → DTO is still the serializer's
responsibility; at the time of writing `XmlDtoSerializer::xmlToDto()` is not implemented.
Generated DTOs are therefore **XML-writable and JSON-round-trippable** for the schema
constructs the generator supports.

The generator is schema-set agnostic: it contains no built-in vendor namespaces, type
prefixes, example schemas or definition-provider dependencies. It can optionally run a
generate-time XML validation self-check (`validate: true` / `--validate`), which builds
minimal sample DTOs, serializes them with `XmlDtoSerializer`, and validates the result
against the source XSD. It does not execute Schematron rules; run those checks separately
when conformance matters.

## Requirements

- PHP 8.4 or newer
- `ext-dom`, `ext-json`, `ext-libxml`, `ext-mbstring`
- [Composer](https://getcomposer.org/)
- `nikic/php-parser` v5 and `mmnewmedia/dto-xml-serializer` (installed automatically)

## Installation

```bash
composer require mmnewmedia/xsd-dto-serializer
```

For local development:

```bash
git clone <repository> xsd-dto-serializer
cd xsd-dto-serializer
composer install
```

## Quick start

Create a configuration file, for example `my-model.php`:

```php
<?php

declare(strict_types=1);

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;

return new GenerationConfig(
    sources: [
        __DIR__ . '/schema/*.xsd',
    ],
    outputDir: __DIR__ . '/build/model',
    roots: '*',
    modelNamespace: 'App\\Dto',
    versionFolder: 'V1_0',
    enumNamespace: 'App\\Dto\\Enum',
    namespaceEnum: 'Namespaces',
    reportPath: __DIR__ . '/build/model-report.json',
    schemaSetName: 'My API',
);
```

Generate the model:

```bash
php vendor/bin/xsd-dto generate --config=my-model.php
```

Or run the binary directly from this repository:

```bash
php bin/xsd-dto generate --config=my-model.php
```

Typical output:

```text
Loaded 12 schema document(s).
Types: 80 (44 complex, 30 simple, 6 simple-content); enums: 18; roots: 15.
Generated 101 file(s) in 9 folder(s).
Output: /path/to/build/model
Diagnostics: 0 error(s), 0 warning(s), 0 info.
Validation: 15 checked, 15 valid, 0 invalid, 0 error(s), 0 skipped.
Report: /path/to/build/model-report.json
```

The `Validation:` line is printed only when `validate` is enabled.

### Autoloading generated code

Generated paths omit the first segment of the model namespace (and of the enum namespace
when both share that first segment). For example, `App\Dto\V1_0\Order` is written to
`<outputDir>/Dto/V1_0/Order.php`.

Add a matching PSR-4 rule to the consuming project:

```json
{
  "autoload": {
    "psr-4": {
      "App\\": "build/model/"
    }
  }
}
```

Alternatively map the full model prefix:

```json
{
  "autoload": {
    "psr-4": {
      "App\\Dto\\": "build/model/Dto/"
    }
  }
}
```

Run `composer dump-autoload` afterwards.

## CLI

```text
Usage: xsd-dto <command> [options]

Commands:
  generate    Generate PHP DTOs from XSD schemas
  help        Show this help message

Options for generate:
  -c, --config <file>    Path to configuration file (returns array or GenerationConfig)
  -o, --output <dir>     Output directory
      --report <file>    Write diagnostics report JSON
      --strict           Fail on warnings
      --validate         Validate sample XML against the source XSD
      --no-validate      Disable validation even if enabled in config
      --source <pattern> XSD source pattern (can be repeated)
```

CLI options override the corresponding configuration values. `--source` may be repeated
and replaces the configured source list.

Exit codes:

| Code | Meaning |
| --- | --- |
| `0` | Generation succeeded |
| `1` | Generation failed, XML validation failed, or warnings occurred in strict mode |
| `2` | Invalid CLI usage or invalid configuration |

The generator writes or overwrites files. It does **not** delete stale files from a previous
run; clean the output directory when the schema shape changes significantly.

### Programmatic usage

```php
use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Generator;

$config = new GenerationConfig(
    sources: [__DIR__ . '/schema/*.xsd'],
    outputDir: __DIR__ . '/build/model',
    reportPath: __DIR__ . '/build/model-report.json',
);

$exitCode = (new Generator($config))->run();
```

Set `validate: true` in the configuration or pass `--validate` to run the validation
self-check described below.

### Programmatic validation

The validation primitives are public and can be reused independently of generation:

```php
use MMNewmedia\Serializer\XmlDtoSerializer;
use MMNewmedia\XsdDtoSerializer\Validation\DtoXmlValidator;
use MMNewmedia\XsdDtoSerializer\Validation\XmlSchemaValidator;

// Validate an XML string against a schema file.
$result = (new XmlSchemaValidator())->validate($xml, __DIR__ . '/schema/order.xsd');

// Or serialize a generated DTO first. Configure the serializer the same way as
// the application normally does, including the generated namespaces enum.
$serializer = new XmlDtoSerializer();
$serializer->setNamespaces(App\Dto\Namespaces::class);
$serializer->setUsePropertyNamespaces(true);

$result = (new DtoXmlValidator($serializer))->validate($order, __DIR__ . '/schema/order.xsd');

if (!$result->valid) {
    foreach ($result->messages() as $message) {
        echo $message, PHP_EOL;
    }
}
```

`ValidationResult` exposes `valid`, `issues` (with line and column where available),
`messages()`, and the serialized `xml`. `DtoXmlValidator` does not catch serializer
exceptions; callers that treat those as validation failures should catch them.

## Configuration

A configuration file may return either an array or a `GenerationConfig` instance.

| Option | Type | Default | Description |
| --- | --- | --- | --- |
| `sources` | `list<string>` | `[]` | XSD file paths or glob patterns. Braces are supported. Local `xsd:include`/`xsd:import` references are followed. |
| `outputDir` | `string` | `build/generated` | Root directory for generated PHP files. |
| `roots` | `'*'` or `list<string>` | `'*'` | `*` selects every global element. Otherwise use `namespace#localName` entries. |
| `modelNamespace` | `string` | `MMNewmedia\Model` | Base namespace for DTO classes. |
| `versionFolder` | `string` | `V1_0` | Folder inserted below `modelNamespace`; set to `''` to omit it. |
| `enumNamespace` | `string` | `MMNewmedia\Enum` | Namespace for shared string-backed enums. |
| `namespaceEnum` | `string` | `Namespaces` | Class name of the generated namespace enum. |
| `prefixMap` | `array<string, string>` | `[]` | Namespace URI → enum case name. Also controls the XML prefix derived by the serializer. |
| `folderMap` | `array<string, string>` | `[]` | Namespace URI → relative model folder. Overrides folder derivation. |
| `stripTypePrefixes` | `list<string>` | `[]` | Prefixes removed from XSD type names when creating class names. Set this explicitly for schema sets that use prefixes such as `ST_` or `CT_`. |
| `abstractTypes` | `string` | `materialize-when-used` | `materialize-when-used`, `materialize-all`, or `preserve`. See below. |
| `immutable` | `bool` | `true` | Emit `readonly` complex classes. A complex class that is extended is not `final`. |
| `strict` | `bool` | `false` | Treat warnings as errors. |
| `reportPath` | `?string` | `null` | Write a JSON report to this path. |
| `namespaceUriBase` | `string` | `''` | Optional URI prefix used to derive namespace cases and folders from the URI suffix. When empty, the URI path or URN suffix is used. |
| `schemaSetName` | `string` | `XSD schema set` | Label stored in the report. |
| `validate` | `bool` | `false` | Enable generate-time XML validation of generated root DTOs against the source XSD. |
| `excludedNamespaces` | `list<string>` | `[]` | Namespace URIs whose global elements and types are not generated. `http://www.w3.org/2001/XMLSchema` is always excluded implicitly. |
| `skipExcludedRequired` | `bool` | `false` | Skip required elements that reference excluded namespaces without asking. When `false`, the CLI asks once per property; non-interactive runs fail instead. |

The defaults deliberately contain no schema-set or vendor assumptions. Configure
`namespaceUriBase`, `prefixMap`, `folderMap` and `stripTypePrefixes` for the schema set you
are generating.

### Namespace cases and folders

For a namespace URI, the generator uses the part after `namespaceUriBase` (or the URI path)
to derive an uppercase enum case and a folder path. With
`namespaceUriBase: 'http://example.com/ns/'`, the URI `http://example.com/ns/sales/order`
yields the case `SALES_ORDER` and the folder `Sales/Order`.

Use `prefixMap` when the derived case is not suitable, and `folderMap` when the default
folder layout is not desired.

`XmlDtoSerializer` derives each XML prefix from the substring after the **last underscore**
of the namespace enum case. Keep cases unique after that point. For hierarchical namespaces,
prefer cases without underscores (`SALESORDER`) over `SALES_ORDER` when another namespace
could also end in `_ORDER`; otherwise two namespaces can collapse to the same XML prefix.

### Excluded namespaces

Some schema sets contain namespaces whose definitions are only needed for
documentation or annotation purposes. Configure `excludedNamespaces` to keep them
out of the generated model:

```php
return new GenerationConfig(
    sources: [__DIR__ . '/schema/*.xsd'],
    outputDir: __DIR__ . '/build/model',
    excludedNamespaces: [
        'urn:un:unece:uncefact:documentation:2',
    ],
    skipExcludedRequired: false,
);
```

`http://www.w3.org/2001/XMLSchema` is always excluded implicitly. Global elements
and types from excluded namespaces do not become DTOs, do not appear in the
namespace enum, and are not added to the manifest. Optional elements that
reference an excluded type are skipped and listed in the generated class PHPDoc.

Required elements (`minOccurs="1"`) are handled by `skipExcludedRequired`:

- `true`: the element is skipped without a prompt.
- `false` (default): the CLI asks once per property whether it should be
  implemented as `xsd:string` / PHP `string`. The excluded type itself is still
  not generated. Answering `no` omits the property and lists it in the PHPDoc;
  answering `yes` lists it in a separate `Als xsd:string implementierte Elemente`
  paragraph. When the CLI is not interactive, generation fails with a clear
  error; set `skipExcludedRequired: true` for unattended builds.

Example PHPDoc for omitted elements:

```php
/**
 * Rechnung.
 *
 * Nicht implementierte Elemente (ausgeschlossene Namespaces):
 * {urn:un:unece:uncefact:documentation:2}Label,
 * {urn:un:unece:uncefact:documentation:2}Description
 */
```

Roots containing omitted elements or `xsd:string` fallbacks are skipped by
generate-time XML validation, because the generated DTO is intentionally no
longer a strict representation of the source schema.

### Abstract types

| Value | Behaviour |
| --- | --- |
| `materialize-when-used` | Abstract XSD complex types stay abstract unless they are used directly as an element type; then a concrete materialized class is generated. |
| `materialize-all` | Every abstract complex type is materialized when emitted. |
| `preserve` | Abstract complex types remain abstract. |

### XML validation

Set `validate: true` in the configuration or pass `--validate` to enable the
generate-time self-check. `--no-validate` disables it for a single run, even when the
configuration enables it.

After the generated files have been written, the generator:

1. builds a minimal sample DTO for every selected root element,
2. serializes the sample with `XmlDtoSerializer`,
3. validates the resulting XML against the source XSD document that declares the global
   element.

Sample values honor fixed values, defaults, enumerations, and the supported numeric and
string facets. Validation runs only when generation produced no errors and at least one
file was written. A schema-invalid sample is a real error (`validation-invalid`), and the
run exits with code `1`; serialization failures are reported as `validation-error`.

Some roots cannot be sampled reliably. Simple and simple-content roots, abstract roots,
roots that need a concrete subtype that cannot be materialized, types that require
`xsd:any` wildcards, and types affected by unsupported `xsd:group` references are skipped
with a `validation-skipped` warning instead of being reported as invalid. The report
records a `validation` section with per-root statuses (`valid`, `invalid`, `skipped`, or
`error`) and the validator issues. Validation is a self-check, not a replacement for full
conformance testing or Schematron validation.

## Generated model

The bundled demo uses `modelNamespace: App\Dto` and `enumNamespace: App\Enum`. Its output
looks like:

```text
<outputDir>/
├── Dto/
│   ├── Manifest.php
│   ├── Namespaces.php
│   └── V1_0/
│       └── Order/
│           ├── Code.php
│           ├── Document.php
│           ├── Line.php
│           ├── Order.php
│           ├── OrderRoot.php
│           └── ...
└── Enum/
    └── Status.php
```

### `Namespaces`

A string-backed enum of every namespace URI used by the generated model:

```php
enum Namespaces: string
{
    case ORDER = 'http://example.com/ns/order';
}
```

Pass it to `XmlDtoSerializer::setNamespaces()`.

### `Manifest`

Lists every generated root wrapper:

```php
final class Manifest
{
    /**
     * @return array<string, class-string>
     */
    public static function rootClasses(): array;

    /**
     * @return array<string, array<string, class-string>>
     */
    public static function rootClassesByNamespace(): array;
}
```

`rootClasses()` is keyed by root local name. If several roots share a local name, the first
one keeps the plain local-name key and every occurrence also gets a
`NAMESPACE_CASE:localName` alias, so all roots stay addressable. `rootClassesByNamespace()`
groups every root by namespace URI.

Use `Manifest::rootClasses()` as the JSON serializer's root map.

### Complex types

Complex types with element content are emitted as readonly classes. XSD complex-content
extension becomes PHP inheritance:

```php
#[Xsd\ComplexType(name: 'CT_Order')]
#[Xsd\Extension(base: Document::class)]
#[Xsd\Schema(targetNamespace: Namespaces::ORDER, xmlns: Namespaces::ORDER)]
readonly class Order extends Document
{
    public function __construct(
        DateTimeImmutable $createdAt,
        #[Xsd\Element(namespace: Namespaces::ORDER, name: 'Number', type: Code::class)]
        #[Xsd\Sequence(position: 2)]
        public Code $number,
        #[Xsd\Element(namespace: Namespaces::ORDER, name: 'Status', type: Status::class)]
        #[Xsd\Sequence(position: 3)]
        public Status $status,
        #[Xsd\Element(namespace: Namespaces::ORDER, name: 'Line', type: Line::class, maxOccurs: PHP_INT_MAX)]
        #[Xsd\Sequence(position: 4)]
        public SplObjectStorage $line,
        #[Xsd\Element(namespace: Namespaces::ORDER, name: 'Note', type: 'xsd:string', minOccurs: 0)]
        #[Xsd\Sequence(position: 5)]
        public ?string $note = null
    ) {
        parent::__construct(createdAt: $createdAt);
    }
}
```

Constructor rules:

- required elements come first, followed by optional and nillable elements,
- required complex elements are non-nullable and have no default,
- optional or nillable elements use `?Type $name = null`,
- repeated elements use `SplObjectStorage` and `maxOccurs: PHP_INT_MAX`,
- collections default to `new SplObjectStorage()`,
- inherited elements are repeated as non-promoted parameters and forwarded to the parent,
- classes that add no own elements emit no constructor.

Every element property receives both `#[Xsd\Element]` and `#[Xsd\Sequence(position: n)]`.
The serializer only serializes properties carrying `#[Sequence]`.

### Simple types and simple content

Non-enumerated simple types become non-readonly value objects:

```php
#[Xsd\SimpleType(name: 'ST_Code')]
#[Xsd\Restriction(base: 'xsd:string')]
#[Xsd\MinLength(value: 1)]
#[Xsd\MaxLength(value: 32)]
final class Code implements ValueableInterface
{
    use ValueableTrait;
}
```

Simple-content types use `#[Xsd\SimpleContent]` with `#[Xsd\Extension]` or
`#[Xsd\Restriction]`.

Enumerated simple types additionally reference a shared enum:

```php
#[Xsd\SimpleType(name: 'ST_Status')]
#[Xsd\Restriction(base: 'xsd:string')]
#[Xsd\Enumeration(enum: Status2::class, base: 'xsd:string', name: 'ST_Status')]
final class Status implements ValueableInterface
{
    use ValueableTrait;
}
```

The backing enum is generated in `enumNamespace`. If its name collides with the value-object
class name, the import is aliased.

Enum case names are derived from the enumeration value. Values containing no alphabetic
characters fall back to their XSD documentation, transliterated to an enum case (for example
`0` + “no salutation” → `NO_SALUTATION`). A value that cannot form a valid case — empty,
starting with a digit, or reserved — is prefixed with `VALUE_`.

### Root elements

Each selected global element gets a root wrapper in its namespace folder. If the element
name collides with an existing type class, the wrapper gets a `Root` suffix:

```php
#[Xsd\RootElement(namespace: Namespaces::ORDER, name: 'order')]
#[Xsd\Schema(targetNamespace: Namespaces::ORDER, xmlns: Namespaces::ORDER)]
final readonly class OrderRoot extends Order
{
}
```

When a root wraps a named complex type, the wrapper extends that type, so the type is
emitted non-final. Anonymous root types declare their members directly. All root wrappers
are listed in `Manifest`.

## Runtime usage

### JSON round-trip

```php
use App\Dto\Manifest;
use MMNewmedia\Serializer\JsonDtoSerializer;

$serializer = new JsonDtoSerializer(Manifest::rootClasses());

$json = $serializer->serialize($dto);
$restored = $serializer->unserialize($json);
```

The serializer ignores `null` values and then requires all non-optional constructor
arguments. Optional elements must therefore really be nullable with a default.

### XML serialization

```php
use App\Dto\Namespaces;
use MMNewmedia\Serializer\XmlDtoSerializer;

$serializer = new XmlDtoSerializer();
$serializer->setNamespaces(Namespaces::class);
$serializer->setUsePropertyNamespaces(true);

$xml = $serializer->serialize($dto);
```

`#[Xsd\Schema]` is not inherited, so every generated element-content complex class and root
class carries it.

### Value objects

Value objects store scalar values, not enum instances:

```php
$currency = new Currency();
$currency->setValue('EUR');
```

For an enum-backed value object, pass the enum's backing value:

```php
$currency->setValue(CurrencyCode::EUR->value);
```

`XmlDtoSerializer` does not serialize a native `BackedEnum` used directly as an element
value. Always wrap it in the generated value object.

### Collections

Repeated elements are `SplObjectStorage` instances:

```php
$lines = new SplObjectStorage();
$lines->attach(new Line(/* ... */));

$order = new Order(lines: $lines);
```

## Diagnostics and conformance

Diagnostics are printed to stderr and written to the report. Severity levels are `error`,
`warning`, and `info`. Generation fails on errors. Warnings are informational unless
`strict: true` or `--strict` is used.

The JSON report contains:

```text
generator   generator name and schema-set label
summary     document, type, enum, root, file, folder, and written counts
diagnostics counts and individual items
config      effective configuration
roots       selected root elements and generated classes
files       generated files and their kinds
validation  per-root XML validation results (only when validation is enabled)
```

### Supported model mapping

The generator emits serializer metadata for:

- complex and simple content, extension and restriction bases,
- element declarations, element references, and anonymous element types,
- attributes and referenced attribute groups,
- sequences, `xsd:choice`, and `xsd:all` group metadata,
- `xsd:list` and `xsd:union` declarations,
- element `minOccurs` and `maxOccurs`,
- the facets `enumeration`, `pattern`, `minLength`, `maxLength`, `minInclusive`,
  `maxInclusive`, `minExclusive`, `maxExclusive`, `fractionDigits`, `totalDigits`, and
  `whiteSpace`.

### Limitations and approximations

The generator does not provide a full XSD conformance layer. The remaining approximations
are:

- `xsd:group` references are not expanded (`unsupported-group`).
- `xsd:any` and `xsd:anyAttribute` are collected but no serializer metadata is emitted for
  them; this currently produces no diagnostic.
- `substitutionGroup` is metadata-only. When an abstract element type is materialized, the
  generator chooses a concrete descendant and emits `#[Xsd\XsiType]` for that slot. This is
  a generator choice, not substitution-group expansion.
- `nillable` affects constructor optionality, but `xsi:nil` is not emitted.
- `xsd:length` has no matching serializer attribute and is omitted
  (`facet-without-attribute`).
- `xsd:assertion` is omitted (`unsupported-facet`).
- Complex-content restriction is flattened (`complex-content-restriction`).
- Extension of simple-content or simple types is approximated
  (`extends-simple-content-unsupported`, `extends-simple-type-unsupported`).
- Foreign types such as `mime:base64Binary` fall back to `xsd:string`
  (`foreign-type-approximated`).
- Repeated scalar elements are approximated because the runtime serializer expects objects
  in collections (`scalar-collection-approximated`).
- Simple and simple-content roots cannot be serialized by the runtime serializer
  (`simple-root-unsupported`).
- Duplicate root local names keep the first local-name key and additionally get
  `NAMESPACE_CASE:localName` aliases in `Manifest::rootClasses()`.

`xsd:choice`, `xsd:all`, `xsd:list` and `xsd:union` are represented as serializer metadata.
PHP constructors alone cannot enforce every schema-level constraint; the serializer's
runtime validators enforce choice cardinality, list items and union members where those
validators apply.

Inspect the report's `diagnostics.items` for the complete list and source locations. The
diagnostic list is not exhaustive: silently ignored constructs such as `xsd:any` and
`xsd:anyAttribute` do not currently emit a warning.

The optional XML validation described above checks generated samples against the source
XSD, so it can surface limitations in the runtime serializer itself. The generator does
not execute Schematron rules; validate those separately when conformance matters.

## Demo example

The repository includes a self-contained synthetic demo under `examples/demo/`:

```text
examples/demo/
├── schema/
│   └── order.xsd
└── xsd-dto.php
```

The demo uses only project-owned definitions and `http://example.com/ns/...` namespaces. It
is not tied to any external definition provider.

Generate it with:

```bash
php bin/xsd-dto generate --config=examples/demo/xsd-dto.php
```

Output is written to `build/demo`. The demo is covered by
`tests/Integration/DemoExampleTest.php`.

## Development

```bash
composer install
composer test
composer analyse

# Optional smoke test against an external schema set:
XSD_DTO_EXTERNAL_CONFIG=/path/to/generator-config.php \
  composer test -- --filter ExternalSchemaGenerationTest
```

`composer analyse` runs [Psalm](https://psalm.dev/) at error level 1 across `src/`, `tests/`,
the CLI entry point, and the demo configuration. `vendor/`, generated output in `build/`,
and the runtime-generated golden fixtures are excluded.

The test suite covers:

- configuration parsing, defaults, overrides, and validation,
- name conversion and enum-case fallback,
- end-to-end fixture generation into a temporary directory,
- golden snapshots for representative generated files,
- generated file tree, syntax, attributes, and constructor invariants,
- depth-three extension chains, required-first constructor ordering, and collection
  properties,
- abstract-type policy and cross-namespace import aliasing,
- root wrappers, anonymous roots, `Root` collision suffixes, and manifest mappings,
- reachability pruning, report contents, and strict-mode failure,
- JSON round-trip and XML serialization of generated roots,
- namespace-prefix uniqueness and deterministic output,
- the bundled synthetic demo,
- an optional external-schema smoke test controlled by `XSD_DTO_EXTERNAL_CONFIG`.

Fixtures live in `tests/Fixtures/Schema` (M1 at the top level, advanced slices in `M2/` and
`M3/`); golden snapshots live in `tests/Fixtures/Golden`.

## License

MIT
