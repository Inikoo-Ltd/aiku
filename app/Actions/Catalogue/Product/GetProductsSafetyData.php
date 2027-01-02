<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 02 Jan 2027 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product;

use App\Enums\Goods\TradeUnit\TradeAttachmentScopeEnum;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The safety data customers download for many products at once. Queries do not grow with the number of products.
 */
class GetProductsSafetyData
{
    use AsObject;

    /**
     * Customers import the feeds by position: a new one goes at the end
     */
    public const array HEADINGS = [
        'eu_responsible_person'     => 'EU responsible person',
        'manufacturer'              => 'Manufacturer',
        'warnings'                  => 'Warnings',
        'how_to_use'                => 'How to use',
        'sds'                       => 'SDS',
        'ifra'                      => 'IFRA',
        'allergen_declarations'     => 'Allergen Declarations',
        'cpsr'                      => 'CPSR',
        'declaration_of_conformity' => 'Declaration of Conformity',
        'test_reports'              => 'Test Reports',
    ];

    private const array KEYS_BY_DOCUMENT_SCOPE = [
        TradeAttachmentScopeEnum::SDS->value                   => 'sds',
        TradeAttachmentScopeEnum::IFRA->value                  => 'ifra',
        TradeAttachmentScopeEnum::ALLERGEN_DECLARATIONS->value => 'allergen_declarations',
        TradeAttachmentScopeEnum::CPSR->value                  => 'cpsr',
        TradeAttachmentScopeEnum::DOC->value                   => 'declaration_of_conformity',
        TradeAttachmentScopeEnum::TEST_REPORTS->value          => 'test_reports',
    ];

    /**
     * @param array<int, int> $productIds
     *
     * @return array<int, array<string, string|list<string>|null>> by product id, keyed as HEADINGS: texts, then a list of links per document type, the last uploaded file first
     */
    public function handle(array $productIds): array
    {
        $products = DB::table('products')
            ->whereIn('id', $productIds)
            ->get(['id', 'shop_id', 'organisation_id', 'gpsr_manufacturer', 'gpsr_warnings', 'gpsr_manual']);

        $responsiblePersons = Organisation::whereIn('id', $products->pluck('organisation_id')->unique())->get()
            ->mapWithKeys(fn (Organisation $organisation) => [$organisation->id => Organisation::formatGpsrOperator($organisation->getGpsrResponsiblePerson('eu'))]);

        $responsiblePersonOverrides = DB::table('model_has_trade_units')
            ->join('trade_units', 'trade_units.id', '=', 'model_has_trade_units.trade_unit_id')
            ->where('model_has_trade_units.model_type', 'Product')
            ->whereIn('model_has_trade_units.model_id', $productIds)
            ->whereNull('trade_units.deleted_at')
            ->groupBy('model_has_trade_units.model_id')
            ->havingRaw('count(*) = 1')
            ->selectRaw('model_has_trade_units.model_id, max(trade_units.gpsr_eu_responsible) as eu_responsible')
            ->pluck('eu_responsible', 'model_id');

        $documents = $this->documentLinks($productIds, $products->pluck('shop_id')->unique()->all());

        $safetyData = [];
        foreach ($products as $product) {
            $safetyData[$product->id] = [
                'eu_responsible_person' => $this->singleLine($responsiblePersonOverrides->get($product->id) ?: $responsiblePersons->get($product->organisation_id)),
                'manufacturer'          => $this->manufacturer($product->gpsr_manufacturer),
                'warnings'              => $this->text($product->gpsr_warnings),
                'how_to_use'            => $this->text($product->gpsr_manual),
                ...array_fill_keys(self::KEYS_BY_DOCUMENT_SCOPE, []),
                ...$documents[$product->id] ?? [],
            ];
        }

        return $safetyData;
    }

    /**
     * @param array<int, int> $productIds
     * @param array<int, int> $shopIds
     *
     * @return array<int, array<string, list<string>>>
     */
    private function documentLinks(array $productIds, array $shopIds): array
    {
        $domains = Shop::whereIn('id', $shopIds)->with('website')->get()->mapWithKeys(fn (Shop $shop) => [$shop->id => $shop->website?->domain]);

        $links = [];
        DB::table('model_has_attachments')
            ->join('media', 'media.id', '=', 'model_has_attachments.media_id')
            ->join('products', 'products.id', '=', 'model_has_attachments.model_id')
            ->where('model_has_attachments.model_type', 'Product')
            ->whereIn('model_has_attachments.model_id', $productIds)
            ->whereIn('model_has_attachments.scope', array_keys(self::KEYS_BY_DOCUMENT_SCOPE))
            ->orderByDesc('media.id')
            ->get(['model_has_attachments.model_id', 'model_has_attachments.scope', 'media.ulid', 'products.shop_id'])
            ->each(function (object $document) use (&$links, $domains) {
                if ($domain = $domains->get($document->shop_id)) {
                    $links[$document->model_id][self::KEYS_BY_DOCUMENT_SCOPE[$document->scope]][] = 'https://'.$domain.'/attachment/'.$document->ulid.'/download';
                }
            });

        return $links;
    }

    /**
     * Some products hold only numbers here ("61", "54, 59, 61"), which name nobody
     */
    private function manufacturer(?string $manufacturer): ?string
    {
        return preg_match('/\pL/u', (string) $manufacturer) ? $this->singleLine($manufacturer) : null;
    }

    private function singleLine(?string $text): ?string
    {
        return $this->text(preg_replace('/\s*,?\s*\R\s*/u', ', ', trim((string) $text)));
    }

    private function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
