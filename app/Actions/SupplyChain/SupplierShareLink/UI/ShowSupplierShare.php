<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 19 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierShareLink\UI;

use App\Actions\Procurement\OrgAgent\UI\GetAgentSalesFeedback;
use App\Actions\Procurement\OrgAgent\UI\GetAgentSalesProducts;
use App\Actions\Procurement\OrgAgent\UI\ShowAgentSales;
use App\Actions\SupplyChain\SupplierAgreement\UI\GetSupplierPortalAgreement;
use App\Actions\SupplyChain\SupplierPortalContact\UI\ShowSupplierPortalLogin;
use App\Actions\SupplyChain\SupplierShareLink\LocateSupplierShareLinkView;
use App\Actions\SupplyChain\SupplierShareLink\ResolveSupplierPortalProfile;
use App\Actions\SupplyChain\SupplierSubmission\ImportSupplierPortalProductProposals;
use App\Actions\SupplyChain\SupplierSubmission\StoreSupplierPortalSubmission;
use App\Enums\SupplyChain\SupplierPortalContact\SupplierPortalContactDesignationEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierCannotMakeReasonEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Exports\SupplyChain\SupplierProductProposalTemplateExport;
use App\Http\Resources\GoodsIn\StockDeliveryFeedbackResource;
use App\Http\Resources\SupplyChain\SupplierPortalPriceChangesResource;
use App\Http\Resources\SupplyChain\SupplierPortalPurchaseOrdersResource;
use App\Models\GoodsIn\StockDeliveryFeedback;
use App\Models\Helpers\Language;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierPortalContact;
use App\Models\SupplyChain\SupplierShareLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a supplier sees through its private link: how its products sell, valued at its own prices and in its own
 * currency, where that puts it in its country, the notes purchasing shared with it, and its purchase orders. Built from the link alone, with no account and no
 * staff layout, so nothing else in Aiku can be reached from it.
 */
class ShowSupplierShare
{
    use AsAction;

    /**
     * @return array<string, mixed>
     */
    private function company(Supplier $supplier): array
    {
        $supplier->loadMissing(['address', 'currency']);

        return [
            'name'            => $supplier->officialName(),
            'contact_name'    => $supplier->contact_name,
            'email'           => $supplier->email,
            'phone'           => $supplier->phone,
            'contact_website' => $supplier->contact_website,
            'address'         => $supplier->address?->formatted_address ?: null,
            'location'        => collect([$supplier->address?->locality, $supplier->address?->country?->name])->filter()->implode(', ') ?: null,
            'currency'        => $supplier->currency?->code,
            'contacts'        => $this->contacts($supplier),
        ];
    }

    /**
     * The people at the supplier we write to, the main email first.
     *
     * @return array<int, array<string, string|null>>
     */
    private function contacts(Supplier $supplier): array
    {
        $mainEmail = mb_strtolower(trim((string) $supplier->email));

        return SupplierPortalContact::where('supplier_id', $supplier->id)
            ->authorised()
            ->orderBy('id')
            ->get()
            ->sortBy(fn (SupplierPortalContact $contact) => $contact->email === $mainEmail ? 0 : 1)
            ->map(fn (SupplierPortalContact $contact) => [
                'name'        => $contact->name,
                'designation' => $contact->designation?->label(),
                'email'       => $contact->email,
                'mobile'      => $contact->phone,
                'whatsapp'    => $contact->whatsapp,
                'wechat'      => $contact->wechat,
            ])
            ->values()
            ->all();
    }

    /**
     * The agent that follows the supplier for us, with the person to talk to there.
     *
     * @return array<string, string|null>|null
     */
    private function agent(Supplier $supplier): ?array
    {
        $organisation = $supplier->agent?->organisation;
        if (!$organisation) {
            return null;
        }

        return [
            'name'         => $supplier->agent->name,
            'contact_name' => $organisation->contact_name,
            'email'        => $organisation->email,
            'phone'        => $organisation->phone,
        ];
    }

    /**
     * Everything the supplier sees once in, the same whether the supplier or staff previewing it is looking.
     * Every heavy prop is a closure: each of the deferred groups reloads the page, and a plain value would be
     * computed again on every one of those reloads and thrown away.
     *
     * @return array<string, mixed>
     */
    public function portal(Supplier $supplier, ?string $token = null, string $language = 'en'): array
    {
        $valuation  = GetAgentSalesProducts::make()->valuedBy(null, null, [])->atSupplierPrices($supplier);
        $orderPlan  = IndexSupplierPortalOrderPlan::make();
        $compliance = IndexSupplierPortalCompliance::make();

        return [
            'needs_code'           => false,
            'company'              => fn () => $this->company($supplier),
            'agent'                => fn () => $this->agent($supplier),
            'owner'                => fn () => GetSupplierPortalDetails::make()->owner($supplier),
            'summary'              => Inertia::defer(fn () => GetSupplierPortalSummary::make()->handle($supplier)),
            'details'              => Inertia::defer(fn () => GetSupplierPortalDetails::make()->handle($supplier), 'details'),
            'valuation'            => fn () => $valuation->valuation($supplier),
            'open_purchase_orders' => fn () => IndexSupplierPortalPurchaseOrders::make()->openCount($supplier),
            'purchase_order_stages' => Inertia::defer(fn () => IndexSupplierPortalPurchaseOrderStages::make()->handle($supplier), 'stages'),
            'order_plan'           => Inertia::defer(fn () => $orderPlan->summary($supplier), 'order_plan'),
            'order_plan_products'  => Inertia::defer(fn () => JsonResource::collection($orderPlan->handle($supplier, 'order_plan_products'))
                ->additional($orderPlan->facets($supplier, 'order_plan_products')), 'order_plan'),
            'order_now'            => Inertia::defer(fn () => GetSupplierPortalOrderNow::make()->handle($supplier, $token, GetSupplierPortalOrderNow::horizonMonths(request()->input('order_now_months'))), 'order_now'),
            'order_proposals'      => fn () => JsonResource::collection(IndexSupplierPortalOrderProposals::make()->handle($supplier, 'order_proposals'))
                ->additional(IndexSupplierPortalOrderProposals::make()->facets($supplier, 'order_proposals')),
            'submissions'          => fn () => JsonResource::collection(IndexSupplierPortalSubmissions::make()->handle($supplier, 'submissions'))
                ->additional(IndexSupplierPortalSubmissions::make()->facets($supplier, 'submissions')),
            'order_plan_review_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.blocked', [$supplier, 'path' => 'order-plan/review-request'])
                : route('grp.supplier_share.order_plan.review_request', $token),
            'order_proposal_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.blocked', [$supplier, 'path' => 'order-proposals'])
                : route('grp.supplier_share.order_proposals.store', $token),
            'compliance'           => Inertia::defer(fn () => JsonResource::collection($compliance->handle($supplier, 'compliance'))
                ->additional($compliance->facets($supplier, 'compliance')), 'compliance'),
            'purchase_orders'      => fn () => SupplierPortalPurchaseOrdersResource::collection(IndexSupplierPortalPurchaseOrders::make()->handle($supplier, 'purchase_orders'))
                ->additional(IndexSupplierPortalPurchaseOrders::make()->facets($supplier, 'purchase_orders')),
            'products'             => fn () => JsonResource::collection(IndexSupplierPortalProducts::make()->handle($supplier, $token, 'products'))
                ->additional(IndexSupplierPortalProducts::make()->facets($supplier, 'products')),
            'price_changes'        => fn () => SupplierPortalPriceChangesResource::collection(IndexSupplierPortalPriceChanges::make()->handle($supplier, 'price_changes'))
                ->additional(IndexSupplierPortalPriceChanges::make()->facets($supplier, 'price_changes')),
            'price_suggestions'    => Inertia::defer(fn () => GetSupplierPortalPriceSuggestions::make()->handle($supplier), 'price_suggestions'),
            'sales'               => Inertia::defer(fn () => ShowAgentSales::make()->handle($supplier, null, $valuation)),
            'feedback'             => Inertia::defer(fn () => GetAgentSalesFeedback::run($supplier, null, Language::where('code', $language)->first()), 'feedback'),
            'delivery_feedback'    => Inertia::defer(fn () => StockDeliveryFeedbackResource::forSupplier(
                StockDeliveryFeedback::whereNotNull('sent_at')->where('sent_at', '>=', now()->subYear())
                    ->where(fn ($query) => $query->where('supplier_id', $supplier->id)->orWhereHas('items', fn ($items) => $items->where('supplier_id', $supplier->id)))
                    ->with(['supplier', 'agent', 'author', 'organisation', 'procurementNote', 'stockDelivery', 'items' => fn ($items) => $items->where('supplier_id', $supplier->id)->with(['supplier', 'procurementNote', 'stockDeliveryItem.orgStock', 'stockDeliveryItem.supplierProduct'])])
                    ->latest('sent_at')->get(),
                $supplier->id
            ), 'delivery_feedback'),
            'agreement'            => fn () => GetSupplierPortalAgreement::make()->handle(
                $supplier,
                $token === null ? route('grp.supply-chain.suppliers.portal_preview.blocked', [$supplier, 'agreement']) : route('grp.supplier_share.agreement.accept', $token)
            ),
            'labels_print'         => $this->labelsPrint($token),
            'product_websites_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.product_websites', [$supplier, 'supplierProductId' => 0])
                : route('grp.supplier_share.product_websites', ['token' => $token, 'supplierProduct' => 0]),
            'submission_file_route' => $token === null
                ? null
                : route('grp.supplier_share.submission.file', ['token' => $token, 'submission' => 0, 'media' => 'MEDIA']),
            'purchase_order_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.purchase_order', [$supplier, 'purchaseOrderId' => 0])
                : route('grp.supplier_share.purchase_order', ['token' => $token, 'purchaseOrder' => 0]),
            'purchase_order_production_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.blocked', [$supplier, 'path' => 'purchase-orders/0/production'])
                : route('grp.supplier_share.purchase_order.production', ['token' => $token, 'purchaseOrder' => 0]),
            'purchase_order_notes_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.blocked', [$supplier, 'path' => 'purchase-orders/0/notes'])
                : route('grp.supplier_share.purchase_order.notes', ['token' => $token, 'purchaseOrder' => 0]),
            'purchase_order_deposit_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.blocked', [$supplier, 'path' => 'purchase-orders/0/deposit'])
                : route('grp.supplier_share.purchase_order.deposit', ['token' => $token, 'purchaseOrder' => 0]),
            'purchase_order_documents_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.blocked', [$supplier, 'path' => 'purchase-orders/0/documents'])
                : route('grp.supplier_share.purchase_order.documents.store', ['token' => $token, 'purchaseOrder' => 0]),
            'purchase_order_complete_route' => $token === null
                ? route('grp.supply-chain.suppliers.portal_preview.blocked', [$supplier, 'path' => 'purchase-orders/0/complete'])
                : route('grp.supplier_share.purchase_order.complete', ['token' => $token, 'purchaseOrder' => 0]),
        ];
    }

    /**
     * Every table of the portal, the same for the supplier and staff previewing it. A deferred group reloads the page
     * without asking for queryBuilderProps, and building them counts the supplier's products, so they are left out then.
     */
    public function portalTables(InertiaResponse $response, Supplier $supplier, Request $request): InertiaResponse
    {
        $partialData = $request->header('X-Inertia-Partial-Data');
        if ($partialData !== null && !$request->hasHeader('X-Inertia-Partial-Except') && !in_array('queryBuilderProps', explode(',', $partialData))) {
            return $response;
        }

        return $response->table(IndexSupplierPortalPurchaseOrders::make()->tableStructure('purchase_orders'))
            ->table(IndexSupplierPortalPriceChanges::make()->tableStructure($supplier, 'price_changes'))
            ->table(IndexSupplierPortalProducts::make()->tableStructure($supplier, 'products'))
            ->table(IndexSupplierPortalSubmissions::make()->tableStructure($supplier, 'submissions'))
            ->table(IndexSupplierPortalOrderProposals::make()->tableStructure($supplier, 'order_proposals'))
            ->table(IndexSupplierPortalOrderPlan::make()->tableStructure('order_plan_products'))
            ->table(IndexSupplierPortalCompliance::make()->tableStructure('compliance'));
    }

    /**
     * The supplier prints barcode labels through its own link; staff previewing the page through the staff routes.
     *
     * @return array{plan_route: array{name: string, parameters: array<string, string>}, pdf_route: array{name: string, parameters: array<string, string>}}
     */
    private function labelsPrint(?string $token): array
    {
        if ($token === null) {
            return [
                'plan_route' => ['name' => 'grp.supply-chain.supplier_products.labels.plan', 'parameters' => []],
                'pdf_route'  => ['name' => 'grp.supply-chain.supplier_products.labels', 'parameters' => []],
            ];
        }

        return [
            'plan_route' => ['name' => 'grp.supplier_share.labels.plan', 'parameters' => ['token' => $token]],
            'pdf_route'  => ['name' => 'grp.supplier_share.labels', 'parameters' => ['token' => $token]],
        ];
    }

    /**
     * @param  array<string, string>  $submit
     *
     * @return array<string, mixed>
     */
    public function forms(array $submit, string $update, string $productProposalTemplate, string $productProposalPreview, string $productProposalImport, ?string $currency): array
    {
        return [
            'submit'            => $submit,
            'update'            => $update,
            'product_proposals' => [
                'template'             => $productProposalTemplate,
                'preview'              => $productProposalPreview,
                'import'               => $productProposalImport,
                'max_rows'             => ImportSupplierPortalProductProposals::MAX_ROWS,
                'products_per_request' => ImportSupplierPortalProductProposals::MAX_PRODUCTS_PER_REQUEST,
                'columns'              => SupplierProductProposalTemplateExport::guide($currency),
            ],
            'document_types'    => collect(StoreSupplierPortalSubmission::complianceDocumentTypes())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'max_files'         => StoreSupplierPortalSubmission::MAX_FILES,
            'max_file_mb'       => (int) (StoreSupplierPortalSubmission::MAX_FILE_KB / 1024),
            'designations'      => collect(SupplierPortalContactDesignationEnum::labels())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'cannot_make_reasons' => collect(SupplierCannotMakeReasonEnum::labels())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
        ];
    }

    public function asController(string $token, Request $request): Response
    {
        $link     = SupplierShareLink::findLiveByToken($token);
        $supplier = $link->supplier;
        $page     = [
            'title'    => $supplier->officialName(),
            'supplier' => ['code' => $supplier->code, 'name' => $supplier->officialName(), 'is_direct' => $supplier->agent_id === null],
            'group'    => $link->group->name,
            'language' => ShowSupplierPortalLogin::language($request),
            'routes'   => [
                'send_code' => route('grp.supplier_share.send_code', $token),
                'verify'    => route('grp.supplier_share.verify', $token),
                'profile'   => route('grp.supplier_share.profile.update', $token),
                'search'    => route('grp.supplier_share.search', $token),
            ],
        ];

        if ($link->needsCode()) {
            $response = Inertia::render('SupplyChain/SupplierShare', [
                ...$page,
                'needs_code' => true,
                'email'      => $link->maskedEmail(),
                'code_sent'  => (bool) session('code_sent'),
            ]);
        } else {
            $viewedKey = 'supplier_share_viewed.'.$link->id;
            if (!$request->session()->has($viewedKey)) {
                $request->session()->put($viewedKey, true);
                $view = $link->views()->create([
                    'ip'           => $request->ip(),
                    'user_agent'   => substr((string) $request->userAgent(), 0, 1000),
                    'country_code' => mb_substr(strtoupper((string) $request->header('CF-IPCountry')), 0, 2) ?: null,
                    'created_at'   => now(),
                ]);
                LocateSupplierShareLinkView::dispatch($view);
                $link->update(['last_viewed_at' => now(), 'number_views' => $link->number_views + 1]);
            }

            $response = Inertia::render('SupplyChain/SupplierShare', [
                ...$page,
                ...$this->portal($supplier, $token, $page['language']),
                'profile'   => ResolveSupplierPortalProfile::make()->toArray(ResolveSupplierPortalProfile::make()->handle($link, $request)),
                'submitted' => session('submitted'),
                'forms'     => $this->forms(
                    collect(SupplierSubmissionTypeEnum::cases())->mapWithKeys(fn (SupplierSubmissionTypeEnum $type) => [$type->value => route('grp.supplier_share.submit', [$token, $type->value])])->all(),
                    route('grp.supplier_share.submission.update', [$token, 0]),
                    route('grp.supplier_share.product_proposals.template', $token),
                    route('grp.supplier_share.product_proposals.preview', $token),
                    route('grp.supplier_share.product_proposals.import', $token),
                    $supplier->currency?->code
                ),
            ]);
            $response = $this->portalTables($response, $supplier, $request);
        }

        return $response->toResponse($request)->withHeaders([
            'Cache-Control'   => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag'    => 'noindex, nofollow',
        ]);
    }
}
