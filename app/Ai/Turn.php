<?php

namespace App\Ai;

/** What the model said in one turn, in our own terms. */
readonly class Turn
{
    /**
     * @param  list<array{id: string, name: string, input: array}>  $calls
     * @param  mixed  $raw  the provider's own version, handed back to it untouched on the next turn
     */
    public function __construct(
        public string $text,
        public array $calls,
        public mixed $raw,
        public string $model,
        public int $tokensIn,
        public int $tokensOut,
    ) {}
}
