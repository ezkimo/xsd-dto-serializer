<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Writer;

use MMNewmedia\XsdDtoSerializer\Emit\GeneratedFile;
use RuntimeException;

final class FileWriter
{
    public function __construct(private readonly string $outputDir)
    {
    }

    /**
     * @param list<GeneratedFile> $files
     * @return list<string>
     */
    public function write(array $files): array
    {
        $root = rtrim($this->outputDir, '/\\');

        if ($root === '') {
            $root = '.';
        }

        if (!is_dir($root) && !mkdir($root, 0777, true) && !is_dir($root)) {
            throw new RuntimeException(sprintf('Cannot create output directory "%s".', $root));
        }

        $written = [];

        foreach ($files as $file) {
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file->relativePath);
            $directory = dirname($path);

            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf('Cannot create directory "%s".', $directory));
            }

            if (file_put_contents($path, $file->code) === false) {
                throw new RuntimeException(sprintf('Cannot write generated file "%s".', $path));
            }

            $written[] = $path;
        }

        return $written;
    }
}
