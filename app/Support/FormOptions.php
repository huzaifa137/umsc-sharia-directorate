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
}
