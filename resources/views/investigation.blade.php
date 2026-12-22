@php
    use App\Agent\Action;
    use App\Explain\RuleExplainer;

    $run = $investigation;
    $done = $run?->status === 'done';
    $action = $done ? $run->action() : null;
    $open = $done && $run->accepted === null && $notice->status === App\Webhooks\NoticeStatus::Failed;
    $field = $done && $run->result['field'] ? RuleExplainer::fieldName($run->result['field'], app()->getLocale()) : '';
    $value = $action === Action::ConvertToNumber && $fix && $fix['field'] === $run->result['field'] ? $fix['suggestion'] : null;
    // One finding per line reads better than fully indented JSON.
    $lines = fn (array $found) => collect($found)->map(fn ($item, $key) => (is_int($key) ? '' : "{$key}: ").json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->join("\n");
    // Another provider may have been tried first. Say so instead of hiding it.
    $failedBefore = $run ? $notice->aiRuns->where('task', 'investigate')->where('status', 'failed')->where('provider', '!=', $run->provider)->where('id', '<', $run->id)
        ->where('id', '>', $notice->aiRuns->where('task', 'investigate')->where('status', 'done')->where('id', '<', $run->id)->max('id') ?? 0) : collect();
@endphp
<section class="agent" id="agent">
    <h2>{{ __('testigo.agent.title') }}</h2>

    @if ($run?->isRunning())
        <p class="working" role="status"><i class="lamp ignored" aria-hidden="true"></i>{{ __('testigo.agent.working', ['model' => $run->model]) }}</p>
        <p class="error" data-stuck @unless ($run->isStuck()) hidden @endunless>{{ __('testigo.agent.stuck') }} <code>php artisan queue:work</code></p>
        <noscript><p><a href="{{ url()->current() }}">{{ __('testigo.agent.refresh') }}</a></p></noscript>
    @elseif ($done)
        <p class="proposal">{{ Str::ucfirst(__("testigo.agent.actions.{$action->value}", ['field' => $field])) }}</p>
        <p>{{ $run->result['reason'] }}</p>

        @if ($open)
            <form method="post" action="{{ route('ai.decide', $run) }}" class="actions">
                @csrf
                @if ($value !== null)<input type="hidden" name="value" value="{{ $value }}">@endif
                <button name="accepted" value="1" @class(['main' => $action->runsHere()]) @if ($action->runsHere()) data-busy="{{ __('testigo.fix.sending') }}" @endif>
                    {{ $value !== null ? __('testigo.agent.accept_value', ['value' => $value]) : __($action->runsHere() ? 'testigo.show.resend' : 'testigo.agent.useful') }}</button>
                <button name="accepted" value="0" class="quiet">{{ __($action->runsHere() ? 'testigo.agent.reject' : 'testigo.agent.not_useful') }}</button>
            </form>
        @elseif ($run->accepted !== null)
            <p class="note">{{ __($run->accepted ? 'testigo.agent.accepted' : 'testigo.agent.rejected', ['date' => $run->decided_at->tz(config('testigo.timezone'))->isoFormat('LLL')]) }}</p>
        @endif

        <details>
            <summary>{{ __('testigo.agent.how') }}</summary>
            <ol class="steps">
                @foreach ($run->steps as $step)
                    <li>
                        <strong>{{ __('testigo.agent.tools.'.(isset($step['blocked']) ? 'blocked' : (Lang::has("testigo.agent.tools.{$step['tool']}") ? $step['tool'] : 'unknown'))) }}</strong>
                        @if ($why = $step['blocked'] ?? $step['why'])<p>{{ $why }}</p>@endif
                        <pre class="code" tabindex="0">{{ $lines($step['found']) }}</pre>
                    </li>
                @endforeach
            </ol>
            <p class="note">{{ __('testigo.agent.saw') }}</p>
        </details>
        <p class="note">{{ __('testigo.agent.by', ['model' => $run->model, 'seconds' => max(1, round($run->duration_ms / 1000)), 'cost' => $run->cost_usd === null ? __('testigo.ai.no_price') : ($run->cost_usd == 0 ? __('testigo.ai.free') : '$'.number_format($run->cost_usd, 4))]) }}</p>
    @elseif ($run)
        <p class="error">{{ __('testigo.agent.failed') }}</p>
    @else
        <p>{{ __('testigo.agent.intro') }}</p>
    @endif

    @if ($failedBefore->isNotEmpty() && $done)
        <p class="note">{{ __('testigo.agent.stepped_in', ['model' => $run->model, 'failed' => $failedBefore->pluck('model')->unique()->join(', ')]) }}</p>
    @endif

    @if (! $run?->isRunning() && ! $open && config('testigo.ai.enabled') && $notice->status === App\Webhooks\NoticeStatus::Failed)
        <form method="post" action="{{ route('notices.ai', $notice) }}" class="actions">@csrf<button name="task" value="investigate">{{ __($run ? 'testigo.agent.again' : 'testigo.agent.start') }}</button></form>
    @endif
</section>
