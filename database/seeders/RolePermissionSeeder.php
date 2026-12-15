<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'maintenance.core.view',
            'maintenance.service.view',
            'maintenance.service.manage',
            'maintenance.program.view',
            'maintenance.program.manage',
            'maintenance.period.view',
            'maintenance.period.manage',
            'maintenance.activity.view',
            'maintenance.activity.create',
            'maintenance.activity.update',
            'maintenance.activity-category.view',
            'maintenance.activity-category.create',
            'maintenance.activity-category.update',
            'maintenance.activity-concept.view',
            'maintenance.activity-concept.create',
            'maintenance.activity-concept.update',
            'maintenance.activity-suboption.view',
            'maintenance.activity-suboption.create',
            'maintenance.activity-suboption.update',
            'maintenance.unit.view',
            'maintenance.unit.create',
            'maintenance.unit.update',
            'maintenance.finding.view',
            'maintenance.finding.create',
            'maintenance.finding.update',
            'maintenance.inventory.view',
            'maintenance.inventory.move',
            'maintenance.inventory.adjust',
            'maintenance.inventory.lifting.review',
            'maintenance.inventory.lifting.request-changes',
            'maintenance.inventory.lifting.approve',
            'maintenance.inventory.lifting.materialize',
            'maintenance.material.view',
            'maintenance.material.create',
            'maintenance.material.update',
            'maintenance.material-group.view',
            'maintenance.material-group.create',
            'maintenance.material-group.update',
            'maintenance.plant-material.manage',
            'maintenance.report.view',
            'maintenance.report.submit',
            'maintenance.report.review',
            'maintenance.report.request-changes',
            'maintenance.report.select-content',
            'maintenance.report.approve',
            'maintenance.report.download',
            'maintenance.client.view',
            'maintenance.client.manage',
            'maintenance.plant.view',
            'maintenance.plant.manage',
            'maintenance.track.view',
            'maintenance.track.manage',
            'maintenance.track-switch.view',
            'maintenance.track-switch.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Permission::findOrCreate('maintenance.inventory.lifting.capture', 'web');

        $admin = Role::findOrCreate('Administrador', 'web');
        $jefe = Role::findOrCreate('Jefe de supervisores', 'web');
        $supervisor = Role::findOrCreate('Supervisor', 'web');

        $admin->syncPermissions($permissions);

        $jefe->syncPermissions(array_values(array_diff($permissions, [
            'maintenance.material.create',
            'maintenance.material.update',
            'maintenance.material-group.create',
            'maintenance.material-group.update',
        ])));

        $supervisor->syncPermissions([
            'maintenance.program.view',
            'maintenance.core.view',
            'maintenance.service.view',
            'maintenance.period.view',
            'maintenance.activity.view',
            'maintenance.activity-category.view',
            'maintenance.activity-concept.view',
            'maintenance.activity-suboption.view',
            'maintenance.unit.view',
            'maintenance.activity.create',
            'maintenance.activity.update',
            'maintenance.finding.view',
            'maintenance.finding.create',
            'maintenance.finding.update',
            'maintenance.inventory.view',
            'maintenance.inventory.move',
            'maintenance.inventory.lifting.capture',
            'maintenance.material.view',
            'maintenance.report.view',
            'maintenance.report.submit',
            'maintenance.report.download',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
