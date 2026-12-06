<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // sqlite has no fixed-width integer types (tinyint/int share INTEGER
        // affinity), so there is nothing to alter there.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        // The schema builder writes the right ALTER for MySQL/MariaDB and PostgreSQL (MODIFY is MySQL only).
        Schema::table('pages', function (Blueprint $table) {
            $table->integer('position')->nullable()->default(0)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('pages', function (Blueprint $table) {
            $table->tinyInteger('position')->nullable()->default(0)->change();
        });
    }
};
