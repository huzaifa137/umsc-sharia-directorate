<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Payment extends Model
{
    public const PENDING = 'pending';
    public const SUCCESS = 'success';
    public const FAILED = 'failed';

    protected $fillable = [
        'reference', 'external_reference', 'module', 'payer_name', 'phone_number', 'network', 'amount', 'currency',
        'note', 'status', 'failure_code', 'failure_reason', 'provider_transaction_id', 'prompt_sent',
        'initiated_by', 'officer_region', 'officer_district', 'officer_county',
        'last_checked_at', 'paid_at', 'consumed_at', 'payable_type', 'payable_id', 'application_id',
    ];

    protected $casts = [
        'amount' => 'integer',
        'prompt_sent' => 'boolean',
        'last_checked_at' => 'datetime',
        'paid_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [self::SUCCESS, self::FAILED], true);
    }

    public function isPaid(): bool
    {
        return $this->status === self::SUCCESS;
    }

    public function moduleLabel(): string
    {
        return PaymentSetting::MODULES[$this->module] ?? ucfirst($this->module);
    }

    /** What the browser is allowed to see (never the provider's raw payload). */
    public function toPublic(): array
    {
        return [
            'reference' => $this->reference,
            'module' => $this->module,
            'payer_name' => $this->payer_name,
            'phone_number' => $this->phone_number,
            'network' => $this->network,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'failure_code' => $this->failure_code,
            'failure_reason' => $this->failure_reason,
            'prompt_sent' => $this->prompt_sent,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'used' => $this->consumed_at !== null,
        ];
    }
}
