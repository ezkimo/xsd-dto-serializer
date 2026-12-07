<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Unit\Support;

use MMNewmedia\XsdDtoSerializer\Support\NameConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NameConverterTest extends TestCase
{
    private NameConverter $converter;

    #[\Override]
    protected function setUp(): void
    {
        $this->converter = new NameConverter(['ST_', 'STE_', 'CT_']);
    }

    #[DataProvider('classNameProvider')]
    public function testClassName(string $localName, string $expected): void
    {
        self::assertSame($expected, $this->converter->className($localName));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function classNameProvider(): iterable
    {
        yield 'type prefix is stripped' => ['CT_Partner', 'Partner'];
        yield 'simple type prefix is stripped' => ['ST_Betrag', 'Betrag'];
        yield 'enumeration prefix is stripped' => ['STE_Ausbildungsart', 'Ausbildungsart'];
        yield 'acronym is preserved' => ['CT_ID', 'ID'];
        yield 'id suffix is normalised' => ['CT_PartnerID', 'PartnerId'];
        yield 'iban is normalised' => ['ST_IBAN', 'Iban'];
        yield 'leading digit gets a prefix' => ['ST_123', 'Type123'];
        yield 'empty name falls back' => ['___', 'AnonymousType'];
        yield 'lowercase name is capitalised' => ['setEVBKontingentResponse', 'SetEVBKontingentResponse'];
    }

    #[DataProvider('propertyNameProvider')]
    public function testPropertyName(string $elementName, string $expected): void
    {
        self::assertSame($expected, $this->converter->propertyName($elementName));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function propertyNameProvider(): iterable
    {
        yield 'simple name' => ['Partner', 'partner'];
        yield 'acronym suffix' => ['PartnerID', 'partnerId'];
        yield 'compound name' => ['Herr und Frau', 'herrUndFrau'];
        yield 'leading digit' => ['123-Wert', 'value123Wert'];
        yield 'empty name' => ['___', 'value'];
    }

    #[DataProvider('enumCaseProvider')]
    public function testEnumCaseName(string $value, ?string $documentation, int $index, string $expected): void
    {
        self::assertSame($expected, $this->converter->enumCaseName($value, $documentation, $index));
    }

    /**
     * @return iterable<string, array{string, ?string, int, string}>
     */
    public static function enumCaseProvider(): iterable
    {
        yield 'alphabetic value wins' => ['AUTO', 'Automatisch', 4, 'AUTO'];
        yield 'documentation for numeric value' => ['0', 'ohne Anrede', 1, 'OHNE_ANREDE'];
        yield 'documentation is transliterated' => ['1', 'Größe', 2, 'GROESSE'];
        yield 'documentation with spaces' => ['4', 'Herr und Frau', 5, 'HERR_UND_FRAU'];
        yield 'numeric value without documentation' => ['9', null, 9, 'VALUE_9'];
        yield 'empty value falls back to index' => ['', null, 3, 'VALUE_3'];
        yield 'reserved word is prefixed' => ['class', null, 1, 'VALUE_CLASS'];
    }
}
