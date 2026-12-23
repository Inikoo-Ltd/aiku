<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\TextVersion;

use App\Actions\Helpers\Translations\SyncTextFromMaster;
use App\Actions\OrgAction;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class GetCatalogueTextVersions extends OrgAction
{
    public const int LIMIT = 50;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function handle(Product|ProductCategory $model, string $field): array
    {
        return CatalogueTextVersion::with('user')
            ->where('model_type', $model->getMorphClass())
            ->where('model_id', $model->id)
            ->where('field', $field)
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (CatalogueTextVersion $version) => [
                'id'           => $version->id,
                'text'         => $version->text,
                'master_text'  => $version->master_text === $version->text ? null : $version->master_text,
                'source'       => $version->source,
                'source_label' => self::sourceLabel($version),
                'created_at'   => $version->created_at,
                'is_current'   => $version->text === $model->{$field},
            ])
            ->all();
    }

    public static function sourceLabel(CatalogueTextVersion $version): string
    {
        return match ($version->source) {
            CatalogueTextVersion::SOURCE_MASTER         => __('Master edit'),
            CatalogueTextVersion::SOURCE_AI_TRANSLATION => __('AI translation of a master edit'),
            CatalogueTextVersion::SOURCE_MACHINE_TRANSLATION => __('AI translation'),
            CatalogueTextVersion::SOURCE_USER           => $version->user?->contact_name ?? __('A user'),
            CatalogueTextVersion::SOURCE_RESTORE        => __('Restored by :name', ['name' => $version->user?->contact_name ?? __('a user')]),
            CatalogueTextVersion::SOURCE_EARLIER        => __('Text before versions were kept'),
            default                                     => __('System'),
        };
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            "products.{$this->shop->id}.view",
            "products.{$this->shop->id}.edit",
            "web.{$this->shop->id}.edit",
            'group-webmaster.edit',
            'masters.edit',
        ]);
    }

    public function rules(): array
    {
        return ['field' => ['required', Rule::in(SyncTextFromMaster::TEXT_FIELDS)]];
    }

    public function inProduct(Product $product, ActionRequest $request): JsonResponse
    {
        $this->initialisationFromShop($product->shop, $request);

        return response()->json($this->handle($product, $this->validatedData['field']));
    }

    public function inProductCategory(ProductCategory $productCategory, ActionRequest $request): JsonResponse
    {
        $this->initialisationFromShop($productCategory->shop, $request);

        return response()->json($this->handle($productCategory, $this->validatedData['field']));
    }
}
