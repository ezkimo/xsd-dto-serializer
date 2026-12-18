<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Unit\Cli;

use MMNewmedia\XsdDtoSerializer\Cli\CliExcludedMemberDecision;
use MMNewmedia\XsdDtoSerializer\Generation\ExcludedMember;
use MMNewmedia\XsdDtoSerializer\Schema\QName;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CliExcludedMemberDecisionTest extends TestCase
{
    public function testYesAnswerReturnsTrueAndPrintsPrompt(): void
    {
        $input = self::stream("y\n");
        $output = self::stream();

        try {
            $decision = new CliExcludedMemberDecision($input, $output, true);

            self::assertTrue($decision->shouldImplementAsString(self::member()));
            self::assertStringContainsString(
                'Element "{urn:un:unece:uncefact:documentation:2}Label" (property "label") in class "App\\Invoice" references excluded namespace "urn:un:unece:uncefact:documentation:2" via type "{urn:un:unece:uncefact:documentation:2}DocumentationType" and has minOccurs="1".',
                self::contents($output),
            );
            self::assertStringContainsString('Implement it as xsd:string? [y/n]', self::contents($output));
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    public function testNoAnswerReturnsFalse(): void
    {
        $input = self::stream("no\n");
        $output = self::stream();

        try {
            $decision = new CliExcludedMemberDecision($input, $output, true);

            self::assertFalse($decision->shouldImplementAsString(self::member()));
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    public function testInvalidAnswerIsAskedAgain(): void
    {
        $input = self::stream("maybe\nyes\n");
        $output = self::stream();

        try {
            $decision = new CliExcludedMemberDecision($input, $output, true);

            self::assertTrue($decision->shouldImplementAsString(self::member()));
            self::assertStringContainsString('Please answer with y or n:', self::contents($output));
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    public function testNonInteractiveExecutionFailsWithClearError(): void
    {
        $decision = new CliExcludedMemberDecision(interactive: false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('CLI is not interactive');

        $decision->shouldImplementAsString(self::member());
    }

    private static function member(): ExcludedMember
    {
        $namespace = 'urn:un:unece:uncefact:documentation:2';

        return new ExcludedMember(
            ownerClass: 'App\\Invoice',
            propertyName: 'label',
            name: new QName($namespace, 'Label'),
            type: new QName($namespace, 'DocumentationType'),
            excludedNamespace: $namespace,
            sourceFile: 'schema.xsd',
        );
    }

    /**
     * @return resource
     */
    private static function stream(string $content = '')
    {
        $stream = fopen('php://memory', 'r+');
        self::assertNotFalse($stream);

        if ($content !== '') {
            fwrite($stream, $content);
            rewind($stream);
        }

        return $stream;
    }

    /**
     * @param resource $stream
     */
    private static function contents(mixed $stream): string
    {
        rewind($stream);

        return (string) stream_get_contents($stream);
    }
}
