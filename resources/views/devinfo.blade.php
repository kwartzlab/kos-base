@extends('adminlte::page')

@section('title', 'Environment')

@section('content_header')
    <h1>Environment</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-body">
            @include('partials.environment-info')
        </div>
    </div>

    {{-- The last synthetic data check (App\Support\SyntheticDataCheck): counts only. --}}
    <div class="card" id="synthetic-data">
        <div class="card-header"><h3 class="card-title">Synthetic data</h3></div>
        <div class="card-body">
            <p>Made-up development data (from the data synthesizer or the old development seed) must never be in production. This checks the database for the marks it leaves and shows counts only.</p>
            @if ($syntheticCheck === null)
                <p><strong>Not checked yet on this server.</strong></p>
            @else
                @php($found = \App\Support\SyntheticDataCheck::found($syntheticCheck))
                @if ($syntheticCheck['error'] !== null)
                    <div class="alert alert-warning">{{ $syntheticCheck['error'] }}</div>
                @elseif ($found === [])
                    <div class="alert alert-success mb-2">None found.</div>
                @else
                    <div class="alert alert-danger mb-2">
                        <strong>This database holds synthetic development data.</strong> Tell the kOS developers, and do not remove anything until they know how it got here.
                    </div>
                    <table class="table table-sm mb-2" style="font-size: 0.85rem;">
                        <tbody>
                            @foreach ($found as $label => $count)
                                <tr><th style="width: 70%;">{{ $label }}</th><td>{{ $count }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
                <p class="text-muted" style="font-size: 0.85rem;">
                    Last checked {{ \Carbon\CarbonImmutable::parse($syntheticCheck['checked_at'])->setTimezone(config('app.timezone'))->format('Y-m-d H:i T') }}, by {{ $syntheticCheck['from'] }}.
                </p>
            @endif
            <form method="POST" action="{{ route('devinfo.synthetic-check') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-primary">Check now</button>
            </form>
        </div>
    </div>
@stop
