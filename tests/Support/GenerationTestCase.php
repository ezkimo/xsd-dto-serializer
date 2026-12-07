<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Support;

use DOMXPath;
use PHPUnit\Framework\TestCase;

abstract class GenerationTestCase extends TestCase
{
    protected static function temporaryDirectory(): string
    {
        $path = sys_get_temp_dir() . '/xsd-dto-test-' . bin2hex(random_bytes(8));

        if (!mkdir($path, 0777, true) && !is_dir($path)) {
            self::fail(sprintf('Cannot create temporary directory "%s".', $path));
        }

        return $path;
    }

    protected static function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (self::fileInfoIterator($directory, \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($directory);
    }

    /**
     * @return list<string>
     */
    protected static function generatedPhpFiles(string $directory): array
    {
        $files = [];

        foreach (self::fileInfoIterator($directory) as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
        }

        sort($files, SORT_STRING);

        return $files;
    }

    protected static function registerGeneratedAutoloader(string $outputDir, string $prefix = 'MMNewmedia\\'): void
    {
        spl_autoload_register(static function (string $class) use ($outputDir, $prefix): void {
            if (!str_starts_with($class, $prefix)) {
                return;
            }

            $file = $outputDir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

            if (is_file($file)) {
                require $file;
            }
        });
    }

    protected static function query(DOMXPath $xpath, string $expression): \DOMNodeList
    {
        $nodes = $xpath->query($expression);

        if ($nodes === false) {
            self::fail(sprintf('Invalid XPath expression "%s".', $expression));
        }

        return $nodes;
    }

    protected static function textAt(DOMXPath $xpath, string $expression): ?string
    {
        $node = self::query($xpath, $expression)->item(0);

        return $node instanceof \DOMElement ? $node->textContent : null;
    }

    /**
     * @return \Generator<int, \SplFileInfo>
     */
    private static function fileInfoIterator(string $directory, int $mode = \RecursiveIteratorIterator::LEAVES_ONLY): \Generator
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            $mode,
        );

        /** @psalm-suppress MixedAssignment SPL stubs type RecursiveIteratorIterator values as mixed. */
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo) {
                yield $file;
            }
        }
    }
}
