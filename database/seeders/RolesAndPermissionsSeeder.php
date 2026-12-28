<?php

namespace Database\Seeders;

use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissions::BUILT_IN as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $superAdmin = Role::findOrCreate('Super Admin', 'web');
        $superAdmin->syncPermissions(Permission::all());
        Role::findOrCreate('Admin', 'web')->syncPermissions(Permission::whereIn('name', [
            'view', 'create', 'edit', 'delete', 'import', 'export',
            'start campaign', 'pause campaign', 'resume campaign', 'cancel campaign', 'retry failed messages',
            'view reports', 'view all campaigns', 'view full phone numbers', 'manage connectors', 'manage instances', 'manage settings',
        ])->get());
        Role::findOrCreate('Campaign Manager', 'web')->syncPermissions(Permission::whereIn('name', ['view', 'create', 'edit', 'import', 'export', 'start campaign', 'pause campaign', 'resume campaign', 'cancel campaign', 'retry failed messages', 'view reports', 'view all campaigns', 'view full phone numbers'])->get());
        Role::findOrCreate('Operator', 'web')->syncPermissions(Permission::whereIn('name', ['view', 'pause campaign', 'resume campaign', 'retry failed messages'])->get());
        Role::findOrCreate('Viewer', 'web')->syncPermissions(Permission::whereIn('name', ['view', 'view reports', 'view all campaigns'])->get());
    }
}
