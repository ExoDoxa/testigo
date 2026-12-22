<?php

namespace App\Demo;

use App\Models\Notice;
use App\Models\Source;
use App\Webhooks\ReceiveNotice;
use App\Webhooks\Signature;

/** Sends made-up payment notices through the same door as the real ones. */
class DemoCases
{
    public const NAMES = ['ok', 'missing_field', 'wrong_type', 'broken_json', 'bad_signature', 'duplicate', 'rejected'];

    public function __construct(private ReceiveNotice $receive) {}

    public static function source(): Source
    {
        return Source::firstOrCreate(['slug' => 'pagos-demo'], [
            'name' => 'Pasarela de pagos (demo)',
            'secret' => bin2hex(random_bytes(24)),
            'rules' => [
                'id' => 'text',
                'type' => 'text',
                'data.order' => 'text',
                'data.amount' => 'number',
                'data.currency' => 'text',
                'data.customer.email' => 'text',
            ],
        ]);
    }

    public function send(string $case): Notice
    {
        $source = self::source();
        $body = $this->body($case);
        $secret = $case === 'bad_signature' ? 'another-secret' : $source->secret;

        if ($case === 'duplicate') {
            ($this->receive)($source, $body, Signature::make($body, $secret));
        }

        return ($this->receive)($source, $body, Signature::make($body, $secret));
    }

    private function body(string $case): string
    {
        $payload = [
            'id' => 'evt_'.bin2hex(random_bytes(6)),
            'type' => 'payment.approved',
            'data' => [
                'order' => 'P-'.random_int(1000, 9999),
                'amount' => random_int(20, 400) * 1000,
                'currency' => $case === 'rejected' ? 'USD' : 'COP',
                'customer' => ['email' => 'cliente@example.com'],
            ],
        ];

        if ($case === 'missing_field') {
            unset($payload['data']['amount']);
        }

        if ($case === 'wrong_type') {
            $payload['data']['amount'] = number_format($payload['data']['amount'], 0, ',', '.');
        }

        $body = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return $case === 'broken_json' ? substr($body, 0, -40) : $body;
    }
}
