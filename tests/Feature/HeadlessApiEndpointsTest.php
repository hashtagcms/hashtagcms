<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Core\Utils\InternalKey;
use HashtagCms\Http\Controllers\Api\PasswordController;
use HashtagCms\Models\Comment;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/**
 * The API endpoints a headless frontend (PHP externals, or the Java frontend in api mode) needs: comments, password
 * reset and one blog story. The Java edition answers the same.
 */
class HeadlessApiEndpointsTest extends TestCase
{
    private const KEY = 'test-internal-key';

    private string $prefix;

    private ?Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');
        $this->seedCmsDataIfEmpty(); // the shared SQLite may have been emptied by a test run before this one
        $this->site = Site::first();
        if ($this->site === null) {
            $this->markTestSkipped('No site seeded in the test database.');
        }
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function url(string $path): string
    {
        return "/{$this->prefix}/public/{$path}";
    }

    // ---- comments ---------------------------------------------------------------------------------------------

    public function test_comment_is_saved_for_the_named_site_and_listed_without_emails(): void
    {
        $this->postJson($this->url('common/v1/comment'), [
            'site' => $this->site->context, 'name' => 'Ann', 'email' => 'ann@example.com',
            'comment' => 'Nice<script>alert(1)</script>!', 'category_id' => 2, 'page_id' => 3,
        ])->assertOk()->assertJson(['success' => true, 'site_id' => $this->site->id]);

        $saved = Comment::withoutGlobalScope(SiteScope::class)->latest('id')->first();
        $this->assertSame((int) $this->site->id, (int) $saved->site_id);
        $this->assertStringNotContainsString('<script>', $saved->comment);
        $this->assertNull($saved->user_id);

        $rows = $this->getJson($this->url('common/v1/comments') . "?site={$this->site->context}&category_id=2&page_id=3")
            ->assertOk()->json();
        $this->assertCount(1, $rows);
        $this->assertSame('Ann', $rows[0]['name']);
        $this->assertArrayNotHasKey('email', $rows[0]);
    }

    public function test_comment_needs_a_known_site_and_valid_fields(): void
    {
        $this->postJson($this->url('common/v1/comment'), ['site' => 'nope', 'name' => 'A', 'email' => 'a@example.com', 'comment' => 'x'])
            ->assertStatus(400);
        $this->postJson($this->url('common/v1/comment'), ['site' => $this->site->context, 'name' => 'A', 'email' => 'bad', 'comment' => 'x'])
            ->assertStatus(400)->assertJsonPath('success', false);
        $this->postJson($this->url('common/v1/comment'), ['site' => $this->site->context, 'name' => 'A', 'email' => 'a@example.com', 'comment' => 'x', 'category_id' => 2, 'page_id' => 'abc'])
            ->assertStatus(400)->assertJsonPath('success', false)->assertJsonStructure(['message' => ['page_id']]);
        $this->getJson($this->url('common/v1/comments') . '?site=nope&page_id=1')->assertStatus(400);
    }

    public function test_comment_user_id_is_taken_only_with_the_internal_key(): void
    {
        config(['hashtagcmsapi.internal_key' => self::KEY]);
        $body = ['site' => $this->site->context, 'name' => 'B', 'email' => 'b@example.com', 'comment' => 'hi',
            'category_id' => 2, 'page_id' => 3, 'user_id' => 7];

        $this->postJson($this->url('common/v1/comment'), $body)->assertOk();
        $this->assertNull(Comment::withoutGlobalScope(SiteScope::class)->latest('id')->first()->user_id);

        $this->postJson($this->url('common/v1/comment'), $body, [InternalKey::HEADER => self::KEY])->assertOk();
        $this->assertSame(7, (int) Comment::withoutGlobalScope(SiteScope::class)->latest('id')->first()->user_id);
    }

    public function test_comments_without_category_or_page_are_an_empty_list(): void
    {
        $this->getJson($this->url('common/v1/comments') . "?site={$this->site->context}")->assertOk()->assertExactJson([]);
    }

    // ---- password reset ---------------------------------------------------------------------------------------

    private function makeUser(): User
    {
        return User::create(['name' => 'Reset Me', 'email' => 'reset-me@example.com', 'password' => Hash::make('old-password')]);
    }

    public function test_forgot_mails_the_link_to_an_untrusted_caller(): void
    {
        Notification::fake();
        $user = $this->makeUser();

        $this->postJson($this->url('user/v1/password/forgot'), ['email' => $user->email])
            ->assertOk()->assertJsonPath('success', true)->assertJsonMissingPath('token');
        // The broker loads the user through the app's auth provider model, which may not be HashtagCms\User.
        Notification::assertSentTo(Password::broker()->getUser(['email' => $user->email]),
            \Illuminate\Auth\Notifications\ResetPassword::class);
    }

    public function test_forgot_returns_the_token_to_a_trusted_caller_and_reset_uses_it(): void
    {
        Notification::fake();
        config(['hashtagcmsapi.internal_key' => self::KEY]);
        $user = $this->makeUser();

        $token = $this->postJson($this->url('user/v1/password/forgot'), ['email' => $user->email], [InternalKey::HEADER => self::KEY])
            ->assertOk()->json('token');
        $this->assertNotEmpty($token);
        Notification::assertNothingSent();

        $this->postJson($this->url('user/v1/password/reset'), ['email' => $user->email, 'token' => 'wrong',
            'password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertStatus(422)->assertJsonPath('status', 'INVALID_TOKEN');

        $this->postJson($this->url('user/v1/password/reset'), ['email' => $user->email, 'token' => $token,
            'password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertOk()->assertJsonPath('status', 'SUCCESS');
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_forgot_and_reset_do_not_reveal_unknown_users(): void
    {
        Notification::fake();
        $user = $this->makeUser();
        // A stranger gets the same answer for a registered and an unknown e-mail.
        $known = $this->postJson($this->url('user/v1/password/forgot'), ['email' => $user->email])->assertOk()->json();
        $unknown = $this->postJson($this->url('user/v1/password/forgot'), ['email' => 'nobody-here@example.com'])->assertOk()->json();
        $this->assertSame($known, $unknown);
        $this->assertSame(PasswordController::MAYBE_SENT, $unknown['message']);
        // Asking again for the registered e-mail is throttled by Laravel, and still answers the same.
        $this->assertSame($known, $this->postJson($this->url('user/v1/password/forgot'), ['email' => $user->email])->assertOk()->json());

        $this->postJson($this->url('user/v1/password/reset'), ['email' => 'nobody-here@example.com', 'token' => 't',
            'password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertStatus(422)->assertJsonPath('status', 'INVALID_TOKEN');
    }

    public function test_only_a_trusted_caller_is_told_an_email_is_unknown(): void
    {
        config(['hashtagcmsapi.internal_key' => self::KEY]);
        $this->postJson($this->url('user/v1/password/forgot'), ['email' => 'nobody-here@example.com'], [InternalKey::HEADER => self::KEY])
            ->assertStatus(422)->assertJsonPath('errors.email.0', "We can't find a user with that e-mail address.");
        $this->postJson($this->url('user/v1/password/reset'), ['email' => 'nobody-here@example.com', 'token' => 't',
            'password' => 'new-password', 'password_confirmation' => 'new-password'], [InternalKey::HEADER => self::KEY])
            ->assertStatus(422)->assertJsonPath('status', 'INVALID_USER');
    }

    public function test_forgot_and_reset_refuse_bad_input(): void
    {
        $this->postJson($this->url('user/v1/password/forgot'), ['email' => 'not-an-email'])->assertStatus(422);
        $this->postJson($this->url('user/v1/password/reset'), ['email' => 'a@example.com', 'token' => 't',
            'password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422);
    }

    // ---- blog story -------------------------------------------------------------------------------------------

    public function test_blog_story_returns_one_page_or_404(): void
    {
        $page = DB::table('pages')->join('categories', 'categories.id', '=', 'pages.category_id')
            ->where('categories.link_rewrite', 'blog')->where('pages.publish_status', 1)
            ->where('pages.site_id', $this->site->id)->select('pages.id', 'pages.link_rewrite')->first();
        if ($page === null) {
            $this->markTestSkipped('No published blog page seeded.');
        }

        $this->getJson($this->url('sites/v1/blog/story') . "?site={$this->site->context}&link_rewrite={$page->link_rewrite}")
            ->assertOk()->assertJsonPath('id', $page->id)->assertJsonPath('categoryLinkRewrite', 'blog');
        $this->getJson($this->url('sites/v1/blog/story') . "?site={$this->site->context}&link_rewrite=no-such-post")
            ->assertStatus(404)->assertJsonPath('message', 'Blog post not found');
        $this->getJson($this->url('sites/v1/blog/story') . '?site=nonexistent_site&link_rewrite=x')->assertStatus(404);
    }

    // ---- internal key -----------------------------------------------------------------------------------------

    public function test_forwarded_for_is_believed_only_with_the_internal_key(): void
    {
        config(['hashtagcmsapi.internal_key' => self::KEY]);
        $request = \Illuminate\Http\Request::create('/x', 'GET', [], [], [], ['REMOTE_ADDR' => '10.0.0.1']);
        $request->headers->set(InternalKey::FORWARDED_FOR, '203.0.113.9, 10.0.0.1');
        $this->assertSame('10.0.0.1', InternalKey::clientIp($request));

        $request->headers->set(InternalKey::HEADER, 'wrong');
        $this->assertSame('10.0.0.1', InternalKey::clientIp($request));

        $request->headers->set(InternalKey::HEADER, self::KEY);
        $this->assertSame('203.0.113.9', InternalKey::clientIp($request));

        config(['hashtagcmsapi.internal_key' => '']);
        $this->assertFalse(InternalKey::matches($request));
    }
}
