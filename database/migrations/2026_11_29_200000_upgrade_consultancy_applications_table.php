<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the Consultancy register up to the same standard as Nikah, Divorce, Inheritance and Guardianship:
 *  - a structured applicant address (district down to village) and nationality / ID-document type,
 *    so a non-Ugandan applicant is not forced into a Ugandan NIN (the NIN stays optional);
 *  - who is asking: for themselves, or on behalf of someone else (with that person's name and relationship);
 *  - the particulars of the matter: urgency, how the applicant wants to be advised, a preferred date,
 *    whether another party is involved, and who referred them;
 *  - the follow-up date the reviewer sets, and the supporting documents (ID copy, attachment);
 *  - lifecycle columns (rejected_at, rejection_reason) and soft deletes (+ who and why) for the recycle bin.
 * Every column is added only if it is missing, so the migration is safe to run twice.
 */
return new class extends Migration {
    public function up()
    {
        Schema::table('consultancy_applications', function (Blueprint $table) {
            $add = function (string $column, callable $define) use ($table) {
                if (! Schema::hasColumn('consultancy_applications', $column)) {
                    $define($table);
                }
            };

            // Applicant: identity and nationality
            $add('applicant_gender', fn ($t) => $t->string('applicant_gender', 10)->nullable());
            $add('applicant_country', fn ($t) => $t->string('applicant_country', 5)->nullable());
            $add('applicant_id_type', fn ($t) => $t->string('applicant_id_type', 30)->nullable());
            $add('applicant_id_type_other', fn ($t) => $t->string('applicant_id_type_other', 100)->nullable());

            // Applicant: structured address (applicant_address keeps a composed copy for old screens and reports)
            $add('applicant_district', fn ($t) => $t->string('applicant_district', 100)->nullable()->index());
            $add('applicant_municipality', fn ($t) => $t->string('applicant_municipality', 100)->nullable());
            $add('applicant_sub_county', fn ($t) => $t->string('applicant_sub_county', 100)->nullable());
            $add('applicant_parish', fn ($t) => $t->string('applicant_parish', 100)->nullable());
            $add('applicant_village', fn ($t) => $t->string('applicant_village', 100)->nullable());

            // Who is asking
            $add('capacity', fn ($t) => $t->string('capacity', 20)->nullable());
            $add('on_behalf_name', fn ($t) => $t->string('on_behalf_name', 150)->nullable());
            $add('on_behalf_relationship', fn ($t) => $t->string('on_behalf_relationship', 100)->nullable());

            // The matter and how it should be handled
            $add('urgency', fn ($t) => $t->string('urgency', 20)->nullable()->index());
            $add('consultation_mode', fn ($t) => $t->string('consultation_mode', 20)->nullable());
            $add('preferred_date', fn ($t) => $t->date('preferred_date')->nullable());
            $add('other_party_involved', fn ($t) => $t->string('other_party_involved', 10)->nullable());
            $add('other_party_details', fn ($t) => $t->text('other_party_details')->nullable());
            $add('referral_source', fn ($t) => $t->string('referral_source', 30)->nullable());
            $add('referral_detail', fn ($t) => $t->string('referral_detail', 150)->nullable());
            $add('mosque_name', fn ($t) => $t->string('mosque_name', 150)->nullable());
            $add('follow_up_date', fn ($t) => $t->date('follow_up_date')->nullable());

            // Supporting documents (stored under consultancy/)
            $add('id_document_path', fn ($t) => $t->string('id_document_path')->nullable());

            // Lifecycle + recycle bin
            $add('rejected_at', fn ($t) => $t->timestamp('rejected_at')->nullable());
            $add('rejection_reason', fn ($t) => $t->string('rejection_reason', 500)->nullable());
            $add('deleted_by', fn ($t) => $t->unsignedBigInteger('deleted_by')->nullable());
            $add('deletion_reason', fn ($t) => $t->string('deletion_reason', 500)->nullable());
            if (! Schema::hasColumn('consultancy_applications', 'deleted_at')) {
                $table->softDeletes();
                $table->index('deleted_at');
            }
        });

        // The address is now composed from separate levels and can be longer than 255 characters.
        // Plain SQL (not ->change()) so no doctrine/dbal is needed; skipped on SQLite, where text is unbounded anyway.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE consultancy_applications MODIFY applicant_address TEXT NULL');
        }

        // Records decided before this migration have no rejection date; the last save is the best honest approximation.
        DB::table('consultancy_applications')->where('status', 'rejected')->whereNull('rejected_at')
            ->update(['rejected_at' => DB::raw('updated_at')]);
    }

    public function down()
    {
        Schema::table('consultancy_applications', function (Blueprint $table) {
            if (Schema::hasColumn('consultancy_applications', 'deleted_at')) {
                $table->dropIndex(['deleted_at']);
                $table->dropSoftDeletes();
            }
            $table->dropColumn(array_values(array_filter([
                'applicant_gender', 'applicant_country', 'applicant_id_type', 'applicant_id_type_other',
                'applicant_district', 'applicant_municipality', 'applicant_sub_county', 'applicant_parish', 'applicant_village',
                'capacity', 'on_behalf_name', 'on_behalf_relationship',
                'urgency', 'consultation_mode', 'preferred_date', 'other_party_involved', 'other_party_details',
                'referral_source', 'referral_detail', 'mosque_name', 'follow_up_date',
                'id_document_path', 'rejected_at', 'rejection_reason', 'deleted_by', 'deletion_reason',
            ], fn ($c) => Schema::hasColumn('consultancy_applications', $c))));
        });
    }
};
