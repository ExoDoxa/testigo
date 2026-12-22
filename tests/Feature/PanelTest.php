<?php

namespace Tests\Feature;

use App\Demo\DemoCases;
use App\Models\Notice;
use App\Webhooks\Destinations\SimulatedStore;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    private function demo(string $case): Notice
    {
        return app(DemoCases::class)->send($case);
    }

    public function test_every_kind_of_notice_opens_in_both_languages_without_gaps(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['es', 'en'] as $locale) {
            foreach (['/', ...Notice::all()->map(fn ($notice) => "/notices/{$notice->id}")] as $url) {
                $html = $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                // A missing translation shows its key; a missing word shows as ":word".
                $this->assertDoesNotMatchRegularExpression('/testigo\.[a-z]+\.|[ «“]:[a-z_]+/', strip_tags($html), "{$url} in {$locale}");
            }
        }
    }

    public function test_a_person_can_correct_and_resend(): void
    {
        $notice = $this->demo('wrong_type');
        $payload = json_decode($notice->payload, true);
        $payload['data']['amount'] = 90000;

        $this->post("/notices/{$notice->id}/resend", ['payload' => json_encode($payload)])->assertSessionHasNoErrors();

        $fresh = $notice->fresh();
        $this->assertSame('delivered', $fresh->status->value);
        $this->assertSame($notice->payload, $fresh->payload, 'The original must not change.');
        $this->assertTrue($fresh->attempts->sole()->corrected);
    }

    public function test_an_untouched_payload_is_resent_as_it_was(): void
    {
        SimulatedStore::turn(false);
        $notice = $this->demo('ok');
        SimulatedStore::turn(true);

        $this->post("/notices/{$notice->id}/resend", ['payload' => str_replace("\n", "\r\n", $notice->payload)]);

        $last = $notice->fresh()->attempts->last();
        $this->assertSame([200, false, $notice->payload], [$last->status_code, $last->corrected, $last->payload]);
    }

    public function test_a_correction_is_checked_first(): void
    {
        $notice = $this->demo('missing_field');
        $url = "/notices/{$notice->id}/resend";

        $this->post($url, ['payload' => $notice->payload])->assertSessionHasErrors('payload');
        $this->post($url, ['payload' => '{'])->assertSessionHasErrors('payload');

        $payload = json_decode($notice->payload, true);
        $payload['data']['amount'] = 1000;
        $payload['id'] = 'evt_other';
        $this->post($url, ['payload' => json_encode($payload)])->assertSessionHasErrors('payload');

        $this->assertDatabaseCount('attempts', 0);
    }

    public function test_one_value_can_be_fixed_without_touching_json(): void
    {
        $notice = $this->demo('wrong_type');
        $url = "/notices/{$notice->id}";
        $received = json_decode($notice->payload, true)['data']['amount'];
        $this->get($url)->assertSee('value="'.str_replace('.', '', $received).'"', false);

        // "247.000" would become 247, so it is refused and nothing is sent.
        foreach ([$received, '', '$5000', '1e5'] as $bad) {
            $this->post("{$url}/resend", ['payload' => $notice->payload, 'value' => $bad])->assertSessionHasErrors('value');
        }
        $this->assertDatabaseCount('attempts', 0);

        $this->post("{$url}/resend", ['payload' => $notice->payload, 'value' => '247000'])->assertSessionHasNoErrors();
        $sent = json_decode($notice->fresh()->attempts->sole()->payload, true);
        $this->assertSame(247000, $sent['data']['amount']);
        $this->assertSame('delivered', $notice->fresh()->status->value);
    }

    public function test_two_missing_values_are_fixed_one_after_the_other(): void
    {
        $notice = $this->demo('missing_field');
        $payload = json_decode($notice->payload, true);
        unset($payload['data']['currency']);
        $notice->update(['payload' => json_encode($payload)]);
        $url = "/notices/{$notice->id}";

        $this->from($url)->followingRedirects()->post("{$url}/resend", ['payload' => $notice->payload, 'value' => '5000'])
            ->assertOk()->assertSee('data.currency');

        $draft = session()->getOldInput('payload') ?? json_encode(array_replace_recursive($payload, ['data' => ['amount' => 5000]]));
        $this->post("{$url}/resend", ['payload' => $draft, 'value' => 'COP'])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $notice->fresh()->status->value);
    }

    public function test_the_list_can_be_searched_and_filtered(): void
    {
        $wrong = $this->demo('wrong_type');
        $rejected = $this->demo('rejected');
        $ok = $this->demo('ok');
        $order = json_decode($wrong->payload, true)['data']['order'];
        $row = fn (Notice $notice) => "/notices/{$notice->id}\"";

        $this->get("/?q={$order}")->assertSee($row($wrong), false)->assertDontSee($row($ok), false);
        $this->get('/?q=%25')->assertDontSee($row($ok), false);
        $this->get('/?view=pending')->assertSee($row($rejected), false)->assertDontSee($row($ok), false);
        $this->get('/?view=delivered')->assertSee($row($ok), false)->assertDontSee($row($wrong), false);
        $this->get('/?leg=destination')->assertSee($row($rejected), false)->assertDontSee($row($wrong), false);
        $this->get('/?view=nonsense&leg=x&q[]=a')->assertOk();
        $this->get('/pulse', ['X-Requested-With' => 'XMLHttpRequest'])->assertExactJson(['latest' => $ok->id, 'pending' => 2]);
        $this->get('/language/es')->assertRedirectContains('leg=x');
    }

    public function test_unsigned_or_finished_notices_cannot_be_resent(): void
    {
        foreach (['bad_signature', 'ok', 'duplicate'] as $case) {
            $notice = $this->demo($case);
            $attempts = $notice->attempts()->count();

            $this->get("/notices/{$notice->id}")->assertDontSee('name="payload"', false);
            $this->post("/notices/{$notice->id}/resend", ['payload' => $notice->payload])->assertSessionHasErrors('payload');
            $this->assertSame($attempts, $notice->attempts()->count());
        }
    }

    public function test_a_reply_is_saved_when_approved(): void
    {
        $notice = $this->demo('missing_field');
        $this->post("/notices/{$notice->id}/reply", ['reply' => 'Hola'])->assertRedirect();

        $this->assertSame('Hola', $notice->fresh()->reply);
        $this->assertNotNull($notice->fresh()->reply_approved_at);
    }

    public function test_payload_content_is_escaped(): void
    {
        $notice = $this->demo('ok');
        $notice->update(['payload' => '{"id":"<script>alert(1)</script>"}']);

        $this->get("/notices/{$notice->id}")->assertDontSee('<script>alert(1)', false);
    }

    public function test_the_panel_asks_for_its_password(): void
    {
        config(['testigo.panel_password' => 'open-sesame']);
        $this->get('/')->assertStatus(401);
        $this->withBasicAuth('anyone', 'wrong')->get('/')->assertStatus(401);
        $this->withBasicAuth('anyone', 'open-sesame')->get('/')->assertOk();
    }

    public function test_the_panel_is_closed_in_production_without_a_password(): void
    {
        $this->app['env'] = 'production';
        $this->get('/')->assertStatus(403);
    }
}
