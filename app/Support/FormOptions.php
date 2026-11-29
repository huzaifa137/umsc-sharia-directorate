<?php

namespace App\Support;

/**
 * Shared option lists for the <x-form.*> components.
 */
class FormOptions
{
    public static function tribes(): array
    {
        return [
            'Acholi',
            'Aliba',
            'Alur',
            'Aringa',
            'Baamba',
            'Babukusu',
            'Babwisi',
            'Bafumbira',
            'Baganda',
            'Bagisu',
            'Bagungu',
            'Bagwe (Samia-Bugwe)',
            'Bagwere',
            'Bahehe',
            'Bahororo',
            'Bakenyi',
            'Bakiga',
            'Bakonzo',
            'Banyabindi',
            'Banyabutumbi',
            'Banyankore',
            'Banyara',
            'Banyaruguru',
            'Banyole',
            'Banyoro',
            'Baruli',
            'Barundi',
            'Basamia',
            'Basimba',
            'Basoga',
            'Basongora',
            'Batagwenda',
            'Batoro',
            'Batuku',
            'Batwa',
            'Chope',
            'Dodoth',
            'Ethur (Acholi-Labwor)',
            'Gimara',
            'Ik (Teuso)',
            'Iteso',
            'Jie',
            'Jonam',
            'Jopadhola',
            'Kakwa',
            'Karimojong',
            'Kebu (Okebu)',
            'Kuku',
            'Kumam',
            'Langi',
            'Lendu',
            'Lugbara',
            'Madi',
            'Mening',
            'Mvuba',
            'Napore',
            'Ngikutio',
            'Nubi',
            'Nyangia',
            'Pokot',
            'Reli',
            'Sabiny',
            'Shana',
            'So (Tepeth)',
            'Vonoma',
        ];
    }

    /**
     * Identity documents a non-Ugandan spouse can give instead of a Ugandan NIN.
     * 'other' makes the form ask for the document's name as well.
     */
    public static function foreignIdTypes(): array
    {
        return [
            'passport' => 'Passport',
            'refugee_id' => 'Refugee ID',
            'residence_permit' => 'Residence / alien permit',
            'other' => 'Other',
        ];
    }

    /* ---------------------------------------------------------------------
     * Divorce register
     * ------------------------------------------------------------------- */

    /** How the marriage is being dissolved. Keys are stored; talaq/khul/faskh match older records. */
    public static function divorceTypes(): array
    {
        return [
            'talaq' => 'Talaq (pronounced by the husband)',
            'khul' => 'Khul\' (wife-initiated, with compensation)',
            'mubarat' => 'Mubarat (mutual agreement)',
            'faskh' => 'Faskh (judicial dissolution by the Qadhi)',
        ];
    }

    public static function divorceInitiators(): array
    {
        return ['husband' => 'Husband', 'wife' => 'Wife', 'mutual' => 'Both spouses (mutual)', 'court' => 'Court / Qadhi'];
    }

    public static function talaqCounts(): array
    {
        return [
            '1' => 'First talaq (revocable during iddah)',
            '2' => 'Second talaq (revocable during iddah)',
            '3' => 'Third talaq (final, irrevocable)',
        ];
    }

    /** Recognised grounds for a judicial dissolution (faskh). */
    public static function faskhGrounds(): array
    {
        return [
            'non_maintenance' => 'Failure to provide maintenance (nafaqa)',
            'desertion' => 'Desertion / prolonged absence',
            'cruelty' => 'Cruelty or harm (darar)',
            'defect' => 'Serious defect or illness',
            'imprisonment' => 'Long imprisonment',
            'other' => 'Other ground (explain in the reason)',
        ];
    }

    public static function yesNo(): array
    {
        return ['Yes' => 'Yes', 'No' => 'No'];
    }

    public static function pregnancyStatus(): array
    {
        return ['no' => 'No', 'yes' => 'Yes (iddah lasts until delivery)', 'unknown' => 'Not known yet'];
    }

    public static function mahrStatus(): array
    {
        return [
            'fully_paid' => 'Paid in full',
            'partly_paid' => 'Partly paid, balance outstanding',
            'unpaid' => 'Not paid',
            'waived' => 'Waived by the wife',
        ];
    }

    public static function custodyOptions(): array
    {
        return [
            'Mother' => 'Mother',
            'Father' => 'Father',
            'Shared' => 'Shared between both parents',
            'Guardian' => 'Another guardian / relative',
        ];
    }

    public static function divorceStatusLabels(): array
    {
        return [
            'submitted' => 'Submitted, awaiting review',
            'accomplished' => 'Finalised',
            'rejected' => 'Rejected',
        ];
    }

    /* ---------------------------------------------------------------------
     * Inheritance register
     * Keys are what is stored. The lower-case keys match records saved by
     * the original form, so existing applications keep displaying correctly.
     * ------------------------------------------------------------------- */

    public static function genders(): array
    {
        return ['male' => 'Male', 'female' => 'Female'];
    }

    public static function maritalStatuses(): array
    {
        return ['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed'];
    }

    /** Lower-case yes / no, as the inheritance tables have always stored them. */
    public static function yesNoLower(): array
    {
        return ['yes' => 'Yes', 'no' => 'No'];
    }

    /** Who is applying on behalf of the estate. */
    public static function applicantRelationships(): array
    {
        return [
            'spouse' => 'Spouse',
            'child' => 'Child',
            'parent' => 'Parent',
            'sibling' => 'Sibling',
            'grandchild' => 'Grandchild',
            'other_relative' => 'Other relative',
            'executor' => 'Executor named in the will',
            'administrator' => 'Administrator appointed by court',
            'guardian' => 'Guardian of a minor heir',
        ];
    }

    public static function propertyTypes(): array
    {
        return [
            'land' => 'Land',
            'house' => 'House / apartment',
            'commercial' => 'Commercial building',
            'agricultural' => 'Agricultural land',
            'vehicle' => 'Vehicle',
            'bank_account' => 'Bank account',
            'investment' => 'Investments / shares',
            'business' => 'Business / trading stock',
            'jewelry' => 'Gold and jewellery',
            'livestock' => 'Livestock',
            'household' => 'Household goods',
            'other' => 'Other',
        ];
    }

    /** Relationship of a named heir to the deceased. */
    public static function heirRelationships(): array
    {
        return [
            'wife' => 'Wife',
            'husband' => 'Husband',
            'son' => 'Son',
            'daughter' => 'Daughter',
            'father' => 'Father',
            'mother' => 'Mother',
            'full_brother' => 'Full brother',
            'full_sister' => 'Full sister',
            'paternal_brother' => 'Paternal brother (same father)',
            'paternal_sister' => 'Paternal sister (same father)',
            'uterine_brother' => 'Maternal brother (same mother)',
            'uterine_sister' => 'Maternal sister (same mother)',
            'grandson' => 'Grandson (through a son)',
            'granddaughter' => 'Granddaughter (through a son)',
            'paternal_grandfather' => 'Paternal grandfather',
            'grandmother' => 'Grandmother',
            'other' => 'Other relative',
        ];
    }

    public static function inheritanceStatusLabels(): array
    {
        return [
            'submitted' => 'Submitted, awaiting review',
            'accomplished' => 'Finalised',
            'rejected' => 'Rejected',
        ];
    }

    /** What the Qadhi / court has said about the estate, if anything. */
    public static function courtOrders(): array
    {
        return [
            'none' => 'No court involvement',
            'letters' => 'Letters of administration granted',
            'probate' => 'Probate granted',
            'pending' => 'Case pending in court',
        ];
    }

    /* ---------------------------------------------------------------------
     * Converts register
     * ------------------------------------------------------------------- */

    /** The faith the person leaves. 'none' covers someone who held no religion. */
    public static function formerReligions(): array
    {
        return [
            'Christianity' => 'Christianity',
            'Traditional African religion' => 'Traditional African religion',
            'Hinduism' => 'Hinduism',
            'Buddhism' => 'Buddhism',
            'Bahai' => "Baha'i",
            'Judaism' => 'Judaism',
            'No religion' => 'No religion / atheist',
        ];
    }

    /** Offered when the former religion is Christianity (any other answer is typed in). */
    public static function formerDenominations(): array
    {
        return [
            'Catholic' => 'Catholic',
            'Anglican (Church of Uganda)' => 'Anglican (Church of Uganda)',
            'Pentecostal / Born again' => 'Pentecostal / Born again',
            'Seventh-day Adventist' => 'Seventh-day Adventist',
            'Orthodox' => 'Orthodox',
            'Jehovah\'s Witness' => "Jehovah's Witness",
        ];
    }

    /** Who stands with the convert. */
    public static function sponsorRelationships(): array
    {
        return [
            'imam' => 'Imam / Sheikh',
            'teacher' => 'Teacher / Daayi',
            'relative' => 'Relative',
            'friend' => 'Friend / colleague',
            'spouse' => 'Spouse or fiance(e)',
            'other' => 'Other',
        ];
    }

    /** Who gave consent for a convert under 18. */
    public static function consentRelationships(): array
    {
        return [
            'father' => 'Father',
            'mother' => 'Mother',
            'guardian' => 'Legal guardian',
            'other' => 'Other relative',
        ];
    }

    public static function familyAwareness(): array
    {
        return ['yes' => 'Yes, the family knows', 'partly' => 'Some of the family know', 'no' => 'No, not yet'];
    }

    /** Help the new Muslim may need in the first months. 'none' is a real answer. */
    public static function convertSupportNeeds(): array
    {
        return [
            'none' => 'None for now',
            'education' => 'Learning the basics of Islam',
            'quran' => 'Learning to read the Qur\'an',
            'mentor' => 'A mentor / sponsor',
            'family' => 'Support with the family',
            'accommodation' => 'Safe accommodation',
            'livelihood' => 'Livelihood / work support',
            'legal' => 'Legal advice',
        ];
    }

    public static function convertStatusLabels(): array
    {
        return [
            'submitted' => 'Submitted, awaiting review',
            'accomplished' => 'Certified',
            'rejected' => 'Rejected',
        ];
    }

    /* ---------------------------------------------------------------------
     * Guardianship register
     * Keys are what is stored; they match the values the original form saved,
     * so existing records keep displaying correctly.
     * ------------------------------------------------------------------- */

    public static function wardTypes(): array
    {
        return [
            'orphan' => 'Orphan (yatim: the father has died)',
            'abandoned' => 'Abandoned or without a known family',
            'special_needs' => 'Child with special needs',
            'normal' => 'Child in a family needing a formal guardian',
        ];
    }

    public static function guardianshipTypes(): array
    {
        return [
            'minor' => 'Guardianship of a minor',
            'incapacitated' => 'Incapacitated person (any age)',
            'testamentary' => 'Appointed by a will (wasiyya)',
            'emergency' => 'Emergency / temporary guardianship',
        ];
    }

    public static function parentStatuses(): array
    {
        return ['alive' => 'Alive', 'deceased' => 'Deceased', 'unknown' => 'Whereabouts unknown', 'incapacitated' => 'Incapacitated'];
    }

    public static function educationLevels(): array
    {
        return [
            'none' => 'Not in school',
            'nursery' => 'Nursery',
            'primary' => 'Primary',
            'secondary' => 'Secondary',
            'vocational' => 'Vocational',
            'university' => 'University',
        ];
    }

    public static function guardianRelationships(): array
    {
        return ['father' => 'Father', 'mother' => 'Mother', 'relative' => 'Another relative', 'other' => 'Not related (a trusted person)'];
    }

    public static function guardianshipDurations(): array
    {
        return [
            'until_majority' => 'Until the ward reaches 18',
            'specific_period' => 'For a fixed period',
            'indefinite' => 'Indefinite (an incapacitated adult)',
        ];
    }

    public static function reportingFrequencies(): array
    {
        return ['monthly' => 'Monthly', 'quarterly' => 'Every three months', 'annually' => 'Once a year', 'none' => 'No reporting required'];
    }

    public static function guardianshipPowers(): array
    {
        return [
            'custody' => 'Custody and daily care (hadana)',
            'education' => 'Decisions about schooling',
            'healthcare' => 'Consent to medical treatment',
            'property' => 'Managing the ward\'s property (wilayat al-mal)',
            'marriage' => 'Acting as wali in the ward\'s marriage',
            'travel' => 'Travel and passport applications',
            'legal' => 'Representing the ward before officials and courts',
            'religious' => 'Religious upbringing',
        ];
    }

    public static function familyConsent(): array
    {
        return [
            'yes' => 'Yes, the family agrees',
            'no' => 'No, there is disagreement',
            'not_applicable' => 'Not applicable (no family can be reached)',
        ];
    }

    public static function guardianMaritalStatuses(): array
    {
        return ['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed'];
    }

    public static function guardianshipStatusLabels(): array
    {
        return [
            'submitted' => 'Submitted, awaiting review',
            'accomplished' => 'Approved',
            'active' => 'Approved (active)',
            'rejected' => 'Rejected',
        ];
    }

    /* ---------------------------------------------------------------------
     * Consultancy register
     * Keys are what is stored; consultationTypes() matches the original ENUM,
     * so existing records keep displaying correctly.
     * ------------------------------------------------------------------- */

    public static function consultationTypes(): array
    {
        return [
            'business' => 'Business & Commerce',
            'family' => 'Family Matters',
            'financial' => 'Financial & Banking',
            'property' => 'Property & Real Estate',
            'employment' => 'Employment & Labour',
            'educational' => 'Educational',
            'health' => 'Health & Medical',
            'social' => 'Social Issues',
            'religious' => 'Religious Matters',
            'other' => 'Other',
        ];
    }

    /** Icon for each consultation type on the card picker and the lists. */
    public static function consultationTypeIcons(): array
    {
        return [
            'business' => 'bx-store', 'family' => 'bx-home-heart', 'financial' => 'bx-wallet', 'property' => 'bx-buildings',
            'employment' => 'bx-briefcase', 'educational' => 'bx-book-open', 'health' => 'bx-plus-medical',
            'social' => 'bx-group', 'religious' => 'bx-moon', 'other' => 'bx-dots-horizontal-rounded',
        ];
    }

    public static function consultationCapacities(): array
    {
        return ['self' => 'For myself', 'on_behalf' => 'On behalf of someone else'];
    }

    public static function consultationModes(): array
    {
        return [
            'in_person' => 'Meet in person',
            'phone' => 'Telephone call',
            'video' => 'Video call',
            'written' => 'Written reply only',
        ];
    }

    public static function consultationUrgencies(): array
    {
        return [
            'normal' => 'Normal (a reply within two weeks)',
            'urgent' => 'Urgent (within the next few days)',
            'emergency' => 'Emergency (a decision is needed today)',
        ];
    }

    public static function consultationReferrals(): array
    {
        return [
            'self' => 'I came on my own',
            'imam' => 'My Imam / masjid',
            'family' => 'Family or a friend',
            'court' => 'A court or Qadhi',
            'office' => 'Another office or organisation',
            'other' => 'Other',
        ];
    }

    public static function consultancyStatusLabels(): array
    {
        return [
            'submitted' => 'Submitted, awaiting review',
            'under_review' => 'Under review',
            'reviewed' => 'Reviewed, awaiting signature',
            'approved' => 'Approved and signed',
            'accomplished' => 'Completed',
            'rejected' => 'Rejected',
        ];
    }
}
