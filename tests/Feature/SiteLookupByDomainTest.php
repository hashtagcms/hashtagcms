<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Main\InfoLoader;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\DB;

/** A request is served the site on its domain; the CONTEXT fallback is used only when no site has the domain. */
class SiteLookupByDomainTest extends TestCase
{
    public function test_the_site_on_the_domain_wins_over_the_context_fallback(): void
    {
        $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);
        $first = Site::first();
        $secondId = DB::table('sites')->insertGetId([
            'name' => 'Shop', 'context' => 'shop-lookup', 'domain' => 'shop-lookup.test',
            'category_id' => $first->category_id, 'theme_id' => $first->theme_id, 'platform_id' => $first->platform_id,
            'lang_id' => $first->lang_id, 'country_id' => $first->country_id, 'currency_id' => $first->currency_id,
        ]);

        try {
            $loader = app(InfoLoader::class);
            // CONTEXT names site 1, the request is for the shop's domain: the shop must be served.
            $this->assertSame($secondId, $loader->geSiteInfoByContextAndDomain($first->context, 'shop-lookup.test', 'shop-lookup.test')->id);
            // No site on the domain: the context decides.
            $this->assertSame($first->id, $loader->geSiteInfoByContextAndDomain($first->context, 'nowhere.test', 'nowhere.test')->id);
            $this->assertNull($loader->geSiteInfoByContextAndDomain('', 'nowhere.test', 'nowhere.test'));
        } finally {
            DB::table('sites')->where('id', $secondId)->delete();
        }
    }
}
