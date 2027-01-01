<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Sep 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\McpChange;

use App\Mcp\Tools\MasterPreOrderTool;
use App\Models\Catalogue\Product;
use App\Actions\Discounts\Offer\RestoreOffer;
use App\Models\Discounts\Offer;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use App\Mcp\Tools\OrgStockFlagsTool;
use App\Actions\Chat\ChatSession\WaitForCustomerReply;
use App\Actions\Inventory\OrgStock\DiscontinueOrgStocks;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\CRM\Livechat\ChatAssignmentStatusEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryCostTypeEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryServiceInvoiceTypeEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Chat\ChatSession;
use App\Models\Dispatching\PartnerShipment;
use App\Models\Inventory\OrgStock;
use App\Models\Ordering\Order;
use App\Models\Ordering\UpcomingTransaction;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Actions\Web\StaticWebsite\GetStaticWebsiteContentState;
use App\Models\Web\StaticWebsite;
use App\Models\Goods\TradeUnit;
use Illuminate\Support\Arr;
use App\Mcp\Tools\AikuMailshotContentTool;
use App\Models\Comms\Mailshot;
use App\Models\Dropshipping\ModelHasWebBlocks;
use App\Mcp\Tools\AikuWebpageContentTool;
use App\Models\Web\Webpage;
use App\Actions\Web\Webpage\SyncWebpageWebBlocks;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The state a change type touches, read the same way before a change, after it and before a
 * revert: a revert only goes ahead while the current snapshot still equals the stored after.
 */
class GetMcpChangeSnapshot
{
    use AsObject;

    public const array PRODUCTION_TABLES = [
        'artefact'         => 'artefacts',
        'raw_material'     => 'raw_materials',
        'manufacture_task' => 'manufacture_tasks',
    ];

    public const array PRODUCTION_RECORD_FIELDS = [
        'artefact'         => ['id', 'code', 'name', 'state', 'recommended_batch_size', 'shelf_life_days', 'artefact_family_id', 'artefact_department_id', 'org_stock_id', 'trade_unit_id'],
        'raw_material'     => ['id', 'code', 'description', 'type', 'state', 'unit', 'unit_cost', 'org_stock_id', 'trade_unit_id'],
        'manufacture_task' => ['id', 'code', 'name', 'description', 'status', 'is_piece_rate', 'is_recorded_in_kg', 'is_quantity_only'],
    ];

    public const array TRADE_UNIT_FIELDS = [
        'name', 'description', 'gross_weight', 'net_weight', 'marketing_weight', 'marketing_ingredients',
        'origin_country_id', 'tariff_code', 'duty_rate', 'hts_us', 'cpnp_number', 'ufi_number', 'scpn_number',
        'un_number', 'un_class', 'packing_group', 'proper_shipping_name',
    ];

    /**
     * The staff chat lists of a shop or organisation, by the key the tools use, with the key under settings.staff_chat.
     */
    public const STAFF_CHAT_LISTS = [
        'crm'              => 'crm_user_ids',
        'crm_backup'       => 'crm_backup_user_ids',
        'warehouse'        => 'warehouse_user_ids',
        'warehouse_backup' => 'warehouse_backup_user_ids',
    ];

    public function handle(McpChangeTypeEnum $type, array $target): array
    {
        return match ($type) {
            McpChangeTypeEnum::RELATED_PRODUCTS => $this->relatedProducts($target),
            McpChangeTypeEnum::ORG_STOCK_STATE  => $this->orgStockStates($target),
            McpChangeTypeEnum::SUPPLIER_PRODUCT_AVAILABILITY => $this->supplierProductAvailability($target),
            McpChangeTypeEnum::PARTNER_SHOPPING_LIST => $this->partnerShoppingList($target),
            McpChangeTypeEnum::PRODUCTION_RECORD => $this->productionRecord($target),
            McpChangeTypeEnum::PRODUCTION_RECIPE => $this->productionRecipes($target),
            McpChangeTypeEnum::PLACED_ORDER => $this->placedOrder($target),
            McpChangeTypeEnum::MASTER_PRICES => $this->masterPrices($target),
            McpChangeTypeEnum::MASTER_PRE_ORDER => $this->masterPreOrder($target),
            McpChangeTypeEnum::PRODUCT_FAMILY => $this->productFamily($target),
            McpChangeTypeEnum::FAMILY_PRODUCT_ORDER => $this->familyProductOrder($target),
            McpChangeTypeEnum::MASTER_COLLECTION_FAMILIES => $this->masterCollectionFamilies($target),
            McpChangeTypeEnum::OFFERS => $this->offers($target),
            McpChangeTypeEnum::SUPPLIER_COSTS => $this->supplierCosts($target),
            McpChangeTypeEnum::STARTER_PACK => $this->starterPack($target),
            McpChangeTypeEnum::STOCK_DELIVERY_COSTS => $this->stockDeliveryCosts($target),
            McpChangeTypeEnum::CUSTOMER_SERVICE => $this->customerService($target),
            McpChangeTypeEnum::CHAT_SPAM => $this->chatSpam($target),
            McpChangeTypeEnum::CHAT_CLOSED => ['status' => ChatSession::find($target['chat_session_id'])?->status?->value],
            McpChangeTypeEnum::TRADE_UNIT_PROPERTIES => $this->tradeUnitProperties($target),
            McpChangeTypeEnum::WEBSITE_REDIRECTS => $this->websiteRedirects($target),
            McpChangeTypeEnum::STOCK_LOCATIONS => $this->stockLocations($target),
            McpChangeTypeEnum::PRODUCTION_SETUP => $this->productionSetup($target),
            McpChangeTypeEnum::SUPPLIER_PRODUCT_LINKS => $this->supplierProductLinks($target),
            McpChangeTypeEnum::ORG_STOCK_AUTO_ORDERING => $this->orgStockAutoOrdering($target),
            McpChangeTypeEnum::ORG_STOCK_FLAGS => $this->orgStockFlags($target),
            McpChangeTypeEnum::PRODUCT_PACKAGING => $this->productPackaging($target),
            McpChangeTypeEnum::TRADE_UNIT_NON_PACKAGING => $this->tradeUnitNonPackaging($target),
            McpChangeTypeEnum::TRADE_UNIT_BATTERY_TYPE => $this->tradeUnitBatteryType($target),
            McpChangeTypeEnum::STAFF_CHAT_LISTS => $this->staffChatLists($target),
            McpChangeTypeEnum::MAILSHOT_CONTENT => $this->mailshotContent($target),
            McpChangeTypeEnum::MAILSHOT_SCHEDULE => $this->mailshotSchedule($target),
            McpChangeTypeEnum::WEBPAGE_CONTENT => isset($target['model_has_web_block_ids'])
                ? ['layouts' => ModelHasWebBlocks::with('webBlock')->whereIn('id', $target['model_has_web_block_ids'])->orderBy('id')->get()
                    ->mapWithKeys(fn (ModelHasWebBlocks $block) => [$block->id => json_decode(json_encode($block->webBlock->layout), true)])->all()]
                : ['blocks' => SyncWebpageWebBlocks::state(Webpage::findOrFail($target['webpage_id']))],
            McpChangeTypeEnum::CUSTOMS_INVOICE => ['shipments' => PartnerShipment::where('org_partner_id', $target['org_partner_id'])
                ->with('customsInvoices')
                ->orderBy('id')
                ->get()
                ->mapWithKeys(fn (PartnerShipment $partnerShipment) => [$partnerShipment->id => [$partnerShipment->reference, ...$partnerShipment->customsInvoices->pluck('reference')->all()]])
                ->all()],
            McpChangeTypeEnum::INFO_WEBSITE_CONTENT => GetStaticWebsiteContentState::run(
                StaticWebsite::find($target['static_website_id']),
                $target['pages'] ?? [],
                $target['components'] ?? []
            ),
        };
    }

    /**
     * @return array{mailshots: array<int, array{name: string, state: string, scheduled_at: ?string}>}
     */
    private function mailshotSchedule(array $target): array
    {
        return [
            'mailshots' => Mailshot::with('shop')->whereIn('id', $target['mailshot_ids'])->orderBy('id')->get()
                ->mapWithKeys(fn (Mailshot $mailshot) => [$mailshot->id => [
                    'name'         => $mailshot->shop->code.' '.$mailshot->subject,
                    'state'        => $mailshot->state->value,
                    'scheduled_at' => $mailshot->state === MailshotStateEnum::SCHEDULED ? $mailshot->scheduled_at?->toIso8601ZuluString() : null,
                ]])->all(),
        ];
    }

    /**
     * @return array{subject: ?string, preview_text: ?string, layout: array}
     */
    private function mailshotContent(array $target): array
    {
        $mailshot = Mailshot::findOrFail($target['mailshot_id']);

        return [
            'subject'      => $mailshot->subject,
            'preview_text' => $mailshot->preview_text,
            'layout'       => $mailshot->email?->unpublishedSnapshot?->layout ?? [],
        ];
    }

    /**
     * @return array{before: string, after: string}
     */
    public function describeChange(McpChangeTypeEnum $type, array $target, array $before, array $after): array
    {
        if ($type === McpChangeTypeEnum::MAILSHOT_CONTENT) {
            return $this->mailshotContentChange($before, $after);
        }

        if ($type === McpChangeTypeEnum::WEBPAGE_CONTENT && isset($before['blocks'])) {
            return $this->webpageContentChange($before['blocks'], $after['blocks']);
        }

        return [
            'before' => $this->describe($type, $target, $before),
            'after'  => $this->describe($type, $target, $after),
        ];
    }

    /**
     * Only what differs between the two drafts, so a one word change does not read as the whole email.
     *
     * @return array{before: string, after: string}
     */
    private function mailshotContentChange(array $before, array $after): array
    {
        $plain = fn (?string $html) => Str::limit(Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)))), 300);
        $parts = ['before' => [], 'after' => []];

        foreach (['subject', 'preview_text'] as $field) {
            if ($before[$field] !== $after[$field]) {
                $parts['before'][] = $field.': '.($before[$field] ?? '-');
                $parts['after'][]  = $field.': '.($after[$field] ?? '-');
            }
        }

        $textsBefore = AikuMailshotContentTool::moduleTexts($before['layout']);
        $textsAfter  = AikuMailshotContentTool::moduleTexts($after['layout']);
        foreach (array_intersect_key($textsBefore, $textsAfter) as $moduleId => $text) {
            if ($text['text'] !== $textsAfter[$moduleId]['text']) {
                $parts['before'][] = $text['type'].': '.$plain($text['text']);
                $parts['after'][]  = $text['type'].': '.$plain($textsAfter[$moduleId]['text']);
            }
        }

        $htmlAfter = AikuMailshotContentTool::htmlBlocks($after['layout']);
        foreach (array_intersect_key(AikuMailshotContentTool::htmlBlocks($before['layout']), $htmlAfter) as $moduleId => $html) {
            if ($html !== $htmlAfter[$moduleId]) {
                $parts['before'][] = 'html: '.$plain($html);
                $parts['after'][]  = 'html: '.$plain($htmlAfter[$moduleId]);
            }
        }

        $label   = fn (array $text) => $text['type'].': '.$plain($text['text']);
        $removed = array_map($label, array_values(array_diff_key($textsBefore, $textsAfter)));
        $added   = array_map($label, array_values(array_diff_key($textsAfter, $textsBefore)));
        foreach ($removed as $index => $text) {
            $match = array_search($text, $added, true);
            if ($match !== false) {
                unset($removed[$index], $added[$match]);
            }
        }
        foreach ($removed as $text) {
            $parts['before'][] = $text;
            $parts['after'][]  = Str::before($text, ':').': (removed)';
        }
        foreach ($added as $text) {
            $parts['before'][] = Str::before($text, ':').': (new)';
            $parts['after'][]  = $text;
        }

        $structureBefore = $this->mailshotStructure($before['layout']);
        $structureAfter  = $this->mailshotStructure($after['layout']);
        if ($structureBefore !== $structureAfter) {
            $parts['before'][] = $structureBefore;
            $parts['after'][]  = $structureAfter;
        }

        foreach ($this->mailshotStyleChanges($before['layout'], $after['layout']) as [$styleBefore, $styleAfter]) {
            $parts['before'][] = $styleBefore;
            $parts['after'][]  = $styleAfter;
        }

        if (!$parts['before'] && $before['layout'] != $after['layout']) {
            $parts['before'][] = 'workshop draft before';
            $parts['after'][]  = 'workshop draft changed (styles, links or pictures)';
        }

        return [
            'before' => Str::limit(implode(' | ', $parts['before']), 2000),
            'after'  => Str::limit(implode(' | ', $parts['after']), 2000),
        ];
    }

    /**
     * Only what differs between the two drafts of the page: texts, blocks added or removed, order, who sees a block, and other settings.
     *
     * @return array{before: string, after: string}
     */
    private function webpageContentChange(array $before, array $after): array
    {
        $plain   = fn (?string $html) => Str::limit(Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)))), 300);
        $label   = fn (array $block) => trim($block['type'].': '.AikuWebpageContentTool::blockSummary($block['type'], $block['layout']), ': ');
        $shown   = fn (array $block) => AikuWebpageContentTool::shownTo($block['show'], $block['show_logged_in'], $block['show_logged_out']);
        $blocksBefore = collect($before)->keyBy('id');
        $blocksAfter  = collect($after)->keyBy('id');
        $parts   = ['before' => [], 'after' => []];

        foreach ($blocksBefore->intersectByKeys($blocksAfter) as $id => $block) {
            $blockAfter  = $blocksAfter[$id];
            $textsBefore = AikuWebpageContentTool::layoutTexts($block['layout']);
            $textsAfter  = AikuWebpageContentTool::layoutTexts($blockAfter['layout']);
            foreach (array_unique([...array_keys($textsBefore), ...array_keys($textsAfter)]) as $path) {
                if (($textsBefore[$path] ?? null) !== ($textsAfter[$path] ?? null)) {
                    $parts['before'][] = $block['type'].': '.$plain($textsBefore[$path] ?? '-');
                    $parts['after'][]  = $block['type'].': '.$plain($textsAfter[$path] ?? '-');
                }
            }
            if ($shown($block) !== $shown($blockAfter)) {
                $parts['before'][] = $block['type'].' shown to '.$shown($block);
                $parts['after'][]  = $block['type'].' shown to '.$shown($blockAfter);
            }
            $styles      = fn (array $layout) => Arr::dot((array) Arr::get($layout, AikuWebpageContentTool::STYLE_ROOT));
            $stylesBefore = $styles($block['layout']);
            $stylesAfter  = $styles($blockAfter['layout']);
            $styleKeys    = collect([...array_keys($stylesBefore), ...array_keys($stylesAfter)])->unique()
                ->filter(fn (string $key) => !str_ends_with($key, 'unit') && ($stylesBefore[$key] ?? null) !== ($stylesAfter[$key] ?? null))->sort()->values();
            if ($styleKeys->isNotEmpty()) {
                $name = fn (string $key) => str_replace('.value', '', $key);
                $parts['before'][] = $block['type'].' style: '.Str::limit($styleKeys->map(fn ($key) => $name($key).' '.($stylesBefore[$key] ?? '-'))->implode(', '), 300);
                $parts['after'][]  = $block['type'].' style: '.Str::limit($styleKeys->map(fn ($key) => $name($key).' '.($stylesAfter[$key] ?? '-'))->implode(', '), 300);
            }

            foreach (['link' => 'layoutLinks', 'picture' => 'layoutPictures'] as $kind => $method) {
                $valuesBefore = AikuWebpageContentTool::$method($block['layout']);
                $valuesAfter  = AikuWebpageContentTool::$method($blockAfter['layout']);
                foreach (array_unique([...array_keys($valuesBefore), ...array_keys($valuesAfter)]) as $path) {
                    if (($valuesBefore[$path] ?? null) !== ($valuesAfter[$path] ?? null)) {
                        $parts['before'][] = $block['type'].' '.$kind.': '.($valuesBefore[$path] ?? '-');
                        $parts['after'][]  = $block['type'].' '.$kind.': '.($valuesAfter[$path] ?? '-');
                    }
                }
            }

            $covered = fn (string $key) => str_starts_with($key, AikuWebpageContentTool::STYLE_ROOT)
                || preg_match('/\.(link|link_data|source|alt)(\.|$)/', $key);
            $other = fn (array $layout, array $texts) => collect(array_diff_key(Arr::dot($layout), $texts))
                ->reject(fn ($value, string $key) => $covered($key))->all();
            if ($other($block['layout'], $textsBefore) != $other($blockAfter['layout'], $textsAfter)) {
                $parts['before'][] = $block['type'].' settings before';
                $parts['after'][]  = $block['type'].' other settings changed';
            }
        }

        $position = fn ($blocks, int $id) => $blocks->keys()->search($id) + 1;
        foreach ($blocksBefore->diffKeys($blocksAfter) as $id => $block) {
            $parts['before'][] = $label($block).' (position '.$position($blocksBefore, $id).')';
            $parts['after'][]  = $block['type'].': (removed)';
        }
        foreach ($blocksAfter->diffKeys($blocksBefore) as $id => $block) {
            $parts['before'][] = $block['type'].': (new)';
            $parts['after'][]  = $label($block).' (position '.$position($blocksAfter, $id).($shown($block) !== 'everyone' ? ', shown to '.$shown($block) : '').')';
        }

        $order = fn ($blocks) => 'order: ['.$blocks->pluck('type')->implode(' / ').']';
        if ($blocksBefore->intersectByKeys($blocksAfter)->keys()->all() !== $blocksAfter->intersectByKeys($blocksBefore)->keys()->all()) {
            $parts['before'][] = $order($blocksBefore);
            $parts['after'][]  = $order($blocksAfter);
        }

        return [
            'before' => Str::limit(implode(' | ', $parts['before']), 2000),
            'after'  => Str::limit(implode(' | ', $parts['after']), 2000),
        ];
    }

    /**
     * The workshop styles that differ on the email, on each row and on each block found in both drafts.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function mailshotStyleChanges(array $before, array $after): array
    {
        $changes = [];
        $compare = function (string $label, string $kind, array $old, array $new) use (&$changes) {
            $paths = collect(AikuMailshotContentTool::styleProperties($kind))
                ->mapWithKeys(fn (array $definition, string $property) => [$definition['path'] => isset($definition['part']) ? 'line' : $property])
                ->merge(array_flip(AikuMailshotContentTool::LINK_PATHS[$kind] ?? []));
            $differ = $paths->filter(fn (string $property, string $path) => data_get($old, $path) !== data_get($new, $path));
            if ($differ->isNotEmpty()) {
                $changes[] = [
                    $label.': '.$differ->map(fn (string $property, string $path) => $property.' '.(data_get($old, $path) ?? '-'))->implode(', '),
                    $label.': '.$differ->map(fn (string $property, string $path) => $property.' '.(data_get($new, $path) ?? '-'))->implode(', '),
                ];
            }
        };

        $compare('email', 'email', $before, $after);

        $rowsAfter = collect(Arr::get($after, 'page.rows', []))->keyBy(fn (array $row, int $index) => $row['uuid'] ?? "row-$index");
        $blocksAfter = [];
        foreach (Arr::get($after, 'page.rows', []) as $rowIndex => $row) {
            foreach ($row['columns'] ?? [] as $columnIndex => $column) {
                foreach ($column['modules'] ?? [] as $moduleIndex => $module) {
                    if (isset($module['uuid'])) {
                        $blocksAfter[$module['uuid']] = $module;
                    }
                    $blocksAfter["position-$rowIndex-$columnIndex-$moduleIndex"] ??= $module;
                }
            }
        }

        foreach (Arr::get($before, 'page.rows', []) as $rowIndex => $row) {
            $rowAfter = $rowsAfter->get($row['uuid'] ?? "row-$rowIndex");
            if ($rowAfter) {
                $compare('row '.($rowIndex + 1), 'row', $row, $rowAfter);
            }
            foreach ($row['columns'] ?? [] as $columnIndex => $column) {
                foreach ($column['modules'] ?? [] as $moduleIndex => $module) {
                    $moduleAfter = $blocksAfter[AikuMailshotContentTool::moduleId($module, $rowIndex, $columnIndex, $moduleIndex)] ?? null;
                    if ($moduleAfter) {
                        $block   = AikuMailshotContentTool::blockType($module);
                        $summary = Str::limit(AikuMailshotContentTool::blockSummary($module), 40);
                        $compare($summary === '' ? $block : "$block \"$summary\"", $block, $module, $moduleAfter);
                    }
                }
            }
        }

        return $changes;
    }

    private function mailshotStructure(array $layout): string
    {
        return 'layout: '.collect(AikuMailshotContentTool::layoutTree($layout))
            ->map(fn (array $row) => '['.collect($row['columns'])->map(fn (array $column) => collect($column['blocks'])->pluck('block')->implode(', ') ?: 'empty')->implode(' / ').']')
            ->implode(' ');
    }

    public function describe(McpChangeTypeEnum $type, array $target, array $snapshot): string
    {
        if ($type === McpChangeTypeEnum::INFO_WEBSITE_CONTENT) {
            return GetStaticWebsiteContentState::make()->describe($snapshot);
        }

        if ($type === McpChangeTypeEnum::STAFF_CHAT_LISTS) {
            $usernames = DB::table('users')->whereIn('id', collect($snapshot)->flatten()->unique()->all())->pluck('username', 'id');
            $codes     = [
                'shops'         => DB::table('shops')->whereIn('id', array_keys($snapshot['shops']))->pluck('code', 'id'),
                'organisations' => DB::table('organisations')->whereIn('id', array_keys($snapshot['organisations']))->pluck('code', 'id'),
            ];

            return collect(['shops', 'organisations'])
                ->flatMap(fn (string $level) => collect($snapshot[$level])->map(
                    fn (array $lists, $id) => ($codes[$level][$id] ?? '#'.$id).($level === 'organisations' ? ' (organisation)' : '').': '.collect($lists)
                        ->map(fn (array $userIds, string $list) => $list.'='.(collect($userIds)->map(fn ($userId) => $usernames[$userId] ?? '#'.$userId)->implode(', ') ?: '-'))
                        ->implode('; ')
                ))
                ->implode(' | ');
        }

        if ($type === McpChangeTypeEnum::STOCK_LOCATIONS) {
            return collect($target['pairs'])
                ->map(fn (array $pair) => $pair['sko'].' @ '.$pair['location'].': '.(isset($snapshot['pairs'][$pair['org_stock_id'].'-'.$pair['location_id']]) ? 'on location' : 'not on location'))
                ->implode(', ');
        }

        if ($type === McpChangeTypeEnum::PRODUCTION_SETUP) {
            $departments = DB::table('artefact_departments')->where('production_id', $target['production_id'])->pluck('code', 'id');
            $artisans    = DB::table('employees')->whereIn('id', collect($snapshot['areas'])->pluck('artisan_ids')->flatten())->pluck('contact_name', 'id');

            return 'factory location: '.($snapshot['factory_location'] ?? '-').'; '.(collect($snapshot['areas'])
                ->map(fn (array $area) => $area['name'].' (departments: '.(collect($area['department_ids'])->map(fn ($id) => $departments[$id] ?? '#'.$id)->implode(', ') ?: '-')
                    .'; artisans: '.(collect($area['artisan_ids'])->map(fn ($id) => $artisans[$id] ?? '#'.$id)->implode(', ') ?: '-').')')
                ->implode('; ') ?: 'no work areas');
        }

        if ($type === McpChangeTypeEnum::ORG_STOCK_STATE) {
            return collect($snapshot['org_stocks'])
                ->map(fn (array $orgStock) => $orgStock['code'].': '.$orgStock['state'].($orgStock['scheduled'] ? ' (scheduled '.$orgStock['scheduled']['to_state'].')' : ''))
                ->implode(', ');
        }

        if ($type === McpChangeTypeEnum::ORG_STOCK_AUTO_ORDERING) {
            return collect($snapshot['org_stocks'])
                ->map(fn (array $orgStock) => $orgStock['code'].': '.($orgStock['do_not_auto_order'] ? 'kept out of order suggestions' : 'suggested'))
                ->implode(', ');
        }

        if ($type === McpChangeTypeEnum::MASTER_PRE_ORDER) {
            return collect($snapshot['master_assets'])
                ->map(fn (array $masterAsset) => $masterAsset['code'].': '.collect(Arr::except($masterAsset, 'code'))->map(fn ($value, string $field) => $field.'='.json_encode($value))->implode(', '))
                ->implode('; ');
        }

        if ($type === McpChangeTypeEnum::STARTER_PACK) {
            return $snapshot['master_asset']
                ? $snapshot['master_asset']['code'].': '.collect($snapshot['master_asset']['trade_units'])->map(fn ($quantity, string $code) => (float) $quantity.' x '.$code)->implode(', ')
                    .'; '.collect(Arr::only($snapshot['master_asset']['prices'], ['GBP', 'EUR']))->map(fn ($value, string $currencyCode) => $currencyCode.' '.$value)->implode(', ')
                : 'no starter pack '.$target['code'];
        }

        if ($type === McpChangeTypeEnum::SUPPLIER_COSTS) {
            return collect($snapshot['supplier_products'])->map(fn (array $row) => $row['code'].' '.$row['cost'])
                ->merge(collect($snapshot['lines'])->map(fn (array $row) => $row['purchase_order'].' '.$row['code'].' '.$row['unit_cost']))
                ->implode(', ');
        }

        if ($type === McpChangeTypeEnum::FAMILY_PRODUCT_ORDER) {
            $positions = $target['master_family_id'] ? $snapshot['master'] : $snapshot['products'];
            $codes     = $target['master_family_id'] ? MasterAsset::withTrashed()->whereIn('id', array_keys($positions))->pluck('code', 'id') : Product::withTrashed()->whereIn('id', array_keys($positions))->pluck('code', 'id');

            return collect($positions)->filter(fn ($position) => $position !== null)->sort()->keys()->map(fn ($id) => $codes[$id] ?? $id)->unique()->take(15)->implode(', ').' ...';
        }

        if ($type === McpChangeTypeEnum::OFFERS) {
            $offers = Offer::withTrashed()->whereIn('id', array_keys($snapshot['offers']))->with(['shop:id,code', 'trigger'])->get()->keyBy('id');

            return collect($snapshot['offers'])->map(function (array $was, int $offerId) use ($offers) {
                $percentages = collect($was['allowances'])->pluck('data.percentage_off')->filter()->map(fn ($percentage) => round(100 * $percentage, 2).'%')->implode(', ');

                return trim($offers[$offerId]?->shop?->code.' '.$offers[$offerId]?->trigger?->code.' '.$percentages).' '.$was['state'].' '.($was['start_at'] ?? '-').' to '.($was['end_at'] ?? '-');
            })->implode('; ');
        }

        if ($type === McpChangeTypeEnum::MASTER_COLLECTION_FAMILIES) {
            $codes = MasterProductCategory::withTrashed()->whereIn('id', $snapshot['master'])->pluck('code', 'id');

            return count($snapshot['master']).' families: '.collect($snapshot['master'])->map(fn ($id) => $codes[$id] ?? $id)->sort(SORT_NATURAL | SORT_FLAG_CASE)->implode(', ');
        }

        if ($type === McpChangeTypeEnum::PRODUCT_FAMILY) {
            return collect($snapshot['products'])
                ->map(fn (array $product) => $product['shop'].' '.$product['code'].': family '.($product['family'] ?? 'none').', golden '.($product['is_golden_product'] ? 'yes' : 'no'))
                ->implode('; ');
        }

        if ($type === McpChangeTypeEnum::ORG_STOCK_FLAGS) {
            return collect($snapshot['org_stocks'])
                ->map(fn (array $orgStock) => $orgStock['code'].': '.collect(OrgStockFlagsTool::FLAGS)->map(fn (string $flag) => $flag.'='.($orgStock[$flag] ? 'yes' : 'no'))->implode(', '))
                ->implode('; ');
        }

        if ($type === McpChangeTypeEnum::PRODUCT_PACKAGING) {
            return collect($snapshot['trade_units'])
                ->map(fn (array $tradeUnit) => $tradeUnit['code'].': '.($tradeUnit['packaging_family'] ?? 'no packaging'))
                ->implode('; ');
        }

        if ($type === McpChangeTypeEnum::TRADE_UNIT_NON_PACKAGING) {
            return collect($snapshot['trade_units'])
                ->map(fn (array $tradeUnit) => $tradeUnit['code'].': '.(collect($tradeUnit['non_packaging_materials'])->map(fn ($grams, string $material) => $material.' '.$grams.' g')->implode(', ') ?: 'none'))
                ->implode('; ');
        }

        if ($type === McpChangeTypeEnum::TRADE_UNIT_BATTERY_TYPE) {
            return collect($snapshot['trade_units'])
                ->map(fn (array $tradeUnit) => $tradeUnit['code'].': '.($tradeUnit['battery_type'] ?? 'none'))
                ->implode('; ');
        }

        if ($type === McpChangeTypeEnum::SUPPLIER_PRODUCT_LINKS) {
            return collect($snapshot['links'])
                ->groupBy('sko')
                ->map(fn ($links, string $sko) => $sko.': '.$links->map(fn (array $link) => $link['supplier'].' '.$link['supplier_product'])->implode(', '))
                ->implode('; ') ?: 'not linked to any supplier';
        }

        if ($type === McpChangeTypeEnum::SUPPLIER_PRODUCT_AVAILABILITY) {
            return collect($snapshot['org_supplier_products'])
                ->map(fn (array $row) => $row['code'].' ('.$row['organisation'].'): '.($row['is_available'] ? 'available' : 'unavailable'))
                ->merge(collect($snapshot['supplier_products'])->map(fn (array $row) => $row['code'].' (supplier): '.($row['is_available'] ? 'available' : 'unavailable')))
                ->implode(', ');
        }

        if ($type === McpChangeTypeEnum::PARTNER_SHOPPING_LIST) {
            $codes = DB::table('stocks')->whereIn('id', $target['stock_ids'])->pluck('code', 'id');

            return collect($target['stock_ids'])
                ->map(fn ($stockId) => ($codes[$stockId] ?? '#'.$stockId).': '.($snapshot['lines'][$stockId]['quantity'] ?? 'not on list'))
                ->implode(', ');
        }

        if ($type === McpChangeTypeEnum::PLACED_ORDER) {
            $purchaseOrders = collect($snapshot['purchase_orders'])->map(fn (array $purchaseOrder) => $purchaseOrder['reference'].': '.$purchaseOrder['state'].' '.$purchaseOrder['lines'].' lines');
            if (isset($target['org_supplier_id'])) {
                return $purchaseOrders->implode(', ') ?: 'no open purchase order';
            }

            return trans_choice(':count line in the basket|:count lines in the basket', $snapshot['basket_lines'])
                .($snapshot['sent_lines'] ? ', sent: '.collect($snapshot['sent_lines'])->implode(', ') : '')
                .$purchaseOrders->map(fn (string $purchaseOrder) => ', '.$purchaseOrder)->implode('');
        }

        if ($type === McpChangeTypeEnum::MASTER_PRICES) {
            $codes = DB::table('master_assets')->whereIn('id', $target['master_asset_ids'])->pluck('code', 'id');

            return collect($snapshot['prices'])
                ->map(fn (array $prices, $masterAssetId) => ($codes[$masterAssetId] ?? '#'.$masterAssetId).': '.collect(Arr::only($prices, ['GBP', 'EUR']) ?: $prices)
                    ->map(fn (array $price, string $currencyCode) => $currencyCode.' '.$price['value'])
                    ->implode(', '))
                ->implode('; ');
        }

        if ($type === McpChangeTypeEnum::STOCK_DELIVERY_COSTS) {
            $deliveryCurrency = DB::table('stock_deliveries')
                ->join('currencies', 'currencies.id', '=', 'stock_deliveries.currency_id')
                ->where('stock_deliveries.id', $target['stock_delivery_id'])
                ->value('currencies.code');
            $currencyCodes    = DB::table('currencies')->pluck('code', 'id');

            return collect($snapshot['costs'])
                ->map(function (array $cost) use ($deliveryCurrency, $currencyCodes) {
                    $name = $cost['type'] === 'extra' && $cost['category']
                        ? (StockDeliveryServiceInvoiceTypeEnum::labels()[$cost['category']] ?? $cost['category'])
                        : (StockDeliveryCostTypeEnum::labels()[$cost['type']] ?? $cost['type']);

                    $value = match (true) {
                        $cost['is_na']             => 'n/a',
                        $cost['amount'] !== null   => number_format((float) $cost['amount'], 2, '.', '').' '.($currencyCodes[$cost['currency_id']] ?? $deliveryCurrency).($cost['is_estimate'] ? ' (estimate)' : ''),
                        $cost['is_waiting_for_invoice'] => 'waiting for the invoice',
                        default                    => 'not set',
                    };

                    return $name.' '.$value;
                })
                ->implode('; ') ?: 'no costs';
        }

        if ($type === McpChangeTypeEnum::CUSTOMER_SERVICE) {
            return collect([
                'chat '.$snapshot['chat']['status'].($snapshot['chat']['held_by'] ? ', held by '.$snapshot['chat']['held_by'] : ', held by nobody'),
                $snapshot['chat']['agent_messages'].' replies',
                $snapshot['chat']['waiting_until'] ? 'waiting for the customer until '.$snapshot['chat']['waiting_until'] : null,
                $snapshot['customer'] ? $snapshot['customer']['name'].' balance '.$snapshot['customer']['balance'] : 'no customer linked',
                $snapshot['order'] ? $snapshot['order']['reference'].': '.collect($snapshot['order']['lines'])->map(fn ($quantity, $code) => $code.' x'.$quantity)->implode(', ')
                    .', to '.$snapshot['order']['delivery_address']
                    .', '.count($snapshot['order']['refunds']).' refunds, '.count($snapshot['order']['replacements']).' replacements, '.$snapshot['order']['follow_ons'].' in next order'
                    .collect($snapshot['order']['notes'])->filter()->map(fn ($note, $field) => ', '.$field.': '.$note)->implode('') : null,
            ])->filter()->implode('; ');
        }

        if ($type === McpChangeTypeEnum::CUSTOMS_INVOICE) {
            return collect($snapshot['shipments'])->map(fn (array $references) => array_shift($references).($references ? ' ('.implode(', ', $references).')' : ' (no customs invoices yet)'))->implode(', ') ?: 'no trucks';
        }

        if ($type === McpChangeTypeEnum::CHAT_CLOSED) {
            return 'chat '.$snapshot['status'];
        }

        if ($type === McpChangeTypeEnum::CHAT_SPAM) {
            return ($snapshot['is_spam'] ? 'in spam' : 'in the inbox').($snapshot['sender_blocked'] ? ', sender blocked' : '');
        }

        if ($type === McpChangeTypeEnum::MAILSHOT_SCHEDULE) {
            return collect($snapshot['mailshots'])
                ->map(fn (array $mailshot) => $mailshot['name'].': '.($mailshot['scheduled_at'] ? 'scheduled for '.$mailshot['scheduled_at'] : $mailshot['state']))
                ->implode('; ');
        }

        if ($type === McpChangeTypeEnum::MAILSHOT_CONTENT) {
            return Str::limit(trim('subject: '.$snapshot['subject'].' | preview: '.($snapshot['preview_text'] ?? '-').' | '.collect(AikuMailshotContentTool::moduleTexts($snapshot['layout']))
                ->map(fn (array $text) => strip_tags($text['text']))->filter()->implode(' | ')), 2000);
        }

        if ($type === McpChangeTypeEnum::WEBPAGE_CONTENT && isset($snapshot['blocks'])) {
            return Str::limit(collect($snapshot['blocks'])->map(fn (array $block) => $block['type'].': '.AikuWebpageContentTool::blockSummary($block['type'], $block['layout']))->implode(' | '), 2000);
        }

        if ($type === McpChangeTypeEnum::WEBPAGE_CONTENT) {
            return collect($snapshot['layouts'])
                ->map(fn ($layout, $blockId) => 'block '.$blockId.': '.Str::limit(trim(strip_tags(collect(Arr::dot(Arr::get($layout, 'data.fieldValue', [])))->filter(fn ($value, $path) => is_string($value) && !str_contains($path, 'container'))->implode(' '))), 300))
                ->implode(' | ');
        }

        if ($type === McpChangeTypeEnum::TRADE_UNIT_PROPERTIES) {
            return $target['code'].': '.collect($snapshot)->except('barcode_id')->map(fn ($value, $field) => $field.'='.($value ?? '-'))->implode(', ');
        }

        if ($type === McpChangeTypeEnum::WEBSITE_REDIRECTS) {
            $fromPaths = DB::table('redirects')->whereIn('id', array_keys($snapshot['redirects']))->pluck('from_path', 'id');
            $toPaths   = DB::table('webpages')->whereIn('id', array_values($snapshot['redirects']))->pluck('url', 'id');

            return collect($snapshot['redirects'])
                ->map(fn ($toWebpageId, $redirectId) => '/'.($fromPaths[$redirectId] ?? '#'.$redirectId).' -> /'.($toPaths[$toWebpageId] ?? '#'.$toWebpageId))
                ->implode(', ');
        }

        if ($type === McpChangeTypeEnum::PRODUCTION_RECORD) {
            return collect($snapshot)->map(fn ($value, $field) => $field.'='.($value ?? '-'))->implode(', ') ?: 'not there';
        }

        if ($type === McpChangeTypeEnum::PRODUCTION_RECIPE) {
            $steps         = collect($snapshot['artefacts'])->flatten(1);
            $taskCodes     = DB::table('manufacture_tasks')->whereIn('id', $steps->pluck('manufacture_task_id'))->pluck('code', 'id');
            $materialCodes = DB::table('raw_materials')->whereIn('id', $steps->pluck('raw_materials')->flatten(1)->pluck('raw_material_id'))->pluck('code', 'id');
            $artefactCodes = DB::table('artefacts')->whereIn('id', $target['artefact_ids'])->pluck('code', 'id');

            return collect($snapshot['artefacts'])
                ->map(fn (array $recipe, $artefactId) => ($artefactCodes[$artefactId] ?? '#'.$artefactId).': '.(collect($recipe)
                    ->map(fn (array $step) => $step['position'].' '.($taskCodes[$step['manufacture_task_id']] ?? '#'.$step['manufacture_task_id'])
                        .' x'.(float) $step['units_per_artefact']
                        .($step['standard_rate'] !== null ? ' @'.(float) $step['standard_rate'].'/h' : '')
                        .(isset($step['mix_batch_kg']) ? ' mix '.(float) $step['mix_batch_kg'].'kg' : '')
                        .collect($step['raw_materials'])->map(fn (array $rawMaterial) => ' +'.($materialCodes[$rawMaterial['raw_material_id']] ?? '#'.$rawMaterial['raw_material_id']).' '.(float) $rawMaterial['quantity_per_unit'])->implode(''))
                    ->implode('; ') ?: 'no steps'))
                ->implode(' | ');
        }

        $codes = DB::table($target['level'] === 'master' ? 'master_assets' : 'products')
            ->whereIn('id', $snapshot['ids'])
            ->pluck('code', 'id');

        return collect($snapshot['ids'])->map(fn ($id) => $codes[$id] ?? '#'.$id)->implode(', ') ?: '-';
    }

    /**
     * @return array{shops: array<int, array<string, array<int, int>>>, organisations: array<int, array<string, array<int, int>>>}
     */
    private function staffChatLists(array $target): array
    {
        $lists = fn (?string $settings) => collect(self::STAFF_CHAT_LISTS)
            ->map(fn (string $key) => array_values(array_map('intval', Arr::get(json_decode($settings ?? '{}', true) ?? [], 'staff_chat.'.$key) ?? [])))
            ->all();

        return [
            'shops'         => DB::table('shops')->whereIn('id', $target['shop_ids'] ?? [])->orderBy('id')->pluck('settings', 'id')->map($lists)->all(),
            'organisations' => DB::table('organisations')->whereIn('id', $target['organisation_ids'] ?? [])->orderBy('id')->pluck('settings', 'id')->map($lists)->all(),
        ];
    }

    private function websiteRedirects(array $target): array
    {
        return [
            'redirects' => DB::table('redirects')
                ->whereIn('id', $target['redirect_ids'])
                ->orderBy('id')
                ->pluck('to_webpage_id', 'id')
                ->map(fn ($toWebpageId) => (int) $toWebpageId)
                ->all(),
        ];
    }

    /**
     * @return array{pairs: array<string, float>}
     */
    private function stockLocations(array $target): array
    {
        $pairs = [];
        foreach ($target['pairs'] as $pair) {
            $quantity = DB::table('location_org_stocks')->where('org_stock_id', $pair['org_stock_id'])->where('location_id', $pair['location_id'])->value('quantity');
            if ($quantity !== null) {
                $pairs[$pair['org_stock_id'].'-'.$pair['location_id']] = (float) $quantity;
            }
        }

        return ['pairs' => $pairs];
    }

    private function productionSetup(array $target): array
    {
        $production = DB::table('productions')->where('id', $target['production_id'])->first(['factory_location_id']);

        return [
            'factory_location_id' => $production?->factory_location_id,
            'factory_location'    => $production?->factory_location_id ? DB::table('locations')->where('id', $production->factory_location_id)->value('code') : null,
            'areas'               => DB::table('work_areas')->where('production_id', $target['production_id'])->orderBy('id')->get(['id', 'name'])
                ->mapWithKeys(fn ($area) => [$area->id => [
                    'name'           => $area->name,
                    'department_ids' => DB::table('artefact_departments')->where('work_area_id', $area->id)->whereNull('deleted_at')->orderBy('id')->pluck('id')->all(),
                    'artisan_ids'    => DB::table('artisan_assignments')->where('artisanable_type', 'WorkArea')->where('artisanable_id', $area->id)->orderBy('employee_id')->pluck('employee_id')->all(),
                ]])
                ->all(),
        ];
    }

    private function tradeUnitProperties(array $target): array
    {
        return (array) DB::table('trade_units')
            ->where('id', $target['trade_unit_id'])
            ->first([...self::TRADE_UNIT_FIELDS, 'barcode_id', 'barcode']);
    }

    /**
     * @return array{master_asset: ?array{code: string, trade_units: array<string, string>, prices: array<string, string>}}
     */
    private function starterPack(array $target): array
    {
        $masterAsset = MasterAsset::where('master_shop_id', $target['master_shop_id'])
            ->whereRaw('lower(code) = ?', [strtolower($target['code'])])
            ->with('tradeUnits')
            ->first();

        return ['master_asset' => $masterAsset ? [
            'code'        => $masterAsset->code,
            'trade_units' => $masterAsset->tradeUnits->sortBy('code')->mapWithKeys(fn ($tradeUnit) => [$tradeUnit->code => (string) (float) $tradeUnit->pivot->quantity])->all(),
            'prices'      => collect($masterAsset->master_prices ?? [])->map(fn ($price) => (string) (float) ($price['value'] ?? 0))->sortKeys()->all(),
        ] : null];
    }

    /**
     * The master and every shop product, so a revert also puts back a shop that differed from its master.
     */
    private function productFamily(array $target): array
    {
        $masterAsset = $target['master_asset_id'] ? MasterAsset::find($target['master_asset_id']) : null;

        return [
            'master'   => $masterAsset ? ['master_family_id' => $masterAsset->master_family_id, 'is_golden_product' => (bool) $masterAsset->is_golden_product] : null,
            'products' => Product::whereIn('id', $target['product_ids'])
                ->with(['shop:id,code', 'family:id,code'])
                ->orderBy('id')
                ->get()
                ->mapWithKeys(fn (Product $product) => [$product->id => [
                    'shop'              => $product->shop->code,
                    'code'              => $product->code,
                    'family_id'         => $product->family_id,
                    'family'            => $product->family?->code,
                    'is_golden_product' => (bool) $product->is_golden_product,
                ]])
                ->all(),
        ];
    }

    private function familyProductOrder(array $target): array
    {
        return [
            'master'   => $target['master_family_id'] ? MasterAsset::where('master_family_id', $target['master_family_id'])->orderBy('id')->pluck('index_under_master_family', 'id')->all() : [],
            'products' => Product::whereIn('family_id', $target['family_ids'])->orderBy('id')->pluck('index_under_family', 'id')->all(),
        ];
    }

    /**
     * Only the families linked directly, sorted: the products they bring in are synced by queued jobs, which would
     * make the snapshot differ later and block the revert.
     */
    private function masterCollectionFamilies(array $target): array
    {
        return [
            'master'      => DB::table('master_collection_has_models')->where('master_collection_id', $target['master_collection_id'])
                ->where('model_type', 'MasterProductCategory')->orderBy('model_id')->pluck('model_id')->all(),
            'collections' => collect($target['collection_ids'])->sort()->mapWithKeys(fn (int $collectionId) => [
                $collectionId => DB::table('collection_has_models')->where('collection_id', $collectionId)
                    ->where('model_type', 'ProductCategory')->orderBy('model_id')->pluck('model_id')->all(),
            ])->all(),
        ];
    }

    /**
     * New offers have no id before the change, so those are found through the families they are set on. Offers the
     * families already had are left out: one of them ending on its own date would block the revert.
     */
    private function offers(array $target): array
    {
        return [
            'offers' => Offer::whereIn('shop_id', $target['shop_ids'])
                ->where('trigger_type', 'ProductCategory')
                ->whereHas('offerCampaign', fn ($query) => $query->whereIn('type', Offer::FAMILY_OFFER_CAMPAIGNS))
                ->when(
                    isset($target['offer_ids']),
                    fn ($query) => $query->whereIn('id', $target['offer_ids']),
                    fn ($query) => $query->whereIn('trigger_id', $target['family_ids'])->where('id', '>', $target['created_after_id'])
                )
                ->with('offerAllowances')
                ->orderBy('id')
                ->get()
                ->mapWithKeys(fn (Offer $offer) => [$offer->id => RestoreOffer::snapshot($offer)])
                ->all(),
        ];
    }

    private function masterPreOrder(array $target): array
    {
        $tool = new MasterPreOrderTool();

        return [
            'master_assets' => MasterAsset::whereIn('id', $target['master_asset_ids'])
                ->orderBy('id')
                ->get()
                ->mapWithKeys(fn (MasterAsset $masterAsset) => [$masterAsset->id => ['code' => $masterAsset->code, ...$tool->settings($masterAsset)]])
                ->all(),
        ];
    }

    /**
     * Every currency of each master price with its hand-set mark, so a revert puts back exactly what was there.
     */
    private function masterPrices(array $target): array
    {
        return [
            'prices' => DB::table('master_assets')
                ->whereIn('id', $target['master_asset_ids'])
                ->orderBy('id')
                ->pluck('master_prices', 'id')
                ->map(fn ($masterPrices) => collect(json_decode($masterPrices ?? '{}', true))
                    ->map(fn ($price) => ['value' => (string) (float) ($price['value'] ?? 0), 'independent' => (bool) ($price['independent'] ?? false)])
                    ->sortKeys()
                    ->all())
                ->all(),
        ];
    }

    /**
     * Every live cost row of the delivery, so a revert puts back exactly the rows and fields that were there.
     */
    private function supplierCosts(array $target): array
    {
        return [
            'supplier_products' => DB::table('supplier_products')
                ->whereIn('id', $target['supplier_product_ids'])
                ->orderBy('id')
                ->get(['id', 'code', 'cost'])
                ->mapWithKeys(fn ($row) => [$row->id => ['code' => $row->code, 'cost' => (string) (float) $row->cost]])
                ->all(),
            'lines'             => DB::table('purchase_order_transactions')
                ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_transactions.purchase_order_id')
                ->join('supplier_products', 'supplier_products.id', '=', 'purchase_order_transactions.supplier_product_id')
                ->whereIn('purchase_order_transactions.id', $target['purchase_order_transaction_ids'])
                ->orderBy('purchase_order_transactions.id')
                ->get(['purchase_order_transactions.id', 'purchase_orders.reference', 'supplier_products.code', 'purchase_order_transactions.unit_cost'])
                ->mapWithKeys(fn ($row) => [$row->id => ['purchase_order' => $row->reference, 'code' => $row->code, 'unit_cost' => (string) (float) $row->unit_cost]])
                ->all(),
        ];
    }

    private function stockDeliveryCosts(array $target): array
    {
        return [
            'costs' => DB::table('stock_delivery_costs')
                ->where('stock_delivery_id', $target['stock_delivery_id'])
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->get(['id', 'type', 'category', 'label', 'amount', 'currency_id', 'exchange', 'is_na', 'received_at', 'is_waiting_for_invoice', 'invoice_expected_at', 'is_estimate'])
                ->mapWithKeys(fn (object $cost) => [$cost->id => [
                    'id'                     => $cost->id,
                    'type'                   => $cost->type,
                    'category'               => $cost->category,
                    'label'                  => $cost->label,
                    'amount'                 => $cost->amount !== null ? (string) (float) $cost->amount : null,
                    'currency_id'            => $cost->currency_id,
                    'exchange'               => $cost->exchange !== null ? (string) (float) $cost->exchange : null,
                    'is_na'                  => (bool) $cost->is_na,
                    'received_at'            => $cost->received_at,
                    'is_waiting_for_invoice' => (bool) $cost->is_waiting_for_invoice,
                    'invoice_expected_at'    => $cost->invoice_expected_at,
                    'is_estimate'            => (bool) $cost->is_estimate,
                ]])
                ->all(),
        ];
    }

    private function relatedProducts(array $target): array
    {
        $query = $target['level'] === 'master'
            ? DB::table('master_product_category_has_related_assets')->where('master_product_category_id', $target['id'])->select('master_asset_id as id')
            : DB::table('product_category_has_related_products')->where('product_category_id', $target['id'])->select('product_id as id');

        return ['ids' => $query->orderBy('position')->pluck('id')->map(fn ($id) => (int) $id)->all()];
    }

    /**
     * The basket drafts and the purchase orders still being prepared or just sent, so the log shows
     * what an order the assistant placed took from the basket and where it went. A supplier order
     * has no basket, only its purchase orders.
     */
    private function placedOrder(array $target): array
    {
        if (isset($target['org_supplier_id'])) {
            return ['purchase_orders' => $this->openPurchaseOrders('OrgSupplier', $target['org_supplier_id'])];
        }

        return [
            'basket_lines'    => PartnerShoppingListItem::where('org_partner_id', $target['org_partner_id'])
                ->where('state', ShoppingListItemStateEnum::DRAFT)
                ->count(),
            'sent_lines'      => PartnerShoppingListItem::where('org_partner_id', $target['org_partner_id'])
                ->whereIn('stock_id', $target['stock_ids'] ?? [])
                ->where('state', ShoppingListItemStateEnum::OPEN)
                ->orderBy('id')
                ->pluck('quantity', 'id')
                ->map(fn ($quantity) => (float) $quantity)
                ->all(),
            'purchase_orders' => $this->openPurchaseOrders('OrgPartner', $target['org_partner_id']),
        ];
    }

    private function openPurchaseOrders(string $parentType, int $parentId): array
    {
        return DB::table('purchase_orders')
                ->where('parent_type', $parentType)
                ->where('parent_id', $parentId)
                ->whereIn('state', [PurchaseOrderStateEnum::IN_PROCESS->value, PurchaseOrderStateEnum::SUBMITTED->value])
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->limit(5)
                ->select(['id', 'reference', 'state'])
                ->selectRaw('(select count(*) from purchase_order_transactions where purchase_order_id = purchase_orders.id) as number_lines')
                ->get()
                ->mapWithKeys(fn ($purchaseOrder) => [$purchaseOrder->id => [
                    'reference' => $purchaseOrder->reference,
                    'state'     => $purchaseOrder->state,
                    'lines'     => (int) $purchaseOrder->number_lines,
                ]])
                ->all();
    }

    private function orgStockAutoOrdering(array $target): array
    {
        return [
            'org_stocks' => OrgStock::whereIn('id', $target['org_stock_ids'])
                ->orderBy('id')
                ->get(['id', 'code', 'is_excluded_from_auto_ordering'])
                ->mapWithKeys(fn (OrgStock $orgStock) => [
                    $orgStock->id => ['code' => $orgStock->code, 'do_not_auto_order' => (bool) $orgStock->is_excluded_from_auto_ordering],
                ])
                ->all(),
        ];
    }

    private function orgStockFlags(array $target): array
    {
        return [
            'org_stocks' => OrgStock::whereIn('id', $target['org_stock_ids'])
                ->orderBy('id')
                ->get(['id', 'code', ...OrgStockFlagsTool::FLAGS])
                ->mapWithKeys(fn (OrgStock $orgStock) => [
                    $orgStock->id => ['code' => $orgStock->code, ...collect(OrgStockFlagsTool::FLAGS)->mapWithKeys(fn (string $flag) => [$flag => (bool) $orgStock->{$flag}])->all()],
                ])
                ->all(),
        ];
    }

    private function partnerShoppingList(array $target): array
    {
        return [
            'lines' => PartnerShoppingListItem::where('org_partner_id', $target['org_partner_id'])
                ->whereIn('stock_id', $target['stock_ids'])
                ->where('state', ShoppingListItemStateEnum::DRAFT)
                ->whereNull('job_order_id')
                ->whereNull('pre_picked_at')
                ->orderBy('stock_id')
                ->get()
                ->mapWithKeys(fn (PartnerShoppingListItem $item) => [
                    $item->stock_id => [
                        'id'       => $item->id,
                        'quantity' => (float) $item->quantity,
                        'notes'    => $item->notes,
                    ],
                ])
                ->all(),
        ];
    }

    /**
     * A record is found by id once it exists, and by code while it is being created.
     */
    private function productionRecord(array $target): array
    {
        $record = DB::table(self::PRODUCTION_TABLES[$target['kind']])
            ->where('organisation_id', $target['organisation_id'])
            ->whereNull('deleted_at')
            ->when(
                $target['id'] ?? null,
                fn ($query, $id) => $query->where('id', $id),
                fn ($query) => $query->whereRaw('lower(code) = ?', [strtolower($target['code'])])
            )
            ->first(self::PRODUCTION_RECORD_FIELDS[$target['kind']]);

        return $record ? (array) $record : [];
    }

    private function productionRecipes(array $target): array
    {
        $steps = DB::table('artefacts_manufacture_tasks')
            ->whereIn('artefact_id', $target['artefact_ids'])
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'artefact_id', 'manufacture_task_id', 'position', 'units_per_artefact', 'standard_rate', 'mix_batch_kg', 'label', 'waits_for']);

        $rawMaterials = DB::table('recipe_step_raw_materials')
            ->whereIn('artefact_manufacture_task_id', $steps->pluck('id'))
            ->orderBy('raw_material_id')
            ->get(['artefact_manufacture_task_id', 'raw_material_id', 'quantity_per_unit'])
            ->groupBy('artefact_manufacture_task_id');

        return [
            'artefacts' => collect($target['artefact_ids'])
                ->mapWithKeys(fn ($artefactId) => [
                    $artefactId => ($artefactSteps = $steps->where('artefact_id', $artefactId)->values())->map(fn ($step) => [
                        'manufacture_task_id' => $step->manufacture_task_id,
                        'label'               => $step->label,
                        'waits_for'           => $step->waits_for === null ? null : collect(json_decode($step->waits_for, true))
                            ->map(fn (int $stepId) => $artefactSteps->search(fn ($awaited) => $awaited->id == $stepId))
                            ->filter(fn ($index) => $index !== false)
                            ->values()
                            ->all(),
                        'position'            => $step->position,
                        'units_per_artefact'  => $step->units_per_artefact,
                        'standard_rate'       => $step->standard_rate,
                        'mix_batch_kg'        => $step->mix_batch_kg === null ? null : (float) $step->mix_batch_kg,
                        'raw_materials'       => collect($rawMaterials->get($step->id, []))->map(fn ($rawMaterial) => [
                            'raw_material_id'   => $rawMaterial->raw_material_id,
                            'quantity_per_unit' => $rawMaterial->quantity_per_unit,
                        ])->values()->all(),
                    ])->values()->all(),
                ])
                ->all(),
        ];
    }

    private function productPackaging(array $target): array
    {
        return [
            'trade_units' => DB::table('trade_units')
                ->leftJoin('packaging_families', 'packaging_families.id', '=', 'trade_units.packaging_family_id')
                ->whereIn('trade_units.id', $target['trade_unit_ids'])
                ->orderBy('trade_units.id')
                ->get(['trade_units.id', 'trade_units.code', 'trade_units.packaging_family_id', 'packaging_families.code as packaging_family'])
                ->mapWithKeys(fn ($row) => [$row->id => ['code' => $row->code, 'packaging_family_id' => $row->packaging_family_id, 'packaging_family' => $row->packaging_family]])
                ->all(),
        ];
    }

    /**
     * Grams per unit of each non-packaging material, sorted so the same weights always read the same.
     */
    private function tradeUnitNonPackaging(array $target): array
    {
        return [
            'trade_units' => TradeUnit::whereIn('id', $target['trade_unit_ids'])
                ->orderBy('id')
                ->get(['id', 'code', 'compliance'])
                ->mapWithKeys(fn (TradeUnit $tradeUnit) => [$tradeUnit->id => [
                    'code'                    => $tradeUnit->code,
                    'non_packaging_materials' => collect(Arr::get($tradeUnit->compliance ?? [], 'non_packaging_materials', []))
                        ->map(fn ($grams) => (float) $grams)->sortKeys()->all(),
                ]])
                ->all(),
        ];
    }

    private function tradeUnitBatteryType(array $target): array
    {
        return [
            'trade_units' => TradeUnit::whereIn('id', $target['trade_unit_ids'])
                ->orderBy('id')
                ->get(['id', 'code', 'compliance'])
                ->mapWithKeys(fn (TradeUnit $tradeUnit) => [$tradeUnit->id => [
                    'code'         => $tradeUnit->code,
                    'battery_type' => Arr::get($tradeUnit->compliance ?? [], 'batteries.type'),
                ]])
                ->all(),
        ];
    }

    private function supplierProductLinks(array $target): array
    {
        return [
            'links' => DB::table('org_stock_has_org_supplier_products')
                ->join('org_stocks', 'org_stocks.id', '=', 'org_stock_has_org_supplier_products.org_stock_id')
                ->join('org_supplier_products', 'org_supplier_products.id', '=', 'org_stock_has_org_supplier_products.org_supplier_product_id')
                ->join('supplier_products', 'supplier_products.id', '=', 'org_supplier_products.supplier_product_id')
                ->join('suppliers', 'suppliers.id', '=', 'supplier_products.supplier_id')
                ->whereIn('org_stock_has_org_supplier_products.org_stock_id', $target['org_stock_ids'])
                ->orderBy('org_stock_has_org_supplier_products.id')
                ->get(['org_stock_has_org_supplier_products.id', 'org_stocks.code as sko', 'suppliers.code as supplier', 'supplier_products.code as supplier_product'])
                ->mapWithKeys(fn ($row) => [$row->id => ['sko' => $row->sko, 'supplier' => $row->supplier, 'supplier_product' => $row->supplier_product]])
                ->all(),
        ];
    }

    private function supplierProductAvailability(array $target): array
    {
        return [
            'org_supplier_products' => DB::table('org_supplier_products')
                ->join('supplier_products', 'supplier_products.id', '=', 'org_supplier_products.supplier_product_id')
                ->join('organisations', 'organisations.id', '=', 'org_supplier_products.organisation_id')
                ->whereIn('org_supplier_products.id', $target['org_supplier_product_ids'])
                ->orderBy('org_supplier_products.id')
                ->get(['org_supplier_products.id', 'supplier_products.code', 'organisations.code as organisation', 'org_supplier_products.is_available'])
                ->mapWithKeys(fn ($row) => [$row->id => ['code' => $row->code, 'organisation' => $row->organisation, 'is_available' => (bool) $row->is_available]])
                ->all(),
            'supplier_products'     => DB::table('supplier_products')
                ->whereIn('id', $target['supplier_product_ids'])
                ->orderBy('id')
                ->get(['id', 'code', 'is_available'])
                ->mapWithKeys(fn ($row) => [$row->id => ['code' => $row->code, 'is_available' => (bool) $row->is_available]])
                ->all(),
        ];
    }

    private function orgStockStates(array $target): array
    {
        return [
            'org_stocks' => OrgStock::whereIn('id', $target['org_stock_ids'])
                ->with('organisation:id,code')
                ->orderBy('id')
                ->get()
                ->mapWithKeys(fn (OrgStock $orgStock) => [
                    $orgStock->id => [
                        'code'      => $orgStock->code.' ('.$orgStock->organisation->code.')',
                        'state'     => $orgStock->state->value,
                        'scheduled' => Arr::get($orgStock->data, DiscontinueOrgStocks::SCHEDULED_KEY),
                    ],
                ])
                ->all(),
        ];
    }

    private function chatSpam(array $target): array
    {
        $chatSession = ChatSession::find($target['chat_session_id']);
        $email       = strtolower((string) data_get($chatSession?->metadata, 'email'));

        return [
            'is_spam'             => (bool) $chatSession?->is_spam,
            'spammed_by_agent_id' => $chatSession?->spammed_by_agent_id,
            'sender_blocked'      => $email !== '' && in_array($email, data_get($chatSession?->shop?->settings, 'gmail.blocked_senders') ?? [], true),
        ];
    }

    /**
     * What a customer service tool can move: the conversation, the customer's balance and, when the
     * change is on an order, its lines, address, notes and what was already given for a claim.
     */
    private function customerService(array $target): array
    {
        $chatSession = ChatSession::with('webUser.customer')->find($target['chat_session_id']);
        $customer    = $chatSession?->webUser?->customer;
        $order       = isset($target['order_id']) ? Order::find($target['order_id']) : null;

        return [
            'chat'     => [
                'status'         => $chatSession?->status?->value,
                'held_by'        => $chatSession?->assignments()->where('status', ChatAssignmentStatusEnum::ACTIVE->value)->latest('id')->first()?->chatAgent?->user?->username,
                'agent_messages' => $chatSession ? $chatSession->messages()->where('sender_type', ChatSenderTypeEnum::AGENT->value)->count() : 0,
                'waiting_until'  => $chatSession ? WaitForCustomerReply::until($chatSession) : null,
            ],
            'customer' => $customer ? [
                'id'      => $customer->id,
                'name'    => $customer->name,
                'balance' => (float) $customer->balance,
            ] : null,
            'order'    => $order ? [
                'reference'        => $order->reference,
                'lines'            => $order->transactions()->where('model_type', 'Product')->with('asset:id,code')->orderBy('id')->get()
                    ->mapWithKeys(fn ($transaction) => [$transaction->asset?->code ?? '#'.$transaction->id => (float) $transaction->quantity_ordered])
                    ->all(),
                'delivery_address' => $order->deliveryAddress
                    ? collect($order->deliveryAddress->only(['address_line_1', 'address_line_2', 'locality', 'administrative_area', 'postal_code', 'country_code']))->filter()->implode(', ')
                    : null,
                'notes'            => $order->only(['customer_notes', 'public_notes', 'internal_notes', 'shipping_notes', 'private_warehouse_note']),
                'refunds'          => $order->invoices()->where('type', InvoiceTypeEnum::REFUND)->orderBy('id')->pluck('reference')->all(),
                'replacements'     => $order->deliveryNotes()->where('type', DeliveryNoteTypeEnum::REPLACEMENT)->orderBy('delivery_notes.id')->pluck('reference')->all(),
                'follow_ons'       => UpcomingTransaction::whereIn('source_transaction_id', $order->transactions()->pluck('id'))->count(),
            ] : null,
        ];
    }
}
