<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Helpers;

use Illuminate\Support\Facades\DB;

/**
 * Sales to our own organisations that count as the seller's own production. The seller's
 * settings.sales.own_production says which: {"all": true} for everything it sells them (Aromatics),
 * or {"brand_ids": [7]} for the lines of those brands only (Artisan's Mandala Leaves tea).
 */
class OwnProductionSales
{
    /** @var array<int> */
    private array $allOrganisationIds = [];

    /** @var array<int, array<int>> */
    private array $brandIds = [];

    public function __construct()
    {
        $settings = DB::table('organisations')
            ->whereRaw("settings #> '{sales,own_production}' is not null")
            ->selectRaw("id, settings #> '{sales,own_production}' as own_production")
            ->pluck('own_production', 'id');

        foreach ($settings as $organisationId => $ownProduction) {
            $ownProduction = json_decode($ownProduction, true) ?: [];
            $brandIds      = array_values(array_filter(array_map('intval', $ownProduction['brand_ids'] ?? [])));

            if ($ownProduction['all'] ?? false) {
                $this->allOrganisationIds[] = (int) $organisationId;
            } elseif ($brandIds) {
                $this->brandIds[(int) $organisationId] = $brandIds;
            }
        }
    }

    public function countsWholeSales(int $organisationId): bool
    {
        return in_array($organisationId, $this->allOrganisationIds, true);
    }

    /**
     * Whether a line counts, for a line already known to be sold to one of our organisations.
     */
    public function lineSql(string $organisationId, string $brandId): string
    {
        $conditions = [];

        if ($this->allOrganisationIds) {
            $conditions[] = "$organisationId in (".implode(',', $this->allOrganisationIds).')';
        }

        foreach ($this->brandIds as $sellerId => $brandIds) {
            $conditions[] = "($organisationId = $sellerId and $brandId in (".implode(',', $brandIds).'))';
        }

        return $conditions ? '('.implode(' or ', $conditions).')' : 'false';
    }

    /**
     * The part of an invoice to one of our organisations that counts: all of it (with its shipping)
     * when the seller counts whole sales, otherwise only its lines of the seller's brands.
     */
    public function invoiceAmountSql(string $column): string
    {
        $cases = ['when invoices.as_organisation_id is null then 0'];

        if ($this->allOrganisationIds) {
            $cases[] = 'when invoices.organisation_id in ('.implode(',', $this->allOrganisationIds).") then invoices.$column";
        }

        if ($this->brandIds) {
            $cases[] = 'when invoices.organisation_id in ('.implode(',', array_keys($this->brandIds)).") then coalesce((select sum(production_lines.$column) from invoice_transactions production_lines where {$this->invoiceBrandLinesSql()}), 0)";
        }

        return 'case '.implode(' ', $cases).' else 0 end';
    }

    public function invoiceSql(): string
    {
        $conditions = [];

        if ($this->allOrganisationIds) {
            $conditions[] = 'invoices.organisation_id in ('.implode(',', $this->allOrganisationIds).')';
        }

        if ($this->brandIds) {
            $conditions[] = '(invoices.organisation_id in ('.implode(',', array_keys($this->brandIds)).") and exists (select 1 from invoice_transactions production_lines where {$this->invoiceBrandLinesSql()}))";
        }

        return $conditions ? '(invoices.as_organisation_id is not null and ('.implode(' or ', $conditions).'))' : 'false';
    }

    private function invoiceBrandLinesSql(): string
    {
        $brands = [];
        foreach ($this->brandIds as $sellerId => $brandIds) {
            $brands[] = "(invoices.organisation_id = $sellerId and production_lines.brand_id in (".implode(',', $brandIds).'))';
        }

        return 'production_lines.invoice_id = invoices.id and production_lines.deleted_at is null and ('.implode(' or ', $brands).')';
    }
}
