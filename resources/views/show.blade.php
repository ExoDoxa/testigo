@extends('layout')

@php
    use App\Explain\Explanation;
    use App\Explain\PayloadLines;
    use App\Explain\RuleExplainer;
    use App\Webhooks\Diagnosis;
    use App\Webhooks\NoticeStatus;

    $status = $notice->status;
    $leg = $notice->diagnosis?->leg();
    $arrived = in_array($status, [NoticeStatus::Delivered, NoticeStatus::Resolved], true);

    $firstLeg = $arrived || $leg !== 'sender' ? 'delivered' : $status->value;
    $secondLeg = $arrived ? 'delivered' : ($leg === 'sender' ? 'off' : 'failed');
    $routeText = match (true) {
        $arrived => 'ok',
        $status === NoticeStatus::Ignored => 'duplicate',
        $leg === 'sender' => 'sender',
        default => 'destination',
    };

    $fieldName = $fix ? RuleExplainer::fieldName($fix['field'], app()->getLocale()) : null;
    // One main button at a time: while a proposal waits for an answer, that one leads.
    $proposed = $investigation?->status === 'done' && $investigation->accepted === null && $investigation->action()->runsHere();
    // Nothing to correct: the rules pass and the store never judged the content.
    $ready = ! $fix && in_array($notice->diagnosis, [Diagnosis::DestinationDown, null], true);
@endphp

@section('title', $title.' · Testigo')

@section('content')
@if ($notice->aiIsWorking())<div data-wait="{{ route('notices.ai.state', $notice) }}" hidden></div>@endif
<nav class="crumb">
    <a href="{{ route('home') }}">← {{ __('testigo.back') }}</a>
    @if ($next)<a href="{{ route('notices.show', $next) }}">{{ __('testigo.show.next') }} →</a>@endif
</nav>

<h1 class="headline"><span style="view-transition-name: notice-{{ $notice->id }}">{{ $title }}</span></h1>
<p class="meta">
    {{ __('testigo.index.notice') }} {{ $notice->id }} · {{ $notice->source->name }} · {{ __("testigo.status.{$status->value}") }}
</p>

<div class="route {{ session('sent') ? 'sent' : '' }}" role="img" aria-label="{{ __("testigo.show.route.{$routeText}") }}">
    <span class="stop">{{ __('testigo.show.sender') }}</span>
    <span class="wire {{ $firstLeg }}"><i class="lamp {{ $firstLeg }}"></i></span>
    <span class="stop">Testigo</span>
    <span class="wire {{ $secondLeg }}"><i class="lamp {{ $secondLeg }}"></i></span>
    <span class="stop">{{ __('testigo.show.destination') }}</span>
</div>

<div class="detail">
    <div>
        @if ($explanation)
            <section class="explain">
                @if ($arrived)
                    <h2>{{ __('testigo.show.before') }}</h2>
                    <p class="was">{{ $explanation->title }}</p>
                @endif
                <fieldset>
                    <legend>{{ __('testigo.show.explained_for') }}</legend>
                    @foreach (Explanation::AUDIENCES as $audience)
                        <input type="radio" name="audience" value="{{ $audience }}" id="for-{{ $audience }}" @checked($audience === 'support')>
                        <label for="for-{{ $audience }}">{{ __("testigo.audiences.{$audience}") }}</label>
                    @endforeach
                    <div class="says" aria-live="polite">
                        @foreach (Explanation::AUDIENCES as $audience)
                            <p class="for-{{ $audience }}">{{ $explanation->{$audience} }}</p>
                        @endforeach
                    </div>
                </fieldset>
                <div class="actions">
                    <button type="button" class="quiet" data-copy-visible=".says p" data-done="{{ __('testigo.show.copied') }}" hidden>{{ __('testigo.show.copy_text') }}</button>
                    @if ($writing?->isRunning())
                        <span class="note">{{ __('testigo.agent.writing') }}</span>
                    @elseif (! $explanation->byAi && config('testigo.ai.enabled'))
                        <form method="post" action="{{ route('notices.ai', $notice) }}">@csrf<button class="quiet" name="task" value="explain">{{ __('testigo.show.ask_ai') }}</button></form>
                    @endif
                </div>
                @if ($explanation->byAi)
                    <p class="note">{{ __('testigo.show.by_ai', ['model' => $explanation->byAi]) }}</p>
                @elseif ($writing && ! $writing->isRunning())
                    <p class="error">{{ __('testigo.show.ai_failed') }}</p>
                @endif
            </section>
        @endif

        @if ($investigation || (config('testigo.ai.enabled') && $status === NoticeStatus::Failed && $notice->diagnosis))
            @include('investigation')
        @endif

        @if ($notice->canResend())
            <section class="fix" id="fix">
                <h2>{{ $fix ? __('testigo.fix.title', ['field' => $fieldName]) : __($ready ? 'testigo.fix.title_ready' : 'testigo.fix.title_json') }}</h2>

                @if ($fix)
                    <p>{{ $fix['received'] !== null ? __('testigo.fix.received', ['value' => $fix['received']]) : __('testigo.fix.missing') }} {{ __('testigo.fix.check') }}</p>
                @elseif ($ready)
                    <p>{{ __('testigo.fix.ready') }}</p>
                @endif

                @if (config('testigo.demo') && ! $storeOn)
                    <div class="warning">
                        <p>{{ __('testigo.fix.store_off') }}</p>
                        @include('store-switch')
                    </div>
                @endif

                <form method="post" action="{{ route('notices.resend', $notice) }}">
                    @csrf
                    @if ($fix)
                        <label class="field" for="value">{{ Str::ucfirst($fieldName) }}</label>
                        <input type="text" id="value" name="value" value="{{ old('value', $fix['suggestion']) }}" autocomplete="off"
                            @if ($fix['type'] === 'number') inputmode="decimal" @endif
                            @error('value') aria-invalid="true" @enderror
                            aria-describedby="{{ $errors->has('value') ? 'value-error' : 'value-hint' }}">
                        @if ($fix['type'] === 'number' && ! $errors->has('value'))<p class="hint" id="value-hint">{{ __('testigo.fix.number_hint') }}</p>@endif
                        @error('value')<p class="error" id="value-error" role="alert">{{ $message }}</p>@enderror
                    @endif

                    @error('payload')<p class="error" id="payload-error" role="alert">{{ $message }}</p>@enderror

                    <details @if (! $fix && ! $ready) open @endif>
                        <summary>{{ __('testigo.fix.advanced') }}</summary>
                        <textarea name="payload" class="code" rows="{{ min(18, substr_count($draft, "\n") + 2) }}" spellcheck="false"
                            aria-label="{{ __('testigo.fix.json_label') }}" aria-describedby="json-state" data-original="{{ $notice->payload }}"
                            data-ok="{{ __('testigo.fix.json_ok') }}" data-bad="{{ __('testigo.fix.json_bad') }}">
{{ $draft }}</textarea>
                        <div class="editor-foot">
                            <p id="json-state" aria-live="polite"></p>
                            <button type="button" class="quiet" data-restore hidden>{{ __('testigo.fix.restore') }}</button>
                        </div>
                    </details>

                    <button @class(['main' => ! $proposed]) data-busy="{{ __('testigo.fix.sending') }}">{{ __($ready ? 'testigo.show.resend' : 'testigo.fix.send') }}</button>
                </form>
            </section>
        @elseif ($notice->diagnosis === Diagnosis::BadSignature)
            <section class="warning"><p>{{ __('testigo.show.signature_block') }}</p></section>
        @endif

        @if ($explanation)
            <section>
                <h2>{{ __('testigo.show.reply') }}</h2>
                <p>{{ __('testigo.show.reply_hint') }}</p>
                <form method="post" action="{{ route('notices.reply', $notice) }}">
                    @csrf
                    <textarea name="reply" id="reply" rows="4" maxlength="2000" aria-label="{{ __('testigo.show.reply') }}">
{{ old('reply', $notice->reply ?? $explanation->client) }}</textarea>
                    @error('reply')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <div class="actions">
                        <button>{{ __('testigo.show.approve') }}</button>
                        @if ($notice->reply_approved_at)
                            <button type="button" class="quiet" data-copy="{{ $notice->reply }}" data-done="{{ __('testigo.show.copied') }}">{{ __('testigo.show.copy') }}</button>
                        @endif
                    </div>
                    @if ($notice->reply_approved_at)
                        <p class="note">{{ __('testigo.show.approved', ['date' => $notice->reply_approved_at->tz(config('testigo.timezone'))->isoFormat('LLL')]) }}. {{ __('testigo.show.edit_reply') }}</p>
                    @endif
                </form>
            </section>
        @endif
    </div>

    <div class="evidence">
        <section>
            <h2>{{ __('testigo.show.payload') }}</h2>
            <pre class="code" tabindex="0" aria-label="{{ __('testigo.show.payload') }}">@foreach (PayloadLines::of($notice->payload, $notice->details['field'] ?? null) as $line)<span @class(['line', 'marked' => $line['marked']])>{{ $line['text'] }}</span>
@endforeach</pre>
            <p class="note">{{ __('testigo.show.original_kept') }}</p>
        </section>

        <section>
            <h2>{{ __('testigo.history.title') }}</h2>
            <ol class="history">
                <li>
                    <i class="lamp off" aria-hidden="true"></i>
                    <div><strong>{{ __('testigo.history.arrived') }}</strong> <time datetime="{{ $notice->created_at->toIso8601String() }}">{{ $notice->created_at->tz(config('testigo.timezone'))->isoFormat('ll LTS') }}</time></div>
                </li>
                @if ($leg === 'sender')
                    <li>
                        <i class="lamp {{ $status === NoticeStatus::Ignored ? 'ignored' : 'failed' }}" aria-hidden="true"></i>
                        <div><strong>{{ __($status === NoticeStatus::Ignored ? 'testigo.history.ignored' : 'testigo.history.stopped') }}</strong> <p>{{ $explanation->title }}</p></div>
                    </li>
                @endif
                @foreach ($notice->attempts as $attempt)
                    @php $code = $attempt->status_code; $ok = $code >= 200 && $code < 300; @endphp
                    <li>
                        <i class="lamp {{ $ok ? 'delivered' : 'failed' }}" aria-hidden="true"></i>
                        <div>
                            <strong>{{ __('testigo.history.'.($ok ? 'accepted' : ($code === null || $code >= 500 ? 'down' : 'rejected'))) }}</strong>
                            <time datetime="{{ $attempt->created_at->toIso8601String() }}">{{ $attempt->created_at->tz(config('testigo.timezone'))->isoFormat('ll LTS') }}</time>
                            @if ($attempt->corrected)<p>{{ __('testigo.history.corrected') }}</p>@endif
                            @unless ($ok)<p>{{ RuleExplainer::readable((string) $attempt->response) }}</p>@endunless
                            <p class="technical">{{ __('testigo.history.technical', ['code' => $code ?? '—', 'ms' => $attempt->duration_ms]) }}</p>
                        </div>
                    </li>
                @endforeach
                @if ($status === NoticeStatus::Resolved)
                    <li><i class="lamp delivered" aria-hidden="true"></i><div><strong>{{ __('testigo.history.resolved') }}</strong></div></li>
                @endif
                @if ($notice->reply_approved_at)
                    <li><i class="lamp off" aria-hidden="true"></i><div><strong>{{ __('testigo.history.approved') }}</strong> <time datetime="{{ $notice->reply_approved_at->toIso8601String() }}">{{ $notice->reply_approved_at->tz(config('testigo.timezone'))->isoFormat('ll LTS') }}</time></div></li>
                @endif
            </ol>
        </section>
    </div>
</div>
@endsection
