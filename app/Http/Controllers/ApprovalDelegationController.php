<?php

namespace App\Http\Controllers;

use App\Models\Approval\ApprovalDelegation;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Approvals\ApproverResolver;
use App\Services\Approvals\ModuleRegistry;
use Illuminate\Http\Request;

/** "I am away: let X handle my approvals between these dates." */
class ApprovalDelegationController extends Controller
{
    public function index(ModuleRegistry $modules, ApproverResolver $resolver)
    {
        $user = AccessControl::user();
        $manager = $user->hasPermission('approvals.manage');

        $mine = ApprovalDelegation::with(['delegate.role', 'delegator'])->where('delegator_id', $user->id)->orderByDesc('starts_at')->limit(30)->get();
        $toMe = ApprovalDelegation::with('delegator.role')->where('delegate_id', $user->id)->inEffect()->get();
        $all = $manager ? ApprovalDelegation::with(['delegate', 'delegator'])->whereNull('revoked_at')->where('ends_at', '>=', now())->orderBy('starts_at')->limit(50)->get() : collect();

        $candidates = User::with('role')->where('account_status', 10)->where('id', '!=', $user->id)->orderBy('firstname')->get()
            ->filter(fn ($u) => $u->hasPermission('approvals.view'))
            ->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->firstname . ' ' . $u->lastname), 'role' => $u->role?->name, 'where' => collect([$u->county, $u->district, $u->region])->filter()->first()])
            ->values();

        return view('approvals.delegations', ['mine' => $mine, 'toMe' => $toMe, 'all' => $all, 'candidates' => $candidates, 'modules' => $modules->all(), 'manager' => $manager]);
    }

    public function store(Request $http)
    {
        $user = AccessControl::user();
        $data = $http->validate([
            'delegate_id' => 'required|integer|exists:users,id|different:delegator_id',
            'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at',
            'module' => 'nullable|string|max:40', 'reason' => 'nullable|string|max:255', 'delegator_id' => 'nullable|integer',
        ]);

        $delegatorId = $user->id;
        if (!empty($data['delegator_id']) && (int) $data['delegator_id'] !== $user->id) {
            abort_unless($user->hasPermission('approvals.manage'), 403);
            $delegatorId = (int) $data['delegator_id'];
        }
        abort_if((int) $data['delegate_id'] === $delegatorId, 422, 'You cannot delegate to yourself.');

        $d = ApprovalDelegation::create([
            'delegator_id' => $delegatorId, 'delegate_id' => $data['delegate_id'], 'module' => $data['module'] ?? null ?: null,
            'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'reason' => $data['reason'] ?? null, 'created_by' => $user->id,
        ]);
        Helper::auditTrail('approvals.delegated', 'approval_delegation', (int) $d->id, 'success', null, ['delegate_id' => $d->delegate_id, 'from' => $d->starts_at, 'to' => $d->ends_at]);

        return response()->json(['success' => true, 'message' => 'Delegation saved.']);
    }

    public function revoke(ApprovalDelegation $delegation)
    {
        $user = AccessControl::user();
        abort_unless($delegation->delegator_id === $user->id || $user->hasPermission('approvals.manage'), 403);

        $delegation->update(['revoked_at' => now(), 'revoked_by' => $user->id]);
        Helper::auditTrail('approvals.delegation_revoked', 'approval_delegation', (int) $delegation->id);

        return response()->json(['success' => true, 'message' => 'Delegation ended.']);
    }
}
