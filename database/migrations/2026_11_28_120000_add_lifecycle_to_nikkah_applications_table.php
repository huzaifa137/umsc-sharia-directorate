<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives a Nikah record a real lifecycle:
 *  - approved_at / rejected_at / rejection_reason / reviewed_by, so the public
 *    verification page can say which stage a record is at and since when;
 *  - soft deletes (+ who and why), so deleting is a recoverable "recycle bin"
 *    step first and a permanent purge only second;
 *  - record_tombstones: a minimal, personal-data-free marker left behind after
 *    a purge, so a printed certificate for an erased record reads "withdrawn"
 *    instead of "never existed".
 */
return new class extends Migration {
    public function up()
    {
        Schema::table('nikkah_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('nikkah_applications', 'approved_at')) {
                $table->timestamp('approved_at')->nullable();
            }
            if (! Schema::hasColumn('nikkah_applications', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable();
            }
            if (! Schema::hasColumn('nikkah_applications', 'rejection_reason')) {
                $table->string('rejection_reason', 500)->nullable();
            }
            if (! Schema::hasColumn('nikkah_applications', 'reviewed_by')) {
                $table->unsignedBigInteger('reviewed_by')->nullable();
            }
            if (! Schema::hasColumn('nikkah_applications', 'deleted_by')) {
                $table->unsignedBigInteger('deleted_by')->nullable();
            }
            if (! Schema::hasColumn('nikkah_applications', 'deletion_reason')) {
                $table->string('deletion_reason', 500)->nullable();
            }
            if (! Schema::hasColumn('nikkah_applications', 'deleted_at')) {
                $table->softDeletes();
                $table->index('deleted_at');
            }
        });

        // Records decided before this migration have no decision date; the
        // last time they were saved is the best honest approximation.
        DB::table('nikkah_applications')->where('status', 'approved')->whereNull('approved_at')
            ->update(['approved_at' => DB::raw('updated_at')]);
        DB::table('nikkah_applications')->where('status', 'rejected')->whereNull('rejected_at')
            ->update(['rejected_at' => DB::raw('updated_at')]);

        if (! Schema::hasTable('record_tombstones')) {
            Schema::create('record_tombstones', function (Blueprint $table) {
                $table->id();
                $table->string('module', 30);
                $table->string('application_id', 50);
                $table->string('status_at_removal', 20)->nullable();
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('removed_by')->nullable();
                $table->string('officer_district', 100)->nullable();
                $table->timestamp('removed_at')->nullable();
                $table->timestamps();

                $table->unique(['module', 'application_id']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('record_tombstones');

        Schema::table('nikkah_applications', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropSoftDeletes();
            $table->dropColumn(['approved_at', 'rejected_at', 'rejection_reason', 'reviewed_by', 'deleted_by', 'deletion_reason']);
        });
    }
};
