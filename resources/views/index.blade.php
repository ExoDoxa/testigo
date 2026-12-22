@extends('layout')

@php
    $pending = $counts['pending'];
    $filtered = $view !== 'all' || $leg || $search !== '';
@endphp

@section('title', $pending ? "({$pending}) Testigo" : 'Testigo')

@section('content')
<section class="board">
    <h1>{{ trans_choice('testigo.index.pending', $pending, ['count' => $pending]) }}</h1>
    <div class="route">
        <span class="stop">{{ __('testigo.show.sender') }}</span>
        @foreach (['sender' => 'Testigo', 'destination' => __('testigo.show.destination')] as $side => $stop)
            @php $lamp = $counts[$side] ? 'failed' : 'delivered'; @endphp
            <span class="wire {{ $lamp }}">
                <i class="lamp {{ $lamp }}" aria-hidden="true"></i>
                @if ($counts[$side])
                    <a href="{{ route('home', ['leg' => $side]) }}#list">{{ trans_choice("testigo.index.leg_{$side}", $counts[$side], ['count' => $counts[$side]]) }}</a>
                @else
                    <span>{{ trans_choice("testigo.index.leg_{$side}", 0) }}</span>
                @endif
            </span>
            <span class="stop">{{ $stop }}</span>
        @endforeach
    </div>
</section>

<div class="home" id="list">
    <section aria-label="{{ __('testigo.index.filter') }}">
        <div class="tools">
            <nav class="views" aria-label="{{ __('testigo.index.filter') }}">
                @foreach (['all', 'pending', 'delivered'] as $name)
                    <a href="{{ route('home', array_filter(['view' => $name === 'all' ? null : $name, 'q' => $search])) }}" @if ($view === $name && ! $leg) aria-current="page" @endif>{{ __("testigo.index.views.{$name}") }}</a>
                @endforeach
                @if ($leg)
                    <span aria-current="page">{{ __("testigo.index.only_leg.{$leg}") }}</span>
                @endif
            </nav>
            <form class="search" role="search" action="{{ route('home') }}">
                @if ($view !== 'all')<input type="hidden" name="view" value="{{ $view }}">@endif
                <label for="q">{{ __('testigo.index.search') }}</label>
                <input type="search" id="q" name="q" value="{{ $search }}" placeholder="{{ __('testigo.index.search_hint') }}" autocomplete="off">
            </form>
        </div>

        <a class="fresh" href="{{ request()->fullUrl() }}" data-pulse="{{ route('pulse') }}" data-latest="{{ $latest }}" hidden>{{ __('testigo.index.new') }}</a>

        @if ($notices->isEmpty())
            <div class="empty">
                @if ($filtered)
                    <h2>{{ __('testigo.index.none') }}</h2>
                    <p>{{ __('testigo.index.none_hint') }}</p>
                    <p><a href="{{ route('home') }}">{{ __('testigo.index.clear') }}</a></p>
                @else
                    <h2>{{ __(config('testigo.demo') ? 'testigo.index.empty_demo' : 'testigo.index.empty') }}</h2>
                @endif
            </div>
        @else
            <ol class="notices">
                @foreach ($notices as $notice)
                    <li class="{{ $notice->status->value }}">
                        <a href="{{ route('notices.show', $notice) }}">
                            <i class="lamp {{ $notice->status->value }}" aria-hidden="true"></i>
                            <span class="what">
                                <strong style="view-transition-name: notice-{{ $notice->id }}">{{ $titles($notice) }}</strong>
                                <span>{{ __('testigo.index.notice') }} {{ $notice->id }} · {{ $notice->source->name }}</span>
                            </span>
                            <span class="state">{{ __("testigo.status.{$notice->status->value}") }}</span>
                            <time datetime="{{ $notice->created_at->toIso8601String() }}">{{ $notice->created_at->diffForHumans() }}</time>
                        </a>
                    </li>
                @endforeach
            </ol>
            {{ $notices->fragment('list')->links('pages') }}
        @endif
    </section>

    @if (config('testigo.demo'))
        <aside class="bench">
            <h2>{{ __('testigo.bench.title') }}</h2>
            <p>{{ __('testigo.bench.intro') }}</p>
            <form method="post" action="{{ route('demo.send') }}" class="keys">
                @csrf
                @foreach (App\Demo\DemoCases::NAMES as $case)
                    <button name="case" value="{{ $case }}">{{ __("testigo.bench.cases.{$case}") }}</button>
                @endforeach
            </form>
            @include('store-switch')
        </aside>
    @endif
</div>
@endsection
