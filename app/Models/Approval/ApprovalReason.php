<?php

namespace App\Models\Approval;

use Illuminate\Database\Eloquent\Model;

/** Admin-managed reason codes offered when returning, rejecting or cancelling. */
class ApprovalReason extends Model
{
    public const TYPES = ['return', 'reject', 'cancel'];

    protected $fillable = ['type', 'code', 'label', 'requires_comment', 'is_active', 'sort'];

    protected $casts = ['requires_comment' => 'boolean', 'is_active' => 'boolean'];

    public static function labelFor(?string $type, ?string $code): ?string
    {
        if (!$type || !$code) {
            return null;
        }

        return static::where('type', $type)->where('code', $code)->value('label') ?? $code;
    }
}
