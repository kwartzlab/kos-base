@extends('adminlte::page')

@section('title', 'Generate data')

@section('content_header')
    <h1>Generate data <small class="text-muted">synthetic, development only</small></h1>
@stop

@section('content')
    @if ($problems)
        <div class="alert alert-danger">
            <strong>This database may not be written to:</strong>
            <ul class="mb-0">
                @foreach ($problems as $problem)
                    <li>{{ $problem }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Time window</h3></div>
                <div class="card-body">
                    <p>
                        Last generated: <strong>{{ $last ? $last->format('Y-m-d H:00') : 'never (base seed only)' }}</strong><br>
                        @if ($next)
                            Next run starts: <strong id="next-start">{{ $next->format('Y-m-d H:00') }}</strong> (lab time, {{ $timezone }})
                        @else
                            <span class="text-danger">{{ $nextError }}</span>
                        @endif
                    </p>

                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="span" id="span-now" value="now" checked>
                        <label class="form-check-label" for="span-now">Up to now ({{ number_format($gapDays, 1) }} days)</label>
                    </div>
                    <div class="form-check form-inline">
                        <input class="form-check-input" type="radio" name="span" id="span-days" value="days">
                        <label class="form-check-label mr-2" for="span-days">For</label>
                        <input type="number" class="form-control form-control-sm mr-2" id="days" value="7" min="1" style="width: 6em">
                        <span>days</span>
                    </div>
                    <div class="form-check form-inline">
                        <input class="form-check-input" type="radio" name="span" id="span-hours" value="hours">
                        <label class="form-check-label mr-2" for="span-hours">For</label>
                        <input type="number" class="form-control form-control-sm mr-2" id="hours" value="24" min="1" style="width: 6em">
                        <span>hours</span>
                    </div>
                    <div class="form-check form-inline">
                        <input class="form-check-input" type="radio" name="span" id="span-until" value="until">
                        <label class="form-check-label mr-2" for="span-until">Up to</label>
                        <input type="date" class="form-control form-control-sm" id="until">
                    </div>

                    <div id="long-warning" class="alert alert-warning mt-3 mb-0" style="display: none"></div>

                    <div class="form-group form-inline mt-3 mb-0">
                        <label for="seed" class="mr-2">Random seed</label>
                        <input type="number" class="form-control form-control-sm" id="seed" value="{{ $seed }}" style="width: 10em">
                    </div>
                </div>
                <div class="card-footer">
                    <button type="button" class="btn btn-primary" id="generate" @disabled($problems || ! $next)>Generate</button>
                    <span id="status" class="ml-2"></span>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Sliders</h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" id="reset-sliders" title="Back to the config file's values">Reset to config</button>
                    </div>
                </div>
                <div class="card-body">
                    <p class="text-muted small">
                        Your choices are kept in a cookie on this browser. The config file
                        (database/seeders/data/devseed-config.php) is never changed.
                    </p>
                    @foreach ($sliders as $name => $def)
                        <div class="form-group">
                            <label for="slider-{{ $name }}" class="d-flex justify-content-between mb-0">
                                <span>{{ $def['label'] }}</span>
                                <span><strong id="value-{{ $name }}"></strong> <small class="text-muted" id="default-{{ $name }}"></small></span>
                            </label>
                            <input type="range" class="custom-range synthetic-slider" id="slider-{{ $name }}"
                                data-name="{{ $name }}" data-default="{{ $defaults[$name] }}" data-percent="{{ ! empty($def['percent']) ? 1 : 0 }}"
                                min="{{ $def['min'] }}" max="{{ $def['max'] }}" step="{{ $def['step'] }}" value="{{ $defaults[$name] }}">
                            <small class="form-text text-muted mt-0">{{ $def['help'] }}</small>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">What happened <span id="line-count" class="text-muted"></span></h3>
            <div class="card-tools">
                <button type="button" class="btn btn-tool" id="download" disabled>Download the full log</button>
            </div>
        </div>
        <div class="card-body">
            <div id="summary"></div>
            <pre id="log" class="mb-0" style="max-height: 60vh; overflow: auto; font-size: 0.8rem">The log appears here as the run goes.</pre>
        </div>
    </div>

    {{-- The list comes from App\DevSeed\Repertoire: keep that in step with the Simulator. --}}
    <div class="card card-outline card-info collapsed-card" id="what-can-happen">
        <div class="card-header">
            <h3 class="card-title">What can happen in a run</h3>
            <div class="card-tools">
                <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button>
            </div>
        </div>
        <div class="card-body">
            <p>
                Everything the generator knows how to do, by kind of activity: how likely it is, at the default
                settings (the sliders change some of these), and what it writes to the database.
            </p>
            <p>
                <span class="badge badge-secondary">not recorded</span> marks what only exists in the generator's
                memory while it runs, to decide what happens next (who is in the building, for example). kOS records
                nothing for it, so do not look for it in the database. The run log does not say what is
                recorded; this list does.
            </p>
            @foreach ($repertoire as $group)
                <h5 class="mt-3">{{ $group['title'] }}</h5>
                <ul>
                    @foreach ($group['items'] as $item)
                        <li class="mb-2">
                            <strong>{{ $item['what'] }}</strong>
                            @if ($item['memory'])
                                <span class="badge badge-secondary">not recorded</span>
                            @endif
                            <br><span>{{ $item['chance'] }}</span>
                            <br><small class="text-muted">In the database: {{ $item['record'] }}</small>
                        </li>
                    @endforeach
                </ul>
            @endforeach
            <h5 class="mt-3">Not generated yet</h5>
            <p class="text-muted mb-1">What kOS can record that the generator never makes: the gaps to fill.</p>
            <ul>
                @foreach ($notGenerated as $gap)
                    <li>{{ $gap }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@stop

@section('js')
<script>
(function () {
    const page = {
        warnDays: @json($warnDays),
        gapDays: @json($gapDays),
        next: @json($next?->format('Y-m-d\TH:i')),
        runUrl: @json(route('synthetic.run')),
        // kOS's layout has no csrf-token meta tag, so the page carries its own.
        csrf: @json(csrf_token()),
    };
    const SHOWN = 5000;          // lines kept on screen; the download has them all
    const COOKIE = 'devseed_sliders';
    const $ = (id) => document.getElementById(id);
    const sliders = Array.from(document.querySelectorAll('.synthetic-slider'));

    // ---- sliders and their cookie ----
    const show = (s, v) => s.dataset.percent === '1' ? Math.round(v * 100) + '%' : (+v).toFixed(2).replace(/\.?0+$/, '');
    function readCookie() {
        const hit = document.cookie.split('; ').find((c) => c.startsWith(COOKIE + '='));
        try { return hit ? JSON.parse(decodeURIComponent(hit.split('=')[1])) : {}; } catch (e) { return {}; }
    }
    function saveCookie() {
        const values = {};
        sliders.forEach((s) => { values[s.dataset.name] = +s.value; });
        document.cookie = COOKIE + '=' + encodeURIComponent(JSON.stringify(values)) + '; path=/dev; max-age=31536000; SameSite=Lax';
    }
    function label(s) {
        $('value-' + s.dataset.name).textContent = show(s, s.value);
        const moved = Math.abs(+s.value - +s.dataset.default) > 1e-9;
        $('default-' + s.dataset.name).textContent = moved ? '(config: ' + show(s, s.dataset.default) + ')' : '(config)';
    }
    const saved = readCookie();
    sliders.forEach((s) => {
        if (saved[s.dataset.name] !== undefined) s.value = saved[s.dataset.name];
        label(s);
        s.addEventListener('input', () => { label(s); saveCookie(); });
    });
    $('reset-sliders').addEventListener('click', () => {
        document.cookie = COOKIE + '=; path=/dev; max-age=0; SameSite=Lax';
        sliders.forEach((s) => { s.value = s.dataset.default; label(s); });
    });

    // ---- the window and its warning ----
    const span = () => document.querySelector('input[name=span]:checked').value;
    function estimateDays() {
        switch (span()) {
            case 'now': return page.gapDays;
            case 'days': return +$('days').value;
            case 'hours': return +$('hours').value / 24;
            case 'until': return page.next && $('until').value ? (new Date($('until').value + 'T00:00') - new Date(page.next)) / 864e5 : 0;
        }
    }
    function warn() {
        const days = estimateDays();
        const box = $('long-warning');
        box.style.display = days > page.warnDays ? '' : 'none';
        box.textContent = 'This run covers about ' + days.toFixed(1) + ' days, more than the ' + page.warnDays
            + '-day limit for one run. You will be asked to confirm. For long stretches, devseed:generate on the command line is quicker to follow.';
    }
    document.querySelectorAll('input[name=span], #days, #hours, #until').forEach((el) => el.addEventListener('input', warn));
    warn();

    // ---- running, with the log streamed in ----
    let all = [];
    let shown = [];             // lines and day headers: {text, day}
    let lastDay = null;
    let drawing = false;
    const escape = (t) => t.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]);
    function draw() {
        drawing = false;
        const log = $('log');
        log.innerHTML = shown.map((l) => l.day ? '<strong>' + escape(l.text) + '</strong>' : escape(l.text)).join('\n');
        log.scrollTop = log.scrollHeight;
        $('line-count').textContent = '(' + all.length.toLocaleString() + ' lines' + (all.length > SHOWN ? ', the last ' + SHOWN.toLocaleString() + ' shown' : '') + ')';
    }
    // A bold header as each day begins (only on the page: the downloaded log is the lines alone).
    // Days with nothing in the log still get theirs.
    function dayHeaders(line) {
        const m = /^(\d{4})-(\d{2})-(\d{2}) /.exec(line);
        if (!m) return;
        const day = new Date(+m[1], m[2] - 1, +m[3]);
        if (lastDay && day <= lastDay) return;
        // from the day after the last one shown (or this day, at the start) up to this day
        const d = lastDay ? new Date(lastDay.getFullYear(), lastDay.getMonth(), lastDay.getDate() + 1) : new Date(day);
        for (; d <= day; d.setDate(d.getDate() + 1)) {
            const text = d.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) + ' begins...';
            shown.push({ text: (shown.length ? '\n' : '') + text, day: true });
        }
        lastDay = day;
    }
    function addLine(line) {
        all.push(line);
        dayHeaders(line);
        shown.push({ text: line });
        if (shown.length > SHOWN) shown.splice(0, shown.length - SHOWN);
        if (!drawing) { drawing = true; requestAnimationFrame(draw); }
    }
    function say(text, kind) {
        $('summary').innerHTML = '';
        const div = document.createElement('div');
        div.className = 'alert alert-' + kind;
        div.textContent = text;
        $('summary').appendChild(div);
    }
    function handle(line) {
        if (line.startsWith('## START ')) {
            const s = JSON.parse(line.slice(9));
            say('Generating ' + s.from + ' to ' + s.until + ' (lab time), seed ' + s.seed + '...', 'info');
        } else if (line.startsWith('## DONE ')) {
            const r = JSON.parse(line.slice(8));
            say('Done in ' + Math.round(r.seconds) + ' s: ' + r.lines.toLocaleString() + ' things happened. Members now: ' + r.members + '.', 'success');
        } else if (line.startsWith('## ERROR ')) {
            say('Stopped: ' + line.slice(9) + ' Every finished day is kept; the next run carries on from there.', 'danger');
        } else if (line !== '') {
            addLine(line);
        }
    }

    async function run(confirmLong) {
        const body = {
            span: span(), days: $('days').value, hours: $('hours').value, until: $('until').value,
            seed: $('seed').value, sliders: {}, confirm_long: confirmLong,
        };
        sliders.forEach((s) => { body.sliders[s.dataset.name] = +s.value; });
        const response = await fetch(page.runUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': page.csrf,
            },
            body: JSON.stringify(body),
        });
        if (!response.ok) {
            const answer = await response.json().catch(() => ({ message: response.statusText }));
            if (answer.warning && !confirmLong) {
                if (confirm(answer.warning)) return run(true);
                return;
            }
            say((answer.message || 'Refused.') + (answer.problems ? ' ' + answer.problems.join(' ') : ''), 'danger');
            return;
        }
        all = []; shown = []; lastDay = null; draw();
        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let rest = '';
        for (;;) {
            const { value, done } = await reader.read();
            if (done) break;
            const lines = (rest + decoder.decode(value, { stream: true })).split('\n');
            rest = lines.pop();
            lines.forEach(handle);
        }
        if (rest) handle(rest);
        $('download').disabled = all.length === 0;
    }

    $('generate').addEventListener('click', async () => {
        const button = $('generate');
        if (estimateDays() > page.warnDays && !confirm($('long-warning').textContent)) return;
        button.disabled = true;
        $('status').textContent = 'Running...';
        try {
            await run(estimateDays() > page.warnDays);
        } catch (e) {
            say('The connection was lost: ' + e.message + '. Every finished day is kept; reload the page to see where it stopped.', 'danger');
        } finally {
            button.disabled = false;
            $('status').innerHTML = '<a href="">Reload</a> to see where the next run starts.';
        }
    });

    $('download').addEventListener('click', () => {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([all.join('\n') + '\n'], { type: 'text/plain' }));
        a.download = 'devseed-log.txt';
        a.click();
        URL.revokeObjectURL(a.href);
    });
})();
</script>
@stop
