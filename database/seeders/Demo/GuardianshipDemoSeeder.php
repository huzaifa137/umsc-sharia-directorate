<?php

namespace Database\Seeders\Demo;

/**
 * 10 Guardianship records: 3 finalised, 2 active, 3 pending, 2 rejected.
 * (The "active" status exists only where the database enum allows it: MySQL / MariaDB.)
 * Ward and guardian photographs and the birth certificate are optional images, see DemoModuleSeeder::asset().
 */
class GuardianshipDemoSeeder extends DemoModuleSeeder
{
    protected string $module = 'guardianship';
    protected string $table = 'guardianship_applications';

    private const PLAN = [
        ['accomplished', 118], ['accomplished', 90], ['accomplished', 55], ['active', 38], ['active', 14],
        ['submitted', 18], ['submitted', 7], ['submitted', 2],
        ['rejected', 66], ['rejected', 30],
    ];

    private const WARD_TYPE = ['orphan', 'orphan', 'normal', 'abandoned', 'orphan', 'special_needs', 'orphan', 'normal', 'abandoned', 'orphan'];
    private const GUARDIANSHIP = ['minor', 'minor', 'testamentary', 'emergency', 'minor', 'incapacitated', 'minor', 'testamentary', 'emergency', 'minor'];
    private const RELATION = ['relative', 'mother', 'relative', 'other', 'relative', 'father', 'relative', 'mother', 'other', 'relative'];
    private const EDUCATION = ['primary', 'nursery', 'secondary', 'primary', 'primary', 'vocational', 'secondary', 'nursery', 'primary', 'secondary'];
    private const POWERS = ['education', 'healthcare', 'daily_care', 'property_management', 'travel'];

    protected function seedRecords(): int
    {
        $k = $this->kit;

        foreach (self::PLAN as $i => [$status, $days]) {
            if ($status === 'active' && ! $k->isMySql()) {
                $status = 'accomplished';               // the enum only knows "active" on MySQL / MariaDB
            }

            $created = $k->daysAgo($days);
            $place = $k->place($i + 1);
            $wardGender = $i % 2 === 0 ? 'male' : 'female';
            $wardAge = $k->int(3, 16);
            $sur = $k->surname($i, 4);
            $guardianGender = in_array(self::RELATION[$i], ['mother'], true) ? 'female' : ($i % 3 === 0 ? 'female' : 'male');
            $fatherAlive = $i % 5 === 0 ? 'alive' : 'deceased';
            $motherAlive = $i % 3 === 0 ? 'deceased' : 'alive';
            $id = $k->applicationId('GUI-UMSC', $created, $this->table);

            $row = [
                'application_id' => $id,
                'status' => $status,

                'ward_name' => $k->given($wardGender, $i, 5) . ' ' . $sur,
                'ward_gender' => $wardGender,
                'ward_dob' => $created->copy()->subYears($wardAge)->subDays($k->int(0, 300))->toDateString(),
                'ward_age' => $wardAge,
                'birth_certificate_number' => 'BC-' . $created->format('Y') . '-' . str_pad((string) ($i + 7301), 6, '0', STR_PAD_LEFT),
                'ward_type' => self::WARD_TYPE[$i],
                'guardianship_type' => self::GUARDIANSHIP[$i],
                'health_conditions' => self::WARD_TYPE[$i] === 'special_needs' ? 'Hearing impairment, attends a special school.' : null,
                'ward_education_level' => self::EDUCATION[$i],
                'ward_photo_path' => $this->asset('ward', $i + 1),

                'father_name' => $k->given('male', $i, 6) . ' ' . $sur,
                'father_status' => $fatherAlive,
                'mother_name' => $k->given('female', $i, 7) . ' ' . $sur,
                'mother_status' => $motherAlive,
                'birth_certificate_path' => $this->asset('birth-certificate', $i + 1),

                'guardian_name' => $k->given($guardianGender, $i, 8) . ' ' . $k->surname($i, 9),
                'guardian_gender' => $guardianGender,
                'guardian_dob' => $created->copy()->subYears($k->int(28, 62))->subDays($k->int(0, 300))->toDateString(),
                'guardian_nin' => $k->nin(),
                'relationship_to_ward' => self::RELATION[$i],
                'guardian_phone' => $k->phone(),
                'guardian_address' => "{$place['village']}, {$place['parish']}, {$place['district']}",
                'previous_experience' => 'Has raised own children and supported extended family members.',
                'criminal_record' => 'no',
                'health_status' => 'Good',
                'religious_background' => 'Practising Muslim, active member of the local mosque.',
                'motivation' => 'To give the child a stable home, schooling and Islamic upbringing.',
                'guardian_photo_path' => $this->asset('guardian', $i + 1),

                'guardianship_duration' => $i % 4 === 3 ? 'specific_period' : 'until_majority',
                'reporting_frequency' => $k->pick(['quarterly', 'annually', 'monthly']),
                'powers_granted' => json_encode(array_slice(self::POWERS, 0, 3 + $i % 2)),
                'restrictions' => 'Property of the ward may not be sold without the approval of the Directorate.',

                'imam_name' => 'Sheikh ' . $k->given('male', $i, 9) . ' ' . $k->surname($i, 6),
                'imam_reg_number' => 'IMM-' . str_pad((string) ($i + 301), 4, '0', STR_PAD_LEFT),
                'mosque_name' => ucfirst(strtolower($place['district'])) . ' Central Mosque',

                'witness1_name' => $k->given('male', $i, 12) . ' ' . $k->surname($i, 12), 'witness1_nin' => $k->nin(),
                'witness2_name' => $k->given('female', $i, 14) . ' ' . $k->surname($i, 14), 'witness2_nin' => $k->nin(),

                'created_at' => $created,
            ];

            $this->insert($row + $k->stamp($place) + $this->lifecycle($status, $created, ['accomplished', 'active'], $i));
        }

        return count(self::PLAN);
    }
}
