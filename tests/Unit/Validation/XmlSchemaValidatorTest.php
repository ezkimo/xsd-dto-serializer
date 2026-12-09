<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Unit\Validation;

use MMNewmedia\XsdDtoSerializer\Validation\XmlSchemaValidator;
use PHPUnit\Framework\TestCase;

final class XmlSchemaValidatorTest extends TestCase
{
    private static string $directory;

    private static string $schema;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/xsd-schema-validator-' . bin2hex(random_bytes(8));

        if (!mkdir(self::$directory, 0777, true) && !is_dir(self::$directory)) {
            self::fail(sprintf('Cannot create temporary directory "%s".', self::$directory));
        }

        self::$schema = self::$directory . '/schema.xsd';
        $schema = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <xsd:schema xmlns:xsd="http://www.w3.org/2001/XMLSchema"
                        targetNamespace="urn:test:validator"
                        elementFormDefault="qualified">
                <xsd:element name="root" type="xsd:string"/>
            </xsd:schema>
            XML;

        file_put_contents(self::$schema, $schema);
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        @unlink(self::$schema);
        @rmdir(self::$directory);
    }

    public function testValidDocumentReturnsNoIssues(): void
    {
        $result = (new XmlSchemaValidator())->validate(
            '<root xmlns="urn:test:validator">value</root>',
            self::$schema,
        );

        self::assertTrue($result->valid);
        self::assertSame([], $result->issues);
    }

    public function testInvalidDocumentReturnsIssues(): void
    {
        $result = (new XmlSchemaValidator())->validate(
            '<root xmlns="urn:test:validator"><unexpected/></root>',
            self::$schema,
        );

        self::assertFalse($result->valid);
        self::assertNotSame([], $result->issues);
        self::assertNotSame('', $result->issues[0]->message);
    }

    public function testMalformedXmlReturnsIssues(): void
    {
        $result = (new XmlSchemaValidator())->validate('<root>', self::$schema);

        self::assertFalse($result->valid);
        self::assertNotSame([], $result->issues);
        self::assertStringContainsString('XML parse error', $result->issues[0]->message);
    }

    public function testEmptyXmlReturnsIssue(): void
    {
        $result = (new XmlSchemaValidator())->validate('', self::$schema);

        self::assertFalse($result->valid);
        self::assertCount(1, $result->issues);
        self::assertSame('XML document is empty.', $result->issues[0]->message);
    }

    public function testMissingSchemaFileReturnsIssue(): void
    {
        $result = (new XmlSchemaValidator())->validate('<root/>', self::$schema . '.missing');

        self::assertFalse($result->valid);
        self::assertCount(1, $result->issues);
        self::assertStringContainsString('does not exist', $result->issues[0]->message);
    }
}
