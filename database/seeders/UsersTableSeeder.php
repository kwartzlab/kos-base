<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use Illuminate\Database\Seeder;

class UsersTableSeeder extends Seeder
{
    public function run(): void
    {
        $superuserUser = User::factory()->active()->create([
            'first_name' => 'Superuser',
            'last_name' => 'Superuser',
            'email' => 'superuser-dev@kwartzlab.ca',
        ]);

        $this->assignRole($superuserUser, Role::ROLE_SUPERUSER_NAME);

        $bodUser = User::factory()->active()->create([
            'first_name' => 'BoD',
            'last_name' => 'BoD',
            'email' => 'bod-dev@kwartzlab.ca',
        ]);

        $this->assignRole($bodUser, Role::ROLE_BOD_NAME);

        $keyFobAssignerUser = User::factory()->active()->create([
            'first_name' => 'Key Fob Assigner',
            'last_name' => 'Key Fob Assigner',
            'email' => 'kfa-dev@kwartzlab.ca',
        ]);

        $this->assignRole($keyFobAssignerUser, Role::ROLE_KEY_FOB_ASSIGNER_NAME);

        $bookkeeperUser = User::factory()->active()->create([
            'first_name' => 'Bookkeeper',
            'last_name' => 'Bookkeeper',
            'email' => 'bookkeeper-dev@kwartzlab.ca',
        ]);

        $this->assignRole($bookkeeperUser, Role::ROLE_BOOKKEEPER_NAME);

        $this->createUsers(UserStatus::STATUS_ACTIVE, 50);
        $this->createUsers(UserStatus::STATUS_INACTIVE, 20);
        $this->createUsers(UserStatus::STATUS_SUSPENDED, 10);
        $this->createUsers(UserStatus::STATUS_TERMINATED, 10);
        $this->createUsers(UserStatus::STATUS_INACTIVE_ABANDONED, 5);
        $this->createUsers(UserStatus::STATUS_HIATUS, 5);
        $this->createUsers(UserStatus::STATUS_APPLICANT_ABANDONED, 10);
        $this->createUsers(UserStatus::STATUS_APPLICANT_DENIED, 5);
        $this->createUsers(UserStatus::STATUS_APPLICANT, 5);
        $this->createUsers(UserStatus::STATUS_INACTIVE_IN_MEMORIAM, 5);
    }

    // creates the record the way the role page does, so it has the date it was assigned
    private function assignRole(User $user, string $roleName): void
    {
        UserRole::query()->create([
            'user_id' => $user->id,
            'role_id' => Role::query()->where('name', $roleName)->firstOrFail()->id,
        ]);
    }

    private function createUsers(string $status, int $count = 1): void
    {
        User::factory()->count($count)->status($status)->create();
    }
}
