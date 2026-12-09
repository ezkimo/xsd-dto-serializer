<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use MMNewmedia\XsdDtoSerializer\Cli\GenerateCommand;
use MMNewmedia\XsdDtoSerializer\Tests\Support\GenerationTestCase;

final class CliValidationTest extends GenerationTestCase
{
    public function testValidateFlagEnablesValidationWhenConfigDisablesIt(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            $configPath = $outputDir . '/config.php';
            self::writeConfig($configPath, $outputDir, 'CliValidationOn', false);

            ob_start();
            $exit = (new GenerateCommand())->run([
                'xsd-dto',
                'generate',
                '--config',
                $configPath,
                '--validate',
            ]);
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, $summary);
            self::assertStringContainsString('Validation: 1 checked, 1 valid', $summary);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    public function testNoValidateFlagDisablesValidationWhenConfigEnablesIt(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            $configPath = $outputDir . '/config.php';
            self::writeConfig($configPath, $outputDir, 'CliValidationOff', true);

            ob_start();
            $exit = (new GenerateCommand())->run([
                'xsd-dto',
                'generate',
                '--config',
                $configPath,
                '--no-validate',
            ]);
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

            self::assertFalse($report['config']['validate']);
            self::assertArrayNotHasKey('validation', $report);
        } finally {
            self::removeDirectory($outputDir);
        }
    }

    private static function writeConfig(
        string $configPath,
        string $outputDir,
        string $modelNamespace,
        bool $validate,
    ): void {
        $config = [
            'sources' => [dirname(__DIR__) . '/Fixtures/Schema/Validation/valid.xsd'],
            'outputDir' => $outputDir,
            'roots' => '*',
            'modelNamespace' => 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\' . $modelNamespace,
            'versionFolder' => 'V1_0',
            'enumNamespace' => 'MMNewmedia\\XsdDtoSerializer\\Tests\\Generated\\' . $modelNamespace . '\\Enum',
            'prefixMap' => ['urn:test:validsample' => 'VALID_SAMPLE'],
            'folderMap' => ['urn:test:validsample' => 'Validation'],
            'namespaceUriBase' => 'urn:test:',
            'reportPath' => $outputDir . '/report.json',
            'validate' => $validate,
        ];

        file_put_contents($configPath, "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n");
    }
}
