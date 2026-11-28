<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers exactly which rows the demo seeders created.
 *
 * Re-running the seeders deletes only the rows listed here and inserts the default
 * set again, so records that officers entered by hand are never touched. Application
 * IDs stay in the real format (NK-UMSC..., DV-UMSC...), which keeps certificate
 * verification and search working on demo records.
 *
 * The seeder also creates this table by itself if it is missing, so running the
 * migration first is optional.
 */
return new class extends Migration {
    public function up()
    {
        if (Schema::hasTable('demo_seed_registry')) {
            return;
        }

        Schema::create('demo_seed_registry', function (Blueprint $table) {
            $table->id();
            $table->string('module', 30);
            $table->unsignedBigInteger('record_id');
            $table->timestamps();

            $table->unique(['module', 'record_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('demo_seed_registry');
    }
};
