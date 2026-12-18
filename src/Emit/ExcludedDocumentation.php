<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Emit;

use MMNewmedia\XsdDtoSerializer\Generation\ExcludedMember;

final class ExcludedDocumentation
{
    /**
     * Appends excluded-namespace notes to the original XSD documentation.
     *
     * @param list<ExcludedMember> $omittedMembers
     * @param list<ExcludedMember> $fallbackMembers
     */
    public static function append(?string $base, array $omittedMembers, array $fallbackMembers): ?string
    {
        $lines = [];

        if ($base !== null && trim($base) !== '') {
            $lines[] = trim($base);
        }

        if ($omittedMembers !== []) {
            $lines[] = '';
            $lines[] = 'Nicht implementierte Elemente (ausgeschlossene Namespaces):';
            self::appendMembers($lines, $omittedMembers);
        }

        if ($fallbackMembers !== []) {
            $lines[] = '';
            $lines[] = 'Als xsd:string implementierte Elemente (ausgeschlossene Namespaces):';
            self::appendMembers($lines, $fallbackMembers);
        }

        if ($lines === []) {
            return null;
        }

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $lines
     * @param list<ExcludedMember> $members
     */
    private static function appendMembers(array &$lines, array $members): void
    {
        $last = array_key_last($members);

        foreach ($members as $index => $member) {
            $lines[] = $member->label() . ($index === $last ? '' : ',');
        }
    }
}
