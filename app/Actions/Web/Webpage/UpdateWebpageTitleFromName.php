<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 30 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage;

use App\Actions\Helpers\Translations\TranslateFromMaster;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\Webpage;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A page takes its title from the name its product or category has when the page is made, which in
 * a new shop page is still the master's English: the translation comes later, on the queue. So a
 * title that is still a name the master holds or held follows the shop's own name (INI-805). Any
 * other title was written for the page and stays.
 */
class UpdateWebpageTitleFromName
{
    use AsAction;

    public function handle(Product|ProductCategory $model): int
    {
        $master = $model instanceof Product ? $model->masterProduct : $model->masterProductCategory;

        if (!$master || blank($model->name) || $model->shop->language->code === 'en') {
            return 0;
        }

        return Webpage::where('model_type', $model->getMorphClass())
            ->where('model_id', $model->id)
            ->get()
            ->filter(fn (Webpage $webpage) => $webpage->title !== $model->name && TranslateFromMaster::isMasterText($master, 'name', $webpage->title))
            ->each(fn (Webpage $webpage) => UpdateWebpage::make()->action($webpage, ['title' => $model->name]))
            ->count();
    }
}
