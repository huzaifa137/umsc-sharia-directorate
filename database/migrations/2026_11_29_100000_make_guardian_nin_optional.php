<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The guardian's NIN / ID number is optional on a guardianship application, so the column
 * has to accept NULL (it was created NOT NULL). Needs doctrine/dbal on Laravel < 10.
 */
return new class extends Migration {
    public function up()
    {
        if (Schema::hasColumn('guardianship_applications', 'guardian_nin')) {
            Schema::table('guardianship_applications', function (Blueprint $table) {
                $table->string('guardian_nin')->nullable()->change();
            });
        }
    }

    public function down()
    {
        // Left nullable on purpose: rows saved without a NIN would break a NOT NULL column.
    }
};
