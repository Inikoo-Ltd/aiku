<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Translations;

use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Catches a shop up with its master when it starts following it (HELP-5345): switching the
 * setting on only changed what later master edits do, so pages translated before stayed as they
 * were. Only texts a master change flagged for review, or still word for word the master's English,
 * are queued for translation. When the review mark was never set nobody knows who wrote the text, so
 * it is queued only if the master itself held that very text before (HELP-5352). Text a person
 * checked or ever saved by hand is left alone. A FAQ or a meta
 * description the master has and the shop page lacks is fetched too (HELP-5390).
 */
class SyncShopTextsFromMaster
{
    use AsAction;

    public const array TYPES = ['product', 'family', 'sub_department', 'department'];

    public string $commandSignature = 'catalogue:sync_texts_from_master {shop} {type : product, family, sub_department or department} {--missing : only the FAQ and meta description a page lacks} {--dry-run}';

    public string $jobQueue = 'translate-model';

    public function handle(Shop $shop, string $type, bool $dryRun = false, bool $onlyMissing = false): int
    {
        $skipsTexts = $onlyMissing || $shop->language->code === 'en';
        $queued     = 0;

        $this->models($shop, $type)->chunkById(200, function (Collection $models) use ($dryRun, $skipsTexts, &$queued) {
            foreach ($models as $model) {
                $fields = [...($skipsTexts ? [] : $this->outOfDateFields($model)), ...$this->missingFields($model)];
                if (!$fields) {
                    continue;
                }
                $queued++;
                if (!$dryRun) {
                    SyncTextFromMaster::dispatch($model, $fields);
                }
            }
        });

        return $queued;
    }

    public function models(Shop $shop, string $type): Builder
    {
        if ($type === 'product') {
            return Product::where('shop_id', $shop->id)
                ->whereNotNull('master_product_id')
                ->where('state', '!=', ProductStateEnum::DISCONTINUED)
                ->with(['masterProduct', 'webpage']);
        }

        return ProductCategory::where('shop_id', $shop->id)
            ->where('type', $type)
            ->whereNotNull('master_product_category_id')
            ->where('state', '!=', ProductCategoryStateEnum::DISCONTINUED)
            ->with(['masterProductCategory', 'webpage']);
    }

    /**
     * @return array<int, string>
     */
    public function outOfDateFields(Product|ProductCategory $model): array
    {
        $master = $model instanceof Product ? $model->masterProduct : $model->masterProductCategory;
        if (!$master) {
            return [];
        }

        $fields = array_filter(SyncTextFromMaster::TEXT_FIELDS, function (string $field) use ($model, $master) {
            $english = SyncTextFromMaster::englishText($master, $field);

            $reviewed = $model->{'is_'.$field.'_reviewed'};

            return filled($english) && ($reviewed === false
                || $model->{$field} === $english
                || ($reviewed === null && TranslateFromMaster::isMasterText($master, $field, $model->{$field})));
        });

        return $fields ? array_values(array_diff($fields, TranslateFromMaster::make()->fieldsSavedByPeople($model))) : [];
    }

    /**
     * @return array<int, string>
     */
    public function missingFields(Product|ProductCategory $model): array
    {
        $master = $model instanceof Product ? $model->masterProduct : $model->masterProductCategory;
        if (!$master) {
            return [];
        }

        return array_keys(array_filter([
            'faq'              => $model instanceof ProductCategory && SyncTextFromMaster::needsMasterFaq($model),
            'meta_description' => $model->webpage && blank($model->webpage->description) && filled($master->meta_description),
        ]));
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $type = $command->argument('type');
        if (!in_array($type, self::TYPES)) {
            $command->error('Type must be one of: '.implode(', ', self::TYPES));

            return 1;
        }

        $shop   = Shop::where('slug', $command->argument('shop'))->firstOrFail();
        $queued = $this->handle($shop, $type, (bool) $command->option('dry-run'), (bool) $command->option('missing'));

        $command->info(($command->option('dry-run') ? 'Would queue ' : 'Queued ').$queued." $type pages of $shop->slug");

        return 0;
    }
}
