<?php

/*
 * author Louis Perez
 * created on 14-04-2026-13h-51m
 * github: https://github.com/louis-perez
 * copyright 2026
*/

namespace App\Actions\Web;

use App\Actions\Maintenance\Web\WithRepairWebpages;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\Webpage\UpdateWebpageContent;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\WebBlockType\WebBlockTemplateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Events\BroadcastUpdateWeblocks;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\WebBlock;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateDescriptionBlockToWebsiteAndChild
{
    use AsAction;
    use WithWebEditAuthorisation;
    use WithRepairWebpages;

    private const SEE_ALSO_DEPARTMENT_TITLE = '<strong>Trending Now</strong> - Turn Proven Products into Your Own Range';

    private const SEE_ALSO_REPLACEABLE_TITLES = ['', 'See Also'];

    private const SEE_ALSO_DEPARTMENT_PER_ROW = [
        'desktop' => 5,
        'tablet'  => 4,
        'mobile'  => 2,
    ];

    private const SEE_ALSO_DEPARTMENT_PADDING = [
        'unit'   => '%',
        'top'    => ['value' => 1],
        'bottom' => ['value' => 1],
        'left'   => ['value' => 8],
        'right'  => ['value' => 8],
    ];

    public function handle(Website $website, array $layouts, string $marginal): void
    {
        $marginalData = match($marginal) {
            'family_description'    => [
                'model_type'    => class_basename(ProductCategory::class),
                'subType'       => ProductCategoryTypeEnum::FAMILY->value,
                'codes'         => WebBlockTemplateEnum::FAMILY_DESCRIPTION->templateCodes()
            ],
            'department_description'    => [
                'model_type'    => class_basename(ProductCategory::class),
                'subType'       => ProductCategoryTypeEnum::DEPARTMENT->value,
                'codes'         => WebBlockTemplateEnum::DEPARTMENT_DESCRIPTION->templateCodes()
            ],
            default                 => null
        };

        if (!$marginalData) {
            return;
        }

        $shop = $website->shop;
        $masterShop = $shop->masterShop;

        $webpages = $website->webpages()
            ->where('model_type', data_get($marginalData, 'model_type'))
            ->where('sub_type', data_get($marginalData, 'subType'))
            ->orderBy('id');

        $progress = 0;
        $total = $webpages->clone()->count();
        $lastPercent = 0;

        foreach ($webpages->get() as $webpage) {
            Log::info("Web Slug: {$webpage->slug}");
            Log::info("Deleted WebBlockCode:", data_get($marginalData, 'codes'));
            $progress++;
            $hadUnpublishedChanges = $this->hasUnpublishedChanges($webpage->refresh());
            foreach (data_get($marginalData, 'codes') as $code) {
                $this->deleteWebBlocksByCode($webpage, $code);
            }

            foreach ($layouts as $code => $layout) {
                Log::info("Code: [$code]", $layout);
                $this->createWebBlock($webpage, $code, $layout);
            }

            $webpage->refresh();
            if ($webpage->sub_type === WebpageSubTypeEnum::FAMILY) {
                $this->ensureFamilyPageHasRequiredBlocks($webpage, collect(array_keys($layouts))->first(fn ($key) => !str_ends_with($key, '-extra-description')), $masterShop?->slug == 'aroma');
                $webpage->refresh();
                $this->reorderFamilyPageBlocks($webpage, collect(array_keys($layouts))->first(fn ($key) => !str_ends_with($key, '-extra-description')));
            }

            if ($webpage->sub_type === WebpageSubTypeEnum::DEPARTMENT) {
                $this->ensureDepartmentPageHasRequiredBlocks($webpage, collect(array_keys($layouts))->first(fn ($key) => !str_ends_with($key, '-extra-description')));
                $webpage->refresh();
                $this->reorderDepartmentPageBlocks($webpage, collect(array_keys($layouts))->first(fn ($key) => !str_ends_with($key, '-extra-description')));
                $this->setDepartmentSeeAlsoDefaults($webpage);
            }

            $webpage->refresh();
            UpdateWebpageContent::run($webpage);
            $this->publishDescriptionBlocks($webpage, data_get($marginalData, 'codes'), $hadUnpublishedChanges);

            $percent = intval(($progress / $total) * 100);
            if ($percent >= $lastPercent + 10) {
                $lastPercent = $percent;
                BroadcastUpdateWeblocks::dispatch($percent, $website);
            }
        }

        BroadcastUpdateWeblocks::dispatch(100, $website);
    }

    /**
     * Puts the new description blocks live. A page with unpublished changes keeps them as a draft:
     * only its description blocks are swapped in the live layout, so nothing unreviewed goes live.
     */
    private function publishDescriptionBlocks(Webpage $webpage, array $descriptionCodes, bool $hadUnpublishedChanges): void
    {
        $liveSnapshot = $webpage->liveSnapshot;

        if (!$liveSnapshot) {
            return;
        }

        $draftSnapshot = $webpage->unpublishedSnapshot;

        if (!$hadUnpublishedChanges) {
            $liveSnapshot->updateQuietly([
                'layout'   => $draftSnapshot->layout,
                'checksum' => $draftSnapshot->checksum,
            ]);
            $webpage->updateQuietly([
                'published_layout'   => $draftSnapshot->layout,
                'published_checksum' => $draftSnapshot->checksum,
                'is_dirty'           => false,
            ]);

            return;
        }

        $liveLayout                = $liveSnapshot->layout ?? [];
        $liveLayout['web_blocks']  = $this->withDescriptionBlocksFrom(
            Arr::get($liveLayout, 'web_blocks', []),
            Arr::get($draftSnapshot->layout, 'web_blocks', []),
            $descriptionCodes
        );

        $liveSnapshot->updateQuietly(['layout' => $liveLayout]);
        $webpage->updateQuietly([
            'published_layout' => $liveLayout,
            'is_dirty'         => true,
        ]);
    }

    /**
     * Block names are left out: renaming block types made about 4,100 pages dirty with nothing else changed.
     */
    private function hasUnpublishedChanges(Webpage $webpage): bool
    {
        if (!$webpage->is_dirty) {
            return false;
        }

        $withoutNames = fn (?array $layout) => array_map(
            fn (array $block) => Arr::except($block, 'name'),
            Arr::get($layout ?? [], 'web_blocks', [])
        );

        return $withoutNames($webpage->unpublishedSnapshot?->layout) != $withoutNames($webpage->liveSnapshot?->layout);
    }

    /**
     * Each new description block takes the live place of the old one of its kind (main or extra description).
     * One with no old counterpart goes after the block it follows in the draft, or first.
     */
    private function withDescriptionBlocksFrom(array $liveBlocks, array $draftBlocks, array $descriptionCodes): array
    {
        $isDescription = fn (array $block) => in_array(Arr::get($block, 'type'), $descriptionCodes, true);
        $kind          = fn (array $block) => str_ends_with((string) Arr::get($block, 'type'), '-extra-description') ? 'extra' : 'main';

        $newBlocks = [];
        $anchors   = [];
        $previousId = null;
        foreach ($draftBlocks as $block) {
            if ($isDescription($block)) {
                $newBlocks[$kind($block)] ??= $block;
                $anchors[$kind($block)]   ??= $previousId;
            } else {
                $previousId = Arr::get($block, 'id');
            }
        }

        $blocks = [];
        foreach ($liveBlocks as $block) {
            if (!$isDescription($block)) {
                $blocks[] = $block;
            } elseif (isset($newBlocks[$kind($block)])) {
                $blocks[] = $newBlocks[$kind($block)];
                unset($newBlocks[$kind($block)]);
            }
        }

        foreach ($newBlocks as $blockKind => $block) {
            $anchorIndex = $anchors[$blockKind] === null ? false : array_search($anchors[$blockKind], array_column($blocks, 'id'), true);
            array_splice($blocks, $anchorIndex === false ? ($anchors[$blockKind] === null ? 0 : count($blocks)) : $anchorIndex + 1, 0, [$block]);
        }

        return $blocks;
    }

    /**
     * Sets the editable defaults of the "See Also" block on a department page, the values
     * stay editable in the workshop so only the ones never set are filled in.
     */
    private function setDepartmentSeeAlsoDefaults(Webpage $webpage): void
    {
        $seeAlsoBlock = $this->getWebpageBlocksByType($webpage, 'see-also-1')->first();

        if (!$seeAlsoBlock) {
            return;
        }

        $webBlock = WebBlock::find($seeAlsoBlock->id);

        if (!$webBlock) {
            return;
        }

        $layout = json_decode(json_encode($webBlock->layout), true);

        $currentTitle = trim(strip_tags((string) data_get($layout, 'data.fieldValue.title')));

        if (in_array($currentTitle, self::SEE_ALSO_REPLACEABLE_TITLES)) {
            data_set($layout, 'data.fieldValue.title', self::SEE_ALSO_DEPARTMENT_TITLE);
        }

        if (!data_get($layout, 'data.fieldValue.settings.per_row')) {
            data_set($layout, 'data.fieldValue.settings.per_row', self::SEE_ALSO_DEPARTMENT_PER_ROW);
        }

        $currentPadding = data_get($layout, 'data.fieldValue.container.properties.padding') ?? [];

        if (!array_filter(Arr::flatten($currentPadding), fn ($value) => is_numeric($value) && $value > 0)) {
            data_set($layout, 'data.fieldValue.container.properties.padding', self::SEE_ALSO_DEPARTMENT_PADDING);
        }

        $webBlock->update(['layout' => $layout]);
    }
}
