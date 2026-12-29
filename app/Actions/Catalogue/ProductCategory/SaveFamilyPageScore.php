<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\ProductCategory;

use App\Actions\Catalogue\ProductCategory\UI\GetFamilyPageScore;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\FamilyPageScore;
use Lorisleiva\Actions\Concerns\AsAction;

class SaveFamilyPageScore
{
    use AsAction;

    /**
     * Keeps the page score of a family as GetFamilyPageScore works it out (HELP-5389), so the list
     * of a shop and its month figures read what the family page shows. Nothing is written when
     * nothing changed, as the family page saves on every visit.
     *
     * A bonus is paid from webmaster_reached_100_at, so it is set once and never changed or
     * cleared: the first time the live page of an active family is saved at webmaster score 100,
     * and only when an earlier save had one of the webmaster's checks failing. A page already at
     * 100 the first time it is saved, or whose only gap was a check not crawled yet, is nobody's
     * work and gets none; a page that drops and comes back is not counted again. The score is kept
     * when the family stops being active or its page is no longer live, marked as not active, so
     * coming back does not start its history again.
     *
     * @param  array<string, mixed>|null  $pageScore  the result of GetFamilyPageScore when the caller has it already
     */
    public function handle(ProductCategory $family, ?array $pageScore = null): ?FamilyPageScore
    {
        if ($family->type !== ProductCategoryTypeEnum::FAMILY) {
            return null;
        }

        $pageScore ??= GetFamilyPageScore::run($family);
        $saved     = FamilyPageScore::where('product_category_id', $family->id)->first();

        if (!$pageScore) {
            $saved?->update(['is_active' => false]);

            return null;
        }

        $checks         = collect($pageScore['areas'])->flatMap(fn (array $area) => $area['checks']);
        $webmasterScore = $pageScore['webmaster_score'];
        $isActive       = $family->state === ProductCategoryStateEnum::ACTIVE && $family->webpage->state === WebpageStateEnum::LIVE;
        $wasBelow100    = (bool)$saved?->was_below_100;
        $firstAt100     = $saved?->webmaster_first_100_at;
        $reachedAt      = $saved?->webmaster_reached_100_at;

        if ($isActive && $webmasterScore === 100 && !$firstAt100) {
            $firstAt100 = now();
            $reachedAt  = $wasBelow100 ? now() : null;
        }

        $values = [
            'shop_id'                  => $family->shop_id,
            'score'                    => $pageScore['score'],
            'webmaster_score'          => $webmasterScore,
            'failed_checks'            => $checks->where('is_passed', '!==', true)->pluck('key')->values()->all(),
            'is_active'                => $isActive,
            'was_below_100'            => $wasBelow100 || $checks->where('is_webmaster', true)->containsStrict('is_passed', false),
            'webmaster_first_100_at'   => $firstAt100,
            'webmaster_reached_100_at' => $reachedAt,
        ];

        if (!$saved) {
            return FamilyPageScore::firstOrCreate(['product_category_id' => $family->id], $values);
        }

        $saved->fill($values);

        if ($saved->isDirty()) {
            $saved->save();
        }

        return $saved;
    }

    /**
     * The page score for the family page, saved on the way, so an edit shows in the shop's list as
     * soon as the page comes back.
     *
     * @return array<string, mixed>|null
     */
    public function scored(ProductCategory $family): ?array
    {
        $pageScore = GetFamilyPageScore::run($family);
        $this->handle($family, $pageScore);

        return $pageScore;
    }
}
