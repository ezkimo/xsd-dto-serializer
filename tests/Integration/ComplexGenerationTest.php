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
use SplObjectStorage;

final class ComplexGenerationTest extends GenerationTestCase
{
    private const MODEL_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\M2';
    private const ENUM_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\M2Enum';

    private static string $outputDir;

    private static string $summary;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$outputDir = self::temporaryDirectory();

        ob_start();
        $exit = (new Generator(self::fixtureConfig(self::$outputDir)))->run();
        self::$summary = (string) ob_get_clean();

        self::assertSame(0, $exit, 'M2 fixture generation failed.');

        self::registerGeneratedAutoloader(self::$outputDir);
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::removeDirectory(self::$outputDir);
    }

    public function testSummaryAndFileTree(): void
    {
        self::assertStringContainsString('Loaded 3 schema document(s).', self::$summary);
        self::assertStringContainsString('Types: 8 (8 complex, 0 simple, 0 simple-content); enums: 0; roots: 3.', self::$summary);
        self::assertStringContainsString('Generated 13 file(s) in 4 folder(s).', self::$summary);
        self::assertStringContainsString('Diagnostics: 0 error(s), 0 warning(s), 0 info.', self::$summary);

        self::assertSame([
            'XsdDtoSerializer/Tests/Generated/M2/Manifest.php',
            'XsdDtoSerializer/Tests/Generated/M2/Namespaces.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/A/Bundle.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/A/BundleRoot.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/A/Thing.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/B/Thing.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/AbstractEvent.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/Base.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/ConcreteEvent.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/Event.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/Leaf.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/LeafRoot.php',
            'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/Middle.php',
        ], self::generatedPhpFiles(self::$outputDir));
    }

    public function testGeneratedFilesMatchGoldenSnapshots(): void
    {
        $goldenDir = dirname(__DIR__) . '/Fixtures/Golden/M2';

        $files = [
            'Base.php' => 'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/Base.php',
            'Middle.php' => 'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/Middle.php',
            'Leaf.php' => 'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/Leaf.php',
            'AbstractEvent.php' => 'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/AbstractEvent.php',
            'ConcreteEvent.php' => 'XsdDtoSerializer/Tests/Generated/M2/V1_0/Core/ConcreteEvent.php',
            'Bundle.php' => 'XsdDtoSerializer/Tests/Generated/M2/V1_0/A/Bundle.php',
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
     * @psalm-suppress TypeDoesNotContainType The generated classes are runtime-only.
     * @psalm-suppress ArgumentTypeCoercion The generated classes are runtime-only.
     */
    public function testDepthThreeExtensionChainAndConstructorOrder(): void
    {
        $base = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Base';
        $middle = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Middle';
        $leaf = self::MODEL_NAMESPACE . '\\V1_0\\Core\\Leaf';

        self::assertTrue(class_exists($base));
        self::assertTrue(class_exists($middle));
        self::assertTrue(class_exists($leaf));

        self::assertSame($base, get_parent_class($middle));
        self::assertSame($middle, get_parent_class($leaf));

        $reflection = new \ReflectionClass($leaf);
        $constructor = $reflection->getConstructor();
        self::assertNotNull($constructor);

        $parameters = [];

        foreach ($constructor->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        self::assertSame(
            ['id', 'requiredAfter', 'middleNote', 'optionalFirst', 'item'],
            array_keys($parameters),
            'Required constructor parameters must precede optional parameters.',
        );
        self::assertFalse($parameters['requiredAfter']->isDefaultValueAvailable());
        self::assertNull($parameters['middleNote']->getDefaultValue());
        self::assertNull($parameters['optionalFirst']->getDefaultValue());
        self::assertInstanceOf(SplObjectStorage::class, $parameters['item']->getDefaultValue());

        self::assertTrue($reflection->isReadOnly());
        self::assertTrue($reflection->getProperty('requiredAfter')->isReadOnly());
        self::assertTrue($reflection->getProperty('requiredAfter')->isPromoted());
        self::assertTrue($reflection->getProperty('optionalFirst')->isPromoted());

        $item = $reflection->getProperty('item');
        self::assertSame(SplObjectStorage::class, (string) $item->getType());

        $element = $item->getAttributes(\MMNewmedia\Xsd\Element::class)[0] ?? null;
        self::assertNotNull($element);
        self::assertSame(PHP_INT_MAX, $element->getArguments()['maxOccurs'] ?? null);

        $sequence = $item->getAttributes(\MMNewmedia\Xsd\Sequence::class)[0] ?? null;
        self::assertNotNull($sequence);
        self::assertSame(5, $sequence->getArguments()['position'] ?? null);
    }

    /**
     * @psalm-suppress ArgumentTypeCoercion The generated classes are runtime-only.
     * @psalm-suppress TypeDoesNotContainType The generated classes are runtime-only.
     */
    public function testAbstractBaseIsPreservedWhileConcreteExtensionIsInstantiable(): void
    {
        $abstractClass = self::MODEL_NAMESPACE . '\\V1_0\\Core\\AbstractEvent';
        $concreteClass = self::MODEL_NAMESPACE . '\\V1_0\\Core\\ConcreteEvent';

        $abstract = new \ReflectionClass($abstractClass);
        $concrete = new \ReflectionClass($concreteClass);

        self::assertTrue($abstract->isAbstract());
        self::assertFalse($concrete->isAbstract());

        $parent = $concrete->getParentClass();
        self::assertNotFalse($parent);
        self::assertSame($abstractClass, $parent->getName());

        $attribute = $abstract->getAttributes(\MMNewmedia\Xsd\ComplexType::class)[0] ?? null;
        self::assertNotNull($attribute);
        self::assertTrue($attribute->getArguments()['abstract'] ?? false);

        $event = $concrete->newInstance(eventId: 'E-1', payload: 'payload');
        self::assertTrue(is_a($event, $abstractClass));
    }

    /**
     * @psalm-suppress UndefinedClass The classes only exist after generation.
     * @psalm-suppress ArgumentTypeCoercion The classes only exist after generation.
     */
    public function testSameNamedTypesFromDifferentNamespacesAreAliased(): void
    {
        $bundleClass = self::MODEL_NAMESPACE . '\\V1_0\\A\\Bundle';
        $localThingClass = self::MODEL_NAMESPACE . '\\V1_0\\A\\Thing';
        $remoteThingClass = self::MODEL_NAMESPACE . '\\V1_0\\B\\Thing';

        self::assertNotSame($localThingClass, $remoteThingClass);

        $reflection = new \ReflectionClass($bundleClass);

        $localType = $reflection->getProperty('localThing')->getType();
        self::assertInstanceOf(\ReflectionNamedType::class, $localType);
        self::assertSame($localThingClass, $localType->getName());

        $remoteType = $reflection->getProperty('remoteThing')->getType();
        self::assertInstanceOf(\ReflectionNamedType::class, $remoteType);
        self::assertSame($remoteThingClass, $remoteType->getName());

        $source = (string) file_get_contents(
            self::$outputDir . '/XsdDtoSerializer/Tests/Generated/M2/V1_0/A/Bundle.php',
        );

        self::assertStringContainsString(
            'use MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\M2\\V1_0\\B\\Thing as Thing2;',
            $source,
        );
        self::assertStringContainsString('public Thing2 $remoteThing', $source);
    }

    /**
     * The generated fixture classes only exist at runtime, so Psalm cannot resolve them.
     *
     * @psalm-suppress UndefinedClass
     * @psalm-suppress InvalidStringClass
     * @psalm-suppress ArgumentTypeCoercion
     * @psalm-suppress MixedMethodCall
     * @psalm-suppress MixedAssignment
     */
    public function testGeneratedModelSerializesToXmlAndRoundTripsThroughJson(): void
    {
        $bundleRootClass = self::MODEL_NAMESPACE . '\\V1_0\\A\\BundleRoot';
        $localThingClass = self::MODEL_NAMESPACE . '\\V1_0\\A\\Thing';
        $remoteThingClass = self::MODEL_NAMESPACE . '\\V1_0\\B\\Thing';
        $namespacesClass = self::MODEL_NAMESPACE . '\\Namespaces';
        /** @var class-string $manifestClass */
        $manifestClass = self::MODEL_NAMESPACE . '\\Manifest';

        $dto = new $bundleRootClass(
            localThing: new $localThingClass(a: 'local'),
            remoteThing: new $remoteThingClass(b: 'remote'),
        );

        /** @var array<string, class-string> $rootClasses */
        $rootClasses = $manifestClass::rootClasses();
        self::assertSame($bundleRootClass, $rootClasses['bundle']);

        $jsonSerializer = new JsonDtoSerializer($rootClasses);
        $json = $jsonSerializer->serialize($dto);
        $restored = $jsonSerializer->unserialize($json);

        self::assertInstanceOf($bundleRootClass, $restored);
        self::assertSame($json, $jsonSerializer->serialize($restored));

        $xmlSerializer = new XmlDtoSerializer();
        $xmlSerializer->setNamespaces($namespacesClass);
        $xmlSerializer->setUsePropertyNamespaces(true);

        $document = new DOMDocument();
        self::assertTrue($document->loadXML($xmlSerializer->serialize($dto)), 'Generated XML is not well-formed.');

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('a', 'http://example.com/ns/m2/a');
        $xpath->registerNamespace('b', 'http://example.com/ns/m2/b');

        self::assertSame(1, self::query($xpath, '/a:bundle')->length);
        self::assertSame('local', self::textAt($xpath, '/a:bundle/a:LocalThing/a:A'));
        self::assertSame('remote', self::textAt($xpath, '/a:bundle/a:RemoteThing/b:B'));
    }

    private static function fixtureConfig(string $outputDir): GenerationConfig
    {
        return new GenerationConfig(
            sources: [dirname(__DIR__) . '/Fixtures/Schema/M2/*.xsd'],
            outputDir: $outputDir,
            roots: '*',
            modelNamespace: self::MODEL_NAMESPACE,
            versionFolder: 'V1_0',
            enumNamespace: self::ENUM_NAMESPACE,
            prefixMap: [
                'http://example.com/ns/m2/core' => 'M2_CORE',
                'http://example.com/ns/m2/a' => 'M2_A',
                'http://example.com/ns/m2/b' => 'M2_B',
            ],
            stripTypePrefixes: ['ST_', 'STE_', 'CT_'],
            namespaceUriBase: 'http://example.com/ns/m2/',
            reportPath: $outputDir . '/report.json',
            schemaSetName: 'M2',
        );
    }
}
