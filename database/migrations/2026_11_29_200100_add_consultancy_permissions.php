<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consultancy had no permission records, so only the Director (full access) could open it.
 * This adds them, and gives each existing role the Consultancy rights it already has for the other services,
 * without touching anything an administrator has customised in Roles & Privileges:
 *   Imaam                     view, create, edit
 *   County Sheikh             + review (write the guidance)
 *   District Khadhi / Regional Assistant   + delete (recycle bin)
 *   Director                  everything, including sign
 * "consultancy.sign" is deliberately given to nobody else: only the Director signs guidance.
 * Re-running is harmless: existing rows are left alone.
 */
return new class extends Migration {
    private const PERMISSIONS = [
        ['slug' => 'consultancy.view', 'name' => 'View Consultancy Requests', 'action' => 'view'],
        ['slug' => 'consultancy.create', 'name' => 'Register New Consultation', 'action' => 'create'],
        ['slug' => 'consultancy.edit', 'name' => 'Edit Consultancy Requests', 'action' => 'edit'],
        ['slug' => 'consultancy.review', 'name' => 'Review Consultancy and Write Guidance', 'action' => 'review'],
        ['slug' => 'consultancy.sign', 'name' => 'Sign Consultancy Guidance', 'action' => 'sign'],
        ['slug' => 'consultancy.delete', 'name' => 'Delete Consultancy Requests', 'action' => 'delete'],
    ];

    private const ROLE_GRANTS = [
        'imaam' => ['consultancy.view', 'consultancy.create', 'consultancy.edit'],
        'county_sheikh' => ['consultancy.view', 'consultancy.create', 'consultancy.edit', 'consultancy.review'],
        'district_khadhi' => ['consultancy.view', 'consultancy.create', 'consultancy.edit', 'consultancy.review', 'consultancy.delete'],
        'regional_assistant' => ['consultancy.view', 'consultancy.create', 'consultancy.edit', 'consultancy.review', 'consultancy.delete'],
    ];

    public function up()
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_permission')) {
            return;
        }

        $now = now();
        foreach (self::PERMISSIONS as $p) {
            if (! DB::table('permissions')->where('slug', $p['slug'])->exists()) {
                DB::table('permissions')->insert($p + ['module' => 'Consultancy', 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        $ids = DB::table('permissions')->whereIn('slug', array_column(self::PERMISSIONS, 'slug'))->pluck('id', 'slug');

        $grant = function (int $roleId, string $slug) use ($ids, $now) {
            $permissionId = $ids[$slug] ?? null;
            if ($permissionId && ! DB::table('role_permission')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                DB::table('role_permission')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now]);
            }
        };

        foreach (self::ROLE_GRANTS as $roleSlug => $slugs) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
            foreach ($roleId ? $slugs : [] as $slug) {
                $grant((int) $roleId, $slug);
            }
        }

        // The Director's matrix on the Roles & Privileges screen shows every permission as ticked.
        $directorId = DB::table('roles')->where('slug', 'director')->value('id');
        foreach ($directorId ? array_keys($ids->all()) : [] as $slug) {
            $grant((int) $directorId, $slug);
        }
    }

    public function down()
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $ids = DB::table('permissions')->where('slug', 'like', 'consultancy.%')->pluck('id');
        if (Schema::hasTable('role_permission')) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
