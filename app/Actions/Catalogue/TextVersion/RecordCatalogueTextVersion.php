<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\TextVersion;

use App\Actions\Helpers\Translations\SyncTextFromMaster;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Called by UpdateProduct and UpdateProductCategory, so every write to a shop text field is kept
 * whoever made it. The first time a field is recorded its previous text is kept too, because
 * nothing was stored before this existed.
 */
class RecordCatalogueTextVersion
{
    use AsAction;

    private static ?string $source = null;

    /** @var array<string, string> */
    private static array $masterTexts = [];

    /**
     * @param array<string, mixed> $changed
     * @param array<string, mixed> $before
     */
    public function handle(Product|ProductCategory $model, array $changed, array $before): void
    {
        foreach (array_intersect(SyncTextFromMaster::TEXT_FIELDS, array_keys($changed)) as $field) {
            $versions = CatalogueTextVersion::where('model_type', $model->getMorphClass())->where('model_id', $model->id)->where('field', $field);

            if (!$versions->exists() && filled($before[$field] ?? null)) {
                $this->store($model, $field, $before[$field], CatalogueTextVersion::SOURCE_EARLIER, null);
            }

            $source = $this->resolveSource($model);

            $this->store($model, $field, $model->{$field}, $source, in_array($source, [CatalogueTextVersion::SOURCE_USER, CatalogueTextVersion::SOURCE_RESTORE]) ? $this->staffUserId() : null);

            if (in_array($source, [CatalogueTextVersion::SOURCE_USER, CatalogueTextVersion::SOURCE_RESTORE])) {
                $versions->clone()->whereIn('source', CatalogueTextVersion::MASTER_SOURCES)->whereNull('checked_at')->update(['checked_at' => now()]);
            }
        }
    }

    /**
     * @param array<string, string> $masterTexts the English master text each field was translated from
     */
    public static function as(string $source, callable $callback, array $masterTexts = []): mixed
    {
        $previous            = self::$source;
        $previousMasterTexts = self::$masterTexts;
        self::$source        = $source;
        self::$masterTexts   = $masterTexts;

        try {
            return $callback();
        } finally {
            self::$source      = $previous;
            self::$masterTexts = $previousMasterTexts;
        }
    }

    private function staffUserId(): ?int
    {
        return auth()->user() instanceof User ? auth()->id() : null;
    }

    private function resolveSource(Product|ProductCategory $model): string
    {
        $source = self::$source ?? ($this->staffUserId() ? CatalogueTextVersion::SOURCE_USER : CatalogueTextVersion::SOURCE_SYSTEM);

        if ($source === CatalogueTextVersion::SOURCE_MASTER && $model->shop->language->code !== 'en') {
            return CatalogueTextVersion::SOURCE_AI_TRANSLATION;
        }

        return $source;
    }

    private function store(Product|ProductCategory $model, string $field, ?string $text, string $source, ?int $userId): void
    {
        CatalogueTextVersion::create([
            'shop_id'    => $model->shop_id,
            'model_type' => $model->getMorphClass(),
            'model_id'   => $model->id,
            'field'      => $field,
            'text'       => $text,
            'master_text' => $source === CatalogueTextVersion::SOURCE_EARLIER ? null : self::$masterTexts[$field] ?? null,
            'source'     => $source,
            'user_id'    => $userId,
            'checked_at' => in_array($source, CatalogueTextVersion::MASTER_SOURCES) ? null : now(),
        ]);
    }
}
