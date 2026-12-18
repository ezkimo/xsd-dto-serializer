<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Generator;
use MMNewmedia\XsdDtoSerializer\Tests\Support\GenerationTestCase;
use ReflectionClass;
use ReflectionProperty;

final class ExcludedNamespacesGenerationTest extends GenerationTestCase
{
    private const MODEL_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\Excluded';
    private const ENUM_NAMESPACE = 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\ExcludedEnum';
    private const DOCUMENTATION_NS = 'urn:un:unece:uncefact:documentation:2';

    public function testExcludedNamespacesAreSkippedWithoutPromptWhenConfiguredStrict(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::config($outputDir, true, versionFolder: 'V1_0_Strict')))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit);
            self::assertStringNotContainsString('unresolved-extension-base', $summary);
            self::assertStringContainsString('Diagnostics: 0 error(s), 0 warning(s), 6 info.', $summary);
            self::assertSame([
                'XsdDtoSerializer/Tests/Generated/Excluded/Manifest.php',
                'XsdDtoSerializer/Tests/Generated/Excluded/Namespaces.php',
                'XsdDtoSerializer/Tests/Generated/Excluded/V1_0_Strict/Excluded/ExtendedDocumentationType.php',
                'XsdDtoSerializer/Tests/Generated/Excluded/V1_0_Strict/Excluded/Invoice.php',
                'XsdDtoSerializer/Tests/Generated/Excluded/V1_0_Strict/Excluded/InvoiceType.php',
            ], self::generatedPhpFiles($outputDir));

            self::registerGeneratedAutoloader($outputDir);
            $invoiceType = self::typeClass('V1_0_Strict');
            self::assertSame(['id', 'extended'], self::constructorParameters($invoiceType));
            self::assertStringContainsString(
                "Nicht implementierte Elemente (ausgeschlossene Namespaces):\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Label,' . "\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Description,' . "\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Note',
                self::docComment($invoiceType),
            );

            $namespaces = (string) file_get_contents($outputDir . '/XsdDtoSerializer/Tests/Generated/Excluded/Namespaces.php');
            $manifest = (string) file_get_contents($outputDir . '/XsdDtoSerializer/Tests/Generated/Excluded/Manifest.php');
            self::assertStringContainsString("case EXCLUDED = 'http://example.com/ns/excluded';", $namespaces);
            self::assertStringNotContainsString(self::DOCUMENTATION_NS, $namespaces);
            self::assertStringNotContainsString('http://www.w3.org/2001/XMLSchema', $namespaces);
            self::assertStringNotContainsString(self::DOCUMENTATION_NS, $manifest);
            self::assertStringNotContainsString('http://www.w3.org/2001/XMLSchema', $manifest);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testRequiredExcludedMembersCanBeImplementedAsStringAfterDecision(): void
    {
        $outputDir = self::temporaryDirectory();
        $decision = new RecordingExcludedMemberDecision(true);

        try {
            ob_start();
            $exit = (new Generator(
                self::config($outputDir, false, versionFolder: 'V1_0_String'),
                $decision,
            ))->run();
            ob_end_clean();

            self::assertSame(0, $exit);
            self::assertCount(2, $decision->calls);

            $member = $decision->calls[0];
            self::assertSame(self::typeClass('V1_0_String'), $member->ownerClass);
            self::assertSame('label', $member->propertyName);
            self::assertSame('{urn:un:unece:uncefact:documentation:2}Label', $member->label());
            self::assertSame('{urn:un:unece:uncefact:documentation:2}DocumentationType', $member->typeLabel());
            self::assertSame(self::DOCUMENTATION_NS, $member->excludedNamespace);

            self::assertSame(
                '{urn:un:unece:uncefact:documentation:2}Description',
                $decision->calls[1]->label(),
            );

            self::registerGeneratedAutoloader($outputDir);
            $invoiceType = self::typeClass('V1_0_String');
            self::assertSame(['id', 'label', 'description', 'extended'], self::constructorParameters($invoiceType));
            self::assertSame('string', self::propertyType($invoiceType, 'label'));
            self::assertSame('string', self::propertyType($invoiceType, 'description'));
            self::assertFalse((new ReflectionClass($invoiceType))->hasProperty('note'));

            $doc = self::docComment($invoiceType);
            self::assertStringContainsString(
                "Nicht implementierte Elemente (ausgeschlossene Namespaces):\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Note',
                $doc,
            );
            self::assertStringContainsString(
                "Als xsd:string implementierte Elemente (ausgeschlossene Namespaces):\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Label,' . "\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Description',
                $doc,
            );

            $source = (string) file_get_contents($outputDir . '/XsdDtoSerializer/Tests/Generated/Excluded/V1_0_String/Excluded/InvoiceType.php');
            self::assertStringNotContainsString('Namespaces::DOCUMENTATION', $source);
            self::assertStringContainsString("name: 'Description', type: 'xsd:string'", $source);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testRequiredExcludedMembersCanBeOmittedAfterDecision(): void
    {
        $outputDir = self::temporaryDirectory();
        $decision = new RecordingExcludedMemberDecision(false);

        try {
            ob_start();
            $exit = (new Generator(
                self::config($outputDir, false, versionFolder: 'V1_0_Omit'),
                $decision,
            ))->run();
            ob_end_clean();

            self::assertSame(0, $exit);
            self::assertCount(2, $decision->calls);

            self::registerGeneratedAutoloader($outputDir);
            $invoiceType = self::typeClass('V1_0_Omit');
            self::assertSame(['id', 'extended'], self::constructorParameters($invoiceType));

            $doc = self::docComment($invoiceType);
            self::assertStringContainsString(
                "Nicht implementierte Elemente (ausgeschlossene Namespaces):\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Label,' . "\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Description,' . "\n"
                . ' * {urn:un:unece:uncefact:documentation:2}Note',
                $doc,
            );
            self::assertStringNotContainsString('Als xsd:string implementierte Elemente', $doc);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testExplicitExcludedRootIsSkippedWithoutMissingRootWarning(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::config(
                $outputDir,
                true,
                [self::DOCUMENTATION_NS . '#Name'],
                versionFolder: 'V1_0_Root',
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit);
            self::assertStringNotContainsString('root-not-found', $summary);
            self::assertStringNotContainsString('Name.php', implode("\n", self::generatedPhpFiles($outputDir)));
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testValidationSkipsRootsWithExcludedMembers(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::config(
                $outputDir,
                true,
                versionFolder: 'V1_0_Validation',
                validate: true,
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit);
            self::assertStringContainsString('Validation: 0 checked, 0 valid, 0 invalid, 0 error(s), 1 skipped.', $summary);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testNonInteractiveCliFailsWithClearError(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            $configPath = $outputDir . '/config.php';
            $config = self::config($outputDir, false, versionFolder: 'V1_0_Cli');
            file_put_contents(
                $configPath,
                "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($config->toArray(), true) . ";\n",
            );

            $script = dirname(__DIR__, 2) . '/bin/xsd-dto';
            $command = escapeshellarg(PHP_BINARY)
                . ' ' . escapeshellarg($script)
                . ' generate --config ' . escapeshellarg($configPath);

            $process = proc_open($command, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes);
            self::assertIsResource($process);

            fclose($pipes[0]);
            $stdout = (string) stream_get_contents($pipes[1]);
            $stderr = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);

            self::assertSame(1, $exit, $stdout . $stderr);
            self::assertStringContainsString('CLI is not interactive', $stderr);
            self::assertStringContainsString('skipExcludedRequired', $stderr);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    /**
     * @return class-string
     */
    private static function typeClass(string $versionFolder): string
    {
        $class = self::MODEL_NAMESPACE . '\\' . $versionFolder . '\\Excluded\\InvoiceType';

        /** @var class-string $class */
        return $class;
    }

    /**
     * @param class-string $class
     * @return list<string>
     */
    private static function constructorParameters(string $class): array
    {
        $reflection = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();
        self::assertNotNull($constructor);

        return array_map(
            static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
            $constructor->getParameters(),
        );
    }

    /**
     * @param class-string $class
     */
    private static function propertyType(string $class, string $property): string
    {
        self::assertTrue((new ReflectionClass($class))->hasProperty($property));

        $reflection = new ReflectionProperty($class, $property);
        $type = $reflection->getType();
        self::assertNotNull($type);

        return (string) $type;
    }

    /**
     * @param class-string $class
     */
    private static function docComment(string $class): string
    {
        $doc = (new ReflectionClass($class))->getDocComment();
        self::assertIsString($doc);

        return $doc;
    }

    /**
     * @param '*'|list<string> $roots
     */
    private static function config(
        string $outputDir,
        bool $skipExcludedRequired,
        array|string $roots = '*',
        string $versionFolder = 'V1_0',
        bool $validate = false,
    ): GenerationConfig {
        return new GenerationConfig(
            sources: [dirname(__DIR__) . '/Fixtures/Schema/Excluded/main.xsd'],
            outputDir: $outputDir,
            roots: $roots,
            modelNamespace: self::MODEL_NAMESPACE,
            versionFolder: $versionFolder,
            enumNamespace: self::ENUM_NAMESPACE,
            prefixMap: ['http://example.com/ns/excluded' => 'EXCLUDED'],
            namespaceUriBase: 'http://example.com/ns/',
            excludedNamespaces: [self::DOCUMENTATION_NS],
            skipExcludedRequired: $skipExcludedRequired,
            validate: $validate,
            reportPath: $outputDir . '/report.json',
        );
    }
}
