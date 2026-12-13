<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payments: every application must be paid for (UMSC360 mobile money) before it is lodged and
 * enters its approval chain.
 *
 *  payment_settings  one row per service: the fee and an ON/OFF switch (managed by the Director)
 *  payments          one row per collection attempt; a successful, unused one is "claimed" by exactly one application
 *
 * Also adds the payments.* permissions (Director only by default; re-assignable in Roles & Privileges).
 * Fees are seeded at UGX 500 (the API minimum) so testing is cheap: set the real fees in Payments > Fees.
 */
return new class extends Migration {
    private const MODULES = [
        'nikah' => 'Nikah',
        'divorce' => 'Divorce',
        'inheritance' => 'Inheritance',
        'guardianship' => 'Guardianship',
        'convert' => 'Converts',
        'consultancy' => 'Consultancy',
    ];

    private const PERMISSIONS = [
        ['slug' => 'payments.view', 'name' => 'View Payments, Wallet and Transactions', 'action' => 'view'],
        ['slug' => 'payments.manage', 'name' => 'Set Application Fees', 'action' => 'manage'],
        ['slug' => 'payments.withdraw', 'name' => 'Withdraw Funds from the Wallet', 'action' => 'withdraw'],
    ];

    public function up()
    {
        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->string('module', 40)->unique();
            $table->unsignedBigInteger('amount')->default(500);
            $table->boolean('enabled')->default(true);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->nullable()->unique();          // UMSC360 reference (TX…)
            $table->string('external_reference', 100)->unique();            // ours, sent to UMSC360 for idempotency
            $table->string('module', 40)->index();
            $table->string('payer_name', 100);
            $table->string('phone_number', 20);
            $table->string('network', 10)->nullable();                      // airtel | mtn
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('UGX');
            $table->string('note', 255)->nullable();
            $table->string('status', 20)->default('pending')->index();      // pending | success | failed
            $table->string('failure_code', 80)->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->string('provider_transaction_id', 80)->nullable();
            $table->boolean('prompt_sent')->nullable();
            $table->unsignedBigInteger('initiated_by')->nullable()->index();
            $table->string('officer_region')->nullable();
            $table->string('officer_district')->nullable();
            $table->string('officer_county')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('consumed_at')->nullable()->index();          // set when an application claims it
            $table->string('payable_type', 120)->nullable();
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->string('application_id', 60)->nullable()->index();      // e.g. NK-UMSC1312261234567
            $table->timestamps();

            $table->index(['payable_type', 'payable_id']);
        });

        $now = now();
        foreach (self::MODULES as $module => $label) {
            DB::table('payment_settings')->insert([
                'module' => $module, 'amount' => 500, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $this->seedPermissions($now);
    }

    private function seedPermissions($now): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_permission')) {
            return;
        }

        foreach (self::PERMISSIONS as $p) {
            if (! DB::table('permissions')->where('slug', $p['slug'])->exists()) {
                DB::table('permissions')->insert($p + ['module' => 'Payments', 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        $ids = DB::table('permissions')->whereIn('slug', array_column(self::PERMISSIONS, 'slug'))->pluck('id', 'slug');
        $directorId = DB::table('roles')->where('slug', 'director')->value('id');

        foreach ($directorId ? $ids : [] as $permissionId) {
            if (! DB::table('role_permission')->where('role_id', $directorId)->where('permission_id', $permissionId)->exists()) {
                DB::table('role_permission')->insert([
                    'role_id' => $directorId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_settings');

        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->where('slug', 'like', 'payments.%')->pluck('id');
            if (Schema::hasTable('role_permission')) {
                DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
