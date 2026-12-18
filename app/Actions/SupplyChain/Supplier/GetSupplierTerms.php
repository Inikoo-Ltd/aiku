<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-11 16:02
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\Supplier;

use App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderDepositPaid;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryTypeEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierAgreementAcceptance;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * HELP-5237: what is agreed with a supplier in one place, as the supplier showcase, the supplier portal and the
 * purchase order PDF show it. Every value lives on the supplier (suppliers.data and suppliers.settings), so changing
 * it here changes it everywhere; the agreed terms per organisation (SupplierAgreedTerm) are a separate record.
 * HELP-5312: only the preferred port of import differs per buying organisation, each keeping its own on its org supplier.
 * A purchase order names the Supplier Agreement acceptance it was confirmed under; otherwise the latest one counts.
 * A purchase order the buyer marked as needing no deposit says so instead of the supplier's usual deposit.
 */
class GetSupplierTerms
{
    use AsObject;

    /**
     * @return array{
     *     currency: array{code: string, name: string}|null,
     *     shipping_by: string|null,
     *     shipping_by_icon: string|null,
     *     incoterm: string|null,
     *     preferred_port_of_import: string|null,
     *     production_time_days: int|null,
     *     deposit: string,
     *     deposit_is_default: bool,
     *     payment_terms: string|null,
     *     note: string|null,
     *     supplier_agreement: array{version: int, accepted_at: string, accepted_by: string}|null
     * }
     */
    public function handle(Supplier $supplier, ?int $supplierAgreementAcceptanceId = null, bool $isDepositWaived = false): array
    {
        $deliveryType      = StockDeliveryTypeEnum::tryFrom((string) Arr::get($supplier->data, 'delivery_type'));
        $depositPercentage = Arr::get($supplier->settings, 'default_deposit_percentage');
        $depositIsDefault  = $depositPercentage === null || $depositPercentage === '';
        $usualDeposit      = $depositIsDefault ? (float) SyncPurchaseOrderDepositPaid::DEFAULT_DEPOSIT_PERCENTAGE : (float) $depositPercentage;
        $productionTime    = Arr::get($supplier->data, 'production_waiting_time');

        return [
            'currency'             => $supplier->currency ? ['code' => $supplier->currency->code, 'name' => $supplier->currency->name] : null,
            'shipping_by'          => $deliveryType ? StockDeliveryTypeEnum::labelFor($deliveryType->value) : null,
            'shipping_by_icon'     => $deliveryType?->icon(),
            'incoterm'             => $this->incoterm($supplier),
            'preferred_port_of_import' => $this->preferredPortsOfImport($supplier),
            'production_time_days' => $productionTime === null || $productionTime === '' ? null : (int) $productionTime,
            'deposit'              => $this->depositLabel($isDepositWaived ? 0.0 : $usualDeposit),
            'deposit_is_default'   => $depositIsDefault && !$isDepositWaived,
            'payment_terms'        => $this->filled(Arr::get($supplier->settings, 'payment_terms')),
            'note'                 => $this->filled(Arr::get($supplier->settings, 'terms_note')),
            'supplier_agreement'   => $this->supplierAgreement($supplier, $supplierAgreementAcceptanceId),
        ];
    }

    /**
     * The incoterm with the port it names, as it is written in an agreement: FOB Mumbai.
     */
    private function incoterm(Supplier $supplier): ?string
    {
        $incoterm = $this->filled(Arr::get($supplier->data, 'incoterm'));
        if ($incoterm === null) {
            return null;
        }

        return trim($incoterm.' '.Arr::get($supplier->data, 'port_of_export', ''));
    }

    /**
     * One line per buying organisation that named its port: "AW: Felixstowe".
     */
    private function preferredPortsOfImport(Supplier $supplier): ?string
    {
        return UpdateSupplier::buyingOrgSuppliers($supplier)
            ->filter(fn (OrgSupplier $orgSupplier) => filled($orgSupplier->preferred_port_of_import))
            ->map(fn (OrgSupplier $orgSupplier) => $orgSupplier->organisation->code.': '.$orgSupplier->preferred_port_of_import)
            ->implode("\n") ?: null;
    }

    private function depositLabel(float $percentage): string
    {
        if ($percentage <= 0) {
            return __('No deposit');
        }

        return rtrim(rtrim(number_format(min(100, $percentage), 2), '0'), '.').'%';
    }

    /**
     * @return array{version: int, accepted_at: string, accepted_by: string}|null
     */
    private function supplierAgreement(Supplier $supplier, ?int $acceptanceId): ?array
    {
        $acceptance = SupplierAgreementAcceptance::query()
            ->where('supplier_id', $supplier->id)
            ->when($acceptanceId, fn ($query) => $query->whereKey($acceptanceId))
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            ->with('version')
            ->first();

        if (!$acceptance) {
            return null;
        }

        return [
            'version'     => (int) $acceptance->version?->version,
            'accepted_at' => $acceptance->accepted_at->toIso8601String(),
            'accepted_by' => $acceptance->authorised_person,
        ];
    }

    private function filled(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === null || $value === '' ? null : (string) $value;
    }
}
