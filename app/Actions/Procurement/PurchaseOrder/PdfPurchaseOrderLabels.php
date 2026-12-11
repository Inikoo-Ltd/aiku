<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 26 Oct 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\Inventory\OrgStock\UI\GetOrgStockLabelData;
use App\Actions\Inventory\OrgStock\UI\GetOrgStockUnifiedLabelData;
use App\Actions\Inventory\OrgStock\UI\PdfOrgStockLabel;
use App\Actions\SupplyChain\SupplierPortalContact\UI\ShowSupplierPortalLogin;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\Supplier;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Support\Facades\URL;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\HttpFoundation\Response;

/**
 * The labels a supplier sticks on the goods of a purchase order, one label per carton, per SKO or per unit of every
 * line, each on its own label-sized page as the warehouse prints them one at a time. A line that cannot carry a label
 * (no SKO, no barcode for a unit label, a unified label with something missing) is left out and said why, so one
 * line never stops the rest. Unique prints one label per line and level instead of one per carton, SKO or unit, for a
 * sample sheet of every barcode. The file is reached through a signed link so the supplier can open it without an
 * account.
 */
class PdfPurchaseOrderLabels
{
    use AsAction;
    use Localizable;

    public const array LEVELS = ['carton', 'sko', 'unit'];

    public const int LINK_DAYS = 7;

    /**
     * The file is rebuilt on every open of the link, so one link stops at what renders in a few seconds; a bigger
     * order is split by codes or levels.
     */
    public const int MAX_LABELS = 2000;

    /**
     * @param  list<string>  $levels
     * @param  list<string>  $codes
     * @return list<array{line: PurchaseOrderTransaction, code: string, level: string, labels: int, skipped: string|null}>
     */
    public function plan(PurchaseOrder $purchaseOrder, array $levels, array $codes = [], string $standard = 'localised', ?string $batch = null): array
    {
        $purchaseOrder->loadMissing(['purchaseOrderTransactions.supplierProduct', 'purchaseOrderTransactions.historicSupplierProduct', 'purchaseOrderTransactions.orgStock']);
        $codes       = array_map('strtolower', $codes);
        $isInProcess = $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS;

        $plan = [];
        foreach (PdfPurchaseOrder::make()->lines($purchaseOrder) as $line) {
            $code = $line->orgStock?->code ?? $line->supplierProduct?->code ?? '';
            if ($codes && !array_intersect($codes, array_map('strtolower', array_filter([$line->orgStock?->code, $line->supplierProduct?->code])))) {
                continue;
            }

            foreach (array_intersect(self::LEVELS, $levels) as $level) {
                $plan[] = [
                    'line'    => $line,
                    'code'    => $code,
                    'level'   => $level,
                    'labels'  => $this->count($line, $level, $isInProcess),
                    'skipped' => $this->skipReason($line, $level, $isInProcess, $standard, $batch),
                ];
            }
        }

        return $plan;
    }

    /**
     * Cartons as the packing instructions count them, SKOs as packs of the supplier's (else the SKO's) pack size,
     * units as ordered.
     */
    private function count(PurchaseOrderTransaction $line, string $level, bool $isInProcess): int
    {
        $units           = (float) $line->quantity_ordered;
        $supplierProduct = $line->supplierProduct;

        return (int) ceil($units / match ($level) {
            'carton' => max(1, (int) $this->unitsPerCarton($line, $isInProcess)),
            'sko'    => max(1, (int) ($supplierProduct?->units_per_pack ?: $line->orgStock?->packedIn())),
            default  => 1,
        });
    }

    private function unitsPerCarton(PurchaseOrderTransaction $line, bool $isInProcess): ?int
    {
        return (($isInProcess ? null : $line->historicSupplierProduct?->units_per_carton) ?? $line->supplierProduct?->units_per_carton) ?: null;
    }

    private function skipReason(PurchaseOrderTransaction $line, string $level, bool $isInProcess, string $standard, ?string $batch): ?string
    {
        if ($level === 'carton' && !$this->unitsPerCarton($line, $isInProcess)) {
            return __('This product has no units per carton, so its cartons cannot be counted');
        }

        if (!$line->orgStock) {
            return __('This product has no SKO yet');
        }

        if ($standard === 'unified') {
            $blockers = GetOrgStockUnifiedLabelData::run($line->orgStock, $level, $line->supplierProduct, $batch)['blockers'];

            return $blockers ? implode(' · ', $blockers) : null;
        }

        $label = GetOrgStockLabelData::run($line->orgStock, $level, $line->supplierProduct);

        return match ($level) {
            'unit'   => blank($label['barcode']['number']) ? __('This SKO has no barcode yet') : null,
            'sko'    => blank($label['barcode']['number']) && $label['packed_in'] > 1 ? __('No SKO barcode yet, please contact the buyer') : null,
            'carton' => blank($label['barcode']['number']) && blank($label['carton']['units_per_carton']) ? __('This product has no carton barcode nor units per carton') : null,
            default  => null,
        };
    }

    /**
     * @param  list<string>  $levels
     * @param  list<string>  $codes
     * @param  array<string, string>  $sizes
     *
     * @throws \Mpdf\MpdfException
     */
    public function handle(PurchaseOrder $purchaseOrder, array $levels, array $codes = [], array $sizes = [], string $standard = 'localised', ?string $batch = null, bool $unique = false): string
    {
        $plan      = array_filter($this->plan($purchaseOrder, $levels, $codes, $standard, $batch), fn (array $item) => $item['labels'] > 0);
        $printable = array_filter($plan, fn (array $item) => !$item['skipped']);
        $skipped   = array_filter($plan, fn (array $item) => (bool) $item['skipped']);
        abort_unless($plan, 404, __('None of these labels can be printed'));
        abort_if(($unique ? count($printable) : array_sum(array_column($printable, 'labels'))) > self::MAX_LABELS, 422, __('Too many labels for one file, ask for fewer codes or levels'));

        $merged = new Mpdf();
        $merged->SetTitle($this->filename($purchaseOrder));

        if ($skipped) {
            $this->addMissingLabelsNotice($merged, $purchaseOrder, $printable, $skipped, $standard, $batch);
        }

        foreach ($printable as $item) {
            $label = PdfOrgStockLabel::make()->handle($item['line']->orgStock, $item['level'], array_filter([
                'supplier_product' => $item['line']->supplier_product_id,
                'size'             => $sizes[$item['level']] ?? null,
                'standard'         => $standard,
                'batch'            => $batch,
            ]))->getContent();

            $merged->setSourceFile(StreamReader::createByString($label));
            $template = $merged->importPage(1);
            $size     = $merged->getTemplateSize($template);

            for ($copy = 0; $copy < ($unique ? 1 : $item['labels']); $copy++) {
                $merged->AddPageByArray(['sheet-size' => [$size['width'], $size['height']], 'orientation' => 'P']);
                $merged->useTemplate($template);
            }
        }

        $this->addReplacementStickers($merged, $purchaseOrder, $printable, $unique);

        return $merged->Output('', Destination::STRING_RETURN);
    }

    /**
     * HELP-5185. A first page saying which products got no label and why, so a missing SKO barcode is not taken for a
     * broken file. Written in English and in the language usually read where the agent, else the supplier, is; the
     * reasons are worked out again in each of those languages, as the plan holds them in the language of whoever opened
     * the link.
     *
     * @param  array<int, array{line: PurchaseOrderTransaction, code: string, level: string, labels: int, skipped: string|null}>  $printable
     * @param  array<int, array{line: PurchaseOrderTransaction, code: string, level: string, labels: int, skipped: string|null}>  $skipped
     */
    private function addMissingLabelsNotice(Mpdf $merged, PurchaseOrder $purchaseOrder, array $printable, array $skipped, string $standard, ?string $batch): void
    {
        $isInProcess = $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS;
        $merged->autoScriptToLang = true;
        $merged->autoLangToFont   = true;
        $merged->AddPageByArray(['sheet-size' => [100, 150], 'orientation' => 'P', 'margin-left' => 5, 'margin-right' => 5, 'margin-top' => 5, 'margin-bottom' => 5]);

        foreach (array_unique(['en', $this->readerLanguage($purchaseOrder)]) as $index => $language) {
            $merged->WriteHTML($this->withLocale($language, fn () => view('procurement.templates.pdf.labels-missing-notice', [
                'printed'   => count(array_unique(array_column($printable, 'code'))),
                'skipped'   => array_map(fn (array $item) => [...$item, 'skipped' => $this->skipReason($item['line'], $item['level'], $isInProcess, $standard, $batch)], $skipped),
                'separated' => $index > 0,
            ])->render()));
        }
    }

    private function readerLanguage(PurchaseOrder $purchaseOrder): string
    {
        $country = $purchaseOrder->agent?->organisation?->country?->code
            ?? Supplier::find($purchaseOrder->supplier_id)?->address?->country_code;

        return ShowSupplierPortalLogin::LANGUAGE_BY_COUNTRY[$country] ?? 'en';
    }

    /**
     * INI-615. A replacement carton gets a sticker of its own, so the product label and its barcode stay clear: one per
     * carton, or one for the line when its units per carton are not known.
     *
     * @param  array<int, array{line: PurchaseOrderTransaction, code: string, level: string, labels: int, skipped: string|null}>  $printable
     */
    private function addReplacementStickers(Mpdf $merged, PurchaseOrder $purchaseOrder, array $printable, bool $unique): void
    {
        $isInProcess = $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS;
        $lines       = collect($printable)
            ->pluck('line')
            ->filter(fn (PurchaseOrderTransaction $line) => $line->is_replacement)
            ->unique('id');

        foreach ($lines as $line) {
            $unitsPerCarton = $this->unitsPerCarton($line, $isInProcess);
            $stickers       = $unique || !$unitsPerCarton ? 1 : (int) ceil((float) $line->quantity_ordered / $unitsPerCarton);
            $originalOrder  = $line->replacementOf?->purchaseOrder?->reference;
            $html           = view('procurement.templates.pdf.replacement-sticker', [
                'code'          => $line->supplierProduct?->code ?? $line->orgStock?->code,
                'originalOrder' => $originalOrder,
                'isFree'        => $line->is_free_replacement,
            ])->render();

            for ($sticker = 0; $sticker < $stickers; $sticker++) {
                $merged->AddPageByArray(['sheet-size' => [100, 50], 'orientation' => 'P', 'margin-left' => 4, 'margin-right' => 4, 'margin-top' => 4, 'margin-bottom' => 4]);
                $merged->WriteHTML($html);
            }
        }
    }

    public function filename(PurchaseOrder $purchaseOrder): string
    {
        return 'labels-'.preg_replace('/[^A-Za-z0-9_-]/', '_', $purchaseOrder->reference).'.pdf';
    }

    /**
     * Signed on the path alone, so the proxies in front rewriting scheme or host cannot break the link, then given the
     * app domain the route is bound to.
     *
     * @param  list<string>  $levels
     * @param  list<string>  $codes
     * @param  array<string, string>  $sizes
     */
    public function url(PurchaseOrder $purchaseOrder, array $levels, array $codes = [], array $sizes = [], string $standard = 'localised', ?string $batch = null, bool $unique = false): string
    {
        $signed = URL::temporarySignedRoute('grp.purchase_order_labels', now()->addDays(self::LINK_DAYS), array_filter([
            'purchaseOrder' => $purchaseOrder->id,
            'levels'        => implode(',', $levels),
            'codes'         => implode(',', $codes),
            'sizes'         => $sizes ?: null,
            'standard'      => $standard === 'localised' ? null : $standard,
            'batch'         => $batch,
            'unique'        => $unique ? 1 : null,
        ]), absolute: false);
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return route('grp.purchase_order_labels', ['purchaseOrder' => $purchaseOrder->id, ...$query]);
    }

    /**
     * @throws \Mpdf\MpdfException
     */
    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): Response
    {
        $levels = array_values(array_intersect(self::LEVELS, explode(',', (string) $request->query('levels'))));
        abort_unless($levels, 404);

        $pdf = $this->handle(
            $purchaseOrder,
            $levels,
            array_values(array_filter(explode(',', (string) $request->query('codes')))),
            (array) $request->query('sizes', []),
            $request->query('standard') === 'unified' ? 'unified' : 'localised',
            $request->query('batch'),
            $request->boolean('unique')
        );

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$this->filename($purchaseOrder).'"')
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex');
    }
}
