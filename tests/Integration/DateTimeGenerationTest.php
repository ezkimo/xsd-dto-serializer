<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use DOMDocument;
use DOMXPath;
use MMNewmedia\Serializer\JsonDtoSerializer;
use MMNewmedia\Serializer\XmlDtoSerializer;
use MMNewmedia\Xsd\AttributeUseType;
use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Generator;
use MMNewmedia\XsdDtoSerializer\Tests\Support\GenerationTestCase;
use ReflectionClass;
use ReflectionProperty;

final class DateTimeGenerationTest extends GenerationTestCase
{
    private const MODEL_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\DateTime';
    private const ENUM_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\DateTimeEnum';

    private static string $outputDir;

    private static string $summary;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$outputDir = self::temporaryDirectory();

        ob_start();
        $exit = (new Generator(self::fixtureConfig(self::$outputDir)))->run();
        self::$summary = (string) ob_get_clean();

        self::assertSame(0, $exit, 'Date-time fixture generation failed.');

        self::registerGeneratedAutoloader(self::$outputDir);
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::removeDirectory(self::$outputDir);
    }

    public function testGenerationSummaryAndDiagnostics(): void
    {
        self::assertStringContainsString('Loaded 1 schema document(s).', self::$summary);
        self::assertStringContainsString('Types: 3 (2 complex, 0 simple, 1 simple-content); enums: 0; roots: 1.', self::$summary);
        self::assertStringContainsString('Generated 6 file(s) in 2 folder(s).', self::$summary);
        self::assertStringContainsString('Diagnostics: 0 error(s), 0 warning(s), 0 info.', self::$summary);

        /**
         * @var array{
         *   summary: array{types: int, roots: int, files: int, folders: int, written: int},
         *   diagnostics: array{counts: array{error: int, warning: int}, items: list<array{code: string, severity: string, symbol: string}>}
         * } $report
         */
        $report = json_decode(
            (string) file_get_contents(self::$outputDir . '/report.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertSame(3, $report['summary']['types']);
        self::assertSame(1, $report['summary']['roots']);
        self::assertSame(6, $report['summary']['files']);
        self::assertSame(2, $report['summary']['folders']);
        self::assertSame(6, $report['summary']['written']);

        self::assertSame(0, $report['diagnostics']['counts']['error']);
        self::assertSame(0, $report['diagnostics']['counts']['warning']);
        self::assertSame([], $report['diagnostics']['items']);
    }

    /**
     * @psalm-suppress ArgumentTypeCoercion The generated class is runtime-only.
     */
    public function testChoiceMembersAreOptional(): void
    {
        $dateTimeType = self::MODEL_NAMESPACE . '\\V1_0\\DateTimeType';
        $constructor = (new ReflectionClass($dateTimeType))->getConstructor();

        self::assertNotNull($constructor);
        self::assertCount(2, $constructor->getParameters());

        foreach ($constructor->getParameters() as $parameter) {
            self::assertTrue($parameter->allowsNull(), sprintf('Parameter "%s" must be nullable.', $parameter->getName()));
            self::assertTrue($parameter->isDefaultValueAvailable(), sprintf('Parameter "%s" needs a default.', $parameter->getName()));
            self::assertNull($parameter->getDefaultValue());
        }
    }

    /**
     * @psalm-suppress ArgumentTypeCoercion The generated class is runtime-only.
     */
    public function testAnonymousDateStringExposesAttributes(): void
    {
        $dateTimeString = self::MODEL_NAMESPACE . '\\V1_0\\DateTimeTypeDateTimeString';

        $format = new ReflectionProperty($dateTimeString, 'format');
        $formatAttributes = $format->getAttributes(\MMNewmedia\Xsd\Attribute::class);

        self::assertCount(1, $formatAttributes);

        $formatAttribute = $formatAttributes[0]->newInstance();
        self::assertSame('format', $formatAttribute->name);
        self::assertSame('xsd:string', $formatAttribute->type);
        self::assertSame(AttributeUseType::OPTIONAL, $formatAttribute->use);

        $schemeId = new ReflectionProperty($dateTimeString, 'schemeId');
        $schemeAttributes = $schemeId->getAttributes(\MMNewmedia\Xsd\Attribute::class);

        self::assertCount(1, $schemeAttributes);

        $schemeAttribute = $schemeAttributes[0]->newInstance();
        self::assertSame('schemeID', $schemeAttribute->name);
        self::assertSame('xsd:token', $schemeAttribute->type);
        self::assertSame('test', $schemeAttribute->fixed);
        self::assertSame(AttributeUseType::OPTIONAL, $schemeAttribute->use);

        $constructor = (new ReflectionClass($dateTimeString))->getConstructor();
        self::assertNotNull($constructor);

        $schemeParameter = $constructor->getParameters()[1];
        self::assertSame('schemeId', $schemeParameter->getName());
        self::assertTrue($schemeParameter->isDefaultValueAvailable());
        self::assertSame('test', $schemeParameter->getDefaultValue());
    }

    /**
     * @psalm-suppress UndefinedClass The classes only exist after generation.
     * @psalm-suppress InvalidStringClass
     * @psalm-suppress ArgumentTypeCoercion
     * @psalm-suppress MixedMethodCall
     * @psalm-suppress MixedAssignment
     * @psalm-suppress MixedPropertyFetch
     */
    public function testDateSerializesToXmlAndRoundTripsThroughJson(): void
    {
        $invoiceClass = self::MODEL_NAMESPACE . '\\V1_0\\Invoice';
        $dateTypeClass = self::MODEL_NAMESPACE . '\\V1_0\\DateTimeType';
        $dateStringClass = self::MODEL_NAMESPACE . '\\V1_0\\DateTimeTypeDateTimeString';
        $namespacesClass = self::MODEL_NAMESPACE . '\\Namespaces';
        /** @var class-string $manifestClass */
        $manifestClass = self::MODEL_NAMESPACE . '\\Manifest';

        $dateString = new $dateStringClass(format: '102');
        $dateString->setValue('20260602');

        $dto = new $invoiceClass(
            issueDateTime: new $dateTypeClass(dateTimeString: $dateString),
        );

        $xmlSerializer = new XmlDtoSerializer();
        $xmlSerializer->setNamespaces($namespacesClass);
        $xmlSerializer->setUsePropertyNamespaces(false);

        $document = new DOMDocument();
        self::assertTrue($document->loadXML($xmlSerializer->serialize($dto)), 'Generated XML is not well-formed.');

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('ns', 'urn:test:datetime');

        self::assertSame(1, self::query($xpath, '/ns:invoice')->length);
        self::assertSame('20260602', self::textAt($xpath, '/ns:invoice/ns:IssueDateTime/ns:DateTimeString'));
        self::assertSame('102', self::query($xpath, '/ns:invoice/ns:IssueDateTime/ns:DateTimeString/@format')->item(0)?->nodeValue);
        self::assertSame('test', self::query($xpath, '/ns:invoice/ns:IssueDateTime/ns:DateTimeString/@schemeID')->item(0)?->nodeValue);

        /** @var array<string, class-string> $rootClasses */
        $rootClasses = $manifestClass::rootClasses();
        $jsonSerializer = new JsonDtoSerializer($rootClasses);
        $json = $jsonSerializer->serialize($dto);

        self::assertStringContainsString('"format": "102"', $json);
        self::assertStringContainsString('"schemeID": "test"', $json);

        $restored = $jsonSerializer->unserialize($json);

        self::assertSame($invoiceClass, $restored::class);
        self::assertSame('20260602', $restored->issueDateTime->dateTimeString->getValue());
        self::assertSame('102', $restored->issueDateTime->dateTimeString->format);
        self::assertSame('test', $restored->issueDateTime->dateTimeString->schemeId);
        self::assertSame($json, $jsonSerializer->serialize($restored));
    }

    private static function fixtureConfig(string $outputDir): GenerationConfig
    {
        return new GenerationConfig(
            sources: [dirname(__DIR__) . '/Fixtures/Schema/DateTime/*.xsd'],
            outputDir: $outputDir,
            roots: ['urn:test:datetime#invoice'],
            modelNamespace: self::MODEL_NAMESPACE,
            versionFolder: 'V1_0',
            enumNamespace: self::ENUM_NAMESPACE,
            prefixMap: [
                'urn:test:datetime' => 'DATE_TIME',
            ],
            folderMap: [
                'urn:test:datetime' => '',
            ],
            reportPath: $outputDir . '/report.json',
        );
    }
}
