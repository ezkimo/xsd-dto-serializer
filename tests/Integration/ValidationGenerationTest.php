<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use MMNewmedia\XsdDtoSerializer\Config\GenerationConfig;
use MMNewmedia\XsdDtoSerializer\Generator;
use MMNewmedia\XsdDtoSerializer\Tests\Support\GenerationTestCase;

final class ValidationGenerationTest extends GenerationTestCase
{
    public function testValidRootPassesXmlValidation(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::fixtureConfig(
                $outputDir,
                'valid.xsd',
                'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\ValidationValid',
                'urn:test:validsample',
                'VALID_SAMPLE',
                true,
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, $summary);
            self::assertStringContainsString(
                'Validation: 1 checked, 1 valid, 0 invalid, 0 error(s), 0 skipped.',
                $summary,
            );

            /** @var array{validation: array{checked: int, valid: int, invalid: int, skipped: int, errors: int, roots: list<array{status: string, name: string}>}} $report */
            $report = json_decode(
                (string) file_get_contents($outputDir . '/report.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertSame(1, $report['validation']['checked']);
            self::assertSame(1, $report['validation']['valid']);
            self::assertSame(0, $report['validation']['invalid']);
            self::assertSame('valid', $report['validation']['roots'][0]['status']);
            self::assertSame('document', $report['validation']['roots'][0]['name']);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testSampleValuesHonourFixedEnumerationsAndFacets(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::fixtureConfig(
                $outputDir,
                'facets.xsd',
                'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\ValidationFacets',
                'urn:test:facetsample',
                'FACET_SAMPLE',
                true,
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, $summary);
            self::assertStringContainsString(
                'Validation: 1 checked, 1 valid, 0 invalid, 0 error(s), 0 skipped.',
                $summary,
            );
            self::assertStringContainsString('Diagnostics: 0 error(s), 0 warning(s), 0 info.', $summary);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testDateTimeElementsAndAttributesValidate(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::fixtureConfig(
                $outputDir,
                'datetime.xsd',
                'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\ValidationDateTime',
                'urn:test:datetimesample',
                'DATETIME_SAMPLE',
                true,
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, $summary);
            self::assertStringContainsString(
                'Validation: 1 checked, 1 valid, 0 invalid, 0 error(s), 0 skipped.',
                $summary,
            );
            self::assertStringContainsString('Diagnostics: 0 error(s), 0 warning(s), 0 info.', $summary);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testInvalidRootFailsTheRun(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::fixtureConfig(
                $outputDir,
                'invalid.xsd',
                'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\ValidationInvalid',
                'urn:test:invalidsample',
                'INVALID_SAMPLE',
                true,
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(1, $exit, $summary);
            self::assertStringContainsString(
                'Validation: 1 checked, 0 valid, 1 invalid, 0 error(s), 0 skipped.',
                $summary,
            );
            self::assertStringContainsString('Diagnostics: 2 error(s), 0 warning(s), 0 info.', $summary);

            /** @var array{
             *   validation: array{checked: int, valid: int, invalid: int, skipped: int, errors: int, roots: list<array{status: string, name: string, issues: list<array{message: string}>}>},
             *   diagnostics: array{items: list<array{code: string, severity: string}>}
             * } $report
             */
            $report = json_decode(
                (string) file_get_contents($outputDir . '/report.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertSame(1, $report['validation']['invalid']);
            self::assertSame('invalid', $report['validation']['roots'][0]['status']);
            self::assertStringContainsString(
                "The attribute 'Code' is not allowed",
                $report['validation']['roots'][0]['issues'][0]['message'],
            );

            self::assertContains('validation-invalid', array_column($report['diagnostics']['items'], 'code'));
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testSimpleRootIsSkippedWithWarning(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::fixtureConfig(
                $outputDir,
                'skip.xsd',
                'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\ValidationSkip',
                'urn:test:skipsample',
                'SKIP_SAMPLE',
                true,
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, $summary);
            self::assertStringContainsString(
                'Validation: 0 checked, 0 valid, 0 invalid, 0 error(s), 1 skipped.',
                $summary,
            );
            self::assertStringContainsString('Diagnostics: 0 error(s), 2 warning(s), 0 info.', $summary);

            /** @var array{validation: array{skipped: int, roots: list<array{status: string}>}} $report */
            $report = json_decode(
                (string) file_get_contents($outputDir . '/report.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertSame(1, $report['validation']['skipped']);
            self::assertSame('skipped', $report['validation']['roots'][0]['status']);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testRequiredWildcardRootIsSkippedWithWarning(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::fixtureConfig(
                $outputDir,
                'wildcard.xsd',
                'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\ValidationWildcard',
                'urn:test:wildcardsample',
                'WILDCARD_SAMPLE',
                true,
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, $summary);
            self::assertStringContainsString(
                'Validation: 0 checked, 0 valid, 0 invalid, 0 error(s), 1 skipped.',
                $summary,
            );
            self::assertStringContainsString('Diagnostics: 0 error(s), 1 warning(s), 0 info.', $summary);

            /** @var array{validation: array{skipped: int, roots: list<array{status: string, message: string}>}} $report */
            $report = json_decode(
                (string) file_get_contents($outputDir . '/report.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertSame(1, $report['validation']['skipped']);
            self::assertSame('skipped', $report['validation']['roots'][0]['status']);
            self::assertStringContainsString('xsd:any', $report['validation']['roots'][0]['message']);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testValidationIsDisabledByDefault(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            ob_start();
            $exit = (new Generator(self::fixtureConfig(
                $outputDir,
                'valid.xsd',
                'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\ValidationDisabled',
                'urn:test:validsample',
                'VALID_SAMPLE',
                false,
            )))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, $summary);
            self::assertStringNotContainsString('Validation:', $summary);

            /** @var array{config: array{validate: bool}} $report */
            $report = json_decode(
                (string) file_get_contents($outputDir . '/report.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertArrayNotHasKey('validation', $report);
            self::assertFalse($report['config']['validate']);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    private static function fixtureConfig(
        string $outputDir,
        string $fixture,
        string $modelNamespace,
        string $namespaceUri,
        string $namespaceCase,
        bool $validate,
    ): GenerationConfig {
        return new GenerationConfig(
            sources: [dirname(__DIR__) . '/Fixtures/Schema/Validation/' . $fixture],
            outputDir: $outputDir,
            roots: '*',
            modelNamespace: $modelNamespace,
            versionFolder: 'V1_0',
            enumNamespace: $modelNamespace . 'Enum',
            prefixMap: [
                $namespaceUri => $namespaceCase,
            ],
            folderMap: [
                $namespaceUri => 'Validation',
            ],
            namespaceUriBase: 'urn:test:',
            reportPath: $outputDir . '/report.json',
            validate: $validate,
        );
    }
}
