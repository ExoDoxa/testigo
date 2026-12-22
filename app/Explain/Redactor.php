<?php

namespace App\Explain;

/** Decides what leaves the server when AI is on: the shape of the payload, never its values. */
class Redactor
{
    public function shape(string $body): mixed
    {
        $payload = json_decode($body, true);

        return json_last_error() === JSON_ERROR_NONE ? $this->types($payload) : 'unreadable';
    }

    /** Hides emails and long numbers (phones, cards, IDs) inside free text. */
    public function text(string $text): string
    {
        $text = preg_replace('/[^\s"@]+@[^\s"@]+/u', '[email]', $text);

        return preg_replace('/\d(?:[ .-]?\d){5,}/', '[number]', $text);
    }

    private function types(mixed $value): mixed
    {
        return is_array($value) ? array_map($this->types(...), $value) : get_debug_type($value);
    }
}
