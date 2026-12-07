<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Support;

final class NameConverter
{
    /**
     * PHP reserved words that cannot be used as enum case names.
     *
     * @var array<string, true>
     */
    private const RESERVED_CASES = [
        'ABSTRACT' => true,
        'AND' => true,
        'ARRAY' => true,
        'AS' => true,
        'BREAK' => true,
        'CALLABLE' => true,
        'CASE' => true,
        'CATCH' => true,
        'CLASS' => true,
        'CLONE' => true,
        'CONST' => true,
        'CONTINUE' => true,
        'DECLARE' => true,
        'DEFAULT' => true,
        'DO' => true,
        'ECHO' => true,
        'ELSE' => true,
        'ELSEIF' => true,
        'EMPTY' => true,
        'ENDDECLARE' => true,
        'ENDFOR' => true,
        'ENDFOREACH' => true,
        'ENDIF' => true,
        'ENDSWITCH' => true,
        'ENDWHILE' => true,
        'ENUM' => true,
        'EVAL' => true,
        'EXIT' => true,
        'EXTENDS' => true,
        'FINAL' => true,
        'FINALLY' => true,
        'FN' => true,
        'FOR' => true,
        'FOREACH' => true,
        'FUNCTION' => true,
        'GLOBAL' => true,
        'GOTO' => true,
        'IF' => true,
        'IMPLEMENTS' => true,
        'INCLUDE' => true,
        'INSTANCEOF' => true,
        'INSTEADOF' => true,
        'INTERFACE' => true,
        'ISSET' => true,
        'LIST' => true,
        'MATCH' => true,
        'NAMESPACE' => true,
        'NEW' => true,
        'OR' => true,
        'PRINT' => true,
        'PRIVATE' => true,
        'PROTECTED' => true,
        'PUBLIC' => true,
        'READONLY' => true,
        'REQUIRE' => true,
        'RETURN' => true,
        'STATIC' => true,
        'SWITCH' => true,
        'THROW' => true,
        'TRAIT' => true,
        'TRY' => true,
        'UNSET' => true,
        'USE' => true,
        'VAR' => true,
        'WHILE' => true,
        'XOR' => true,
        'YIELD' => true,
    ];

    /**
     * @param list<string> $stripPrefixes
     */
    public function __construct(private readonly array $stripPrefixes = [])
    {
    }

    public function className(string $localName): string
    {
        $name = $localName;

        foreach ($this->stripPrefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($name, $prefix)) {
                $name = substr($name, strlen($prefix));
                break;
            }
        }

        $name = $this->sanitizeIdentifier($name);

        if ($name === '') {
            return 'AnonymousType';
        }

        // Keep acronyms intact, but turn a trailing ID into the conventional Id suffix.
        if (str_ends_with($name, 'ID') && strlen($name) > 2) {
            $name = substr($name, 0, -2) . 'Id';
        } elseif (in_array($name, ['IBAN', 'BIC'], true)) {
            $name = ucfirst(strtolower($name));
        }

        if (ctype_digit($name[0])) {
            $name = 'Type' . $name;
        }

        return ucfirst($name);
    }

    public function propertyName(string $elementName): string
    {
        $tokens = $this->tokens($elementName);

        if ($tokens === []) {
            return 'value';
        }

        $first = array_shift($tokens);
        $name = strtolower($first);

        foreach ($tokens as $token) {
            $name .= ucfirst(strtolower($token));
        }

        $name = $this->sanitizeIdentifier($name);

        if ($name === '') {
            return 'value';
        }

        if (ctype_digit($name[0])) {
            $name = 'value' . $name;
        }

        return $name;
    }

    public function enumCaseName(string $value, ?string $documentation = null, int $index = 1): string
    {
        $candidate = $this->normalizeCase($value);

        // Values without any alphabetic character (e.g. "0") carry no usable
        // case name. Fall back to the enumeration's German documentation.
        if (($candidate === '' || preg_match('/[A-Za-z]/', $candidate) !== 1) && $documentation !== null) {
            $documented = $this->normalizeCase($documentation);

            if ($documented !== '' && preg_match('/[A-Za-z]/', $documented) === 1) {
                $candidate = $documented;
            }
        }

        if ($candidate === '') {
            $candidate = 'VALUE_' . $index;
        }

        if (ctype_digit($candidate[0])) {
            $candidate = 'VALUE_' . $candidate;
        }

        if (isset(self::RESERVED_CASES[$candidate])) {
            $candidate = 'VALUE_' . $candidate;
        }

        return $candidate;
    }

    /**
     * @return list<string>
     */
    private function tokens(string $value): array
    {
        $value = preg_replace('/[^A-Za-z0-9]+/', ' ', $value) ?? '';
        $value = trim($value);

        if ($value === '') {
            return [];
        }

        preg_match_all('/[A-Z]+(?![a-z])|[A-Z]?[a-z]+|[0-9]+/', $value, $matches);

        return array_values(array_filter(
            $matches[0] ?? [],
            static fn (string $token): bool => $token !== '',
        ));
    }

    private function normalizeCase(string $value): string
    {
        $value = $this->transliterate($value);
        $value = preg_replace('/[^A-Za-z0-9]+/', '_', $value) ?? '';
        $value = trim($value, '_');

        if ($value === '') {
            return '';
        }

        $value = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $value) ?? $value;
        $value = preg_replace('/(?<=[A-Z])(?=[A-Z][a-z])/', '_', $value) ?? $value;
        $value = strtoupper($value);
        $value = preg_replace('/_+/', '_', $value) ?? $value;
        $value = trim($value, '_');

        return $value;
    }

    private function transliterate(string $value): string
    {
        return strtr($value, [
            'ä' => 'ae',
            'Ä' => 'Ae',
            'ö' => 'oe',
            'Ö' => 'Oe',
            'ü' => 'ue',
            'Ü' => 'Ue',
            'ß' => 'ss',
        ]);
    }

    private function sanitizeIdentifier(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9_]/', '', $value) ?? '';

        return trim($value, '_');
    }
}
