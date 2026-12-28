<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Connector;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class KiteBadshahSeeder extends Seeder
{
    public function run(SettingsService $settings): void
    {
        $company = Company::withTrashed()->firstOrCreate(
            ['slug' => 'kite-badshah'],
            ['name' => 'Kite Badshah', 'is_active' => true],
        );
        $company->restore();
        $company->update(['name' => 'Kite Badshah', 'is_active' => true]);

        $user = User::withTrashed()->where('email', 'admin@kitebadshah.com')->first()
            ?? User::withTrashed()->where('email', 'admin@kitebadshah.test')->first();
        if (! $user) {
            $user = User::create(['email' => 'admin@kitebadshah.com', 'name' => 'Kite Badshah Administrator', 'password' => Hash::make(config('app.initial_admin.password')), 'is_active' => true]);
        } else {
            $user->update(['email' => 'admin@kitebadshah.com', 'name' => 'Kite Badshah Administrator', 'is_active' => true]);
        }
        $user->restore();
        $user->syncRoles(['Admin']);
        $user->companies()->syncWithoutDetaching([$company->id => ['is_default' => true]]);
        $settings->initializeCompany($company->id, ['company_name' => $company->name]);

        if (filled(config('services.waapi.key'))) {
            Connector::withoutGlobalScope('company')->updateOrCreate(
                ['company_id' => $company->id, 'name' => 'Kite Badshah WaAPI'],
                [
                    'provider' => 'waapi',
                    'credential_source' => 'database',
                    'base_url' => config('services.waapi.base_url'),
                    'api_key' => config('services.waapi.key'),
                    'webhook_secret' => config('services.waapi.webhook_secret'),
                    'is_active' => true,
                    'created_by' => $user->id,
                ],
            );
        }
    }
}
