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
}
