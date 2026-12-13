<?php
// app/Models/ConsultancyApplication.php

namespace App\Models;

use App\Support\FormOptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultancyApplication extends Model
{
    use SoftDeletes;

    protected $fillable = [
        // Application
        'application_id',
        'created_by',
        'officer_district',
        'officer_county',
        'officer_region',

        // Applicant
        'applicant_name',
        'applicant_gender',
        'applicant_country',
        'applicant_id_type',
        'applicant_id_type_other',
        'applicant_nin',
        'applicant_phone',
        'applicant_email',
        'applicant_occupation',
        'applicant_address',
        'applicant_district',
        'applicant_municipality',
        'applicant_sub_county',
        'applicant_parish',
        'applicant_village',

        // Who is asking
        'capacity',
        'on_behalf_name',
        'on_behalf_relationship',

        // The matter
        'consultation_type',
        'consultation_type_other',
        'subject',
        'description',
        'background_info',
        'urgency',
        'consultation_mode',
        'preferred_date',
        'other_party_involved',
        'other_party_details',
        'referral_source',
        'referral_detail',
        'mosque_name',

        // Documents
        'attachment_path',
        'id_document_path',

        // Response / ruling
        'islamic_guidance',
        'recommendation',
        'conditions',
        'restrictions',
        'quran_reference',
        'hadith_reference',
        'scholar_reference',
        'follow_up_date',

        // Lifecycle (set by the system, never by the form)
        'reviewed_at',
        'reviewed_by',
        'signed_at',
        'signed_by',
        'signature_path',
        'official_stamp_path',
        'status',
        'rejected_at',
        'rejection_reason',
        'deleted_by',
        'deletion_reason',
    ];

    protected $casts = [
        'preferred_date' => 'date:Y-m-d',
        'follow_up_date' => 'date:Y-m-d',
        'reviewed_at' => 'datetime',
        'signed_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /** Statuses in which a request is still being worked on. */
    public const OPEN_STATUSES = ['submitted', 'under_review', 'reviewed'];

    /** Statuses in which guidance has been issued. */
    public const ISSUED_STATUSES = ['approved', 'accomplished'];

    /** Every stored file; the edit form may only replace these through its upload fields. */
    public const FILE_FIELDS = ['attachment_path', 'id_document_path'];

    /** Fields the form may never set (identity, ownership, workflow, the reviewer's answer, stored files). */
    public const PROTECTED_FIELDS = [
        'payment_reference',
        '_token', '_method', 'id', 'application_id', 'status', 'created_by',
        'officer_region', 'officer_district', 'officer_county', 'created_at', 'updated_at',
        'deleted_at', 'deleted_by', 'deletion_reason', 'rejected_at', 'rejection_reason',
        'reviewed_at', 'reviewed_by', 'signed_at', 'signed_by', 'signature_path', 'official_stamp_path',
        'islamic_guidance', 'recommendation', 'conditions', 'restrictions',
        'quran_reference', 'hadith_reference', 'scholar_reference', 'follow_up_date',
        'attachment', 'id_document', 'attachment_path', 'id_document_path',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function signatory()
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function remover()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isIssued(): bool
    {
        return in_array($this->status, self::ISSUED_STATUSES, true);
    }

    public function getConsultationTypeLabelAttribute(): string
    {
        return FormOptions::consultationTypes()[$this->consultation_type] ?? (string) $this->consultation_type;
    }

    public function getStatusLabelAttribute(): string
    {
        $labels = [
            'submitted' => 'Submitted',
            'under_review' => 'Under Review',
            'reviewed' => 'Reviewed',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'accomplished' => 'Accomplished',
        ];

        return $labels[$this->status] ?? (string) $this->status;
    }

    public function getStatusColorAttribute(): string
    {
        $colors = [
            'submitted' => '#1565C0',
            'under_review' => '#E65100',
            'reviewed' => '#6A1B9A',
            'approved' => '#2E7D32',
            'rejected' => '#C62828',
            'accomplished' => '#37474F',
        ];

        return $colors[$this->status] ?? '#6c757d';
    }

    /** What the global search looks in: reference, applicant, contact, subject and type. */
    public static function searchKeywords(self $a): string
    {
        return implode(' ', array_filter([
            $a->application_id, $a->applicant_name, $a->applicant_phone, $a->applicant_email, $a->applicant_nin,
            $a->on_behalf_name, $a->subject, $a->consultation_type_label, $a->consultation_type_other,
            $a->mosque_name, $a->applicant_district,
        ]));
    }

    public static function generateApplicationId(): string
    {
        do {
            $id = 'CON-' . now()->format('dmy') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (static::withTrashed()->where('application_id', $id)->exists());

        return $id;
    }
}
