<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Testing\TestCase;

/** The browser installer counts installs, says so on the page, and sends nothing when it is turned off. */
class InstallTrackingTest extends TestCase
{
    private function installPage(): string
    {
        return view('hashtagcms::installer/index', [
            'siteInfo' => (object) ['context' => 'test', 'domain' => '', 'name' => '', 'lang' => null],
            'isInstalled' => false,
            'needsDbSetup' => false,
        ])->render();
    }

    public function test_the_page_says_what_is_sent_and_runs_no_tracking_script_itself(): void
    {
        config(['hashtagcms.installer.tracking' => true]);
        $html = $this->installPage();

        $this->assertStringContainsString('Your own name, e-mail and password are not sent.', $html);
        $this->assertStringContainsString(e('"version":"'.config('hashtagcmscommon.version').'"'), $html);
        $this->assertStringNotContainsString('cdn.amplitude.com', $html);
        $this->assertStringNotContainsString('sessionReplay', $html);
        $this->assertStringNotContainsString('googletagmanager.com', $html);
    }

    public function test_turned_off_the_page_gets_no_tracking_settings(): void
    {
        config(['hashtagcms.installer.tracking' => false]);
        $html = $this->installPage();

        $this->assertStringContainsString('data-tracking=""', $html);
        $this->assertStringNotContainsString('To count installs', $html);
        $this->assertStringNotContainsString('G-CQNZRL6S2G', $html);
    }
}
