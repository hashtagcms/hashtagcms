<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Notifications\AdminResetPassword;
use HashtagCms\Testing\TestCase;
use HashtagCms\User as AuthUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * The admin's own sign-in page ({admin}/login) with forgot and reset password, like the Java edition: guests on admin
 * pages land there, only Staff can sign in or get a reset link, and the forgot form gives one answer for every e-mail.
 */
class AdminLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCmsDataIfEmpty();
        config(['auth.providers.users.model' => AuthUser::class]);
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
        Cache::flush();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function base(): string
    {
        return rtrim('/'.trim((string) htcms_admin_config('base_path'), '/'), '/');
    }

    private function user(string $type, string $email): AuthUser
    {
        return AuthUser::create(['name' => $type, 'email' => $email, 'password' => bcrypt('Secret123!'), 'user_type' => $type]);
    }

    public function test_guest_on_an_admin_page_goes_to_the_admin_login_and_json_gets_401(): void
    {
        $this->get($this->base().'/page?x=1')
            ->assertRedirect($this->base().'/login?redirect='.rawurlencode($this->base().'/page?x=1'));
        $this->getJson($this->base().'/page')->assertStatus(401);
    }

    public function test_login_forgot_and_reset_pages_render(): void
    {
        $this->get($this->base().'/login')->assertOk()->assertSee('name="password"', false);
        $this->get($this->base().'/password/forgot')->assertOk()->assertSee('name="email"', false);
        $this->get($this->base().'/password/reset/abc?email=a%40b.co')->assertOk()->assertSee('name="password_confirmation"', false);
    }

    public function test_staff_signs_in_and_goes_back_to_the_page_asked_for(): void
    {
        $this->user('Staff', 'staff-login@test.com');
        $this->post($this->base().'/login', [
            'email' => 'staff-login@test.com', 'password' => 'Secret123!', 'redirect' => $this->base().'/page',
        ])->assertRedirect($this->base().'/page');
        $this->assertAuthenticated();
    }

    public function test_redirect_to_another_site_is_ignored(): void
    {
        $this->user('Staff', 'staff-open@test.com');
        $response = $this->post($this->base().'/login', [
            'email' => 'staff-open@test.com', 'password' => 'Secret123!', 'redirect' => '//evil.example/x',
        ]);
        $this->assertStringNotContainsString('evil.example', (string) $response->headers->get('Location'));
    }

    public function test_visitor_and_wrong_password_cannot_sign_in(): void
    {
        $this->user('Visitor', 'visitor-login@test.com');
        $this->post($this->base().'/login', ['email' => 'visitor-login@test.com', 'password' => 'Secret123!'])
            ->assertRedirect($this->base().'/login')->assertSessionHas('error');
        $this->assertGuest();

        $this->user('Staff', 'staff-wrong@test.com');
        $this->post($this->base().'/login', ['email' => 'staff-wrong@test.com', 'password' => 'nope'])
            ->assertRedirect($this->base().'/login')->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_logout_signs_out(): void
    {
        $staff = $this->user('Staff', 'staff-out@test.com');
        $this->actingAs($staff, 'web')->post($this->base().'/logout')->assertRedirect($this->base().'/login');
        $this->assertGuest('web');
    }

    public function test_reset_link_goes_to_staff_only_and_the_answer_is_always_the_same(): void
    {
        Notification::fake();
        $staff = $this->user('Staff', 'staff-reset@test.com');
        $visitor = $this->user('Visitor', 'visitor-reset@test.com');

        $answers = [];
        foreach (['staff-reset@test.com', 'visitor-reset@test.com', 'nobody@test.com'] as $email) {
            Cache::flush();
            $answers[] = $this->post($this->base().'/password/email', ['email' => $email])->getSession()->get('status');
        }
        $this->assertCount(1, array_unique($answers));
        $this->assertNotEmpty($answers[0]);

        Notification::assertSentTo($staff, AdminResetPassword::class);
        Notification::assertNotSentTo($visitor, AdminResetPassword::class);
    }

    public function test_reset_with_a_valid_token_changes_the_password(): void
    {
        $staff = $this->user('Staff', 'staff-new@test.com');
        $token = app('auth.password.broker')->createToken($staff);
        $this->assertStringContainsString(
            $this->base().'/password/reset/'.$token,
            (new AdminResetPassword($token))->toMail($staff)->actionUrl
        );

        $this->post($this->base().'/password/reset', [
            'token' => $token, 'email' => 'staff-new@test.com',
            'password' => 'NewSecret123!', 'password_confirmation' => 'NewSecret123!',
        ])->assertRedirect($this->base().'/login');
        $this->assertTrue(Hash::check('NewSecret123!', $staff->fresh()->password));
    }
}
