<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Config;

final class ConfigLoader
{
    /**
     * The configuration file is intentionally executable PHP supplied by the
     * caller; including it is the documented contract of this loader.
     *
     * @param array<string, mixed> $overrides
     */
    public function load(?string $path, array $overrides = []): GenerationConfig
    {
        /** @var array<string, mixed> $data */
        $data = [];

        if ($path !== null) {
            if (!is_file($path)) {
                throw new ConfigException(sprintf('Config file "%s" does not exist.', $path));
            }

            /**
             * The config file may return any value, so Psalm cannot infer its type.
             *
             * @psalm-suppress UnresolvableInclude
             * @psalm-suppress MixedAssignment
             */
            $loaded = require $this->trustedConfigPath($path);

            if ($loaded instanceof GenerationConfig) {
                $data = $loaded->toArray();
            } elseif (is_array($loaded)) {
                foreach (array_keys($loaded) as $key) {
                    if (is_string($key)) {
                        /** @psalm-suppress MixedAssignment Config values are intentionally untyped. */
                        $data[$key] = $loaded[$key];
                    }
                }
            } else {
                throw new ConfigException(sprintf(
                    'Config file "%s" must return an array or an instance of %s.',
                    $path,
                    GenerationConfig::class,
                ));
            }
        }

        $config = GenerationConfig::fromArray(array_replace($data, array_filter(
            $overrides,
            static fn (mixed $value): bool => $value !== null,
        )));

        $errors = $config->validate();
        if ($errors !== []) {
            throw new ConfigException("Invalid configuration:\n - " . implode("\n - ", $errors));
        }

        return $config;
    }

    /**
     * The configuration path comes from the CLI caller and is trusted by design.
     *
     * @psalm-taint-escape include
     * @psalm-taint-escape file
     */
    private function trustedConfigPath(string $path): string
    {
        return $path;
    }
}
