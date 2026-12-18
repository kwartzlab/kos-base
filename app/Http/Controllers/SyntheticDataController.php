<?php

namespace App\Http\Controllers;

use App\DevSeed\DbWriter;
use App\DevSeed\Repertoire;
use App\DevSeed\Rollback;
use App\DevSeed\Runner;
use App\DevSeed\Sliders;
use App\DevSeed\SyntheticDataGuard;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The synthetic data tool pages (development only; see routes/synthetic.php): Generate data runs
 * the generator from where the last run stopped, with the page's sliders, and streams its log to
 * the browser as it happens. Roll back data removes the synthetic data from a day on.
 */
class SyntheticDataController extends Controller
{
    public function generate(Runner $runner): View
    {
        $settings = $runner->settings();
        $tz = $settings['lab']['timezone'];
        $next = null;
        $nextError = null;
        try {
            $next = $runner->nextHour();
        } catch (RuntimeException $e) {
            $nextError = $e->getMessage();
        }
        $now = CarbonImmutable::now('UTC')->startOfHour();

        return view('synthetic.generate', [
            'problems' => SyntheticDataGuard::databaseProblems(),
            'last' => DbWriter::readMarker()?->setTimezone($tz),
            'next' => $next?->setTimezone($tz),
            'nextError' => $nextError,
            'now' => $now->setTimezone($tz),
            'gapDays' => $next && $next < $now ? $next->diffInHours($now) / 24 : 0,
            'warnDays' => $runner->warnDays(),
            'sliders' => Sliders::definitions($settings),
            'defaults' => Sliders::defaults($settings),
            'seed' => (int) $settings['random_seed'],
            'timezone' => $tz,
            'repertoire' => Repertoire::groups($settings),
            'notGenerated' => Repertoire::notGenerated(),
        ]);
    }

    /** The Roll back data page: pick a day and a mode, see what would go, then roll back. */
    public function rollback(Request $request, Runner $runner): View
    {
        $settings = $runner->settings();
        $tz = $settings['lab']['timezone'];
        $last = DbWriter::readMarker()?->setTimezone($tz);
        $date = (string) $request->query('date', '');
        $mode = $request->query('mode') === 'everything' ? 'everything' : 'synthetic';
        $plan = null;
        $error = null;
        if ($date !== '') {
            try {
                $plan = (new Rollback($runner))->plan($date, $mode, $request->user()->id);
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        }

        return view('synthetic.rollback', [
            'problems' => SyntheticDataGuard::databaseProblems(),
            'start' => $settings['start_date'],
            'last' => $last,
            'date' => $date !== '' ? $date : $last?->format('Y-m-d'),
            'mode' => $mode,
            'plan' => $plan,
            'error' => $error,
            'timezone' => $tz,
        ]);
    }

    /** Rolls back, keeping the real records the developer unticked. */
    public function rollbackRun(Request $request, Runner $runner): RedirectResponse
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'mode' => 'required|in:synthetic,everything',
            'shown' => 'nullable|array',
            'shown.*' => 'string',
            'remove' => 'nullable|array',
            'remove.*' => 'string',
        ]);
        // Every real record the page offered (and could be kept) that the developer unticked.
        $keep = array_values(array_diff($data['shown'] ?? [], $data['remove'] ?? []));
        $back = redirect()->route('synthetic.rollback', ['date' => $data['date'], 'mode' => $data['mode']]);
        try {
            $result = (new Rollback($runner))->execute($data['date'], $data['mode'], $keep);
        } catch (RuntimeException $e) {
            return $back->with('rollback_error', $e->getMessage());
        }
        $d = $result['done'];

        return redirect()->route('synthetic.rollback')->with('rollback_done', sprintf(
            'Rolled back to the start of %s: %d records deleted, %d put back, %d changed back, %d swipes and other rows deleted, %d audit entries removed%s. The next run starts on %s.',
            $data['date'], $d['deleted'], $d['restored'], $d['reverted'], $d['rows'], $d['audits'],
            $keep ? ', '.count($keep).' real record(s) kept' : '', $data['date']));
    }

    /** Runs the generator and streams its log: one line per thing that happened, then "## DONE" or "## ERROR". */
    public function run(Request $request, Runner $runner): JsonResponse|StreamedResponse
    {
        $data = $request->validate([
            'span' => 'required|in:now,days,hours,until',
            'days' => 'nullable|required_if:span,days|integer|min:1|max:4000',
            'hours' => 'nullable|required_if:span,hours|integer|min:1|max:96000',
            'until' => 'nullable|required_if:span,until|date',
            'seed' => 'nullable|integer',
            'sliders' => 'nullable|array',
            'confirm_long' => 'nullable|boolean',
        ]);
        if ($problems = SyntheticDataGuard::problems()) {
            return response()->json(['message' => 'Refused: this database may not be written to.', 'problems' => $problems], 403);
        }

        try {
            ['from' => $from, 'until' => $until] = $runner->window(
                $data['span'] === 'until' ? $data['until'] : null,
                $data['span'] === 'days' ? (int) $data['days'] : null,
                $data['span'] === 'hours' ? (int) $data['hours'] : null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }
        if ($until <= $from) {
            return response()->json(['message' => 'Nothing to do: the database is already generated up to now.'], 409);
        }
        $days = $from->diffInHours($until) / 24;
        if ($days > $runner->warnDays() && ! ($data['confirm_long'] ?? false)) {
            return response()->json(['warning' => sprintf('This run covers %.1f days, more than the %d-day limit for one run. Confirm to go ahead.',
                $days, $runner->warnDays()), 'days' => $days], 409);
        }

        $settings = $runner->settings();
        $seed = (int) ($data['seed'] ?? $settings['random_seed']);
        $sliders = Sliders::clean($settings, $data['sliders'] ?? []);
        $tz = $settings['lab']['timezone'];

        return response()->stream(function () use ($runner, $from, $until, $seed, $sliders, $tz) {
            @set_time_limit(0);
            if (function_exists('apache_setenv')) {
                // Apache would otherwise compress, and so hold back, the streamed log.
                @apache_setenv('no-gzip', '1');
            }
            // Each line goes out as soon as it is written (pushed through any output buffer).
            $send = function (string $line) {
                echo $line, "\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            $send('## START '.json_encode([
                'from' => $from->setTimezone($tz)->format('Y-m-d H:00'),
                'until' => $until->setTimezone($tz)->format('Y-m-d H:00'),
                'seed' => $seed,
                'sliders' => $sliders,
            ]));
            try {
                $result = $runner->run($from, $until, $seed, $sliders, $send);
                $send('## DONE '.json_encode($result));
            } catch (Throwable $e) {
                $send('## ERROR '.$e->getMessage());
            }
        }, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
