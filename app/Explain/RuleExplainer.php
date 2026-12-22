<?php

namespace App\Explain;

use App\Models\Notice;
use Illuminate\Support\Arr;

/** Fills the templates in lang/. Costs nothing, always answers, and says the same thing every time. */
class RuleExplainer implements Explainer
{
    public function explain(Notice $notice, string $locale): Explanation
    {
        $words = $this->words($notice->details ?? [], $locale);
        $text = fn (string $part) => ucfirst(__("testigo.explain.{$notice->diagnosis->value}.{$part}", $words, $locale));

        return new Explanation($text('title'), $text('client'), $text('support'), $text('developer'));
    }

    /** @return array<string, string|int> */
    private function words(array $details, string $locale): array
    {
        $words = Arr::where($details, fn ($value) => is_scalar($value));

        if (isset($details['field'])) {
            $words['field_name'] = self::fieldName($details['field'], $locale);
        }

        foreach (['expected', 'received'] as $key) {
            if (isset($details[$key])) {
                $words["{$key}_name"] = __("testigo.types.{$details[$key]}", [], $locale);
            }
        }

        if (array_key_exists('status_code', $details)) {
            $words['status_text'] = $details['status_code'] ?? __('testigo.no_answer', [], $locale);
            $words['response'] = self::readable((string) ($details['response'] ?? ''));
        }

        return $words;
    }

    public static function fieldName(string $field, string $locale): string
    {
        // Field names contain dots, so they are looked up as array keys and not as a path.
        return __('testigo.fields', [], $locale)[$field] ?? __('testigo.field_fallback', ['field' => $field], $locale);
    }

    /** The destination's own error message, without the JSON around it. */
    public static function readable(string $response): string
    {
        $error = Arr::get(json_decode($response, true) ?? [], 'error');

        return is_string($error) ? $error : $response;
    }
}
