<?php

namespace Database\Seeders\Demo;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * One module's demo data, with "remove the old set, insert the default set" built in.
 *
 * run() does, inside a single transaction:
 *   1. purge()        deletes the rows this seeder created earlier (tracked in demo_seed_registry),
 *                     plus their children, search-index rows, tombstones and demo images.
 *                     In "wipe all" mode it empties the module's table instead.
 *   2. seedRecords()  inserts the default records again.
 * If anything fails, the transaction rolls back and the old data is still there.
 *
 * Columns are filtered against the live table, so a column that exists in one environment but
 * not another can never make the seeder fail.
 */
abstract class DemoModuleSeeder extends Seeder
{
    /** Registry key and search_index module name. */
    protected string $module;

    /** Main table. */
    protected string $table;

    /** Child tables to clear first: [table => foreign key column]. */
    protected array $childTables = [];

    protected bool $wipeAll = false;

    protected DemoKit $kit;

    private static array $columns = [];

    public function __construct()
    {
        $this->kit = new DemoKit();
    }

    public function wipeAll(bool $on = true): static
    {
        $this->wipeAll = $on;

        return $this;
    }

    /** Creates the default records and returns how many were inserted. */
    abstract protected function seedRecords(): int;

    public function run(): void
    {
        $this->ensureRegistry();

        if (! Schema::hasTable($this->table)) {
            $this->say("Skipped {$this->module}: table {$this->table} does not exist (run the migrations first).", 'warn');

            return;
        }

        [$removed, $created] = DB::transaction(function () {
            $removed = $this->purge();
            $this->kit->seed($this->module);

            return [$removed, $this->seedRecords()];
        });

        $this->say(sprintf('%-12s removed %d old, inserted %d default records', $this->module, $removed, $created));
    }

    // ------------------------------------------------------------------ purge

    protected function purge(): int
    {
        $ids = $this->wipeAll
            ? DB::table($this->table)->pluck('id')->all()
            : DB::table('demo_seed_registry')->where('module', $this->module)->pluck('record_id')->all();

        $refs = [];
        if ($ids && Schema::hasColumn($this->table, 'application_id')) {
            foreach (array_chunk($ids, 500) as $chunk) {
                $refs = array_merge($refs, DB::table($this->table)->whereIn('id', $chunk)->pluck('application_id')->all());
            }
        }

        foreach (array_chunk($ids, 500) as $chunk) {
            $this->purgeApprovals($chunk);
            foreach ($this->childTables as $child => $foreignKey) {
                if (Schema::hasTable($child)) {
                    DB::table($child)->whereIn($foreignKey, $chunk)->delete();
                }
            }
            if (Schema::hasTable('search_index')) {
                DB::table('search_index')->where('module', $this->module)->whereIn('reference_id', $chunk)->delete();
            }
            DB::table($this->table)->whereIn('id', $chunk)->delete();   // query builder: a hard delete, even on soft-delete tables
        }

        if ($refs && Schema::hasTable('record_tombstones')) {
            foreach (array_chunk($refs, 500) as $chunk) {
                DB::table('record_tombstones')->where('module', $this->module)->whereIn('application_id', $chunk)->delete();
            }
        }

        DB::table('demo_seed_registry')->where('module', $this->module)->delete();

        try {
            Storage::disk('public')->deleteDirectory("demo/{$this->module}");
        } catch (\Throwable $e) {
            // storage not writable here: the database is already clean, stale demo images are harmless
        }

        return count($ids);
    }

    /** Removes the approval cases (steps and trail included) of the records that are about to be deleted. */
    private function purgeApprovals(array $ids): void
    {
        $modules = app(\App\Services\Approvals\ModuleRegistry::class);

        if (! $modules->has($this->module) || ! Schema::hasTable('approval_requests')) {
            return;
        }

        $requestIds = DB::table('approval_requests')
            ->where('approvable_type', $modules->get($this->module)['model'])
            ->whereIn('approvable_id', $ids)
            ->pluck('id')->all();

        foreach (array_chunk($requestIds, 500) as $chunk) {
            DB::table('approval_actions')->whereIn('request_id', $chunk)->delete();
            DB::table('approval_request_steps')->whereIn('request_id', $chunk)->delete();
            DB::table('approval_requests')->whereIn('id', $chunk)->delete();
        }
    }

    // ----------------------------------------------------------------- insert

    /** Inserts one record, remembers it in the registry and returns its id. */
    protected function insert(array $row, ?string $table = null): int
    {
        $table ??= $this->table;
        $now = Carbon::now();
        $row += ['created_at' => $now, 'updated_at' => $row['created_at'] ?? $now];

        $id = (int) DB::table($table)->insertGetId($this->onlyColumns($table, $row));

        if ($table === $this->table) {
            DB::table('demo_seed_registry')->insert(['module' => $this->module, 'record_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
        }

        return $id;
    }

    protected function insertChild(string $table, array $row): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        $now = Carbon::now();
        DB::table($table)->insert($this->onlyColumns($table, $row + ['created_at' => $now, 'updated_at' => $now]));
    }

    /** Adds the record to the global smart-search index, the way the real forms do. */
    protected function index(int $id, string $applicationId, string $title, string $keywords, string $status, Carbon $date, array $stamp): void
    {
        if (! Schema::hasTable('search_index')) {
            return;
        }
        $now = Carbon::now();
        DB::table('search_index')->insert($this->onlyColumns('search_index', [
            'module' => $this->module,
            'application_id' => $applicationId,
            'title' => $title,
            'keywords' => $keywords,
            'reference_id' => $id,
            'status' => $status,
            'application_date' => $date->toDateString(),
            'required_role' => null,
            'created_by' => $stamp['created_by'] ?? null,
            'officer_district' => $stamp['officer_district'] ?? null,
            'officer_county' => $stamp['officer_county'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    private function onlyColumns(string $table, array $row): array
    {
        self::$columns[$table] ??= array_flip(Schema::getColumnListing($table));

        return array_intersect_key($row, self::$columns[$table]);
    }

    // -------------------------------------------------------------- lifecycle

    /**
     * approved_at / rejected_at / rejection_reason / reviewed_by for a record in the given status.
     * $done lists the statuses that count as approved or finalised for this module.
     */
    protected function lifecycle(string $status, Carbon $created, array $done, int $i): array
    {
        if (in_array($status, $done, true)) {
            return ['approved_at' => $created->copy()->addDays(2 + $i % 4)->setTime(10, 15), 'reviewed_by' => $this->kit->officerId()];
        }
        if ($status === 'rejected') {
            $reasons = [
                'Supporting documents were unclear. Please resubmit with legible copies.',
                'The identification numbers do not match the documents provided.',
                'Witness details are incomplete. Please add the missing information and resubmit.',
                'Duplicate of an existing record in the register.',
            ];

            return [
                'rejected_at' => $created->copy()->addDays(3)->setTime(11, 30),
                'rejection_reason' => $reasons[$i % count($reasons)],
                'reviewed_by' => $this->kit->officerId(),
            ];
        }

        return [];
    }

    // ------------------------------------------------------------------ images

    /**
     * Records that need photographs or scanned documents use real image files, which are not bundled here.
     * Drop files named {slot}-{NN}.jpg|png|webp (for example groom-01.jpg) into
     * database/seeders/demo-assets/{module}/ and re-run the seeder: they are copied to the public disk
     * and linked. Without a file the column stays empty, which every screen already handles.
     */
    protected function asset(string $slot, int $number): ?string
    {
        $dir = database_path("seeders/demo-assets/{$this->module}");
        $name = sprintf('%s-%02d', $slot, $number);

        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $file = "{$dir}/{$name}.{$ext}";
            if (is_file($file)) {
                $path = "demo/{$this->module}/{$name}.{$ext}";
                Storage::disk('public')->put($path, (string) file_get_contents($file));

                return $path;
            }
        }

        return null;
    }

    // --------------------------------------------------------------- plumbing

    private function ensureRegistry(): void
    {
        if (Schema::hasTable('demo_seed_registry')) {
            return;
        }
        Schema::create('demo_seed_registry', function (Blueprint $table) {
            $table->id();
            $table->string('module', 30);
            $table->unsignedBigInteger('record_id');
            $table->timestamps();
            $table->unique(['module', 'record_id']);
        });
    }

    protected function say(string $message, string $level = 'info'): void
    {
        if ($this->command) {
            $level === 'warn' ? $this->command->warn($message) : $this->command->info($message);
        }
    }
}
