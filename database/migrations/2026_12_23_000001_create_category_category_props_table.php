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
        if (Schema::hasTable('category_category_props')) {
            return; // Some sites had this table before HashtagCMS did: it is used as it is.
        }

        Schema::create('category_category_props', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('category_id', false, true);
            $table->bigInteger('category_prop_id', false, true);
            $table->bigInteger('site_id', false, true);
            $table->bigInteger('platform_id', false, true);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->softDeletes();
        });

        Schema::table('category_category_props', function (Blueprint $table) {
            $table->foreign('category_prop_id')
                ->references('id')
                ->on('category_props')
                ->onDelete('cascade');

            $table->foreign('category_id')
                ->references('id')
                ->on('categories')
                ->onDelete('cascade');

            $table->index(['id', 'category_id'], 'id_category_id_idx');
        });

        Schema::table('category_category_props', function (Blueprint $table) {
            $table->foreign('site_id')
                ->references('id')
                ->on('sites')
                ->onDelete('cascade');

            $table->foreign('platform_id')
                ->references('id')
                ->on('platforms')
                ->onDelete('cascade');

            $table->index(['site_id'], 'site_idx');
            $table->index(['platform_id'], 'platform_idx');
        });
    }

    /**
     * Reverse the migrations. A table with rows is kept: it may be older than this migration, with the site's own data.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('category_category_props') && DB::table('category_category_props')->doesntExist()) {
            Schema::drop('category_category_props');
        }
    }
};
