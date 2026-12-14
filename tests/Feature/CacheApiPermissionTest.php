<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Middleware\Api\EnsureAdminApiAccess;
use HashtagCms\Models\Role;
use HashtagCms\Testing\TestCase;
use HashtagCms\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The private cache API: admins, or Staff whose role has `clear-cache`; nobody else.
 */
class CacheApiPermissionTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder']);
    }

    private function staffWithRole(string $email, string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName], ['label' => ucfirst($roleName)]);
        $user = User::create(['name' => $roleName, 'email' => $email, 'password' => bcrypt('Secret12345'), 'user_type' => 'Staff']);
        $user->assignRole($role);

        return $user->fresh();
    }

    private function accessStatus(?User $user): int
    {
        $request = Request::create('/api/hashtagcms/private/cache/v1/clear-all', 'POST');
        $request->setUserResolver(fn () => $user);

        return (new EnsureAdminApiAccess())
            ->handle($request, fn () => response()->json(['ok' => true]), 'clear-cache')
            ->getStatusCode();
    }

    public function test_clear_cache_permission_is_seeded_and_given_to_no_role(): void
    {
        $id = DB::table('permissions')->where('name', 'clear-cache')->value('id');
        $this->assertNotNull($id);
        $this->assertFalse(DB::table('permission_role')->where('permission_id', $id)->exists());
    }

    public function test_staff_needs_clear_cache_and_admins_always_pass(): void
    {
        $this->assertSame(403, $this->accessStatus(null));
        $this->assertSame(403, $this->accessStatus(new User(['user_type' => 'Visitor'])));

        $staff = $this->staffWithRole('cache-staff@test.com', 'cache-keeper');
        $this->assertSame(403, $this->accessStatus($staff), 'Staff without clear-cache is refused');

        $roleId = Role::where('name', 'cache-keeper')->value('id');
        DB::table('permission_role')->insert([
            'permission_id' => DB::table('permissions')->where('name', 'clear-cache')->value('id'),
            'role_id' => $roleId,
        ]);
        $this->assertSame(200, $this->accessStatus($staff->fresh()), 'Staff with clear-cache gets through');

        $admin = $this->staffWithRole('cache-admin@test.com', 'admin');
        $this->assertSame(200, $this->accessStatus($admin), 'an admin needs no extra permission');
    }

    public function test_without_a_permission_argument_only_admins_pass(): void
    {
        $staff = $this->staffWithRole('other-staff@test.com', 'cache-keeper2');
        DB::table('permission_role')->insert([
            'permission_id' => DB::table('permissions')->where('name', 'clear-cache')->value('id'),
            'role_id' => Role::where('name', 'cache-keeper2')->value('id'),
        ]);
        $request = Request::create('/api/hashtagcms/private/other', 'POST');
        $request->setUserResolver(fn () => $staff);
        $response = (new EnsureAdminApiAccess())->handle($request, fn () => response()->json(['ok' => true]));
        $this->assertSame(403, $response->getStatusCode());
    }
}
