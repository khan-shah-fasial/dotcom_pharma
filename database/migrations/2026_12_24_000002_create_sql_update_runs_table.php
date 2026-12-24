<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which sqlupdates data files have run here ("php artisan sqlupdates:run"). Same as sqlupdates/sql_update_runs_table.sql. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sql_update_runs')) {
            Schema::create('sql_update_runs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('file', 191)->unique();
                $table->char('checksum', 64);
                $table->timestamp('ran_at')->nullable();
            });
        }
    }

    /** Left in place: it is the record of what has been run on this database. */
    public function down(): void
    {
    }
};
