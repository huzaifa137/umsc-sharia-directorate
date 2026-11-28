<?php

namespace Database\Seeders;

use Database\Seeders\Demo\ConsultancyDemoSeeder;
use Database\Seeders\Demo\ConvertDemoSeeder;
use Database\Seeders\Demo\DemoModuleSeeder;
use Database\Seeders\Demo\DivorceDemoSeeder;
use Database\Seeders\Demo\FatwaDemoSeeder;
use Database\Seeders\Demo\GuardianshipDemoSeeder;
use Database\Seeders\Demo\InheritanceDemoSeeder;
use Database\Seeders\Demo\NikahDemoSeeder;
use Illuminate\Database\Seeder;

/**
 * Demo / default data: 10 records for each module, spread over every status.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Run it again at any time: the previous demo records (and ONLY those) are removed and the default
 * set is inserted again, in one transaction per module. Records entered by hand are never touched.
 *
 *   --wipe-all  is not a flag of db:seed, so use the environment instead:
 *   DEMO_WIPE_ALL=true php artisan db:seed --class=DemoDataSeeder
 *   empties each module's table completely before seeding (a clean demo database). It refuses to
 *   run when APP_ENV=production unless DEMO_ALLOW_PRODUCTION=true is also set.
 *
 * Order matters a little: Nikah runs first so that two Divorce records can link to approved marriages.
 * Real photographs and scanned documents are optional, see database/seeders/demo-assets/README.md.
 */
class DemoDataSeeder extends Seeder
{
    /** @var array<int, class-string<DemoModuleSeeder>> */
    private const SEEDERS = [
        NikahDemoSeeder::class,
        DivorceDemoSeeder::class,
        InheritanceDemoSeeder::class,
        GuardianshipDemoSeeder::class,
        ConvertDemoSeeder::class,
        ConsultancyDemoSeeder::class,
        FatwaDemoSeeder::class,
    ];

    public function run(): void
    {
        $wipe = filter_var(env('DEMO_WIPE_ALL', false), FILTER_VALIDATE_BOOLEAN);

        if (app()->environment('production') && ! filter_var(env('DEMO_ALLOW_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->error('Refusing to seed demo data in production. Set DEMO_ALLOW_PRODUCTION=true if you really mean it.');

            return;
        }

        if ($wipe) {
            $this->command?->warn('DEMO_WIPE_ALL is on: every record in the seeded modules will be deleted first.');
        }

        foreach (self::SEEDERS as $class) {
            /** @var DemoModuleSeeder $seeder */
            $seeder = $this->container->make($class);
            $seeder->wipeAll($wipe);
            $this->runModule($seeder);
        }

        $this->command?->info('Demo data ready. Run it again any time to reset it to this default set.');
    }

    private function runModule(DemoModuleSeeder $seeder): void
    {
        $seeder->setContainer($this->container);
        if ($this->command) {
            $seeder->setCommand($this->command);
        }
        $seeder->run();
    }
}
