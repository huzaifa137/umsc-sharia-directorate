<?php

namespace App\Services;

use App\Models\ConvertApplication;
use App\Models\DivorceApplication;
use App\Models\GuardianshipApplication;
use App\Models\InheritanceApplication;
use App\Models\NikkahApplication;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Describes how each module's record is laid out on the shared record page
 * (/records/{module}/{id}). Nothing here touches the database schema: it only
 * maps existing columns to labelled sections.
 *
 * Field shape: [label, column | [columns], type?, separator?]
 * Types: text (default), date, dmy, phone, nin, yesno, money, long, address, chips
 */
class RecordSchema
{
    public const MODULES = ['nikah', 'divorce', 'inheritance', 'guardianship', 'convert'];

    public static function has(string $module): bool
    {
        return in_array($module, self::MODULES, true);
    }

    public static function for(string $module): array
    {
        return match ($module) {
            'nikah' => self::nikah(),
            'divorce' => self::divorce(),
            'inheritance' => self::inheritance(),
            'guardianship' => self::guardianship(),
            'convert' => self::convert(),
        };
    }

    /* ------------------------------------------------------------------
     * Module definitions
     * ------------------------------------------------------------------ */

    private static function nikah(): array
    {
        $person = fn (string $p, string $nin, string $phone) => [
            ['Full name', [$p . '_given_name', $p . '_surname'], 'text', ' '],
            ['National ID (NIN)', $nin, 'nin'],
            ['Date of birth', [$p . '_day_date_of_birth', $p . '_month_date_of_birth', $p . '_year_date_of_birth'], 'dmy'],
            ['Telephone', $phone, 'phone'],
            ['Email', $p . '_email'],
            ['Tribe', $p . '_tribe'],
            ['Country', $p . '_country'],
            ['Residence', [$p . '_village', $p . '_parish', $p . '_sub_county', $p . '_county', $p . '_district'], 'address'],
            ['Plot', $p . '_plot'],
        ];

        $parent = fn (string $statusCol, string $given, string $sur, string $nin, string $district, ?string $extra = null, string $extraLabel = '') => array_values(array_filter([
            ['Status', $statusCol],
            ['Name', [$given, $sur], 'text', ' '],
            $extra ? [$extraLabel, $extra] : null,
            ['National ID (NIN)', $nin, 'nin'],
            ['District', $district],
        ]));

        $witness = fn (int $n) => [
            ['Full name', ["witness{$n}_given_name", "witness{$n}_surname"], 'text', ' '],
            ['National ID (NIN)', "witness{$n}_nin", 'nin'],
            ['Telephone', "witness{$n}_telephone", 'phone'],
            ['Address', "witness{$n}_address"],
            ['District', "witness{$n}District"],
        ];

        return [
            'label' => 'Nikah',
            'noun' => 'Marriage registration',
            'icon' => 'bx-heart',
            'model' => NikkahApplication::class,
            'permission' => 'nikah',
            'list' => 'nikah-status-applications/0',
            'dashboard' => 'nikah-dashboard',
            'certificate' => 'nikah',
            'status' => [
                'url' => '/applications/{id}/update-status',
                'options' => ['submitted' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'],
                'done' => ['approved'],
            ],
            'title' => fn ($r) => self::pair(
                self::join($r->groom_given_name, $r->groom_surname),
                self::join($r->bride_given_name, $r->bride_surname)
            ),
            'facts' => fn ($r) => [
                ['Groom', self::join($r->groom_given_name, $r->groom_surname)],
                ['Bride', self::join($r->bride_given_name, $r->bride_surname)],
                ['Imam', $r->imam_name],
                ['Masjid', $r->masjid_name ?? null],
            ],
            'sections' => [
                ['id' => 'groom', 'title' => 'Groom', 'fields' => $person('groom', 'groomNIN', 'groom_telephone')],
                ['id' => 'bride', 'title' => 'Bride', 'fields' => $person('bride', 'brideNIN', 'bride_telephone')],
                ['id' => 'groom-family', 'title' => "Groom's parents", 'groups' => [
                    ['Father', $parent('groomFatherStatus', 'groom_father_given_name', 'groom_father_surname', 'groom_father_nin', 'groomFatherDistrict', 'groomFatherTribe', 'Tribe')],
                    ['Mother', $parent('groomMotherStatus', 'groom_mother_given_name', 'groom_mother_surname', 'groomMotherNIN', 'groomMotherDistrict', 'groomMotherTribe', 'Tribe')],
                ]],
                ['id' => 'bride-family', 'title' => "Bride's parents", 'groups' => [
                    ['Father', $parent('brideFatherStatus', 'bride_father_given_name', 'bride_father_surname', 'brideFatherNIN', 'brideFatherDistrict', 'brideFatherTribe', 'Tribe')],
                    ['Mother', $parent('brideMotherStatus', 'bride_mother_given_name', 'bride_mother_surname', 'brideMotherNIN', 'brideMotherDistrict', 'brideMotherTribe', 'Tribe')],
                ]],
                ['id' => 'witnesses', 'title' => 'Witnesses', 'groups' => [
                    ['First witness', $witness(1)],
                    ['Second witness', $witness(2)],
                ]],
                ['id' => 'solemnisation', 'title' => 'Solemnisation and dowry', 'fields' => [
                    ['Officiating Imam', 'imam_name'],
                    ['Masjid', 'masjid_name'],
                    ['Dowry type', 'dowery_type'],
                    ['Dowry details', 'dowery_specify', 'long'],
                ]],
            ],
            'files' => [
                ['Groom photo', 'groom_photo_path', 'image'],
                ['Bride photo', 'bride_photo_path', 'image'],
            ],
        ];
    }

    private static function divorce(): array
    {
        $spouse = fn (string $p) => [
            ['Full name', [$p . '_given_name', $p . '_surname'], 'text', ' '],
            ['National ID (NIN)', $p . '_nin', 'nin'],
            ['Telephone', $p . '_phone', 'phone'],
            ['Email', $p . '_email'],
            ['Tribe', $p . '_tribe'],
            ['Country', $p . '_country'],
            ['ID document', [$p . '_id_type', $p . '_id_type_other'], 'headline', ' '],
            ['Residence', [$p . '_village', $p . '_parish', $p . '_sub_county', $p . '_municipality', $p . '_district'], 'address'],
            ['Plot number', $p . '_plot_number'],
        ];
        $witness = fn (string $p) => [
            ['Full name', [$p . '_given_name', $p . '_surname'], 'text', ' '],
            ['National ID (NIN)', $p . '_nin', 'nin'],
            ['Telephone', $p . '_phone', 'phone'],
            ['Address', $p . '_address'],
        ];

        return [
            'label' => 'Divorce',
            'noun' => 'Divorce registration',
            'icon' => 'bx-unlink',
            'model' => DivorceApplication::class,
            'permission' => 'divorce',
            'list' => 'divorce-status-applications/0',
            'dashboard' => 'divorce-dashboard',
            'certificate' => 'divorce',
            'edit' => 'divorce/{id}/edit',
            'status' => [
                'url' => '/divorce-status-update/{id}',
                'options' => ['submitted' => 'Pending', 'accomplished' => 'Accomplished', 'rejected' => 'Rejected'],
                'done' => ['accomplished'],
            ],
            'title' => fn ($r) => self::pair(
                self::join($r->groom_given_name, $r->groom_surname),
                self::join($r->bride_given_name, $r->bride_surname)
            ),
            'facts' => fn ($r) => [
                ['Husband', self::join($r->groom_given_name, $r->groom_surname)],
                ['Wife', self::join($r->bride_given_name, $r->bride_surname)],
                ['Type', $r->divorce_type ? Str::headline($r->divorce_type) : null],
                ['Marriage', $r->nikah_reference],
                ['Divorced on', $r->divorce_date ? $r->divorce_date->format('j F Y') : null],
                ['Imam', $r->imam_name],
            ],
            'sections' => [
                ['id' => 'husband', 'title' => 'Husband', 'fields' => $spouse('groom')],
                ['id' => 'wife', 'title' => 'Wife', 'fields' => $spouse('bride')],
                ['id' => 'marriage', 'title' => 'Marriage dissolved', 'fields' => [
                    ['Nikah reference', 'nikah_reference'],
                    ['Date of the marriage', 'marriage_date', 'date'],
                    ['Date of the divorce', 'divorce_date', 'date'],
                ]],
                ['id' => 'divorce', 'title' => 'Divorce details', 'fields' => [
                    ['Type of divorce', 'divorce_type', 'headline'],
                    ['Talaq count', 'talaq_count'],
                    ["Khul' compensation", 'khul_compensation', 'money'],
                    ['Ground for faskh', 'faskh_ground', 'headline'],
                    ['Initiated by', 'divorce_initiated_by', 'headline'],
                    ['Place', 'divorce_place'],
                    ['Reason', 'divorce_reason', 'long'],
                ]],
                ['id' => 'iddah', 'title' => 'Reconciliation and iddah', 'fields' => [
                    ['Reconciliation attempted', 'reconciliation_attempted', 'yesno'],
                    ['Reconciliation details', 'reconciliation_details', 'long'],
                    ['Wife pregnant', 'wife_pregnant', 'headline'],
                    ['Iddah ends', 'iddah_end_date', 'date'],
                ]],
                ['id' => 'children', 'title' => 'Children and settlement', 'fields' => [
                    ['Children involved', 'children_involved', 'yesno'],
                    ['Number of children', 'num_children'],
                    ['Custody arrangement', 'custody_arrangement', 'long'],
                    ['Child maintenance', 'child_maintenance', 'long'],
                    ['Mahr status', 'mahr_status', 'headline'],
                    ['Mahr notes', 'mahr_notes', 'long'],
                ]],
                ['id' => 'witnesses', 'title' => 'Witnesses', 'groups' => [
                    ['First witness', $witness('w1')],
                    ['Second witness', $witness('w2')],
                ]],
                ['id' => 'verification', 'title' => 'Verification', 'fields' => [
                    ['Imam', 'imam_name'],
                    ['Imam registration', 'imam_reg'],
                    ['Qadhi area', 'qadhi_area'],
                    ['Mosque', 'mosque_name'],
                ]],
            ],
            'files' => [
                ['Husband photo', 'groom_photo_path', 'image'],
                ['Wife photo', 'bride_photo_path', 'image'],
            ],
        ];
    }

    private static function inheritance(): array
    {
        return [
            'label' => 'Inheritance',
            'noun' => 'Estate and inheritance',
            'icon' => 'bx-pie-chart-alt',
            'model' => InheritanceApplication::class,
            'permission' => 'inheritance',
            'list' => 'inheritance-status-applications/0',
            'dashboard' => 'inheritance-dashboard',
            'certificate' => 'inheritance',
            'edit' => 'inheritance/{id}/edit',
            'with' => ['properties', 'heirs', 'members', 'verification'],
            'status' => [
                'url' => '/inheritance-status-update/{id}',
                'options' => ['submitted' => 'Pending', 'accomplished' => 'Accomplished', 'rejected' => 'Rejected'],
                'done' => ['accomplished'],
            ],
            'title' => fn ($r) => $r->deceased_name ? 'Estate of ' . $r->deceased_name : '',
            'facts' => fn ($r) => [
                ['Deceased', $r->deceased_name],
                ['Date of death', self::date($r->date_of_death)],
                ['Applicant', $r->applicant_name],
                ['Marriage', $r->nikah_reference],
                ['Estate value', self::money($r->total_estate_value)],
            ],
            'sections' => [
                ['id' => 'deceased', 'title' => 'The deceased', 'fields' => [
                    ['Full name', 'deceased_name'],
                    ['National ID (NIN)', 'deceased_nin', 'nin'],
                    ['ID document', 'deceased_id_type', 'headline'],
                    ['Nationality', 'deceased_country'],
                    ['Gender', 'gender', 'headline'],
                    ['Date of birth', 'date_of_birth', 'date'],
                    ['Tribe', 'tribe'],
                    ['Marital status', 'marital_status', 'headline'],
                    ['Occupation', 'occupation'],
                    ['Date of death', 'date_of_death', 'date'],
                    ['Place of death', 'place_of_death'],
                    ['Cause of death', 'cause_of_death'],
                    ['Death certificate no.', 'death_certificate_number'],
                    ['Burial place', 'burial_place'],
                    ['Burial date', 'burial_date', 'date'],
                    ['Last residence', ['residence_village', 'residence_parish', 'residence_sub_county', 'residence_municipality', 'residence_district']],
                ]],
                ['id' => 'marriage', 'title' => 'Marriage on record', 'fields' => [
                    ['Nikah reference', 'nikah_reference'],
                ]],
                ['id' => 'applicant', 'title' => 'Applicant', 'fields' => [
                    ['Full name', 'applicant_name'],
                    ['Relationship to the deceased', 'relationship', 'headline'],
                    ['National ID (NIN)', 'applicant_nin', 'nin'],
                    ['Telephone', 'applicant_phone', 'phone'],
                    ['Email', 'applicant_email'],
                    ['Address', 'applicant_address'],
                ]],
                ['id' => 'estate', 'title' => 'Estate and liabilities', 'fields' => [
                    ['Total estate value', 'total_estate_value', 'money'],
                    ['Owed to the estate', 'debts_owed_to_estate', 'money'],
                    ['Funeral expenses', 'funeral_expenses', 'money'],
                    ['Outstanding debts', 'outstanding_debts', 'money'],
                    ['Unpaid zakat', 'unpaid_zakat', 'money'],
                    ['Other liabilities', 'other_liabilities', 'money'],
                ]],
                ['id' => 'properties', 'title' => 'Properties', 'relation' => 'properties', 'columns' => [
                    ['Type', 'type', 'headline'], ['Description', 'description'], ['Location', 'location'],
                    ['Reference', 'reference'], ['Share owned', 'ownership_percent'], ['Value', 'value', 'money'], ['Disputed', 'is_disputed', 'yesno'],
                ]],
                ['id' => 'will', 'title' => 'Will, court and disputes', 'fields' => [
                    ['Has a will', 'has_will', 'yesno'],
                    ['Left by the will', 'will_value', 'money'],
                    ['Will beneficiary', 'will_beneficiary'],
                    ['Will notes', 'will_notes', 'long'],
                    ['Court involvement', 'court_order', 'headline'],
                    ['Court reference', 'court_reference'],
                    ['In dispute', 'dispute_status', 'yesno'],
                    ['Dispute notes', 'dispute_notes', 'long'],
                ]],
                ['id' => 'heirs', 'title' => 'Heirs (head-count)', 'relation' => 'heirs', 'single' => true, 'fields' => [
                    ['Surviving spouses', 'spouse_count'],
                    ['Spouse', 'spouse_name'],
                    ['Spouse NIN', 'spouse_nin', 'nin'],
                    ['Sons', 'sons_count'],
                    ['Daughters', 'daughters_count'],
                    ['Grandsons (through a son)', 'grandsons_count'],
                    ['Granddaughters (through a son)', 'granddaughters_count'],
                    ['Father alive', 'father_alive', 'yesno'],
                    ['Father', 'father_name'],
                    ['Mother alive', 'mother_alive', 'yesno'],
                    ['Mother', 'mother_name'],
                    ['Paternal grandfather alive', 'paternal_grandfather_alive', 'yesno'],
                    ['Paternal grandmother alive', 'paternal_grandmother_alive', 'yesno'],
                    ['Maternal grandmother alive', 'maternal_grandmother_alive', 'yesno'],
                    ['Full brothers', 'full_brothers'],
                    ['Full sisters', 'full_sisters'],
                    ['Paternal brothers', 'paternal_brothers'],
                    ['Paternal sisters', 'paternal_sisters'],
                    ['Maternal brothers', 'uterine_brothers'],
                    ['Maternal sisters', 'uterine_sisters'],
                    ['Pregnant heir', 'pregnant_heir', 'yesno'],
                    ['Minor heirs', 'minor_heirs', 'yesno'],
                    ['Notes', 'heirs_notes', 'long'],
                ]],
                ['id' => 'members', 'title' => 'Named heirs', 'relation' => 'members', 'columns' => [
                    ['Name', 'full_name'], ['Relationship', 'relationship', 'headline'], ['Born', 'date_of_birth', 'date'],
                    ['Guardian', 'guardian_name'], ['Notes', 'notes'],
                ]],
                ['id' => 'verification', 'title' => 'Verification', 'relation' => 'verification', 'single' => true, 'fields' => [
                    ['Imam', 'imam_name'],
                    ['Imam registration', 'imam_reg_number'],
                    ['Mosque', 'mosque_name'],
                    ['Verified on', 'verification_date', 'date'],
                    ['Notes', 'verification_notes', 'long'],
                ]],
            ],
            'files' => [
                ['Death certificate', 'death_certificate_path', 'document'],
                ['Will', 'will_document_path', 'document'],
                ['Family tree', 'family_tree_path', 'document'],
                ['LC1 letter', 'lc1_letter_path', 'document'],
            ],
        ];
    }

    private static function guardianship(): array
    {
        return [
            'label' => 'Guardianship',
            'noun' => 'Guardianship case',
            'icon' => 'bx-shield-quarter',
            'model' => GuardianshipApplication::class,
            'permission' => 'guardianship',
            'list' => 'guardianship-status-applications/0',
            'dashboard' => 'guardianship-dashboard',
            'certificate' => 'guardianship',
            'status' => [
                'url' => '/guardianship-status-update/{id}',
                'options' => ['submitted' => 'Pending', 'accomplished' => 'Approved', 'rejected' => 'Rejected'],
                'done' => ['accomplished', 'active'],
            ],
            'title' => fn ($r) => (string) $r->ward_name,
            'facts' => fn ($r) => [
                ['Ward', $r->ward_name],
                ['Guardian', $r->guardian_name],
                ['Type', $r->guardianship_type ? Str::headline($r->guardianship_type) : null],
                ['Duration', $r->guardianship_duration ? Str::headline($r->guardianship_duration) : null],
                ['Ends on', $r->guardianship_duration === 'indefinite' ? 'No end date' : ($r->expiry_date ? $r->expiry_date->format('j F Y') : null)],
            ],
            'sections' => [
                ['id' => 'ward', 'title' => 'The ward', 'fields' => [
                    ['Full name', 'ward_name'],
                    ['Gender', 'ward_gender', 'headline'],
                    ['Date of birth', 'ward_dob', 'date'],
                    ['Age', 'ward_age'],
                    ['Nationality', 'ward_country'],
                    ['Birth certificate no.', 'birth_certificate_number'],
                    ['Situation of the ward', 'ward_type', 'headline'],
                    ['Type of guardianship', 'guardianship_type', 'headline'],
                    ['Education level', 'ward_education_level', 'headline'],
                    ['Health and care needs', 'health_conditions', 'long'],
                    ['Lives with the guardian', 'lives_with_guardian', 'yesno'],
                    ['Owns property', 'ward_has_property', 'yesno'],
                    ['Property of the ward', 'ward_property_summary', 'long'],
                ]],
                ['id' => 'parents', 'title' => 'Parents', 'groups' => [
                    ['Father', [['Name', 'father_name'], ['Status', 'father_status', 'headline']]],
                    ['Mother', [['Name', 'mother_name'], ['Status', 'mother_status', 'headline']]],
                ]],
                ['id' => 'guardian', 'title' => 'Guardian applicant', 'fields' => [
                    ['Full name', 'guardian_name'],
                    ['Gender', 'guardian_gender', 'headline'],
                    ['Date of birth', 'guardian_dob', 'date'],
                    ['Marital status', 'guardian_marital_status', 'headline'],
                    ['National ID (NIN)', 'guardian_nin', 'nin'],
                    ['ID document', ['guardian_id_type', 'guardian_id_type_other'], 'headline', ' '],
                    ['Nationality', 'guardian_country'],
                    ['Relationship to ward', ['relationship_to_ward', 'relationship_detail'], 'headline', ' - '],
                    ['Telephone', 'guardian_phone', 'phone'],
                    ['Email', 'guardian_email'],
                    ['Occupation', 'guardian_occupation'],
                    ['Tribe', 'guardian_tribe'],
                    ['Residence', ['guardian_village', 'guardian_parish', 'guardian_sub_county', 'guardian_municipality', 'guardian_district'], 'address'],
                    ['Plot number', 'guardian_plot_number'],
                    ['Address (as recorded)', 'guardian_address', 'long'],
                ]],
                ['id' => 'suitability', 'title' => 'Suitability and consent', 'fields' => [
                    ['Criminal record', 'criminal_record', 'headline'],
                    ['Criminal record details', 'criminal_record_details', 'long'],
                    ['Health of the guardian', 'health_status'],
                    ['Previous experience', 'previous_experience', 'long'],
                    ['Religious background', 'religious_background', 'long'],
                    ['Household size', 'household_size'],
                    ['Family consent', 'family_consent', 'headline'],
                    ['Family consent notes', 'family_consent_notes', 'long'],
                    ['Motivation', 'motivation', 'long'],
                ]],
                ['id' => 'basis', 'title' => 'Basis of the appointment', 'fields' => [
                    ['Testator (who made the will)', 'testator_name'],
                    ['Date of the will', 'will_date', 'date'],
                    ['Reason for the emergency', 'emergency_reason', 'long'],
                ]],
                ['id' => 'terms', 'title' => 'Terms of guardianship', 'fields' => [
                    ['Duration', 'guardianship_duration', 'headline'],
                    ['Months (fixed period)', 'duration_months'],
                    ['Ends on', 'expiry_date', 'date'],
                    ['Reporting frequency', 'reporting_frequency', 'headline'],
                    ['Powers granted', 'powers_granted', 'chips'],
                    ['Restrictions', 'restrictions', 'long'],
                ]],
                ['id' => 'verification', 'title' => 'Imam and masjid', 'fields' => [
                    ['Imam / Qadhi', 'imam_name'],
                    ['Imam registration', 'imam_reg_number'],
                    ['Mosque', 'mosque_name'],
                    ['Qadhi area', 'qadhi_area'],
                ]],
                ['id' => 'witnesses', 'title' => 'Witnesses', 'groups' => [
                    ['First witness', [['Name', 'witness1_name'], ['National ID (NIN)', 'witness1_nin', 'nin'], ['Telephone', 'witness1_phone', 'phone'], ['Address', 'witness1_address']]],
                    ['Second witness', [['Name', 'witness2_name'], ['National ID (NIN)', 'witness2_nin', 'nin'], ['Telephone', 'witness2_phone', 'phone'], ['Address', 'witness2_address']]],
                ]],
            ],
            'files' => [
                ['Ward photo', 'ward_photo_path', 'image'],
                ['Guardian photo', 'guardian_photo_path', 'image'],
                ['Birth certificate', 'birth_certificate_path', 'document'],
                ['Death certificate', 'death_certificate_path', 'document'],
                ['Will', 'will_document_path', 'document'],
                ['LC1 letter', 'lc1_letter_path', 'document'],
                ['Court order', 'court_order_path', 'document'],
            ],
        ];
    }

    private static function convert(): array
    {
        $witness = fn (string $p) => [
            ['Full name', [$p . '_given_name', $p . '_surname'], 'text', ' '],
            ['National ID (NIN)', $p . '_nin', 'nin'],
            ['Telephone', $p . '_phone', 'phone'],
            ['Address', $p . '_address'],
        ];

        return [
            'label' => 'Convert',
            'noun' => 'Conversion registration',
            'icon' => 'bx-user-plus',
            'model' => ConvertApplication::class,
            'permission' => 'convert',
            'list' => 'convert-status-applications/0',
            'dashboard' => 'convert-dashboard',
            'certificate' => 'convert',
            'edit' => 'convert/{id}/edit',
            'status' => [
                'url' => '/convert-status-update/{id}',
                'options' => ['submitted' => 'Pending', 'accomplished' => 'Certified', 'rejected' => 'Rejected'],
                'done' => ['accomplished'],
            ],
            'title' => fn ($r) => (string) ($r->new_names ?: $r->former_names),
            'facts' => fn ($r) => [
                ['Former name', $r->former_names],
                ['New name', $r->new_names],
                ['Former religion', $r->former_religion],
                ['Converted on', self::date($r->conversion_date)],
                ['Masjid', $r->mosque_name],
            ],
            'sections' => [
                ['id' => 'person', 'title' => 'The convert', 'fields' => [
                    ['Former name', 'former_names'],
                    ['New name', 'new_names'],
                    ['Gender', 'gender', 'headline'],
                    ['Date of birth', 'date_of_birth', 'date'],
                    ['Marital status', 'marital_status', 'headline'],
                    ['National ID (NIN)', 'nin', 'nin'],
                    ['ID document', ['id_type', 'id_type_other'], 'headline', ' '],
                    ['Nationality', 'country'],
                    ['Tribe', 'tribe'],
                    ['Occupation', 'occupation'],
                    ['Telephone', 'contact', 'phone'],
                    ['Email', 'email'],
                ]],
                ['id' => 'background', 'title' => 'Background and family', 'fields' => [
                    ['Former religion', 'former_religion'],
                    ['Denomination', 'former_denomination'],
                    ['Current residence', 'current_residence'],
                    ['Home address', ['village', 'parish', 'sub_county', 'county', 'district'], 'address'],
                    ['Father', 'father_name'],
                    ['Mother', 'mother_name'],
                    ['Family aware', 'family_aware', 'headline'],
                ]],
                ['id' => 'consent', 'title' => 'Parental consent (under 18)', 'fields' => [
                    ['Given by', 'consent_given_by'],
                    ['Relationship', 'consent_relationship', 'headline'],
                    ['Telephone', 'consent_phone', 'phone'],
                ]],
                ['id' => 'conversion', 'title' => 'The shahada', 'fields' => [
                    ['Date of conversion', 'conversion_date', 'date'],
                    ['Place of conversion', 'conversion_place'],
                    ['Masjid', 'mosque_name'],
                    ['Imam', 'imam_name'],
                    ['Imam registration', 'imam_reg'],
                    ['Reasons', 'conversion_reasons', 'long'],
                    ['Free-will declaration confirmed', 'declaration_agreement', 'yesno'],
                ]],
                ['id' => 'witnesses', 'title' => 'Witnesses', 'groups' => [
                    ['First witness', $witness('w1')],
                    ['Second witness', $witness('w2')],
                ]],
                ['id' => 'guardian', 'title' => 'Sponsor', 'fields' => [
                    ['Name', 'guardian_name'],
                    ['Relationship', 'guardian_relationship', 'headline'],
                    ['Occupation', 'guardian_occupation'],
                    ['Telephone', 'guardian_phone', 'phone'],
                    ['Address', 'guardian_address'],
                    ['Statement', 'guardian_declaration', 'long'],
                ]],
                ['id' => 'support', 'title' => 'Support after conversion', 'fields' => [
                    ['Help needed', 'support_needed', 'headline'],
                    ['Notes', 'support_notes', 'long'],
                ]],
                ['id' => 'verification', 'title' => 'Officer verification', 'fields' => [
                    ['Officer', 'officer_name'],
                    ['Position', 'officer_position'],
                    ['Registration number', 'registration_number'],
                    ['Verified on', 'verification_date', 'date'],
                    ['Remarks', 'officer_remarks', 'long'],
                ]],
            ],
            'files' => [
                ['Photograph', 'photo_path', 'image'],
                ['Signature', 'signature', 'document'],
            ],
        ];
    }

    /* ------------------------------------------------------------------
     * Value formatting
     * ------------------------------------------------------------------ */

    /** Read one field off a record and return ['text' => string|null, 'kind' => type, 'raw' => mixed]. */
    public static function read($record, array $field): array
    {
        [$label, $cols] = $field;
        $type = $field[2] ?? 'text';
        $sep = $field[3] ?? ', ';

        $vals = [];
        foreach ((array) $cols as $c) {
            $v = $record->{$c} ?? null;
            if (is_string($v)) {
                $v = trim($v);
            }
            if ($v !== null && $v !== '' && $v !== []) {
                $vals[] = $v;
            }
        }

        if (!$vals) {
            return ['label' => $label, 'text' => null, 'kind' => $type, 'raw' => null];
        }

        $first = $vals[0];

        $text = match ($type) {
            'date' => self::date($first),
            'dmy' => self::dmy($vals),
            'yesno' => self::yesno($first),
            'money' => self::money($first),
            'headline' => Str::headline((string) $first),
            'chips' => implode(', ', array_map(fn ($v) => Str::headline((string) $v), (array) $first)),
            default => implode($sep, array_map('strval', $vals)),
        };

        return ['label' => $label, 'text' => $text, 'kind' => $type, 'raw' => $first];
    }

    public static function join(...$parts): string
    {
        return trim(implode(' ', array_filter(array_map(fn ($p) => trim((string) $p), $parts))));
    }

    private static function pair(string $a, string $b): string
    {
        return trim($a . ($a && $b ? ' & ' : '') . $b);
    }

    public static function date($v): ?string
    {
        if (!$v) {
            return null;
        }
        try {
            return Carbon::parse($v)->format('d M Y');
        } catch (\Throwable $e) {
            return (string) $v;
        }
    }

    private static function dmy(array $parts): ?string
    {
        // Nikah stores day, month and year in three columns.
        if (count($parts) < 3) {
            return implode(' ', array_map('strval', $parts));
        }
        [$d, $m, $y] = $parts;
        if (is_numeric($m) && (int) $m >= 1 && (int) $m <= 12) {
            $m = Carbon::create(2000, (int) $m, 1)->format('M');
        }

        return trim("{$d} {$m} {$y}");
    }

    private static function yesno($v): string
    {
        if (is_string($v)) {
            $l = strtolower($v);
            if (in_array($l, ['yes', 'y', 'true', '1'], true)) {
                return 'Yes';
            }
            if (in_array($l, ['no', 'n', 'false', '0'], true)) {
                return 'No';
            }

            return Str::headline($v);
        }

        return $v ? 'Yes' : 'No';
    }

    public static function money($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return is_numeric($v) ? 'UGX ' . number_format((float) $v) : (string) $v;
    }
}
