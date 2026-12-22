<?php

namespace App\Explain;

/** The same failure told three ways, plus a one-line title. */
readonly class Explanation
{
    public const AUDIENCES = ['client', 'support', 'developer'];

    public function __construct(
        public string $title,
        public string $client,
        public string $support,
        public string $developer,
        /** The model that wrote it, or null when it came from the rules. */
        public ?string $byAi = null,
    ) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        return ['title' => $this->title, 'client' => $this->client, 'support' => $this->support, 'developer' => $this->developer];
    }
}
