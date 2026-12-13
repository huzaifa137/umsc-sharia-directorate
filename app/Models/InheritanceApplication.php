<?php

namespace App\Models;

use App\Models\Concerns\HasApprovalWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InheritanceApplication extends Model
{
    use SoftDeletes, HasApprovalWorkflow;

    protected $fillable = [
        'application_id',
        'status',
        'created_by',
        'officer_region',
        'officer_district',
        'officer_county',

        // The deceased
        'deceased_name',
        'gender',
        'date_of_birth',
        'date_of_death',
        'place_of_death',
        'cause_of_death',
        'deceased_nin',
        'deceased_country',
        'deceased_id_type',
        'deceased_id_type_other',
        'tribe',
        'marital_status',
        'occupation',
        'last_residence',
        'residence_district',
        'residence_municipality',
        'residence_sub_county',
        'residence_parish',
        'residence_village',
        'death_certificate_number',
        'burial_place',
        'burial_date',

        // Link to the marriage
        'nikah_application_id',
        'nikah_reference',

        // Applicant
        'applicant_name',
        'relationship',
        'applicant_nin',
        'applicant_phone',
        'applicant_email',
        'applicant_address',

        // Estate
        'total_estate_value',
        'outstanding_debts',
        'funeral_expenses',
        'unpaid_zakat',
        'other_liabilities',
        'debts_owed_to_estate',

        // Will, court, disputes
        'has_will',
        'will_value',
        'will_beneficiary',
        'will_notes',
        'court_order',
        'court_reference',
        'dispute_status',
        'dispute_notes',

        // Documents
        'death_certificate_path',
        'will_document_path',
        'family_tree_path',
        'lc1_letter_path',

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
        'date_of_death' => 'date:Y-m-d',
        'burial_date' => 'date:Y-m-d',
        'total_estate_value' => 'float',
        'outstanding_debts' => 'float',
        'funeral_expenses' => 'float',
        'unpaid_zakat' => 'float',
        'other_liabilities' => 'float',
        'debts_owed_to_estate' => 'float',
        'will_value' => 'float',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /** Fields the form may never set (identity, ownership, workflow, stored files). */
    public const PROTECTED_FIELDS = [
        'payment_reference',
        '_token', '_method', 'id', 'application_id', 'status', 'created_by',
        'officer_region', 'officer_district', 'officer_county', 'created_at', 'updated_at',
        'deleted_at', 'deleted_by', 'deletion_reason', 'approved_at', 'rejected_at',
        'rejection_reason', 'reviewed_by', 'nikah_application_id', 'total_estate_value',
        'death_certificate_path', 'will_document_path', 'family_tree_path', 'lc1_letter_path',
    ];

    /** Uploaded documents: form input name => [column, storage folder]. */
    public const DOCUMENTS = [
        'death_certificate' => ['death_certificate_path', 'inheritance/death_certificates'],
        'will_document' => ['will_document_path', 'inheritance/wills'],
        'family_tree' => ['family_tree_path', 'inheritance/family_trees'],
        'lc1_letter' => ['lc1_letter_path', 'inheritance/lc1_letters'],
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function remover()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function nikah()
    {
        return $this->belongsTo(NikkahApplication::class, 'nikah_application_id');
    }

    public function properties()
    {
        return $this->hasMany(InheritanceProperty::class);
    }

    public function heirs()
    {
        return $this->hasOne(InheritanceHeir::class);
    }

    public function members()
    {
        return $this->hasMany(InheritanceHeirMember::class)->orderBy('id');
    }

    /** Title shown in global search and certificate lists. */
    public function searchTitle(): string
    {
        return 'Inheritance Application - ' . trim((string) $this->deceased_name);
    }

    /** Everything an officer might type to find this estate again. Never includes documents. */
    public function searchKeywords(): string
    {
        return implode(' ', array_filter([
            $this->application_id, $this->nikah_reference, $this->court_reference, $this->death_certificate_number,
            $this->deceased_name, $this->deceased_nin, $this->place_of_death, $this->last_residence,
            $this->residence_district, $this->residence_village,
            $this->applicant_name, $this->applicant_nin, $this->applicant_phone, $this->applicant_email,
        ]));
    }

    /** Stored files that belong to this record (used when the record is erased for good). */
    public function documentPaths(): array
    {
        return array_values(array_filter(array_map(
            fn ($spec) => $this->{$spec[0]},
            array_values(self::DOCUMENTS)
        )));
    }

    public function verification()
    {
        return $this->hasOne(InheritanceVerification::class);
    }
}
