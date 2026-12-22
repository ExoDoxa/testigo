<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\Source;
use App\Webhooks\Destinations\SimulatedStore;
use App\Webhooks\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private Source $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = Source::create([
            'slug' => 'shop',
            'name' => 'Shop',
            'secret' => 'test-secret',
            'rules' => ['id' => 'text', 'data.amount' => 'number', 'data.currency' => 'text'],
        ]);
    }

    private function send(string|array $payload, ?string $signature = null)
    {
        $body = is_array($payload) ? json_encode($payload) : $payload;

        return $this->call('POST', '/api/webhooks/shop', content: $body, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TESTIGO_SIGNATURE' => $signature ?? Signature::make($body, 'test-secret'),
        ]);
    }

    private function payment(array $data = [], string $id = 'evt_1'): array
    {
        return ['id' => $id, 'data' => $data + ['amount' => 50000, 'currency' => 'COP']];
    }

    public function test_a_valid_notice_is_delivered(): void
    {
        $this->send($this->payment())->assertStatus(202)->assertJson(['status' => 'delivered', 'diagnosis' => null]);

        $this->assertSame(200, Notice::sole()->attempts->sole()->status_code);
    }

    public static function brokenNotices(): array
    {
        return [
            'cut short' => ['{"id":"evt_1","data":', 400, 'broken_json'],
            'empty body' => ['', 400, 'broken_json'],
            'not an object' => ['5', 422, 'wrong_type'],
            'missing amount' => ['{"id":"evt_1","data":{"currency":"COP"}}', 422, 'missing_field'],
            'null amount' => ['{"id":"evt_1","data":{"amount":null,"currency":"COP"}}', 422, 'missing_field'],
            'amount as text' => ['{"id":"evt_1","data":{"amount":"50.000","currency":"COP"}}', 422, 'wrong_type'],
            'data is text' => ['{"id":"evt_1","data":"x"}', 422, 'missing_field'],
            'id is a list' => ['{"id":[1],"data":{"amount":1,"currency":"COP"}}', 422, 'wrong_type'],
        ];
    }

    #[DataProvider('brokenNotices')]
    public function test_a_broken_notice_is_diagnosed_and_kept(string $body, int $status, string $diagnosis): void
    {
        $this->send($body)->assertStatus($status)->assertJson(['status' => 'failed', 'diagnosis' => $diagnosis]);

        $notice = Notice::sole();
        $this->assertSame($body, $notice->payload);
        $this->assertCount(0, $notice->attempts);
    }

    public function test_zero_and_false_do_not_count_as_missing(): void
    {
        $this->send($this->payment(['amount' => 0]))->assertStatus(202);
    }

    public function test_invalid_bytes_are_kept_and_diagnosed(): void
    {
        $this->send("{\"id\":\"\xff\"}")->assertStatus(400)->assertJson(['diagnosis' => 'broken_json']);
    }

    public function test_a_wrong_or_absent_signature_stops_the_notice(): void
    {
        $this->send($this->payment(), 'sha256=nope')->assertStatus(401);
        $this->postJson('/api/webhooks/shop', $this->payment())->assertStatus(401);

        $this->assertSame(['different', 'absent'], Notice::all()->pluck('details.signature')->all());
        $this->assertFalse(Notice::first()->canResend());
    }

    public function test_the_same_event_is_delivered_once(): void
    {
        $this->send($this->payment())->assertStatus(202);
        $this->send($this->payment())->assertStatus(200)->assertJson(['status' => 'ignored', 'diagnosis' => 'duplicate']);

        $this->assertDatabaseCount('attempts', 1);
    }

    public function test_a_retry_from_the_sender_resolves_the_earlier_failure(): void
    {
        SimulatedStore::turn(false);
        $this->send($this->payment())->assertStatus(202)->assertJson(['diagnosis' => 'destination_down']);

        SimulatedStore::turn(true);
        $this->send($this->payment())->assertStatus(202)->assertJson(['status' => 'delivered']);

        $this->assertSame(['resolved', 'delivered'], Notice::all()->pluck('status.value')->all());
    }

    public function test_http_destinations_are_read_correctly(): void
    {
        $this->source->update(['destination_url' => 'https://shop.test/hook']);
        Http::fakeSequence()->push('ok', 204)->push('boom', 500)->push('no', 409)->push('', 302)->pushFailedConnection();

        foreach ([null, 'destination_down', 'destination_rejected', 'destination_rejected', 'destination_down'] as $i => $expected) {
            $this->send($this->payment(id: "evt_{$i}"))->assertStatus(202)->assertJson(['diagnosis' => $expected]);
        }

        $this->assertNull(Notice::latest('id')->first()->attempts->sole()->status_code);
        Http::assertSent(fn ($request) => $request->body() === json_encode($this->payment(id: 'evt_0')));
    }

    public function test_large_payloads_and_unknown_sources_are_refused(): void
    {
        $this->send(str_repeat('a', 64 * 1024 + 1))->assertStatus(413);
        $this->postJson('/api/webhooks/nobody', [])->assertStatus(404);
        $this->assertDatabaseCount('notices', 0);
    }

    public function test_the_read_api_needs_its_token(): void
    {
        $this->send($this->payment(['amount' => '5']));
        $this->getJson('/api/notices')->assertStatus(503);

        config(['testigo.api_token' => 'token-for-tests']);
        $this->getJson('/api/notices')->assertStatus(401);

        $this->withToken('token-for-tests');
        $this->getJson('/api/notices?status=failed')->assertOk()->assertJsonPath('data.0.diagnosis', 'wrong_type');
        $this->getJson('/api/notices?status=delivered')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/notices?status=what')->assertStatus(422);
        $this->getJson('/api/notices/'.Notice::sole()->id)->assertOk()
            ->assertJsonPath('details.field', 'data.amount')
            ->assertJsonMissing(['secret' => 'test-secret']);
    }

    public function test_the_secret_is_stored_encrypted(): void
    {
        $this->assertStringNotContainsString('test-secret', $this->source->getRawOriginal('secret'));
    }
}
