<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The head-count of surviving relatives that drives the Fara'id calculation.
 * father_alive, mother_alive, pregnant_heir and minor_heirs hold the strings 'yes' / 'no'
 * (that is what the register has always stored), so they are deliberately NOT cast to
 * boolean: (bool) 'no' is true.
 */
class InheritanceHeir extends Model
{
    protected $fillable = [
        'inheritance_application_id',
        'spouse_name',
        'spouse_nin',
        'spouse_count',
        'sons_count',
        'daughters_count',
        'grandsons_count',
        'granddaughters_count',
        'father_alive',
        'father_name',
        'mother_alive',
        'mother_name',
        'paternal_grandfather_alive',
        'paternal_grandmother_alive',
        'maternal_grandmother_alive',
        'full_brothers',
        'full_sisters',
        'paternal_brothers',
        'paternal_sisters',
        'uterine_brothers',
        'uterine_sisters',
        'pregnant_heir',
        'minor_heirs',
        'heirs_notes',
    ];

    public function application()
    {
        return $this->belongsTo(InheritanceApplication::class, 'inheritance_application_id');
    }

    /** The counts in the shape FaraidCalculator expects. */
    public function toFaraidInput(?string $deceasedGender): array
    {
        $yes = fn ($v) => in_array(strtolower((string) $v), ['yes', '1', 'true'], true);

        return [
            'gender' => $deceasedGender,
            'spouse_count' => (int) $this->spouse_count,
            'sons' => (int) $this->sons_count,
            'daughters' => (int) $this->daughters_count,
            'grandsons' => (int) $this->grandsons_count,
            'granddaughters' => (int) $this->granddaughters_count,
            'father' => $yes($this->father_alive),
            'mother' => $yes($this->mother_alive),
            'paternal_grandfather' => $yes($this->paternal_grandfather_alive),
            'paternal_grandmother' => $yes($this->paternal_grandmother_alive),
            'maternal_grandmother' => $yes($this->maternal_grandmother_alive),
            'full_brothers' => (int) $this->full_brothers,
            'full_sisters' => (int) $this->full_sisters,
            'paternal_brothers' => (int) $this->paternal_brothers,
            'paternal_sisters' => (int) $this->paternal_sisters,
            'uterine_brothers' => (int) $this->uterine_brothers,
            'uterine_sisters' => (int) $this->uterine_sisters,
        ];
    }
}
