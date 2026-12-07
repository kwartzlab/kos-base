@extends('adminlte::page')

@section('title', 'Roll back data')

@section('content_header')
    <h1>Roll back data <small class="text-muted">synthetic, development only</small></h1>
@stop

@section('content')
    @if (session('rollback_done'))
        <div class="alert alert-success">{{ session('rollback_done') }}</div>
    @endif
    @if (session('rollback_error'))
        <div class="alert alert-danger">{{ session('rollback_error') }}</div>
    @endif
    @if ($problems)
        <div class="alert alert-danger">
            <strong>This database may not be changed:</strong>
            <ul class="mb-0">
                @foreach ($problems as $problem)
                    <li>{{ $problem }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            <p>
                Removes the data from the start of a day (lab time, {{ $timezone }}) up to the last generated hour, so
                <a href="{{ route('synthetic.generate') }}">Generate data</a> can run that stretch again with other
                settings. Only whole days, and only from the end: no gaps in the middle.
            </p>
            <p class="mb-3">
                Generated so far: <strong>{{ $start }}</strong> to
                <strong>{{ $last ? $last->format('Y-m-d H:00') : 'nothing yet' }}</strong>.
            </p>
            <form method="get" action="{{ route('synthetic.rollback') }}" class="form-inline">
                <label for="date" class="mr-2">Roll back to the start of</label>
                <input type="date" name="date" id="date" class="form-control mr-3" value="{{ $date }}"
                    min="{{ $start }}" max="{{ $last?->format('Y-m-d') }}" required>
                <div class="form-check mr-3">
                    <input class="form-check-input" type="radio" name="mode" id="mode-synthetic" value="synthetic" @checked($mode === 'synthetic')>
                    <label class="form-check-label" for="mode-synthetic">Remove synthetic data</label>
                </div>
                <div class="form-check mr-3">
                    <input class="form-check-input" type="radio" name="mode" id="mode-everything" value="everything" @checked($mode === 'everything')>
                    <label class="form-check-label" for="mode-everything">Go back in time (real records too)</label>
                </div>
                <button type="submit" class="btn btn-secondary" @disabled(! $last)>Preview</button>
            </form>
        </div>
    </div>

    @if ($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @endif

    @if ($plan)
        <form method="post" action="{{ route('synthetic.rollback.run') }}" id="rollback-form">
            @csrf
            <input type="hidden" name="date" value="{{ $plan['date'] }}">
            <input type="hidden" name="mode" value="{{ $plan['mode'] }}">

            <div class="card">
                <div class="card-header"><h3 class="card-title">Synthetic data from {{ $plan['date'] }} on</h3></div>
                <div class="card-body">
                    @php($s = $plan['synthetic'])
                    <p class="mb-1">
                        {{ number_format($s['records']) }} records removed ({{ number_format($s['members']) }} members),
                        {{ number_format($s['changes']) }} changes to older records undone,
                        {{ number_format($s['swipes']) }} swipes removed.
                    </p>
                    @if ($s['by_type'])
                        <p class="text-muted small mb-0">
                            @foreach ($s['by_type'] as $type => $n)
                                {{ $type }}: {{ number_format($n) }}@if (! $loop->last), @endif
                            @endforeach
                        </p>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Real records made since ({{ count($plan['real']) }})</h3>
                </div>
                <div class="card-body p-0">
                    @if ($plan['real'])
                        <table class="table table-sm mb-0">
                            <thead><tr><th style="width: 6em">Remove</th><th>Record</th><th>Why it must go</th></tr></thead>
                            <tbody>
                                @foreach ($plan['real'] as $key => $item)
                                    <tr>
                                        <td class="text-center">
                                            @if ($item['locked'])
                                                <input type="checkbox" checked disabled title="This record must go">
                                            @else
                                                <input type="hidden" name="shown[]" value="{{ $key }}">
                                                <input type="checkbox" name="remove[]" value="{{ $key }}" @checked($item['remove'])>
                                            @endif
                                        </td>
                                        <td>{{ $item['label'] }}<br><small class="text-muted">{{ $item['detail'] }}</small></td>
                                        <td><small>{{ $item['reason'] }}</small></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <p class="p-3 mb-0 text-muted">None: only synthetic data changes.</p>
                    @endif
                </div>
            </div>

            @foreach ($plan['warnings'] as $warning)
                <div class="alert alert-warning">{{ $warning }}</div>
            @endforeach

            <p>
                <button type="submit" class="btn btn-danger" @disabled($problems)>Roll back to the start of {{ $plan['date'] }}</button>
                <span class="text-muted ml-2">
                    One transaction: if anything would be left pointing at a removed record, nothing changes.
                </span>
            </p>
        </form>
    @endif
@stop

@section('js')
<script>
    document.getElementById('rollback-form')?.addEventListener('submit', function (event) {
        if (!confirm('Roll back? The removed records cannot be brought back (except by generating again).')) {
            event.preventDefault();
        }
    });
</script>
@stop
