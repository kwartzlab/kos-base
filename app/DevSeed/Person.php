<?php

namespace App\DevSeed;

/**
 * One person in the simulation: an applicant, a member or a former member. Holds what the
 * simulation needs to decide what they do next; the database holds the full record.
 */
final class Person
{
    public string $status = 'applicant';

    public bool $founder = false;

    // traits, fixed for the person
    public bool $business = false;        // runs a studio or small business from the lab

    public float $businessHours = 0;      // their hours in the lab a week

    public bool $tuesdayRegular = false;  // comes to Tuesday open nights to host and interview

    public float $keenness = 0;          // visit days a year before fading and boosts

    public float $halfLifeYears = 3;

    public float $km = 8;

    public int $arrivalBias = 0;          // hours earlier or later than the usual arrival time

    public int $wantsTools = 0;           // how many tools they will get trained on, at most

    // membership
    public ?string $interviewOn = null;   // dates are 'Y-m-d', lab time

    public ?string $decisionOn = null;

    public ?string $joinOn = null;

    public ?string $abandonOn = null;

    public ?string $admittedOn = null;

    public ?string $leftOn = null;

    public ?string $lastVisitOn = null;

    public ?string $hiatusUntil = null;

    public bool $hiatusReturns = true;

    public ?int $hiatusEndStatusId = null;

    public ?string $suspendedUntil = null;

    public ?int $keyId = null;

    public ?string $keyRfid = null;

    public ?string $fobOn = null;         // the day they got their first key fob (members who join in the simulation)

    public int $keysMade = 0;

    /** @var array<int, string> gatekeeper id => date authorized */
    public array $trained = [];

    /** @var array<int, true> gatekeeper ids they asked to be trained (or to become a trainer) on, at a planned session to come */
    public array $pending = [];

    /** @var array<int, true> gatekeeper ids this person trains on */
    public array $trains = [];

    public bool $onTeam = false;

    /** @var array<int, string> team id => their role on it */
    public array $teams = [];

    public bool $passwordAlt = false;

    /** @var array<string, string> date => status, for the statistics of a run */
    public array $history = [];

    public ?string $firstTrainedOn = null;

    public function __construct(
        public int $id,
        public string $name,
        public string $email,
    ) {}

    public function isMember(): bool
    {
        return in_array($this->status, ['active', 'hiatus', 'suspended']);
    }
}
