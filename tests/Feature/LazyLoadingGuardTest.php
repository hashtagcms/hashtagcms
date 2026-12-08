<?php

namespace HostAppForLazyLoadingTest {

    use Illuminate\Database\Eloquent\Model;

    /** Stands for a model of the host app: it is not in the HashtagCms namespace. */
    class HostCategory extends Model
    {
        protected $table = 'categories';

        public function site()
        {
            return $this->belongsTo(\HashtagCms\Models\Site::class);
        }
    }
}

namespace HashtagCms\Tests\Feature {

    use HashtagCms\Core\Utils\LazyLoadingGuard;
    use HashtagCms\Models\Category;
    use HashtagCms\Testing\TestCase;
    use HostAppForLazyLoadingTest\HostCategory;
    use Illuminate\Database\LazyLoadingViolationException;
    use Illuminate\Support\Facades\Log;

    /** The lazy loading guard acts on HashtagCMS models only, throws in testing and only logs in production. */
    class LazyLoadingGuardTest extends TestCase
    {
        protected function tearDown(): void
        {
            LazyLoadingGuard::register(true, 'auto', 'testing');
            parent::tearDown();
        }

        public function test_a_hashtagcms_model_throws_in_testing_and_with_eager_loading_does_not(): void
        {
            $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);

            $this->assertNotNull(Category::withoutGlobalScopes()->with('site')->get()->first()->site);

            $this->expectException(LazyLoadingViolationException::class);
            Category::withoutGlobalScopes()->get()->first()->site;
        }

        public function test_a_host_app_model_still_lazy_loads(): void
        {
            $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);

            $categories = HostCategory::query()->get();
            $this->assertGreaterThan(1, $categories->count());
            $this->assertNotNull($categories->first()->site);
        }

        public function test_in_production_it_only_logs_and_the_relation_still_loads(): void
        {
            $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);
            LazyLoadingGuard::register(true, 'auto', 'production');
            Log::spy();

            $this->assertNotNull(Category::withoutGlobalScopes()->get()->first()->site);
            Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, '[site] on [' . Category::class . ']'));
        }
    }
}
