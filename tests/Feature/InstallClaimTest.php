<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Installer\InstallClaim;
use HashtagCms\Models\SiteProp;
use HashtagCms\Testing\TestCase;

/** The browser that opens /install first owns the install until it finishes. */
class InstallClaimTest extends TestCase
{
    private ?SiteProp $installed = null;

    private ?string $installedWas = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials(); // send cookies with JSON requests too, as a browser does
        InstallClaim::make()->release();
        $this->seedCmsDataIfEmpty();
        $this->installed = SiteProp::where('name', 'site_installed')->first();
        if ($this->installed === null) {
            $this->markTestSkipped('site_installed prop not seeded in test DB.');
        }
        $this->installedWas = (string) $this->installed->value;
        $this->installed->value = 0;
        $this->installed->save();
    }

    protected function tearDown(): void
    {
        InstallClaim::make()->release();
        if ($this->installed !== null) {
            $this->installed->value = $this->installedWas;
            $this->installed->save();
        }
        parent::tearDown();
    }

    /** Opens /install as a browser would and returns the claim token it was given. */
    private function claimInstaller(): string
    {
        $response = $this->get('/install')->assertStatus(200);
        $token = $response->getCookie(InstallClaim::COOKIE)?->getValue();
        $this->assertNotEmpty($token, 'The first visit to /install gets the install claim.');

        return $token;
    }

    public function test_the_first_browser_owns_the_installer_and_others_are_refused(): void
    {
        $first = $this->claimInstaller();

        // A second browser has no claim cookie, or a guessed one.
        $this->get('/install')->assertStatus(423)->assertSee('already in progress');
        $this->postJson('/install/migrate')->assertStatus(403)->assertJsonPath('success', false);
        $this->postJson('/install/seed')->assertStatus(403);
        $this->postJson('/install/save', ['user_email' => 'second@test.com'])->assertStatus(403);
        $this->withCookie(InstallClaim::COOKIE, 'guessed')->postJson('/install/save', [])->assertStatus(403);

        // The first browser gets through (here to the form's own validation) and keeps the wizard.
        $this->withCookie(InstallClaim::COOKIE, $first)->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson('/install/save', [])->assertStatus(400)->assertJsonStructure(['errors' => ['site_name']]);
        $this->withCookie(InstallClaim::COOKIE, $first)->get('/install')->assertStatus(200);
        $this->withCookie(InstallClaim::COOKIE, $first)->getJson('/install/status')->assertOk();
    }

    public function test_unlock_frees_the_installer_and_an_idle_claim_lapses(): void
    {
        $this->claimInstaller();
        $this->get('/install')->assertStatus(423);

        $this->artisan('cms:install-unlock')->assertSuccessful();
        $this->claimInstaller();
        $this->get('/install')->assertStatus(423);

        config(['hashtagcms.installer.claim_minutes' => 1]);
        $file = InstallClaim::make()->file();
        $stored = json_decode(file_get_contents($file), true);
        $stored['at'] = time() - 120;
        file_put_contents($file, json_encode($stored));
        $this->claimInstaller();
    }

    public function test_the_claim_file_keeps_only_a_hash_of_the_token(): void
    {
        $token = $this->claimInstaller();
        $stored = file_get_contents(InstallClaim::make()->file());
        $this->assertStringNotContainsString($token, $stored);
        $this->assertStringContainsString(hash('sha256', $token), $stored);
    }
}
