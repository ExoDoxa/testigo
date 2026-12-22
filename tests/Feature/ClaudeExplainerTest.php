<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Demo\DemoCases;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Uses canned API answers, so running the tests costs nothing. */
class ClaudeExplainerTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    private function claudeAnswers(string $stopReason, array $content): void
    {
        config(['testigo.ai.enabled' => true]);
        $stack = HandlerStack::create(new MockHandler([new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6',
            'content' => $content, 'stop_reason' => $stopReason, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ]))]));
        $stack->push(Middleware::history($this->sent));
        $this->app->bind(Client::class, fn () => new Client(apiKey: 'test-key', requestOptions: [
            'transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0,
        ]));
    }

    public function test_it_saves_the_answer_and_never_sends_customer_data(): void
    {
        $said = ['title' => 'Falta el valor.', 'client' => 'Texto cliente IA', 'support' => 'Texto soporte IA', 'developer' => 'Texto técnico IA'];
        $this->claudeAnswers('end_turn', [['type' => 'text', 'text' => json_encode($said), 'citations' => null]]);
        $notice = app(DemoCases::class)->send('missing_field');

        $this->withSession(['locale' => 'es'])->post("/notices/{$notice->id}/ai")->assertRedirect();

        $this->assertSame($said, $notice->fresh()->ai_explanation);
        $this->get("/notices/{$notice->id}")->assertSee('Texto cliente IA');

        $body = (string) $this->sent[0]['request']->getBody();
        $order = json_decode($notice->payload, true)['data']['order'];
        $this->assertStringNotContainsString('cliente@example.com', $body);
        $this->assertStringNotContainsString($order, $body);

        $request = json_decode($body, true);
        $this->assertSame('claude-opus-5-6', $request['model']);
        $this->assertSame('default', $request['fallbacks']);
        $this->assertSame('json_schema', $request['output_config']['format']['type']);
        $this->assertSame('low', $request['output_config']['effort']);
        $this->assertFalse($request['output_config']['format']['schema']['additionalProperties']);
    }

    public function test_the_standard_explanation_stays_when_claude_stops_early(): void
    {
        $this->claudeAnswers('refusal', []);
        $notice = app(DemoCases::class)->send('missing_field');

        $this->post("/notices/{$notice->id}/ai")->assertRedirect()->assertSessionHas('message');
        $this->assertNull($notice->fresh()->ai_explanation);
    }

    public function test_ai_is_off_by_default(): void
    {
        $notice = app(DemoCases::class)->send('missing_field');
        $this->post("/notices/{$notice->id}/ai")->assertStatus(404);
    }
}
