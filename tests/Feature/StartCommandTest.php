<?php

namespace HashtagCms\Tests\Feature;

use HashtagCms\Testing\TestCase;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * cms:start hands the host and port of APP_URL to Laravel's serve. A stand-in for serve records them, so no server starts.
 */
class StartCommandTest extends TestCase
{
    private Command $serve;

    protected function setUp(): void
    {
        parent::setUp();

        $this->serve = new class extends Command
        {
            protected $signature = 'serve {--host=} {--port=}';

            public ?string $address = null;

            public int $status = 0;

            public function handle(): int
            {
                $this->address = $this->option('host').' '.$this->option('port');

                return $this->status;
            }
        };
        $this->app->make(Kernel::class)->registerCommand($this->serve);
    }

    public static function addresses(): array
    {
        return [
            'host and port' => ['http://localhost:9000', 'localhost 9000'],
            'trailing slash' => ['http://127.0.0.1:8080/', '127.0.0.1 8080'],
            'own host name' => ['http://hashtagcms.test:8001', 'hashtagcms.test 8001'],
            'no scheme' => ['localhost:8005', 'localhost 8005'],
            'IPv6' => ['http://[::1]:8000', '[::1] 8000'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_it_serves_on_the_host_and_port_of_app_url(string $appUrl, string $expected): void
    {
        config(['app.url' => $appUrl]);

        $this->artisan('cms:start')->doesntExpectOutputToContain('has no port')->assertExitCode(0);

        $this->assertSame($expected, $this->serve->address);
    }

    public function test_it_uses_port_8000_and_says_so_when_app_url_has_no_port(): void
    {
        config(['app.url' => 'http://localhost']);

        $this->artisan('cms:start')->expectsOutputToContain('APP_URL=http://localhost:8000')->assertExitCode(0);

        $this->assertSame('localhost 8000', $this->serve->address);
    }

    public function test_it_says_that_there_is_no_https(): void
    {
        config(['app.url' => 'https://localhost:8443']);

        $this->artisan('cms:start')->expectsOutputToContain('Open http://localhost:8443')->assertExitCode(0);

        $this->assertSame('localhost 8443', $this->serve->address);
    }

    public function test_it_stops_when_app_url_is_not_an_address(): void
    {
        foreach (['', 'http://', 'http://localhost:99999'] as $appUrl) {
            config(['app.url' => $appUrl]);

            $this->artisan('cms:start')->expectsOutputToContain('not a valid address')->assertExitCode(1);
        }

        $this->assertNull($this->serve->address);
    }

    public function test_it_explains_a_server_that_did_not_start(): void
    {
        config(['app.url' => 'http://localhost:9000']);
        $this->serve->status = 1;

        $this->artisan('cms:start')->expectsOutputToContain('did not start on localhost:9000')->assertExitCode(1);
    }
}
