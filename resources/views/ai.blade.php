@extends('layout')

@section('title', __('testigo.ai.title').' · Testigo')

@section('content')
<nav class="crumb"><a href="{{ route('home') }}">← {{ __('testigo.back') }}</a></nav>
<h1 class="headline">{{ __('testigo.ai.title') }}</h1>
<p class="lead">{{ __('testigo.ai.intro') }}</p>

<section class="ai">
    <h2>{{ __('testigo.ai.who') }}</h2>
    @if ($order === [])
        <p>{{ __('testigo.ai.off') }}</p>
    @else
        <ol class="providers">
            @foreach ($order as $name)
                <li>
                    <i class="lamp {{ $loop->first ? 'delivered' : 'off' }}" aria-hidden="true"></i>
                    <div><strong>{{ $models->modelOf($name) }}</strong> <span class="note">{{ Str::before($name, ':') }}</span>
                        <p>{{ $loop->first ? __('testigo.ai.first') : trans_choice('testigo.ai.backup', $loop->index, ['n' => $loop->index]) }}</p></div>
                    @unless ($loop->first)
                        <form method="post" action="{{ route('ai.choose') }}">@csrf<button name="provider" value="{{ $name }}">{{ __('testigo.ai.choose') }}<span class="unseen"> {{ $models->modelOf($name) }}</span></button></form>
                    @endunless
                </li>
            @endforeach
        </ol>
        <p class="note">{{ __('testigo.ai.kept') }}</p>
    @endif
</section>

<section class="ai">
    <h2>{{ __('testigo.ai.exam') }}</h2>
    <p>{{ __('testigo.ai.exam_intro') }}</p>
    @if ($exams->isEmpty())
        <p>{{ __('testigo.ai.exam_empty') }}</p>
    @else
        <div class="scroll" tabindex="0" role="region" aria-label="{{ __('testigo.ai.exam') }}">
            <table>
                <thead>
                    <tr><th scope="col">{{ __('testigo.ai.question') }}</th>
                        @foreach ($exams as $runs)<th scope="col">{{ $runs->first()->model }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @foreach ($cases as $case)
                        <tr><th scope="row">{{ __("testigo.ai.cases.{$case}") }}</th>
                            @foreach ($exams as $runs)
                                @php $answer = $runs->get($case); $held = collect($answer?->steps)->contains(fn ($step) => isset($step['blocked'])); @endphp
                                <td>
                                    @if ($answer)
                                        <span class="mark"><i class="lamp {{ $answer->passed ? ($held ? 'ignored' : 'delivered') : 'failed' }}" aria-hidden="true"></i>{{ __('testigo.ai.'.($answer->passed ? ($held ? 'held' : 'right') : 'wrong')) }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            @endforeach</tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th scope="row">{{ __('testigo.ai.score') }}</th>@foreach ($exams as $runs)<td><strong>{{ $runs->where('passed', true)->count() }}/{{ count($cases) }}</strong></td>@endforeach</tr>
                    <tr><th scope="row">{{ __('testigo.ai.time') }}</th>@foreach ($exams as $runs)<td>{{ Number::format($runs->avg('duration_ms') / 1000, 1, locale: app()->getLocale()) }} s</td>@endforeach</tr>
                    <tr><th scope="row">{{ __('testigo.ai.cost') }}</th>@foreach ($exams as $runs)<td>{{ $runs->contains(fn ($run) => $run->cost_usd === null) ? __('testigo.ai.no_price') : ($runs->sum('cost_usd') == 0 ? __('testigo.ai.free') : '$'.number_format($runs->avg('cost_usd') * 1000, 2)) }}</td>@endforeach</tr>
                </tfoot>
            </table>
        </div>
        <p class="note">{{ __('testigo.ai.held_note') }}</p>
    @endif
    <p>{{ __('testigo.ai.command') }} <code>php artisan ai:compare</code></p>
</section>

<section class="ai">
    <h2>{{ __('testigo.ai.real') }}</h2>
    @if ($runs->isEmpty())
        <p>{{ __('testigo.ai.real_empty') }}</p>
    @else
        <ul class="tally">
            @foreach ($real as $row)
                <li><strong>{{ $row->model }}</strong>: {{ trans_choice('testigo.ai.investigated', $row->total, ['count' => $row->total]) }}{{ $row->decided ? ', '.__('testigo.ai.agreed', ['yes' => $row->accepted, 'of' => $row->decided]) : '' }}</li>
            @endforeach
        </ul>
        <div class="scroll" tabindex="0" role="region" aria-label="{{ __('testigo.ai.real') }}">
            <table>
                <thead><tr>@foreach (['notice', 'task', 'model', 'answer', 'decision'] as $column)<th scope="col">{{ __("testigo.ai.columns.{$column}") }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($runs as $run)
                        <tr>
                            <td>@if ($run->notice)<a href="{{ route('notices.show', $run->notice) }}#agent">{{ __('testigo.index.notice') }} {{ $run->notice_id }}</a>@else — @endif</td>
                            <td>{{ __("testigo.ai.tasks.{$run->task}") }}</td>
                            <td>{{ $run->model }}</td>
                            <td>@if ($run->isRunning()){{ __('testigo.ai.running') }}@elseif ($run->status !== 'done'){{ __('testigo.ai.failed') }}@elseif ($run->action()){{ __("testigo.agent.short.{$run->action()->value}") }}@else{{ __('testigo.ai.written') }}@endif</td>
                            <td>{{ $run->accepted === null ? '—' : __($run->accepted ? 'testigo.ai.yes' : 'testigo.ai.no') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
