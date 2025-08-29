<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = ['Admin', 'Developer', 'User'];

        foreach ($roles as $roleName) {
            Role::firstOrCreate(['name' => $roleName]);
        }

         $permissions = [
            'viewNova',
            'viewMain',
            'manage-user','manage-user-drop',
            'manage-oauth-connection',
            'manage-role',
            'manage-permission',
            'manage-webhook-log',
            'manage-workflow',
            'manage-fb-ad-data',
            'view-permission',
            'manage-plan',
            'manage-subscription', 'manage-subscription-item', 'manage-transaction',
            'manage-contact-us'
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $admin = Role::where('name', 'Admin')->first();
        $developer = Role::where('name', 'Developer')->first();
        $user = Role::where('name', 'User')->first();

        // $admin->syncPermissions(Permission::all());
        $adminPermissions = Permission::where('name', '!=', 'manage-permission')->get();
        $admin->syncPermissions($adminPermissions);

        $developer->syncPermissions([
            'viewNova',
            'viewMain',
            'manage-webhook-log',
            'manage-workflow',
            'manage-fb-ad-data',
        ]);

        $user->syncPermissions([]);

        $adminEmails = [
            'ayush@scriptgurudigitalsolution.com',
            'prakhargvp@gmail.com',
        ];

        foreach ($adminEmails as $email) {
            $adminUser = \App\Models\User::where('email', $email)->first();

            if ($adminUser) {
                $adminUser->syncRoles(['Admin']);
            }
        }
    }
}
