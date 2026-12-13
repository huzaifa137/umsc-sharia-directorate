<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\HasApprovalWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GuardianshipApplication extends Model
{
    use HasFactory, SoftDeletes, HasApprovalWorkflow;

    protected $fillable = [
        // Application
        'application_id',
        'created_by',
        'officer_region',
        'officer_district',
        'officer_county',

        // Ward
        'ward_name',
        'ward_gender',
        'ward_dob',
        'ward_age',
        'ward_country',
        'birth_certificate_number',
        'ward_type',
        'guardianship_type',
        'health_conditions',
        'ward_education_level',
        'ward_photo_path',
        'lives_with_guardian',
        'household_size',
        'ward_has_property',
        'ward_property_summary',

        // Parents
        'father_name',
        'father_status',
        'mother_name',
        'mother_status',
        'birth_certificate_path',

        // Guardian applicant
        'guardian_name',
        'guardian_gender',
        'guardian_dob',
        'guardian_nin',
        'guardian_country',
        'guardian_id_type',
        'guardian_id_type_other',
        'guardian_email',
        'guardian_occupation',
        'guardian_marital_status',
        'relationship_to_ward',
        'relationship_detail',
        'guardian_phone',
        'guardian_address',
        'guardian_tribe',
        'guardian_district',
        'guardian_municipality',
        'guardian_sub_county',
        'guardian_parish',
        'guardian_village',
        'guardian_plot_number',
        'previous_experience',
        'criminal_record',
        'criminal_record_details',
        'health_status',
        'religious_background',
        'motivation',
        'guardian_photo_path',

        // How and why the guardian is appointed
        'testator_name',
        'will_date',
        'emergency_reason',
        'family_consent',
        'family_consent_notes',

        // Terms
        'guardianship_duration',
        'duration_months',
        'expiry_date',
        'reporting_frequency',
        'powers_granted',
        'restrictions',

        // Authority
        'imam_name',
        'imam_reg_number',
        'mosque_name',
        'qadhi_area',

        // Witnesses
        'witness1_name',
        'witness1_nin',
        'witness1_phone',
        'witness1_address',
        'witness2_name',
        'witness2_nin',
        'witness2_phone',
        'witness2_address',

        // Supporting documents
        'death_certificate_path',
        'lc1_letter_path',
        'court_order_path',
        'will_document_path',

        // Lifecycle (set by the system, never by the form)
        'status',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'reviewed_by',
        'deleted_by',
        'deletion_reason',
    ];

    protected $casts = [
        'ward_dob' => 'date:Y-m-d',
        'guardian_dob' => 'date:Y-m-d',
        'will_date' => 'date:Y-m-d',
        'expiry_date' => 'date:Y-m-d',
        'powers_granted' => 'array',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /** Every stored file; the edit form may only replace these through its upload fields. */
    public const FILE_FIELDS = [
        'ward_photo_path', 'guardian_photo_path', 'birth_certificate_path',
        'death_certificate_path', 'lc1_letter_path', 'court_order_path', 'will_document_path',
    ];

    /** Fields the edit form may never change (identity, ownership, workflow, stored files). */
    public const PROTECTED_FIELDS = [
        'payment_reference',
        '_token', '_method', 'id', 'application_id', 'status', 'created_by',
        'officer_region', 'officer_district', 'officer_county', 'created_at', 'updated_at',
        'deleted_at', 'deleted_by', 'deletion_reason', 'approved_at', 'rejected_at',
        'rejection_reason', 'reviewed_by', 'expiry_date', 'ward_age',
        'powers_csv', 'ward_photo', 'guardian_photo', 'birth_certificate', 'death_certificate', 'lc1_letter', 'court_order', 'will_document',
        'ward_photo_path', 'guardian_photo_path', 'birth_certificate_path',
        'death_certificate_path', 'lc1_letter_path', 'court_order_path', 'will_document_path',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function remover()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
