<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-21 13:49
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\AgentPayment;

use App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderPaidFromAgentLedger;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\AgentPayment;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use DateTime;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Brings the Indonesian agent's Google Sheet for one client into the agent's ledger, from its two tabs exported as CSV:
 * Detail (every payment the agent made, with its cost category A to E) and Fund (every transfer the client sent).
 * Everything paid or received before the cut-off becomes two opening lines, so the wallet equals the sheet's money in
 * bank; every row from the cut-off becomes its own line, dated on the day it was paid (column I), or on its order date
 * when the sheet left the paid date empty. A product payment (category C) is tied to the one order its PO number and
 * product codes point to. Container charges keep their container number in the notes and are not tied to a container,
 * as that would change agent invoices already issued. Rows the agent has to look at again come in flagged for review:
 * no single order, an unclear expense, a row not paid yet, or one that looks already recorded by hand.
 */
class ImportIndoAgentLedgerCsv
{
    use AsAction;

    public const string SHEET = 'indo_csv';

    public const string NOT_PAID_YET = 'Not paid yet in the sheet: set the date once it is paid';

    public const string NOT_TIED_TO_ONE_ORDER = 'Not tied to one order';

    public const string EXPENSE_TYPE_UNCLEAR = 'Expense type unclear';

    public const string TIED_BY_CODE = 'Tied by product code, not by the PO number in the sheet: check the order';

    public const string MAYBE_RECORDED_BY_HAND = 'Maybe already in the ledger: line #:line';

    private const int RECORDED_BY_HAND_DAYS = 31;

    private const int DETAIL_FIRST_ROW = 8;

    private const int FUND_FIRST_ROW = 6;

    public string $commandSignature = 'agent_ledger:import-indo-csv
        {agent : slug of the agent}
        {client : slug of the client organisation}
        {detail : path to the Detail tab (.csv), the money the agent paid}
        {fund : path to the Fund tab (.csv), the money the client sent}
        {--from=2026-07-01 : rows paid or received before this date become the opening lines}
        {--apply : write the lines; without it nothing is saved}
        {--replace : remove the client\'s earlier import first (refused if any of its lines was edited, removed or asked for)}';

    public string $commandDescription = 'Import the Indonesian agent\'s balance sheet (Detail and Fund tabs as CSV) for a client into the agent ledger (dry run unless --apply)';

    /**
     * @var array<int, list<array{id: int, reference: string, state: PurchaseOrderStateEnum, supplier_id: int|null, codes: list<string>}>>
     */
    private array $purchaseOrdersByNumber = [];

    /**
     * @return array{opening: array{received: float, paid: float}, lines: list<array<string, mixed>>, skipped_not_paid: int, received: float, paid: float, balance: float, sheet: array{received: float, paid: float, balance: float}, not_paid_yet: float, applied: bool}
     *
     * @throws Exception
     */
    public function handle(Agent $agent, Organisation $client, string $detailPath, string $fundPath, Carbon $from, bool $apply = false, bool $replace = false): array
    {
        $imported = AgentPayment::withTrashed()->where('agent_id', $agent->id)->where('organisation_id', $client->id)->where('data->source', ImportAgentLedgerExcel::SOURCE)->whereNull('data->replaced_at');
        if ($apply && $imported->clone()->exists()) {
            if (!$replace) {
                throw new Exception("$client->code's balance sheet is already imported into this agent's ledger: --replace imports it again");
            }
            $touched = $imported->clone()->where(fn ($query) => $query->whereNotNull('deleted_at')
                ->orWhereColumn('updated_at', '>', 'created_at')
                ->orWhereExists(fn ($items) => $items->from('deposit_request_items')->whereColumn('deposit_request_items.agent_payment_id', 'agent_payments.id')))
                ->count();
            if ($touched) {
                throw new Exception("$touched line(s) of $client->code's earlier import were edited, removed or asked for in a money request since: not replacing it");
            }
        }

        $detail = $this->readCsv($detailPath);
        $fund   = $this->readCsv($fundPath);
        $this->checkHeaders($detail, $fund);

        $opening = ['received' => 0.0, 'paid' => 0.0];
        $sheet   = ['received' => 0.0, 'paid' => 0.0];

        $fundLines   = $this->fundLines($fund, $from, $opening, $sheet);
        [$detailLines, $skippedNotPaid] = $this->detailLines($agent, $client, $detail, $from, $opening, $sheet);

        $lines = array_merge(
            array_values(array_filter([
                $opening['received'] > 0 ? $this->openingLine(AgentPaymentTypeEnum::TRANSFER_RECEIVED, $opening['received'], $from) : null,
                $opening['paid'] > 0 ? $this->openingLine(AgentPaymentTypeEnum::OTHER_EXPENSE, $opening['paid'], $from) : null,
            ])),
            $fundLines,
            $detailLines
        );

        $lines = $this->flagRecordedByHand($agent, $client, $lines);
        $lines = array_map(fn (array $line) => ImportAgentLedgerExcel::flagMonthlyFee($agent, $line), $lines);

        $received   = round(array_sum(array_map(fn (array $line) => $line['type']->isMoneyIn() ? $line['amount'] : 0, $lines)), 2);
        $notPaidYet = round(array_sum(array_map(fn (array $line) => ($line['data'][AgentPayment::NOT_PAID_YET] ?? false) ? $line['amount'] : 0, $lines)), 2);
        $paid       = round(array_sum(array_map(fn (array $line) => $line['type']->isMoneyIn() ? 0 : $line['amount'], $lines)) - $notPaidYet, 2);

        if ($apply) {
            $this->apply($agent, $client, $lines, $imported);
        }

        return [
            'opening'          => array_map(fn (float $amount) => round($amount, 2), $opening),
            'lines'            => $lines,
            'skipped_not_paid' => $skippedNotPaid,
            'received'         => $received,
            'paid'             => $paid,
            'balance'          => round($received - $paid, 2),
            'sheet'            => [
                'received' => round($sheet['received'], 2),
                'paid'     => round($sheet['paid'], 2),
                'balance'  => round($sheet['received'] - $sheet['paid'], 2),
            ],
            'not_paid_yet'     => $notPaidYet,
            'applied'          => $apply,
        ];
    }

    /**
     * @param  list<list<string>>  $fund
     * @param  array{received: float, paid: float}  $opening
     * @param  array{received: float, paid: float}  $sheet
     * @return list<array<string, mixed>>
     */
    private function fundLines(array $fund, Carbon $from, array &$opening, array &$sheet): array
    {
        $lines       = [];
        $block       = null;
        $lastDate    = null;

        for ($index = self::FUND_FIRST_ROW - 1; $index < count($fund); $index++) {
            $row = $fund[$index];
            $ref = trim($row[0] ?? '');

            if ($ref !== '') {
                $date     = $this->date($row[1] ?? '') ?? $this->dateInText($row[1] ?? '');
                $lastDate = $date ?? $lastDate;
                $block    = [
                    'ref'         => $ref,
                    'date'        => $date,
                    'matching_on' => $date ?? $lastDate,
                    'description' => $this->clean(implode(' ', array_filter([trim($row[1] ?? ''), trim($row[2] ?? '')], fn (string $text) => $text !== '' && !$this->date($text)))),
                ];
            }

            $amount = $this->amount($row[4] ?? '');
            if (!$block || !$amount) {
                continue;
            }

            $sheet['received'] += $amount;
            $matchingOn = $block['matching_on'] ?? $from->copy()->subDay();
            if ($matchingOn->lt($from)) {
                $opening['received'] += $amount;
                continue;
            }

            $date = $block['date']?->lte(Carbon::today()) ? $block['date'] : null;

            $lines[] = [
                'row'               => $index + 1,
                'tab'               => 'fund',
                'date'              => $date?->toDateString(),
                'amount'            => $amount,
                'type'              => $this->isRefund($block['description']) ? AgentPaymentTypeEnum::SUPPLIER_REFUND : AgentPaymentTypeEnum::TRANSFER_RECEIVED,
                'purchase_order_id' => null,
                'supplier_id'       => null,
                'reference'         => $block['ref'],
                'notes'             => $block['description'] ?: null,
                'review_reason'     => $date ? null : ImportAgentLedgerExcel::DATE_NOT_SET,
                'data'              => array_filter(['source' => ImportAgentLedgerExcel::SOURCE, 'sheet' => self::SHEET, 'tab' => 'fund', 'row' => $index + 1, 'description' => $block['description']]),
            ];
        }

        return $lines;
    }

    /**
     * @param  list<list<string>>  $detail
     * @param  array{received: float, paid: float}  $opening
     * @param  array{received: float, paid: float}  $sheet
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function detailLines(Agent $agent, Organisation $client, array $detail, Carbon $from, array &$opening, array &$sheet): array
    {
        $today          = Carbon::today();
        $lines          = [];
        $lastDate       = null;
        $skippedNotPaid = 0;

        for ($index = self::DETAIL_FIRST_ROW - 1; $index < count($detail); $index++) {
            $row   = $detail[$index];
            $value = $this->amount($row[5] ?? '');
            $paid  = $this->amount($row[6] ?? '');
            if (!$value && !$paid) {
                continue;
            }

            $orderDate = $this->date($row[1] ?? '');
            $paidDate  = $this->date($row[8] ?? '');
            $dateInSheet = $paidDate ?? $orderDate;
            $lastDate  = $dateInSheet && $dateInSheet->lte($today) ? $dateInSheet : $lastDate;
            $matchingOn = ($dateInSheet && $dateInSheet->lte($today) ? $dateInSheet : null) ?? $lastDate ?? $from->copy()->subDay();

            $sheet['paid'] += $paid;

            if ($matchingOn->lt($from)) {
                if ($paid) {
                    $opening['paid'] += $paid;
                } else {
                    $skippedNotPaid++;
                }
                continue;
            }

            $category    = strtoupper(trim($row[9] ?? ''));
            $origin      = $this->clean($row[3] ?? '');
            $description = $this->clean($row[4] ?? '');
            $notPaidYet  = !$paid;
            $balance     = $this->amount($row[7] ?? '');
            $date        = !$notPaidYet && $dateInSheet?->lte($today) ? $dateInSheet : null;

            $line = [
                'row'               => $index + 1,
                'tab'               => 'detail',
                'date'              => $date?->toDateString(),
                'amount'            => $paid ?: $value,
                'type'              => null,
                'purchase_order_id' => null,
                'supplier_id'       => null,
                'reference'         => trim($row[0] ?? '') ?: null,
                'notes'             => implode(' · ', array_filter([$origin, $description, $paid && $balance > 0 ? 'Rp '.number_format($balance, 0, ',', '.').' still to pay' : null])),
                'review_reason'     => $notPaidYet ? self::NOT_PAID_YET : ($date ? null : ImportAgentLedgerExcel::DATE_NOT_SET),
                'data'              => array_filter([
                    'source'          => ImportAgentLedgerExcel::SOURCE,
                    'sheet'           => self::SHEET,
                    'tab'             => 'detail',
                    'row'             => $index + 1,
                    'category'        => $category,
                    'origin'          => $origin,
                    'description'     => $description,
                    'value'           => $value,
                    'still_to_pay'    => $balance > 0 ? $balance : null,
                    'order_date'      => $orderDate?->toDateString(),
                    'paid_date'       => $paidDate?->toDateString(),
                    AgentPayment::NOT_PAID_YET => $notPaidYet,
                    'container'       => $this->containerNumber($description),
                ]),
            ];

            $orderNumber = $this->orderNumber($description) ?? $this->orderNumber($origin);
            if ($category === 'C' || ($category === '' && $orderNumber !== null)) {
                $line['type'] = AgentPaymentTypeEnum::SUPPLIER_PAYMENT;
                [$purchaseOrder, $candidates, $linkedBy] = $this->purchaseOrder($agent, $client, $orderNumber, $description, $matchingOn);
                $line['purchase_order_id'] = $purchaseOrder['id'] ?? null;
                $line['supplier_id']       = $purchaseOrder['supplier_id'] ?? null;
                $line['data']['po']        = $orderNumber;
                if ($purchaseOrder) {
                    $line['data']['linked_by'] = $linkedBy;
                    if ($linkedBy === 'code') {
                        $line['review_reason'] ??= self::TIED_BY_CODE;
                    }
                } else {
                    $line['review_reason'] ??= self::NOT_TIED_TO_ONE_ORDER;
                    if ($candidates) {
                        $line['data']['order_candidates'] = $candidates;
                    }
                }
            } else {
                $line['type'] = $this->expenseType($category, $description);
                if ($line['type'] === AgentPaymentTypeEnum::OTHER_EXPENSE && !in_array($category, ['A', 'E', '1'], true)) {
                    $line['review_reason'] ??= self::EXPENSE_TYPE_UNCLEAR;
                }
            }

            $lines[] = $line;
        }

        return [$lines, $skippedNotPaid];
    }

    /**
     * Category A is the agent's own running costs, E its equipment, and 1 the sheet's old mark for both: an other
     * expense. B is what the goods and the container need, told apart by the words of the row; D is the quality
     * control or the commission on a container.
     */
    private function expenseType(string $category, string $description): AgentPaymentTypeEnum
    {
        if (in_array($category, ['A', 'E', '1'], true)) {
            return AgentPaymentTypeEnum::OTHER_EXPENSE;
        }

        $description = strtoupper($description);

        if ($category === 'D') {
            return match (true) {
                (bool) preg_match('/QUALITY CONTROL|INSPECT|\bQC\b/', $description) => AgentPaymentTypeEnum::INSPECTION,
                (bool) preg_match('/COMM?ISS?ION|\bFEE\b|HONORER/', $description)   => AgentPaymentTypeEnum::AGENT_FEE,
                default                                                             => AgentPaymentTypeEnum::OTHER_EXPENSE,
            };
        }

        return match (true) {
            (bool) preg_match('/TRUCK|SHIPPING COST|TRANS?PORT|TRANPSORT/', $description)                          => AgentPaymentTypeEnum::INLAND_CHARGE,
            (bool) preg_match('/SUPER ?DRY|TOP DRY|SILICA|DEHUMIDIFIER|FUMIGATION|ISPM/', $description)              => AgentPaymentTypeEnum::CONTAINER_SUPPLIES,
            (bool) preg_match('/COST STUFFING|BL FEE|DOCUMENT EXPORT|CURRIR|COURIER/', $description)                 => AgentPaymentTypeEnum::CONTAINER_LOADING,
            (bool) preg_match('/ENGRAVING|STAMP/', $description)                                                     => AgentPaymentTypeEnum::MOULD_OR_LOGO,
            (bool) preg_match('/\bBOX|PAPERGRASS|DUCT TAPE|WHITE PAPER|SINGLE FACE|LABEL|RIBBON|PACKING|PACKAGING|\bBAG\b/', $description) => AgentPaymentTypeEnum::PACKAGING,
            default                                                                                                  => AgentPaymentTypeEnum::OTHER_EXPENSE,
        };
    }

    private function isRefund(string $description): bool
    {
        return (bool) preg_match('/CASH ?BACK|CASBACK|CONFENSA|COMPENSA|BACK MONEY|DISCOUNT|RETUR/i', $description);
    }

    private function orderNumber(string $text): ?int
    {
        return preg_match('/\bP[O0]\s*-?\s*0*(\d{1,3})\b/i', $text, $matches) ? (int) $matches[1] : null;
    }

    private function containerNumber(string $description): ?string
    {
        return preg_match('/NO\s*CONT\s*:?\s*([A-Z]{4}\d{6,7})/i', $description, $matches) ? strtoupper($matches[1]) : null;
    }

    /**
     * The order number in the sheet is shared by the orders of every supplier of that round (AWIndo-240-UK,
     * BB-AWIndo-240-UK, NIKAYU-AWIndo-240-UK…): the one of them whose lines carry the row's product codes is the order.
     * A number with a single order is that order. Cancelled orders only count when nothing else carries the number.
     * Lines are often moved later to the order of the container or of a production run (KLamp-AWIndo-Production 14.09),
     * so when the number finds none, the one order from half a year before to three months after the payment whose
     * lines carry the codes stands in, flagged for the agent to check.
     *
     * @return array{0: array{id: int, supplier_id: int|null}|null, 1: list<string>, 2: string|null}
     */
    private function purchaseOrder(Agent $agent, Organisation $client, ?int $orderNumber, string $description, Carbon $paidOn): array
    {
        $codes      = $this->productCodes($description);
        $references = [];

        if ($orderNumber !== null) {
            $candidates = $this->purchaseOrdersWithNumber($agent, $client, $orderNumber);
            $live       = array_values(array_filter($candidates, fn (array $order) => $order['state'] !== PurchaseOrderStateEnum::CANCELLED));
            $candidates = $live ?: $candidates;

            if (count($candidates) === 1) {
                return [$candidates[0], [], 'number'];
            }

            $withCodes = array_values(array_filter($candidates, fn (array $order) => array_intersect($codes, $order['codes']) !== []));
            if (count($withCodes) === 1) {
                return [$withCodes[0], [], 'number_and_code'];
            }

            $references = array_map(fn (array $order) => $order['reference'], $withCodes ?: $candidates);
        }

        $withCodes = $this->purchaseOrdersWithCodes($agent, $client, $codes, $paidOn);
        if (count($withCodes) === 1) {
            return [$withCodes[0], [], 'code'];
        }

        return [null, array_slice(array_values(array_unique(array_merge(array_map(fn (array $order) => $order['reference'], $withCodes), $references))), 0, 10), null];
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{id: int, reference: string, supplier_id: int|null}>
     */
    private function purchaseOrdersWithCodes(Agent $agent, Organisation $client, array $codes, Carbon $paidOn): array
    {
        if ($codes === []) {
            return [];
        }

        return PurchaseOrder::where('organisation_id', $client->id)
            ->where('agent_id', $agent->id)
            ->where('state', '!=', PurchaseOrderStateEnum::CANCELLED)
            ->whereBetween('date', [$paidOn->copy()->subDays(180), $paidOn->copy()->addDays(90)->endOfDay()])
            ->whereHas('purchaseOrderTransactions.orgStock', fn ($query) => $query->whereIn(DB::raw("upper(regexp_replace(code, '-0*([0-9]+)', '-\\1'))"), $codes))
            ->limit(3)
            ->get(['id', 'reference', 'supplier_id'])
            ->map(fn (PurchaseOrder $purchaseOrder) => ['id' => $purchaseOrder->id, 'reference' => $purchaseOrder->reference, 'supplier_id' => $purchaseOrder->supplier_id])
            ->all();
    }

    /**
     * @return list<array{id: int, reference: string, state: PurchaseOrderStateEnum, supplier_id: int|null, codes: list<string>}>
     */
    private function purchaseOrdersWithNumber(Agent $agent, Organisation $client, int $orderNumber): array
    {
        return $this->purchaseOrdersByNumber[$orderNumber] ??= PurchaseOrder::where('organisation_id', $client->id)
            ->where('agent_id', $agent->id)
            ->where('reference', '~*', 'awindo-?(po-?)?0*'.$orderNumber.'([^0-9]|$)')
            ->with('purchaseOrderTransactions.orgStock:id,code')
            ->get(['id', 'reference', 'state', 'supplier_id'])
            ->map(fn (PurchaseOrder $purchaseOrder) => [
                'id'          => $purchaseOrder->id,
                'reference'   => $purchaseOrder->reference,
                'state'       => $purchaseOrder->state,
                'supplier_id' => $purchaseOrder->supplier_id,
                'codes'       => $purchaseOrder->purchaseOrderTransactions
                    ->map(fn ($transaction) => $transaction->orgStock?->code ? $this->normalisedCode($transaction->orgStock->code) : null)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    /**
     * Product codes as the sheet writes them: "TEAKB-26/27/28", "NCL-01=810U,02=840U", "BDC -14", each the family and
     * its number, so "MacP-01" and "MACP-1" are the same code.
     *
     * @return list<string>
     */
    private function productCodes(string $description): array
    {
        $text  = preg_replace('/\s*-+\s*/', '-', strtoupper($description));
        $codes = [];

        preg_match_all('/\b([A-Z]{2,8})-(\d{1,3})/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            $family = $match[1][0];
            if ($family === 'PO') {
                continue;
            }
            $codes[] = $family.'-'.(int) $match[2][0];

            $tail = substr($text, $match[0][1] + strlen($match[0][0]), 120);
            $tail = preg_split('/\b[A-Z]{2,}-/', $tail)[0];
            preg_match_all('/[\/,]\s*(\d{1,3})\b/', $tail, $numbers);
            foreach ($numbers[1] as $number) {
                $codes[] = $family.'-'.(int) $number;
            }
        }

        return array_values(array_unique($codes));
    }

    private function normalisedCode(string $code): ?string
    {
        return preg_match('/^([A-Z]+)-0*(\d+)/', strtoupper($code), $matches) ? $matches[1].'-'.(int) $matches[2] : null;
    }

    /**
     * A line the agent already wrote by hand (same money, same direction, within a month) comes in flagged, so the
     * agent removes one of the two instead of paying it twice. Each hand-written line answers for one imported line, the
     * one nearest in date: the same salary or fee comes back every month. Lines without a date are matched last.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function flagRecordedByHand(Agent $agent, Organisation $client, array $lines): array
    {
        /** @var Collection<int, AgentPayment> $byHand */
        $byHand = AgentPayment::where('agent_id', $agent->id)
            ->where('organisation_id', $client->id)
            ->where(fn ($query) => $query->whereNull('data->source')->orWhere('data->source', '!=', ImportAgentLedgerExcel::SOURCE))
            ->get(['id', 'type', 'date', 'amount']);

        $pairs = [];
        foreach ($lines as $key => $line) {
            if ($line['data']['opening'] ?? false) {
                continue;
            }

            foreach ($byHand as $entry) {
                if (abs((float) $entry->amount - $line['amount']) >= 0.01 || $entry->type->isMoneyIn() !== $line['type']->isMoneyIn()) {
                    continue;
                }

                $daysApart = $line['date'] && $entry->date ? (int) $entry->date->diffInDays(Carbon::parse($line['date']), true) : null;
                if ($daysApart === null || $daysApart <= self::RECORDED_BY_HAND_DAYS) {
                    $pairs[] = ['days_apart' => $daysApart ?? PHP_INT_MAX, 'line' => $key, 'entry' => $entry->id];
                }
            }
        }
        usort($pairs, fn (array $a, array $b) => [$a['days_apart'], $a['line'], $a['entry']] <=> [$b['days_apart'], $b['line'], $b['entry']]);

        $matched = [];
        foreach ($pairs as $pair) {
            if (isset($matched[$pair['line']]) || in_array($pair['entry'], $matched, true)) {
                continue;
            }

            $matched[$pair['line']]                      = $pair['entry'];
            $lines[$pair['line']]['review_reason']       = self::MAYBE_RECORDED_BY_HAND;
            $lines[$pair['line']]['data']['same_as_line'] = $pair['entry'];
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  Builder<AgentPayment>  $imported
     */
    private function apply(Agent $agent, Organisation $client, array $lines, Builder $imported): void
    {
        $paidDatesBefore = SyncPurchaseOrderPaidFromAgentLedger::ledgerDatesFor(array_merge(
            $imported->clone()->whereNull('deleted_at')->whereNotNull('purchase_order_id')->distinct()->pluck('purchase_order_id')->all(),
            array_column($lines, 'purchase_order_id')
        ));

        DB::transaction(function () use ($agent, $client, $lines, $imported) {
            $imported->clone()->whereNull('deleted_at')->update(['deleted_at' => now(), 'data->replaced_at' => now()->toDateTimeString()]);

            foreach ($lines as $line) {
                AgentPayment::create([
                    'group_id'          => $agent->group_id,
                    'agent_id'          => $agent->id,
                    'organisation_id'   => $client->id,
                    'type'              => $line['type'],
                    'date'              => $line['date'],
                    'amount'            => round($line['amount'], 2),
                    'currency_id'       => $agent->organisation->currency_id,
                    'purchase_order_id' => $line['purchase_order_id'],
                    'supplier_id'       => $line['supplier_id'],
                    'reference'         => $line['reference'] ? mb_substr($line['reference'], 0, 255) : null,
                    'notes'             => $line['notes'] ? mb_substr($line['notes'], 0, 2000) : null,
                    'needs_review'      => $line['review_reason'] !== null,
                    'review_reason'     => $line['review_reason'],
                    'data'              => $line['data'],
                ]);
            }
        });

        SyncPurchaseOrderPaidFromAgentLedger::runForOrders($paidDatesBefore);
    }

    /**
     * @return array<string, mixed>
     */
    private function openingLine(AgentPaymentTypeEnum $type, float $amount, Carbon $from): array
    {
        return [
            'row'               => null,
            'tab'               => null,
            'date'              => $from->copy()->subDay()->toDateString(),
            'amount'            => round($amount, 2),
            'type'              => $type,
            'purchase_order_id' => null,
            'supplier_id'       => null,
            'reference'         => null,
            'notes'             => $type->isMoneyIn()
                ? "Received before {$from->toDateString()}, from the balance sheet (Fund)"
                : "Paid out before {$from->toDateString()}, from the balance sheet (Detail)",
            'review_reason'     => null,
            'data'              => ['source' => ImportAgentLedgerExcel::SOURCE, 'sheet' => self::SHEET, 'opening' => true],
        ];
    }

    /**
     * @param  list<list<string>>  $detail
     * @param  list<list<string>>  $fund
     *
     * @throws Exception
     */
    private function checkHeaders(array $detail, array $fund): void
    {
        if (!str_starts_with(strtoupper(trim($detail[5][0] ?? '')), 'REF') || strtoupper(trim($detail[5][4] ?? '')) !== 'DETAIL') {
            throw new Exception('The Detail file does not look like the Detail tab: row 6 should read Ref No., …, Detail');
        }
        if (!str_starts_with(strtoupper(trim($fund[4][0] ?? '')), 'REF') || !str_contains(strtoupper($fund[4][4] ?? ''), 'TOTAL')) {
            throw new Exception('The Fund file does not look like the Fund tab: row 5 should read Ref No., Transfer, …, Total received Rp');
        }
    }

    /**
     * @return list<list<string>>
     *
     * @throws Exception
     */
    private function readCsv(string $path): array
    {
        $handle = @fopen($path, 'r');
        if (!$handle) {
            throw new Exception("Can not open $path");
        }

        $rows = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $rows[] = array_map(fn ($cell) => (string) $cell, $row);
        }
        fclose($handle);

        return $rows;
    }

    private function amount(string $value): float
    {
        $value = str_replace(['Rp', ',', ' ', "\u{00A0}"], '', $value);

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function clean(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    /**
     * The sheet writes dates by hand in many ways ("19/10/26", "14 Dec 26", "04 Sept 26", "09 July 2026",
     * "06-Jul-26"). A date that does not exist ("20/20/26") is no date, never rolled over into another month.
     */
    private function date(string $value): ?Carbon
    {
        $value = $this->clean($value);
        if ($value === '') {
            return null;
        }

        $value = preg_replace_callback('/[A-Za-z]+/', function (array $matches) {
            $word = strtolower($matches[0]);
            foreach (['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'] as $month) {
                if (str_starts_with($word, $month)) {
                    return ucfirst($month);
                }
            }

            return $matches[0];
        }, $value);

        foreach (['d/m/y', 'd/m/Y', 'j M y', 'j M Y', 'j-M-y', 'j-M-Y'] as $format) {
            $date = DateTime::createFromFormat('!'.$format, $value);
            if ($date && DateTime::getLastErrors() === false && $date->format('Y') >= 2000) {
                return Carbon::instance($date)->startOfDay();
            }
        }

        return null;
    }

    private function dateInText(string $value): ?Carbon
    {
        return preg_match('/(\d{1,2})\s+([A-Za-z]{3,})\s+(\d{4})/', $value, $matches) ? $this->date("$matches[1] $matches[2] $matches[3]") : null;
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $agent  = Agent::where('slug', $command->argument('agent'))->firstOrFail();
        $client = Organisation::where('slug', $command->argument('client'))->firstOrFail();
        $apply  = (bool) $command->option('apply');

        try {
            $result = $this->handle($agent, $client, $command->argument('detail'), $command->argument('fund'), Carbon::parse($command->option('from')), $apply, (bool) $command->option('replace'));
        } catch (Exception $exception) {
            $command->error($exception->getMessage());

            return 1;
        }

        $lines  = collect($result['lines']);
        $review = $lines->whereNotNull('review_reason');
        $money  = fn (float $amount) => number_format($amount, 0, ',', '.');

        $command->info(($apply ? 'Imported' : 'Dry run, nothing saved').": $client->code with $agent->code, from ".$command->option('from'));
        $command->line('Before the cut-off: received '.$money($result['opening']['received']).', paid '.$money($result['opening']['paid']).' (two opening lines), '.$result['skipped_not_paid'].' unpaid row(s) left out');
        $command->table(['Type', 'Lines', 'Amount'], $lines->groupBy(fn (array $line) => $line['type']->value)
            ->map(fn ($group, $type) => [$type, $group->count(), $money($group->sum('amount'))])->values()->all());
        $supplierPayments = $lines->filter(fn (array $line) => $line['type'] === AgentPaymentTypeEnum::SUPPLIER_PAYMENT);
        $command->line('Supplier payments tied to an order: '.$supplierPayments->whereNotNull('purchase_order_id')->count().' of '.$supplierPayments->count());
        $command->line('Ledger: received '.$money($result['received']).', paid out '.$money($result['paid']).', balance '.$money($result['balance']));
        $command->line('Sheet:  received '.$money($result['sheet']['received']).', paid out '.$money($result['sheet']['paid']).', balance '.$money($result['sheet']['balance'])
            .($result['not_paid_yet'] ? ' (left out of the balance: '.$money($result['not_paid_yet']).' not paid yet)' : ''));
        $command->line('For the agent to review: '.$review->count());
        $command->table(['Tab', 'Row', 'Date', 'Type', 'Amount', 'Notes', 'Reason'], $review->map(fn (array $line) => [
            $line['tab'], $line['row'], $line['date'], $line['type']->value, $money($line['amount']), mb_strimwidth($line['notes'] ?? '', 0, 60, '…'),
            str_replace(':line', (string) ($line['data']['same_as_line'] ?? ''), $line['review_reason']).(isset($line['data']['order_candidates']) ? ' ('.implode(', ', array_slice($line['data']['order_candidates'], 0, 3)).')' : ''),
        ])->values()->all());

        if ($command->getOutput()->isVerbose()) {
            $command->table(['Tab', 'Row', 'Date', 'Type', 'Amount', 'Order', 'Notes'], $lines->map(fn (array $line) => [
                $line['tab'], $line['row'], $line['date'], $line['type']->value, $money($line['amount']), $line['purchase_order_id'], mb_strimwidth($line['notes'] ?? '', 0, 70, '…'),
            ])->values()->all());
        }

        return 0;
    }
}
