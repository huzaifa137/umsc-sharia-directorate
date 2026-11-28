<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the Converts register up to the same standard as Nikah, Divorce and Inheritance:
 *  - the convert's identity (gender, nationality / ID document, NIN, tribe, marital status,
 *    email, photograph) and the full Uganda address cascade (sub county, parish, village);
 *  - consent details for a convert who is still a minor;
 *  - the shahada: masjid, officiating imam, and two witnesses;
 *  - the sponsor (guardian_* columns are kept for the sponsor so reports and certificates
 *    keep working) with phone, relationship and address;
 *  - post-conversion support (family awareness, support needed);
 *  - the lifecycle columns the public verification page reads (approved_at, rejected_at,
 *    rejection_reason, reviewed_by) and soft deletes (+ who and why) for the recycle bin;
 *  - the columns that used to be hard requirements are relaxed to nullable, so a record is
 *    never refused for a missing detail (the form still asks for the ones that matter).
 * New applications start as "submitted", like every other service; older "pending" rows are
 * converted, and the odd "approved"/"completed" values the old update form allowed become
 * "accomplished".
 */
return new class extends Migration {
    public function up()
    {
        Schema::table('convert_applications', function (Blueprint $table) {
            $add = function (string $column, callable $define) use ($table) {
                if (! Schema::hasColumn('convert_applications', $column)) {
                    $define($table);
                }
            };

            // Identity
            $add('gender', fn ($t) => $t->string('gender', 10)->nullable());
            $add('country', fn ($t) => $t->string('country', 5)->nullable());
            $add('id_type', fn ($t) => $t->string('id_type', 30)->nullable());
            $add('id_type_other', fn ($t) => $t->string('id_type_other', 100)->nullable());
            $add('nin', fn ($t) => $t->string('nin', 20)->nullable()->index());
            $add('tribe', fn ($t) => $t->string('tribe', 100)->nullable());
            $add('marital_status', fn ($t) => $t->string('marital_status', 20)->nullable());
            $add('email', fn ($t) => $t->string('email', 150)->nullable());
            $add('former_denomination', fn ($t) => $t->string('former_denomination', 100)->nullable());
            $add('photo_path', fn ($t) => $t->string('photo_path')->nullable());

            // Address (district and county already exist)
            $add('sub_county', fn ($t) => $t->string('sub_county', 100)->nullable());
            $add('parish', fn ($t) => $t->string('parish', 100)->nullable());
            $add('village', fn ($t) => $t->string('village', 100)->nullable());

            // Consent when the convert is under 18
            $add('consent_given_by', fn ($t) => $t->string('consent_given_by', 150)->nullable());
            $add('consent_relationship', fn ($t) => $t->string('consent_relationship', 40)->nullable());
            $add('consent_phone', fn ($t) => $t->string('consent_phone', 20)->nullable());

            // The shahada
            $add('mosque_name', fn ($t) => $t->string('mosque_name', 150)->nullable());
            $add('imam_name', fn ($t) => $t->string('imam_name', 150)->nullable());
            $add('imam_reg', fn ($t) => $t->string('imam_reg', 60)->nullable());
            foreach ([1, 2] as $i) {
                $add("w{$i}_given_name", fn ($t) => $t->string("w{$i}_given_name", 100)->nullable());
                $add("w{$i}_surname", fn ($t) => $t->string("w{$i}_surname", 100)->nullable());
                $add("w{$i}_nin", fn ($t) => $t->string("w{$i}_nin", 20)->nullable());
                $add("w{$i}_phone", fn ($t) => $t->string("w{$i}_phone", 20)->nullable());
                $add("w{$i}_address", fn ($t) => $t->string("w{$i}_address", 200)->nullable());
            }

            // Sponsor (the guardian_* columns hold the sponsor's name, job, declaration)
            $add('guardian_phone', fn ($t) => $t->string('guardian_phone', 20)->nullable());
            $add('guardian_relationship', fn ($t) => $t->string('guardian_relationship', 40)->nullable());
            $add('guardian_address', fn ($t) => $t->string('guardian_address', 200)->nullable());

            // Support after conversion
            $add('family_aware', fn ($t) => $t->string('family_aware', 10)->nullable());
            $add('support_needed', fn ($t) => $t->string('support_needed', 60)->nullable());
            $add('support_notes', fn ($t) => $t->string('support_notes', 500)->nullable());

            // Lifecycle + recycle bin
            $add('approved_at', fn ($t) => $t->timestamp('approved_at')->nullable());
            $add('rejected_at', fn ($t) => $t->timestamp('rejected_at')->nullable());
            $add('rejection_reason', fn ($t) => $t->string('rejection_reason', 500)->nullable());
            $add('reviewed_by', fn ($t) => $t->unsignedBigInteger('reviewed_by')->nullable());
            $add('deleted_by', fn ($t) => $t->unsignedBigInteger('deleted_by')->nullable());
            $add('deletion_reason', fn ($t) => $t->string('deletion_reason', 500)->nullable());
            if (! Schema::hasColumn('convert_applications', 'deleted_at')) {
                $table->softDeletes();
                $table->index('deleted_at');
            }
        });

        // These were NOT NULL in the first version of the table.
        Schema::table('convert_applications', function (Blueprint $table) {
            foreach (['former_religion', 'occupation', 'current_residence', 'contact', 'father_name', 'mother_name', 'county', 'district'] as $column) {
                if (Schema::hasColumn('convert_applications', $column)) {
                    $table->string($column)->nullable()->change();
                }
            }
            if (Schema::hasColumn('convert_applications', 'home_address')) {
                $table->text('home_address')->nullable()->change();
            }
            if (Schema::hasColumn('convert_applications', 'date_of_birth')) {
                $table->date('date_of_birth')->nullable()->change();
            }
        });

        // Status vocabulary: submitted -> accomplished | rejected, like the other services.
        DB::table('convert_applications')->where('status', 'pending')->update(['status' => 'submitted']);
        DB::table('convert_applications')->whereIn('status', ['approved', 'completed'])->update(['status' => 'accomplished']);

        // Records decided before this migration have no decision date; the last save is the
        // best honest approximation (same approach as the Nikah and Divorce migrations).
        DB::table('convert_applications')->where('status', 'accomplished')->whereNull('approved_at')
            ->update(['approved_at' => DB::raw('updated_at')]);
        DB::table('convert_applications')->where('status', 'rejected')->whereNull('rejected_at')
            ->update(['rejected_at' => DB::raw('updated_at')]);
    }

    public function down()
    {
        DB::table('convert_applications')->where('status', 'submitted')->update(['status' => 'pending']);

        Schema::table('convert_applications', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropSoftDeletes();
            $table->dropColumn(array_filter([
                'gender', 'country', 'id_type', 'id_type_other', 'nin', 'tribe', 'marital_status', 'email',
                'former_denomination', 'photo_path', 'sub_county', 'parish', 'village',
                'consent_given_by', 'consent_relationship', 'consent_phone',
                'mosque_name', 'imam_name', 'imam_reg',
                'w1_given_name', 'w1_surname', 'w1_nin', 'w1_phone', 'w1_address',
                'w2_given_name', 'w2_surname', 'w2_nin', 'w2_phone', 'w2_address',
                'guardian_phone', 'guardian_relationship', 'guardian_address',
                'family_aware', 'support_needed', 'support_notes',
                'approved_at', 'rejected_at', 'rejection_reason', 'reviewed_by', 'deleted_by', 'deletion_reason',
            ], fn ($c) => Schema::hasColumn('convert_applications', $c)));
        });
    }
};
