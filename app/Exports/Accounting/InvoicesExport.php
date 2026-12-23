<?php

namespace App\Exports\Accounting;

use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payment;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class InvoicesExport implements FromQuery, WithMapping, ShouldAutoSize, WithHeadings
{
    public function __construct(private readonly int $organisationId)
    {
    }

    public function query(): Relation|\Illuminate\Database\Eloquent\Builder|Payment|Builder
    {
        return Invoice::query()->where('organisation_id', $this->organisationId)->with(['shop', 'customer', 'currency']);
    }

    /** @var Invoice $row */
    public function map($row): array
    {
        return [
            $row->id,
            $row->slug,
            $row->type->value,
            $row->shop->name,
            $row->customer->name,
            $row->fiscal_name,
            $row->currency->code,
            $row->org_exchange,
            $row->net_amount,
            $row->total_amount,
            $row->payment_amount,
            $row->paid_at
        ];
    }

    public function headings(): array
    {
        return [
            '#',
            'Slug',
            'Type',
            'Shop Name',
            'Customer Name',
            'Fiscal Name',
            'Currency',
            'Exchange',
            'Net',
            'Total',
            'Payment',
            'Paid At'
        ];
    }
}
