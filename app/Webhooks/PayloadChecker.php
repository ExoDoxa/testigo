<?php

namespace App\Webhooks;

use Illuminate\Support\Arr;

/**
 * Compares a payload with the source's rules, e.g. ['data.amount' => 'number'].
 * Returns null when it fits, or the first problem found.
 */
class PayloadChecker
{
    /** @return array{Diagnosis, array<string, mixed>}|null */
    public function check(string $body, array $rules): ?array
    {
        $payload = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return [Diagnosis::BrokenJson, ['parser' => json_last_error_msg()]];
        }

        if (! is_array($payload)) {
            return [Diagnosis::WrongType, ['field' => '(body)', 'expected' => 'object', 'received' => $this->typeOf($payload)]];
        }

        foreach ($rules as $field => $expected) {
            $value = Arr::get($payload, $field);

            if ($value === null || $value === '') {
                return [Diagnosis::MissingField, ['field' => $field, 'expected' => $expected]];
            }

            if ($this->typeOf($value) !== $expected) {
                return [Diagnosis::WrongType, ['field' => $field, 'expected' => $expected, 'received' => $this->typeOf($value)]];
            }
        }

        return null;
    }

    private function typeOf(mixed $value): string
    {
        return match (true) {
            is_int($value), is_float($value) => 'number',
            is_string($value) => 'text',
            is_bool($value) => 'boolean',
            is_array($value) => array_is_list($value) && $value !== [] ? 'list' : 'object',
            default => 'empty',
        };
    }
}
