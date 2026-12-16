<?php

/*
 * Author: Vika Aqordi
 * Created on: 2026-12-16 10:54
 * Github: https://github.com/aqordeon
 * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\OrgAction;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Actions\Traits\Authorisations\WithProcurementAuthorisation;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Currency;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Symfony\Component\HttpFoundation\Response;

/**
 * The purchase orders picked on the list as one document per client organisation, the lines of each supplier under
 * its own heading, as Aurora printed an agent's purchase order.
 */
class PdfSelectedPurchaseOrders extends OrgAction
{
    use WithProcurementAuthorisation;
    use WithAgentOrganisation;

    public const int MAX_PURCHASE_ORDERS = 300;

    private const int HEADER_REFERENCES = 3;

    /**
     * @param  Collection<int, PurchaseOrder>  $purchaseOrders
     * @return Collection<int, array<string, mixed>>
     */
    public function documents(Collection $purchaseOrders): Collection
    {
        $purchaseOrders = new EloquentCollection($purchaseOrders->all());
        $purchaseOrders->loadMissing(['organisation.address', 'currency', 'buyer', 'agent.organisation.address', 'purchaseOrderTransactions.supplierProduct.currency', 'purchaseOrderTransactions.orgStock', 'purchaseOrderTransactions.currency']);

        $openPurchaseOrders = $purchaseOrders->reject(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->state === PurchaseOrderStateEnum::CANCELLED);
        if ($openPurchaseOrders->isNotEmpty()) {
            $purchaseOrders = $openPurchaseOrders;
        }

        $suppliers        = Supplier::whereIn('id', $purchaseOrders->pluck('supplier_id')->filter()->unique())->get()->keyBy('id');
        $pdfPurchaseOrder = PdfPurchaseOrder::make();

        return $purchaseOrders
            ->groupBy('organisation_id')
            ->map(fn (Collection $clientPurchaseOrders) => $this->document($clientPurchaseOrders, $suppliers, $pdfPurchaseOrder))
            ->filter(fn (array $document) => $document['sections']->isNotEmpty())
            ->sortBy(fn (array $document) => $document['organisation']->code)
            ->values();
    }

    /**
     * @param  Collection<int, PurchaseOrder>  $purchaseOrders
     * @param  Collection<int, Supplier>  $suppliers
     * @return array<string, mixed>
     */
    private function document(Collection $purchaseOrders, Collection $suppliers, PdfPurchaseOrder $pdfPurchaseOrder): array
    {
        $first        = $purchaseOrders->first();
        $organisation = $first->organisation;

        $sections = $purchaseOrders
            ->groupBy(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->supplier_id ?? 'po-'.$purchaseOrder->id)
            ->map(function (Collection $supplierPurchaseOrders) use ($suppliers, $pdfPurchaseOrder) {
                $supplier = $suppliers->get($supplierPurchaseOrders->first()->supplier_id);

                return [
                    'supplierCode'  => $supplier?->code ?? $supplierPurchaseOrders->first()->parent_code,
                    'supplierName'  => $supplier?->officialName() ?? $supplierPurchaseOrders->first()->parent_name,
                    'supplierPhone' => $supplier?->phone,
                    'references'    => $supplierPurchaseOrders->pluck('reference')->unique()->sort(SORT_NATURAL)->implode(', '),
                    'lines'         => $supplierPurchaseOrders
                        ->flatMap(fn (PurchaseOrder $purchaseOrder) => $pdfPurchaseOrder->lines($purchaseOrder)->map(fn (PurchaseOrderTransaction $line) => $this->line($line, $purchaseOrder)))
                        ->sortBy('code', SORT_NATURAL | SORT_FLAG_CASE)
                        ->values(),
                ];
            })
            ->filter(fn (array $section) => $section['lines']->isNotEmpty())
            ->sortBy('supplierCode', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $lines         = $sections->flatMap(fn (array $section) => $section['lines']);
        $agreedValues  = fn (string $key) => $purchaseOrders->map(fn (PurchaseOrder $purchaseOrder) => Arr::get($purchaseOrder->data, $key))->filter()->unique()->values();
        $isAgentOrder  = $purchaseOrders->every(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->isAgentOrder());
        $buyers        = $purchaseOrders->map(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->buyer?->contact_name)->filter()->unique()->values();

        return [
            'organisation'    => $organisation,
            'legalShop'       => $this->legalShop($organisation),
            'reference'       => $this->headerReference($purchaseOrders->map(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->agent_order_reference ?: $purchaseOrder->reference)->unique()->sort(SORT_NATURAL)->values()),
            'submittedAt'     => $purchaseOrders->map(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->submitted_at ?? $purchaseOrder->date)->filter()->min(),
            'agentOrganisation' => $isAgentOrder ? $first->agent?->organisation : null,
            'currencies'      => $lines->pluck('currency')->unique()->values(),
            'incoterms'       => $agreedValues('incoterm'),
            'portsOfImport'   => $agreedValues('port_of_import'),
            'cbm'             => $lines->sum('cbm'),
            'deliveryAddress' => ResolvePurchaseOrderDeliveryAddress::run($organisation, Arr::get($first->data, 'delivery_address')),
            'submittedBy'     => $buyers->implode(', '),
            'sections'        => $sections,
            'totals'          => $lines->groupBy('currency')->map(fn (Collection $currencyLines) => $currencyLines->sum('amount')),
        ];
    }

    /**
     * Every reference while they fit in the page header, otherwise the first with how many more.
     *
     * @param  Collection<int, string>  $references
     */
    public function headerReference(Collection $references): string
    {
        if ($references->count() <= self::HEADER_REFERENCES) {
            return $references->implode(', ');
        }

        return __(':reference +:count more', ['reference' => $references->first(), 'count' => $references->count() - 1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function line(PurchaseOrderTransaction $line, PurchaseOrder $purchaseOrder): array
    {
        $product        = $line->supplierProduct;
        $quantity       = (float) $line->quantity_ordered;
        $unitsPerPack   = (int) ($product?->units_per_pack ?: 0);
        $unitsPerCarton = (float) $product?->units_per_carton > 1 ? (float) $product->units_per_carton : 0.0;

        return [
            'code'          => $product?->code ?? $line->orgStock?->code,
            'name'          => $product?->name ?? $line->orgStock?->name,
            'packing'       => $this->packing($unitsPerPack, $unitsPerCarton),
            'units'         => $quantity,
            'packs'         => $unitsPerPack > 1 ? $quantity / $unitsPerPack : null,
            'cartons'       => $unitsPerCarton > 0 ? $quantity / $unitsPerCarton : null,
            'unitCost'      => (float) ($line->unit_cost ?? $product?->cost),
            'amount'        => (float) $line->net_amount,
            'currency'      => $line->currencyCodeIn($purchaseOrder),
            'cbm'           => $unitsPerCarton > 0 ? $quantity / $unitsPerCarton * (float) $product->cbm : 0,
            'isReplacement' => (bool) $line->is_replacement,
        ];
    }

    private function packing(int $unitsPerPack, float $unitsPerCarton): ?string
    {
        $cartonUnits = $unitsPerCarton > 0 ? $this->number($unitsPerCarton) : null;

        return match (true) {
            $unitsPerPack > 1 && $cartonUnits !== null => __("packed in :pack's, :units units per carton, :packs packs per carton", [
                'pack'  => $unitsPerPack,
                'units' => $cartonUnits,
                'packs' => $this->number($unitsPerCarton / $unitsPerPack),
            ]),
            $unitsPerPack > 1    => __("packed in :pack's", ['pack' => $unitsPerPack]),
            $cartonUnits !== null => __(':units units per carton', ['units' => $cartonUnits]),
            default              => null,
        };
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3), '0'), '.');
    }

    /**
     * The open B2B shop of the organisation, whose company name, VAT and registration numbers the document carries.
     */
    private function legalShop(Organisation $organisation): ?Shop
    {
        return Shop::where('organisation_id', $organisation->id)
            ->where('state', ShopStateEnum::OPEN)
            ->whereNotNull('company_name')
            ->where('company_name', '!=', '')
            ->orderByRaw('case when type = ? then 0 else 1 end', [ShopTypeEnum::B2B->value])
            ->orderBy('id')
            ->with('taxNumber')
            ->first();
    }

    /**
     * @param  Collection<int, PurchaseOrder>  $purchaseOrders
     */
    public function handle(Collection $purchaseOrders): string
    {
        $documents = $this->documents($purchaseOrders);

        return PDF::loadView('procurement.templates.pdf.selected-purchase-orders', [
            'documents'       => $documents,
            'currencySymbols' => Currency::whereIn('code', $documents->flatMap(fn (array $document) => $document['currencies'])->unique())->pluck('symbol', 'code'),
        ], [], [
            'autoScriptToLang' => true,
            'autoLangToFont'   => true,
            'margin_top'       => 42,
            'margin_bottom'    => 24,
            'margin_header'    => 10,
            'margin_footer'    => 8,
        ])->output();
    }

    public function filename(): string
    {
        return PdfPurchaseOrder::make()->filenameFor('purchase-orders-'.now()->format('Y-m-d-His'));
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'ids'   => ['required', 'array', 'min:1', 'max:'.self::MAX_PURCHASE_ORDERS],
            'ids.*' => ['integer'],
        ];
    }

    public function asController(Organisation $organisation, ActionRequest $request): Response
    {
        $this->initialisation($organisation, $request);

        $ids            = collect($this->validatedData['ids'])->map(fn ($id) => (int) $id)->unique();
        $purchaseOrders = PurchaseOrder::whereIn('id', $ids)->get();

        abort_if($purchaseOrders->count() !== $ids->count(), 404);
        $purchaseOrders->each(fn (PurchaseOrder $purchaseOrder) => $this->authorizeProcurementRecord($purchaseOrder));

        return response($this->handle($purchaseOrders), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$this->filename().'"');
    }
}
