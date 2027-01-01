<?php

namespace HashtagCms\Services\SiteCloner;

use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Models\Category;
use HashtagCms\Models\CategoryCategoryProp;
use Illuminate\Support\Facades\DB;

/**
 * Gives a site's category properties to the same categories (by link_rewrite) of another site. The properties are
 * shared by all sites, so only the assignments are copied. A category of the target site that already has a property
 * of that name on that platform keeps its own.
 */
class CategoryPropertyCopier
{
    /**
     * @return array{copied: int, ignored: int} assignments
     */
    public function copy(int $sourceSiteId, int $targetSiteId): array
    {
        return array_map('count', $this->copyAssignments($sourceSiteId, $targetSiteId));
    }

    /**
     * @param  array<int>|null  $ids  the source site's assignments to copy, or null for all
     * @return array{copied: array<int>, ignored: array<int>} ids of the source site's assignments
     */
    public function copyAssignments(int $sourceSiteId, int $targetSiteId, ?array $ids = null): array
    {
        return DB::transaction(function () use ($sourceSiteId, $targetSiteId, $ids) {
            $categoryMap = $this->categoryMap($sourceSiteId, $targetSiteId);
            $taken = [];
            foreach ($this->assignments($targetSiteId) as $row) {
                $taken[$row->category_id.'-'.$row->platform_id.'-'.$row->property->name] = true;
            }

            $result = ['copied' => [], 'ignored' => []];
            foreach ($this->assignments($sourceSiteId) as $row) {
                if ($ids !== null && ! in_array((int) $row->id, $ids, true)) {
                    continue;
                }
                $categoryId = $categoryMap[$row->category_id] ?? null;
                $key = $categoryId.'-'.$row->platform_id.'-'.$row->property->name;
                if ($categoryId === null || isset($taken[$key])) {
                    $result['ignored'][] = (int) $row->id;

                    continue;
                }

                CategoryCategoryProp::create([
                    'category_id' => $categoryId,
                    'category_prop_id' => $row->category_prop_id,
                    'site_id' => $targetSiteId,
                    'platform_id' => $row->platform_id,
                ]);
                $taken[$key] = true;
                $result['copied'][] = (int) $row->id;
            }

            return $result;
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, CategoryCategoryProp>
     */
    private function assignments(int $siteId): \Illuminate\Database\Eloquent\Collection
    {
        return CategoryCategoryProp::withoutGlobalScope(SiteScope::class)
            ->with('property')->whereHas('property')
            ->where('site_id', $siteId)->orderBy('id')->get();
    }

    /**
     * @return array<int, int> source category id => target category id
     */
    private function categoryMap(int $sourceSiteId, int $targetSiteId): array
    {
        $target = Category::withoutGlobalScopes()->where('site_id', $targetSiteId)->pluck('id', 'link_rewrite');

        return Category::withoutGlobalScopes()->where('site_id', $sourceSiteId)->pluck('link_rewrite', 'id')
            ->map(fn ($linkRewrite) => $target[$linkRewrite] ?? null)
            ->filter()
            ->all();
    }
}
