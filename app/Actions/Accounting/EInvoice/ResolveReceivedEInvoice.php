<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\EInvoice;

use App\Enums\Accounting\ReceivedEInvoice\ReceivedEInvoiceMatchStateEnum;
use App\Models\Accounting\BankPayee;
use App\Models\Accounting\BankPayeeTaxId;
use App\Models\Accounting\ReceivedEInvoice;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * After a received document is read or decided on: its supplier VAT number normalised, the vendor this organisation
 * gave that number, and whether it is another copy of a document already received. Suppliers often send the same
 * invoice twice (GLS mails each invoice with a "Soporte factura" detail carrying the same number), and only one copy
 * may be counted. Copies share the organisation, document type and number, the supplier (same VAT number when both
 * have one, else the same supplier name read from the invoice), and the issue date and net amount when both have
 * them. Every document with the number is grouped again at once, so the result never depends on the order they were
 * read. The original is the one staff matched, else one the running costs can count (net and date read), else the
 * one with totals, else the first received. Set-aside rows are never a copy nor an original. Nothing is deleted.
 */
class ResolveReceivedEInvoice
{
    use AsAction;

    public string $commandSignature = 'accounting:resolve-received-e-invoices {organisation? : organisation slug, all when left out}';

    public function handle(ReceivedEInvoice $receivedEInvoice): ReceivedEInvoice
    {
        $taxId   = self::taxId($receivedEInvoice);
        $mapped  = $taxId ? BankPayeeTaxId::where('organisation_id', $receivedEInvoice->organisation_id)->where('tax_id', $taxId)->value('bank_payee_id') : null;
        $payeeId = $mapped ?? ($receivedEInvoice->supplier_tax_id === $taxId ? $receivedEInvoice->bank_payee_id : null);

        $receivedEInvoice->update(['supplier_tax_id' => $taxId, 'bank_payee_id' => $payeeId]);

        $this->resolveNumber($receivedEInvoice->organisation_id, $receivedEInvoice->document_type, $receivedEInvoice->document_number);

        ReceivedEInvoice::where('duplicate_of_id', $receivedEInvoice->id)
            ->get(['id', 'document_type', 'document_number'])
            ->each(fn (ReceivedEInvoice $stray) => $this->resolveNumber($receivedEInvoice->organisation_id, $stray->document_type, $stray->document_number, $stray->id));

        return $receivedEInvoice->refresh();
    }

    public static function taxId(ReceivedEInvoice $receivedEInvoice): ?string
    {
        return BankPayeeTaxId::normalise(
            $receivedEInvoice->supplier_vat_number ?: $receivedEInvoice->supplier_tax_number,
            $receivedEInvoice->organisation?->country?->code
        );
    }

    private function resolveNumber(int $organisationId, ?string $documentType, ?string $documentNumber, ?int $alsoId = null): void
    {
        $number = trim((string) $documentNumber);

        $rows = ReceivedEInvoice::where('organisation_id', $organisationId)
            ->where(fn ($query) => $query
                ->when($number !== '' && $documentType !== null, fn ($query) => $query->where('document_type', $documentType)->whereRaw('trim(document_number) = ?', [$number]))
                ->when($alsoId, fn ($query) => $query->orWhere('id', $alsoId))
                ->when($number === '' || $documentType === null, fn ($query) => $query->orWhereRaw('false')))
            ->with('organisation.country')
            ->get();

        $counted = $rows->reject(fn (ReceivedEInvoice $row) => $row->match_state === ReceivedEInvoiceMatchStateEnum::IGNORED || trim((string) $row->document_number) !== $number || $row->document_type !== $documentType || $number === '')->values();

        $originalOf = [];
        foreach ($this->groups($counted) as $group) {
            $original = $group->sortBy(fn (ReceivedEInvoice $row) => [
                $row->match_state === ReceivedEInvoiceMatchStateEnum::MATCHED ? 0 : 1,
                $row->net_amount !== null && $row->issue_date !== null ? 0 : 1,
                $row->total_amount === null ? 1 : 0,
                $row->id,
            ])->first();
            foreach ($group as $row) {
                $originalOf[$row->id] = $row->id === $original->id ? null : $original->id;
            }
        }

        foreach ($rows as $row) {
            $duplicateOf = $originalOf[$row->id] ?? null;
            if ($row->duplicate_of_id !== $duplicateOf) {
                $row->update(['duplicate_of_id' => $duplicateOf]);
            }
        }
    }

    /**
     * @param Collection<int, ReceivedEInvoice> $rows
     * @return list<Collection<int, ReceivedEInvoice>>
     */
    private function groups(Collection $rows): array
    {
        $parent = $rows->mapWithKeys(fn (ReceivedEInvoice $row) => [$row->id => $row->id])->all();
        $root   = function (int $id) use (&$parent, &$root): int {
            return $parent[$id] === $id ? $id : ($parent[$id] = $root($parent[$id]));
        };

        foreach ($rows as $i => $a) {
            foreach ($rows->slice($i + 1) as $b) {
                if ($this->sameDocument($a, $b)) {
                    $parent[$root($b->id)] = $root($a->id);
                }
            }
        }

        return $rows->groupBy(fn (ReceivedEInvoice $row) => $root($row->id))->values()->all();
    }

    private function sameDocument(ReceivedEInvoice $a, ReceivedEInvoice $b): bool
    {
        $taxA  = self::taxId($a);
        $taxB  = self::taxId($b);
        $nameA = BankPayee::normalise($a->supplier_name);

        $sameSupplier = $taxA && $taxB ? $taxA === $taxB : $nameA !== null && $nameA === BankPayee::normalise($b->supplier_name);
        $sameDate     = $a->issue_date === null || $b->issue_date === null || $a->issue_date->isSameDay($b->issue_date);
        $sameNet      = $a->net_amount === null || $b->net_amount === null || abs(abs((float) $a->net_amount) - abs((float) $b->net_amount)) < 0.005;

        return $sameSupplier && $sameDate && $sameNet;
    }

    public function asCommand(Command $command): int
    {
        $organisations = Organisation::when($command->argument('organisation'), fn ($query, $slug) => $query->where('slug', $slug))->pluck('id');

        $rows = 0;
        ReceivedEInvoice::whereIn('organisation_id', $organisations)->orderBy('id')->chunkById(200, function ($receivedEInvoices) use (&$rows) {
            foreach ($receivedEInvoices as $receivedEInvoice) {
                $this->handle($receivedEInvoice->refresh());
                $rows++;
            }
        });

        $copies = ReceivedEInvoice::whereIn('organisation_id', $organisations)->whereNotNull('duplicate_of_id')->count();
        $command->info("$rows documents resolved, $copies counted as copies of another");

        return 0;
    }
}
