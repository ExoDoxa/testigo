<?php

namespace App\Webhooks\Destinations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class HttpDestination implements Destination
{
    public function __construct(private string $url) {}

    public function send(string $body): DestinationResult
    {
        try {
            $response = Http::timeout(5)
                ->withoutRedirecting()
                ->withBody($body, 'application/json')
                ->post($this->url);

            return new DestinationResult($response->status(), Str::limit($response->body(), 2000));
        } catch (ConnectionException) {
            return new DestinationResult(null, 'No response within 5 seconds.');
        }
    }
}
