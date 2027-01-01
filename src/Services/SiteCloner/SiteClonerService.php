<?php

namespace HashtagCms\Services\SiteCloner;

use HashtagCms\Models\Site;
use HashtagCms\Services\SiteCloner\Steps\AttachPivotRelationsStep;
use HashtagCms\Services\SiteCloner\Steps\CopySettingsStep;
use HashtagCms\Services\SiteCloner\Steps\CopyModuleByCategoryStep;
use HashtagCms\Services\SiteCloner\Steps\UpdateTargetSiteDefaultsStep;

/**
 * Service to clone a site from source to target
 * Orchestrates the cloning process through multiple steps
 */
class SiteClonerService
{
    protected array $results = [];

    public function __construct(
        protected AttachPivotRelationsStep $attachPivotStep,
        protected CopySettingsStep $copySettingsStep,
        protected UpdateTargetSiteDefaultsStep $updateDefaultsStep,
        protected CopyModuleByCategoryStep $copyModulesStep
    ) {
    }

    /**
     * Clone a site from source to target
     *
     * @param int $sourceSiteId
     * @param int $targetSiteId
     * @return array Results of the cloning operation
     * @throws \Exception
     */
    /** The clone's steps in order (key => label), as the Site Cloner screen shows them. Same in Java. */
    public const STAGES = [
        'attach_pivot_relations' => 'Languages, platforms and other links',
        'copy_settings' => 'Modules, themes, categories and properties',
        'update_target_site_defaults' => 'Site defaults',
        'copy_modules_by_category' => 'Modules for each category',
    ];

    /** Which result rows (by their component) belong to which step. Same in Java. */
    public const STAGE_COMPONENTS = [
        'attach_pivot_relations' => ['platform', 'hook', 'language', 'zone', 'country', 'currency'],
        'copy_settings' => ['modules', 'staticmodules', 'themes', 'categories', 'siteproperties', 'moduleproperties', 'categoryproperties'],
        'update_target_site_defaults' => ['site_defaults'],
        'copy_modules_by_category' => ['module_site_copy'],
    ];

    /**
     * One row per step for the progress bars: done, running, failed or waiting, with that step's own result rows
     * (results: what was copied, skipped or failed) and counts (ok, failed).
     *
     * @param  string  $state  queued, running, completed or failed
     * @param  int  $doneSteps  how many steps have finished
     * @param  array  $results  result rows so far ({component, success, message})
     */
    public static function stages(string $state, int $doneSteps, ?string $failReason = null, array $results = []): array
    {
        $rows = [];
        $i = 0;
        foreach (self::STAGES as $key => $label) {
            $rowState = match (true) {
                $state === 'completed' || $i < $doneSteps => 'done',
                $i === $doneSteps && $state === 'running' => 'running',
                $i === $doneSteps && $state === 'failed' => 'failed',
                default => 'waiting',
            };
            $row = ['key' => $key, 'label' => $label, 'state' => $rowState];
            $mine = array_values(array_filter($results, fn ($r) => is_array($r)
                && in_array($r['component'] ?? null, self::STAGE_COMPONENTS[$key], true)));
            $row['results'] = $mine;
            $row['ok'] = count(array_filter($mine, fn ($r) => ($r['success'] ?? true) !== false));
            $row['failed'] = count($mine) - $row['ok'];
            if ($rowState === 'failed' && $failReason !== null) {
                $row['message'] = $failReason;
            }
            $rows[] = $row;
            $i++;
        }

        return $rows;
    }

    /**
     * @param  callable|null  $onStep  called after each step: fn(string $key, int $index, string $label, array $stepResults)
     */
    public function clone(int $sourceSiteId, int $targetSiteId, ?callable $onStep = null): array
    {
        $this->validateSites($sourceSiteId, $targetSiteId);

        $sourceSite = Site::allInfo($sourceSiteId);
        $targetSite = Site::find($targetSiteId);

        if (!$sourceSite || !$targetSite) {
            throw new \Exception('Source or target site not found');
        }

        // Step 1: Attach pivot relations (platforms, hooks, languages, etc.)
        $stepResults = $this->attachPivotStep->execute($targetSiteId);
        $this->addResults($stepResults);
        if ($onStep !== null) {
            $onStep('attach_pivot_relations', 1, self::STAGES['attach_pivot_relations'], $stepResults);
        }

        // Step 2: Copy settings (modules, themes, categories, etc.)
        $stepResults = $this->copySettingsStep->execute($sourceSiteId, $targetSiteId);
        $this->addResults($stepResults);
        if ($onStep !== null) {
            $onStep('copy_settings', 2, self::STAGES['copy_settings'], $stepResults);
        }

        // Step 3: Update target site defaults (category, theme, platform, etc.)
        $stepResults = $this->updateDefaultsStep->execute($sourceSite, $targetSite);
        $this->addResults($stepResults);
        if ($onStep !== null) {
            $onStep('update_target_site_defaults', 3, self::STAGES['update_target_site_defaults'], $stepResults);
        }

        // Step 4: Copy modules by category
        $stepResults = $this->copyModulesStep->execute($sourceSiteId, $targetSiteId);
        $this->addResults($stepResults);
        if ($onStep !== null) {
            $onStep('copy_modules_by_category', 4, self::STAGES['copy_modules_by_category'], $stepResults);
        }

        // Clear cache
        Site::clearConfigCache($targetSiteId);

        return $this->results;
    }

    /**
     * Validate that source and target sites are different
     */
    protected function validateSites(int $sourceSiteId, int $targetSiteId): void
    {
        if ($sourceSiteId === $targetSiteId) {
            throw new \InvalidArgumentException("Source and target site cannot be the same");
        }
    }

    /**
     * Add results from a step to the overall results
     */
    protected function addResults(array $stepResults): void
    {
        $this->results = array_merge($this->results, $stepResults);
    }

    /**
     * Get all results
     */
    public function getResults(): array
    {
        return $this->results;
    }
}
