<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InheritanceVerification extends Model
{
    protected $fillable = [
        'inheritance_application_id',
        'imam_name',
        'imam_reg_number',
        'mosque_name',
        'verification_date',
        'verification_notes',
    ];

    protected $casts = ['verification_date' => 'date:Y-m-d'];

    public function application()
    {
        return $this->belongsTo(InheritanceApplication::class, 'inheritance_application_id');
    }
}

