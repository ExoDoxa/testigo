<?php

namespace App\Providers;

use Anthropic\Client;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One retry at most: a person is waiting for the page.
        $this->app->bind(Client::class, fn () => new Client(requestOptions: [
            'transporter' => new GuzzleClient(['timeout' => 40]),
            'maxRetries' => 1,
        ]));
    }
}
