<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Validation;

use DateTimeImmutable;
use MMNewmedia\XsdDtoSerializer\SchemaModel\ComplexTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\Facet;
use MMNewmedia\XsdDtoSerializer\SchemaModel\SimpleTypeDefinition;
use MMNewmedia\XsdDtoSerializer\SchemaModel\TypeDefinition;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use MMNewmedia\XsdDtoSerializer\Schema\SchemaSet;

/**
 * Produces minimal sample values for generated DTO properties and attributes.
 *
 * Values honour fixed/default values, enumerations, length limits, numeric
 * bounds and common pattern shapes. When a constraint cannot be satisfied the
 * caller receives a SampleGenerationException so the root can be skipped with
 * a diagnostic instead of being validated with a known-invalid value.
 */
final class SampleValueGenerator
{
    private const INTEGER_TYPES = [
        'integer',
        'int',
        'long',
        'short',
        'byte',
        'nonNegativeInteger',
        'positiveInteger',
        'nonPositiveInteger',
        'negativeInteger',
        'unsignedLong',
        'unsignedInt',
        'unsignedShort',
        'unsignedByte',
    ];

    public function __construct(private readonly SchemaSet $set)
    {
    }

    public function sampleLexical(?QName $type, ?string $fixed = null): string
    {
        if ($fixed !== null) {
            return $fixed;
        }

        if ($type === null) {
            return $this->lexicalValue('xsd:string');
        }

        $definition = $this->definition($type);

        if ($definition instanceof SimpleTypeDefinition) {
            if ($definition->isUnion && $definition->unionMemberTypes !== []) {
                return $this->sampleLexical($definition->unionMemberTypes[0]);
            }

            if ($definition->isList) {
                return $this->listLexical($type, $definition);
            }
        }

        $enumeration = $this->enumeration($type);

        if ($enumeration !== null) {
            return $enumeration;
        }

        $base = $this->baseLexical($type) ?? 'xsd:string';

        return $this->lexicalValue($base, $this->constraintFacets($type));
    }

    /**
     * @param list<Facet> $facets
     */
    public function lexicalValue(string $builtinType, array $facets = []): string
    {
        $local = $this->localName($builtinType);

        return match ($local) {
            'boolean' => $this->booleanLexical($facets),
            'decimal', 'float', 'double' => $this->decimalLexical($facets),
            'date' => $this->temporalLexical($facets, '2024-01-15'),
            'dateTime' => $this->temporalLexical($facets, '2024-01-15T12:00:00'),
            'time' => $this->temporalLexical($facets, '12:00:00'),
            'duration' => 'P1D',
            'gYear' => $this->temporalLexical($facets, '2024'),
            'gYearMonth' => $this->temporalLexical($facets, '2024-01'),
            'gMonth' => '--01',
            'gMonthDay' => '--01-01',
            'gDay' => '---01',
            'hexBinary' => '00',
            'base64Binary' => 'AA==',
            'anyURI' => $this->stringLexical($facets, 'http://example.com/'),
            'language' => $this->stringLexical($facets, 'en'),
            'QName' => $this->stringLexical($facets, 'name'),
            'NCName', 'Name', 'NMTOKEN', 'ID', 'IDREF', 'ENTITY' => $this->stringLexical($facets, 'sample'),
            default => $this->integerOrStringLexical($local, $facets),
        };
    }

    public function phpFromLexical(string $builtinType, string $lexical): mixed
    {
        $local = $this->localName($builtinType);

        if ($local === 'boolean') {
            return in_array(strtolower($lexical), ['true', '1'], true);
        }

        if (in_array($local, ['decimal', 'float', 'double'], true)) {
            return (float) $lexical;
        }

        if (in_array($local, self::INTEGER_TYPES, true)) {
            return (int) $lexical;
        }

        if (in_array($local, ['date', 'dateTime'], true)) {
            return new DateTimeImmutable($lexical);
        }

        return $lexical;
    }

    /**
     * @param list<Facet> $facets
     */
    private function integerOrStringLexical(string $local, array $facets): string
    {
        if (in_array($local, self::INTEGER_TYPES, true)) {
            return $this->integerLexical($local, $facets);
        }

        return $this->stringLexical($facets, 'sample');
    }

    private function definition(?QName $type): ?TypeDefinition
    {
        if ($type === null || $type->isBuiltin()) {
            return null;
        }

        return $this->set->type($type);
    }

    private function localName(string $builtinType): string
    {
        return str_starts_with($builtinType, 'xsd:') ? substr($builtinType, 4) : $builtinType;
    }

    /**
     * @return list<Facet>
     */
    private function constraintFacets(?QName $type): array
    {
        $facets = [];
        $visited = [];
        $current = $type;

        while ($current !== null && !$current->isBuiltin() && !isset($visited[$current->key()])) {
            $visited[$current->key()] = true;
            $definition = $this->set->type($current);

            if ($definition === null) {
                break;
            }

            if ($definition instanceof SimpleTypeDefinition) {
                foreach ($definition->facets as $facet) {
                    if ($facet->kind !== 'enumeration') {
                        $facets[] = $facet;
                    }
                }
            } elseif ($definition instanceof ComplexTypeDefinition) {
                foreach ($definition->facets as $facet) {
                    if ($facet->kind !== 'enumeration') {
                        $facets[] = $facet;
                    }
                }
            }

            $current = $this->baseType($definition);
        }

        return $facets;
    }

    private function enumeration(?QName $type): ?string
    {
        $visited = [];
        $current = $type;

        while ($current !== null && !$current->isBuiltin() && !isset($visited[$current->key()])) {
            $visited[$current->key()] = true;
            $definition = $this->set->type($current);

            if ($definition === null) {
                return null;
            }

            $enumerations = $definition instanceof SimpleTypeDefinition
                ? $definition->enumerationFacets()
                : ($definition instanceof ComplexTypeDefinition ? $definition->enumerationFacets() : []);

            if ($enumerations !== []) {
                return $enumerations[0]->value;
            }

            if ($definition instanceof SimpleTypeDefinition && $definition->isUnion && $definition->unionMemberTypes !== []) {
                $current = $definition->unionMemberTypes[0];

                continue;
            }

            $current = $this->baseType($definition);
        }

        return null;
    }

    private function baseLexical(?QName $type): ?string
    {
        $visited = [];
        $current = $type;

        while ($current !== null && !isset($visited[$current->key()])) {
            if ($current->isBuiltin()) {
                return 'xsd:' . $current->localName;
            }

            $visited[$current->key()] = true;
            $definition = $this->set->type($current);

            if ($definition === null) {
                return null;
            }

            if ($definition instanceof SimpleTypeDefinition && $definition->isUnion && $definition->unionMemberTypes !== []) {
                $current = $definition->unionMemberTypes[0];

                continue;
            }

            $current = $this->baseType($definition);
        }

        return null;
    }

    private function baseType(TypeDefinition $definition): ?QName
    {
        if ($definition instanceof SimpleTypeDefinition) {
            return $definition->restrictionBase ?? $definition->listItemType;
        }

        if ($definition instanceof ComplexTypeDefinition) {
            return $definition->extensionBase ?? $definition->restrictionBase;
        }

        return null;
    }

    private function listLexical(QName $type, SimpleTypeDefinition $definition): string
    {
        $itemValue = $this->sampleLexical($definition->listItemType);
        $facets = $this->constraintFacets($type);
        $min = $this->intFacet($facets, 'length') ?? $this->intFacet($facets, 'minLength') ?? 1;
        $max = $this->intFacet($facets, 'length') ?? $this->intFacet($facets, 'maxLength');
        $count = max(1, $min);

        if ($max !== null) {
            $count = min($count, $max);
        }

        $value = implode(' ', array_fill(0, max(1, $count), $itemValue));
        $patterns = $this->facetValues($facets, 'pattern');

        if ($patterns !== [] && !$this->matchesPatterns($value, $patterns)) {
            throw new SampleGenerationException(sprintf(
                'Cannot generate a list value that matches pattern(s) %s.',
                implode(', ', $patterns),
            ));
        }

        return $value;
    }

    /**
     * @param list<Facet> $facets
     */
    private function booleanLexical(array $facets): string
    {
        $enumeration = $this->firstFacetValue($facets, 'enumeration');

        if ($enumeration !== null) {
            return $enumeration;
        }

        return 'false';
    }

    /**
     * @param list<Facet> $facets
     */
    private function integerLexical(string $local, array $facets): string
    {
        $candidate = match ($local) {
            'positiveInteger' => 1,
            'negativeInteger' => -1,
            default => 0,
        };

        $minInclusive = $this->numericFacet($facets, 'minInclusive');
        $minExclusive = $this->numericFacet($facets, 'minExclusive');
        $maxInclusive = $this->numericFacet($facets, 'maxInclusive');
        $maxExclusive = $this->numericFacet($facets, 'maxExclusive');

        if ($minInclusive !== null) {
            $candidate = max($candidate, (int) ceil($minInclusive));
        }

        if ($minExclusive !== null) {
            $candidate = max($candidate, (int) floor($minExclusive) + 1);
        }

        if ($maxInclusive !== null) {
            $candidate = min($candidate, (int) floor($maxInclusive));
        }

        if ($maxExclusive !== null) {
            $candidate = min($candidate, (int) ceil($maxExclusive) - 1);
        }

        if (!$this->withinNumericFacets((float) $candidate, $facets)) {
            throw new SampleGenerationException(sprintf(
                'Cannot generate an %s value that satisfies the declared numeric facets.',
                $local,
            ));
        }

        return (string) $candidate;
    }

    /**
     * @param list<Facet> $facets
     */
    private function decimalLexical(array $facets): string
    {
        $candidates = [0.0];

        foreach (['minInclusive', 'maxInclusive', 'minExclusive', 'maxExclusive'] as $kind) {
            $value = $this->numericFacet($facets, $kind);

            if ($value === null) {
                continue;
            }

            $candidates[] = match ($kind) {
                'minExclusive' => $value + 0.5,
                'maxExclusive' => $value - 0.5,
                default => $value,
            };
        }

        $lower = $this->numericFacet($facets, 'minInclusive') ?? $this->numericFacet($facets, 'minExclusive');
        $upper = $this->numericFacet($facets, 'maxInclusive') ?? $this->numericFacet($facets, 'maxExclusive');

        if ($lower !== null && $upper !== null) {
            $candidates[] = ($lower + $upper) / 2.0;
        }

        $fractionDigits = $this->intFacet($facets, 'fractionDigits');

        foreach ($candidates as $candidate) {
            if ($fractionDigits !== null) {
                $candidate = round($candidate, $fractionDigits);
            }

            if ($this->withinNumericFacets($candidate, $facets)) {
                return $this->formatDecimal($candidate);
            }
        }

        throw new SampleGenerationException('Cannot generate a decimal value that satisfies the declared numeric facets.');
    }

    /**
     * @param list<Facet> $facets
     */
    private function temporalLexical(array $facets, string $default): string
    {
        $min = $this->firstFacetValue($facets, 'minInclusive');
        $max = $this->firstFacetValue($facets, 'maxInclusive');

        if ($min !== null && $default < $min) {
            $default = $min;
        }

        if ($max !== null && $default > $max) {
            $default = $max;
        }

        return $default;
    }

    /**
     * @param list<Facet> $facets
     */
    private function stringLexical(array $facets, string $default = 'sample'): string
    {
        $patterns = $this->facetValues($facets, 'pattern');

        if ($patterns === []) {
            $min = $this->intFacet($facets, 'length') ?? $this->intFacet($facets, 'minLength') ?? 0;
            $max = $this->intFacet($facets, 'length') ?? $this->intFacet($facets, 'maxLength');
            $length = max(1, $min);

            if ($max !== null) {
                $length = min($length, $max);
            }

            if ($length >= 1) {
                return str_repeat('A', $length);
            }

            return '';
        }

        $min = $this->intFacet($facets, 'length') ?? $this->intFacet($facets, 'minLength') ?? 0;
        $max = $this->intFacet($facets, 'length') ?? $this->intFacet($facets, 'maxLength');

        return $this->patternedString($patterns, $default, $min, $max);
    }

    /**
     * @param list<string> $patterns
     */
    private function patternedString(array $patterns, string $default, int $min, ?int $max): string
    {
        $candidates = [$default, '', 'A', 'a', '0', '1', 'AB', 'AA', 'aa', 'ab', 'ABC', 'abc', 'A1', 'a1', '123', 'test', 'Test', 'TST', 'foo', 'bar', 'example', '2024-01-15', '2024-01-15T12:00:00'];
        $alphabet = ['A', 'a', '0', '1', 'B', 'C', 'Z', 'z', 'x', 'X', '_', '-', '.'];
        $lengthStart = max(0, $min);
        $lengthEnd = $max ?? max($lengthStart + 8, 12);
        $lengthEnd = min($lengthEnd, 32);

        for ($length = $lengthStart; $length <= $lengthEnd; $length++) {
            foreach ($alphabet as $char) {
                $candidates[] = str_repeat($char, $length);
            }

            $candidates[] = substr(str_repeat('AB', intdiv($length, 2) + 1), 0, $length);
            $candidates[] = substr(str_repeat('a1', intdiv($length, 2) + 1), 0, $length);
            $candidates[] = $length > 0 ? 'A' . str_repeat('0', $length - 1) : '';
        }

        foreach (array_values(array_unique($candidates)) as $candidate) {
            $length = mb_strlen($candidate);

            if ($length < $min || ($max !== null && $length > $max)) {
                continue;
            }

            if ($this->matchesPatterns($candidate, $patterns)) {
                return $candidate;
            }
        }

        throw new SampleGenerationException(sprintf(
            'Cannot generate a string that matches pattern(s) %s.',
            implode(', ', $patterns),
        ));
    }

    /**
     * @param list<string> $patterns
     */
    private function matchesPatterns(string $value, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $regex = $this->toPcre($pattern);

            if ($regex === null || $regex === '') {
                throw new SampleGenerationException(sprintf('Unsupported XSD pattern "%s".', $pattern));
            }

            if (preg_match($regex, $value) !== 1) {
                return false;
            }
        }

        return true;
    }

    private function toPcre(string $pattern): ?string
    {
        $pattern = str_replace(
            ['\\i', '\\c', '\\I', '\\C'],
            ['[A-Za-z_]', '[A-Za-z0-9._-]', '[^A-Za-z_]', '[^A-Za-z0-9._-]'],
            $pattern,
        );
        $pattern = str_replace('~', '\\~', $pattern);
        $regex = '~(?:' . $pattern . ')~u';

        return @preg_match($regex, '') === false ? null : $regex;
    }

    /**
     * @param list<Facet> $facets
     */
    private function withinNumericFacets(float $value, array $facets): bool
    {
        $minInclusive = $this->numericFacet($facets, 'minInclusive');
        $minExclusive = $this->numericFacet($facets, 'minExclusive');
        $maxInclusive = $this->numericFacet($facets, 'maxInclusive');
        $maxExclusive = $this->numericFacet($facets, 'maxExclusive');

        if ($minInclusive !== null && $value < $minInclusive) {
            return false;
        }

        if ($minExclusive !== null && $value <= $minExclusive) {
            return false;
        }

        if ($maxInclusive !== null && $value > $maxInclusive) {
            return false;
        }

        if ($maxExclusive !== null && $value >= $maxExclusive) {
            return false;
        }

        return true;
    }

    private function formatDecimal(float $value): string
    {
        if ($value === 0.0) {
            return '0';
        }

        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }

    /**
     * @param list<Facet> $facets
     */
    private function intFacet(array $facets, string $kind): ?int
    {
        $value = $this->firstFacetValue($facets, $kind);

        return $value !== null && preg_match('/^-?\d+$/', $value) === 1 ? (int) $value : null;
    }

    /**
     * @param list<Facet> $facets
     */
    private function numericFacet(array $facets, string $kind): ?float
    {
        $value = $this->firstFacetValue($facets, $kind);

        return $value !== null && is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param list<Facet> $facets
     */
    private function firstFacetValue(array $facets, string $kind): ?string
    {
        foreach ($facets as $facet) {
            if ($facet->kind === $kind) {
                return $facet->value;
            }
        }

        return null;
    }

    /**
     * @param list<Facet> $facets
     * @return list<string>
     */
    private function facetValues(array $facets, string $kind): array
    {
        $values = [];

        foreach ($facets as $facet) {
            if ($facet->kind === $kind) {
                $values[] = $facet->value;
            }
        }

        return $values;
    }
}
