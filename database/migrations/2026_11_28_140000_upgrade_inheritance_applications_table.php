<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the Inheritance register up to the same standard as Nikah and Divorce:
 *  - the deceased's nationality / ID document, burial details and a link back to the
 *    Nikah record of the marriage (so the surviving spouse is not typed twice);
 *  - the particulars a national estate register needs: will (wasiyyah), court order /
 *    letters of administration, debts owed TO the estate, dependants and disputes;
 *  - a named list of heirs (inheritance_heirs_members) beside the head-count table;
 *  - lifecycle columns (approved_at, rejected_at, rejection_reason, reviewed_by) that the
 *    public verification page reads, and soft deletes (+ who and why) for the recycle bin;
 *  - fields that used to be hard requirements at database level are relaxed so an imported
 *    or partially-known record is never refused.
 */
return new class extends Migration {
    public function up()
    {
        Schema::table('inheritance_applications', function (Blueprint $table) {
            $add = function (string $column, callable $define) use ($table) {
                if (! Schema::hasColumn('inheritance_applications', $column)) {
                    $define($table);
                }
            };

            // The deceased
            $add('deceased_country', fn ($t) => $t->string('deceased_country', 5)->nullable());
            $add('deceased_id_type', fn ($t) => $t->string('deceased_id_type', 30)->nullable());
            $add('deceased_id_type_other', fn ($t) => $t->string('deceased_id_type_other', 100)->nullable());
            $add('date_of_birth', fn ($t) => $t->date('date_of_birth')->nullable());
            $add('tribe', fn ($t) => $t->string('tribe', 100)->nullable());
            $add('death_certificate_number', fn ($t) => $t->string('death_certificate_number', 60)->nullable());
            $add('burial_place', fn ($t) => $t->string('burial_place', 150)->nullable());
            $add('burial_date', fn ($t) => $t->date('burial_date')->nullable());
            foreach (['district', 'municipality', 'sub_county', 'parish', 'village'] as $level) {
                $add("residence_{$level}", fn ($t) => $t->string("residence_{$level}", 100)->nullable());
            }

            // Marriage link (surviving spouse)
            $add('nikah_application_id', fn ($t) => $t->unsignedBigInteger('nikah_application_id')->nullable()->index());
            $add('nikah_reference', fn ($t) => $t->string('nikah_reference', 50)->nullable()->index());

            // Applicant
            $add('applicant_email', fn ($t) => $t->string('applicant_email', 150)->nullable());
            $add('applicant_address', fn ($t) => $t->string('applicant_address', 200)->nullable());

            // Will, court and disputes
            $add('has_will', fn ($t) => $t->string('has_will', 10)->nullable());
            $add('will_value', fn ($t) => $t->decimal('will_value', 15, 2)->nullable());
            $add('will_beneficiary', fn ($t) => $t->string('will_beneficiary', 200)->nullable());
            $add('will_notes', fn ($t) => $t->string('will_notes', 1000)->nullable());
            $add('court_order', fn ($t) => $t->string('court_order', 10)->nullable());
            $add('court_reference', fn ($t) => $t->string('court_reference', 100)->nullable());
            $add('dispute_status', fn ($t) => $t->string('dispute_status', 10)->nullable());
            $add('dispute_notes', fn ($t) => $t->string('dispute_notes', 1000)->nullable());
            $add('debts_owed_to_estate', fn ($t) => $t->decimal('debts_owed_to_estate', 15, 2)->nullable());

            // Documents
            $add('will_document_path', fn ($t) => $t->string('will_document_path')->nullable());
            $add('family_tree_path', fn ($t) => $t->string('family_tree_path')->nullable());
            $add('lc1_letter_path', fn ($t) => $t->string('lc1_letter_path')->nullable());

            // Lifecycle + recycle bin
            $add('approved_at', fn ($t) => $t->timestamp('approved_at')->nullable());
            $add('rejected_at', fn ($t) => $t->timestamp('rejected_at')->nullable());
            $add('rejection_reason', fn ($t) => $t->string('rejection_reason', 500)->nullable());
            $add('reviewed_by', fn ($t) => $t->unsignedBigInteger('reviewed_by')->nullable());
            $add('deleted_by', fn ($t) => $t->unsignedBigInteger('deleted_by')->nullable());
            $add('deletion_reason', fn ($t) => $t->string('deletion_reason', 500)->nullable());
            if (! Schema::hasColumn('inheritance_applications', 'deleted_at')) {
                $table->softDeletes();
                $table->index('deleted_at');
            }
        });

        // A record is never refused at database level for something the form may legitimately
        // leave blank (a foreign deceased has no Ugandan NIN; an estate may have no funeral bill yet).
        Schema::table('inheritance_applications', function (Blueprint $table) {
            $table->string('deceased_nin')->nullable()->change();
            $table->string('applicant_nin')->nullable()->change();
            $table->string('place_of_death')->nullable()->change();
            $table->text('last_residence')->nullable()->change();
            $table->decimal('funeral_expenses', 15, 2)->nullable()->change();
            $table->string('death_certificate_path')->nullable()->change();
        });

        // Heirs: wives (polygyny splits the spouse's share) and the grandparent / grandchild
        // classes that matter for the Fara'id; name list of heirs lives in its own table.
        Schema::table('inheritance_heirs', function (Blueprint $table) {
            $add = function (string $column, callable $define) use ($table) {
                if (! Schema::hasColumn('inheritance_heirs', $column)) {
                    $define($table);
                }
            };
            $add('spouse_count', fn ($t) => $t->unsignedTinyInteger('spouse_count')->default(0));
            $add('paternal_grandfather_alive', fn ($t) => $t->string('paternal_grandfather_alive', 10)->nullable());
            $add('paternal_grandmother_alive', fn ($t) => $t->string('paternal_grandmother_alive', 10)->nullable());
            $add('maternal_grandmother_alive', fn ($t) => $t->string('maternal_grandmother_alive', 10)->nullable());
            $add('grandsons_count', fn ($t) => $t->unsignedSmallInteger('grandsons_count')->default(0));
            $add('granddaughters_count', fn ($t) => $t->unsignedSmallInteger('granddaughters_count')->default(0));
            $add('paternal_brothers', fn ($t) => $t->unsignedSmallInteger('paternal_brothers')->default(0));
            $add('paternal_sisters', fn ($t) => $t->unsignedSmallInteger('paternal_sisters')->default(0));
            $add('heirs_notes', fn ($t) => $t->string('heirs_notes', 1000)->nullable());
        });

        if (! Schema::hasTable('inheritance_heir_members')) {
            Schema::create('inheritance_heir_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('inheritance_application_id')->constrained()->cascadeOnDelete();
                $table->string('full_name', 150);
                $table->string('relationship', 40);
                $table->string('gender', 10)->nullable();
                $table->date('date_of_birth')->nullable();
                $table->string('nin', 30)->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('guardian_name', 150)->nullable();
                $table->string('notes', 300)->nullable();
                $table->timestamps();
            });
        }

        // Properties: extra detail per asset (title / plot number, ownership share).
        Schema::table('inheritance_properties', function (Blueprint $table) {
            if (! Schema::hasColumn('inheritance_properties', 'reference')) {
                $table->string('reference', 100)->nullable();
            }
            if (! Schema::hasColumn('inheritance_properties', 'ownership_percent')) {
                $table->unsignedTinyInteger('ownership_percent')->default(100);
            }
            if (! Schema::hasColumn('inheritance_properties', 'is_disputed')) {
                $table->boolean('is_disputed')->default(false);
            }
        });

        // Heirs rows were created with these as required strings; relax so edits never fail.
        Schema::table('inheritance_heirs', function (Blueprint $table) {
            $table->string('father_alive')->nullable()->change();
            $table->string('mother_alive')->nullable()->change();
            $table->string('pregnant_heir')->nullable()->change();
            $table->string('minor_heirs')->nullable()->change();
        });
        Schema::table('inheritance_verifications', function (Blueprint $table) {
            $table->string('imam_name')->nullable()->change();
            $table->string('mosque_name')->nullable()->change();
        });

        // Records decided before this migration have no decision date; the last save is the
        // best honest approximation (same approach as the Nikah and Divorce migrations).
        DB::table('inheritance_applications')->where('status', 'accomplished')->whereNull('approved_at')
            ->update(['approved_at' => DB::raw('updated_at')]);
        DB::table('inheritance_applications')->where('status', 'rejected')->whereNull('rejected_at')
            ->update(['rejected_at' => DB::raw('updated_at')]);
    }

    public function down()
    {
        Schema::dropIfExists('inheritance_heir_members');

        Schema::table('inheritance_properties', function (Blueprint $table) {
            $table->dropColumn(array_filter(['reference', 'ownership_percent', 'is_disputed'],
                fn ($c) => Schema::hasColumn('inheritance_properties', $c)));
        });

        Schema::table('inheritance_heirs', function (Blueprint $table) {
            $table->dropColumn(array_filter([
                'spouse_count', 'paternal_grandfather_alive', 'paternal_grandmother_alive', 'maternal_grandmother_alive',
                'grandsons_count', 'granddaughters_count', 'paternal_brothers', 'paternal_sisters', 'heirs_notes',
            ], fn ($c) => Schema::hasColumn('inheritance_heirs', $c)));
        });

        Schema::table('inheritance_applications', function (Blueprint $table) {
            if (Schema::hasColumn('inheritance_applications', 'deleted_at')) {
                $table->dropIndex(['deleted_at']);
                $table->dropSoftDeletes();
            }
            $table->dropColumn(array_filter([
                'deceased_country', 'deceased_id_type', 'deceased_id_type_other', 'date_of_birth', 'tribe',
                'death_certificate_number', 'burial_place', 'burial_date',
                'residence_district', 'residence_municipality', 'residence_sub_county', 'residence_parish', 'residence_village',
                'nikah_application_id', 'nikah_reference', 'applicant_email', 'applicant_address',
                'has_will', 'will_value', 'will_beneficiary', 'will_notes', 'court_order', 'court_reference',
                'dispute_status', 'dispute_notes', 'debts_owed_to_estate',
                'will_document_path', 'family_tree_path', 'lc1_letter_path',
                'approved_at', 'rejected_at', 'rejection_reason', 'reviewed_by', 'deleted_by', 'deletion_reason',
            ], fn ($c) => Schema::hasColumn('inheritance_applications', $c)));
        });
    }
};
