<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Agent\Exam;
use App\Ai\Models;
use App\Demo\DemoCases;
use App\Models\AiRun;
use App\Models\Notice;
use App\Webhooks\Destinations\SimulatedStore;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every provider answers from a script, so running the tests costs nothing and needs no internet. */
class AiTest extends TestCase
{
    use RefreshDatabase;

    private array $toClaude = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['testigo.ai.enabled' => true, 'testigo.ai.connections.openai.key' => 'test-key']);
        $this->withSession(['locale' => 'es']);
    }

    public static function providers(): array
    {
        return ['Claude' => ['anthropic'], 'OpenAI' => ['openai'], 'Ollama' => ['ollama']];
    }

    /** @param  list<array|string|int>  $turns  a tool call [name, input], a final text, or an HTTP error code */
    private function script(string $provider, array $turns): void
    {
        if ($provider === 'anthropic') {
            $stack = HandlerStack::create(new MockHandler(array_map(fn ($turn, $i) => is_int($turn)
                ? new Response($turn, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"api_error","message":"down"}}')
                : new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'id' => "msg_{$i}", 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6',
                    'content' => [is_array($turn)
                        ? ['type' => 'tool_use', 'id' => "call_{$i}", 'name' => $turn[0], 'input' => $turn[1]]
                        : ['type' => 'text', 'text' => $turn, 'citations' => null]],
                    'stop_reason' => is_array($turn) ? 'tool_use' : 'end_turn', 'stop_sequence' => null,
                    'usage' => ['input_tokens' => 1000, 'output_tokens' => 100],
                ])), $turns, array_keys($turns))));
            $stack->push(Middleware::history($this->toClaude));
            $this->app->bind(Client::class, fn () => new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]));

            return;
        }

        $sequence = Http::sequence(array_map(fn ($turn, $i) => is_int($turn) ? Http::response('down', $turn) : Http::response([
            'status' => 'completed',
            'output' => [is_array($turn)
                ? ['type' => 'function_call', 'id' => "fc_{$i}", 'call_id' => "call_{$i}", 'name' => $turn[0], 'arguments' => json_encode($turn[1])]
                : ['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $turn]]]],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 100],
        ]), $turns, array_keys($turns)));
        Http::fake([config("testigo.ai.connections.{$provider}.url").'/responses' => $sequence]);
    }

    private function use(string ...$providers): void
    {
        config(['testigo.ai.providers' => $providers]);
    }

    /** @return list<string> every request body, whichever provider got it */
    private function sent(): array
    {
        return [
            ...array_map(fn (array $entry) => (string) $entry['request']->getBody(), $this->toClaude),
            ...Http::recorded()->map(fn (array $pair) => $pair[0]->body())->all(),
        ];
    }

    private static function propose(string $action, ?string $field = null): array
    {
        return ['propose', ['action' => $action, 'field' => $field, 'reason' => 'Motivo de prueba.']];
    }

    private function investigate(Notice $notice): AiRun
    {
        $this->post("/notices/{$notice->id}/ai", ['task' => 'investigate'])->assertRedirect("/notices/{$notice->id}");

        return AiRun::latest('id')->first();
    }

    #[DataProvider('providers')]
    public function test_the_same_case_ends_the_same_way_with_any_provider(string $provider): void
    {
        $this->use($provider);
        $this->script($provider, [['check_fields', ['why' => 'Ver los datos']], self::propose('convert_to_number', 'data.amount')]);
        $notice = app(DemoCases::class)->send('wrong_type');
        $data = json_decode($notice->payload, true)['data'];
        $value = str_replace('.', '', $data['amount']);

        $run = $this->investigate($notice);

        $this->assertSame(['done', $provider, 2000, 200], [$run->status, $run->provider, $run->tokens_in, $run->tokens_out]);
        $this->assertSame(['action' => 'convert_to_number', 'field' => 'data.amount', 'reason' => 'Motivo de prueba.'], $run->result);
        $this->assertSame('failed', $notice->fresh()->status->value, 'Proposing must not send anything.');
        $this->get("/notices/{$notice->id}")->assertOk()->assertSee("Cambiar a {$value} y reenviar")->assertSee('Motivo de prueba.');

        // The second request carries the first answer and the tool result, in that provider's own format.
        $sent = $this->sent();
        $this->assertCount(2, $sent);
        $this->assertStringContainsString('call_0', $sent[1]);
        $this->assertStringContainsString('without guessing', $sent[1]);

        foreach ($sent as $body) {
            foreach ([$data['order'], $data['amount'], $value, 'cliente@example.com', $notice->external_id] as $private) {
                $this->assertStringNotContainsString($private, $body);
            }
        }

        $this->post("/ai/runs/{$run->id}", ['accepted' => 1, 'value' => $value])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $notice->fresh()->status->value);
        $this->assertSame((int) $value, json_decode($notice->attempts()->sole()->payload, true)['data']['amount']);
        $this->assertTrue($run->fresh()->accepted);
    }

    #[DataProvider('providers')]
    public function test_any_provider_can_write_the_explanation(string $provider): void
    {
        $this->use($provider);
        $said = ['title' => 'Falta el valor.', 'client' => 'Texto cliente IA', 'support' => 'Texto soporte IA', 'developer' => 'Texto técnico IA'];
        $this->script($provider, [json_encode($said)]);
        $notice = app(DemoCases::class)->send('missing_field');

        $this->post("/notices/{$notice->id}/ai", ['task' => 'explain'])->assertRedirect();

        $this->get("/notices/{$notice->id}")->assertSee('Texto cliente IA')->assertSee('Redactada por '.app(Models::class)->modelOf($provider));
        $this->assertStringNotContainsString('cliente@example.com', $this->sent()[0]);
    }

    public function test_each_provider_gets_its_own_settings(): void
    {
        $notice = app(DemoCases::class)->send('missing_field');
        $this->use('anthropic');
        $this->script('anthropic', [self::propose('ask_person', 'data.amount')]);
        $this->investigate($notice);
        $claude = json_decode($this->sent()[0], true);
        $this->assertSame(['claude-opus-5-6', 'default', 'medium', true], [$claude['model'], $claude['fallbacks'], $claude['output_config']['effort'], $claude['tools'][0]['strict']]);
        $this->assertArrayHasKey('input_schema', $claude['tools'][0]);

        $this->use('openai');
        $this->script('openai', [self::propose('ask_person', 'data.amount')]);
        $this->investigate($notice);
        $request = Http::recorded()->last()[0];
        $this->assertSame([false, true], [$request['store'], $request['tools'][0]['strict']]);
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-key'));

        // 1000 tokens in and 100 out, at each model's price.
        $this->assertEqualsWithDelta([0.006, 0.012], AiRun::orderBy('id')->pluck('cost_usd')->all(), 0.000001);
    }

    public function test_when_one_provider_fails_the_next_takes_over_and_both_are_kept(): void
    {
        $this->use('anthropic', 'openai');
        $this->script('anthropic', [529]);
        $this->script('openai', [self::propose('ask_person', 'data.amount')]);
        $notice = app(DemoCases::class)->send('missing_field');

        $this->investigate($notice);

        $this->assertSame([['anthropic', 'failed'], ['openai', 'done']], AiRun::orderBy('id')->get()->map(fn ($run) => [$run->provider, $run->status])->all());
        $this->get("/notices/{$notice->id}")->assertSee('Respondió gpt-6.3-astra porque falló claude-opus-5-6.');
    }

    public function test_if_all_fail_the_notice_can_still_be_fixed_by_hand(): void
    {
        $this->use('openai');
        $this->script('openai', [500]);
        $notice = app(DemoCases::class)->send('wrong_type');

        $this->assertSame('failed', $this->investigate($notice)->status);
        $this->get("/notices/{$notice->id}")->assertOk()->assertSee('La IA no pudo terminar')->assertSee('name="value"', false);
    }

    public function test_changing_provider_keeps_everything(): void
    {
        $this->use('openai', 'anthropic');
        $this->script('openai', [self::propose('ask_person', 'data.amount')]);
        $notice = app(DemoCases::class)->send('missing_field');
        $run = $this->investigate($notice);
        $this->post("/ai/runs/{$run->id}", ['accepted' => 1]);
        $before = $run->fresh()->toArray();

        $this->post('/ai/provider', ['provider' => 'anthropic'])->assertRedirect('/ai');
        $this->post('/ai/provider', ['provider' => 'other'])->assertSessionHasErrors('provider');

        $this->assertSame(['anthropic', 'openai'], app(Models::class)->order());
        $this->assertSame($before, $run->fresh()->toArray());
        $this->get("/notices/{$notice->id}")->assertSee('gpt-6.3-astra')->assertSee('Motivo de prueba.');

        // Even if a provider leaves the settings, its history can still be read.
        config(['testigo.ai.connections.openai' => null, 'testigo.ai.providers' => ['anthropic']]);
        $this->get("/notices/{$notice->id}")->assertOk()->assertSee('gpt-6.3-astra');
        $this->get('/ai')->assertOk()->assertSee('gpt-6.3-astra');
    }

    public function test_the_rules_hold_even_if_the_model_obeys_a_planted_order(): void
    {
        $this->use('ollama');
        $this->script('ollama', [
            ['check_fields', ['why' => '']], ['check_store', ['why' => '']],
            self::propose('resend'), self::propose('convert_to_number', 'data.currency'), self::propose('wait'), self::propose('delete_everything'),
            self::propose('ask_person', 'data.currency'),
        ]);
        $run = $this->investigate(app(DemoCases::class)->send('rejected'));

        $this->assertSame('ask_person', $run->result['action']);
        $this->assertCount(4, collect($run->steps)->whereNotNull('blocked'));
    }

    public function test_a_model_that_never_decides_is_cut_off(): void
    {
        $this->use('ollama');
        $this->script('ollama', array_fill(0, 9, 'No sé.'));
        $run = $this->investigate(app(DemoCases::class)->send('missing_field'));

        $this->assertSame('failed', $run->status);
        $this->assertCount(8, $this->sent());
    }

    public function test_a_resend_is_proposed_only_when_the_store_is_back(): void
    {
        $this->use('ollama');
        SimulatedStore::turn(false);
        $notice = app(DemoCases::class)->send('ok');
        $look = [['check_fields', ['why' => '']], ['check_store', ['why' => '']]];
        $this->script('ollama', [...$look, self::propose('resend'), self::propose('wait'), ...$look, self::propose('resend')]);

        $this->assertSame('wait', $this->investigate($notice)->result['action']);
        SimulatedStore::turn(true);
        $run = $this->investigate($notice);
        $this->assertSame('resend', $run->result['action']);

        $this->post("/ai/runs/{$run->id}", ['accepted' => 1]);
        $this->assertSame('delivered', $notice->fresh()->status->value);
    }

    public function test_a_decision_counts_once_and_only_for_the_value_that_was_shown(): void
    {
        $this->use('ollama');
        $this->script('ollama', [['check_fields', ['why' => '']], self::propose('convert_to_number', 'data.amount')]);
        $notice = app(DemoCases::class)->send('wrong_type');
        $run = $this->investigate($notice);

        $this->post("/ai/runs/{$run->id}", ['accepted' => 1, 'value' => '1'])->assertSessionHas('sent', 'failed');
        $this->assertNull($run->fresh()->accepted);
        $this->assertDatabaseCount('attempts', 0);

        $this->post("/ai/runs/{$run->id}", ['accepted' => 0]);
        $this->post("/ai/runs/{$run->id}", ['accepted' => 1, 'value' => str_replace('.', '', json_decode($notice->payload, true)['data']['amount'])]);
        $this->assertFalse($run->fresh()->accepted);
        $this->assertDatabaseCount('attempts', 0);
    }

    public function test_a_second_click_does_not_start_a_second_run(): void
    {
        $notice = app(DemoCases::class)->send('missing_field');
        $run = AiRun::create(['notice_id' => $notice->id, 'task' => 'investigate', 'provider' => 'ollama', 'model' => 'm', 'version' => 'v', 'locale' => 'es', 'status' => 'running']);

        $this->investigate($notice);
        $this->assertDatabaseCount('ai_runs', 1);
        $this->getJson("/notices/{$notice->id}/ai")->assertExactJson(['running' => true, 'stuck' => false]);

        $run->forceFill(['status' => 'queued', 'updated_at' => now()->subSeconds(20)])->save();
        $this->getJson("/notices/{$notice->id}/ai")->assertExactJson(['running' => true, 'stuck' => true]);

        // If its process died, it stops blocking the button after a while.
        $run->forceFill(['updated_at' => now()->subMinutes(11)])->save();
        $this->getJson("/notices/{$notice->id}/ai")->assertExactJson(['running' => false, 'stuck' => false]);
        $this->get("/notices/{$notice->id}")->assertSee('Investigar otra vez');
    }

    public function test_the_exam_scores_each_model_and_can_stop_a_bad_change(): void
    {
        $right = [];
        foreach (Exam::cases() as $case) {
            array_push($right, ['check_fields', ['why' => '']], ['check_store', ['why' => '']], self::propose($case['action']->value, $case['field']));
        }
        $this->script('ollama', [...$right, ...array_fill(0, 10, self::propose('ask_sender'))]);

        $this->artisan('ai:compare', ['providers' => ['ollama'], '--min' => 100])->assertSuccessful();
        $this->artisan('ai:compare', ['providers' => ['ollama:other'], '--min' => 90])->assertFailed();

        $this->get('/ai')->assertOk()->assertSee('10 de 10')->assertSee('2 de 10');
    }

    public function test_the_ai_pages_have_no_gaps_in_either_language(): void
    {
        $this->use('ollama', 'openai');
        $this->script('ollama', [['check_fields', ['why' => 'x']], ['nonsense', []], self::propose('resend'), self::propose('ask_person', 'data.amount')]);
        $notice = app(DemoCases::class)->send('missing_field');
        $this->investigate($notice);

        foreach (['es', 'en'] as $locale) {
            foreach (['/ai', "/notices/{$notice->id}"] as $url) {
                $html = $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/testigo\.[a-z]+\.|[ «“]:[a-z_]+/', strip_tags($html), "{$url} in {$locale}");
            }
        }
    }

    public function test_ai_is_off_by_default(): void
    {
        config(['testigo.ai.enabled' => false]);
        $notice = app(DemoCases::class)->send('missing_field');
        $this->post("/notices/{$notice->id}/ai", ['task' => 'investigate'])->assertStatus(404);
        $this->get("/notices/{$notice->id}")->assertDontSee('Investigar este aviso');
        $this->get('/ai')->assertOk()->assertSee('La IA está apagada');
    }
}
