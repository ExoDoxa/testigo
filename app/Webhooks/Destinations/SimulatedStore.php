<?php

namespace App\Webhooks\Destinations;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/** A pretend shop for the demo. It can be switched off, and it only takes pesos. */
class SimulatedStore implements Destination
{
    private const KEY = 'testigo.store_off';

    public static function isOn(): bool
    {
        return ! Cache::get(self::KEY, false);
    }

    public static function turn(bool $on): void
    {
        $on ? Cache::forget(self::KEY) : Cache::forever(self::KEY, true);
    }

    public function send(string $body): DestinationResult
    {
        if (! self::isOn()) {
            return new DestinationResult(503, '{"error":"Service unavailable"}');
        }

        $currency = Arr::get(json_decode($body, true), 'data.currency');

        if ($currency !== 'COP') {
            return new DestinationResult(422, json_encode(['error' => "Currency {$currency} is not accepted. Use COP."]));
        }

        return new DestinationResult(200, '{"order":"created"}');
    }
}
