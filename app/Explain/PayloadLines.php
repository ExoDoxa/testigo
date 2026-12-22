<?php

namespace App\Explain;

/** Splits a payload into lines and points at the one with the problem. */
class PayloadLines
{
    /** @return list<array{text: string, marked: bool}> */
    public static function of(string $body, ?string $field): array
    {
        $decoded = json_decode($body);
        $pretty = json_last_error() === JSON_ERROR_NONE
            ? json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)
            : $body;

        $lines = preg_split('/\R/', $pretty);
        $target = null;

        // A missing field has no line of its own, so fall back to its parent.
        for ($path = $field; $path !== null && $target === null; $path = self::parent($path)) {
            $target = self::lineOf($lines, $path);
        }

        return array_map(
            fn (string $text, int $i) => ['text' => $text, 'marked' => $i === $target],
            $lines,
            array_keys($lines),
        );
    }

    private static function parent(string $path): ?string
    {
        $dot = strrpos($path, '.');

        return $dot === false ? null : substr($path, 0, $dot);
    }

    private static function lineOf(array $lines, string $path): ?int
    {
        $depth = substr_count($path, '.') + 1;
        $name = substr($path, (int) strrpos('.'.$path, '.'));
        $start = str_repeat(' ', $depth * 4).json_encode($name).':';

        foreach ($lines as $i => $line) {
            if (str_starts_with($line, $start)) {
                return $i;
            }
        }

        return null;
    }
}
