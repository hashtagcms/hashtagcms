<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Column => how to add it. A column that a site already has is used as it is. */
    private function columns(): array
    {
        return [
            'page' => fn (Blueprint $table) => $table->string('page')->nullable()->comment('The page the item is for; empty = every page'),
            'menu_category' => fn (Blueprint $table) => $table->string('menu_category', 60)->nullable(),
            'mobile_action' => fn (Blueprint $table) => $table->text('mobile_action')->nullable()->comment('What a mobile app does when the item is tapped'),
            'icons_css' => fn (Blueprint $table) => $table->text('icons_css')->nullable(),
            'icon' => fn (Blueprint $table) => $table->string('icon')->nullable(),
            'link_tag_image' => fn (Blueprint $table) => $table->string('link_tag_image')->nullable(),
            'target_version' => fn (Blueprint $table) => $table->string('target_version', 50)->nullable(),
            'platform_id' => fn (Blueprint $table) => $table->foreignId('platform_id')->nullable()->comment('Empty = every platform')
                ->constrained('platforms')->cascadeOnDelete(),
            'login_required' => fn (Blueprint $table) => $table->tinyInteger('login_required')->nullable()->default(0),
        ];
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        foreach ($this->columns() as $name => $add) {
            if (! Schema::hasColumn('menu_managers', $name)) {
                Schema::table('menu_managers', $add);
            }
        }
    }

    /**
     * Reverse the migrations. What holds data is kept: it may be older than this migration.
     *
     * @return void
     */
    public function down()
    {
        foreach (array_keys($this->columns()) as $name) {
            if (Schema::hasColumn('menu_managers', $name)
                && DB::table('menu_managers')->whereNotNull($name)->distinct()->pluck($name)->filter()->isEmpty()) {
                $isForeign = collect(Schema::getForeignKeys('menu_managers'))->contains(fn (array $key) => $key['columns'] === [$name]);
                Schema::table('menu_managers', function (Blueprint $table) use ($name, $isForeign) {
                    if ($isForeign) {
                        $table->dropForeign([$name]);
                    }
                    $table->dropColumn($name);
                });
            }
        }
    }
};
