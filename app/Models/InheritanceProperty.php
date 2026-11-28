<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InheritanceProperty extends Model
{
    protected $fillable = [
        'inheritance_application_id',
        'type',
        'description',
        'value',
        'location',
        'reference',
        'ownership_percent',
        'is_disputed',
    ];

    protected $casts = [
        'value' => 'float',
        'ownership_percent' => 'integer',
        'is_disputed' => 'boolean',
    ];

    public function application()
    {
        return $this->belongsTo(InheritanceApplication::class, 'inheritance_application_id');
    }

    /** The part of the asset's value that belongs to the deceased (a share of a jointly owned plot). */
    public function getEstateValueAttribute(): float
    {
        return round((float) $this->value * ((int) ($this->ownership_percent ?: 100)) / 100, 2);
    }
}
