<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Utils\IdSequence;
use HashtagCms\Models\Comment;
use HashtagCms\Models\Site;
use HashtagCms\Testing\TestCase;
use HashtagCms\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Fixes from the 2026-12-06 code review: neutral reset answers when mail fails, public comment answers that name
 * no error and count one thread, the mail() fallback and the id-sequence helper.
 */
class ReviewFixesTest extends TestCase
{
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

    private function failingMail(): void
    {
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('SMTP down'));
        Notification::shouldReceive('sendNow')->andThrow(new \RuntimeException('SMTP down'));
        // The broker notifies through the user model; make that throw too.
        Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, function () {
            throw new \RuntimeException('SMTP down');
        });
    }

    public function test_api_forgot_answers_the_same_for_a_real_account_when_mail_fails(): void
    {
        $user = User::first();
        $this->failingMail();

        $known = $this->postJson("/{$this->prefix}/public/user/v1/password/forgot", ['email' => $user->email]);
        $unknown = $this->postJson("/{$this->prefix}/public/user/v1/password/forgot", ['email' => 'nobody-' . uniqid() . '@example.com']);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame($unknown->json(), $known->json());
    }

    public function test_comment_count_is_the_thread_not_every_site(): void
    {
        $pageId = 900001;
        Comment::withoutGlobalScopes()->create(['site_id' => $this->site->id, 'name' => 'A', 'email' => 'a@example.com',
            'comment' => 'first', 'category_id' => 1, 'page_id' => $pageId]);
        Comment::withoutGlobalScopes()->create(['site_id' => $this->site->id, 'name' => 'B', 'email' => 'b@example.com',
            'comment' => 'elsewhere', 'category_id' => 1, 'page_id' => $pageId + 1]);

        $this->postJson("/{$this->prefix}/public/common/v1/comment", [
            'site' => $this->site->context, 'name' => 'C', 'email' => 'c@example.com', 'comment' => 'second',
            'category_id' => 1, 'page_id' => $pageId,
        ])->assertOk()->assertJson(['success' => true, 'count' => 2]);
    }

    public function test_a_failed_comment_save_does_not_show_the_database_error(): void
    {
        Comment::creating(function () {
            throw new \RuntimeException('SQLSTATE[42S02]: table comments is broken');
        });

        $response = $this->postJson("/{$this->prefix}/public/common/v1/comment", [
            'site' => $this->site->context, 'name' => 'C', 'email' => 'c@example.com', 'comment' => 'x',
            'category_id' => 1, 'page_id' => 1,
        ])->assertOk()->assertJson(['success' => false]);

        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        Comment::flushEventListeners();
    }

    public function test_smtp_mailer_falls_back_to_php_mail(): void
    {
        config(['mail.default' => 'smtp', 'hashtagcms.mail_fallback' => 'mail']);
        $provider = $this->app->getProvider(\HashtagCms\HashtagCmsServiceProvider::class);
        (new \ReflectionMethod($provider, 'useMailFallback'))->invoke($provider);

        $this->assertSame('htcms_smtp_then_mail', config('mail.default'));
        $this->assertSame(['smtp', 'mail'], config('mail.mailers.htcms_smtp_then_mail.mailers'));
        $this->assertSame('mail', config('mail.mailers.mail.transport'));
    }

    public function test_fallback_can_be_turned_off(): void
    {
        config(['mail.default' => 'smtp', 'hashtagcms.mail_fallback' => 'none']);
        $provider = $this->app->getProvider(\HashtagCms\HashtagCmsServiceProvider::class);
        (new \ReflectionMethod($provider, 'useMailFallback'))->invoke($provider);

        $this->assertSame('smtp', config('mail.default'));
    }

    public function test_id_sequence_helpers_do_nothing_on_sqlite(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite only.');
        }
        IdSequence::syncAll();
        IdSequence::startAt('categories', 5000);
        $this->assertTrue(true);
    }
}
