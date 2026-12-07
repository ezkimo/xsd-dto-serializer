<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use DOMDocument;
use DOMXPath;
use MMNewmedia\Serializer\JsonDtoSerializer;
use MMNewmedia\Serializer\XmlDtoSerializer;
use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Generator;
use MMNewmedia\XsdDtoSerializer\Tests\Support\GenerationTestCase;
use ReflectionProperty;

final class RootGenerationTest extends GenerationTestCase
{
    private const MODEL_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\M3';
    private const ENUM_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\M3Enum';

    private static string $outputDir;

    private static string $summary;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$outputDir = self::temporaryDirectory();

        ob_start();
        $exit = (new Generator(self::fixtureConfig(self::$outputDir)))->run();
        self::$summary = (string) ob_get_clean();

        self::assertSame(0, $exit, 'M3 fixture generation failed.');

        self::registerGeneratedAutoloader(self::$outputDir);
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::removeDirectory(self::$outputDir);
    }

    public function testSummaryAndPrunedFileTree(): void
    {
        self::assertStringContainsString('Loaded 1 schema document(s).', self::$summary);
        self::assertStringContainsString('Types: 2 (2 complex, 0 simple, 0 simple-content); enums: 0; roots: 3.', self::$summary);
        self::assertStringContainsString('Generated 7 file(s) in 2 folder(s).', self::$summary);
        self::assertStringContainsString('Diagnostics: 0 error(s), 0 warning(s), 0 info.', self::$summary);

        $files = self::generatedPhpFiles(self::$outputDir);

        self::assertSame([
            'XsdDtoSerializer/Tests/Generated/M3/Manifest.php',
            'XsdDtoSerializer/Tests/Generated/M3/Namespaces.php',
            'XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/Anonymous.php',
            'XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/Reachable.php',
            'XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/ReachableRoot.php',
            'XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/Thing.php',
            'XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/ThingRoot.php',
        ], $files);

        foreach ($files as $file) {
            self::assertStringNotContainsString('Orphan', $file, 'Unreachable types must be pruned.');
        }
    }

    public function testGeneratedFilesMatchGoldenSnapshots(): void
    {
        $goldenDir = dirname(__DIR__) . '/Fixtures/Golden/M3';

        $files = [
            'Anonymous.php' => 'XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/Anonymous.php',
            'ReachableRoot.php' => 'XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/ReachableRoot.php',
            'ThingRoot.php' => 'XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/ThingRoot.php',
            'Manifest.php' => 'XsdDtoSerializer/Tests/Generated/M3/Manifest.php',
        ];

        foreach ($files as $goldenFile => $generatedPath) {
            self::assertSame(
                file_get_contents($goldenDir . '/' . $goldenFile),
                file_get_contents(self::$outputDir . '/' . $generatedPath),
                sprintf('Generated file "%s" differs from golden snapshot "%s".', $generatedPath, $goldenFile),
            );
        }
    }

    /**
     * @psalm-suppress ArgumentTypeCoercion The generated classes are runtime-only.
     */
    public function testRootElementsCarryRootElementAndSchemaAttributes(): void
    {
        $cases = [
            self::MODEL_NAMESPACE . '\\V1_0\\Core\\Anonymous' => 'anonymous',
            self::MODEL_NAMESPACE . '\\V1_0\\Core\\ReachableRoot' => 'reachable',
            self::MODEL_NAMESPACE . '\\V1_0\\Core\\ThingRoot' => 'thing',
        ];

        foreach ($cases as $class => $localName) {
            $reflection = new \ReflectionClass($class);

            $rootElement = $reflection->getAttributes(\MMNewmedia\Xsd\RootElement::class)[0] ?? null;
            self::assertNotNull($rootElement, sprintf('Root element attribute missing on "%s".', $class));

            $namespace = $rootElement->getArguments()['namespace'] ?? null;
            self::assertInstanceOf(\BackedEnum::class, $namespace);
            self::assertSame('http://example.com/ns/m3/core', $namespace->value);
            self::assertSame($localName, $rootElement->getArguments()['name'] ?? null);

            $schema = $reflection->getAttributes(\MMNewmedia\Xsd\Schema::class)[0] ?? null;
            self::assertNotNull($schema, sprintf('Schema attribute missing on "%s".', $class));
        }
    }

    /**
     * @psalm-suppress TypeDoesNotContainType The generated classes are runtime-only.
     */
    public function testRootClassNameCollisionUsesRootSuffix(): void
    {
        $reachable = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Reachable';
        $reachableRoot = self::MODEL_NAMESPACE . '\\V1_0\\Core\\ReachableRoot';
        $thing = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Thing';
        $thingRoot = self::MODEL_NAMESPACE . '\\V1_0\\Core\\ThingRoot';

        self::assertTrue(class_exists($reachableRoot));
        self::assertTrue(class_exists($thingRoot));
        self::assertSame($reachable, get_parent_class($reachableRoot));
        self::assertSame($thing, get_parent_class($thingRoot));
        self::assertFalse(class_exists(self::MODEL_NAMESPACE . '\\V1_0\\Core\\Reachable2'));
    }

    /**
     * @psalm-suppress ArgumentTypeCoercion The generated classes are runtime-only.
     */
    public function testAnonymousRootReceivesOwnConstructorProperties(): void
    {
        $anonymous = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Anonymous';
        $reachable = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Reachable';

        $reflection = new \ReflectionClass($anonymous);
        self::assertFalse($reflection->getParentClass());

        $constructor = $reflection->getConstructor();
        self::assertNotNull($constructor);

        $parameters = [];

        foreach ($constructor->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        self::assertSame(['inner', 'flag'], array_keys($parameters));

        $innerType = $parameters['inner']->getType();
        self::assertInstanceOf(\ReflectionNamedType::class, $innerType);
        self::assertSame($reachable, $innerType->getName());

        self::assertSame('?bool', (string) $parameters['flag']->getType());
        self::assertTrue($parameters['flag']->allowsNull());
        self::assertNull($parameters['flag']->getDefaultValue());
    }

    /**
     * @psalm-suppress ArgumentTypeCoercion The generated classes are runtime-only.
     */
    public function testAttributePropertiesCarrySerializerAttributes(): void
    {
        $reachable = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Reachable';
        $property = new ReflectionProperty($reachable, 'lang');
        $attributes = $property->getAttributes(\MMNewmedia\Xsd\Attribute::class);

        self::assertCount(1, $attributes);

        $instance = $attributes[0]->newInstance();
        self::assertSame('lang', $instance->name);
        self::assertSame('xsd:string', $instance->type);
        self::assertSame(\MMNewmedia\Xsd\AttributeUseType::OPTIONAL, $instance->use);
    }

    /**
     * @psalm-suppress MixedMethodCall The generated manifest is runtime-only.
     * @psalm-suppress DocblockTypeContradiction The generated manifest is runtime-only.
     */
    public function testManifestMapsRootsByNameAndNamespace(): void
    {
        /** @var class-string $manifestClass */
        $manifestClass = self::MODEL_NAMESPACE . '\\Manifest';

        /** @var array<string, class-string> $rootClasses */
        $rootClasses = $manifestClass::rootClasses();
        /** @var array<string, array<string, class-string>> $byNamespace */
        $byNamespace = $manifestClass::rootClassesByNamespace();

        self::assertSame([
            'anonymous' => self::MODEL_NAMESPACE . '\\V1_0\\Core\\Anonymous',
            'reachable' => self::MODEL_NAMESPACE . '\\V1_0\\Core\\ReachableRoot',
            'thing' => self::MODEL_NAMESPACE . '\\V1_0\\Core\\ThingRoot',
        ], $rootClasses);
        self::assertSame([
            'http://example.com/ns/m3/core' => $rootClasses,
        ], $byNamespace);
    }

    public function testReportContainsPrunedSummaryWarningAndRootKinds(): void
    {
        $reportPath = self::$outputDir . '/report.json';

        /**
         * @var array{
         *   summary: array{types: int, roots: int, files: int, folders: int, written: int},
         *   diagnostics: array{counts: array{error: int, warning: int}, items: list<array{code: string, severity: string}>},
         *   roots: list<array{name: string, class: string, kind: string}>,
         *   files: list<array{path: string, kind: string}>
         * } $report
         */
        $report = json_decode((string) file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(2, $report['summary']['types']);
        self::assertSame(3, $report['summary']['roots']);
        self::assertSame(7, $report['summary']['files']);
        self::assertSame(2, $report['summary']['folders']);
        self::assertSame(7, $report['summary']['written']);

        self::assertSame(0, $report['diagnostics']['counts']['error']);
        self::assertSame(0, $report['diagnostics']['counts']['warning']);
        self::assertSame([], $report['diagnostics']['items']);

        $kinds = [];

        foreach ($report['roots'] as $root) {
            $kinds[$root['name']] = $root['kind'];
        }

        self::assertSame([
            'anonymous' => 'anonymous-complex',
            'reachable' => 'typed',
            'thing' => 'typed',
        ], $kinds);

        $fileKinds = [];

        foreach ($report['files'] as $file) {
            $fileKinds[$file['path']] = $file['kind'];
        }

        self::assertSame('complex-type', $fileKinds['XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/Reachable.php']);
        self::assertSame('root-element', $fileKinds['XsdDtoSerializer/Tests/Generated/M3/V1_0/Core/ReachableRoot.php']);
        self::assertSame('manifest', $fileKinds['XsdDtoSerializer/Tests/Generated/M3/Manifest.php']);
        self::assertSame('namespace-enum', $fileKinds['XsdDtoSerializer/Tests/Generated/M3/Namespaces.php']);
    }

    public function testStrictModeFailsOnWarnings(): void
    {
        $outputDir = self::temporaryDirectory();
        $schemaDir = $outputDir . '/schema';

        mkdir($schemaDir, 0777, true);
        file_put_contents(
            $schemaDir . '/strict.xsd',
            <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <xsd:schema xmlns:xsd="http://www.w3.org/2001/XMLSchema"
                        xmlns:tns="http://example.com/ns/strict"
                        targetNamespace="http://example.com/ns/strict"
                        elementFormDefault="qualified">
                <xsd:group name="Ignored">
                    <xsd:sequence>
                        <xsd:element name="id" type="xsd:string"/>
                    </xsd:sequence>
                </xsd:group>
                <xsd:complexType name="Thing">
                    <xsd:sequence>
                        <xsd:group ref="tns:Ignored"/>
                    </xsd:sequence>
                </xsd:complexType>
                <xsd:element name="thing" type="tns:Thing"/>
            </xsd:schema>
            XML,
        );

        try {
            $config = new GenerationConfig(
                sources: [$schemaDir . '/*.xsd'],
                outputDir: $outputDir,
                roots: '*',
                modelNamespace: 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\Strict',
                versionFolder: 'V1_0',
                enumNamespace: 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\StrictEnum',
                prefixMap: [
                    'http://example.com/ns/strict' => 'STRICT',
                ],
                strict: true,
                reportPath: $outputDir . '/report.json',
                schemaSetName: 'Strict',
            );

            ob_start();
            $exit = (new Generator($config))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(1, $exit);
            self::assertStringContainsString('Diagnostics: 0 error(s), 1 warning(s), 0 info.', $summary);
            self::assertFileExists($outputDir . '/report.json');
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    /**
     * @psalm-suppress UndefinedClass The classes only exist after generation.
     * @psalm-suppress InvalidStringClass
     * @psalm-suppress ArgumentTypeCoercion
     * @psalm-suppress MixedMethodCall
     * @psalm-suppress MixedAssignment
     */
    public function testAnonymousRootSerializesToXmlAndRoundTripsThroughJson(): void
    {
        $anonymousClass = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Anonymous';
        $reachableClass = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Reachable';
        $namespacesClass = self::MODEL_NAMESPACE . '\\Namespaces';
        /** @var class-string $manifestClass */
        $manifestClass = self::MODEL_NAMESPACE . '\\Manifest';

        $dto = new $anonymousClass(
            inner: new $reachableClass(name: 'inside'),
            flag: true,
        );

        /** @var array<string, class-string> $rootClasses */
        $rootClasses = $manifestClass::rootClasses();
        $jsonSerializer = new JsonDtoSerializer($rootClasses);
        $json = $jsonSerializer->serialize($dto);
        $restored = $jsonSerializer->unserialize($json);

        self::assertInstanceOf($anonymousClass, $restored);
        self::assertSame($json, $jsonSerializer->serialize($restored));

        $xmlSerializer = new XmlDtoSerializer();
        $xmlSerializer->setNamespaces($namespacesClass);
        $xmlSerializer->setUsePropertyNamespaces(true);

        $document = new DOMDocument();
        self::assertTrue($document->loadXML($xmlSerializer->serialize($dto)), 'Generated XML is not well-formed.');

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('m3', 'http://example.com/ns/m3/core');

        self::assertSame(1, self::query($xpath, '/m3:anonymous')->length);
        self::assertSame('inside', self::textAt($xpath, '/m3:anonymous/m3:Inner/m3:Name'));
        self::assertSame('true', self::textAt($xpath, '/m3:anonymous/m3:Flag'));
    }

    private static function fixtureConfig(string $outputDir, bool $strict = false): GenerationConfig
    {
        return new GenerationConfig(
            sources: [dirname(__DIR__) . '/Fixtures/Schema/M3/*.xsd'],
            outputDir: $outputDir,
            roots: '*',
            modelNamespace: self::MODEL_NAMESPACE,
            versionFolder: 'V1_0',
            enumNamespace: self::ENUM_NAMESPACE,
            prefixMap: [
                'http://example.com/ns/m3/core' => 'M3_CORE',
            ],
            stripTypePrefixes: ['ST_', 'STE_', 'CT_'],
            namespaceUriBase: 'http://example.com/ns/m3/',
            strict: $strict,
            reportPath: $outputDir . '/report.json',
            schemaSetName: 'M3',
        );
    }
}
