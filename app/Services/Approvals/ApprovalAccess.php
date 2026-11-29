<?php

namespace App\Services\Approvals;

use App\Models\Approval\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Who may SEE which approval requests (the same jurisdiction rules the record lists use). */
class ApprovalAccess
{
    public static function visible(User $user): Builder
    {
        $q = ApprovalRequest::query()->where('suspended', false);
        $role = $user->role;

        if ($role?->full_access || $role?->data_scope === 'global') {
            return $q;
        }

        return $q->where(function (Builder $w) use ($user, $role) {
            $w->where('requested_by', $user->id)
                ->orWhereHas('actions', fn ($a) => $a->where('actor_id', $user->id));

            $map = ['region' => ['officer_region', $user->region], 'district' => ['officer_district', $user->district], 'county' => ['officer_county', $user->county]];
            if (isset($map[$role?->data_scope]) && filled($map[$role->data_scope][1])) {
                [$col, $val] = $map[$role->data_scope];
                $w->orWhereRaw("LOWER(TRIM({$col})) = ?", [mb_strtolower(trim($val))]);
            }
        });
    }

    public static function canSee(User $user, ApprovalRequest $r): bool
    {
        if ($r->suspended) {
            return false;
        }

        return self::visible($user)->whereKey($r->id)->exists()
            || app(ApproverResolver::class)->awaiting($user)->where('request_id', $r->id)->exists();
    }

    /** Number shown on the sidebar badge. Memoised per request. */
    public static function awaitingCount(?User $user): int
    {
        static $memo = [];

        if (!$user || !$user->hasPermission('approvals.view')) {
            return 0;
        }

        return $memo[$user->id] ??= app(ApproverResolver::class)->awaiting($user)->count();
    }
}
