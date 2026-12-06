<?php

use Illuminate\Database\Migrations\Migration;

/** A package migration that fails, to check that cms:install shows the real error. */
return new class extends Migration
{
    public function up(): void
    {
        throw new RuntimeException('Broken sample package: this migration always fails.');
    }

    public function down(): void
    {
    }
};
