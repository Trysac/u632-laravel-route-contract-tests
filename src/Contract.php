<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests;

/**
 * An OpenAPI contract loaded from JSON.
 */
final class Contract
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @var list<string> */
    private array $warnings = [];

    /**
     * @param array<string, mixed> $data
     */
    private function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * Load a contract from a JSON file.
     */
    public static function fromFile(string $path): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ContractException(sprintf('contract file "%s" is not readable', $path));
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new ContractException(sprintf('could not read contract file "%s"', $path));
        }
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ContractException('invalid JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new ContractException('contract root must be a JSON object');
        }

        return new self(self::stringKeyed($decoded));
    }

    /**
     * Create a contract from an already decoded array.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * Return the raw contract data.
     *
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * Return the path item objects keyed by path.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getPaths(): array
    {
        $paths = $this->data['paths'] ?? null;
        if (!is_array($paths)) {
            return [];
        }
        $result = [];
        foreach ($paths as $path => $operations) {
            if (is_array($operations)) {
                $result[(string) $path] = $this->dereference(self::stringKeyed($operations));
            }
        }

        return $result;
    }

    /**
     * Return the components object.
     *
     * @return array<string, mixed>
     */
    public function getComponents(): array
    {
        $components = $this->data['components'] ?? null;

        return is_array($components) ? self::stringKeyed($components) : [];
    }

    /**
     * Return the operation object for a method and URI.
     *
     * @return array<string, mixed>|null
     */
    public function getOperation(string $method, string $uri): ?array
    {
        $method = strtoupper($method);
        $normalized = $this->normalizePath($uri);
        foreach ($this->getPaths() as $path => $operations) {
            if ($this->normalizePath($path) === $normalized) {
                foreach ($operations as $key => $operation) {
                    if (strtoupper($key) !== $method || !is_array($operation)) {
                        continue;
                    }

                    return self::stringKeyed($operation);
                }

                return null;
            }
        }

        return null;
    }

    /**
     * Return the responses declared for an operation.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getResponses(string $method, string $uri): array
    {
        $operation = $this->getOperation($method, $uri);
        if ($operation === null) {
            return [];
        }
        $responses = $operation['responses'] ?? null;
        if (!is_array($responses)) {
            return [];
        }
        $result = [];
        foreach ($responses as $status => $response) {
            if (is_array($response)) {
                $result[(string) $status] = $this->dereference(self::stringKeyed($response));
            }
        }

        return $result;
    }

    /**
     * Return the JSON schema for a status code or default response.
     *
     * @return array<string, mixed>|null
     */
    public function getResponseSchema(string $method, string $uri, string|int $status): ?array
    {
        $responses = $this->getResponses($method, $uri);
        $key = self::matchStatus($responses, $status);

        $response = $key === null ? null : ($responses[$key] ?? null);

        return $response === null ? null : $this->getSchemaFromResponse($response);
    }

    /**
     * Return the key of the response that covers a status: the exact code, then a range such as `4XX`, then `default`.
     *
     * @param array<int|string, array<string, mixed>> $responses
     */
    public static function matchStatus(array $responses, string|int $status): ?string
    {
        $status = (string) $status;
        foreach ([$status, substr($status, 0, 1) . 'XX', 'default'] as $key) {
            if (array_key_exists($key, $responses)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Follow local references until a value that is not a reference is found.
     *
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    public function dereference(array $node): array
    {
        $seen = [];
        while (is_string($node['$ref'] ?? null)) {
            $ref = $node['$ref'];
            if (!str_starts_with($ref, '#/')) {
                throw new ContractException(sprintf('remote reference "%s" is not allowed', $ref));
            }
            if (array_key_exists($ref, $seen)) {
                throw new ContractException(sprintf('circular reference "%s"', $ref));
            }
            $seen[$ref] = true;
            $current = $this->data;
            foreach (explode('/', substr($ref, 2)) as $part) {
                $part = str_replace(['~1', '~0'], ['/', '~'], rawurldecode($part));
                $current = is_array($current) ? ($current[$part] ?? null) : null;
            }
            if (!is_array($current)) {
                throw new ContractException(sprintf('unresolved reference "%s"', $ref));
            }
            $node = self::stringKeyed($current);
        }

        return $node;
    }

    /**
     * Extract the JSON schema from a response object.
     *
     * @param array<string, mixed> $response
     * @return array<string, mixed>|null
     */
    public function getSchemaFromResponse(array $response): ?array
    {
        $content = $response['content'] ?? null;
        if (!is_array($content)) {
            return null;
        }
        $fallback = null;
        foreach ($content as $name => $mediaType) {
            $name = strtolower(trim(explode(';', (string) $name)[0]));
            $schema = is_array($mediaType) ? ($mediaType['schema'] ?? null) : null;
            if (!is_array($schema)) {
                continue;
            }
            if ($name === 'application/json') {
                return self::stringKeyed($schema);
            }
            if (str_ends_with($name, '+json') || in_array($name, ['*/*', 'application/*'], true)) {
                $fallback ??= self::stringKeyed($schema);
            }
        }

        return $fallback;
    }

    /**
     * Return warnings collected while reading or validating the contract.
     *
     * @return list<string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * Add several warnings to the contract.
     *
     * @param list<string> $warnings
     */
    public function addWarnings(array $warnings): void
    {
        foreach ($warnings as $warning) {
            $this->addWarning($warning);
        }
    }

    /**
     * Add a single warning to the contract; a repeated warning is kept once.
     */
    public function addWarning(string $warning): void
    {
        if (!in_array($warning, $this->warnings, true)) {
            $this->warnings[] = $warning;
        }
    }

    private function normalizePath(string $path): string
    {
        $path = trim($path, '/');

        return preg_replace('/\{[^}]+\}/', '{}', $path) ?? $path;
    }

    /**
     * @param array<mixed, mixed> $value
     * @return array<string, mixed>
     */
    private static function stringKeyed(array $value): array
    {
        $result = [];
        foreach ($value as $key => $item) {
            $result[(string) $key] = $item;
        }

        return $result;
    }
}
