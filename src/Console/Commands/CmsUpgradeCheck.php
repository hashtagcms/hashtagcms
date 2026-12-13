<?php

namespace HashtagCms\Console\Commands;

use HashtagCms\Core\Upgrade\UpgradeCheck;
use Illuminate\Console\Command;

/**
 * After `composer update`: lists what this app still has to do for the new HashtagCMS (migrations, admin assets,
 * admin-ui-kit, asset version, storage link, published admin views), each with the command that fixes it.
 * It changes nothing. Exit code 1 when something must be done (warnings alone do not fail).
 */
class CmsUpgradeCheck extends Command
{
    protected $signature = 'cms:upgrade-check
        {--json : Print the results as JSON (for CI)}';

    protected $description = '[#CMS]: Show what this app must update after upgrading HashtagCMS (migrations, admin assets, admin-ui-kit, ...)';

    public function handle(): int
    {
        $results = app(UpgradeCheck::class)->run();
        $todo = count(array_filter($results, fn ($r) => $r['status'] === UpgradeCheck::TODO));

        if ($this->option('json')) {
            $this->line(json_encode(['todo' => $todo, 'checks' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $todo > 0 ? self::FAILURE : self::SUCCESS;
        }

        $this->line('HashtagCMS ' . config('hashtagcmscommon.version', '') . ' upgrade check');
        $this->newLine();

        $marks = [UpgradeCheck::OK => '<info>✓</info>', UpgradeCheck::TODO => '<fg=red>✗</>', UpgradeCheck::WARN => '<comment>!</comment>', UpgradeCheck::SKIP => '<fg=gray>-</>'];
        foreach ($results as $result) {
            $this->line($marks[$result['status']] . ' <options=bold>' . $result['title'] . '</>: ' . $result['detail']);
            if ($result['fix'] !== null && $result['status'] !== UpgradeCheck::OK) {
                $this->line('    Run: <comment>' . $result['fix'] . '</comment>');
            }
        }

        $this->newLine();
        if ($todo === 0) {
            $this->info('Everything is up to date.');

            return self::SUCCESS;
        }

        $this->warn($todo === 1 ? '1 thing to do.' : "{$todo} things to do.");
        $this->line('Then hard-reload the admin page in your browser.');

        return self::FAILURE;
    }
}
