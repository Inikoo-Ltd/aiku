<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Payment\CheckoutCom;

use App\Actions\Accounting\BankTransaction\ReconcileCheckoutPayouts;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Models\Accounting\CheckoutFinancialAction;
use App\Models\Accounting\Payment;
use App\Models\Accounting\PaymentAccount;
use App\Models\Helpers\Currency;
use App\Models\SysAdmin\Organisation;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Sentry;
use Throwable;

/**
 * Keeps Checkout.com's own ledger: every day Checkout files a Financial Actions report with each capture, refund,
 * chargeback, fee and payout of the day before, and this reads it into checkout_financial_actions, one row per action.
 * A day is read once (its report id is kept) unless --force; reading it again replaces the day. Nothing is paid or
 * booked: the rows say what Checkout did and kept, payment by payment. An action is tied to the payment in aiku
 * whose reference is its pay_ id, or its own action id: a later charge on a saved card is recorded under that one.
 * Money in that had no payment in aiku is looked up again on every run for 30 days, so it stops showing as missing
 * once the payment is recorded.
 */
class SyncCheckoutComFinancialActions
{
    use AsAction;

    public string $commandSignature = 'checkout:financial-actions {--from= : first day to read, default 3 days ago} {--to= : last day to read, default today} {--force : read again the days already kept}';

    /**
     * @return array<string, int>
     */
    public function handle(Organisation $organisation, string $publicKey, string $secretKey, Carbon $from, Carbon $to, bool $force = false): array
    {
        $reconciler = ReconcileCheckoutPayouts::make();
        $counts     = ['days read' => 0, 'days already kept' => 0, 'actions' => 0];

        foreach ($reconciler->reports($publicKey, $secretKey, $from->copy()->startOfDay(), $to->copy()->addDays(2)) as $report) {
            $day = substr((string) ($report['from'] ?? ''), 0, 10);
            if (($report['type'] ?? null) !== 'FinancialActions' || $day < $from->toDateString() || $day > $to->toDateString()
                || Carbon::parse($report['from'])->diffInHours(Carbon::parse($report['to'] ?? $report['from'])) > 25) {
                continue;
            }
            if (!$force && CheckoutFinancialAction::where('report_id', $report['id'])->exists()) {
                $counts['days already kept']++;
                continue;
            }

            $csvs = collect($report['files'] ?? [])
                ->filter(fn ($file) => strcasecmp((string) ($file['format'] ?? ''), 'CSV') === 0)
                ->map(fn ($file) => $reconciler->payoutReportCsv($publicKey, $secretKey, $report['id'], $file['id']))
                ->all();
            $actions = $this->parse($csvs);

            $entityId = (string) ($report['account']['entity_id'] ?? '');
            if ($entityId === '') {
                throw new RuntimeException("Financial actions report {$report['id']} names no entity");
            }
            $currencyIds = Currency::whereIn('code', array_unique(array_column($actions, 'currency')))->pluck('id', 'code');
            $unknown     = array_diff(array_unique(array_column($actions, 'currency')), $currencyIds->keys()->all());
            if ($unknown) {
                throw new RuntimeException('Unknown currency: '.implode(', ', $unknown));
            }
            $paymentIds = $this->paymentIds($actions);

            $now  = now();
            $rows = array_map(fn (array $action) => [
                'group_id'            => $organisation->group_id,
                'organisation_id'     => $organisation->id,
                'entity_id'           => $entityId,
                'report_id'           => $report['id'],
                'report_date'         => $day,
                'action_id'           => $action['action_id'],
                'action_type'         => $action['action_type'],
                'payment_reference'   => $action['payment_reference'],
                'payment_id'          => $paymentIds[$action['action_id']] ?? $paymentIds[$action['payment_reference']] ?? null,
                'payout_id'           => $action['payout_id'],
                'reference'           => $action['reference'],
                'processed_at'        => $action['processed_at'],
                'currency_id'         => $currencyIds[$action['currency']],
                'amount'              => $action['amount'],
                'fee_amount'          => $action['fee_amount'],
                'processing_currency' => $action['processing_currency'],
                'processing_amount'   => $action['processing_amount'],
                'breakdown'           => json_encode($action['breakdown']),
                'created_at'          => $now,
                'updated_at'          => $now,
            ], $actions);

            DB::transaction(function () use ($entityId, $day, $rows) {
                CheckoutFinancialAction::where('entity_id', $entityId)->where('report_date', $day)->delete();
                foreach (array_chunk($rows, 500) as $chunk) {
                    CheckoutFinancialAction::insert($chunk);
                }
            });

            $counts['days read']++;
            $counts['actions'] += count($rows);
        }

        $notInAiku = CheckoutFinancialAction::where('organisation_id', $organisation->id)
            ->whereNull('payment_id')
            ->where('amount', '>', 0)
            ->where('report_date', '>=', $from->copy()->subDays(30)->toDateString())
            ->get(['id', 'action_id', 'payment_reference']);
        $paymentIds = $this->paymentIds($notInAiku->toArray());
        foreach ($notInAiku as $action) {
            $paymentId = $paymentIds[$action->action_id] ?? $paymentIds[$action->payment_reference] ?? null;
            if ($paymentId) {
                $action->update(['payment_id' => $paymentId]);
            }
        }

        return $counts;
    }

    /**
     * The payments in aiku of these actions, by the reference they are recorded under.
     *
     * @param list<array{action_id: string, payment_reference: string|null}> $actions
     *
     * @return Collection<string, int>
     */
    private function paymentIds(array $actions): Collection
    {
        return collect($actions)->flatMap(fn (array $action) => [$action['payment_reference'], $action['action_id']])->filter()->unique()->chunk(1000)
            ->flatMap(fn ($references) => Payment::whereIn('reference', $references)
                ->where('type', PaymentTypeEnum::PAYMENT)
                ->whereHas('paymentAccount', fn ($query) => $query->where('type', PaymentAccountTypeEnum::CHECKOUT))
                ->pluck('id', 'reference'));
    }

    /**
     * The report has one row per breakdown of an action; a breakdown whose name ends in Fee (or Fee Tax) is what
     * Checkout kept, anything else is the money itself. A payout names its 12 character payout id as its reference,
     * and the fee Checkout takes for it is an action of its own sharing the payout's pay_ id.
     *
     * @param list<string> $csvs the files of one report
     *
     * @return list<array{action_id: string, action_type: string, payment_reference: string|null, payout_id: string|null, reference: string|null, processed_at: string|null, currency: string, amount: float, fee_amount: float, processing_currency: string|null, processing_amount: float, breakdown: array<string, float>}>
     */
    public function parse(array $csvs): array
    {
        $actions = [];
        foreach ($csvs as $csv) {
            $rows   = array_map(fn (string $row) => str_getcsv($row, ',', '"', ''), preg_split('/\r\n|\n|\r/', trim($csv)));
            $header = array_map('trim', array_shift($rows) ?? []);
            if (array_diff(['Action ID', 'Action Type', 'Breakdown Type', 'Holding Currency', 'Holding Currency Amount'], $header)) {
                throw new RuntimeException('Not a financial actions report');
            }
            foreach ($rows as $row) {
                if (count($row) !== count($header)) {
                    continue;
                }
                $line     = array_map('trim', array_combine($header, $row));
                $actionId = $line['Action ID'];
                $actions[$actionId] ??= [
                    'action_id'           => $actionId,
                    'action_type'         => $line['Action Type'],
                    'payment_reference'   => ($line['Payment ID'] ?? '') ?: null,
                    'payout_id'           => ($line['Payout ID'] ?? '') ?: null,
                    'reference'           => null,
                    'processed_at'        => null,
                    'currency'            => $line['Holding Currency'],
                    'amount'              => 0.0,
                    'fee_amount'          => 0.0,
                    'processing_currency' => ($line['Processing Currency'] ?? '') ?: null,
                    'processing_amount'   => 0.0,
                    'breakdown'           => [],
                ];
                $action    = &$actions[$actionId];
                $breakdown = $line['Breakdown Type'];
                $amount    = (float) $line['Holding Currency Amount'];
                if (preg_match('/fee( tax)?$/i', $breakdown)) {
                    $action['fee_amount'] += $amount;
                } else {
                    $action['amount']            += $amount;
                    $action['processing_amount'] += (float) ($line['Processing Currency Amount'] ?? $amount);
                }
                $action['breakdown'][$breakdown] = round(($action['breakdown'][$breakdown] ?? 0) + $amount, 8);
                $action['reference']             ??= ($line['Reference'] ?? '') ?: null;
                $processedOn                     = ($line['Processed On'] ?? '') ?: null;
                if ($processedOn && ($action['processed_at'] === null || $processedOn < $action['processed_at'])) {
                    $action['processed_at'] = $processedOn;
                }
                unset($action);
            }
        }

        $payoutIds = [];
        foreach ($actions as $action) {
            if ($action['action_type'] === 'Merchant Payout' && preg_match('/^[0-9A-Z]{12}$/i', (string) $action['reference'])) {
                $payoutIds[$action['payment_reference']] = strtoupper($action['reference']);
            }
        }

        return array_values(array_map(function (array $action) use ($payoutIds) {
            if ($action['action_type'] === 'Merchant Payout') {
                $action['payout_id'] ??= $payoutIds[$action['payment_reference']] ?? null;
            }
            foreach (['amount', 'fee_amount', 'processing_amount'] as $field) {
                $action[$field] = round($action[$field], 8);
            }

            return $action;
        }, $actions));
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $from = $command->option('from') ? Carbon::parse($command->option('from'))->startOfDay() : now()->subDays(3)->startOfDay();
        $to   = $command->option('to') ? Carbon::parse($command->option('to'))->startOfDay() : now()->startOfDay();

        $failed = false;
        $asked  = [];
        $organisations = Organisation::whereIn('id', PaymentAccount::where('type', PaymentAccountTypeEnum::CHECKOUT)->select('organisation_id'))->orderBy('id')->get();
        foreach ($organisations as $organisation) {
            foreach (ReconcileCheckoutPayouts::make()->credentials($organisation->id) as [$publicKey, $secretKey]) {
                // shortcut: a Checkout entity shared by two organisations is kept under the first one, add an entity to organisation map if they must be told apart
                if (isset($asked[$secretKey])) {
                    continue;
                }
                $asked[$secretKey] = true;
                try {
                    foreach ($this->handle($organisation, $publicKey, $secretKey, $from, $to, (bool) $command->option('force')) as $outcome => $count) {
                        $command->info("$organisation->slug: $outcome: $count");
                    }
                } catch (Throwable $exception) {
                    Sentry::captureException($exception);
                    $command->error("$organisation->slug: ".mb_substr($exception->getMessage(), 0, 300));
                    $failed = true;
                }
            }
        }

        return $failed ? 1 : 0;
    }
}
