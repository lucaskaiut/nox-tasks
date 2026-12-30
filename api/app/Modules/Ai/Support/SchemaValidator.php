<?php

namespace App\Modules\Ai\Support;

/** Confere a resposta com a parte do JSON Schema que usamos: tipo, enum, campos obrigatórios, extras e tamanho. */
final class SchemaValidator
{
    /**
     * @param  array<string, mixed>  $schema
     */
    public static function accepts(mixed $value, array $schema): bool
    {
        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return false;
        }

        return match ($schema['type'] ?? null) {
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)) && self::acceptsObject($value, $schema),
            'array' => is_array($value) && array_is_list($value)
                && array_all($value, fn (mixed $item): bool => self::accepts($item, $schema['items'] ?? [])),
            'string' => is_string($value) && mb_strlen($value) <= ($schema['maxLength'] ?? PHP_INT_MAX),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            default => true,
        };
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<string, mixed>  $schema
     */
    private static function acceptsObject(array $value, array $schema): bool
    {
        $properties = $schema['properties'] ?? [];

        return array_diff($schema['required'] ?? [], array_keys($value)) === []
            && (($schema['additionalProperties'] ?? true) !== false || array_diff_key($value, $properties) === [])
            && array_all($value, fn (mixed $item, string|int $key): bool => self::accepts($item, $properties[$key] ?? []));
    }
}
