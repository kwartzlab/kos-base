<?php

namespace App\DevSeed;

use Carbon\CarbonImmutable;

/**
 * Where the simulation's actions go. DbWriter writes them to the database through the app's own
 * models (so the audit log fills in as it would for real); NullWriter keeps nothing, for fast
 * calibration runs. Both hand out the same ids, so a run gives the same story either way.
 */
interface Writer
{
    // The simulated time (lab time) for the next writes, and who is doing them (null: kOS itself).
    public function at(CarbonImmutable $local): void;

    public function actor(?int $userId): void;

    public function nextUserId(): int;

    /** Creates (or, for a returning applicant, updates) the applicant, their status and their application. */
    public function createApplicant(int $userId, bool $returning, array $user, array $submission): void;

    // A status entry, dated $date (like the app: a date with no time). Returns its id.
    public function addStatus(int $userId, string $status, string $date, int $updatedBy, ?string $note = null): int;

    public function deleteStatus(int $statusId): void;

    // Brings the user's status field in line with their status history on $today, as the app's
    // nightly job does. Returns the new status if it changed.
    public function syncUser(int $userId, string $today): ?string;

    public function createKey(int $userId, string $rawCode): int;

    public function deleteKey(int $keyId): void;

    public function authorize(int $userId, int $gatekeeperId): void;

    public function revoke(int $userId, int $gatekeeperId): void;

    public function addTeamAssignment(int $userId, int $teamId, int $gatekeeperId, string $role, int $approvedBy): void;

    public function addRole(int $userId, int $roleId): void;

    public function changePassword(int $userId, bool $alternate): void;

    // A gatekeeper record, as a device would send it.
    public function swipe(array $row): void;

    public function endHour(): void;

    public function beginDay(): void;

    public function endDay(CarbonImmutable $lastHourUtc): void;
}
