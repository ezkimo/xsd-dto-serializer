<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use MMNewmedia\XsdDtoSerializer\Tests\Support\GenerationTestCase;

final class CliBinAutoloadTest extends GenerationTestCase
{
    public function testBinResolvesAutoloaderWhenInstalledAsDependency(): void
    {
        $projectDir = self::temporaryDirectory();
        $packageDir = $projectDir . '/vendor/acme/xsd-dto-serializer';

        try {
            mkdir($packageDir . '/bin', 0777, true);

            $script = file_get_contents(dirname(__DIR__, 2) . '/bin/xsd-dto');
            self::assertIsString($script);
            file_put_contents($packageDir . '/bin/xsd-dto', $script);
            chmod($packageDir . '/bin/xsd-dto', 0755);

            $projectAutoload = realpath(dirname(__DIR__, 2) . '/vendor/autoload.php');
            self::assertIsString($projectAutoload);

            file_put_contents(
                $projectDir . '/vendor/autoload.php',
                "<?php\n\ndeclare(strict_types=1);\n\nrequire " . var_export($projectAutoload, true) . ";\n",
            );

            $result = self::runPhpScript($packageDir . '/bin/xsd-dto', ['help'], $projectDir);

            self::assertSame(0, $result['exit'], $result['stderr'] . $result['stdout']);
            self::assertStringContainsString('Usage: xsd-dto <command> [options]', $result['stdout']);
            self::assertSame('', $result['stderr']);
        } finally {
            self::removeDirectory($projectDir);
        }
    }

    public function testBinResolvesAutoloaderInStandaloneCheckout(): void
    {
        $script = realpath(dirname(__DIR__, 2) . '/bin/xsd-dto');
        self::assertIsString($script);

        $result = self::runPhpScript($script, ['help'], dirname(__DIR__, 2));

        self::assertSame(0, $result['exit'], $result['stderr'] . $result['stdout']);
        self::assertStringContainsString('Usage: xsd-dto <command> [options]', $result['stdout']);
        self::assertSame('', $result['stderr']);
    }

    /**
     * @param list<string> $args
     * @return array{stdout: string, stderr: string, exit: int}
     */
    private static function runPhpScript(string $script, array $args, string $workingDirectory): array
    {
        $command = array_merge([PHP_BINARY, $script], $args);
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptorSpec, $pipes, $workingDirectory);
        self::assertIsResource($process);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return [
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
            'exit' => $exit,
        ];
    }
}
