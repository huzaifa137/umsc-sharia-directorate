<?php

namespace App\Services\Approvals;

use App\Models\Permission;
use App\Models\Role;

/** The permission slugs the approval engine adds, and who gets them by default. */
class ApprovalPermissions
{
    public static function catalogue(): array
    {
        $m = 'Approvals';

        return [
            ['name' => 'View Approvals Inbox', 'slug' => 'approvals.view', 'module' => $m, 'action' => 'view', 'description' => 'See the approvals waiting for you and the full trail of any case you can access.'],
            ['name' => 'Delegate My Approvals', 'slug' => 'approvals.delegate', 'module' => $m, 'action' => 'delegate', 'description' => 'Hand your approvals to another officer while you are away.'],
            ['name' => 'Approval Monitor', 'slug' => 'approvals.monitor', 'module' => $m, 'action' => 'monitor', 'description' => 'See every case in the approval chain within your jurisdiction: bottlenecks, overdue and unassigned work.'],
            ['name' => 'Design Approval Workflows', 'slug' => 'approvals.manage', 'module' => $m, 'action' => 'manage', 'description' => 'Change who approves what, in which order. Also reassign, cancel and reopen any case.'],
            ['name' => 'Override Approval Chain', 'slug' => 'approvals.override', 'module' => $m, 'action' => 'override', 'description' => 'Approve or reject a case outside the chain, with a recorded reason.'],
        ];
    }

    /** Upsert the permissions and grant them WITHOUT touching what roles already have. */
    public static function install(): void
    {
        foreach (self::catalogue() as $perm) {
            Permission::updateOrCreate(['slug' => $perm['slug']], $perm);
        }

        $ids = Permission::whereIn('slug', array_column(self::catalogue(), 'slug'))->pluck('id', 'slug');

        foreach (Role::with('permissions')->get() as $role) {
            if ($role->full_access) {
                $role->permissions()->syncWithoutDetaching($ids->values());
                continue;
            }

            $approves = $role->permissions->contains(fn ($p) => str_ends_with($p->slug, '.approve'));
            $grant = [];

            if ($approves) {
                $grant[] = $ids['approvals.view'];
                $grant[] = $ids['approvals.delegate'];
            }
            if ($approves && in_array($role->data_scope, ['district', 'region'], true)) {
                $grant[] = $ids['approvals.monitor'];
            }

            if ($grant) {
                $role->permissions()->syncWithoutDetaching($grant);
            }
        }
    }
}
