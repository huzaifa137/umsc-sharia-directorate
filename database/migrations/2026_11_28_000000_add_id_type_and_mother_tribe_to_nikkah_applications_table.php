<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('nikkah_applications', function (Blueprint $table) {
            // Non-Ugandan spouses give a passport / refugee / permit number instead of a NIN.
            // The number itself is still stored in groomNIN / brideNIN.
            $table->string('groom_id_type', 30)->nullable()->after('groomNIN');
            $table->string('groom_id_type_other', 100)->nullable()->after('groom_id_type');
            $table->string('bride_id_type', 30)->nullable()->after('brideNIN');
            $table->string('bride_id_type_other', 100)->nullable()->after('bride_id_type');

            // Mothers now carry a tribe (replaces the removed maiden name field).
            $table->string('groomMotherTribe', 100)->nullable()->after('groomMotherDistrict');
            $table->string('brideMotherTribe', 100)->nullable()->after('brideMotherDistrict');
        });
    }

    public function down()
    {
        Schema::table('nikkah_applications', function (Blueprint $table) {
            $table->dropColumn([
                'groom_id_type', 'groom_id_type_other',
                'bride_id_type', 'bride_id_type_other',
                'groomMotherTribe', 'brideMotherTribe',
            ]);
        });
    }
};
