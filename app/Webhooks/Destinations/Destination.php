<?php

namespace App\Webhooks\Destinations;

interface Destination
{
    public function send(string $body): DestinationResult;
}
