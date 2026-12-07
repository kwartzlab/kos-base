<?php

/*
 * Development seed generator: default settings.
 *
 * The generator builds fake history for a development database, day by day, from start_date
 * (or from the newest record it generated before) up to today. These values are the defaults
 * the dev-only "generate data" page loads the first time; its sliders change them for a run
 * without editing this file. To keep different defaults, edit this file (or a local copy).
 *
 * The starting values were measured on 2026-11-20 from an anonymized copy of kwartzlab's
 * database (aggregates only: rates, shares and percentiles). "Last 3 years" means
 * 2023-11-17 to 2026-11-16. Shares are fractions (0.57 = 57%). Percentiles (p10 ... p90)
 * describe a spread: the generator draws values that follow them.
 *
 * Values marked SLIDER are the ones the page is expected to offer as sliders.
 */

return [

    // When the generated history begins: the day the base seed's founders set the lab up
    // (founded_on in organization.php), so the two always agree.
    'start_date' => (require __DIR__.'/organization.php')['founded_on'],

    // The first run from start_date uses this seed, so every developer starts with the same
    // history. Later "fill the gap" runs are random, so developers' data diverges after that.
    'random_seed' => 20180101,

    'lab' => [
        'timezone' => 'America/Toronto',
        // Fake members live where the address extract has streets: 'core' (75 communities
        // within about 50 km) for nearly all, 'outer' (to 150 km) for the rest.
        'outer_area_share' => 0.06,
    ],

    // ---- Joining -------------------------------------------------------------------------
    'applications' => [
        // SLIDER (growth). Applications (interviews) per week, last 3 years: 3.22.
        // By year: 2018 47, 2019 111, 2020 52, 2021 26, 2022 63, 2023 85, 2024 148, 2025 198.
        'per_week' => 3.2,
        // The simulation follows the real growth: interviews in each year (2020 and 2021 are
        // the COVID years). Years not listed use per_week.
        'per_year' => [2018 => 47, 2019 => 111, 2020 => 52, 2021 => 26, 2022 => 63, 2023 => 85,
            2024 => 148, 2025 => 198],

        // Applications per calendar month relative to the average month (2018 onwards,
        // without 2020's COVID closure). October is the busiest month, December the quietest.
        'seasonality' => [1 => 0.56, 2 => 0.81, 3 => 1.27, 4 => 1.10, 5 => 0.87, 6 => 0.87,
            7 => 0.77, 8 => 0.75, 9 => 1.14, 10 => 2.18, 11 => 1.14, 12 => 0.55],

        // Interviews (the application form is filled in at the interview): Tuesday open
        // nights, a few on Saturdays. Share by weekday and by hour (lab time).
        'weekday' => ['Tue' => 0.91, 'Sat' => 0.064, 'Wed' => 0.017, 'Thu' => 0.01],
        'hour' => [14 => 0.045, 18 => 0.10, 19 => 0.42, 20 => 0.32, 21 => 0.07, 22 => 0.01],

        // SLIDER. What happens to an application, last 3 years.
        'outcomes' => ['admitted' => 0.833, 'abandoned' => 0.157, 'denied' => 0.011],

        // Days from application to the decision, by outcome (last 3 years).
        'days_to_admitted' => ['p10' => 7, 'p25' => 7, 'p50' => 13, 'p75' => 14, 'p90' => 27],
        'days_to_abandoned' => ['p10' => 34, 'p25' => 45, 'p50' => 76, 'p75' => 101, 'p90' => 119],
        'days_to_denied' => ['p10' => 6, 'p25' => 7, 'p50' => 12, 'p75' => 16, 'p90' => 136],

        // Members who apply again after leaving or abandoning an application (3% of all).
        'returning_share' => 0.03,
    ],

    // ---- Staying and leaving ---------------------------------------------------------------
    'retention' => [
        // SLIDER (attrition). Share of admitted members who are still members (active, on
        // hiatus or suspended) this many months after admission. Board-statistics method:
        // people interviewed from October 2018 and admitted. The generator tunes its monthly
        // chance of leaving to land on these.
        'after_months' => [6 => 0.863, 12 => 0.690, 24 => 0.459, 36 => 0.328],
        // For comparison, 60 months: about 0.19 (all admissions since 2018).
    ],

    // Chance per day that an active member leaves or starts a hiatus, and how it changes with
    // the days since their last visit (or since admission, if they never came). Measured
    // 2026-11-21 from the anonymized production copy, last 3 years (hazard_by_last_visit.py in
    // kos-docs/devseed-stats). Raw multipliers per bucket, from 0 / 8 / 15 / 31 / 61 / 91 /
    // 181 / 366 days: leaving 0.48 0.64 0.44 0.44 0.27 1.61 3.67 2.57, hiatus 0.47 0.43
    // 1.31 1.71 0.81 2.51 1.70 0.46. Small counts, so neighbouring buckets are smoothed below.
    'staying' => [
        'leave_per_day' => 0.000582,       // 0.212 a year
        'hiatus_per_day' => 0.000476,      // 0.174 a year
        // days since last visit => multiplier (the bucket starts at that many days)
        'leave_by_days_since_visit' => [0 => 0.5, 91 => 1.6, 181 => 3.7, 366 => 2.6],
        'hiatus_by_days_since_visit' => [0 => 0.45, 15 => 1.5, 91 => 2.1, 366 => 0.5],
    ],

    'leaving' => [
        // Members who leave without trying a hiatus first.
        'without_hiatus_share' => 0.586,
        // The status they leave with. (One member in memoriam in the real data is left out.)
        'status' => ['inactive' => 0.831, 'inactive-abandoned' => 0.086, 'terminated' => 0.083],
        // Years from admission to leaving, for members who left.
        'tenure_years' => ['p10' => 0.26, 'p25' => 0.5, 'p50' => 1.0, 'p75' => 1.92, 'p90' => 3.01],
    ],

    'hiatus' => [
        // SLIDER. Hiatus starts per member-year (last 3 years: 0.169, about 1 in 6 a year).
        'per_member_year' => 0.169,
        'length_days' => ['p10' => 60, 'p25' => 92, 'p50' => 180, 'p75' => 292, 'p90' => 365],
        // What follows a hiatus: 80% come back, 18% leave.
        'returns_share' => 0.80,
    ],

    'suspension' => [
        // Suspensions per member-year (board-only status; shown as active elsewhere).
        'per_member_year' => 0.054,
        'length_days' => ['p10' => 12, 'p25' => 27, 'p50' => 35, 'p75' => 90, 'p90' => 172],
    ],

    // ---- Key fobs --------------------------------------------------------------------------
    'keys' => [
        // The first fob is made on the day of admission (median 0 days, 90% within a day).
        'days_to_first_key' => ['p10' => 0, 'p50' => 0, 'p90' => 1],
        // Admitted members who never get a fob.
        'without_key_share' => 0.087,
        // Members who need a second fob at some point (lost or broken): about 9%.
        'replacement_share' => 0.09,
    ],

    // ---- Training --------------------------------------------------------------------------
    'training' => [
        // SLIDER. Admitted members who get trained on at least one tool (last 3 years: 72%).
        'trained_share' => 0.716,
        // Days from admission to the first training.
        'days_to_first' => ['p10' => 1, 'p25' => 5, 'p50' => 9, 'p75' => 28, 'p90' => 106],
        // Number of tools an active member is trained on (share of active members; 12 = 12 or more).
        'tools_per_member' => [0 => 0.16, 1 => 0.15, 2 => 0.12, 3 => 0.14, 4 => 0.11, 5 => 0.10,
            6 => 0.08, 7 => 0.04, 8 => 0.04, 9 => 0.01, 10 => 0.02, 11 => 0.01, 12 => 0.02],
        // Every tool is equally popular (the real per-tool data is thin): who gets trained on
        // what follows from which trainers happen to be in the building.
        // Authorizations removed (revoked) per month, last 3 years.
        'revocations_per_month' => 4.67,
    ],

    // ---- Teams -----------------------------------------------------------------------------
    'teams' => [
        // Active members with any team role (37%).
        'member_share' => 0.366,
        // Team roles by how common they are (real counts: sme 128, trainer 117, maintainer 33,
        // lead 22, communications 13, consumables 5, documentation 3).
        'role_weights' => ['sme' => 0.40, 'trainer' => 0.36, 'maintainer' => 0.10, 'lead' => 0.07,
            'communications' => 0.04, 'consumables' => 0.02, 'documentation' => 0.01],
        // Trainers per tool (median 3) and team leads who also train (78%).
        'trainers_per_tool' => ['p10' => 2, 'p50' => 3, 'p90' => 7],
        'leads_also_trainers_share' => 0.78,
    ],

    // ---- Visits ----------------------------------------------------------------------------
    'visits' => [
        // SLIDER (activity). Active members who visit at least once in a month (57%), and
        // who visit 4 or more days in a month (29%).
        'monthly_visiting_share' => 0.573,
        'weekly_visiting_share' => 0.289,
        // Visit days in a month, for members who visit that month.
        'days_per_visiting_month' => ['p10' => 1, 'p25' => 2, 'p50' => 4, 'p75' => 7, 'p90' => 12],
        // Visit days in a year per active member, including members who never come (11% of
        // active members did not visit at all in the last year).
        'days_per_year' => ['p10' => 0, 'p25' => 4, 'p50' => 15, 'p75' => 33, 'p90' => 69, 'p95' => 119],
        'seasonality' => [1 => 0.86, 2 => 0.88, 3 => 1.09, 4 => 1.11, 5 => 1.07, 6 => 1.01,
            7 => 1.04, 8 => 0.94, 9 => 1.01, 10 => 1.09, 11 => 1.06, 12 => 0.84],
        // Tuesday (open night) is the busiest day.
        'weekday' => ['Mon' => 0.124, 'Tue' => 0.195, 'Wed' => 0.155, 'Thu' => 0.146, 'Fri' => 0.137,
            'Sat' => 0.130, 'Sun' => 0.113],
        // Hour of arrival (first door swipe of the day), lab time. Evenings peak at 18:00.
        'arrival_hour' => [0 => 0.009, 1 => 0.004, 2 => 0.003, 3 => 0.002, 4 => 0.004, 5 => 0.004,
            6 => 0.006, 7 => 0.014, 8 => 0.037, 9 => 0.060, 10 => 0.075, 11 => 0.066, 12 => 0.073,
            13 => 0.077, 14 => 0.068, 15 => 0.063, 16 => 0.062, 17 => 0.069, 18 => 0.127, 19 => 0.097,
            20 => 0.047, 21 => 0.020, 22 => 0.009, 23 => 0.004],
        // Door swipes in one visit day (going out and back in): 1 for 70% of visits.
        'swipes_per_day' => [1 => 0.702, 2 => 0.175, 3 => 0.063, 4 => 0.026, 5 => 0.012, 6 => 0.022],
        // Which door members use.
        'door_split' => ['Members Entrance' => 0.949, 'Members Entrance 2 - Dumpster Door' => 0.042,
            'Members Entrance 3 - Blacksmithing Door' => 0.008],
        // Swipes by members that are denied (0.4%).
        'deny_share' => 0.004,
    ],

    // ---- Tool use --------------------------------------------------------------------------
    'tools' => [
        // Only tools with gatekeeper hardware record sessions. Sessions per month, last 3 years.
        // The devices do not record how long a session lasts: the Table Saw writes lock_out
        // 2 seconds after lock_in, the Laser Cutter writes the same time for both.
        'sessions_per_month' => ['Wood Shop - Table Saw' => 157.2, 'Laser Cutter' => 88.3, 'Clicker Press' => 0.2],
        'lock_out_after_seconds' => ['Wood Shop - Table Saw' => 2, 'Laser Cutter' => 0, 'Clicker Press' => 2],
        // Minutes from arriving to starting a tool session.
        'minutes_after_arrival' => ['p10' => 10, 'p25' => 34, 'p50' => 102, 'p75' => 226, 'p90' => 377],
        // Sessions by a member with no door swipe that day (came in behind someone): 2.8%.
        'without_door_swipe_share' => 0.028,
        // Tool swipes by members that are denied (4.8%).
        'deny_share' => 0.048,
        // Sessions per tool user over 3 years: most use a tool a few times, a few constantly.
        'sessions_per_user_3y' => ['p10' => 1, 'p25' => 4, 'p50' => 15, 'p75' => 46, 'p90' => 116],
    ],

    // ---- Profile changes (audit log) -------------------------------------------------------
    'profile' => [
        // Password changes per member-year, and other saves of their own profile.
        'password_changes_per_member_year' => 0.331,
        'own_profile_saves_per_member_year' => 0.045,

        // Pronouns, by pronoun (never read as gender), as typed on the membership application.
        // Measured 2026-11-21 on the live database (board statistics question 29d) from the 525
        // interviews since the field went live. Applications before that date get no pronouns.
        // A blank often means "no preference": the form says "leave blank if no preference".
        'pronouns_asked_from' => '2022-09-08',
        // SLIDER (pronouns). Share of applicants who give pronouns, by year of application; it
        // has risen every year. Years after the last one use the last value.
        'pronouns_stated_share_by_year' => [2022 => 0.250, 2023 => 0.329, 2024 => 0.415, 2025 => 0.419, 2026 => 0.526],
        // The split among those who give pronouns, over the whole period (224 people; single
        // years are too small). Weights: the generator normalizes them.
        'pronouns' => ['he/him' => 0.429, 'she/her' => 0.344, 'they/them' => 0.085, 'she/they' => 0.085,
            'he/they' => 0.027, 'other' => 0.031],
        // What "other" stands for (any/all, he and she together, it/its).
        'pronouns_other_values' => ['any', 'any/all', 'he/she', 'they/them/it/its'],
    ],

    // ---- Simulation -----------------------------------------------------------------------
    // How the hour-by-hour simulation behaves. Unlike the measured values above, these are
    // starting guesses: nothing in the data measures them directly. `php artisan
    // devseed:calibrate` runs the simulation and compares what comes out with the measured
    // targets above; with --write it tunes the values marked CALIBRATED and saves them in
    // devseed-calibrated.php, which overrides this section.
    'simulation' => [
        // Studio holders and small craft businesses run from the lab: weekdays, roughly 9 to 5,
        // 15 to 20 hours a week (each picks a number in this range). They are often major
        // volunteers: this many times likelier to become trainers, join teams and host Tuesdays.
        'business_share' => 0.05,
        'business_hours_per_week' => [15, 20],
        'business_volunteer_boost' => 4,
        // How long a small business's weekday visit lasts, in hours (there are no exit records, so
        // this is a guess). Other visits last as long as their goal needs (goals, below).
        'business_visit_hours' => ['p10' => 6, 'p50' => 7.5, 'p90' => 9],
        // CALIBRATED. Scales everyone's visiting (each member's yearly visit days follow
        // visits.days_per_year; this lands the monthly visiting share on its target).
        'keenness_scale' => 1.0,
        // CALIBRATED. Visits come in bursts: each month a member's keenness is multiplied by a
        // random factor (lognormal, average 1) with this spread. 0 = steady visiting all year.
        'mood_spread' => 1.0,
        // Keenness fades over a membership: halves after this many years (median; varies by person).
        'keenness_half_life_years' => 3,
        // New members come in more: this multiple of their usual rate for their first days.
        'new_member_boost' => 2.0,
        'new_member_days' => 60,
        // Members farther than this from the lab come in less, in proportion (30 km = half).
        'keen_within_km' => 15,
        // Members within this distance sometimes cycle in, through the Blacksmithing door
        // (the bike entrance): chance per visit, April to October and the rest of the year.
        'bike_within_km' => 5,
        'bike_chance' => ['summer' => 0.30, 'winter' => 0.05],
        // CALIBRATED. Chance per hour that a trainer in the building trains someone present who
        // is not trained on one of their tools (and wants to learn more tools).
        'training_chance_per_hour' => 0.03,
        // CALIBRATED. Chance per hour that a trained member working alongside a trainer of that
        // tool becomes a trainer too (only after training_days_before_trainer days trained).
        'new_trainer_chance_per_hour' => 0.0005,
        'training_days_before_trainer' => 180,
        'max_trainers_per_tool' => 7,
        // Tools only a few members are trained on at a time: no one else is trained on them
        // while this many active members are (or have asked to be). The kiln is fired by a small
        // group who coordinate the firings, 6 to 10 people at a time.
        'max_trained' => ['Pottery (Kiln)' => 10],
        // Planned training. When a trainer and a member meet in the building and a training (or a
        // new trainer, above) would start, this share of the time it is planned instead: the
        // member asks on Slack, and on a day days_ahead later a trainer of the tool (any of them,
        // at random) meets them at the lab: they arrive within 30 minutes of each other, the
        // trainer starts the tool, trains (or mentors) for 'minutes' (at least 30), and authorizes
        // the member, who tests their fob on it. Weekday sessions start in weekday_start, weekend
        // ones in weekend_start (lab time). The request and the session are not recorded.
        'planned_training' => [
            'share' => 0.5,
            'days_ahead' => [2, 10],
            'weekday_start' => ['18:00', '19:30'],
            'weekend_start' => ['10:00', '15:00'],
            'minutes' => [30, 60],
        ],
        // Group trainings, once the lab has this many active members: a trainer of the tool (any
        // of them, at random) trains a group every week; each trainee is authorized on every
        // tool listed, and tests their fob on each. Seats go to members who want to learn more
        // tools, newer members (first 180 days) new_member_weight times likelier.
        'group_training' => [
            '3D printers' => ['tools' => ['3D printers Bambu P1S'], 'weekday' => 'Thu', 'at' => '19:00',
                'size' => [4, 4], 'from_active_members' => 250, 'minutes' => 60],
            'laser cutters' => ['tools' => ['Argus Laser Cutter', 'Laser Cutter'], 'weekday' => 'Sat', 'at' => '11:00',
                'size' => [1, 3], 'from_active_members' => 200, 'minutes' => 60],
        ],
        'group_training_new_member_weight' => 3,
        // CALIBRATED. Chance per visit that a member with no team role joins a team.
        'team_join_per_visit' => 0.004,
        // CALIBRATED. Scale the measured leaving and hiatus chances ('staying' above).
        'leave_scale' => 1.0,
        // CALIBRATED. Members who have stayed 2 years leave less: their leaving chance is
        // multiplied by this (new members leave faster than the membership as a whole).
        'leave_after_2_years' => 0.5,
        // After 5 years members almost never leave: the lab becomes like family.
        'leave_after_5_years' => 0.05,
        'hiatus_scale' => 1.0,
        // Tuesday open nights. The interviewers are three members in the building at the time
        // who have been members at least interviewer_after_days. In the first years most
        // founders come every Tuesday and do the interviewing; then members who make Tuesdays
        // their thing (the regulars) take over, and founders only host (one is always there).
        // Tables by year hold from that year on.
        'tuesday' => [
            'founder_chance_by_year' => [2018 => 0.85, 2019 => 0.7, 2020 => 0.45, 2021 => 0.3, 2022 => 0.2, 2024 => 0.12],
            'founder_interview_weight_by_year' => [2018 => 10, 2019 => 5, 2020 => 2, 2021 => 0.7, 2022 => 0.2, 2023 => 0.05, 2024 => 0],
            'regular_share' => 0.08,           // of members (times business_volunteer_boost for businesses)
            'regular_chance' => 0.6,           // chance a regular comes on a given Tuesday
            'regular_after_days' => 120,
            'regular_weight' => 4,             // a regular is this much likelier to interview
            'interviewer_after_days' => 90,
            // Other members' ordinary Tuesday visits, scaled so that with the open night's founders
            // and regulars on top, Tuesday's share of visit days matches visits.weekday (19.5%).
            // devseed:calibrate shows the share.
            'ordinary_visit_scale' => 0.45,
        ],
        // New member orientation, on the Tuesday evening they join (see applications.days_to_admitted):
        // they come in through the open Front Door, get their key fob, and stay for the evening;
        // they are interviewer_weight times likelier than other members to sit in on an interview.
        // A share pay and become members but do not come; each Tuesday in their first
        // late_within_days they may come for a later orientation. Members still without a fob
        // after that do not come in, and are leave_boost_without_fob times likelier to leave.
        // Members without a fob are never trained. GUESSES, chosen so that about 8.7% of members
        // never get a fob (keys.without_key_share) and most get theirs the day they join
        // (keys.days_to_first_key); devseed:calibrate shows both.
        'orientation' => [
            'no_show_share' => 0.115,
            'late_chance_per_tuesday' => 0.03,
            'late_within_days' => 90,
            'leave_boost_without_fob' => 5,
            'interviewer_weight' => 3,
        ],
        // On Tuesday evenings the Front Door is open (it has no gatekeeper): this share of members
        // arriving then walk in without swiping. GUESS: the user's estimate is 10 to 20%.
        'front_door' => ['weekday' => 'Tue', 'from' => '19:00', 'until' => '21:00', 'share' => 0.15],
        // Members who forget their key fob at home, across the whole lab: someone lets them in,
        // and they cannot start a tool with a gatekeeper device that visit. GUESS: 2 to 3 a week.
        'forgot_fob_per_week' => 2.5,
        // Interviews: every Tuesday from 19:30 to 21:00; the board decides 5 days later.
        'interview_weekday' => 'Tue',
        'interview_from' => '19:30',
        'interview_until' => '21:00',
        'decision_after_days' => 5,
        // A new member's first key fob, and the fob code: the user id as 10 digits.
        'key_replacements_per_member_year' => 0.04,

        // Why a member comes in: each visit has one goal, which sets how long it lasts and which
        // tools they swipe. Goals are not recorded (kOS only sees the swipes); the log shows them.
        // How many visits there are stays as above; the goal is picked when the member arrives,
        // among the goals open to them then, in proportion to 'weight'. GUESSES, to adjust as
        // real data comes in.
        //   label      what the log says they came to do
        //   weight     how likely, against the other goals open to them
        //   needs      gatekeeper names: open only to members trained on at least one
        //   teams      team names: open only to members on one of these teams
        //   team_tools true: open to members on any team with tools; the tools are their team's
        //   business   true: only small businesses and studio holders
        //   days       weekdays it is open (default every day); day_weight multiplies the weight
        //   hours      [from, until): the arrival hours it is open (default all day)
        //   months     months it is open (default all year)
        //   length     hours the visit lasts: [shortest, longest], or percentiles, or the name of
        //              a simulation setting holding percentiles
        //   sessions   [fewest, most] tool sessions, on the 'needs' tools they are trained on that
        //              have a device ('tools' => 'any': any tool they are trained on)
        //   in_out     [fewest, most] extra trips out and back in (door swipes)
        //   door       the door they come in by
        //   front_door true: they come in through the Front Door (no swipe)
        //   follow_up  a second short visit: ['goal', 'after_days', 'chance']
        //   arranged   true: never picked on arrival; the simulator gives it (a follow-up, the
        //              open night, the night they join, a kiln firing)
        'goals' => [
            // anyone
            'bench_project' => ['label' => 'work on a project at a bench', 'weight' => 2, 'length' => [1.5, 3.5]],
            'electronics' => ['label' => 'work at the electronics bench', 'weight' => 1.5, 'hours' => [16, 24], 'length' => [2, 3]],
            'hang_out' => ['label' => 'hang out with friends', 'weight' => 2, 'hours' => [17, 24],
                'days' => ['Tue', 'Fri', 'Sat'], 'day_weight' => ['Tue' => 3], 'length' => [1, 3], 'sessions' => [0, 0]],
            'errand' => ['label' => 'pick up or drop off materials', 'weight' => 1, 'length' => [0.15, 0.5], 'in_out' => [1, 3]],
            // wood shop and CNC
            'woodshop' => ['label' => 'work on a project in the wood shop', 'weight' => 4, 'length' => [2, 4], 'sessions' => [1, 3],
                'needs' => ['Wood Shop - Table Saw', 'Wood Shop - Jointer', 'Wood Shop - Jointer (NEW)', 'Wood Shop - Belt/Disc Sander']],
            'wood_lathe' => ['label' => 'turn a bowl on the wood lathe', 'weight' => 1.5, 'length' => [2, 3], 'needs' => ['Wood - Lathe']],
            'mill_lumber' => ['label' => 'mill rough lumber', 'weight' => 1, 'length' => [1, 2], 'sessions' => [2, 3],
                'needs' => ['Wood Shop - Jointer', 'Wood Shop - Jointer (NEW)', 'Wood Shop - Table Saw']],
            'cnc_router' => ['label' => 'run a CNC router job', 'weight' => 2, 'length' => [2, 5], 'sessions' => [1, 1],
                'needs' => ['CNC Router - Longmill', 'CNC Router - Omni 4x4']],
            // laser and 3D printing
            'laser_long' => ['label' => 'use the laser cutter for about 3 hours', 'weight' => 3, 'length' => [2.5, 3.5], 'sessions' => [1, 3],
                'needs' => ['Argus Laser Cutter', 'Laser Cutter']],
            'laser_quick' => ['label' => 'make a quick laser cut', 'weight' => 2, 'length' => [0.5, 1], 'sessions' => [1, 1],
                'needs' => ['Argus Laser Cutter', 'Laser Cutter']],
            'print_start' => ['label' => 'start a long 3D print', 'weight' => 3, 'length' => [0.25, 0.5], 'sessions' => [1, 1],
                'needs' => ['3D printers Bambu P1S'], 'follow_up' => ['goal' => 'print_collect', 'after_days' => 1, 'chance' => 0.6]],
            'print_collect' => ['label' => 'collect their 3D print', 'weight' => 0, 'length' => [0.1, 0.25], 'arranged' => true],
            // metal shop
            'weld' => ['label' => 'weld a project', 'weight' => 2, 'length' => [2, 3], 'sessions' => [1, 2],
                'needs' => ['Metal Shop (Welding) - MIG Welder', 'Metal Shop (Welding) - TIG Welder']],
            'machining' => ['label' => 'machine a part', 'weight' => 2, 'length' => [2, 4], 'sessions' => [1, 2],
                'needs' => ['Metal Shop (Machining) - Bridgeport Mill', 'Metal Shop (Machining) - Big Metal Lathe',
                    'Metal Shop (Machining) - Small Metal Lathe', 'Metal Shop (CNC) - CNC Mill (Novakon NM-145)']],
            'jewellery' => ['label' => 'do jewellery, lapidary or glass work', 'weight' => 2, 'length' => [2, 3],
                'needs' => ['Metal Shop (Jewelry) - Gold and Silver Smithing', 'Metal Shop (Jewelry) - Lapidary',
                    'Metal Shop (Jewelry) - Glass Work', 'Metal Shop (Jewelry) - Stained Glass']],
            'forge' => ['label' => 'forge in the blacksmithing shed', 'weight' => 2, 'length' => [3, 5], 'needs' => ['Blacksmithing'],
                'days' => ['Sat', 'Sun'], 'months' => [4, 5, 6, 7, 8, 9, 10], 'door' => 'Members Entrance 3 - Blacksmithing Door'],
            // pottery, textiles and crafts
            'pottery' => ['label' => 'throw or hand-build pottery', 'weight' => 3, 'length' => [2, 3], 'needs' => ['Pottery Area']],
            'kiln_load' => ['label' => 'load the kiln for a firing', 'weight' => 0, 'length' => [0.75, 1.5], 'arranged' => true],
            'kiln_unload' => ['label' => 'unload the kiln after a firing', 'weight' => 0, 'length' => [0.5, 1], 'arranged' => true],
            'sewing' => ['label' => 'sew, serge or coverstitch a garment', 'weight' => 3, 'length' => [2, 3],
                'needs' => ['Sewing machine Janome P6700', 'Janome Serger Pro 4dx', 'Coverstitch']],
            'crafts' => ['label' => 'do embroidery or leatherwork', 'weight' => 2, 'length' => [1, 3], 'sessions' => [1, 2],
                'needs' => ['Embroidery Janome mc550e', 'Kobe industrial walking foot machine', 'Clicker Press']],
            'pallet' => ['label' => 'move a pallet of material with the pallet lift', 'weight' => 0.3, 'length' => [0.3, 1], 'needs' => ['Pallet Lift']],
            // small businesses and studio holders
            'coworking' => ['label' => 'use the space as a weekday co-working area', 'weight' => 8, 'business' => true,
                'days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'], 'hours' => [7, 11], 'length' => 'business_visit_hours',
                'sessions' => [0, 1], 'tools' => 'any'],
            'production' => ['label' => 'do a production run for their business', 'weight' => 3, 'business' => true, 'length' => [4, 6],
                'sessions' => [3, 6], 'needs' => ['Argus Laser Cutter', 'Laser Cutter', 'CNC Router - Omni 4x4', 'CNC Router - Longmill', 'Clicker Press']],
            'studio' => ['label' => 'work in their studio or get things from storage', 'weight' => 2, 'business' => true, 'length' => [1, 4]],
            // teams and volunteering
            'maintain' => ['label' => 'maintain their team\'s tools', 'weight' => 1, 'team_tools' => true, 'length' => [1, 3], 'sessions' => [0, 1]],
            'restock' => ['label' => 'restock the shared consumables', 'weight' => 1.5, 'teams' => ['Facilities & Consumables'], 'length' => [0.5, 1], 'in_out' => [1, 2]],
            'kitchen' => ['label' => 'clean and restock the kitchen', 'weight' => 1.5, 'teams' => ['Kitchen'], 'length' => [0.5, 1],
                'day_weight' => ['Tue' => 3]],
            'safety' => ['label' => 'check the first aid kits and fire extinguishers', 'weight' => 0.3, 'teams' => ['Safety'], 'length' => [0.75, 1.25]],
            'it' => ['label' => 'fix the network or a gatekeeper', 'weight' => 1, 'teams' => ['IT Team'], 'length' => [1, 2]],
            'social_media' => ['label' => 'photograph projects for social media', 'weight' => 1, 'teams' => ['Communications'],
                'days' => ['Tue'], 'hours' => [17, 22], 'length' => [0.75, 1.25]],
            'storage' => ['label' => 'sort the shared storage', 'weight' => 0.8, 'teams' => ['Storage and Studios'], 'length' => [1, 2]],
            'event_prep' => ['label' => 'set up for an event', 'weight' => 0.8, 'teams' => ['Events & Engagement'], 'length' => [1, 2]],
            'tour' => ['label' => 'give a guest or funder a tour', 'weight' => 0.3, 'teams' => ['Grant Writing', 'Events & Engagement'],
                'hours' => [10, 20], 'length' => [0.75, 1.25]],
            'electronics_team' => ['label' => 'repair something on the electronics bench', 'weight' => 1, 'teams' => ['Electronics Team'], 'length' => [1.5, 3]],
            // given by the simulator
            'open_night' => ['label' => 'help with Tuesday open night', 'weight' => 0, 'length' => [2.5, 4], 'arranged' => true],
            'event' => ['label' => 'come to an event', 'weight' => 0, 'length' => [2, 3], 'arranged' => true],
            'orientation' => ['label' => 'receive new member orientation and get a fob', 'weight' => 0, 'length' => [1.5, 2.5],
                'arranged' => true, 'front_door' => true],
        ],

        // Planned gatherings. Who comes is added to the day's visits (a member already coming in
        // that day comes for this instead). Not recorded, except the swipes.
        //   weekday + nth   the nth such weekday of the month (no nth: every week)
        //   months          only in these months
        //   needs / teams   who is invited: members trained on these tools or on these teams
        //   chance          chance each invited member comes (times how keen they are at the
        //                   moment: a member who has stopped coming in does not come)
        //   guests          [fewest, most] team leads and trainers who come too (board meeting)
        //   attendees       [fewest, most] members who sign up (weekend workshop)
        //   hosts           who runs it: the leads of a team (each comes with lead_chance) and at
        //                   least 'trainers' trainers of the 'needs' tools; no trainer free, no event
        //   max             at most this many people in all, hosts included (the room's size)
        'events' => [
            'board_meeting' => ['label' => 'the board meeting', 'weekday' => 'Thu', 'nth' => 1, 'from' => '19:00', 'until' => '22:00',
                'guests' => [3, 7]],
            'pottery_night' => ['label' => 'pottery night in the pottery studio', 'weekday' => 'Mon', 'from' => '19:00', 'until' => '22:00',
                'needs' => ['Pottery Area', 'Pottery (Kiln)'], 'teams' => ['Pottery'], 'chance' => 0.15,
                'hosts' => ['leads_of' => 'Pottery', 'lead_chance' => 0.8, 'trainers' => 2], 'max' => 10],
            'textiles_night' => ['label' => 'textiles night in the textiles area', 'weekday' => 'Wed', 'from' => '19:00', 'until' => '22:00',
                'needs' => ['Sewing machine Janome P6700', 'Janome Serger Pro 4dx', 'Coverstitch', 'Embroidery Janome mc550e',
                    'Kobe industrial walking foot machine'], 'teams' => ['Textiles', 'Which Craft Team'], 'chance' => 0.08],
            'workshop' => ['label' => 'a weekend workshop', 'weekday' => 'Sat', 'nth' => 2, 'from' => '13:00', 'until' => '16:00',
                'attendees' => [4, 8]],
            'cleanup' => ['label' => 'the lab cleanup day', 'weekday' => 'Sat', 'nth' => 1, 'months' => [5, 11], 'from' => '10:00',
                'until' => '14:00', 'chance' => 0.08],
        ],

        // Kiln firings: every other Friday a member trained on the kiln loads it and starts the
        // firing at about 8 pm (the cheaper overnight and weekend electricity rates); it runs
        // about 36 hours. Two days later, once it has cooled, another member trained on it
        // unloads it (the loader, if no one else is free). The kiln has no gatekeeper device, so
        // only the door swipes are recorded. The first firing is on first_friday.
        'kiln' => ['tool' => 'Pottery (Kiln)', 'weekday' => 'Fri', 'every_weeks' => 2, 'first_friday' => '2018-01-05',
            'load_arrive' => ['19:00', '19:40'], 'start' => '20:00', 'hours' => 36,
            'unload_after_days' => 2, 'unload_arrive' => ['10:00', '17:00']],
    ],

    // For checking a generated run against the real data: members by status on 2026-11-16.
    'reference_status_counts' => ['inactive' => 323, 'active' => 279, 'applicant-abandoned' => 122,
        'inactive-abandoned' => 42, 'terminated' => 33, 'applicant' => 30, 'hiatus' => 24,
        'applicant-denied' => 13, 'suspended' => 5, 'inactive-in-memoriam' => 1],

    // ---- The Generate data page ------------------------------------------------------------
    // The page warns (and asks to confirm) before generating more than this many days in one run.
    'web_warn_days' => 14,

    // The sliders on the Generate data page, one per SLIDER value above. 'path' is the value the
    // slider starts at (for a by-year table: its last year). App\DevSeed\Sliders turns a moved
    // slider into the simulation's settings: four of these are targets the calibration aims at,
    // so the slider scales the matching CALIBRATED knob instead (an approximation; run
    // devseed:calibrate to measure what a setting really gives). 'percent' shows 0.57 as 57%.
    'sliders' => [
        'growth' => ['label' => 'Applications per week', 'path' => 'applications.per_week',
            'min' => 0, 'max' => 10, 'step' => 0.1,
            'help' => 'Interviews each week. Moving it replaces the real per-year counts for this run.'],
        'admitted' => ['label' => 'Applications admitted', 'path' => 'applications.outcomes.admitted',
            'min' => 0.5, 'max' => 1, 'step' => 0.01, 'percent' => true,
            'help' => 'The rest are abandoned or denied, in the measured proportion.'],
        'retention' => ['label' => 'Still members after 1 year', 'path' => 'retention.after_months.12',
            'min' => 0.3, 'max' => 0.95, 'step' => 0.01, 'percent' => true,
            'help' => 'Attrition. Scales the chance of leaving each day.'],
        'hiatus' => ['label' => 'Hiatus starts per member-year', 'path' => 'hiatus.per_member_year',
            'min' => 0, 'max' => 0.5, 'step' => 0.01,
            'help' => 'Scales the chance of starting a hiatus each day.'],
        'trained' => ['label' => 'Members who get trained', 'path' => 'training.trained_share',
            'min' => 0.3, 'max' => 0.95, 'step' => 0.01, 'percent' => true,
            'help' => 'Scales how often trainers in the building train someone.'],
        'visiting' => ['label' => 'Active members who visit in a month', 'path' => 'visits.monthly_visiting_share',
            'min' => 0.2, 'max' => 0.9, 'step' => 0.01, 'percent' => true,
            'help' => 'Activity. Scales how keen everyone is to come in.'],
        'pronouns' => ['label' => 'Applicants who give pronouns', 'path' => 'profile.pronouns_stated_share_by_year',
            'min' => 0, 'max' => 1, 'step' => 0.01, 'percent' => true,
            'help' => 'Scales every year\'s share (none before the field went live).'],
    ],
];
