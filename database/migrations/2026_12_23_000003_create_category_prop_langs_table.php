<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional translations of category_props: a null column, or no row for a language, means category_props' own text.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('category_prop_langs')) {
            return;
        }

        Schema::create('category_prop_langs', function (Blueprint $table) {
            $table->bigInteger('category_prop_id', false, true);
            $table->bigInteger('lang_id', false, true);
            $table->string('value', 300)->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        //Relation
        Schema::table('category_prop_langs', function (Blueprint $table) {
            $table->foreign('category_prop_id')
                ->references('id')
                ->on('category_props')
                ->onDelete('cascade');

            $table->primary(['category_prop_id', 'lang_id']);
        });
    }

    /**
     * Reverse the migrations. A table with rows is kept: it may be older than this migration, with the site's own data.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('category_prop_langs') && DB::table('category_prop_langs')->doesntExist()) {
            Schema::drop('category_prop_langs');
        }
    }
};
