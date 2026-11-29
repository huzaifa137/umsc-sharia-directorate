<?php

namespace App\Models\Approval;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ApprovalDelegation extends Model
{
    protected $fillable = [
        'delegator_id', 'delegate_id', 'module', 'starts_at', 'ends_at', 'reason',
        'revoked_at', 'revoked_by', 'created_by',
    ];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function delegator()
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    public function delegate()
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function scopeInEffect($q, ?string $module = null)
    {
        return $q->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->when($module, fn ($w) => $w->where(fn ($m) => $m->whereNull('module')->orWhere('module', $module)));
    }

    public function isInEffect(): bool
    {
        return !$this->revoked_at && $this->starts_at->isPast() && $this->ends_at->isFuture();
    }
}
