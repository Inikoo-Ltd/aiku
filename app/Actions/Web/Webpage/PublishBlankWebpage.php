<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 26 Dec 2026 18:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage;

use App\Actions\Maintenance\Web\WithRepairWebpages;
use App\Actions\Web\Website\Layouts\FetchUsedProductWebBlock;
use App\Enums\Web\WebBlockType\WebBlockTemplateEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Web\Webpage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * A closed webpage whose published layout has no blocks would come back as an empty page (MER-30), so
 * it is published right before it reopens. Call it while the webpage is still closed: changing the
 * blocks of a live webpage asks the web editors to review it. A webpage that already has published
 * blocks is never touched, its unpublished changes stay unpublished.
 */
class PublishBlankWebpage
{
    use AsObject;
    use WithRepairWebpages;

    public function handle(Webpage $webpage): bool
    {
        if ($webpage->state !== WebpageStateEnum::CLOSED || Arr::get($webpage->published_layout, 'web_blocks')) {
            return false;
        }

        try {
            return DB::transaction(fn () => $this->publish($webpage));
        } catch (Throwable $exception) {
            report($exception);
            $webpage->refresh();

            return false;
        }
    }

    private function publish(Webpage $webpage): bool
    {
        if ($webpage->model instanceof Product) {
            $this->ensureProductWebBlocks($webpage);
        }

        if ($webpage->webBlocks()->doesntExist()) {
            return false;
        }

        UpdateWebpageContent::run($webpage->refresh());
        PublishWebpage::make()->action($webpage->refresh(), ['comment' => 'Published on reopening, the live page was empty']);

        return true;
    }

    private function ensureProductWebBlocks(Webpage $webpage): void
    {
        if ($webpage->webBlocks()->doesntExist()) {
            StoreProductWebpageDefaultWebBlocks::run($webpage);

            return;
        }

        $template = FetchUsedProductWebBlock::run($webpage->website);
        if ($this->getWebpageBlocksByType($webpage, $template)->isNotEmpty()) {
            return;
        }

        $this->normalizeWebBlockByType($webpage, WebBlockTemplateEnum::PRODUCT->templateCodes(), WebBlockTemplateEnum::PRODUCT);
        $webpage->modelHasWebBlocks()
            ->whereIn('id', $this->getWebpageBlocksByType($webpage, $template)->pluck('model_has_web_blocks_id'))
            ->update(['position' => 0]);
    }
}
