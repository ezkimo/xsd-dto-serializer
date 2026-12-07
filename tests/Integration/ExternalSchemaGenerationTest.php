<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use MMNewmedia\XsdDtoSerializer\Config\ConfigLoader;
use MMNewmedia\XsdDtoSerializer\Generator;
use MMNewmedia\XsdDtoSerializer\Tests\Support\GenerationTestCase;
use PhpParser\ParserFactory;

final class ExternalSchemaGenerationTest extends GenerationTestCase
{
    public function testExternalSchemaSetGeneratesParsablePhp(): void
    {
        $configPath = getenv('XSD_DTO_EXTERNAL_CONFIG');

        if (!is_string($configPath) || $configPath === '') {
            self::markTestSkipped('Set XSD_DTO_EXTERNAL_CONFIG to a generator config to run this smoke test.');
        }

        $outputDir = self::temporaryDirectory();

        try {
            $config = (new ConfigLoader())->load($configPath, [
                'outputDir' => $outputDir,
                'reportPath' => $outputDir . '/report.json',
            ]);

            ob_start();
            $exit = (new Generator($config))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, "External schema generation failed:\n" . $summary);
            self::assertFileExists($outputDir . '/report.json');

            $files = self::generatedPhpFiles($outputDir);

            self::assertNotSame([], $files, 'The external schema set produced no PHP files.');

            $parser = (new ParserFactory())->createForNewestSupportedVersion();

            foreach ($files as $file) {
                $parser->parse((string) file_get_contents($outputDir . '/' . $file));
            }
        } finally {
            self::removeDirectory($outputDir);
        }
    }
}
