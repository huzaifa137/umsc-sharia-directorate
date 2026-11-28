<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared, deterministic building blocks for the demo seeders: names, phone numbers,
 * IDs, dates and a real Uganda place hierarchy (taken from public/data/uganda-locations.json,
 * the same file the registration forms use, so districts, counties, sub-counties,
 * parishes and villages all match the dropdowns).
 *
 * Everything is driven by mt_srand(), so the "default" data set is identical every time
 * the seeders run; only the dates move, because they are relative to today.
 *
 * All people, phone numbers and ID numbers are fictional. NINs follow the pattern
 * CMDEMO########, so a demo record can never be mistaken for a real person.
 */
final class DemoKit
{
    /** district => region. Only districts present in uganda-locations.json are used. */
    private const DISTRICTS = [
        'KAMPALA' => 'Central', 'WAKISO' => 'Central', 'MUKONO' => 'Central', 'MASAKA' => 'Central',
        'JINJA' => 'Eastern', 'MBALE' => 'Eastern', 'IGANGA' => 'Eastern',
        'GULU' => 'Northern', 'LIRA' => 'Northern', 'ARUA' => 'Northern',
        'MBARARA' => 'Western', 'KASESE' => 'Western',
    ];

    public const MALE = ['Abdul', 'Hassan', 'Ismail', 'Yusuf', 'Ibrahim', 'Musa', 'Umar', 'Ali', 'Idris', 'Salim', 'Hamza', 'Khalid', 'Bilal', 'Sulaiman', 'Mustafa', 'Yahya'];
    public const FEMALE = ['Aisha', 'Fatuma', 'Zainab', 'Khadija', 'Rukia', 'Maimuna', 'Sumaya', 'Hawa', 'Safina', 'Halima', 'Mariam', 'Nuru', 'Rehema', 'Sarah', 'Amina', 'Jamila'];
    public const SURNAMES = ['Kato', 'Mukasa', 'Ssebunya', 'Nsubuga', 'Kiwanuka', 'Kyeyune', 'Mugerwa', 'Wasswa', 'Namutebi', 'Nabirye', 'Mutesasira', 'Kigozi', 'Lubega', 'Matovu', 'Ssemakula', 'Byamukama', 'Okello', 'Tumwine', 'Kasozi', 'Babirye'];
    public const TRIBES = ['Baganda', 'Basoga', 'Bagisu', 'Banyankole', 'Bakiga', 'Batoro', 'Banyoro', 'Iteso', 'Bagwere', 'Acholi', 'Lugbara', 'Basamia'];

    private array $places = [];
    private ?array $tree = null;
    private ?int $officerId = null;
    private bool $officerResolved = false;
    private int $serial = 0;
    private array $usedIds = [];

    // ---------- randomness ----------

    public function seed(string $key): void
    {
        mt_srand(crc32($key));
        $this->serial = 0;
        $this->usedIds = [];
    }

    public function int(int $min, int $max): int
    {
        return mt_rand($min, $max);
    }

    public function pick(array $list)
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    /** Distinct pick by index, so ten records in a row never repeat a name. */
    public function at(array $list, int $i, int $salt = 0)
    {
        return $list[($i * 3 + $salt) % count($list)];
    }

    // ---------- people ----------

    public function given(string $gender, int $i, int $salt = 0): string
    {
        return $this->at($gender === 'female' ? self::FEMALE : self::MALE, $i, $salt);
    }

    public function surname(int $i, int $salt = 0): string
    {
        return $this->at(self::SURNAMES, $i, $salt * 7 + 1);
    }

    public function tribe(int $i, int $salt = 0): string
    {
        $known = class_exists(\App\Support\FormOptions::class) ? \App\Support\FormOptions::tribes() : null;
        $tribe = $this->at(self::TRIBES, $i, $salt);

        return ($known === null || in_array($tribe, $known, true)) ? $tribe : 'Baganda';
    }

    public function nin(): string
    {
        return 'CMDEMO' . str_pad((string) ++$this->serial, 8, '0', STR_PAD_LEFT);
    }

    public function phone(): string
    {
        return '+256700' . str_pad((string) ++$this->serial, 6, '0', STR_PAD_LEFT);
    }

    public function email(string $given, string $surname): string
    {
        return strtolower(preg_replace('/[^A-Za-z]/', '', $given . '.' . $surname)) . ++$this->serial . '@example.com';
    }

    // ---------- time ----------

    public function daysAgo(int $days): Carbon
    {
        return Carbon::now()->subDays($days)->setTime(mt_rand(8, 17), mt_rand(0, 59), mt_rand(0, 59));
    }

    // ---------- IDs ----------

    /** Same shape as the real generators: PREFIX + ddmmyy + 7 digits. */
    public function applicationId(string $prefix, Carbon $when, string $table): string
    {
        do {
            $id = $prefix . $when->format('dmy') . mt_rand(1000000, 9999999);
        } while (isset($this->usedIds[$id]) || DB::table($table)->where('application_id', $id)->exists());

        return $this->usedIds[$id] = $id;
    }

    // ---------- places ----------

    /** A consistent district > county > sub-county > parish > village chain, cycling through the districts by index. */
    public function place(int $i): array
    {
        $key = $i % count(self::DISTRICTS);
        if (isset($this->places[$key])) {
            return $this->places[$key];
        }

        $districts = array_keys(self::DISTRICTS);
        $district = $districts[$key];
        $tree = $this->tree();

        $counties = $tree['districts'][$district] ?? [];
        $county = $counties ? $this->pick($counties) : $district . ' COUNTY';
        $subs = $tree['subCounties'][$county] ?? [];
        $sub = $subs ? $this->pick($subs) : $county;
        $parishes = $tree['parishes'][$sub] ?? [];
        $parish = $parishes ? $this->pick($parishes) : $sub;
        $villages = $tree['villages'][$parish] ?? [];
        $village = $villages ? $this->pick($villages) : $parish;

        return $this->places[$key] = [
            'region' => self::DISTRICTS[$district],
            'district' => $district, 'county' => $county, 'sub_county' => $sub, 'parish' => $parish, 'village' => $village,
        ];
    }

    private function tree(): array
    {
        if ($this->tree !== null) {
            return $this->tree;
        }

        $out = ['districts' => [], 'subCounties' => [], 'parishes' => [], 'villages' => []];
        $file = public_path('data/uganda-locations.json');
        $json = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (is_array($json)) {
            foreach ($json['districts'] ?? [] as $row) {
                $out['districts'][$row[0]] = $row[1];
            }
            $out['subCounties'] = $json['subCounties'] ?? [];
            $out['parishes'] = $json['parishes'] ?? [];
            $out['villages'] = $json['villages'] ?? [];
        }

        return $this->tree = $out;
    }

    // ---------- who registered it ----------

    /** The Director if present (created by DatabaseSeeder), otherwise the first account, otherwise null. */
    public function officerId(): ?int
    {
        if (! $this->officerResolved) {
            $this->officerResolved = true;
            $this->officerId = User::where('username', 'director')->value('id') ?? User::query()->orderBy('id')->value('id');
        }

        return $this->officerId;
    }

    public function stamp(array $place): array
    {
        return [
            'created_by' => $this->officerId(),
            'officer_region' => $place['region'],
            'officer_district' => $place['district'],
            'officer_county' => $place['county'],
        ];
    }

    public function isMySql(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
}
