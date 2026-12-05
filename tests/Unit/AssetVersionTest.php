<?php

namespace HashtagCms\Tests\Unit;

use HashtagCms\Console\Commands\CmsVersionBump;
use HashtagCms\Core\Utils\AssetVersion;
use HashtagCms\Testing\TestCase;

class AssetVersionTest extends TestCase
{
    public function test_the_placeholder_takes_the_version(): void
    {
        $this->assertSame('/a/app.css?v=fe123', AssetVersion::replace('/a/app.css?v=%{version}%', 'fe123'));
        $this->assertSame('<script src="/a/app.js?x=1&v=1.2"></script>', AssetVersion::replace('<script src="/a/app.js?x=1&v=%{version}%"></script>', '1.2'));
    }

    public function test_with_no_version_the_parameter_is_dropped(): void
    {
        $this->assertSame('/a/app.css', AssetVersion::replace('/a/app.css?v=%{version}%', ''));
        $this->assertSame('/a/app.css?x=1', AssetVersion::replace('/a/app.css?v=%{version}%&x=1', ''));
        $this->assertSame('/a/app.css?x=1', AssetVersion::replace('/a/app.css?x=1&version=%{version}%', ''));
        $this->assertSame('<link href="/a.css"><script src="/a.js"></script>',
            AssetVersion::replace('<link href="/a.css?v=%{version}%"><script src="/a.js?v=%{version}%"></script>', ''));
    }

    public function test_the_version_comes_from_config(): void
    {
        config(['hashtagcms.info.version' => null, 'hashtagcms.fe_resource_version' => 'cfg9']);
        $this->assertSame('/a.css?v=cfg9', AssetVersion::replace('/a.css?v=%{version}%'));
        $this->assertSame('/a.css?v=cfg9', AssetVersion::append('/a.css'));
    }

    public function test_an_older_published_config_without_the_key_still_gets_the_version(): void
    {
        // Apps that published config/hashtagcms.php before 3.1.2 have an 'info' array without 'version'.
        // mergeConfigFrom() only fills missing top-level keys, so the version must not live inside 'info'.
        config(['hashtagcms.info' => ['view_folder' => 'hashtagcms::fe'], 'hashtagcms.fe_resource_version' => 'old1']);
        $this->assertSame('old1', AssetVersion::current());
        config(['hashtagcms.info.version' => 'own2']);
        $this->assertSame('own2', AssetVersion::current());
    }

    public function test_append_adds_v_unless_there_is_no_version(): void
    {
        $this->assertSame('/a.css', AssetVersion::append('/a.css', ''));
        $this->assertSame('/a.css?v=7', AssetVersion::append('/a.css', '7'));
        $this->assertSame('/a.css?x=1&v=7', AssetVersion::append('/a.css?x=1', '7'));
        $this->assertSame('/s.svg?v=7#icon', AssetVersion::append('/s.svg#icon', '7'));
    }

    public function test_theme_content_gets_paths_and_version(): void
    {
        config(['hashtagcms.fe_resource_version' => '42']);
        $layout = app('HashtagCmsLayoutManager');
        $layout->setThemePath('modern');
        $html = $layout->parseStringForPath('<link href="%{css_path}%/app.css?v=%{version}%"><img src="%{img_path}%/x.png">');
        $this->assertStringContainsString('/app.css?v=42"', $html);
        $this->assertStringNotContainsString('%{', $html);
    }

    public function test_bump_writes_the_env_value(): void
    {
        $env = "APP_NAME=x\n#FE_RESOURCE_VERSION=old\nFE_RESOURCE_VERSION=1\nOTHER=y";
        $this->assertSame("APP_NAME=x\n#FE_RESOURCE_VERSION=old\nFE_RESOURCE_VERSION=2\nOTHER=y", CmsVersionBump::writeEnvValue($env, 'FE_RESOURCE_VERSION', '2'));
        $this->assertSame("APP_NAME=x\nBE_RESOURCE_VERSION=3\n", CmsVersionBump::writeEnvValue('APP_NAME=x', 'BE_RESOURCE_VERSION', '3'));
    }

    public function test_bump_value_is_the_date_and_never_the_same_twice(): void
    {
        $now = new \DateTimeImmutable('2026-12-05 09:41:07');
        $this->assertSame('051220260941', CmsVersionBump::nextVersion('', $now));
        $this->assertSame('05122026094107', CmsVersionBump::nextVersion('051220260941', $now));
        $this->assertTrue(CmsVersionBump::isValidVersion('3.1.2-rc_1'));
        $this->assertFalse(CmsVersionBump::isValidVersion("1\nAPP_KEY=x"));
        $this->assertFalse(CmsVersionBump::isValidVersion('a b'));
    }

    public function test_the_command_updates_the_env_file(): void
    {
        $dir = sys_get_temp_dir() . '/htcms-bump-' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/.env', "APP_NAME=x\nBE_RESOURCE_VERSION=old\n");
        $this->app->useEnvironmentPath($dir);
        try {
            $this->artisan('cms:version-bump', ['--set' => 'r5'])->assertSuccessful();
            $this->assertSame("APP_NAME=x\nBE_RESOURCE_VERSION=r5\nFE_RESOURCE_VERSION=r5\n", file_get_contents($dir . '/.env'));

            $this->artisan('cms:version-bump', ['--fe' => true, '--set' => 'r6'])->assertSuccessful();
            $this->assertSame("APP_NAME=x\nBE_RESOURCE_VERSION=r5\nFE_RESOURCE_VERSION=r6\n", file_get_contents($dir . '/.env'));

            $this->artisan('cms:version-bump', ['--set' => 'bad value'])->assertFailed();
        } finally {
            @unlink($dir . '/.env');
            @rmdir($dir);
        }
    }
}
