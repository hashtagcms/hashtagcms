<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Installer\InstallSteps;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * An install can be finished from the terminal (`cms:install --admin-email`) as well as from the browser
 * installer: both set the admin, the site and site_installed through InstallSteps::configureSite.
 *
 * These tests rebuild the test database, as InstallOrderTest does.
 */
class CliInstallFinishTest extends TestCase
{
    private function freshData(): void
    {
        $steps = app(InstallSteps::class);
        $steps->migrateCore(true);
        $steps->seed();
        $this->assertSame('0', (string) DB::table('site_props')->where('name', 'site_installed')->value('value'));
    }

    public function test_cms_install_with_an_admin_email_finishes_the_install(): void
    {
        $this->freshData();
        config(['app.url' => 'http://cms.example.test:8081', 'app.name' => 'My Site']);

        $this->artisan('cms:install', ['--admin-email' => 'owner@example.com', '--admin-password' => 'Long-enough-1'])
            ->expectsOutputToContain('Sign in at http://cms.example.test:8081/admin as owner@example.com')
            ->assertSuccessful();

        $user = DB::table('users')->where('id', 1)->first();
        $this->assertSame('owner@example.com', $user->email);
        $this->assertTrue(Hash::check('Long-enough-1', $user->password));
        $site = DB::table('sites')->where('id', 1)->first();
        $this->assertSame('My Site', $site->name);
        $this->assertSame('http://cms.example.test:8081', $site->domain);
        $this->assertSame('1', (string) DB::table('site_props')->where('name', 'site_installed')->value('value'));
        $this->get('/install')->assertRedirect('/');
    }

    public function test_a_missing_password_is_generated_and_shown_once(): void
    {
        $this->freshData();
        $this->artisan('cms:install', ['--admin-email' => 'owner@example.com'])
            ->expectsOutputToContain('Admin password (shown only once):')
            ->assertSuccessful();
        $this->assertSame('1', (string) DB::table('site_props')->where('name', 'site_installed')->value('value'));
    }

    public function test_without_an_admin_email_it_points_to_the_browser_installer(): void
    {
        $this->freshData();
        $this->artisan('cms:install')
            ->expectsOutputToContain('/install to configure your site and create the admin')
            ->assertSuccessful();
        $this->assertSame('0', (string) DB::table('site_props')->where('name', 'site_installed')->value('value'));
    }

    public function test_a_bad_email_or_short_password_is_refused(): void
    {
        $this->freshData();
        $this->artisan('cms:install', ['--admin-email' => 'not-an-email'])->assertFailed();
        $this->artisan('cms:install', ['--admin-email' => 'owner@example.com', '--admin-password' => 'short'])->assertFailed();
        $this->assertSame('0', (string) DB::table('site_props')->where('name', 'site_installed')->value('value'));
    }
}
