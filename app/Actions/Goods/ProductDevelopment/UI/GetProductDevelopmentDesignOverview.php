<?php

/*
 * Author Louis Perez
 * Created on 17-10-2026-16h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\UI;

use App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentPurchaseOrder;
use App\Actions\Goods\ProductDevelopment\Design\CancelProductDevelopmentArtworkInAiku;
use App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi;
use App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit;
use App\Actions\Goods\ProductDevelopment\Design\DeleteProductDevelopmentDesignSection;
use App\Actions\Goods\ProductDevelopment\Design\DownloadProductDevelopmentArtwork;
use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentArtworks;
use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentPackagingPurchases;
use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignRounds;
use App\Actions\Goods\ProductDevelopment\Design\UpdateProductDevelopmentArtworkLayout;
use App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentArtwork;
use App\Actions\Goods\ProductDevelopment\UploadProductDevelopmentFiles;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundStatusEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentArtwork;
use App\Models\Goods\ProductDevelopmentArtworkVersion;
use App\Models\Goods\ProductDevelopmentDesignSection;
use App\Models\Goods\ProductDevelopmentFile;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\Goods\TradeUnit;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The Design tab: the concept at the top, then each design section with one row per SKU showing its
 * current artwork and status. The review and its discussion open in a side panel per SKU.
 */
class GetProductDevelopmentDesignOverview
{
    use AsAction;
    use WithProductDevelopmentAuthorisation;

    /**
     * @var array<int, int> comment count by artwork id
     */
    private array $commentCounts = [];

    /**
     * @var array<int, string> label fingerprint by item id, worked out once per SKU
     */
    private array $labelHashes = [];

    /**
     * @var array<int, TradeUnit|null> trade unit made by hand for the printed item, by artwork id
     */
    private array $existingTradeUnits = [];

    /**
     * @var array<int, SupplierProduct> what an approved, not yet priced artwork's hand-made trade unit is already bought as, by artwork id
     */
    private array $existingSupplierProducts = [];

    private bool $canCheckPackagingSamples = false;

    private bool $canCreateTradeUnits = false;

    private bool $canGiveComplianceOk = false;

    /**
     * @var Collection<int, Collection<int, array<string, mixed>>> live order lines by supplier product id
     */
    private Collection $orders;

    private User $viewer;

    /**
     * @return array<string, mixed>
     */
    public function handle(ProductDevelopment $productDevelopment, User $viewer): array
    {
        $this->viewer = $viewer;
        $access    = $this->productDevelopmentAccess();
        $canManage = $access->canManageArtwork($viewer, $productDevelopment);
        $canReview = $access->canApproveDesign($viewer, $productDevelopment);
        $this->canCheckPackagingSamples = $access->canDesign($viewer, $productDevelopment);
        $this->canCreateTradeUnits      = $access->canEdit($viewer, $productDevelopment);
        $this->canGiveComplianceOk      = $access->canGiveComplianceOk($viewer, $productDevelopment);
        $locked    = ProductDevelopmentDesignRounds::isArtworkLocked($productDevelopment);
        $items     = $productDevelopment->items()->with('tradeUnit')->orderBy('position')->orderBy('id')->get();
        $sections  = $productDevelopment->designSections()->with(['artworks.media', 'artworks.updatedBy', 'artworks.reviewedBy', 'artworks.complianceOkBy', 'artworks.versions.submittedBy', 'artworks.versions.reviewedBy', 'artworks.versions.sampleReviewedBy', 'artworks.packagingSamplePhotos.media', 'artworks.earlierSamplePhotos.media', 'artworks.packagingSampleReviewedBy', 'artworks.tradeUnit', 'artworks.checks.requestedBy', 'artworks.supplierProduct.currency', 'packagingSupplier.currency'])->get();
        $this->existingSupplierProducts = $this->existingSupplierProducts($productDevelopment, $sections, $items);
        $this->orders = ProductDevelopmentPackagingPurchases::orders(
            $sections->flatMap(fn (ProductDevelopmentDesignSection $section) => $section->artworks->pluck('supplier_product_id'))
                ->merge(collect($this->existingSupplierProducts)->pluck('id'))
                ->filter()->unique()->values()->all()
        );

        $this->commentCounts = $productDevelopment->comments()
            ->where('model_type', 'ProductDevelopmentArtwork')
            ->selectRaw('model_id, count(*) as total')
            ->groupBy('model_id')
            ->pluck('total', 'model_id')
            ->all();

        return [
            'concept'   => $this->concept($productDevelopment),
            'sections'  => $sections->map(fn (ProductDevelopmentDesignSection $section) => $this->section($productDevelopment, $section, $items, $canManage, $canReview, $locked))->values()->all(),
            'can_manage' => $canManage && !$locked,
            'locked'    => $locked,
            'max_mb'    => (int) (UploadProductDevelopmentArtwork::MAX_KILOBYTES / 1024),
            'routes'    => [
                'section_store' => ['name' => 'grp.models.product_development.design_section.store', 'parameters' => ['productDevelopment' => $productDevelopment->id]],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function concept(ProductDevelopment $productDevelopment): array
    {
        $latest = ProductDevelopmentDesignRounds::latest($productDevelopment, ProductDevelopmentDesignRoundEnum::CONCEPT);

        return [
            'latest' => $latest ? [
                'version'      => $latest->version,
                'status'       => [
                    'value' => $latest->status->value,
                    'label' => ProductDevelopmentDesignRoundStatusEnum::labels()[$latest->status->value],
                    'color' => $latest->status->color(),
                    'icon'  => $latest->status->icon(),
                ],
                'submitted_by' => $latest->submittedBy?->contact_name ?: $latest->submittedBy?->username,
                'submitted_at' => ($latest->submitted_at ?? $latest->created_at)?->toIso8601String(),
                ...ShowProductDevelopmentDesign::content($latest),
            ] : null,
            'route'  => ['name' => 'grp.product_developments.design', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'round' => ProductDevelopmentDesignRoundEnum::CONCEPT->value]],
        ];
    }

    /**
     * @param Collection<int, ProductDevelopmentItem> $items
     *
     * @return array<string, mixed>
     */
    private function section(ProductDevelopment $productDevelopment, ProductDevelopmentDesignSection $section, Collection $items, bool $canManage, bool $canReview, bool $locked): array
    {
        $artworks = $section->artworks->keyBy('product_development_item_id');
        $approved = $items->filter(fn (ProductDevelopmentItem $item) => $artworks->get($item->id)?->status === ProductDevelopmentArtworkStatusEnum::APPROVED)->count();
        $files    = $items->filter(fn (ProductDevelopmentItem $item) => $this->hasFile($artworks->get($item->id)))->count();

        return [
            'id'                 => $section->id,
            'name'               => $section->name,
            'description'        => $section->description,
            'packaging_supplier' => $section->packaging_supplier,
            'packaging_supplier_id' => $section->packaging_supplier_id,
            'purchasing'         => $this->purchasing($productDevelopment, $section),
            'editor_kind'        => $section->editor_kind,
            'needs_compliance_text' => $section->needs_compliance_text,
            'progress'           => ['done' => $approved, 'total' => $items->count()],
            'files'              => $files,
            'can_delete'         => $canManage && !$locked && DeleteProductDevelopmentDesignSection::isEmpty($section),
            'rows'               => $items->map(function (ProductDevelopmentItem $item) use ($productDevelopment, $section, $artworks, $canManage, $canReview, $locked) {
                $artwork    = $artworks->get($item->id);
                $changeable = !$locked || $artwork?->sample_reopened_at !== null;

                return $this->row($productDevelopment, $section, $item, $artwork, $canManage && $changeable, $canReview && $changeable);
            })->values()->all(),
            'routes'             => [
                'update' => ['name' => 'grp.models.product_development.design_section.update', 'parameters' => ['productDevelopmentDesignSection' => $section->id]],
                'delete' => ['name' => 'grp.models.product_development.design_section.delete', 'parameters' => ['productDevelopmentDesignSection' => $section->id]],
                'upload' => ['name' => 'grp.models.product_development.design_section.artwork.upload', 'parameters' => ['productDevelopmentDesignSection' => $section->id]],
                'aiku'   => ['name' => 'grp.models.product_development.design_section.artwork.aiku', 'parameters' => ['productDevelopmentDesignSection' => $section->id]],
                'zip'    => ['name' => 'grp.product_developments.design_section.zip', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'section' => $section->id]],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function version(ProductDevelopment $productDevelopment, ProductDevelopmentArtwork $artwork, ProductDevelopmentArtworkVersion $version): array
    {
        $isCurrent = $version->version === $artwork->version;
        $hasFile   = $isCurrent ? $this->hasFile($artwork) : (bool) $version->media_id;

        return [
            'version'        => $version->version,
            'is_current'     => $isCurrent,
            'status'         => ProductDevelopmentArtworks::statusPayload((new ProductDevelopmentArtwork())->forceFill(['status' => $version->status])),
            'source'         => $version->source,
            'update_note'    => $version->update_note,
            'submitted_by'   => $version->submittedBy?->contact_name ?: $version->submittedBy?->username,
            'submitted_at'   => $version->submitted_at?->toIso8601String(),
            'review_comment' => $version->review_comment,
            'reviewed_by'    => $version->reviewedBy?->contact_name ?: $version->reviewedBy?->username,
            'reviewed_at'    => $version->reviewed_at?->toIso8601String(),
            'pdf_route'      => $hasFile ? ['name' => 'grp.product_developments.artwork.pdf', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id, 'version' => $version->version]] : null,
            'sample'         => $version->sample_status ? [
                'status'      => $version->sample_status,
                'note'        => $version->sample_note,
                'reviewed_by' => $version->sampleReviewedBy?->contact_name ?: $version->sampleReviewedBy?->username,
                'reviewed_at' => $version->sample_reviewed_at?->toIso8601String(),
                'photos'      => $artwork->earlierSamplePhotos->where('version', $version->version)->map(fn (ProductDevelopmentFile $photo) => UploadProductDevelopmentFiles::photoRow($photo, false))->values()->all(),
            ] : null,
        ];
    }

    private function labelHash(ProductDevelopment $productDevelopment, ProductDevelopmentItem $item): string
    {
        return $this->labelHashes[$item->id] ??= ProductDevelopmentArtworks::labelHash($productDevelopment, $item);
    }

    private function existingTradeUnit(ProductDevelopmentArtwork $artwork): ?TradeUnit
    {
        if (!array_key_exists($artwork->id, $this->existingTradeUnits)) {
            $this->existingTradeUnits[$artwork->id] = CreateProductDevelopmentArtworkTradeUnit::existingTradeUnit($artwork);
        }

        return $this->existingTradeUnits[$artwork->id];
    }

    /**
     * A label, tag or box approved but not priced yet may already be set up and ordered by hand: its cost and orders
     * are shown, and offered in Set price, before Set price links it (HELP-5292).
     *
     * @param Collection<int, ProductDevelopmentDesignSection> $sections
     * @param Collection<int, ProductDevelopmentItem> $items
     *
     * @return array<int, SupplierProduct>
     */
    private function existingSupplierProducts(ProductDevelopment $productDevelopment, Collection $sections, Collection $items): array
    {
        $itemsById        = $items->keyBy('id');
        $supplierProducts = [];

        foreach ($sections as $section) {
            foreach ($section->artworks as $artwork) {
                $item = $itemsById->get($artwork->product_development_item_id);
                if (!$item || !$section->packaging_supplier_id || !ProductDevelopmentPackagingPurchases::isPriceable($artwork) || ProductDevelopmentPackagingPurchases::supplierProduct($artwork, $section)) {
                    continue;
                }

                $artwork->setRelation('section', $section)->setRelation('item', $item)->setRelation('productDevelopment', $productDevelopment);
                $tradeUnit       = $artwork->tradeUnit ?? $this->existingTradeUnit($artwork);
                $supplierProduct = $tradeUnit ? ProductDevelopmentPackagingPurchases::tradeUnitSupplierProduct($tradeUnit, $section) : null;
                if ($supplierProduct) {
                    $supplierProducts[$artwork->id] = $supplierProduct;
                }
            }
        }

        return $supplierProducts;
    }

    /**
     * @return array{code: string, cost: float, currency: string|null, units_per_carton: int|null, orders: array<int, array<string, mixed>>}
     */
    private function pricePayload(SupplierProduct $supplierProduct): array
    {
        return [
            'code'             => $supplierProduct->code,
            'cost'             => (float) $supplierProduct->cost,
            'currency'         => $supplierProduct->currency?->code,
            'units_per_carton' => $supplierProduct->units_per_carton,
            'orders'           => $this->orders->get($supplierProduct->id, collect())->all(),
        ];
    }

    private function hasFile(?ProductDevelopmentArtwork $artwork): bool
    {
        return $artwork && ProductDevelopmentArtworks::hasFile($artwork);
    }

    /**
     * Choosing the packaging supplier, and ordering the section's priced pieces from it: for purchasing only.
     *
     * @return array<string, mixed>|null
     */
    private function purchasing(ProductDevelopment $productDevelopment, ProductDevelopmentDesignSection $section): ?array
    {
        if (!$this->canCreateTradeUnits) {
            return null;
        }

        return [
            'can_order'     => $section->packaging_supplier_id !== null && !StoreProductDevelopmentPurchaseOrder::lockedReason($productDevelopment),
            'order_locked'  => $section->packaging_supplier_id !== null ? StoreProductDevelopmentPurchaseOrder::lockedReason($productDevelopment) : null,
            'can_price'     => $section->packaging_supplier_id !== null && $section->artworks->contains(fn (ProductDevelopmentArtwork $artwork) => ProductDevelopmentPackagingPurchases::isPriceable($artwork)),
            'needs_quantity' => $productDevelopment->kind === ProductDevelopmentKindEnum::RECIPE,
            'org_suppliers' => ProductDevelopmentPackagingPurchases::orgSupplierOptions($section, $this->viewer),
            'organisations_without_rights' => ProductDevelopmentPackagingPurchases::organisationsWithoutPurchasingRights($section, $this->viewer),
            'currency'      => $section->packagingSupplier?->currency?->code,
            'routes'        => [
                'supplier'         => ['name' => 'grp.models.product_development.design_section.supplier', 'parameters' => ['productDevelopmentDesignSection' => $section->id]],
                'supplier_options' => ['name' => 'grp.product_developments.json.packaging_suppliers', 'parameters' => ['productDevelopment' => $productDevelopment->slug]],
                'order'            => ['name' => 'grp.models.product_development.design_section.purchase_order', 'parameters' => ['productDevelopmentDesignSection' => $section->id]],
                'prices'           => ['name' => 'grp.models.product_development.design_section.prices', 'parameters' => ['productDevelopmentDesignSection' => $section->id]],
            ],
        ];
    }

    /**
     * What the printed piece costs from the section's packaging supplier and where it is on order, and how to set its price.
     *
     * @return array{price: array<string, mixed>|null, existing_price: array<string, mixed>|null, set_price: array<string, mixed>|null}
     */
    private function pricing(ProductDevelopment $productDevelopment, ProductDevelopmentDesignSection $section, ProductDevelopmentArtwork $artwork): array
    {
        $supplierProduct = ProductDevelopmentPackagingPurchases::supplierProduct($artwork, $section);
        $canSetPrice     = $this->canCreateTradeUnits && $section->packaging_supplier_id && ProductDevelopmentPackagingPurchases::isPriceable($artwork);
        $existingTradeUnit = $canSetPrice ? $this->existingTradeUnit($artwork) : null;
        $needsTradeUnit    = !$artwork->trade_unit_id && !$existingTradeUnit;

        $existingSupplierProduct = $this->existingSupplierProducts[$artwork->id] ?? null;

        return [
            'price'          => $supplierProduct ? $this->pricePayload($supplierProduct) : null,
            'existing_price' => $existingSupplierProduct ? $this->pricePayload($existingSupplierProduct) : null,
            'set_price'      => $canSetPrice ? [
                'route'            => ['name' => 'grp.models.product_development.artwork.price', 'parameters' => ['productDevelopmentArtwork' => $artwork->id]],
                'needs_trade_unit' => $needsTradeUnit,
                'existing_code'    => $existingTradeUnit?->code,
                'code'             => $needsTradeUnit ? CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artwork) : null,
                'name'             => $needsTradeUnit ? CreateProductDevelopmentArtworkTradeUnit::suggestedName($artwork) : null,
                'needs_quantity'   => CreateProductDevelopmentArtworkTradeUnit::needsQuantity($artwork, $existingTradeUnit),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ProductDevelopment $productDevelopment, ProductDevelopmentDesignSection $section, ProductDevelopmentItem $item, ?ProductDevelopmentArtwork $artwork, bool $canManage, bool $canReview): array
    {
        $tradeUnit = $item->tradeUnit;
        $artwork?->setRelation('section', $section)->setRelation('item', $item)->setRelation('productDevelopment', $productDevelopment);
        $pdfRoute = $this->hasFile($artwork) ? ['name' => 'grp.product_developments.artwork.pdf', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id]] : null;

        return [
            'item_id'   => $item->id,
            'code'      => $tradeUnit->code,
            'name'      => $tradeUnit->name,
            'image'     => $tradeUnit->image_id ? $tradeUnit->imageSources(96, 96) : null,
            'status'    => ProductDevelopmentArtworks::statusPayload($artwork),
            'artwork'   => $artwork ? [
                'id'             => $artwork->id,
                'source'         => $artwork->source,
                'version'        => $artwork->version,
                'file_name'      => $this->hasFile($artwork) ? DownloadProductDevelopmentArtwork::fileName($artwork) : null,
                'original_name'  => $artwork->media?->name,
                'size'           => $artwork->source === ProductDevelopmentArtwork::SOURCE_UPLOAD ? $artwork->media?->size : null,
                'updated_at'     => $artwork->artwork_updated_at?->toIso8601String(),
                'updated_by'     => $artwork->updatedBy?->contact_name ?: $artwork->updatedBy?->username,
                'update_note'    => $artwork->update_note,
                'review_comment' => $artwork->review_comment,
                'reviewed_by'    => $artwork->reviewedBy?->contact_name ?: $artwork->reviewedBy?->username,
                'reviewed_at'    => $artwork->reviewed_at?->toIso8601String(),
                'pdf_route'      => $pdfRoute,
                'editor_route'   => $artwork->source === ProductDevelopmentArtwork::SOURCE_AIKU ? ['name' => 'grp.product_developments.artwork', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id]] : null,
                'can_edit_layout' => $canManage && UpdateProductDevelopmentArtworkLayout::isEditable($artwork),
                'can_review'     => $canReview && $artwork->status === ProductDevelopmentArtworkStatusEnum::IN_REVIEW,
                'approval_blocked' => $artwork->status === ProductDevelopmentArtworkStatusEnum::IN_REVIEW ? ProductDevelopmentArtworks::approvalBlockedReason($artwork, $this->viewer) : null,
                'compliance_ok'  => $artwork->compliance_ok_at ? [
                    'by' => $artwork->complianceOkBy?->contact_name ?: $artwork->complianceOkBy?->username,
                    'at' => $artwork->compliance_ok_at->toIso8601String(),
                ] : null,
                'can_compliance_ok' => $this->canGiveComplianceOk && ProductDevelopmentArtworks::canChange($artwork) && $artwork->status === ProductDevelopmentArtworkStatusEnum::IN_REVIEW && $artwork->compliance_ok_at === null,
                'compliance_ok_blocked' => $artwork->status === ProductDevelopmentArtworkStatusEnum::IN_REVIEW ? ProductDevelopmentArtworks::complianceOkBlockedReason($artwork, $this->viewer) : null,
                'compliance_ok_route' => ['name' => 'grp.models.product_development.artwork.compliance_ok', 'parameters' => ['productDevelopmentArtwork' => $artwork->id]],
                'ai_check'       => [
                    'can_run' => ($canManage || $canReview) && $artwork->version > 0 && $this->hasFile($artwork),
                    'check'   => CheckProductDevelopmentArtworkWithAi::payload($artwork->checks->firstWhere('version', $artwork->version)),
                    'routes'  => [
                        'run'  => ['name' => 'grp.models.product_development.artwork.ai_check', 'parameters' => ['productDevelopmentArtwork' => $artwork->id]],
                        'show' => ['name' => 'grp.product_developments.json.artwork_ai_check', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id]],
                    ],
                ],
                'review_route'   => ['name' => 'grp.models.product_development.artwork.review', 'parameters' => ['productDevelopmentArtwork' => $artwork->id]],
                'can_cancel_aiku' => $canManage && CancelProductDevelopmentArtworkInAiku::isCancellable($artwork),
                'cancel_aiku_route' => ['name' => 'grp.models.product_development.artwork.aiku.cancel', 'parameters' => ['productDevelopmentArtwork' => $artwork->id]],
                'comments'       => (int) ($this->commentCounts[$artwork->id] ?? 0),
                'reopened_by_sample' => $artwork->sample_reopened_at !== null,
                'needs_recheck'  => $artwork->status === ProductDevelopmentArtworkStatusEnum::APPROVED && $artwork->approved_label_hash !== null
                    && $artwork->approved_label_hash !== $this->labelHash($productDevelopment, $item),
                'versions'       => $artwork->versions->map(fn (ProductDevelopmentArtworkVersion $version) => $this->version($productDevelopment, $artwork, $version))->values()->all(),
                'comments_route' => ['name' => 'grp.product_developments.json.artwork_comments', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id]],
                'trade_unit'     => $artwork->tradeUnit ? [
                    'code'  => $artwork->tradeUnit->code,
                    'name'  => $artwork->tradeUnit->name,
                    'route' => ['name' => 'grp.trade_units.units.show', 'parameters' => ['tradeUnit' => $artwork->tradeUnit->slug]],
                ] : null,
                'create_trade_unit' => $this->canCreateTradeUnits && !$artwork->trade_unit_id && $artwork->status === ProductDevelopmentArtworkStatusEnum::APPROVED ? [
                    'route'          => ['name' => 'grp.models.product_development.artwork.trade_unit', 'parameters' => ['productDevelopmentArtwork' => $artwork->id]],
                    'code'           => CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artwork),
                    'name'           => CreateProductDevelopmentArtworkTradeUnit::suggestedName($artwork),
                    'existing_code'  => $this->existingTradeUnit($artwork)?->code,
                    'needs_quantity' => CreateProductDevelopmentArtworkTradeUnit::needsQuantity($artwork, $this->existingTradeUnit($artwork)),
                ] : null,
                ...$this->pricing($productDevelopment, $section, $artwork),
                'packaging_sample' => [
                    'status'      => $artwork->packaging_sample_status,
                    'note'        => $artwork->packaging_sample_note,
                    'reviewed_by' => $artwork->packagingSampleReviewedBy?->contact_name ?: $artwork->packagingSampleReviewedBy?->username,
                    'reviewed_at' => $artwork->packaging_sample_reviewed_at?->toIso8601String(),
                    'photos'      => $artwork->packagingSamplePhotos->map(fn (ProductDevelopmentFile $photo) => UploadProductDevelopmentFiles::photoRow($photo, $this->canCheckPackagingSamples))->all(),
                    'can_check'   => $this->canCheckPackagingSamples,
                    'routes'      => [
                        'photos' => ['name' => 'grp.models.product_development.artwork.packaging_sample.photos', 'parameters' => ['productDevelopmentArtwork' => $artwork->id]],
                        'review' => ['name' => 'grp.models.product_development.artwork.packaging_sample.review', 'parameters' => ['productDevelopmentArtwork' => $artwork->id]],
                    ],
                ],
            ] : null,
            'can_upload' => $canManage,
            'label_content_route' => ['name' => 'grp.product_developments.json.label_content', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'item' => $item->id]],
        ];
    }
}
