<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\HasApprovalWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConvertApplication extends Model
{
    use HasFactory, SoftDeletes, HasApprovalWorkflow;

    protected $fillable = [
        'application_id',
        'status',
        'created_by',
        'officer_region',
        'officer_district',
        'officer_county',

        // The convert
        'former_names',
        'new_names',
        'gender',
        'date_of_birth',
        'marital_status',
        'country',
        'id_type',
        'id_type_other',
        'nin',
        'tribe',
        'occupation',
        'contact',
        'email',
        'photo_path',

        // Faith background
        'former_religion',
        'former_denomination',

        // Residence and home
        'current_residence',
        'home_address',
        'county',
        'district',
        'sub_county',
        'parish',
        'village',

        // Family
        'father_name',
        'mother_name',

        // Consent (only when the convert is under 18)
        'consent_given_by',
        'consent_relationship',
        'consent_phone',

        // The shahada
        'conversion_date',
        'conversion_place',
        'conversion_reasons',
        'mosque_name',
        'imam_name',
        'imam_reg',
        'w1_given_name', 'w1_surname', 'w1_nin', 'w1_phone', 'w1_address',
        'w2_given_name', 'w2_surname', 'w2_nin', 'w2_phone', 'w2_address',

        // Sponsor (stored in the guardian_* columns, as before)
        'guardian_name',
        'guardian_occupation',
        'guardian_phone',
        'guardian_relationship',
        'guardian_address',
        'guardian_declaration_date',
        'guardian_declaration',

        // Support after conversion
        'family_aware',
        'support_needed',
        'support_notes',

        // The convert's own declaration
        'declaration_date',
        'declaration_agreement',
        'signature',

        // Officer verification (filled in when the Director accomplishes the record)
        'officer_name',
        'officer_position',
        'registration_number',
        'verification_date',
        'officer_remarks',
        'officer_signature',
        'official_stamp',

        // Lifecycle (set by the system, never by the form)
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'reviewed_by',
        'deleted_by',
        'deletion_reason',
    ];

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d',
        'conversion_date' => 'date:Y-m-d',
        'declaration_date' => 'date:Y-m-d',
        'guardian_declaration_date' => 'date:Y-m-d',
        'verification_date' => 'date:Y-m-d',
        'declaration_agreement' => 'boolean',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /** Fields the edit form may never change (identity, ownership, workflow, stored files). */
    public const PROTECTED_FIELDS = [
        'payment_reference',
        '_token', '_method', 'id', 'application_id', 'status', 'created_by',
        'officer_region', 'officer_district', 'officer_county', 'created_at', 'updated_at',
        'deleted_at', 'deleted_by', 'deletion_reason', 'approved_at', 'rejected_at',
        'rejection_reason', 'reviewed_by',
        'officer_name', 'officer_position', 'registration_number', 'verification_date',
        'officer_remarks', 'officer_signature', 'official_stamp',
        'photo', 'photo_path', 'signature', 'signatureFile',
    ];

    /** Folders this module has ever stored files in (the old form used the last three). */
    public const FILE_ROOTS = ['convert/', 'convert_applications/', 'signatures/', 'officer-signatures/', 'stamps/'];

    /** Whole years between a date of birth and a given day (today by default). Exact, never fractional. */
    public static function ageOn($dob, $on = null): ?int
    {
        if (! $dob) {
            return null;
        }

        $dob = \Illuminate\Support\Carbon::parse($dob)->startOfDay();
        $on = ($on ? \Illuminate\Support\Carbon::parse($on) : now())->startOfDay();

        $age = $on->year - $dob->year;
        if ($on->month < $dob->month || ($on->month === $dob->month && $on->day < $dob->day)) {
            $age--;
        }

        return $age;
    }

    /** The convert's age in whole years at a given date (today by default), or null if unknown. */
    public function ageAt($on = null): ?int
    {
        return self::ageOn($this->date_of_birth, $on);
    }

    public function remover()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
