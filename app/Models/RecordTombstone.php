<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What is left of a record after it was permanently erased: its reference
 * number, the stage it had reached and when/why it went. No names, no ID
 * numbers, no photos. It exists so a printed certificate for an erased record
 * can be reported as "withdrawn" rather than "never existed".
 */
class RecordTombstone extends Model
{
    protected $fillable = [
        'module',
        'application_id',
        'status_at_removal',
        'reason',
        'removed_by',
        'officer_district',
        'removed_at',
    ];

    protected $casts = [
        'removed_at' => 'datetime',
    ];
}
