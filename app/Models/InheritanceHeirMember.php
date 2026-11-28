<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One named heir (the register keeps a list of real people, not only head-counts). */
class InheritanceHeirMember extends Model
{
    protected $table = 'inheritance_heir_members';

    protected $fillable = [
        'inheritance_application_id',
        'full_name',
        'relationship',
        'gender',
        'date_of_birth',
        'nin',
        'phone',
        'guardian_name',
        'notes',
    ];

    protected $casts = ['date_of_birth' => 'date:Y-m-d'];

    public function application()
    {
        return $this->belongsTo(InheritanceApplication::class, 'inheritance_application_id');
    }

    public function getIsMinorAttribute(): bool
    {
        return $this->date_of_birth !== null && $this->date_of_birth->diffInYears(now()) < 18;
    }
}
