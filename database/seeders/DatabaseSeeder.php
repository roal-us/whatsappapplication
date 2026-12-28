<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $company = Company::firstOrCreate(['slug' => 'default-company'], ['name' => 'Default Company', 'is_active' => true]);

        // Never touch an existing account: seeding again must not reset a password.
        $user = User::withTrashed()->firstOrCreate(
            ['email' => config('app.initial_admin.email')],
            [
                'name' => config('app.initial_admin.name'),
                'password' => Hash::make(config('app.initial_admin.password')),
                'is_active' => true,
            ],
        );

        if ($user->wasRecentlyCreated) {
            $user->syncRoles(['Super Admin']);
        }
        $user->companies()->syncWithoutDetaching([$company->id => ['is_default' => true]]);
        app(SettingsService::class)->initializeCompany($company->id, ['company_name' => $company->name]);

        $this->call(KiteBadshahSeeder::class);
    }
}
