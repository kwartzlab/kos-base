<?php

namespace App\DevSeed;

use Carbon\CarbonImmutable;

/** Keeps nothing: for calibration runs, which only need the simulation's own numbers. */
final class NullWriter implements Writer
{
    private int $statusId = 100000;

    public function __construct(private int $nextUser) {}

    public function at(CarbonImmutable $local): void {}

    public function actor(?int $userId): void {}

    public function nextUserId(): int
    {
        return $this->nextUser;
    }

    public function createApplicant(int $userId, bool $returning, array $user, array $submission): void
    {
        $this->nextUser = max($this->nextUser, $userId + 1);
    }

    public function addStatus(int $userId, string $status, string $date, int $updatedBy, ?string $note = null): int
    {
        return ++$this->statusId;
    }

    public function deleteStatus(int $statusId): void {}

    public function syncUser(int $userId, string $today): ?string
    {
        return null;
    }

    public function createKey(int $userId, string $rawCode): int
    {
        return 0;
    }

    public function deleteKey(int $keyId): void {}

    public function authorize(int $userId, int $gatekeeperId): void {}

    public function revoke(int $userId, int $gatekeeperId): void {}

    public function addTeamAssignment(int $userId, int $teamId, int $gatekeeperId, string $role, int $approvedBy): void {}

    public function addRole(int $userId, int $roleId): void {}

    public function changePassword(int $userId, bool $alternate): void {}

    public function swipe(array $row): void {}

    public function endHour(): void {}

    public function beginDay(): void {}

    public function endDay(CarbonImmutable $lastHourUtc): void {}
}
