<?php

namespace App\Services\Approvals;

use App\Models\Approval\ApprovalDelegation;
use App\Models\Approval\ApprovalRequest;
use App\Models\Approval\ApprovalRequestStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Answers one question in every shape the UI needs it:
 * "who may act on THIS step of THIS record?"
 *
 * A person may act when ALL of these hold:
 *   1. they are an active account (account_status 10);
 *   2. the step names them: explicitly assigned, or the step's user, or holds the
 *      step's role (or the escalation role once the SLA is breached);
 *   3. their jurisdiction covers the record (county / district / region of the
 *      officer who lodged it), unless the step is national or the person's role
 *      is global (Director);
 *   4. they are not the one who lodged it (unless the workflow allows that).
 * Delegation: anyone who is covered by a live delegation from a person who
 * satisfies 1-4 may act in their place, and the ledger records both names.
 */
class ApproverResolver
{
    private const COLUMN = ['county' => 'county', 'district' => 'district', 'region' => 'region'];

    public function __construct(private ModuleRegistry $modules)
    {
    }

    /* ---------------- identity helpers ---------------- */

    public function isGlobal(User $user): bool
    {
        $role = $user->role;

        return (bool) ($role?->full_access) || $role?->data_scope === 'global';
    }

    public function isActive(User $user): bool
    {
        return (int) $user->account_status === 10;
    }

    private function norm(?string $v): string
    {
        return mb_strtolower(trim((string) $v));
    }

    /** Does the user's own jurisdiction cover the step's scope? */
    public function coversScope(User $user, ApprovalRequestStep $step): bool
    {
        if ($this->isGlobal($user) || $step->scope_type === 'national') {
            return true;
        }

        $col = self::COLUMN[$step->scope_type] ?? null;

        return $col !== null && filled($step->scope_value) && $this->norm($user->{$col}) === $this->norm($step->scope_value);
    }

    /** Is this person directly named by the step (ignoring delegation and the lodger rule)? */
    public function isNamed(User $user, ApprovalRequestStep $step): bool
    {
        if (!$this->isActive($user)) {
            return false;
        }

        if ($step->assigned_user_id) {
            return (int) $step->assigned_user_id === (int) $user->id;
        }

        if ($step->approver_type === 'user') {
            return (int) $step->user_id === (int) $user->id;
        }

        if ($user->role_id && (int) $user->role_id === (int) $step->role_id && $this->coversScope($user, $step)) {
            return true;
        }

        // After an SLA breach the escalation role may act too, judged at ITS OWN level
        // (a District Khadhi covers the district of the county that was too slow).
        if ($step->escalation_role_id && $user->role_id && (int) $user->role_id === (int) $step->escalation_role_id) {
            $request = $step->relationLoaded('request') ? $step->request : $step->request()->first();

            return $request ? $this->coversRecord($user, $request) : $this->coversScope($user, $step);
        }

        return false;
    }

    public function isLodger(User $user, ApprovalRequest $request): bool
    {
        return !$request->allow_self_approval && $request->requested_by && (int) $request->requested_by === (int) $user->id;
    }

    public function hasModulePermission(User $user, string $module): bool
    {
        return $user->hasPermission($this->modules->permission($module));
    }

    /**
     * Decide whether $user may act on the active step.
     * @return array{0: bool, 1: ?User, 2: ?string}  [allowed, actingFor, whyNot]
     */
    public function canAct(User $user, ApprovalRequestStep $step, ApprovalRequest $request): array
    {
        if (!$step->isActive() || $request->status !== 'in_progress') {
            return [false, null, 'This step is not waiting for a decision.'];
        }

        if (!$this->isActive($user)) {
            return [false, null, 'Your account is not active.'];
        }

        if (!$this->hasModulePermission($user, $request->module)) {
            return [false, null, 'Your role does not carry the ' . $this->modules->permission($request->module) . ' permission.'];
        }

        if ($this->isLodger($user, $request)) {
            return [false, null, 'You lodged this record, so you cannot approve it.'];
        }

        if ($this->isNamed($user, $step)) {
            return [true, null, null];
        }

        foreach ($this->delegators($user, $request->module) as $delegator) {
            if ($this->isNamed($delegator, $step) && !$this->isLodger($delegator, $request)) {
                return [true, $delegator, null];
            }
        }

        return [false, null, $this->whyNot($user, $step)];
    }

    private function whyNot(User $user, ApprovalRequestStep $step): string
    {
        if ($step->assigned_user_id) {
            return 'This step has been assigned to another officer.';
        }

        if ($step->approver_type === 'role' && (int) $user->role_id === (int) $step->role_id && !$this->coversScope($user, $step)) {
            return 'This record belongs to another ' . $step->scope_type . ' than yours.';
        }

        return 'This step is waiting for ' . $step->name . '.';
    }

    /** People who currently delegate their approvals to $user. */
    public function delegators(User $user, ?string $module = null): Collection
    {
        $ids = ApprovalDelegation::inEffect($module)->where('delegate_id', $user->id)->pluck('delegator_id');

        return $ids->isEmpty() ? collect() : User::with('role')->whereIn('id', $ids)->get();
    }

    /* ---------------- who is eligible (for display and "no approver" detection) ---------------- */

    public function eligibleUsers(ApprovalRequestStep $step, ApprovalRequest $request): Collection
    {
        $query = User::query()->with('role')->where('account_status', 10);

        if ($step->assigned_user_id) {
            $query->where('id', $step->assigned_user_id);
        } elseif ($step->approver_type === 'user') {
            $query->where('id', $step->user_id);
        } else {
            $query->where(function (Builder $q) use ($step) {
                $q->where('role_id', $step->role_id);
                if ($step->escalation_role_id) {
                    $q->orWhere('role_id', $step->escalation_role_id);
                }
            });
        }

        $users = $query->get()->filter(fn (User $u) => $this->isNamed($u, $step));

        return $users
            ->reject(fn (User $u) => $this->isLodger($u, $request))
            ->filter(fn (User $u) => $this->hasModulePermission($u, $request->module))
            ->values();
    }

    /* ---------------- inbox ---------------- */

    /** Active steps waiting for $user (own role/assignment plus anything delegated to them). */
    public function awaiting(User $user): Builder
    {
        $identities = collect([[$user, null]]);
        foreach (ApprovalDelegation::inEffect()->where('delegate_id', $user->id)->with('delegator.role')->get() as $d) {
            if ($d->delegator) {
                $identities->push([$d->delegator, $d->module]);
            }
        }

        $modules = collect($this->modules->keys())->filter(fn ($m) => $this->hasModulePermission($user, $m))->values();

        return ApprovalRequestStep::query()
            ->where('approval_request_steps.status', 'active')
            ->whereHas('request', function (Builder $r) use ($user, $modules) {
                $r->where('status', 'in_progress')
                    ->whereIn('module', $modules)
                    ->where(function ($z) use ($user) {
                        $z->where('allow_self_approval', true)->orWhereNull('requested_by')->orWhere('requested_by', '!=', $user->id);
                    });
            })
            ->where(function (Builder $w) use ($identities) {
                foreach ($identities as [$person, $module]) {
                    $w->orWhere(function (Builder $x) use ($person, $module) {
                        $this->matchPerson($x, $person);
                        if ($module) {
                            $x->whereHas('request', fn ($r) => $r->where('module', $module));
                        }
                    });
                }
            });
    }

    private function matchPerson(Builder $x, User $p): void
    {
        $x->where(function (Builder $a) use ($p) {
            $a->where('assigned_user_id', $p->id)
                ->orWhere(function (Builder $b) use ($p) {
                    $b->whereNull('assigned_user_id')->where(function (Builder $c) use ($p) {
                        $c->where(fn ($d) => $d->where('approver_type', 'user')->where('user_id', $p->id))
                            ->orWhere(function (Builder $d) use ($p) {
                                $d->where('approver_type', 'role')->where('role_id', $p->role_id);
                                $this->scopeClause($d, $p);
                            })
                            ->orWhere(function (Builder $d) use ($p) {
                                $d->where('approver_type', 'role')->where('escalation_role_id', $p->role_id)
                                    ->whereHas('request', fn ($r) => $this->recordScopeClause($r, $p));
                            });
                    });
                });
        });
    }

    private function scopeClause(Builder $d, User $p): void
    {
        if ($this->isGlobal($p)) {
            return;
        }

        $d->where(function (Builder $s) use ($p) {
            $s->where('scope_type', 'national');
            foreach (self::COLUMN as $type => $col) {
                if (filled($p->{$col})) {
                    $s->orWhere(fn ($t) => $t->where('scope_type', $type)->whereRaw('LOWER(TRIM(scope_value)) = ?', [$this->norm($p->{$col})]));
                }
            }
        });
    }

    private function recordScopeClause(Builder $r, User $p): void
    {
        if ($this->isGlobal($p)) {
            return;
        }

        $col = ['region' => 'officer_region', 'district' => 'officer_district', 'county' => 'officer_county'][$p->role?->data_scope] ?? null;
        $mine = $col ? $this->norm($p->{self::COLUMN[$p->role->data_scope]}) : '';

        $col && $mine !== ''
            ? $r->whereRaw("LOWER(TRIM({$col})) = ?", [$mine])
            : $r->where('requested_by', $p->id);
    }

    /** Does this user's jurisdiction cover the record's officer stamps? (used for resubmit / comment rights) */
    public function coversRecord(User $user, ApprovalRequest $request): bool
    {
        if ($this->isGlobal($user)) {
            return true;
        }

        return match ($user->role?->data_scope) {
            'region' => $this->norm($user->region) === $this->norm($request->officer_region),
            'district' => $this->norm($user->district) === $this->norm($request->officer_district),
            'county' => $this->norm($user->county) === $this->norm($request->officer_county),
            default => (int) $user->id === (int) $request->requested_by,
        };
    }
}
