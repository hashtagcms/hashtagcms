<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('category_props')) {
            return; // Some sites had this table before HashtagCMS did: it is used as it is.
        }

        Schema::create('category_props', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('');
            $table->string('description')->default('');
            $table->string('value', 300)->default('');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations. A table with rows is kept: it may be older than this migration, with the site's own data.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('category_props') && DB::table('category_props')->doesntExist()) {
            Schema::drop('category_props');
        }
    }
};
