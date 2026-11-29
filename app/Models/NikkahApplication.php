<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\HasApprovalWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class NikkahApplication extends Model
{
    use HasFactory, SoftDeletes, HasApprovalWorkflow;

    protected $fillable = [

        // Application
        'application_id',
        'status',
        'created_by',
        'officer_region',
        'officer_district',
        'officer_county',

        // Groom
        'groom_surname',
        'groom_given_name',
        'groomNIN',
        'groom_id_type',
        'groom_id_type_other',
        'groom_day_date_of_birth',
        'groom_month_date_of_birth',
        'groom_year_date_of_birth',
        'groom_country',
        'groom_telephone',
        'groom_email',
        'groom_tribe',
        'groom_district',
        'groom_county',
        'groom_sub_county',
        'groom_parish',
        'groom_village',
        'groom_plot',

        // Bride
        'bride_surname',
        'bride_given_name',
        'brideNIN',
        'bride_id_type',
        'bride_id_type_other',
        'bride_day_date_of_birth',
        'bride_month_date_of_birth',
        'bride_year_date_of_birth',
        'bride_country',
        'bride_telephone',
        'bride_email',
        'bride_tribe',
        'bride_district',
        'bride_county',
        'bride_sub_county',
        'bride_parish',
        'bride_village',
        'bride_plot',

        // Groom Parents
        'groomFatherStatus',
        'groom_father_given_name',
        'groom_father_surname',
        'groom_father_nin',
        'groomFatherDistrict',
        'groomFatherTribe',

        'groomMotherStatus',
        'groom_mother_given_name',
        'groom_mother_surname',
        'groomMotherMaidenName',
        'groomMotherNIN',
        'groomMotherDistrict',
        'groomMotherTribe',

        // Bride Parents
        'brideFatherStatus',
        'bride_father_given_name',
        'bride_father_surname',
        'brideFatherNIN',
        'brideFatherDistrict',
        'brideFatherTribe',

        'brideMotherStatus',
        'bride_mother_given_name',
        'bride_mother_surname',
        'brideMotherMaidenName',
        'brideMotherNIN',
        'brideMotherDistrict',
        'brideMotherTribe',

        // Witnesses
        'witness1_surname',
        'witness1_given_name',
        'witness1_nin',
        'witness1_telephone',
        'witness1_address',
        'witness1District',

        'witness2_surname',
        'witness2_given_name',
        'witness2_nin',
        'witness2_telephone',
        'witness2_address',
        'witness2District',

        // Imam
        'imam_name',
        'masjid_name',
        'dowery_type',
        'dowery_specify',
        
        // Photos (paths only)
        'groom_photo_path',
        'bride_photo_path',

        // Lifecycle (set by the status and deletion workflows, not the form)
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'reviewed_by',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function remover()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
