<?php

namespace App\DevSeed;

/**
 * Measures a finished simulation the way the board statistics measured the real lab, so the two
 * can be compared. Each measure is [what it is, the simulated value, the real value].
 */
final class Calibration
{
    public function __construct(private Simulator $sim, private string $end) {}

    public function measures(): array
    {
        $s = fn ($k) => $this->sim->setting($k);
        $m = [];
        $threeYearsAgo = date('Y-m-d', strtotime($this->end) - 3 * 365 * 86400);

        // members by status at the end
        $counts = [];
        foreach ($this->sim->people as $p) {
            $counts[$p->status] = ($counts[$p->status] ?? 0) + 1;
        }
        foreach ($s('reference_status_counts') as $status => $real) {
            $m["status: $status"] = [$counts[$status] ?? 0, $real];
        }

        // applications by year
        $byYear = array_count_values(array_map(fn ($d) => (int) substr($d, 0, 4), $this->sim->applications));
        foreach ($s('applications.per_year') as $year => $real) {
            $m["applications in $year"] = [$byYear[$year] ?? 0, $real];
        }

        // retention: admitted members interviewed from October 2018, still members N months on
        foreach ($s('retention.after_months') as $months => $real) {
            $still = $total = 0;
            foreach ($this->sim->people as $p) {
                $admitted = $this->firstDate($p, 'active');
                if ($p->founder || $admitted === null || $admitted < '2018-10-01') {
                    continue;
                }
                $at = date('Y-m-d', strtotime("$admitted +$months months"));
                if ($at > $this->end) {
                    continue;
                }
                $total++;
                $still += in_array($this->statusOn($p, $at), ['active', 'hiatus', 'suspended']) ? 1 : 0;
            }
            $m["still members after $months months"] = [$total ? $still / $total : null, $real, 'share'];
        }
        $m['still members after 60 months (check)'] = [$this->retention(60), 0.19, 'share'];

        // business members' hours a week (each visit day counted at the middle visit length)
        $hours = [];
        foreach ($this->sim->people as $p) {
            $yearAgo = date('Y-m-d', strtotime($this->end) - 365 * 86400);
            if ($p->business && $p->status === 'active' && $this->statusOn($p, $yearAgo) === 'active'
                && ! in_array('hiatus', array_slice($p->history, -3))) {
                $days = 0;
                foreach ($this->sim->visitDays[$p->id] ?? [] as $month => $set) {
                    foreach (array_keys($set) as $d) {
                        $days += "$month-$d" > date('Y-m-d', strtotime($this->end) - 365 * 86400) ? 1 : 0;
                    }
                }
                $hours[] = $days * $s('simulation.business_visit_hours.p50') / 52;
            }
        }
        $m['business members, hours a week (check)'] = [$hours ? array_sum($hours) / count($hours) : null, array_sum($s('simulation.business_hours_per_week')) / 2];
        foreach ([2018, 2020, 2022, 2024, 2026] as $y) {
            $by = $this->sim->interviewsBy[$y] ?? [];
            $all = array_sum($by);
            $m["interviewer places held by founders, $y (check)"] = [$all ? ($by['founders'] ?? 0) / $all : null, null, 'share'];
        }

        // visiting: each of the last 36 months, active members on the 15th who came in
        $monthly = $weekly = $n = 0;
        for ($i = 1; $i <= 36; $i++) {
            $month = date('Y-m', strtotime(substr($this->end, 0, 7)."-01 -$i months"));
            foreach ($this->sim->people as $p) {
                if ($this->statusOn($p, "$month-15") !== 'active') {
                    continue;
                }
                $days = count($this->sim->visitDays[$p->id][$month] ?? []);
                $n++;
                $monthly += $days > 0 ? 1 : 0;
                $weekly += $days >= 4 ? 1 : 0;
            }
        }
        $m['active members who visit in a month'] = [$n ? $monthly / $n : null, $s('visits.monthly_visiting_share'), 'share'];
        $m['active members who visit 4+ days in a month'] = [$n ? $weekly / $n : null, $s('visits.weekly_visiting_share'), 'share'];

        // visit days in the last year, members active all year
        $yearAgo = date('Y-m-d', strtotime($this->end) - 365 * 86400);
        $days = [];
        foreach ($this->sim->people as $p) {
            if ($p->founder || $this->statusOn($p, $yearAgo) !== 'active' || $p->status !== 'active') {
                continue;
            }
            $count = 0;
            foreach ($this->sim->visitDays[$p->id] ?? [] as $month => $set) {
                foreach (array_keys($set) as $d) {
                    $count += "$month-$d" > $yearAgo ? 1 : 0;
                }
            }
            $days[] = $count;
        }
        sort($days);
        foreach ($s('visits.days_per_year') as $pct => $real) {
            $m["visit days a year, $pct"] = [$days ? $days[(int) floor((count($days) - 1) * substr($pct, 1) / 100)] : null, $real];
        }

        // training: admitted in the last 3 years, trained on at least one tool
        $trained = $admittedRecent = 0;
        $toFirst = [];
        foreach ($this->sim->people as $p) {
            $admitted = $this->firstDate($p, 'active');
            if ($p->founder || $admitted === null || $admitted < $threeYearsAgo) {
                continue;
            }
            $admittedRecent++;
            if ($p->firstTrainedOn !== null) {
                $trained++;
                $toFirst[] = (strtotime($p->firstTrainedOn) - strtotime($admitted)) / 86400;
            }
        }
        sort($toFirst);
        $m['admitted members who get trained'] = [$admittedRecent ? $trained / $admittedRecent : null, $s('training.trained_share'), 'share'];
        foreach ($s('training.days_to_first') as $pct => $real) {
            $m["days to first training, $pct"] = [$toFirst ? $toFirst[(int) floor((count($toFirst) - 1) * substr($pct, 1) / 100)] : null, $real];
        }
        $tools = [];
        $onTeam = $active = 0;
        $trainers = [];
        foreach ($this->sim->people as $p) {
            if ($p->status !== 'active') {
                continue;
            }
            $active++;
            $tools[] = count($p->trained);
            $onTeam += $p->onTeam ? 1 : 0;
            foreach (array_keys($p->trains) as $g) {
                $trainers[$g] = ($trainers[$g] ?? 0) + 1;
            }
        }
        $realTools = 0;
        foreach ($s('training.tools_per_member') as $k => $share) {
            $realTools += $k * $share;
        }
        $m['tools an active member is trained on (mean)'] = [$tools ? array_sum($tools) / count($tools) : null, $realTools];
        $m['active members on a team'] = [$active ? $onTeam / $active : null, $s('teams.member_share'), 'share'];
        $perTool = array_values($trainers);
        sort($perTool);
        $m['trainers per tool, median'] = [$perTool ? $perTool[intdiv(count($perTool), 2)] : null, $s('teams.trainers_per_tool.p50')];
        // the mean moves smoothly, so the tuning steers by it; the real mean is estimated from
        // the percentiles (p10 + 2 x p50 + p90) / 4
        $tpt = $s('teams.trainers_per_tool');
        $m['trainers per tool, mean'] = [$perTool ? array_sum($perTool) / count($perTool) : null, ($tpt['p10'] + 2 * $tpt['p50'] + $tpt['p90']) / 4];

        // planned sessions are about as common as spontaneous ones (planned_training.share; a few
        // planned ones fall through); group trainings come on top
        $t = $this->sim->trainingsBy;
        $share = $s('simulation.planned_training.share');
        $m['planned trainings per spontaneous one (check)'] = [$t['spontaneous'] ? $t['planned'] / $t['spontaneous'] : null, $share / (1 - $share)];
        $m['group training authorizations (check)'] = [$t['group'], null];
        $n = $this->sim->newTrainersBy;
        $m['planned new trainers per spontaneous one (check)'] = [$n['spontaneous'] ? $n['planned'] / $n['spontaneous'] : null, $share / (1 - $share)];

        // tool sessions a month, last 3 years (only tools with a measured figure)
        $months = [];
        for ($i = 1; $i <= 36; $i++) {
            $months[] = date('Y-m', strtotime(substr($this->end, 0, 7)."-01 -$i months"));
        }
        foreach ($s('tools.sessions_per_month') as $tool => $real) {
            $sessions = array_sum(array_intersect_key($this->sim->toolSessions[$tool] ?? [], array_flip($months)));
            $m["$tool sessions a month (check)"] = [$sessions / 36, $real];
        }

        // key fobs: members admitted in the simulation (at least 120 days before the end) who never
        // got one, and the days from joining to the first fob
        $never = $admitted = 0;
        $days = [];
        foreach ($this->sim->people as $p) {
            $joined = $this->firstDate($p, 'active');
            if ($p->founder || $joined === null || $joined > date('Y-m-d', strtotime($this->end) - 120 * 86400)) {
                continue;
            }
            $admitted++;
            if ($p->fobOn === null) {
                $never += $p->keyId === null ? 1 : 0;
            } else {
                $days[] = (strtotime($p->fobOn) - strtotime($joined)) / 86400;
            }
        }
        sort($days);
        $m['admitted members who never get a key fob (check)'] = [$admitted ? $never / $admitted : null, $s('keys.without_key_share'), 'share'];
        $m['days from joining to the first key fob, p90 (check)'] = [$days ? $days[(int) floor(0.9 * (count($days) - 1))] : null, $s('keys.days_to_first_key.p90')];
        // tool sessions by members with no door swipe that day (Tuesday front door, forgotten fobs)
        $d = $this->sim->toolSessionsDoor;
        $m['tool sessions with no door swipe that day (check)'] = [array_sum($d) ? $d['without'] / array_sum($d) : null, $s('tools.without_door_swipe_share'), 'share'];
        // Tuesday's share of visit days (days with a door swipe)
        $byDay = array_fill(0, 7, 0);
        foreach ($this->sim->visitDays as $months) {
            foreach ($months as $month => $set) {
                if ($month >= substr($threeYearsAgo, 0, 7)) {
                    foreach (array_keys($set) as $day) {
                        $byDay[(int) date('N', strtotime("$month-$day")) - 1]++;
                    }
                }
            }
        }
        $m['Tuesday share of visit days (check)'] = [array_sum($byDay) ? $byDay[1] / array_sum($byDay) : null, $s('visits.weekday.Tue'), 'share'];

        // hiatus starts and leaving per member-year, last 3 years
        $hiatus = $leaves = $memberDays = 0;
        foreach ($this->sim->people as $p) {
            if ($p->founder) {
                continue;
            }
            $prev = null;
            foreach ($p->history as $d => $st) {
                if ($d >= $threeYearsAgo && $prev === 'active') {
                    $hiatus += $st === 'hiatus' ? 1 : 0;
                    $leaves += in_array($st, Simulator::LEFT) ? 1 : 0;
                }
                $prev = $st;
            }
            $memberDays += $this->daysActive($p, $threeYearsAgo);
        }
        $years = $memberDays / 365.25;
        $m['hiatus starts per member-year'] = [$years ? $hiatus / $years : null, $s('hiatus.per_member_year')];
        // for reference only: the real membership still includes members from before 2018, who
        // rarely leave, so its overall rate is lower than a membership that started in 2018
        $m['leaving (from active) per member-year*'] = [$years ? $leaves / $years : null, $s('staying.leave_per_day') * 365.25];

        return $m;
    }

    private function retention(int $months): ?float
    {
        $still = $total = 0;
        foreach ($this->sim->people as $p) {
            $admitted = $this->firstDate($p, 'active');
            if ($p->founder || $admitted === null) {
                continue;
            }
            $at = date('Y-m-d', strtotime("$admitted +$months months"));
            if ($at > $this->end) {
                continue;
            }
            $total++;
            $still += in_array($this->statusOn($p, $at), ['active', 'hiatus', 'suspended']) ? 1 : 0;
        }

        return $total ? $still / $total : null;
    }

    private function statusOn(Person $p, string $date): ?string
    {
        $status = null;
        foreach ($p->history as $d => $st) {
            if ($d > $date) {
                break;
            }
            $status = $st;
        }

        return $status;
    }

    private function firstDate(Person $p, string $status): ?string
    {
        foreach ($p->history as $d => $st) {
            if ($st === $status) {
                return $d;
            }
        }

        return null;
    }

    private function daysActive(Person $p, string $from): int
    {
        $days = 0;
        $prevDate = null;
        $prev = null;
        foreach ($p->history + [$this->end => '(end)'] as $d => $st) {
            if ($prev === 'active') {
                $a = max($prevDate, $from);
                $days += max(0, (strtotime(min($d, $this->end)) - strtotime($a)) / 86400);
            }
            $prevDate = $d;
            $prev = $st;
        }

        return (int) $days;
    }
}
