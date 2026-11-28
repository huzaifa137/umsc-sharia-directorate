<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the Divorce register up to the same standard as Nikah:
 *  - a link back to the marriage being dissolved (nikah_reference / nikah_application_id),
 *    plus the marriage and divorce dates, so every divorce is tied to a real marriage record;
 *  - the Sharia particulars a national register should hold: reconciliation, iddah (waiting
 *    period), mahr settlement, khul' compensation, faskh ground, child maintenance;
 *  - nationality / ID-document type for non-Ugandan spouses;
 *  - the lifecycle columns the public verification page reads (approved_at, rejected_at,
 *    rejection_reason, reviewed_by) and soft deletes (+ who and why) for the recycle bin;
 *  - address columns relaxed to nullable so a record is never refused for a missing level.
 */
return new class extends Migration {
    public function up()
    {
        Schema::table('divorce_applications', function (Blueprint $table) {
            $add = function (string $column, callable $define) use ($table) {
                if (! Schema::hasColumn('divorce_applications', $column)) {
                    $define($table);
                }
            };

            // Link to the marriage
            $add('nikah_application_id', fn ($t) => $t->unsignedBigInteger('nikah_application_id')->nullable()->index());
            $add('nikah_reference', fn ($t) => $t->string('nikah_reference', 50)->nullable()->index());
            $add('marriage_date', fn ($t) => $t->date('marriage_date')->nullable());
            $add('divorce_date', fn ($t) => $t->date('divorce_date')->nullable()->index());

            // Spouses: nationality and ID document
            foreach (['groom', 'bride'] as $who) {
                $add("{$who}_country", fn ($t) => $t->string("{$who}_country", 5)->nullable());
                $add("{$who}_id_type", fn ($t) => $t->string("{$who}_id_type", 30)->nullable());
                $add("{$who}_id_type_other", fn ($t) => $t->string("{$who}_id_type_other", 100)->nullable());
            }

            // Sharia particulars
            $add('khul_compensation', fn ($t) => $t->unsignedBigInteger('khul_compensation')->nullable());
            $add('faskh_ground', fn ($t) => $t->string('faskh_ground', 60)->nullable());
            $add('reconciliation_attempted', fn ($t) => $t->string('reconciliation_attempted', 10)->nullable());
            $add('reconciliation_details', fn ($t) => $t->text('reconciliation_details')->nullable());
            $add('wife_pregnant', fn ($t) => $t->string('wife_pregnant', 10)->nullable());
            $add('iddah_end_date', fn ($t) => $t->date('iddah_end_date')->nullable());
            $add('mahr_status', fn ($t) => $t->string('mahr_status', 20)->nullable());
            $add('mahr_notes', fn ($t) => $t->string('mahr_notes', 500)->nullable());
            $add('child_maintenance', fn ($t) => $t->string('child_maintenance', 500)->nullable());

            // Lifecycle + recycle bin
            $add('approved_at', fn ($t) => $t->timestamp('approved_at')->nullable());
            $add('rejected_at', fn ($t) => $t->timestamp('rejected_at')->nullable());
            $add('rejection_reason', fn ($t) => $t->string('rejection_reason', 500)->nullable());
            $add('reviewed_by', fn ($t) => $t->unsignedBigInteger('reviewed_by')->nullable());
            $add('deleted_by', fn ($t) => $t->unsignedBigInteger('deleted_by')->nullable());
            $add('deletion_reason', fn ($t) => $t->string('deletion_reason', 500)->nullable());
            if (! Schema::hasColumn('divorce_applications', 'deleted_at')) {
                $table->softDeletes();
                $table->index('deleted_at');
            }
        });

        // Address levels and tribe are no longer hard requirements at the database level
        // (the form still asks for them; an imported or linked record must not be refused).
        $relax = ['tribe', 'municipality', 'sub_county', 'parish', 'village'];
        Schema::table('divorce_applications', function (Blueprint $table) use ($relax) {
            foreach (['groom', 'bride'] as $who) {
                foreach ($relax as $suffix) {
                    if (Schema::hasColumn('divorce_applications', "{$who}_{$suffix}")) {
                        $table->string("{$who}_{$suffix}")->nullable()->change();
                    }
                }
            }
        });

        // Records decided before this migration have no decision date; the last save is the
        // best honest approximation (same approach as the Nikah lifecycle migration).
        DB::table('divorce_applications')->where('status', 'accomplished')->whereNull('approved_at')
            ->update(['approved_at' => DB::raw('updated_at')]);
        DB::table('divorce_applications')->where('status', 'rejected')->whereNull('rejected_at')
            ->update(['rejected_at' => DB::raw('updated_at')]);
    }

    public function down()
    {
        Schema::table('divorce_applications', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropSoftDeletes();
            $table->dropColumn(array_filter([
                'nikah_application_id', 'nikah_reference', 'marriage_date', 'divorce_date',
                'groom_country', 'groom_id_type', 'groom_id_type_other',
                'bride_country', 'bride_id_type', 'bride_id_type_other',
                'khul_compensation', 'faskh_ground', 'reconciliation_attempted', 'reconciliation_details',
                'wife_pregnant', 'iddah_end_date', 'mahr_status', 'mahr_notes', 'child_maintenance',
                'approved_at', 'rejected_at', 'rejection_reason', 'reviewed_by', 'deleted_by', 'deletion_reason',
            ], fn ($c) => Schema::hasColumn('divorce_applications', $c)));
        });
    }
};
