<?php

namespace App\DevSeed;

/**
 * Everything the generator (Simulator) can make happen, by kind of activity, with how likely each
 * is and what it writes to the database: the "What can happen in a run" card on the Generate data
 * page. The chances are worked out from the settings (devseed-config.php with the calibrated
 * values), so they follow the settings when those change.
 *
 * Keep it in step with the Simulator: when it learns a new action, add it here (and take it off
 * notGenerated()). An action with 'memory' => true only exists in the generator's memory while a
 * run goes (a visit, a member leaving the building): kOS records nothing for it.
 */
class Repertoire
{
    /** @return list<array{title: string, items: list<array{what: string, chance: string, record: string, memory: bool}>}> */
    public static function groups(array $s): array
    {
        $sim = $s['simulation'];
        $v = $s['visits'];
        $app = $s['applications'];
        $boost = $sim['business_volunteer_boost'];

        // A typical member: the median of visit days a year, before the monthly bursts.
        $typical = $v['days_per_year']['p50'] * $sim['keenness_scale'] / 365;
        $tuesday = $typical * $v['weekday']['Tue'] * 7 * $sim['tuesday']['ordinary_visit_scale'];
        $or = $sim['orientation'];
        $fd = $sim['front_door'];
        [$lo, $hi] = $sim['business_hours_per_week'];
        $business = fn ($h) => min(0.95, $h / 5 / $sim['business_visit_hours']['p50']);
        $toolDeny = $s['tools']['deny_share'] / (1 - $s['tools']['deny_share']);

        $teamRoles = array_diff_key($s['teams']['role_weights'], ['trainer' => 0, 'lead' => 0]);
        $teamTotal = array_sum($teamRoles);
        $roles = implode(', ', array_map(fn ($r, $w) => "$r ".self::pct($w / $teamTotal), array_keys($teamRoles), $teamRoles));

        $years = $app['per_year'];
        ksort($years);
        $o = $app['outcomes'];
        $joins = $o['admitted'] / ($o['admitted'] + $o['abandoned']);
        $da = $app['days_to_admitted'];
        $db = $app['days_to_abandoned'];

        $st = $s['staying'];
        $leave = fn ($m) => $st['leave_per_day'] * $m * $sim['leave_scale'];
        $hiatus = fn ($m) => $st['hiatus_per_day'] * $m * $sim['hiatus_scale'];
        $lb = array_values($st['leave_by_days_since_visit']);
        $hb = $st['hiatus_by_days_since_visit'];
        $ls = $s['leaving']['status'];
        $hl = $s['hiatus']['length_days'];
        $sl = $s['suspension']['length_days'];
        $pt = $sim['planned_training'];

        return [
            ['title' => 'Visits and swipes', 'items' => [
                self::item('An active member comes in for a visit',
                    'Per member per day: about '.self::pct($typical).' for a typical member ('.$v['days_per_year']['p50'].' visit days a year), '
                    .self::pct($tuesday).' on Tuesdays (the open night\'s founders and regulars come on top). Members with no key fob do not come in. Twice as often in their first '.$sim['new_member_days'].' days; keenness halves about every '
                    .$sim['keenness_half_life_years'].' years; less beyond '.$sim['keen_within_km'].' km, in proportion; visits come in monthly bursts. '
                    .'Small businesses ('.self::pct($sim['business_share']).' of members): '.self::pct($business($lo)).' to '.self::pct($business($hi)).' each weekday, 3% at weekends. '
                    .'Each visit has a goal, which sets how long it lasts and which tools are used (below).',
                    'Only its swipes, below.', true),
                self::item('Tuesday open night: founders and regulars come in for the evening',
                    'Each founder: '.self::byYear($sim['tuesday']['founder_chance_by_year']).' of Tuesdays, and one always hosts. '
                    .'Regulars ('.self::pct($sim['tuesday']['regular_share']).' of members, '.$boost.' times more among small businesses): '
                    .self::pct($sim['tuesday']['regular_chance']).' of Tuesdays, once they have been members '.$sim['tuesday']['regular_after_days'].' days.',
                    'Only their swipes.', true),
                self::item('A member arrives through a door with their key fob',
                    'Every visit by a member with a key fob, except the two below. Doors: '.implode(', ', array_map(fn ($d, $w) => self::shortDoor($d).' '.self::pct($w), array_keys($v['door_split']), $v['door_split'])).'. '
                    .'By bike (through the Blacksmithing door): within '.$sim['bike_within_km'].' km, '.self::pct($sim['bike_chance']['summer']).' of visits April to October, '
                    .self::pct($sim['bike_chance']['winter']).' otherwise.',
                    'authentications: an allowed door swipe. "By bike" is not recorded, only the door.'),
                self::item('On a Tuesday evening, a member walks in through the open Front Door',
                    self::pct($fd['share']).' of members arriving '.$fd['from'].' to '.$fd['until'].' on '.$fd['weekday'].'s (the Front Door has no gatekeeper), '
                    .'and every new member coming in for their orientation. They are in the building like anyone else (and may sit in on interviews).',
                    'Nothing for coming in; any later swipe (a tool, stepping out and back in) is recorded.', true),
                self::item('A member forgets their key fob at home, and someone lets them in',
                    'About '.$sim['forgot_fob_per_week'].' a week across the whole lab (members are asked not to let people in). '
                    .'Without their fob they cannot start a tool with a gatekeeper device that visit.',
                    'Nothing.', true),
                self::item('A member steps out and back in',
                    self::pct(1 - $v['swipes_per_day'][1]).' of visits with a key fob have more than one door swipe.',
                    'authentications: another allowed door swipe.'),
                self::item('A key fob is refused at a door, and the member tries again',
                    self::pct($v['deny_share']).' of door swipes.',
                    'authentications: a refused swipe a minute before the allowed one.'),
                self::item('A member starts a tool they are trained on',
                    'As many sessions as the visit\'s goal uses (below), on its tools that have a device and that the member is trained on.',
                    'authentications: an allowed swipe at the tool.'),
                self::item('A member is refused at a tool they are not trained on',
                    self::pct($toolDeny).' a tool session (when there is a device tool they are not trained on).',
                    'authentications: a refused swipe at the tool.'),
                self::item('A member leaves',
                    'At the end of every visit, as long as its goal needs (below). Everyone still in the building leaves at the end of a run.',
                    'Nothing: kOS has no swipe out. The generator uses it to know who is in the building (for training, interviews and tool use).', true),
            ]],
            ['title' => 'Why members come in (each visit\'s goal)', 'items' => self::goals($s)],
            ['title' => 'Planned gatherings', 'items' => self::events($s)],
            ['title' => 'Training and teams', 'items' => [
                self::item('A trainer trains a member on a tool, on the spot',
                    self::pct($sim['training_chance_per_hour']).' each hour a trainer is in the building with someone not yet trained on one of their tools '
                    .'(at most one person a trainer an hour; not on the member\'s first night; only as many tools as the member wants to learn'
                    .implode('', array_map(fn ($t, $n) => '; no one more on the '.$t.' while '.$n.' active members are trained on it', array_keys($sim['max_trained'] ?? []), $sim['max_trained'] ?? [])).').',
                    'authorizations, with its audit entry.'),
                self::item('A member asks on Slack to be trained on a tool, and a trainer volunteers: a planned training',
                    self::pct($pt['share']).' of the trainings above are planned instead of done on the spot: the member asks on Slack, and '
                    .$pt['days_ahead'][0].' to '.$pt['days_ahead'][1].' days later a trainer of the tool, any of them at random, meets them at the lab, '
                    .$pt['weekday_start'][0].' to '.$pt['weekday_start'][1].' on weekdays, '.$pt['weekend_start'][0].' to '.$pt['weekend_start'][1]
                    .' at weekends. They arrive within 30 minutes of each other; the trainer starts the tool, and after '.$pt['minutes'][0].' to '
                    .$pt['minutes'][1].' minutes authorizes the member, who tests their key fob on it.',
                    'authorizations (with its audit entry), and the swipes: the trainer\'s and the member\'s test. The request and the '
                    .'session itself are not recorded (not in training_sessions either).'),
                ...array_map(fn ($name, $gt) => self::item('Group training on the '.$name,
                    'Every '.$gt['weekday'].' at '.$gt['at'].' once there are '.$gt['from_active_members'].' active members: a trainer of '
                    .implode(' or ', $gt['tools']).', at random, trains '.($gt['size'][0] === $gt['size'][1] ? $gt['size'][0] : $gt['size'][0].' to '.$gt['size'][1])
                    .' members who want to learn more tools (members in their first 180 days '.$sim['group_training_new_member_weight'].' times likelier). '
                    .'Each is authorized on '.(count($gt['tools']) > 1 ? 'every one' : 'it').' after '.$gt['minutes'].' minutes and tests their key fob.',
                    'authorizations and swipes, as for a planned training. The session is not recorded.'), array_keys($sim['group_training']), $sim['group_training']),
                self::item('A member becomes a trainer, after working alongside one',
                    self::pct($sim['new_trainer_chance_per_hour']).' each hour a member trained on a tool for '.$sim['training_days_before_trainer']
                    .' days or more is in the building with a trainer of it ('.$boost.' times more for small businesses; never founders; at most '
                    .$sim['max_trainers_per_tool'].' trainers a tool).',
                    'team_assignments (trainer) and user_roles (Approved Trainers).'),
                self::item('A member asks to become a trainer, and a trainer mentors them at a planned session',
                    self::pct($pt['share']).' of the new trainers above are planned the same way instead: the member asks on Slack, and a trainer of '
                    .'the tool, any of them at random, mentors them at the lab '.$pt['days_ahead'][0].' to '.$pt['days_ahead'][1].' days later.',
                    'team_assignments (trainer) and user_roles (Approved Trainers), and the member\'s swipe on the tool. The request and the session '
                    .'are not recorded.'),
                self::item('A member joins a team',
                    self::pct($sim['team_join_per_visit']).' of visits by a member with no team role ('.$boost.' times more for small businesses; never founders). Role: '.$roles.'.',
                    'team_assignments.'),
                self::item('A trainer removes a member\'s authorization on a tool',
                    'About '.$s['training']['revocations_per_month'].' a month with 279 active members, in proportion to the membership ('
                    .self::pct($s['training']['revocations_per_month'] / 30.44).' a night at that size).',
                    'authorizations: deleted, with its audit entry.'),
            ]],
            ['title' => 'Applications and joining', 'items' => [
                self::item('Someone is interviewed and applies',
                    'Tuesday evenings, '.$sim['interview_from'].' to '.$sim['interview_until'].': each year\'s measured count from '.array_key_first($years).' to '
                    .array_key_last($years).' ('.min($years).' to '.max($years).' a year), then '.$app['per_week'].' a week; by month from '
                    .min($app['seasonality']).' to '.max($app['seasonality']).' times the average (October busiest); one more or fewer at random each week.',
                    'users (applicant), user_statuses, form_submissions (the membership application form, filled in), a photo.'),
                self::item('A former member applies again',
                    self::pct($app['returning_share']).' of interviews (someone who left more than 180 days before).',
                    'user_statuses (applicant) on their existing user.'),
                self::item('The board approves an application',
                    $sim['decision_after_days'].' days after the interview, unless it declines: '.self::pct(1 - $o['denied']).'.',
                    'Nothing: kOS keeps no record of the approval itself.', true),
                self::item('The board declines an application',
                    self::pct($o['denied']).' of applications, '.$sim['decision_after_days'].' days after the interview.',
                    'user_statuses (applicant-denied).'),
                self::item('An approved applicant joins at their new member orientation and gets a key fob',
                    self::pct($joins * (1 - $or['no_show_share'])).' of approved applicants, on the first Tuesday on or after a day typically '.$da['p50']
                    .' days after the interview ('.$da['p10'].' to '.$da['p90'].'), at about 19:10 to 19:40. They come in through the Front Door, '
                    .'get their fob, stay for the evening, and are '.$or['interviewer_weight'].' times likelier than other members to sit in on an interview.',
                    'user_statuses (active), keys (with its audit entry); the orientation itself is not recorded.'),
                self::item('An approved applicant pays and becomes a member, but does not come in for their orientation',
                    self::pct($joins * $or['no_show_share']).' of approved applicants. Each Tuesday in their first '.$or['late_within_days'].' days, '
                    .self::pct($or['late_chance_per_tuesday']).' come for a later orientation and get their fob; the rest never get one (about '
                    .self::pct($s['keys']['without_key_share']).' of new members, as in the real data). Without a fob they never come in or get trained, '
                    .'and after '.$or['late_within_days'].' days they are '.$or['leave_boost_without_fob'].' times likelier to leave.',
                    'user_statuses (active); keys if they come for a later orientation.'),
                self::item('An approved applicant never comes in, and the application is closed as abandoned',
                    'The other '.self::pct(1 - $joins).', typically '.$db['p50'].' days after the interview ('.$db['p10'].' to '.$db['p90'].').',
                    'user_statuses (applicant-abandoned).'),
            ]],
            ['title' => 'Membership status (each night, for each active member except founders)', 'items' => [
                self::item('A member leaves the lab: cancels ('.self::pct($ls['inactive']).'), stops paying and is recorded as abandoned ('
                    .self::pct($ls['inactive-abandoned']).'), or is terminated by the board ('.self::pct($ls['terminated']).')',
                    self::pct($leave($lb[0])).' a night if they visited in the last 90 days, '.self::pct($leave($lb[1])).' after 91 to 180 days away, '
                    .self::pct($leave($lb[2])).' after 181 to 365, '.self::pct($leave($lb[3])).' after a year; '.round($sim['leave_after_2_years'], 2)
                    .' times that after 2 years a member, '.round($sim['leave_after_5_years'], 2).' times after 5; '.$or['leave_boost_without_fob']
                    .' times for a member with no key fob '.$or['late_within_days'].' days after joining.',
                    'user_statuses (inactive, inactive-abandoned or terminated).'),
                self::item('A member goes on hiatus',
                    self::pct($hiatus($hb[0])).' a night if they visited in the last 14 days, '.self::pct($hiatus($hb[15])).' after 15 to 90 days away, '
                    .self::pct($hiatus($hb[91])).' after 91 to 365, '.self::pct($hiatus($hb[366])).' after a year. Typically '.$hl['p50'].' days ('
                    .$hl['p10'].' to '.$hl['p90'].').',
                    'user_statuses: hiatus, and the planned return (active, dated ahead).'),
                self::item('A member comes back from hiatus',
                    self::pct($s['hiatus']['returns_share']).' of hiatuses, on the planned day.',
                    'users.status (the return was recorded when the hiatus began).'),
                self::item('A member does not come back from hiatus, and their membership ends',
                    'The other '.self::pct(1 - $s['hiatus']['returns_share']).'.',
                    'user_statuses: inactive; the planned return is deleted.'),
                self::item('The board suspends a member',
                    self::pct($s['suspension']['per_member_year'] / 365).' a night ('.$s['suspension']['per_member_year'].' a member-year). Typically '
                    .$sl['p50'].' days ('.$sl['p10'].' to '.$sl['p90'].').',
                    'user_statuses (suspended).'),
                self::item('A suspension ends',
                    'Every suspension, on its last day.',
                    'user_statuses (active).'),
            ]],
            ['title' => 'Key fobs and accounts (each night, for each active member except founders)', 'items' => [
                self::item('A member reports a lost key fob and is given a new one',
                    self::pct($sim['key_replacements_per_member_year'] / 365).' a night ('.$sim['key_replacements_per_member_year'].' a member-year).',
                    'keys: a new one added and the old one deleted.'),
                self::item('A member changes their kOS password',
                    self::pct($s['profile']['password_changes_per_member_year'] / 365).' a night ('.$s['profile']['password_changes_per_member_year'].' a member-year).',
                    'users.password, with its audit entry.'),
            ]],
        ];
    }

    /** What kOS can record that the generator never makes: the gaps to fill. */
    public static function notGenerated(): array
    {
        return [
            'Members logging in to kOS',
            'Editing a profile: name, pronouns, address, photo, skills, social links',
            'Training sessions and their attendees (planned and group trainings happen, but are not written to training_sessions yet)',
            'Certifications',
            'Team join requests (members ask; here they are simply added)',
            'Leaving a team, or a change of team lead',
            'Other roles: board elections, key fob assigners, bookkeeper',
            'User flags, such as key fobs disabled',
            'Forms other than the membership application',
            'Reports',
            'Gatekeeper status updates from the devices',
            'New or retired tools and doors',
            'API tokens',
        ];
    }

    // One item per goal: who it is open to, when, how long the visit lasts and what it swipes.
    private static function goals(array $s): array
    {
        $sim = $s['simulation'];
        $items = [];
        $followedBy = [];
        foreach ($sim['goals'] as $key => $g) {
            if (isset($g['follow_up'])) {
                $followedBy[$g['follow_up']['goal']] = [$g['label'], $g['follow_up']];
            }
        }
        $given = ['open_night' => 'Given to the founders and regulars who come in for Tuesday open night (above).',
            'orientation' => 'Given to a new member on the Tuesday evening they join (or a later Tuesday, for those who did not come).',
            'event' => 'Given to everyone at a planned gathering or session (below); the log names it.'];
        foreach ($sim['goals'] as $key => $g) {
            $parts = [];
            if (! empty($g['arranged'])) {
                if (isset($followedBy[$key])) {
                    [$label, $f] = $followedBy[$key];
                    $parts[] = 'A second visit '.$f['after_days'].' day'.($f['after_days'] > 1 ? 's' : '').' after '.self::pct($f['chance'])
                        .' of visits to '.$label.' (unless they come in that day anyway).';
                } else {
                    $parts[] = $given[$key] ?? 'Given by the simulator.';
                }
            } else {
                $open = [];
                if (! empty($g['business'])) {
                    $open[] = 'small businesses and studio holders';
                }
                if (isset($g['needs'])) {
                    $open[] = 'members trained on the '.implode(' or ', $g['needs']);
                }
                if (isset($g['teams'])) {
                    $open[] = 'members of the '.implode(' or ', $g['teams']);
                }
                if (! empty($g['team_tools'])) {
                    $open[] = 'members of a team with tools';
                }
                $when = [];
                if (isset($g['days'])) {
                    $when[] = 'on '.implode(', ', $g['days']);
                }
                if (isset($g['hours'])) {
                    $when[] = sprintf('arriving %02d:00 to %02d:00', $g['hours'][0], $g['hours'][1]);
                }
                if (isset($g['months'])) {
                    $when[] = 'in '.implode(', ', array_map(fn ($m) => date('M', mktime(0, 0, 0, $m, 1)), $g['months']));
                }
                $parts[] = 'Weight '.$g['weight'].(isset($g['day_weight']) ? ' ('.implode(', ', array_map(fn ($d, $x) => "×$x on $d",
                    array_keys($g['day_weight']), $g['day_weight'])).')' : '').', against the other goals open to the member when they arrive. '
                    .'Open to '.($open ? implode(', ', $open) : 'everyone').($when ? ', '.implode(', ', $when) : '').'.';
            }
            $length = is_string($g['length']) ? $sim[$g['length']] : $g['length'];
            $parts[] = isset($length['p50']) ? 'Typically '.$length['p50'].' hours ('.$length['p10'].' to '.$length['p90'].').'
                : 'Lasts '.self::span($length[0], $length[1]).'.';
            [$lo, $hi] = $g['sessions'] ?? [0, 0];
            if ($hi > 0) {
                $parts[] = ($lo === $hi ? $lo : "$lo to $hi").' tool session'.($hi > 1 ? 's' : '').' on '
                    .(($g['tools'] ?? null) === 'any' ? 'any tool they are trained on' : (! empty($g['team_tools']) ? 'their team\'s tools' : 'those tools'))
                    .' that have a device.';
            }
            if (isset($g['in_out'])) {
                $parts[] = $g['in_out'][0].' to '.$g['in_out'][1].' trips out and back in with a load.';
            }
            if (isset($g['door'])) {
                $parts[] = 'Comes in by the '.$g['door'].'.';
            }
            $items[] = self::item(ucfirst($g['label']), implode(' ', $parts),
                $hi > 0 || isset($g['in_out']) ? 'Only the swipes (authentications); the goal is not recorded.' : 'Only the door swipes; the goal is not recorded.', true);
        }

        return $items;
    }

    // One item per planned gathering.
    private static function events(array $s): array
    {
        $items = [];
        foreach ($s['simulation']['events'] ?? [] as $ev) {
            $nth = isset($ev['nth']) ? ['', 'first', 'second', 'third', 'fourth'][$ev['nth']].' ' : '';
            $when = ($nth ? 'The '.$nth.$ev['weekday'].' of '.(isset($ev['months']) ? implode(' and ', array_map(fn ($m) => date('F', mktime(0, 0, 0, $m, 1)), $ev['months'])) : 'every month')
                : 'Every '.$ev['weekday']).', '.$ev['from'].' to '.$ev['until'].'. ';
            if (isset($ev['guests'])) {
                $who = 'Every director, and '.$ev['guests'][0].' to '.$ev['guests'][1].' team leads and trainers.';
            } elseif (isset($ev['attendees'])) {
                $who = 'Led by a trainer, on one of their tools (they start it once if it has a device), with '.$ev['attendees'][0].' to '.$ev['attendees'][1].' members.';
            } else {
                $invited = array_merge(isset($ev['needs']) ? ['members trained on the '.implode(' or ', $ev['needs'])] : [],
                    isset($ev['teams']) ? ['members of the '.implode(' or ', $ev['teams'])] : []);
                $who = self::pct($ev['chance']).' of '.($invited ? implode(', and ', $invited) : 'active members').' come, each time.';
                if (isset($ev['hosts'])) {
                    $h = $ev['hosts'];
                    $who = 'Hosted by '.(isset($h['leads_of']) ? 'the '.$h['leads_of'].' leads ('.self::pct($h['lead_chance'] ?? 1).' each time) and ' : '')
                        .'at least '.$h['trainers'].' trainers of those tools (no trainer free, no '.$ev['label'].'). '.$who;
                }
                if (isset($ev['max'])) {
                    $who .= ' At most '.$ev['max'].' people in all, hosts included.';
                }
            }
            $items[] = self::item(ucfirst($ev['label']), $when.$who.' A member coming in that day anyway comes for this instead.',
                'Only their door swipes.', true);
        }

        if ($k = $s['simulation']['kiln'] ?? null) {
            $items[] = self::item('A kiln firing',
                'Every '.($k['every_weeks'] == 2 ? 'other ' : $k['every_weeks'].' weeks on ').$k['weekday'].': a member trained on the '.$k['tool']
                .' (any of them, the keener likelier) comes in '.$k['load_arrive'][0].' to '.$k['load_arrive'][1].', loads it and starts a firing of about '
                .$k['hours'].' hours at about '.$k['start'].', for the cheaper overnight and weekend electricity. '.$k['unload_after_days']
                .' days later another member trained on it comes in '.$k['unload_arrive'][0].' to '.$k['unload_arrive'][1].' to unload it (the loader, if no one else is free).',
                'Only their door swipes (the kiln has no gatekeeper device). The firing is not recorded.', true);
        }

        return $items;
    }

    // "9 to 30 minutes", "30 minutes to 1 hour", "2.5 to 4 hours"
    private static function span(float $lo, float $hi): string
    {
        $n = fn ($h) => rtrim(rtrim(number_format($h, 2), '0'), '.');
        if ($hi < 1) {
            return round($lo * 60).' to '.round($hi * 60).' minutes';
        }
        $hours = $n($hi).($hi == 1 ? ' hour' : ' hours');

        return $lo < 1 ? round($lo * 60).' minutes to '.$hours : $n($lo).' to '.$hours;
    }

    private static function item(string $what, string $chance, string $record, bool $memory = false): array
    {
        return compact('what', 'chance', 'record', 'memory');
    }

    // 0.0645 -> "6.5%", 0.000645 -> "0.065%": two significant figures.
    public static function pct(float $share): string
    {
        $p = $share * 100;
        if ($p <= 0) {
            return '0%';
        }
        $decimals = max(0, 1 - (int) floor(log10($p)));

        $text = number_format($p, $decimals);
        if ($decimals > 0) {
            $text = rtrim(rtrim($text, '0'), '.');     // 6.50 -> 6.5, never 30 -> 3
        }

        return $text.'%';
    }

    // "85% (2018) falling to 12% (from 2024)" from a table by year.
    private static function byYear(array $table): string
    {
        ksort($table);

        return self::pct(reset($table)).' ('.array_key_first($table).') falling to '.self::pct(end($table)).' (from '.array_key_last($table).')';
    }

    private static function shortDoor(string $name): string
    {
        return trim(preg_replace('/^Members Entrance( \d -)?/', '', $name)) ?: 'main entrance';
    }
}
