<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Unit\Config;

use MMNewmedia\XsdDtoSerializer\Config\ConfigException;
use MMNewmedia\XsdDtoSerializer\Config\ConfigLoader;
use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use PHPUnit\Framework\TestCase;

final class GenerationConfigTest extends TestCase
{
    public function testFromArrayAppliesDefaults(): void
    {
        $config = GenerationConfig::fromArray([
            'sources' => ['schema/*.xsd'],
            'outputDir' => 'build/out',
        ]);

        self::assertSame(['schema/*.xsd'], $config->sources);
        self::assertSame('build/out', $config->outputDir);
        self::assertSame('*', $config->roots);
        self::assertSame('MMNewmedia\\Model', $config->modelNamespace);
        self::assertSame('V1_0', $config->versionFolder);
        self::assertSame('MMNewmedia\\Enum', $config->enumNamespace);
        self::assertSame([], $config->stripTypePrefixes);
        self::assertSame('materialize-when-used', $config->abstractTypes);
        self::assertTrue($config->immutable);
        self::assertFalse($config->strict);
        self::assertSame('', $config->namespaceUriBase);
        self::assertSame('XSD schema set', $config->schemaSetName);
        self::assertFalse($config->validate);
        self::assertSame([], $config->excludedNamespaces);
        self::assertFalse($config->skipExcludedRequired);
        self::assertTrue($config->isNamespaceExcluded(QName::XSD_NAMESPACE));
        self::assertTrue($config->isExcluded(new QName(QName::XSD_NAMESPACE, 'string')));
        self::assertFalse($config->isNamespaceExcluded('urn:example:keep'));
        self::assertFalse($config->isExcluded(new QName('urn:example:keep', 'Thing')));
        self::assertSame([], $config->validate());
    }

    public function testToArrayRoundTrips(): void
    {
        $config = GenerationConfig::fromArray([
            'sources' => ['a.xsd', 'b.xsd'],
            'outputDir' => 'build/out',
            'roots' => ['http://example.com/ns#Root'],
            'modelNamespace' => '\\Custom\\Model\\',
            'prefixMap' => ['http://example.com/ns' => 'EX'],
            'folderMap' => ['http://example.com/ns' => 'Example'],
            'strict' => true,
            'validate' => true,
            'excludedNamespaces' => ['urn:example:skip'],
            'skipExcludedRequired' => true,
        ]);

        $copy = GenerationConfig::fromArray($config->toArray());

        self::assertSame($config->toArray(), $copy->toArray());
        self::assertSame('Custom\\Model', $copy->modelNamespace);
        self::assertTrue($copy->validate);
        self::assertSame(['urn:example:skip'], $copy->excludedNamespaces);
        self::assertTrue($copy->skipExcludedRequired);
        self::assertTrue($copy->isNamespaceExcluded('urn:example:skip'));
    }

    public function testWithOverridesKeepsUnsetValues(): void
    {
        $config = GenerationConfig::fromArray([
            'sources' => ['schema/*.xsd'],
            'outputDir' => 'build/out',
            'strict' => false,
        ]);

        $overridden = $config->withOverrides([
            'outputDir' => 'build/other',
            'strict' => true,
            'reportPath' => null,
            'excludedNamespaces' => ['urn:override'],
            'skipExcludedRequired' => true,
        ]);

        self::assertSame(['schema/*.xsd'], $overridden->sources);
        self::assertSame('build/other', $overridden->outputDir);
        self::assertTrue($overridden->strict);
        self::assertSame(['urn:override'], $overridden->excludedNamespaces);
        self::assertTrue($overridden->skipExcludedRequired);
    }

    public function testValidateReportsInvalidValues(): void
    {
        $config = GenerationConfig::fromArray([
            'sources' => [],
            'outputDir' => '',
            'roots' => ['missing-separator'],
            'abstractTypes' => 'sometimes',
            'prefixMap' => ['http://example.com/ns' => 'not valid'],
            'excludedNamespaces' => [''],
        ]);

        $errors = $config->validate();

        self::assertContains('At least one XSD source pattern is required.', $errors);
        self::assertContains('outputDir must not be empty.', $errors);
        self::assertContains('Root "missing-separator" must use the form "namespace#localName".', $errors);
        self::assertContains('abstractTypes must be one of: materialize-when-used, materialize-all, preserve.', $errors);
        self::assertContains('excludedNamespaces must not contain empty namespace URIs.', $errors);
        self::assertNotEmpty(array_filter(
            $errors,
            static fn (string $error): bool => str_contains($error, 'is not a valid PHP enum case name'),
        ));
    }

    public function testLoaderRejectsMissingFile(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessageIsOrContains('does not exist');

        (new ConfigLoader())->load('/definitely/missing/xsd-dto.php');
    }

    public function testLoaderAcceptsArrayConfig(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xsd-dto-config-');
        self::assertNotFalse($path);

        file_put_contents($path, "<?php\n\nreturn ['sources' => ['*.xsd'], 'outputDir' => 'build/out'];\n");

        try {
            $config = (new ConfigLoader())->load($path);

            self::assertSame(['*.xsd'], $config->sources);
            self::assertSame('build/out', $config->outputDir);
        } finally {
            @unlink($path);
        }
    }
}
