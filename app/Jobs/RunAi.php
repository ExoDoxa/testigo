<?php

namespace App\Jobs;

use App\Agent\Facts;
use App\Agent\Investigator;
use App\Ai\Models;
use App\Explain\AiExplainer;
use App\Models\AiRun;
use App\Models\Notice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Does an AI job outside the page request. If a provider fails, the next one in the list gets the same job. */
class RunAi implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param  list<string>  $others  providers left to try */
    public function __construct(private AiRun $run, private array $others = []) {}

    public static function start(Notice $notice, string $task, string $locale): AiRun
    {
        $order = app(Models::class)->order();
        $run = self::open($notice->id, $task, $locale, array_shift($order));
        self::dispatch($run, $order);

        return $run;
    }

    public function handle(Models $models, Investigator $investigator, AiExplainer $explainer): void
    {
        for ($run = $this->run; $run !== null; $run = $next) {
            $next = null;
            $start = hrtime(true);
            $run->update(['status' => 'running']);

            try {
                $model = $models->get($run->provider);
                $run->task === 'explain'
                    ? $explainer->work($run, $run->notice, $model, $run->locale)
                    : $investigator->work($run, Facts::of($run->notice), $model, $run->locale);
                $run->status = 'done';
            } catch (Throwable $error) {
                report($error);
                $run->fill(['status' => 'failed', 'error' => mb_substr($error->getMessage(), 0, 500)]);
                // Opened before this one closes, so the page never sees a gap between the two.
                $next = $this->others === [] ? null : self::open($run->notice_id, $run->task, $run->locale, array_shift($this->others));
            }

            $run->duration_ms = intdiv(hrtime(true) - $start, 1_000_000);
            $run->cost_usd = $models->cost($run->provider, $run->model, $run->tokens_in, $run->tokens_out);
            $run->save();
        }
    }

    /** The worker was stopped halfway. Close the run so the page doesn't wait for it. */
    public function failed(?Throwable $error): void
    {
        AiRun::where('notice_id', $this->run->notice_id)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error' => mb_substr((string) $error?->getMessage(), 0, 500)]);
    }

    private static function open(int $noticeId, string $task, string $locale, string $provider): AiRun
    {
        return AiRun::create([
            'notice_id' => $noticeId, 'task' => $task, 'locale' => $locale, 'provider' => $provider, 'model' => app(Models::class)->modelOf($provider),
            'version' => $task === 'explain' ? AiExplainer::VERSION : Investigator::VERSION,
        ]);
    }
}
