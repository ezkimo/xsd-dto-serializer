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

final class GenerationTest extends GenerationTestCase
{
    private const MODEL_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\Fixture';
    private const ENUM_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\Enum';

    private static string $outputDir;

    private static string $summary;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$outputDir = self::temporaryDirectory();

        ob_start();
        $exit = (new Generator(self::fixtureConfig(self::$outputDir)))->run();
        self::$summary = (string) ob_get_clean();

        self::assertSame(0, $exit, 'Fixture generation failed.');

        self::registerGeneratedAutoloader(self::$outputDir);
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::removeDirectory(self::$outputDir);
    }

    public function testSummaryAndFileTree(): void
    {
        self::assertStringContainsString('Loaded 2 schema document(s).', self::$summary);
        self::assertStringContainsString(
            'Types: 6 (2 complex, 3 simple, 1 simple-content); enums: 2; roots: 3.',
            self::$summary,
        );
        self::assertStringContainsString('Generated 13 file(s) in 4 folder(s).', self::$summary);
        self::assertStringContainsString('Diagnostics: 0 error(s), 0 warning(s), 0 info.', self::$summary);

        self::assertSame([
            'XsdDtoSerializer/Tests/Generated/Enum/Color.php',
            'XsdDtoSerializer/Tests/Generated/Enum/Mode.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/Manifest.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/Namespaces.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/Base.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/Code.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/Color.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/CreateThing.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/Derived.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/DerivedRoot.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/Label.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Other/Mode.php',
            'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Other/Ping.php',
        ], self::generatedPhpFiles(self::$outputDir));
    }

    public function testGeneratedFilesMatchGoldenSnapshots(): void
    {
        $goldenDir = dirname(__DIR__) . '/Fixtures/Golden';

        $files = [
            'Color.enum.php' => 'XsdDtoSerializer/Tests/Generated/Enum/Color.php',
            'Namespaces.php' => 'XsdDtoSerializer/Tests/Generated/Fixture/Namespaces.php',
            'Manifest.php' => 'XsdDtoSerializer/Tests/Generated/Fixture/Manifest.php',
            'Base.php' => 'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/Base.php',
            'Derived.php' => 'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/Derived.php',
            'Label.php' => 'XsdDtoSerializer/Tests/Generated/Fixture/V1_0/Common/Label.php',
        ];

        foreach ($files as $goldenFile => $generatedPath) {
            self::assertSame(
                file_get_contents($goldenDir . '/' . $goldenFile),
                file_get_contents(self::$outputDir . '/' . $generatedPath),
                sprintf('Generated file "%s" differs from golden snapshot "%s".', $generatedPath, $goldenFile),
            );
        }
    }

    public function testGeneratedFilesHaveValidSyntax(): void
    {
        foreach (self::generatedPhpFiles(self::$outputDir) as $file) {
            $command = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg(self::$outputDir . '/' . $file);
            $output = [];
            exec($command, $output, $exitCode);

            self::assertSame(0, $exitCode, sprintf(
                'Syntax error in "%s": %s',
                $file,
                implode("\n", array_map(
                    static fn (string $line): string => $line,
                    $output,
                )),
            ));
        }
    }

    public function testGeneratedClassesExposeSerializerAttributes(): void
    {
        /** @var class-string $derived */
        $derived = self::MODEL_NAMESPACE . '\\V1_0\\Common\\Derived';
        /** @var class-string $base */
        $base = self::MODEL_NAMESPACE . '\\V1_0\\Common\\Base';

        self::assertTrue(class_exists($derived));
        self::assertTrue(is_subclass_of($derived, $base));

        $reflection = new \ReflectionClass($derived);
        self::assertTrue($reflection->isReadOnly());

        $constructor = $reflection->getConstructor();
        self::assertNotNull($constructor);

        $parameters = [];
        foreach ($constructor->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        self::assertArrayHasKey('id', $parameters);
        self::assertArrayHasKey('color', $parameters);
        self::assertArrayHasKey('code', $parameters);

        self::assertFalse($parameters['id']->isPromoted(), 'Inherited properties must not be redeclared.');
        self::assertTrue($parameters['color']->isPromoted());
        self::assertTrue($reflection->getProperty('color')->isPublic());
        self::assertSame('SplObjectStorage', (string) $parameters['code']->getType());
        self::assertTrue($parameters['code']->isDefaultValueAvailable());

        $colorProperty = $reflection->getProperty('color');
        self::assertCount(1, $colorProperty->getAttributes(\MMNewmedia\Xsd\Element::class));
        self::assertCount(1, $colorProperty->getAttributes(\MMNewmedia\Xsd\Sequence::class));
    }

    /**
     * The generated fixture classes only exist at runtime, so Psalm cannot resolve them.
     *
     * @psalm-suppress UndefinedClass
     * @psalm-suppress InvalidStringClass
     * @psalm-suppress ArgumentTypeCoercion
     * @psalm-suppress MixedMethodCall
     */
    public function testXmlSerializationAndJsonRoundTrip(): void
    {
        $derivedRootClass = self::MODEL_NAMESPACE . '\\V1_0\\Common\\DerivedRoot';
        /** @var class-string<\MMNewmedia\Model\ValueableInterface> $colorClass */
        $colorClass = self::MODEL_NAMESPACE . '\\V1_0\\Common\\Color';
        /** @var class-string<\MMNewmedia\Model\ValueableInterface> $codeClass */
        $codeClass = self::MODEL_NAMESPACE . '\\V1_0\\Common\\Code';
        $colorEnum = self::ENUM_NAMESPACE . '\\Color';
        $namespacesClass = self::MODEL_NAMESPACE . '\\Namespaces';
        /** @var class-string $manifestClass */
        $manifestClass = self::MODEL_NAMESPACE . '\\Manifest';

        /** @var \BackedEnum $colorEnumCase */
        $colorEnumCase = constant($colorEnum . '::GELB');

        $color = new $colorClass();
        $color->setValue($colorEnumCase->value);

        $codes = new SplObjectStorage();

        foreach (['AB', 'CD'] as $value) {
            $code = new $codeClass();
            $code->setValue($value);
            $codes->offsetSet($code, null);
        }

        $dto = new $derivedRootClass(id: 'D-1', color: $color, code: $codes, note: 'hello', count: 7);

        /** @var array<string, class-string> $rootClasses */
        $rootClasses = $manifestClass::rootClasses();
        $jsonSerializer = new JsonDtoSerializer($rootClasses);
        $json = $jsonSerializer->serialize($dto);
        /** @var object{id: string, note: ?string, count: int, code: \SplObjectStorage<object, null>} $restored */
        $restored = $jsonSerializer->unserialize($json);

        self::assertInstanceOf($derivedRootClass, $restored);
        self::assertSame($json, $jsonSerializer->serialize($restored));
        self::assertSame('D-1', $restored->id);
        self::assertSame('hello', $restored->note);
        self::assertSame(7, $restored->count);
        self::assertCount(2, $restored->code);

        $xmlSerializer = new XmlDtoSerializer();
        $xmlSerializer->setNamespaces($namespacesClass);
        $xmlSerializer->setUsePropertyNamespaces(true);

        $xml = $xmlSerializer->serialize($dto);
        $document = new DOMDocument();

        self::assertTrue($document->loadXML($xml), 'Generated XML is not well-formed.');

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('c', 'http://example.com/ns/common');

        self::assertSame(1, self::query($xpath, '/c:derived')->length);
        self::assertSame('D-1', self::textAt($xpath, '/c:derived/c:Id'));
        self::assertSame('1', self::textAt($xpath, '/c:derived/c:Color'));
        self::assertSame(2, self::query($xpath, '/c:derived/c:Code')->length);
        self::assertSame('hello', self::textAt($xpath, '/c:derived/c:Note'));
        self::assertSame('7', self::textAt($xpath, '/c:derived/c:Count'));
    }

    public function testNamespaceMappingUsesUniquePrefixes(): void
    {
        $namespacesClass = self::MODEL_NAMESPACE . '\\Namespaces';

        $serializer = new XmlDtoSerializer();
        $serializer->setNamespaces($namespacesClass);

        $mapping = $serializer->getNamespaceMapping();

        self::assertSame('http://example.com/ns/common', array_search('COMMON', $mapping, true));
        self::assertSame('http://example.com/ns/other', array_search('OTHER', $mapping, true));
        self::assertCount(count($mapping), array_unique($mapping));
    }

    public function testGenerationIsDeterministic(): void
    {
        $secondDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::fixtureConfig($secondDir, null)))->run();
            ob_end_clean();

            self::assertSame(0, $exit);
            self::assertSame(self::generatedPhpFiles(self::$outputDir), self::generatedPhpFiles($secondDir));

            foreach (self::generatedPhpFiles(self::$outputDir) as $file) {
                self::assertSame(
                    file_get_contents(self::$outputDir . '/' . $file),
                    file_get_contents($secondDir . '/' . $file),
                    sprintf('Generated file "%s" is not deterministic.', $file),
                );
            }
        } finally {
            self::removeDirectory($secondDir);
        }
    }

    public function testStrictModeFailsOnWarnings(): void
    {
        $outputDir = self::temporaryDirectory();

        $config = new GenerationConfig(
            sources: [$outputDir . '/missing/*.xsd'],
            outputDir: $outputDir,
            modelNamespace: 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\Strict',
            enumNamespace: 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\StrictEnum',
            strict: true,
        );

        try {
            ob_start();
            $exit = (new Generator($config))->run();
            ob_end_clean();

            self::assertSame(1, $exit);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testReportContainsSummaryAndRoots(): void
    {
        $reportPath = self::$outputDir . '/report.json';

        self::assertFileExists($reportPath);

        /**
         * @var array{
         *   generator: array{schemaSet: string},
         *   summary: array{documents: int, types: int, enums: int, roots: int, files: int},
         *   diagnostics: array{counts: array{error: int, warning: int}},
         *   roots: list<array{name: string, namespace: string, class: string}>
         * } $report
         */
        $report = json_decode((string) file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('Fixture', $report['generator']['schemaSet']);
        self::assertSame(2, $report['summary']['documents']);
        self::assertSame(6, $report['summary']['types']);
        self::assertSame(2, $report['summary']['enums']);
        self::assertSame(3, $report['summary']['roots']);
        self::assertSame(13, $report['summary']['files']);
        self::assertSame(0, $report['diagnostics']['counts']['error']);
        self::assertSame(0, $report['diagnostics']['counts']['warning']);

        $roots = [];

        foreach ($report['roots'] as $root) {
            $roots[$root['name']] = $root;
        }

        self::assertArrayHasKey('derived', $roots);
        self::assertSame('http://example.com/ns/common', $roots['derived']['namespace']);
        self::assertSame(
            self::MODEL_NAMESPACE . '\\V1_0\\Common\\DerivedRoot',
            $roots['derived']['class'],
        );
    }

    private static function fixtureConfig(string $outputDir, ?string $reportPath = 'default'): GenerationConfig
    {
        return new GenerationConfig(
            sources: [dirname(__DIR__) . '/Fixtures/Schema/*.xsd'],
            outputDir: $outputDir,
            roots: '*',
            modelNamespace: self::MODEL_NAMESPACE,
            versionFolder: 'V1_0',
            enumNamespace: self::ENUM_NAMESPACE,
            prefixMap: [
                'http://example.com/ns/common' => 'COMMON',
                'http://example.com/ns/other' => 'OTHER',
            ],
            stripTypePrefixes: ['ST_', 'STE_', 'CT_'],
            namespaceUriBase: 'http://example.com/ns/',
            reportPath: $reportPath === 'default' ? $outputDir . '/report.json' : $reportPath,
            schemaSetName: 'Fixture',
        );
    }

}
