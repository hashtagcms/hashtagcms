<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Core\Main\ModuleLoader;
use HashtagCms\Testing\TestCase;
use Illuminate\Support\Facades\DB;

/** A Query or QueryService module runs on the connection named in its Description, if config declares it. */
class QueryModuleConnectionTest extends TestCase
{
    private string $reportsDb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reportsDb = tempnam(sys_get_temp_dir(), 'htcms_reports_') . '.sqlite';
        touch($this->reportsDb);
        config(['database.connections.reports' => [
            'driver' => 'sqlite', 'database' => $this->reportsDb, 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        DB::connection('reports')->statement('CREATE TABLE visits (page TEXT, total INTEGER)');
        DB::connection('reports')->insert("INSERT INTO visits VALUES ('home', 42)");
    }

    protected function tearDown(): void
    {
        DB::purge('reports');
        @unlink($this->reportsDb);
        parent::tearDown();
    }

    private function module(?string $description, string $type = 'query'): object
    {
        return (object) [
            'name' => 'stats', 'description' => $description,
            'data_handler' => $type === 'query' ? 'SELECT page, total FROM visits' : '',
            'query_statement' => 'SELECT page, total FROM visits',
            'query_as' => 'data', 'method_type' => 'GET', 'data_key_map' => null,
        ];
    }

    public function test_a_query_module_runs_on_the_named_connection(): void
    {
        $rows = (new ModuleLoader())->getQueryModule($this->module('reports'));

        $this->assertSame('home', $rows[0]['page'] ?? null);
        $this->assertEquals(42, $rows[0]['total'] ?? null);
    }

    public function test_a_query_service_module_runs_its_query_on_the_named_connection(): void
    {
        $data = (new ModuleLoader())->getQueryServiceModule($this->module(' reports ', 'queryservice'));

        $this->assertSame('home', $data['queryData'][0]['page'] ?? null);
    }

    public function test_a_real_description_runs_on_the_default_connection(): void
    {
        $this->seedCmsDataIfEmpty();
        $loader = new ModuleLoader();
        foreach (['Weekly visits on the home page', 'nosuchconnection', 'database.default', ''] as $text) {
            $this->assertNull($loader->queryConnection($this->module($text)), $text);
        }
        $this->assertSame('reports', $loader->queryConnection($this->module('reports')));

        // The visits table lives only in the reports database, so on the default connection the query finds nothing.
        $this->assertSame([], $loader->getQueryModule($this->module('Weekly visits on the home page')));
        $this->assertNotEmpty($loader->getQueryModule((object) [
            'name' => 'sites', 'description' => 'All sites', 'data_handler' => 'SELECT id FROM sites',
        ]));
    }
}
