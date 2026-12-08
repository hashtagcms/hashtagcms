<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Http\Controllers\CommentController;
use HashtagCms\Models\Comment;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The frontend's comment list (comment/getComments): never the commenters' e-mail addresses, a category alone is
 * enough, and a bad order is ignored.
 */
class FrontendCommentListTest extends TestCase
{
    private int $siteId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCmsDataIfEmpty(); // the shared SQLite may have been emptied by a test run before this one
        $site = Site::first();
        if ($site === null) {
            $this->markTestSkipped('No site seeded in the test database.');
        }
        $this->siteId = (int) $site->id;
        session([\HashtagCms\Core\Utils\CacheKeys::CMS_SITE_ID => $this->siteId]); // the site SiteScope reads
        DB::beginTransaction();
        foreach ([['First', 900001, 900001], ['Second', 900001, 900001], ['Other page', 900001, 900002]] as [$text, $cat, $page]) {
            Comment::withoutGlobalScope(SiteScope::class)->insert([
                'site_id' => $this->siteId, 'name' => 'Ann', 'email' => 'ann@example.com', 'comment' => $text,
                'category_id' => $cat, 'page_id' => $page, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function list(array $query): array
    {
        $request = Request::create('/comment/getComments', 'GET', $query);

        return (new CommentController($request))->getComments($request);
    }

    public function test_the_list_has_no_email_addresses(): void
    {
        $rows = $this->list(['page_id' => 900001]);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('email', $row);
            $this->assertSame('Ann', $row['name']);
        }
    }

    public function test_a_category_alone_lists_its_comments(): void
    {
        $this->assertCount(3, $this->list(['category_id' => 900001]));
    }

    public function test_order_is_asc_or_desc_and_anything_else_is_desc(): void
    {
        $this->assertSame('First', $this->list(['page_id' => 900001, 'order' => 'asc'])[0]['comment']);
        $this->assertSame('Second', $this->list(['page_id' => 900001])[0]['comment']);
        $this->assertSame('Second', $this->list(['page_id' => 900001, 'order' => 'id; drop table x'])[0]['comment']);
    }

    public function test_no_ids_or_bad_ids_give_an_empty_list(): void
    {
        $this->assertSame([], $this->list([]));
        $this->assertSame([], $this->list(['page_id' => 'abc', 'category_id' => '']));
    }
}
