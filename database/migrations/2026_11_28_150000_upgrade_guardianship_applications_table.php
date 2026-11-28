<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the Guardianship register up to the same standard as Nikah, Divorce and Inheritance:
 *  - a structured guardian address (district down to village) and nationality / ID-document type,
 *    so a non-Ugandan guardian is not forced into a Ugandan NIN;
 *  - the particulars a guardianship file needs: relationship detail, marital status, occupation,
 *    criminal-record details, who the ward lives with, family consent, ward property,
 *    the will behind a testamentary appointment, the reason for an emergency one, and how long
 *    a time-limited guardianship runs (plus the date it expires);
 *  - witnesses with telephone and address, and the supporting documents (death certificate,
 *    LC1 letter, court order, will);
 *  - the lifecycle columns the public verification page reads (approved_at, rejected_at,
 *    rejection_reason, reviewed_by) and soft deletes (+ who and why) for the recycle bin;
 *  - father's name and the guardian's address relaxed to nullable, so an abandoned child with
 *    an unknown father, or an address given only as levels, is never refused by the database.
 */
return new class extends Migration {
    public function up()
    {
        Schema::table('guardianship_applications', function (Blueprint $table) {
            $add = function (string $column, callable $define) use ($table) {
                if (! Schema::hasColumn('guardianship_applications', $column)) {
                    $define($table);
                }
            };

            // Ward
            $add('ward_country', fn ($t) => $t->string('ward_country', 5)->nullable());
            $add('lives_with_guardian', fn ($t) => $t->string('lives_with_guardian', 10)->nullable());
            $add('household_size', fn ($t) => $t->unsignedTinyInteger('household_size')->nullable());
            $add('ward_has_property', fn ($t) => $t->string('ward_has_property', 10)->nullable());
            $add('ward_property_summary', fn ($t) => $t->text('ward_property_summary')->nullable());

            // Guardian: identity, nationality, circumstances
            $add('guardian_country', fn ($t) => $t->string('guardian_country', 5)->nullable());
            $add('guardian_id_type', fn ($t) => $t->string('guardian_id_type', 30)->nullable());
            $add('guardian_id_type_other', fn ($t) => $t->string('guardian_id_type_other', 100)->nullable());
            $add('guardian_email', fn ($t) => $t->string('guardian_email', 150)->nullable());
            $add('guardian_occupation', fn ($t) => $t->string('guardian_occupation', 150)->nullable());
            $add('guardian_marital_status', fn ($t) => $t->string('guardian_marital_status', 20)->nullable());
            $add('relationship_detail', fn ($t) => $t->string('relationship_detail', 100)->nullable());
            $add('criminal_record_details', fn ($t) => $t->text('criminal_record_details')->nullable());

            // Guardian: structured address (guardian_address keeps a composed copy for old screens and reports)
            $add('guardian_tribe', fn ($t) => $t->string('guardian_tribe', 100)->nullable());
            $add('guardian_district', fn ($t) => $t->string('guardian_district', 100)->nullable()->index());
            $add('guardian_municipality', fn ($t) => $t->string('guardian_municipality', 100)->nullable());
            $add('guardian_sub_county', fn ($t) => $t->string('guardian_sub_county', 100)->nullable());
            $add('guardian_parish', fn ($t) => $t->string('guardian_parish', 100)->nullable());
            $add('guardian_village', fn ($t) => $t->string('guardian_village', 100)->nullable());
            $add('guardian_plot_number', fn ($t) => $t->string('guardian_plot_number', 60)->nullable());

            // How and why the guardian is appointed
            $add('testator_name', fn ($t) => $t->string('testator_name', 150)->nullable());
            $add('will_date', fn ($t) => $t->date('will_date')->nullable());
            $add('emergency_reason', fn ($t) => $t->text('emergency_reason')->nullable());
            $add('family_consent', fn ($t) => $t->string('family_consent', 20)->nullable());
            $add('family_consent_notes', fn ($t) => $t->string('family_consent_notes', 500)->nullable());

            // Term
            $add('duration_months', fn ($t) => $t->unsignedSmallInteger('duration_months')->nullable());
            $add('expiry_date', fn ($t) => $t->date('expiry_date')->nullable()->index());

            // Authority and witnesses
            $add('qadhi_area', fn ($t) => $t->string('qadhi_area', 150)->nullable());
            foreach ([1, 2] as $i) {
                $add("witness{$i}_phone", fn ($t) => $t->string("witness{$i}_phone", 20)->nullable());
                $add("witness{$i}_address", fn ($t) => $t->string("witness{$i}_address", 200)->nullable());
            }

            // Supporting documents (stored under guardianship/)
            $add('death_certificate_path', fn ($t) => $t->string('death_certificate_path')->nullable());
            $add('lc1_letter_path', fn ($t) => $t->string('lc1_letter_path')->nullable());
            $add('court_order_path', fn ($t) => $t->string('court_order_path')->nullable());
            $add('will_document_path', fn ($t) => $t->string('will_document_path')->nullable());

            // Lifecycle + recycle bin
            $add('approved_at', fn ($t) => $t->timestamp('approved_at')->nullable());
            $add('rejected_at', fn ($t) => $t->timestamp('rejected_at')->nullable());
            $add('rejection_reason', fn ($t) => $t->string('rejection_reason', 500)->nullable());
            $add('reviewed_by', fn ($t) => $t->unsignedBigInteger('reviewed_by')->nullable());
            $add('deleted_by', fn ($t) => $t->unsignedBigInteger('deleted_by')->nullable());
            $add('deletion_reason', fn ($t) => $t->string('deletion_reason', 500)->nullable());
            if (! Schema::hasColumn('guardianship_applications', 'deleted_at')) {
                $table->softDeletes();
                $table->index('deleted_at');
            }
        });

        // A child with an unknown father has no name to record; the guardian's address may now be
        // held as separate levels. (The form still asks for both; imports and old rows are not refused.)
        // Plain SQL, not ->change(), so the migration needs no doctrine/dbal and cannot touch the ENUM columns.
        DB::statement('ALTER TABLE guardianship_applications MODIFY father_name VARCHAR(255) NULL');
        DB::statement('ALTER TABLE guardianship_applications MODIFY guardian_address TEXT NULL');

        // Records decided before this migration have no decision date; the last save is the best
        // honest approximation (same approach as the Nikah, Divorce and Inheritance migrations).
        DB::table('guardianship_applications')->whereIn('status', ['accomplished', 'active'])->whereNull('approved_at')
            ->update(['approved_at' => DB::raw('updated_at')]);
        DB::table('guardianship_applications')->where('status', 'rejected')->whereNull('rejected_at')
            ->update(['rejected_at' => DB::raw('updated_at')]);
    }

    public function down()
    {
        Schema::table('guardianship_applications', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropSoftDeletes();
            $table->dropColumn(array_values(array_filter([
                'ward_country', 'lives_with_guardian', 'household_size', 'ward_has_property', 'ward_property_summary',
                'guardian_country', 'guardian_id_type', 'guardian_id_type_other', 'guardian_email', 'guardian_occupation',
                'guardian_marital_status', 'relationship_detail', 'criminal_record_details',
                'guardian_tribe', 'guardian_district', 'guardian_municipality', 'guardian_sub_county', 'guardian_parish',
                'guardian_village', 'guardian_plot_number',
                'testator_name', 'will_date', 'emergency_reason', 'family_consent', 'family_consent_notes',
                'duration_months', 'expiry_date', 'qadhi_area',
                'witness1_phone', 'witness1_address', 'witness2_phone', 'witness2_address',
                'death_certificate_path', 'lc1_letter_path', 'court_order_path', 'will_document_path',
                'approved_at', 'rejected_at', 'rejection_reason', 'reviewed_by', 'deleted_by', 'deletion_reason',
            ], fn ($c) => Schema::hasColumn('guardianship_applications', $c))));
        });
    }
};
