<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Services\AccessControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Roles & privileges.
 *
 * Rules enforced here (never only in the browser):
 *  - Full-access roles see and manage every role. Everyone else only sees and manages roles ranked
 *    strictly below their own.
 *  - Nobody can grant a privilege they do not hold themselves, so a role can never be used to escalate.
 *  - Full-access roles (the Director) cannot be edited or deleted; their access is implicit.
 *  - Built-in (system) roles keep their name, scope and rank; only their privileges can change.
 *  - A role that still has accounts, or that has been used as a template for accounts, cannot be deleted.
 *  - Every change is written to the audit trail with what changed.
 */
class RoleController extends Controller
{
    /** @var int[]|null cached for the request */
    private ?array $grantable = null;

    private const SCOPES = ['self', 'county', 'district', 'region', 'global'];

    /** Higher number = wider view. Used to stop a role being given a wider view than its creator has. */
    private const SCOPE_RANK = ['self' => 1, 'county' => 2, 'district' => 3, 'region' => 4, 'global' => 5];

    public function index()
    {
        $me = AccessControl::user();

        $roles = Role::with('permissions')->withCount('users')
            ->when(!AccessControl::hasFullAccess(), fn ($q) => $q->where('level', '<', $me->role?->level ?? 0))
            ->orderByDesc('level')
            ->get();

        $permissions = Permission::orderBy('module')->orderBy('action')->get()->groupBy('module');

        // The privileges this officer may hand out. Everything else is shown in the editor but locked.
        $grantable = $this->grantableIds();

        return view('admin.roles-privileges', compact('roles', 'permissions', 'grantable'));
    }

    public function store(Request $request): JsonResponse
    {
        $me = AccessControl::user();
        $data = $this->validated($request);

        if ($denied = $this->authoriseDefinition($data, null)) {
            return $denied;
        }

        $slug = $this->uniqueSlug($data['name']);

        $role = DB::transaction(function () use ($data, $slug, $me) {
            $role = Role::create([
                'name' => $data['name'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'data_scope' => $data['data_scope'],
                'level' => $data['level'],
                'is_system' => false,
                'full_access' => false,
                'color' => $data['color'] ?? '#00580f',
                'icon' => $data['icon'] ?? 'bx-shield',
                'created_by' => $me->id,
            ]);
            $role->permissions()->sync($data['permissions'] ?? []);

            return $role;
        });

        Helper::auditTrail('Role Created', 'Role', $role->id, 'success', null, $data, "Created role \"{$role->name}\" with " . count($data['permissions'] ?? []) . ' privileges.');

        return response()->json(['status' => true, 'message' => 'Role created successfully.', 'role' => $role->load('permissions')]);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        if ($denied = $this->authoriseTarget($role)) {
            return $denied;
        }

        if ($role->full_access) {
            return $this->deny('This role has full access by design. Its privileges cannot be edited.');
        }

        $data = $this->validated($request, $role);
        $before = $role->permissions()->pluck('permissions.id')->all();

        // Privileges the officer cannot grant must stay exactly as they were: they cannot add them, and
        // saving the form must not silently strip ones they simply are not allowed to see or change.
        $locked = array_values(array_diff($before, $this->grantableIds()));
        $requested = array_map('intval', $data['permissions'] ?? []);
        $illegal = array_diff($requested, $this->grantableIds(), $before);
        if ($illegal) {
            return $this->deny('You can only grant privileges that you hold yourself.');
        }
        $final = array_values(array_unique(array_merge(array_diff($requested, $locked), $locked)));

        if ($role->is_system) {
            // Name, scope and rank of built-in roles are fixed; only privileges may change.
            DB::transaction(fn () => $role->permissions()->sync($final));
            $this->auditPermissionChange($role, $before, $final, 'Role Permissions Updated');

            return response()->json(['status' => true, 'message' => 'Privileges updated successfully.', 'role' => $role->fresh('permissions')]);
        }

        if ($denied = $this->authoriseDefinition($data, $role)) {
            return $denied;
        }

        $oldName = $role->name;
        DB::transaction(function () use ($role, $data, $final) {
            $role->update([
                'name' => $data['name'],
                'slug' => $role->name === $data['name'] ? $role->slug : $this->uniqueSlug($data['name'], $role->id),
                'description' => $data['description'] ?? null,
                'data_scope' => $data['data_scope'],
                'level' => $data['level'],
                'color' => $data['color'] ?? $role->color,
                'icon' => $data['icon'] ?? $role->icon,
            ]);
            $role->permissions()->sync($final);
        });

        $this->auditPermissionChange($role, $before, $final, 'Role Updated', $oldName !== $role->name ? "Renamed \"{$oldName}\" to \"{$role->name}\". " : '');

        return response()->json(['status' => true, 'message' => 'Role updated successfully.', 'role' => $role->fresh('permissions')]);
    }

    public function destroy(Role $role): JsonResponse
    {
        if ($denied = $this->authoriseTarget($role)) {
            return $denied;
        }

        if ($role->is_system || $role->full_access) {
            return $this->deny('Built-in roles cannot be deleted.');
        }

        $accounts = $role->users()->count();
        if ($accounts > 0) {
            return response()->json([
                'status' => false,
                'message' => "This role still has {$accounts} " . Str::plural('account', $accounts) . '. Move them to another role before deleting it.',
            ], 422);
        }

        $name = $role->name;
        $id = $role->id;
        DB::transaction(function () use ($role) {
            $role->permissions()->detach();
            $role->delete();
        });

        Helper::auditTrail('Role Deleted', 'Role', $id, 'success', null, null, "Deleted role \"{$name}\".");

        return response()->json(['status' => true, 'message' => 'Role deleted successfully.']);
    }

    /* ------------------------------------------------------------------ helpers */

    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100', Rule::unique('roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'data_scope' => ['required', Rule::in(self::SCOPES)],
            'level' => ['required', 'integer', 'min:1', 'max:99'], // 100 is reserved for full access (the Director)
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^bx[a-z]?-[a-z0-9-]+$/'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'distinct', 'exists:permissions,id'],
        ], [
            'name.unique' => 'A role with this name already exists.',
            'color.regex' => 'Choose a valid colour.',
        ]);
    }

    /** Hierarchy rules for creating or redefining a role. Returns an error response, or null when allowed. */
    private function authoriseDefinition(array $data, ?Role $existing): ?JsonResponse
    {
        if (AccessControl::hasFullAccess()) {
            return $this->checkNewPrivileges($data, $existing);
        }

        $myLevel = AccessControl::user()->role?->level ?? 0;
        $myScope = self::SCOPE_RANK[AccessControl::role()?->data_scope ?? 'self'] ?? 1;

        if ($data['level'] >= $myLevel) {
            return $this->deny($existing ? 'You can only assign a rank below your own.' : 'You can only create roles ranked below your own.');
        }
        if ($data['data_scope'] === 'global') {
            return $this->deny('Only the Director for Sharia can grant system-wide visibility.');
        }
        if ((self::SCOPE_RANK[$data['data_scope']] ?? 99) > $myScope) {
            return $this->deny('A role cannot see more than you can. Choose a scope no wider than your own.');
        }

        return $this->checkNewPrivileges($data, $existing);
    }

    private function checkNewPrivileges(array $data, ?Role $existing): ?JsonResponse
    {
        $held = $existing ? $existing->permissions()->pluck('permissions.id')->all() : [];
        $illegal = array_diff(array_map('intval', $data['permissions'] ?? []), $this->grantableIds(), $held);

        return $illegal ? $this->deny('You can only grant privileges that you hold yourself.') : null;
    }

    private function authoriseTarget(Role $role): ?JsonResponse
    {
        if (!AccessControl::hasFullAccess() && $role->level >= (AccessControl::user()->role?->level ?? 0)) {
            return $this->deny('You cannot change a role ranked at or above your own.');
        }

        return null;
    }

    /** @return int[] */
    private function grantableIds(): array
    {
        return $this->grantable ??= AccessControl::hasFullAccess()
            ? Permission::pluck('id')->map(fn ($i) => (int) $i)->all()
            : (AccessControl::user()->role?->permissions()->pluck('permissions.id')->map(fn ($i) => (int) $i)->all() ?? []);
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name, '_') ?: 'role';
        $slug = $base;
        $n = 2;
        while (Role::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '_' . $n++;
        }

        return $slug;
    }

    private function auditPermissionChange(Role $role, array $before, array $after, string $action, string $prefix = ''): void
    {
        $added = Permission::whereIn('id', array_diff($after, $before))->pluck('name')->all();
        $removed = Permission::whereIn('id', array_diff($before, $after))->pluck('name')->all();

        $summary = $prefix . "Updated \"{$role->name}\"."
            . ($added ? ' Granted: ' . implode(', ', $added) . '.' : '')
            . ($removed ? ' Revoked: ' . implode(', ', $removed) . '.' : '');

        Helper::auditTrail($action, 'Role', $role->id, 'success', ['permissions' => $before], ['permissions' => $after], Str::limit($summary, 480));
    }

    private function deny(string $message): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message], 403);
    }
}
