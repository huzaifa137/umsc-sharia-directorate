<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\DB;

/**
 * 10 Divorce records: 4 finalised, 4 pending, 2 rejected. Two of them are linked to approved demo
 * Nikah records (run NikahDemoSeeder first), the rest stand alone like imported legacy records.
 */
class DivorceDemoSeeder extends DemoModuleSeeder
{
    protected string $module = 'divorce';
    protected string $table = 'divorce_applications';

    private const PLAN = [
        ['accomplished', 110], ['accomplished', 85], ['accomplished', 52], ['accomplished', 15],
        ['submitted', 19], ['submitted', 11], ['submitted', 6], ['submitted', 2],
        ['rejected', 64], ['rejected', 40],
    ];

    private const TYPES = ['talaq', 'khul', 'mubarat', 'faskh'];
    private const INITIATOR = ['talaq' => 'husband', 'khul' => 'wife', 'mubarat' => 'mutual', 'faskh' => 'court'];
    private const REASON = [
        'talaq' => 'The husband pronounced talaq after repeated disagreements that family elders were unable to resolve.',
        'khul' => 'The wife requested separation and offered to return part of her mahr, which the husband accepted.',
        'mubarat' => 'Both spouses agreed to separate peacefully after counselling by the family and the mosque committee.',
        'faskh' => 'The wife applied to the Qadhi for dissolution of the marriage on the ground stated in this record.',
    ];
    private const FASKH = ['non_maintenance', 'desertion', 'cruelty', 'imprisonment'];
    private const MAHR = ['fully_paid', 'partly_paid', 'unpaid', 'waived'];
    private const CUSTODY = ['Mother', 'Father', 'Shared', 'Guardian'];

    protected function seedRecords(): int
    {
        $k = $this->kit;

        // Approved demo marriages that can be linked (index 3 and 4 of the plan below use the first two)
        $nikahs = DB::table('nikkah_applications')
            ->whereIn('id', DB::table('demo_seed_registry')->where('module', 'nikah')->pluck('record_id'))
            ->where('status', 'approved')->orderBy('id')->limit(2)->get()->values();
        $links = [3 => $nikahs[0] ?? null, 4 => $nikahs[1] ?? null];

        foreach (self::PLAN as $i => [$status, $days]) {
            $created = $k->daysAgo($days);
            $place = $k->place($i + 3);
            $type = self::TYPES[$i % 4];
            $nikah = $links[$i] ?? null;

            $groom = $nikah
                ? ['given' => $nikah->groom_given_name, 'sur' => $nikah->groom_surname, 'nin' => $nikah->groomNIN]
                : ['given' => $k->given('male', $i, 4), 'sur' => $k->surname($i, 5), 'nin' => $k->nin()];
            $bride = $nikah
                ? ['given' => $nikah->bride_given_name, 'sur' => $nikah->bride_surname, 'nin' => $nikah->brideNIN]
                : ['given' => $k->given('female', $i, 6), 'sur' => $k->surname($i, 8), 'nin' => $k->nin()];

            $divorceDate = $created->copy()->subDays($k->int(2, 6))->startOfDay();
            $marriage = $nikah
                ? \Carbon\Carbon::parse($nikah->created_at)->addDays(3)->startOfDay()
                : $divorceDate->copy()->subYears($k->int(2, 14))->subDays($k->int(0, 300));
            $children = $i % 3 !== 0;
            $mahr = self::MAHR[$i % 4];
            $id = $k->applicationId('DV-UMSC', $created, $this->table);

            $row = [
                'application_id' => $id,
                'status' => $status,

                'groom_surname' => $groom['sur'], 'groom_given_name' => $groom['given'], 'groom_nin' => $groom['nin'], 'groom_country' => 'UG',
                'groom_phone' => $k->phone(), 'groom_email' => $k->email($groom['given'], $groom['sur']),
                'groom_tribe' => $k->tribe($i), 'groom_district' => $place['district'], 'groom_municipality' => $place['county'],
                'groom_sub_county' => $place['sub_county'], 'groom_parish' => $place['parish'], 'groom_village' => $place['village'],
                'groom_plot_number' => (string) $k->int(1, 80),
                'groom_photo_path' => $this->asset('groom', $i + 1),

                'bride_surname' => $bride['sur'], 'bride_given_name' => $bride['given'], 'bride_nin' => $bride['nin'], 'bride_country' => 'UG',
                'bride_phone' => $k->phone(), 'bride_email' => $k->email($bride['given'], $bride['sur']),
                'bride_tribe' => $k->tribe($i, 5), 'bride_district' => $place['district'], 'bride_municipality' => $place['county'],
                'bride_sub_county' => $place['sub_county'], 'bride_parish' => $place['parish'], 'bride_village' => $place['village'],
                'bride_plot_number' => (string) $k->int(1, 80),
                'bride_photo_path' => $this->asset('bride', $i + 1),

                'nikah_application_id' => $nikah->id ?? null,
                'nikah_reference' => $nikah->application_id ?? null,
                'marriage_date' => $marriage->toDateString(),
                'divorce_date' => $divorceDate->toDateString(),

                'divorce_type' => $type,
                'talaq_count' => $type === 'talaq' ? ($i % 3) + 1 : null,
                'khul_compensation' => $type === 'khul' ? $k->pick([500000, 1000000, 1500000]) : null,
                'faskh_ground' => $type === 'faskh' ? self::FASKH[$i % 4] : null,
                'divorce_initiated_by' => self::INITIATOR[$type],
                'divorce_place' => ucfirst(strtolower($place['district'])) . ' District Qadhi Office',
                'divorce_reason' => self::REASON[$type],

                'reconciliation_attempted' => 'yes',
                'reconciliation_details' => 'Family elders and the mosque committee held two reconciliation meetings before the application.',
                'wife_pregnant' => 'no',
                'iddah_end_date' => $divorceDate->copy()->addDays(90)->toDateString(),
                'mahr_status' => $mahr,
                'mahr_notes' => $mahr === 'partly_paid' ? 'Balance to be settled within three months.' : null,

                'w1_given_name' => $k->given('male', $i, 15), 'w1_surname' => $k->surname($i, 15), 'w1_nin' => $k->nin(),
                'w1_phone' => $k->phone(), 'w1_address' => $place['village'] . ', ' . $place['parish'],
                'w2_given_name' => $k->given('male', $i, 17), 'w2_surname' => $k->surname($i, 17), 'w2_nin' => $k->nin(),
                'w2_phone' => $k->phone(), 'w2_address' => $place['village'] . ', ' . $place['parish'],

                'imam_name' => 'Sheikh ' . $k->given('male', $i, 9) . ' ' . $k->surname($i, 6),
                'imam_reg' => 'IMM-' . str_pad((string) ($i + 101), 4, '0', STR_PAD_LEFT),
                'qadhi_area' => ucfirst(strtolower($place['district'])),
                'mosque_name' => ucfirst(strtolower($place['district'])) . ' Central Mosque',

                'children_involved' => $children ? 'Yes' : 'No',
                'num_children' => $children ? ($i % 4) + 1 : null,
                'custody_arrangement' => $children ? self::CUSTODY[$i % 4] : null,
                'child_maintenance' => $children ? 'Father to provide monthly maintenance and school fees.' : null,

                'created_at' => $created,
            ];

            $stamp = $k->stamp($place);
            $recordId = $this->insert($row + $stamp + $this->lifecycle($status, $created, ['accomplished'], $i));

            $this->index(
                $recordId, $id,
                'Divorce Application - ' . "{$groom['given']} {$groom['sur']} And {$bride['given']} {$bride['sur']}",
                implode(' ', [$id, $groom['given'], $groom['sur'], $groom['nin'], $bride['given'], $bride['sur'], $bride['nin'], $type, $place['district']]),
                $status, $created, $stamp
            );
        }

        return count(self::PLAN);
    }
}
