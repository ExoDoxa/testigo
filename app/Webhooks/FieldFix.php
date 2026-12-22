<?php

namespace App\Webhooks;

/** Lets a person fix one value without editing JSON. */
class FieldFix
{
    public function __construct(private PayloadChecker $checker) {}

    /** @return array{field: string, type: string, received: ?string, suggestion: string}|null */
    public function for(string $body, array $rules): ?array
    {
        [$diagnosis, $details] = $this->checker->check($body, $rules) ?? [null, []];
        $field = $details['field'] ?? null;

        if (! isset($rules[$field]) || ! in_array($rules[$field], ['number', 'text'], true) || ! $this->canReach($body, $field)) {
            return null;
        }

        $value = data_get(json_decode($body), $field);
        $received = is_scalar($value) && $value !== '' ? (is_string($value) ? $value : json_encode($value)) : null;

        return [
            'field' => $field,
            'type' => $rules[$field],
            'received' => $received,
            'suggestion' => $this->suggest($rules[$field], $received),
        ];
    }

    /** Returns the corrected body, or null when the value does not suit the field. */
    public function apply(string $body, array $fix, string $value): ?string
    {
        $value = trim($value);

        // "247.000" is a valid decimal to PHP but means 247 thousand to a person, so it is refused.
        if ($value === '' || ($fix['type'] === 'number' && ! preg_match('/^-?\d{1,15}(\.\d{1,2})?$/', $value))) {
            return null;
        }

        $payload = json_decode($body);
        data_set($payload, $fix['field'], $fix['type'] === 'number' ? $value + 0 : $value);

        return json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function suggest(string $type, ?string $received): string
    {
        if ($type === 'text') {
            return $received ?? '';
        }

        // Thousands separators, as written in Colombia (247.000) or in English (247,000).
        if (preg_match('/^\d{1,3}(?:\.\d{3})+$|^\d{1,3}(?:,\d{3})+$/', $received ?? '')) {
            return str_replace(['.', ','], '', $received);
        }

        return preg_match('/^\d+(\.\d{1,2})?$/', $received ?? '') ? $received : '';
    }

    /** A parent that holds a plain value would be overwritten, so that case is left to the JSON editor. */
    private function canReach(string $body, string $field): bool
    {
        $node = json_decode($body);

        foreach (array_slice(explode('.', $field), 0, -1) as $segment) {
            $node = is_object($node) ? ($node->{$segment} ?? null) : null;

            if ($node === null) {
                return true;
            }

            if (! is_object($node)) {
                return false;
            }
        }

        return is_object(json_decode($body));
    }
}
