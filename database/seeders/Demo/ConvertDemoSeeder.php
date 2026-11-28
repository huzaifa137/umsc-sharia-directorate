<?php

namespace Database\Seeders\Demo;

/**
 * 10 Convert (new Muslim) records: 4 completed, 4 pending, 2 rejected.
 * The convert form carries no photographs, so nothing here needs images.
 */
class ConvertDemoSeeder extends DemoModuleSeeder
{
    protected string $module = 'convert';
    protected string $table = 'convert_applications';

    private const PLAN = [
        ['accomplished', 105], ['accomplished', 80], ['accomplished', 47], ['accomplished', 16],
        ['pending', 17], ['pending', 8], ['pending', 3], ['pending', 1],
        ['rejected', 60], ['rejected', 28],
    ];

    private const FORMER_RELIGION = ['Christianity (Catholic)', 'Christianity (Anglican)', 'Christianity (Pentecostal)', 'Traditional beliefs', 'Christianity (Catholic)'];
    private const OCCUPATION = ['Student', 'Farmer', 'Trader', 'Nurse', 'Mechanic', 'Teacher', 'Driver', 'Tailor'];
    private const REASONS = [
        'After years of reading and speaking with Muslim friends, I became convinced of the message of Islam.',
        'Through my spouse and her family I learned about Islam and chose to embrace it freely.',
        'I found peace in the daily prayers and the teachings of the Qur\'an after attending a public lecture.',
        'A colleague introduced me to Islamic literature and I studied for over a year before deciding.',
    ];

    protected function seedRecords(): int
    {
        $k = $this->kit;

        foreach (self::PLAN as $i => [$status, $days]) {
            $created = $k->daysAgo($days);
            $place = $k->place($i + 9);
            $female = $i % 2 === 1;
            $sur = $k->surname($i, 6);
            $former = ($female ? 'Grace' : 'Peter') . ' ' . $sur;
            $newGiven = $k->given($female ? 'female' : 'male', $i, 10);
            $conversionDate = $created->copy()->subDays($k->int(3, 20))->startOfDay();
            $decided = in_array($status, ['accomplished', 'rejected'], true);
            $id = $k->applicationId('CV-UMSC', $created, $this->table);

            $row = [
                'application_id' => $id,
                'status' => $status,

                'former_names' => $former,
                'former_religion' => $k->at(self::FORMER_RELIGION, $i),
                'date_of_birth' => $created->copy()->subYears($k->int(18, 55))->subDays($k->int(0, 300))->toDateString(),
                'occupation' => $k->at(self::OCCUPATION, $i),
                'current_residence' => "{$place['village']}, {$place['parish']}",
                'contact' => $k->phone(),
                'father_name' => $k->given('male', $i, 12) . ' ' . $sur,
                'mother_name' => $k->given('female', $i, 13) . ' ' . $sur,
                'home_address' => "{$place['village']}, {$place['parish']}, {$place['sub_county']}",
                'county' => $place['county'],
                'district' => $place['district'],

                'new_names' => $newGiven . ' ' . $sur,
                'conversion_date' => $conversionDate->toDateString(),
                'conversion_place' => ucfirst(strtolower($place['district'])) . ' Central Mosque',
                'guardian_name' => 'Sheikh ' . $k->given('male', $i, 9) . ' ' . $k->surname($i, 7),
                'guardian_occupation' => 'Imam',
                'guardian_declaration_date' => $conversionDate->toDateString(),
                'conversion_reasons' => $k->at(self::REASONS, $i),
                'guardian_declaration' => 'I confirm that the applicant embraced Islam willingly, in my presence, and understands the declaration of faith.',
                'declaration_date' => $conversionDate->toDateString(),
                'declaration_agreement' => true,

                'officer_name' => $decided ? 'Sheikh ' . $k->given('male', $i, 16) . ' ' . $k->surname($i, 11) : null,
                'officer_position' => $decided ? 'District Khadhi' : null,
                'registration_number' => $decided ? 'REG-' . $created->format('Y') . '-' . str_pad((string) ($i + 501), 4, '0', STR_PAD_LEFT) : null,
                'verification_date' => $decided ? $created->copy()->addDays(2)->toDateString() : null,
                'officer_remarks' => $decided
                    ? ($status === 'accomplished' ? 'Declaration witnessed and verified. Certificate approved.' : 'Guardian declaration incomplete. Please resubmit.')
                    : null,

                'created_at' => $created,
            ];

            $this->insert($row + $k->stamp($place));
        }

        return count(self::PLAN);
    }
}
