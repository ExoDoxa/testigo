<?php

namespace App\Webhooks\Destinations;

use App\Webhooks\Diagnosis;

/** A null status code means the destination never answered. */
readonly class DestinationResult
{
    public function __construct(public ?int $statusCode, public string $response) {}

    public function diagnosis(): ?Diagnosis
    {
        return match (true) {
            $this->statusCode === null, $this->statusCode >= 500 => Diagnosis::DestinationDown,
            $this->statusCode >= 200 && $this->statusCode < 300 => null,
            default => Diagnosis::DestinationRejected,
        };
    }
}
