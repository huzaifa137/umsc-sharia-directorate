<?php

namespace Database\Seeders;

use App\Models\Approval\ApprovalWorkflow;
use App\Models\Role;
use App\Services\Approvals\ApprovalPermissions;
use App\Services\Approvals\WorkflowManager;
use Illuminate\Database\Seeder;

/**
 * Switches the approval chain ON for every service.
 *
 *   php artisan db:seed --class=ApprovalSeeder
 *
 * Safe to run again: permissions are only added, existing chains are kept (and switched on if they were
 * installed with --inactive). It needs the roles from RolesAndPermissionsSeeder, because the standard chain
 * is County Sheikh, District Khadhi, Regional Assistant, then the Director.
 */
class ApprovalSeeder extends Seeder
{
    public function run(): void
    {
        if (! Role::where('slug', 'director')->exists()) {
            $this->command?->warn('Approvals skipped: run RolesAndPermissionsSeeder first (the chain is built from those roles).');

            return;
        }

        ApprovalPermissions::install();

        $created = app(WorkflowManager::class)->installDefaults(true);
        $switched = ApprovalWorkflow::where('is_active', false)->update(['is_active' => true]);

        $this->command?->info('Approval chains are ON'
            . ($created ? ' (created: ' . implode(', ', $created) . ')' : '')
            . ($switched ? " ({$switched} switched on)" : '') . '.');
    }
}
