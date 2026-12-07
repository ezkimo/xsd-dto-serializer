<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use MMNewmedia\XsdDtoSerializer\Config\ConfigLoader;
use MMNewmedia\XsdDtoSerializer\Generator;
use MMNewmedia\XsdDtoSerializer\Tests\Support\GenerationTestCase;

final class DemoExampleTest extends GenerationTestCase
{
    public function testDemoConfigurationGeneratesNeutralModel(): void
    {
        $outputDir = self::temporaryDirectory();

        try {
            $config = (new ConfigLoader())->load(
                dirname(__DIR__, 2) . '/examples/demo/xsd-dto.php',
                [
                    'outputDir' => $outputDir,
                    'reportPath' => $outputDir . '/report.json',
                ],
            );

            ob_start();
            $exit = (new Generator($config))->run();
            $summary = (string) ob_get_clean();

            self::assertSame(0, $exit, 'Demo generation failed.');
            self::assertStringContainsString('Types: 6 (4 complex, 2 simple, 0 simple-content); enums: 1; roots: 1.', $summary);
            self::assertStringContainsString('Diagnostics: 0 error(s), 0 warning(s), 0 info.', $summary);

            $files = self::generatedPhpFiles($outputDir);

            self::assertContains('Dto/V1_0/Order/Order.php', $files);
            self::assertContains('Dto/V1_0/Order/OrderRoot.php', $files);
            self::assertContains('Enum/Status.php', $files);

            /** @var array{
             *   generator: array{schemaSet: string},
             *   summary: array{roots: int},
             * } $report
             */
            $report = json_decode(
                (string) file_get_contents($outputDir . '/report.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertSame('Demo', $report['generator']['schemaSet']);
            self::assertSame(1, $report['summary']['roots']);
        } finally {
            self::removeDirectory($outputDir);
        }
    }
}
