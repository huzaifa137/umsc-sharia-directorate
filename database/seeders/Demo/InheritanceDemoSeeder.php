<?php

namespace Database\Seeders\Demo;

/**
 * 10 Inheritance estates with properties, heirs and an imam's verification:
 * 4 finalised, 4 pending, 2 rejected. Death certificates and family trees are optional images,
 * see DemoModuleSeeder::asset().
 */
class InheritanceDemoSeeder extends DemoModuleSeeder
{
    protected string $module = 'inheritance';
    protected string $table = 'inheritance_applications';

    protected array $childTables = [
        'inheritance_heir_members' => 'inheritance_application_id',
        'inheritance_properties' => 'inheritance_application_id',
        'inheritance_heirs' => 'inheritance_application_id',
        'inheritance_verifications' => 'inheritance_application_id',
    ];

    private const PLAN = [
        ['accomplished', 125], ['accomplished', 92], ['accomplished', 61], ['accomplished', 24],
        ['submitted', 22], ['submitted', 10], ['submitted', 5], ['submitted', 1],
        ['rejected', 70], ['rejected', 35],
    ];

    private const CAUSES = ['Illness', 'Road accident', 'Old age', 'Illness', 'Heart condition', 'Illness'];
    private const OCCUPATIONS = ['Trader', 'Teacher', 'Farmer', 'Boda-boda operator', 'Civil servant', 'Shop owner', 'Transporter', 'Tailor'];
    private const APPLICANT_REL = ['spouse', 'child', 'child', 'sibling', 'spouse', 'child', 'administrator', 'parent', 'child', 'spouse'];
    private const COURT = ['none', 'none', 'letters', 'none', 'pending', 'none', 'probate', 'none', 'none', 'letters'];

    protected function seedRecords(): int
    {
        $k = $this->kit;

        foreach (self::PLAN as $i => [$status, $days]) {
            $created = $k->daysAgo($days);
            $place = $k->place($i + 6);
            $male = $i % 3 !== 1;                       // seven men, three women
            $gender = $male ? 'male' : 'female';
            $given = $k->given($gender, $i, 1);
            $sur = $k->surname($i, 2);
            $name = "{$given} {$sur}";
            $age = $k->int(38, 82);
            $death = $created->copy()->subDays($k->int(20, 90))->startOfDay();
            $dob = $death->copy()->subYears($age)->subDays($k->int(0, 300));
            $sons = $k->int(0, 4);
            $daughters = $k->int(0, 3);
            if ($sons + $daughters === 0) {
                $sons = 1;
            }
            $spouseAlive = $i % 4 !== 3;
            $motherAlive = $i % 3 === 0;
            $fatherAlive = $i % 5 === 0;
            $id = $k->applicationId('INH-UMSC', $created, $this->table);

            // Estate: properties first, the totals follow from them
            $properties = $this->properties($i, $place);
            $estate = array_sum(array_column($properties, 'value'));
            $debts = $k->pick([0, 0, 1500000, 3000000, 5000000]);
            $funeral = $k->pick([800000, 1200000, 1500000, 2000000]);
            $zakat = $k->pick([0, 0, 0, 400000, 750000]);
            $hasWill = $i % 3 === 2;
            $disputed = $i === 5;

            $row = [
                'application_id' => $id,
                'status' => $status,

                'deceased_name' => $name, 'gender' => $gender, 'deceased_country' => 'UG',
                'date_of_birth' => $dob->toDateString(), 'date_of_death' => $death->toDateString(),
                'place_of_death' => ucfirst(strtolower($place['district'])) . ' Hospital',
                'cause_of_death' => $k->at(self::CAUSES, $i),
                'death_certificate_number' => 'DC-' . $death->format('Y') . '-' . str_pad((string) ($i + 4101), 6, '0', STR_PAD_LEFT),
                'deceased_nin' => $k->nin(),
                'marital_status' => $spouseAlive ? 'married' : 'widowed',
                'occupation' => $k->at(self::OCCUPATIONS, $i),
                'tribe' => $k->tribe($i),
                'last_residence' => "{$place['village']}, {$place['parish']}, {$place['district']}",
                'residence_district' => $place['district'], 'residence_municipality' => $place['county'],
                'residence_sub_county' => $place['sub_county'], 'residence_parish' => $place['parish'], 'residence_village' => $place['village'],
                'burial_place' => $place['village'] . ' Muslim Cemetery', 'burial_date' => $death->copy()->addDay()->toDateString(),

                'applicant_name' => $k->given($male ? 'female' : 'male', $i, 3) . ' ' . $sur,
                'relationship' => self::APPLICANT_REL[$i],
                'applicant_nin' => $k->nin(), 'applicant_phone' => $k->phone(),
                'applicant_email' => $k->email($given, $sur),
                'applicant_address' => "{$place['village']}, {$place['district']}",

                'total_estate_value' => $estate, 'outstanding_debts' => $debts, 'funeral_expenses' => $funeral,
                'unpaid_zakat' => $zakat, 'other_liabilities' => 0, 'debts_owed_to_estate' => $i % 4 === 0 ? 2000000 : 0,

                'has_will' => $hasWill ? 'yes' : 'no',
                'will_value' => $hasWill ? round($estate * 0.2) : null,
                'will_beneficiary' => $hasWill ? 'Local mosque building fund' : null,
                'will_notes' => $hasWill ? 'Bequest within one third of the estate.' : null,
                'court_order' => self::COURT[$i],
                'court_reference' => in_array(self::COURT[$i], ['letters', 'probate', 'pending'], true) ? 'HCT-' . $death->format('Y') . '-' . str_pad((string) ($i + 210), 4, '0', STR_PAD_LEFT) : null,
                'dispute_status' => $disputed ? 'yes' : 'no',
                'dispute_notes' => $disputed ? 'Two brothers disagree on how the family land should be divided. Elders are mediating.' : null,

                'death_certificate_path' => $this->asset('death-certificate', $i + 1),
                'family_tree_path' => $this->asset('family-tree', $i + 1),

                'created_at' => $created,
            ];

            $stamp = $k->stamp($place);
            $recordId = $this->insert($row + $stamp + $this->lifecycle($status, $created, ['accomplished'], $i));

            foreach ($properties as $p) {
                $this->insertChild('inheritance_properties', $p + ['inheritance_application_id' => $recordId]);
            }

            $this->insertChild('inheritance_heirs', [
                'inheritance_application_id' => $recordId,
                'spouse_name' => $spouseAlive ? $k->given($male ? 'female' : 'male', $i, 3) . ' ' . $sur : null,
                'spouse_nin' => $spouseAlive ? $k->nin() : null,
                'spouse_count' => $spouseAlive ? 1 : 0,
                'sons_count' => $sons, 'daughters_count' => $daughters,
                'father_alive' => $fatherAlive ? 'yes' : 'no', 'father_name' => $fatherAlive ? $k->given('male', $i, 8) . ' ' . $sur : null,
                'mother_alive' => $motherAlive ? 'yes' : 'no', 'mother_name' => $motherAlive ? $k->given('female', $i, 9) . ' ' . $sur : null,
                'full_brothers' => $k->int(0, 2), 'full_sisters' => $k->int(0, 2), 'uterine_brothers' => 0, 'uterine_sisters' => 0,
                'paternal_brothers' => 0, 'paternal_sisters' => 0, 'grandsons_count' => 0, 'granddaughters_count' => 0,
                'pregnant_heir' => 'no', 'minor_heirs' => $sons + $daughters > 2 ? 'yes' : 'no',
                'heirs_notes' => null,
            ]);

            $this->heirMembers($recordId, $i, $sur, $male, $spouseAlive, $sons, $daughters, $place);

            $this->insertChild('inheritance_verifications', [
                'inheritance_application_id' => $recordId,
                'imam_name' => 'Sheikh ' . $k->given('male', $i, 9) . ' ' . $k->surname($i, 6),
                'imam_reg_number' => 'IMM-' . str_pad((string) ($i + 201), 4, '0', STR_PAD_LEFT),
                'mosque_name' => ucfirst(strtolower($place['district'])) . ' Central Mosque',
                'verification_date' => $created->copy()->subDay()->toDateString(),
                'verification_notes' => 'Family and heirs confirmed in the presence of the mosque committee.',
            ]);

            $this->index(
                $recordId, $id, 'Inheritance Application - ' . $name,
                implode(' ', [$id, $name, $row['deceased_nin'], $row['applicant_name'], $row['applicant_nin'], $row['applicant_phone'], $place['district']]),
                $status, $created, $stamp
            );
        }

        return count(self::PLAN);
    }

    /** Two or three properties, valued in UGX. */
    private function properties(int $i, array $place): array
    {
        $k = $this->kit;
        $districtName = ucfirst(strtolower($place['district']));
        $pool = [
            ['land', "Residential plot, {$place['village']}", $k->int(18, 90) * 1000000],
            ['house', "Family house, {$place['parish']}", $k->int(45, 160) * 1000000],
            ['vehicle', 'Toyota Probox', $k->int(9, 22) * 1000000],
            ['bank_account', 'Savings account balance', $k->int(1, 12) * 1000000],
            ['business', 'Retail shop and trading stock', $k->int(6, 40) * 1000000],
            ['livestock', 'Cattle and goats', $k->int(4, 25) * 1000000],
            ['agricultural', "Farmland, {$place['sub_county']}", $k->int(20, 70) * 1000000],
            ['commercial', "Rental building, {$districtName} town", $k->int(80, 240) * 1000000],
        ];
        $count = 2 + $i % 2;
        $out = [];
        foreach (range(0, $count - 1) as $n) {
            [$type, $description, $value] = $pool[($i * 2 + $n * 3) % count($pool)];
            $out[] = [
                'type' => $type, 'description' => $description, 'value' => $value,
                'location' => "{$place['village']}, {$districtName}",
                'reference' => $type === 'land' || $type === 'house' ? 'LRV-' . ($i + 1) . '-' . ($n + 10) : null,
                'ownership_percent' => 100, 'is_disputed' => false,
            ];
        }

        return $out;
    }

    private function heirMembers(int $recordId, int $i, string $sur, bool $male, bool $spouseAlive, int $sons, int $daughters, array $place): void
    {
        $k = $this->kit;
        $members = [];
        if ($spouseAlive) {
            $members[] = [$male ? 'wife' : 'husband', $male ? 'female' : 'male'];
        }
        for ($n = 0; $n < min($sons, 3); $n++) {
            $members[] = ['son', 'male'];
        }
        for ($n = 0; $n < min($daughters, 2); $n++) {
            $members[] = ['daughter', 'female'];
        }

        foreach ($members as $n => [$relationship, $gender]) {
            $this->insertChild('inheritance_heir_members', [
                'inheritance_application_id' => $recordId,
                'full_name' => $k->given($gender, $i + $n, 4) . ' ' . $sur,
                'relationship' => $relationship, 'gender' => $gender,
                'date_of_birth' => $k->daysAgo(365 * ($relationship === 'wife' || $relationship === 'husband' ? $k->int(30, 70) : $k->int(3, 35)))->toDateString(),
                'nin' => $k->nin(), 'phone' => $k->phone(),
                'guardian_name' => null, 'notes' => null,
            ]);
        }
    }
}
