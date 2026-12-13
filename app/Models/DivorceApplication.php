<?php

namespace App\Models;

use App\Models\Concerns\HasApprovalWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DivorceApplication extends Model
{
    use SoftDeletes, HasApprovalWorkflow;

    protected $fillable = [
        'application_id',
        'status',
        'created_by',
        'officer_region',
        'officer_district',
        'officer_county',

        'groom_surname',
        'groom_given_name',
        'groom_nin',
        'groom_phone',
        'groom_email',
        'groom_tribe',
        'groom_district',
        'groom_municipality',
        'groom_sub_county',
        'groom_parish',
        'groom_village',
        'groom_plot_number',
        'groom_photo_path',

        'bride_surname',
        'bride_given_name',
        'bride_nin',
        'bride_phone',
        'bride_email',
        'bride_tribe',
        'bride_district',
        'bride_municipality',
        'bride_sub_county',
        'bride_parish',
        'bride_village',
        'bride_plot_number',
        'bride_photo_path',

        'divorce_type',
        'talaq_count',
        'divorce_initiated_by',
        'divorce_place',
        'divorce_reason',

        'w1_given_name',
        'w1_surname',
        'w1_nin',
        'w1_phone',
        'w1_address',

        'w2_given_name',
        'w2_surname',
        'w2_nin',
        'w2_phone',
        'w2_address',

        'imam_name',
        'imam_reg',
        'qadhi_area',
        'mosque_name',

        'children_involved',
        'num_children',
        'custody_arrangement',

        // Link to the marriage and its dates
        'nikah_application_id',
        'nikah_reference',
        'marriage_date',
        'divorce_date',

        // Non-Ugandan spouses
        'groom_country',
        'groom_id_type',
        'groom_id_type_other',
        'bride_country',
        'bride_id_type',
        'bride_id_type_other',

        // Sharia particulars
        'khul_compensation',
        'faskh_ground',
        'reconciliation_attempted',
        'reconciliation_details',
        'wife_pregnant',
        'iddah_end_date',
        'mahr_status',
        'mahr_notes',
        'child_maintenance',

        // Lifecycle (set by the system, never by the form)
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'reviewed_by',
        'deleted_by',
        'deletion_reason',
    ];

    protected $casts = [
        'marriage_date' => 'date:Y-m-d',
        'divorce_date' => 'date:Y-m-d',
        'iddah_end_date' => 'date:Y-m-d',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /** Fields the edit form may never change (identity, ownership, workflow). */
    public const PROTECTED_FIELDS = [
        'payment_reference',
        '_token', '_method', 'id', 'application_id', 'status', 'created_by',
        'officer_region', 'officer_district', 'officer_county', 'created_at', 'updated_at',
        'deleted_at', 'deleted_by', 'deletion_reason', 'approved_at', 'rejected_at',
        'rejection_reason', 'reviewed_by', 'nikah_application_id',
        'groomPhoto', 'bridePhoto', 'groom_photo_path', 'bride_photo_path',
    ];

    public function nikah()
    {
        return $this->belongsTo(NikkahApplication::class, 'nikah_application_id');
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
