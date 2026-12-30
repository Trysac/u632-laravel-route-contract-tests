<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests\Support;

use Trysac\LaravelRouteContractTests\Contract;

/**
 * Validates a value against a subset of JSON Schema keywords.
 */
final class JsonSchemaValidator
{
    private const array KEYWORDS = [
        'type', 'nullable', 'enum', 'required', 'properties', 'items', 'minimum', 'maximum', 'minLength', 'maxLength',
        'additionalProperties', 'oneOf',
    ];

    /** Keywords that describe a value and never reject one. */
    private const array ANNOTATIONS = [
        'title', 'description', 'default', 'example', 'examples', 'deprecated', 'externalDocs', 'xml', '$comment',
    ];

    /** @var list<string> */
    private array $warnings = [];

    private int $maxDepth = 100;

    /**
     * Create a validator that resolves local references in a contract.
     */
    public function __construct(private readonly Contract $contract) {}

    /**
     * Validate data against a schema and return error messages.
     *
     * @param array<string, mixed> $schema
     * @return list<string> validation error messages
     */
    public function validate(mixed $data, array $schema, string $path = '$'): array
    {
        return $this->validateNode($data, $schema, $path, 0);
    }

    /**
     * Return warnings collected during validation.
     *
     * @return list<string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    private function validateNode(mixed $data, array $schema, string $path, int $depth): array
    {
        if ($depth > $this->maxDepth) {
            return [$path . ': maximum validation depth exceeded'];
        }

        $schema = $this->contract->dereference($schema);
        foreach (array_keys($schema) as $keyword) {
            $warning = 'Unknown contract keyword: ' . $keyword;
            if (!in_array($keyword, [...self::KEYWORDS, ...self::ANNOTATIONS], true)
                && !in_array($warning, $this->warnings, true)) {
                $this->warnings[] = $warning;
            }
        }

        if (($schema['nullable'] ?? false) === true && $data === null) {
            return [];
        }

        $type = $schema['type'] ?? null;
        $allowedTypes = array_values(array_filter(is_array($type) ? $type : [$type], is_string(...)));
        if ($allowedTypes !== [] && !array_any($allowedTypes, fn(string $allowed): bool => $this->checkType($data, $allowed))) {
            $expected = is_array($type) ? 'one of ' . implode(', ', $allowedTypes) : $allowedTypes[0];

            return [$path . ': expected ' . $expected . ', got ' . $this->typeName($data)];
        }

        $errors = [];
        $enum = $schema['enum'] ?? null;
        if (is_array($enum) && !array_any($enum, fn(mixed $allowed): bool => $this->same($allowed, $data))) {
            $errors[] = $path . ': expected one of ' . (string) json_encode($enum) . ', got ' . (string) json_encode($data);
        }

        if ($data instanceof \stdClass) {
            $errors = $this->mergeErrors($errors, $this->validateObject($data, $schema, $path, $depth));
        } elseif (is_array($data)) {
            $errors = $this->mergeErrors($errors, $this->validateArray($data, $schema, $path, $depth));
        } elseif (is_string($data)) {
            $length = mb_strlen($data, 'UTF-8');
            $minLength = $schema['minLength'] ?? null;
            if (is_int($minLength) && $length < $minLength) {
                $errors[] = $path . sprintf(': expected length >= %d, got %d', $minLength, $length);
            }
            $maxLength = $schema['maxLength'] ?? null;
            if (is_int($maxLength) && $length > $maxLength) {
                $errors[] = $path . sprintf(': expected length <= %d, got %d', $maxLength, $length);
            }
        } elseif (is_int($data) || is_float($data)) {
            $minimum = $schema['minimum'] ?? null;
            if ((is_int($minimum) || is_float($minimum)) && $data < $minimum) {
                $errors[] = $path . sprintf(': expected >= %s, got %s', (string) $minimum, (string) $data);
            }
            $maximum = $schema['maximum'] ?? null;
            if ((is_int($maximum) || is_float($maximum)) && $data > $maximum) {
                $errors[] = $path . sprintf(': expected <= %s, got %s', (string) $maximum, (string) $data);
            }
        }

        $oneOf = $schema['oneOf'] ?? null;
        if (is_array($oneOf)) {
            $matched = 0;
            foreach ($oneOf as $subSchema) {
                $sub = $this->toSchema($subSchema);
                if ($sub === null) {
                    continue;
                }
                $subErrors = $this->validateNode($data, $sub, $path, $depth + 1);
                if ($subErrors === []) {
                    $matched++;
                }
            }
            if ($matched === 0) {
                $errors[] = $path . ': does not match any oneOf schema';
            } elseif ($matched > 1) {
                $errors[] = $path . ': matches more than one oneOf schema';
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    private function validateObject(\stdClass $data, array $schema, string $path, int $depth): array
    {
        $vars = get_object_vars($data);
        $errors = [];

        /** @var array<string, array<string, mixed>> $properties */
        $properties = [];
        $rawProperties = $schema['properties'] ?? null;
        if (is_array($rawProperties)) {
            foreach ($rawProperties as $prop => $propSchema) {
                $normalizedPropSchema = $this->toSchema($propSchema);
                if ($normalizedPropSchema !== null) {
                    $properties[(string) $prop] = $normalizedPropSchema;
                }
            }
        }

        $rawRequired = $schema['required'] ?? null;
        if (is_array($rawRequired)) {
            foreach ($rawRequired as $prop) {
                if (!is_string($prop)) {
                    continue;
                }
                if (!array_key_exists($prop, $vars)) {
                    $errors[] = $path . '.' . $prop . ': required';
                }
            }
        }

        foreach ($properties as $prop => $propSchema) {
            if (array_key_exists($prop, $vars)) {
                $childPath = $path === '$' ? '$.' . $prop : $path . '.' . $prop;
                $errors = $this->mergeErrors($errors, $this->validateNode($vars[$prop], $propSchema, $childPath, $depth + 1));
            }
        }

        $additional = $schema['additionalProperties'] ?? true;
        if ($additional === false) {
            foreach (array_keys($vars) as $key) {
                $keyString = (string) $key;
                if (!array_key_exists($keyString, $properties)) {
                    $errors[] = $path . '.' . $keyString . ': additional properties not allowed';
                }
            }
        } else {
            $additionalSchema = $this->toSchema($additional);
            if ($additionalSchema !== null) {
                foreach ($vars as $key => $value) {
                    $keyString = (string) $key;
                    if (!array_key_exists($keyString, $properties)) {
                        $childPath = $path === '$' ? '$.' . $keyString : $path . '.' . $keyString;
                        $errors = $this->mergeErrors($errors, $this->validateNode($value, $additionalSchema, $childPath, $depth + 1));
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<mixed> $data
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    private function validateArray(array $data, array $schema, string $path, int $depth): array
    {
        $errors = [];
        $items = $this->toSchema($schema['items'] ?? null);
        if ($items !== null) {
            foreach ($data as $index => $item) {
                $childPath = $path . '[' . $index . ']';
                $errors = $this->mergeErrors($errors, $this->validateNode($item, $items, $childPath, $depth + 1));
            }
        }

        return $errors;
    }

    private function checkType(mixed $data, string $type): bool
    {
        return match ($type) {
            'object' => $data instanceof \stdClass,
            'array' => is_array($data),
            'string' => is_string($data),
            'integer' => is_int($data) || (is_float($data) && is_finite($data) && floor($data) === $data),
            'number' => is_float($data) || is_int($data),
            'boolean' => is_bool($data),
            'null' => $data === null,
            default => false,
        };
    }

    private function typeName(mixed $data): string
    {
        return match (true) {
            $data === null => 'null',
            is_float($data) => 'number',
            default => gettype($data),
        };
    }

    /**
     * Compare a value of the contract, decoded as arrays, with a value of the body, decoded as objects.
     */
    private function same(mixed $allowed, mixed $data): bool
    {
        if ((is_int($allowed) || is_float($allowed)) && (is_int($data) || is_float($data))) {
            return ($allowed <=> $data) === 0;
        }
        if ($data instanceof \stdClass) {
            $data = get_object_vars($data);
        }
        if (!is_array($allowed) || !is_array($data)) {
            return $allowed === $data;
        }
        if (count($allowed) !== count($data)) {
            return false;
        }

        return array_all(
            $allowed,
            fn(mixed $value, int|string $key): bool => array_key_exists($key, $data) && $this->same($value, $data[$key]),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function toSchema(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $schema = [];
        foreach ($value as $key => $item) {
            $schema[(string) $key] = $item;
        }

        return $schema;
    }

    /**
     * @param list<string> $left
     * @param list<string> $right
     * @return list<string>
     */
    private function mergeErrors(array $left, array $right): array
    {
        foreach ($right as $error) {
            $left[] = $error;
        }

        return $left;
    }
}
