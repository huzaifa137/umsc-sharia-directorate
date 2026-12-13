<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The fee for one service and whether payment is switched on for it. */
class PaymentSetting extends Model
{
    /** The UMSC360 API refuses collections below this. */
    public const MIN_AMOUNT = 500;

    /** Services that take payment, keyed like the approval engine's modules. */
    public const MODULES = [
        'nikah' => 'Nikah',
        'divorce' => 'Divorce',
        'inheritance' => 'Inheritance',
        'guardianship' => 'Guardianship',
        'convert' => 'Converts',
        'consultancy' => 'Consultancy',
    ];

    protected $fillable = ['module', 'amount', 'enabled', 'updated_by'];

    protected $casts = ['amount' => 'integer', 'enabled' => 'boolean'];

    public static function forModule(string $module): ?self
    {
        return static::where('module', $module)->first();
    }

    /** Payment is demanded only when the switch is on and the fee is at least the API minimum. */
    public function isRequired(): bool
    {
        return $this->enabled && $this->amount >= self::MIN_AMOUNT;
    }
}
