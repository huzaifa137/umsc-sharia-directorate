<?php

namespace Database\Seeders\Demo;

/**
 * 10 Nikah records: 4 approved, 4 pending (one of them overdue), 2 rejected.
 * Groom and bride photographs are optional: see DemoModuleSeeder::asset().
 */
class NikahDemoSeeder extends DemoModuleSeeder
{
    protected string $module = 'nikah';
    protected string $table = 'nikkah_applications';

    /** [status, days ago it was registered]. Oldest first. */
    private const PLAN = [
        ['approved', 120], ['approved', 96], ['approved', 70], ['approved', 12],
        ['submitted', 21], ['submitted', 9], ['submitted', 4], ['submitted', 1],
        ['rejected', 58], ['rejected', 33],
    ];

    private const MAHR_CASH = ['500,000', '1,000,000', '1,500,000', '2,000,000', '3,500,000'];
    private const MAHR_ASSET = ['A plot of land', 'Five goats and a bicycle', 'A motorcycle', 'Gold jewellery (20 grams)', 'Two cows'];

    protected function seedRecords(): int
    {
        $k = $this->kit;

        foreach (self::PLAN as $i => [$status, $days]) {
            $created = $k->daysAgo($days);
            $place = $k->place($i);
            $groom = ['given' => $k->given('male', $i), 'sur' => $k->surname($i)];
            $bride = ['given' => $k->given('female', $i, 2), 'sur' => $k->surname($i, 3)];
            $groomNin = $k->nin();
            $brideNin = $k->nin();
            $cash = $i % 2 === 0;
            $id = $k->applicationId('NK-UMSC', $created, $this->table);

            $row = [
                'application_id' => $id,
                'status' => $status,

                'groom_surname' => $groom['sur'], 'groom_given_name' => $groom['given'], 'groomNIN' => $groomNin,
                'groom_day_date_of_birth' => $k->int(1, 28), 'groom_month_date_of_birth' => $k->int(1, 12), 'groom_year_date_of_birth' => $k->int(1984, 2003),
                'groom_country' => 'UG', 'groom_telephone' => $k->phone(), 'groom_email' => $k->email($groom['given'], $groom['sur']),
                'groom_tribe' => $k->tribe($i), 'groom_district' => $place['district'], 'groom_county' => $place['county'],
                'groom_sub_county' => $place['sub_county'], 'groom_parish' => $place['parish'], 'groom_village' => $place['village'],
                'groom_plot' => (string) $k->int(1, 80),
                'groom_photo_path' => $this->asset('groom', $i + 1),

                'bride_surname' => $bride['sur'], 'bride_given_name' => $bride['given'], 'brideNIN' => $brideNin,
                'bride_day_date_of_birth' => $k->int(1, 28), 'bride_month_date_of_birth' => $k->int(1, 12), 'bride_year_date_of_birth' => $k->int(1990, 2006),
                'bride_country' => 'UG', 'bride_telephone' => $k->phone(), 'bride_email' => $k->email($bride['given'], $bride['sur']),
                'bride_tribe' => $k->tribe($i, 5), 'bride_district' => $place['district'], 'bride_county' => $place['county'],
                'bride_sub_county' => $place['sub_county'], 'bride_parish' => $place['parish'], 'bride_village' => $place['village'],
                'bride_plot' => (string) $k->int(1, 80),
                'bride_photo_path' => $this->asset('bride', $i + 1),

                'dowery_type' => $cash ? 'cash' : 'asset',
                'dowery_specify' => $cash ? $k->at(self::MAHR_CASH, $i) : $k->at(self::MAHR_ASSET, $i),

                'imam_name' => 'Sheikh ' . $k->given('male', $i, 9) . ' ' . $k->surname($i, 6),
                'masjid_name' => $place['district'] === 'KAMPALA' ? 'Old Kampala Central Mosque' : ucfirst(strtolower($place['district'])) . ' Central Mosque',

                'created_at' => $created,
            ];

            // Parents
            foreach (['groom' => $groom, 'bride' => $bride] as $who => $p) {
                $fatherAlive = ($i + strlen($who)) % 3 !== 0;
                $motherAlive = ($i + strlen($who)) % 4 !== 0;
                $Fa = $who . 'Father'; $Mo = $who . 'Mother';
                $row[$Fa . 'Status'] = $fatherAlive ? 'Alive' : 'Deceased';
                $row[$who . '_father_given_name'] = $k->given('male', $i, 11);
                $row[$who . '_father_surname'] = $p['sur'];
                $row[$who === 'groom' ? 'groom_father_nin' : 'brideFatherNIN'] = $fatherAlive ? $k->nin() : null;
                $row[$Fa . 'District'] = $place['district'];
                $row[$Fa . 'Tribe'] = $k->tribe($i, $who === 'groom' ? 0 : 5);
                $row[$Mo . 'Status'] = $motherAlive ? 'Alive' : 'Deceased';
                $row[$who . '_mother_given_name'] = $k->given('female', $i, 13);
                $row[$who . '_mother_surname'] = $p['sur'];
                $row[$Mo . 'NIN'] = $motherAlive ? $k->nin() : null;
                $row[$Mo . 'District'] = $place['district'];
                $row[$Mo . 'Tribe'] = $k->tribe($i, $who === 'groom' ? 1 : 6);
            }

            // Witnesses
            foreach ([1, 2] as $n) {
                $row["witness{$n}_surname"] = $k->surname($i, 10 + $n);
                $row["witness{$n}_given_name"] = $k->given($n === 1 ? 'male' : 'female', $i, 20 + $n);
                $row["witness{$n}_nin"] = $k->nin();
                $row["witness{$n}_telephone"] = $k->phone();
                $row["witness{$n}_address"] = $place['village'] . ', ' . $place['parish'];
                $row["witness{$n}District"] = $place['district'];
            }

            $stamp = $k->stamp($place);
            $id = $this->insert($row + $stamp + $this->lifecycle($status, $created, ['approved'], $i));

            $this->index(
                $id, $row['application_id'],
                'Nikah Application - ' . "{$groom['given']} {$groom['sur']} And {$bride['given']} {$bride['sur']}",
                implode(' ', [$row['application_id'], $groom['given'], $groom['sur'], $groomNin, $row['groom_email'], $bride['given'], $bride['sur'], $brideNin, $row['bride_email'], $place['district'], $place['county']]),
                $status, $created, $stamp
            );
        }

        return count(self::PLAN);
    }
}
