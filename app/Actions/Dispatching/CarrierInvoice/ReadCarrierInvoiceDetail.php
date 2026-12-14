<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CarrierInvoice;

use App\Models\Accounting\ReceivedEInvoice;
use App\Models\Dispatching\CarrierInvoiceLine;
use App\Models\Dispatching\Shipment;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;

/**
 * INI-737. A PDF that came in through the accounts payable mailbox and turns out to be a GLS Spain invoice detail is
 * kept line by line, each line on the shipment it paid for. Only keys GLS and Aiku both hold are used, and a line
 * that fits more than one shipment stays unmatched: a wrong cost is worse than none.
 */
class ReadCarrierInvoiceDetail
{
    use AsAction;

    public string $commandSignature = 'dispatching:read-carrier-invoice-details {organisation? : organisation slug, all when left out}';

    public function handle(ReceivedEInvoice $receivedEInvoice): ?int
    {
        $pdf = $receivedEInvoice->pdfContent();
        if ($pdf === null) {
            return null;
        }

        try {
            $text = (new PdfParser())->parseContent($pdf)->getText();
        } catch (Throwable) {
            return null;
        }

        $reading = ParseGlsEsInvoiceDetail::parse($text);
        if (!$reading) {
            return null;
        }

        DB::transaction(function () use ($receivedEInvoice, $reading) {
            CarrierInvoiceLine::where('organisation_id', $receivedEInvoice->organisation_id)
                ->where('carrier', ParseGlsEsInvoiceDetail::CARRIER)
                ->where('invoice_number', $reading['number'])
                ->delete();

            $outbound = fn (array $line) => $line['agency'] === null || $line['agency'] === $reading['client_agency'];

            foreach ($reading['lines'] as $line) {
                CarrierInvoiceLine::create([
                    ...Arr::only($line, ['position', 'agency', 'expedition', 'albaran', 'sent_on', 'parcels', 'kg', 'department', 'amount']),
                    'group_id'              => $receivedEInvoice->group_id,
                    'organisation_id'       => $receivedEInvoice->organisation_id,
                    'received_e_invoice_id' => $receivedEInvoice->id,
                    'carrier'               => ParseGlsEsInvoiceDetail::CARRIER,
                    'invoice_number'        => $reading['number'],
                    'kind'                  => $reading['kind'] === 'claims' ? 'claim' : ($outbound($line) ? 'shipment' : 'inbound'),
                ]);
            }

            $this->match($receivedEInvoice->organisation_id, $reading['number']);
        });

        return count($reading['lines']);
    }

    public function match(int $organisationId, string $invoiceNumber): void
    {
        $lines = CarrierInvoiceLine::where('organisation_id', $organisationId)
            ->where('carrier', ParseGlsEsInvoiceDetail::CARRIER)
            ->where('invoice_number', $invoiceNumber)
            ->whereIn('kind', ['shipment', 'claim'])
            ->orderBy('position')
            ->get();

        $this->byExpedition($organisationId, $lines);

        $this->byAlbaran($organisationId, $lines);
        $this->byManualTracking($organisationId, $lines);
        $this->byOrderReference($organisationId, $lines);
    }

    /**
     * @param  Collection<int, CarrierInvoiceLine>  $lines
     */
    private function byExpedition(int $organisationId, Collection $lines): void
    {
        $expeditions = $lines->pluck('expedition')->unique()->values()->all();
        $found       = [];

        Shipment::where('organisation_id', $organisationId)
            ->where(fn ($query) => $query
                ->whereIn(DB::raw("data->>'codexp'"), $expeditions)
                ->orWhereRaw("jsonb_exists_any(data->'codexps', ?::text[])", ['{'.implode(',', $expeditions).'}']))
            ->select(['id', 'data'])
            ->each(function (Shipment $shipment) use (&$found) {
                foreach (array_unique(array_filter([Arr::get($shipment->data, 'codexp'), ...Arr::get($shipment->data, 'codexps', [])])) as $expedition) {
                    $found[$expedition][] = $shipment->id;
                }
            });

        foreach ($lines as $line) {
            $shipmentIds = array_unique($found[$line->expedition] ?? []);
            if (count($shipmentIds) === 1) {
                $line->update(['shipment_id' => $shipmentIds[0], 'matched_by' => 'expedition']);
            }
        }
    }

    /**
     * GLS prints as albarán the digits of the RefC Aiku books (CallApiGlsEsShipping::buildRefC): the delivery note
     * reference, then 2 for " V2" when it fits, then the box number of a shipment booked one expedition per box. Before
     * INI-737 such a shipment kept only its last expedition, so its other boxes are found this way, up to its number of
     * boxes, and only when one GLS shipment of the days around fits.
     *
     * @param  Collection<int, CarrierInvoiceLine>  $lines
     */
    private function byAlbaran(int $organisationId, Collection $lines): void
    {
        $taken = $lines->whereNotNull('shipment_id')->countBy('shipment_id')->all();

        foreach ($lines->whereNull('shipment_id')->where('kind', 'shipment') as $line) {
            $albaran = (string) $line->albaran;
            if (!$line->sent_on || !preg_match('/^\d{6,}$/', $albaran)) {
                continue;
            }

            $references = [];
            foreach ([1, 2, 3] as $cut) {
                if (preg_match('/^(2|2[1-9]\d?|[1-9]\d?)$/', substr($albaran, -$cut)) && strlen($albaran) - $cut >= 4) {
                    $references[] = substr($albaran, 0, -$cut);
                }
            }

            $candidates = Shipment::where('shipments.organisation_id', $organisationId)
                ->join('shippers', 'shippers.id', '=', 'shipments.shipper_id')
                ->join('model_has_shipments', fn ($join) => $join->on('model_has_shipments.shipment_id', '=', 'shipments.id')->where('model_has_shipments.model_type', 'DeliveryNote'))
                ->join('delivery_notes', 'delivery_notes.id', '=', 'model_has_shipments.model_id')
                ->whereNull('delivery_notes.deleted_at')
                ->where('shippers.api_shipper', 'like', 'gls%')
                ->whereIn(DB::raw("regexp_replace(delivery_notes.reference, '\\D', '', 'g')"), $references)
                ->whereBetween('shipments.created_at', [$line->sent_on->copy()->subDays(7), $line->sent_on->copy()->addDays(8)])
                ->distinct()
                ->limit(2)
                ->get(['shipments.id', 'shipments.trackings', 'shipments.number_parcels']);

            if ($candidates->count() !== 1) {
                continue;
            }
            $shipment = $candidates->first();
            $boxes    = max(count($shipment->trackings ?: []), (int) $shipment->number_parcels, 1);
            if (($taken[$shipment->id] ?? 0) >= $boxes) {
                continue;
            }
            $taken[$shipment->id] = ($taken[$shipment->id] ?? 0) + 1;
            $line->update(['shipment_id' => $shipment->id, 'matched_by' => 'albaran']);
        }
    }

    /**
     * A label made on the GLS website is recorded by hand on a GLS shipper with no API; staff type the tracking, whose
     * last six digits are the albarán GLS prints.
     *
     * @param  Collection<int, CarrierInvoiceLine>  $lines
     */
    private function byManualTracking(int $organisationId, Collection $lines): void
    {
        foreach ($lines->whereNull('shipment_id')->where('kind', 'shipment') as $line) {
            if (!$line->sent_on || !preg_match('/^\d{6}$/', (string) $line->albaran)) {
                continue;
            }

            $candidates = Shipment::where('shipments.organisation_id', $organisationId)
                ->join('shippers', 'shippers.id', '=', 'shipments.shipper_id')
                ->whereNull('shippers.api_shipper')
                ->whereRaw("shippers.code COLLATE \"C\" ILIKE '%gls%'")
                ->whereBetween('shipments.created_at', [$line->sent_on->copy()->subDays(7), $line->sent_on->copy()->addDays(8)])
                ->whereRaw('shipments.tracking COLLATE "C" ~ ?', ['\d{4}'.$line->albaran.'(\D|$)'])
                ->limit(2)
                ->pluck('shipments.id');

            if ($candidates->count() === 1 && !$lines->contains('shipment_id', $candidates->first())) {
                $line->update(['shipment_id' => $candidates->first(), 'matched_by' => 'tracking']);
            }
        }
    }

    /**
     * Staff type the order reference as the department when they make a label on the GLS website. It counts only when
     * that order has exactly one GLS shipment recorded by hand: one booked through the API has an expedition of its own.
     *
     * @param  Collection<int, CarrierInvoiceLine>  $lines
     */
    private function byOrderReference(int $organisationId, Collection $lines): void
    {
        foreach ($lines->whereNull('shipment_id')->where('kind', 'shipment')->whereNotNull('department') as $line) {
            if (!$line->sent_on) {
                continue;
            }
            $reference = trim((string) preg_replace('/^order\s+/i', '', $line->department));

            $candidates = DB::table('orders')
                ->join('delivery_note_order', 'delivery_note_order.order_id', '=', 'orders.id')
                ->join('model_has_shipments', fn ($join) => $join->on('model_has_shipments.model_id', '=', 'delivery_note_order.delivery_note_id')->where('model_has_shipments.model_type', 'DeliveryNote'))
                ->join('shipments', 'shipments.id', '=', 'model_has_shipments.shipment_id')
                ->join('shippers', 'shippers.id', '=', 'shipments.shipper_id')
                ->where('orders.organisation_id', $organisationId)
                ->where('orders.reference', $reference)
                ->whereBetween('shipments.created_at', [$line->sent_on->copy()->subDays(7), $line->sent_on->copy()->addDays(8)])
                ->whereNull('shippers.api_shipper')
                ->whereRaw("shippers.code COLLATE \"C\" ILIKE '%gls%'")
                ->whereNull('shipments.deleted_at')
                ->whereNull('orders.deleted_at')
                ->distinct()
                ->limit(2)
                ->pluck('shipments.id');

            if ($candidates->count() === 1 && !$lines->contains('shipment_id', $candidates->first())) {
                $line->update(['shipment_id' => $candidates->first(), 'matched_by' => 'order']);
            }
        }
    }

    public function asCommand(Command $command): int
    {
        $organisations = Organisation::when($command->argument('organisation'), fn ($query, $slug) => $query->where('slug', $slug))->pluck('id');

        $read = 0;
        ReceivedEInvoice::whereIn('organisation_id', $organisations)->whereNotNull('pdf_sha256')->orderBy('id')->each(function (ReceivedEInvoice $receivedEInvoice) use ($command, &$read) {
            $lines = $this->handle($receivedEInvoice);
            if ($lines !== null) {
                $read++;
                $command->line("Received e-invoice $receivedEInvoice->id: $lines lines");
            }
        });

        $command->info("$read carrier invoice details read");

        return 0;
    }
}
