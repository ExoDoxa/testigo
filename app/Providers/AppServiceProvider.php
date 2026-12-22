<?php

namespace App\Providers;

use Anthropic\Client;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One retry at most: if Anthropic is down, the next provider takes over.
        $this->app->bind(Client::class, fn () => new Client(requestOptions: [
            'transporter' => new GuzzleClient(['timeout' => 120]),
            'maxRetries' => 1,
        ]));
    }
}
