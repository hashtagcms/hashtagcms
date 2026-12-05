<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Attributes\ChangesData;
use HashtagCms\Http\Controllers\Admin\AuthorController;
use HashtagCms\Http\Controllers\Admin\CmslogController;
use HashtagCms\Http\Controllers\Admin\SiteController;
use HashtagCms\Testing\TestCase;
use Illuminate\Http\Request;
use ReflectionMethod;

/**
 * The admin router answers GET, POST and DELETE on one address and Laravel checks the CSRF token only on POST and DELETE, so a method that changes data must never run on a GET (a link a
 * signed-in staff member clicks). Methods that only show a page must still open from a link, and a module that offers no delete or publish must not delete or publish.
 *
 * These tests need no database: the router decides on the method that will run, before the controller does anything, and the module checks come before any query.
 */
class AdminChangesNeedPostTest extends TestCase
{
    private function url(string $path): string
    {
        return '/' . $this->getAdminPath() . '/' . ltrim($path, '/');
    }

    /** The router's own middleware (sign-in, the module permission) is a different test: here the question is only what the router does with the method. */
    private function asVisitor()
    {
        return $this->withoutMiddleware();
    }

    public function test_methods_that_change_data_are_refused_on_a_get_and_a_head(): void
    {
        foreach ([
            'author/saveModulePermissions', 'author/store', 'author/destroy/1', 'site/saveSettings', 'site/removeSettings', 'site/copySettings', 'site/cloneSite',
            'homepage/saveSettings', 'homepage/removeModules', 'homepage/copyData', 'cmsmodule/createModule', 'cmsmodule/updateIndex', 'gallery/uploadFiles',
            'category/deleteCategory', 'category/updateThemeAndEtc', 'category/updateThemeForAllCategories', 'page/publish/1/0',
        ] as $path) {
            $this->asVisitor()->get($this->url($path))->assertStatus(405);
            $this->asVisitor()->call('HEAD', $this->url($path))->assertStatus(405);
        }
    }

    public function test_publish_sent_as_a_post_reaches_the_controller(): void
    {
        // the admin UI kit (2.0.3+) sends the publish toggle as a POST to publish/<id>/<status>; the router must hand it to publish(), not refuse it.
        // The log offers no publish, so publish() itself answers 403 before any query: a 403 here means the POST got through the router.
        $this->asVisitor()->post($this->url('cmslog/publish/1/0'))->assertStatus(403);
    }

    public function test_the_405_says_which_methods_are_allowed(): void
    {
        $this->asVisitor()->get($this->url('author/saveModulePermissions'))->assertStatus(405)->assertHeader('Allow', 'POST, DELETE');
    }

    public function test_the_way_the_address_is_spelled_cannot_get_round_it(): void
    {
        // the router turns "author-", "Author" and "AUTHOR" into AuthorController: the decision is on the method that will run, not on the words of the address
        foreach (['author-/saveModulePermissions', 'Author/saveModulePermissions', 'site--/saveSettings', 'AUTHOR/store', 'AUTHOR/SAVEMODULEPERMISSIONS'] as $path) {
            $this->asVisitor()->get($this->url($path))->assertStatus(405);
        }
    }

    public function test_the_marks_are_found_on_a_method_and_on_the_method_it_overrides(): void
    {
        $this->assertTrue(ChangesData::appliesTo(new ReflectionMethod(AuthorController::class, 'saveModulePermissions')), 'marked');
        $this->assertTrue(ChangesData::appliesTo(new ReflectionMethod(AuthorController::class, 'store')), 'a conventional name');
        $this->assertTrue(ChangesData::appliesTo(new ReflectionMethod(\HashtagCms\Http\Controllers\Admin\AsyncSiteCloning::class, 'cloneSiteAsync')), 'marked in a trait');
        $this->assertFalse(ChangesData::appliesTo(new ReflectionMethod(SiteController::class, 'copysite')), 'a form page');
        $this->assertFalse(ChangesData::appliesTo(new ReflectionMethod(AuthorController::class, 'index')), 'a list');

        $child = new class (new Request()) extends SiteController {
            public function saveSettings($byPrams = null)
            {
                return 'overridden without the mark';
            }
        };
        $this->assertTrue(ChangesData::appliesTo(new ReflectionMethod($child, 'saveSettings')), 'an override keeps the protection of the method it overrides');
    }

    public function test_a_module_that_offers_no_delete_cannot_be_made_to_delete(): void
    {
        // the CMS log module lists no row actions at all ($actionFields = []): it is a read-only list, and destroy() is inherited by it
        $log = new CmslogController(new Request());

        $answer = json_decode($log->destroy(1), true);

        $this->assertSame(0, (int) $answer['success'], 'the delete was refused before any record was looked at');
        $this->assertSame(403, $log->publish(1, 0)->getStatusCode(), 'and so is publishing');
    }

    public function test_the_modules_that_do_offer_delete_or_publish_still_may(): void
    {
        $allows = fn (object $module, string $action) => (new ReflectionMethod($module, 'moduleAllows'))->invoke($module, $action);

        $this->assertTrue($allows(new AuthorController(new Request()), 'delete'), "the authors list has a delete row action");
        $this->assertFalse($allows(new CmslogController(new Request()), 'delete'), 'the log has none');
        $this->assertTrue($allows(new \HashtagCms\Http\Controllers\Admin\CategoryController(new Request()), 'publish'), 'categories show a publish_status toggle');
        $this->assertFalse($allows(new CmslogController(new Request()), 'publish'), 'the log shows none');
    }
}
