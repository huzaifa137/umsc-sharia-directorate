<?php

namespace App\Models;

use App\Services\AccessControl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'user_role',
        'action',
        'target_type',
        'target_id',
        'status',
        'ip_address',
        'user_agent',
        'old_values',
        'new_values',
        'description',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Limit the log to what the signed-in officer may see: everything for
     * full-access roles, otherwise only their own actions and those of the
     * accounts below them that they are allowed to manage.
     */
    public function scopeVisibleToOfficer(Builder $query): Builder
    {
        if (AccessControl::hasFullAccess()) {
            return $query;
        }

        $me = AccessControl::user();

        if (!$me) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($me) {
            $q->where('user_id', $me->id)
                ->orWhereIn('user_id', AccessControl::visibleUsersQuery()->select('users.id'));
        });
    }

    /** Failed attempts are stored as "fail" by the login flow and "failed" elsewhere. */
    public function getIsFailureAttribute(): bool
    {
        return in_array(strtolower((string) $this->status), ['fail', 'failed', 'error'], true);
    }

    /** Display name for the officer behind the entry. */
    public function getOfficerNameAttribute(): string
    {
        return $this->user?->full_name ?: ($this->user_id ? 'User #' . $this->user_id : 'System');
    }

    /** Two-letter initials for the avatar circle. */
    public function getOfficerInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim($this->officer_name)) ?: [];
        $letters = collect($parts)->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');

        return $letters !== '' ? $letters : '?';
    }

    /** Keys whose values must never be shown on screen, whatever the log holds. */
    public static function isSensitiveKey(string $key): bool
    {
        return (bool) preg_match('/password|passwd|token|secret|api_?key|(^|[_\-.])(nin|otp|pin|pass)($|[_\-.])/i', $key);
    }

    /**
     * Before / after values as rows of [field, before, after], with secrets masked
     * and nested values flattened to JSON, so the view never has to decide what is safe.
     */
    public function changeRows(): array
    {
        $clean = function ($data): array {
            $out = [];
            foreach ((array) $data as $key => $value) {
                $key = (string) $key;
                $out[$key] = self::isSensitiveKey($key)
                    ? '••••••'
                    : (is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE));
            }

            return $out;
        };

        $old = $clean($this->old_values);
        $new = $clean($this->new_values);

        return collect(array_unique(array_merge(array_keys($old), array_keys($new))))
            ->map(fn ($k) => [
                'field' => $k,
                'before' => ($old[$k] ?? '') !== '' ? $old[$k] : '—',
                'after' => ($new[$k] ?? '') !== '' ? $new[$k] : '—',
            ])->values()->all();
    }
}
