<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 11 Nov 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\BankConnection\Wise;

use App\Actions\Accounting\BankTransaction\MatchBankTransactions;
use App\Enums\Accounting\BankTransaction\BankTransactionDirectionEnum;
use App\Enums\Accounting\BankTransaction\BankTransactionMatchStateEnum;
use App\Enums\Accounting\BankTransaction\BankTransactionStatusEnum;
use App\Models\Accounting\BankBalance;
use App\Models\Accounting\BankConnection;
use App\Models\Accounting\BankTransaction;
use App\Models\Helpers\Currency;
use App\Models\SupplyChain\AgentPayment;
use App\Actions\SupplyChain\DepositRequest\MatchAgentMoneyTransfers;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;

/**
 * Mirrors a Wise business profile into bank_transactions. Wise only lets a personal token read the activity
 * feed (balance statements need SCA, which Wise no longer accepts by signature), so each activity becomes the
 * line(s) it moved on our balances, and transfers are enriched with their payment reference.
 *
 * Amounts on our side: incoming is primaryAmount (credited after Wise's fee); outgoing is secondaryAmount when
 * present (debited, fee included, in our currency) else primaryAmount; a conversion between our own balances
 * ("To USD") is two lines, secondaryAmount out of the source balance and primaryAmount into the target one.
 */
class SyncWiseBankConnection
{
    use AsAction;
    use WithWiseApi;

    private const string CONVERSION_CREDIT_SUFFIX = '#in';

    private const string JAR = 'jar';

    private const string SPLIT_SUFFIX = '#split';

    private const float CARD_FX_MARKUP = 0.0035;

    private const string TRANSFER_PREFIX = 'transfer:';

    private const int PARSER_VERSION = 4;

    /** @var array<string, int|null> */
    private array $currencyIds = [];

    /** @var array<string, Carbon>|null */
    private ?array $balanceOpenedAt = null;

    /**
     * Wise filters since/until on updatedOn, so an incremental run also picks up older lines whose status changed.
     *
     * @return array{synced: int, skipped: int, skipped_examples: list<string>}
     */
    public function handle(BankConnection $bankConnection, bool $full = false): array
    {
        $since = ($full || !$bankConnection->last_synced_at)
            ? null
            : $bankConnection->last_synced_at->copy()->subDay()->utc()->format('Y-m-d\TH:i:s.v\Z');

        $synced          = 0;
        $skipped         = 0;
        $skippedExamples = [];
        $cursor          = null;
        $splitPayments   = [];

        $upsert = function (array $activities) use ($bankConnection, &$synced, &$skipped, &$skippedExamples): void {
            $ids      = array_column($activities, 'id');
            $existing = BankTransaction::where('bank_connection_id', $bankConnection->id)
                ->whereIn('provider_transaction_id', array_merge($ids, array_map(fn ($id) => $id.self::CONVERSION_CREDIT_SUFFIX, $ids)))
                ->get()
                ->keyBy('provider_transaction_id');

            foreach ($activities as $activity) {
                $result = $this->upsertActivity($bankConnection, $activity, $existing);
                if (is_string($result)) {
                    $skipped++;
                    if (count($skippedExamples) < 20) {
                        $skippedExamples[] = $activity['id'].': '.$result;
                    }
                } elseif ($result) {
                    $synced++;
                }
            }
        };

        do {
            $page       = $this->wiseGet($bankConnection->credentials, "/v1/profiles/$bankConnection->external_id/activities", array_filter(['size' => 100, 'since' => $since, 'nextCursor' => $cursor]));
            $activities = $page['activities'] ?? [];

            [$split, $plain] = collect($activities)->partition(fn (array $activity) => self::isSplitCardPayment($activity));
            $splitPayments   = array_merge($splitPayments, $split->values()->all());
            $upsert($plain->values()->all());

            $cursor = $page['cursor'] ?? null;
        } while ($cursor && $activities);

        $upsert(array_reverse($splitPayments));

        $synced += $this->addTransfersMissingFromFeed($bankConnection, $full ? null : $bankConnection->last_synced_at);

        return ['synced' => $synced, 'skipped' => $skipped, 'skipped_examples' => $skippedExamples];
    }

    /**
     * Wise's activity feed leaves out some sent transfers (INI-241: a 50,000 EUR one on SK), while the transfers list has
     * them. A sent transfer that no activity stands for becomes one outgoing line of what left our balance. Transfers to
     * one of our own accounts (the targets of money we received) are incoming and never added. The amount is sourceValue,
     * which leaves out a Wise fee (none on the same-currency sends seen so far).
     */
    private function addTransfersMissingFromFeed(BankConnection $bankConnection, ?Carbon $since): int
    {
        $transfers = [];
        $offset    = 0;
        do {
            $page = $this->wiseGet($bankConnection->credentials, '/v1/transfers', array_filter([
                'profile'          => $bankConnection->external_id,
                'status'           => 'outgoing_payment_sent',
                'createdDateStart' => $since?->copy()->subDays(30)->toDateString(),
                'limit'            => 200,
                'offset'           => $offset,
            ])) ?? [];
            $transfers = array_merge($transfers, $page);
            $offset    += 200;
        } while (count($page) === 200);

        $transfers = collect($transfers)->filter(fn ($transfer) => ($transfer['status'] ?? null) === 'outgoing_payment_sent')->keyBy(fn ($transfer) => (string)$transfer['id']);
        if ($transfers->isEmpty()) {
            return 0;
        }

        $inFeed = BankTransaction::where('bank_connection_id', $bankConnection->id)
            ->whereIn(DB::raw("data->'activity'->'resource'->>'id'"), $transfers->keys()->all())
            ->selectRaw("data->'activity'->'resource'->>'id' as resource_id")
            ->pluck('resource_id')
            ->all();
        $alreadyAdded = BankTransaction::where('bank_connection_id', $bankConnection->id)
            ->whereIn('provider_transaction_id', $transfers->keys()->map(fn ($id) => self::TRANSFER_PREFIX.$id)->all())
            ->pluck('provider_transaction_id')
            ->all();
        $ourAccounts = BankTransaction::where('bank_connection_id', $bankConnection->id)
            ->where('direction', BankTransactionDirectionEnum::IN)
            ->whereNotNull(DB::raw("data->'transfer'->>'targetAccount'"))
            ->selectRaw("distinct data->'transfer'->>'targetAccount' as target_account")
            ->pluck('target_account')
            ->all();

        $added = 0;
        foreach ($transfers->except($inFeed) as $id => $transfer) {
            if (in_array(self::TRANSFER_PREFIX.$id, $alreadyAdded)
                || in_array((string)($transfer['targetAccount'] ?? ''), $ourAccounts)
                || $this->sentBeforeBalanceExisted($bankConnection, ['' => [BankTransactionDirectionEnum::OUT, 0, $transfer['sourceCurrency']]], $transfer)) {
                continue;
            }
            $currencyId = $this->currencyIds[$transfer['sourceCurrency']] ??= Currency::where('code', $transfer['sourceCurrency'])->value('id');
            if (!$currencyId) {
                continue;
            }

            BankTransaction::create([
                'group_id'                => $bankConnection->group_id,
                'organisation_id'         => $bankConnection->organisation_id,
                'bank_connection_id'      => $bankConnection->id,
                'provider_transaction_id' => self::TRANSFER_PREFIX.$id,
                'provider_type'           => 'TRANSFER',
                'direction'               => BankTransactionDirectionEnum::OUT,
                'amount'                  => -round((float)$transfer['sourceValue'], 2),
                'currency_id'             => $currencyId,
                'status'                  => BankTransactionStatusEnum::BOOKED,
                'counterparty_name'       => $this->recipientName($bankConnection, $transfer['targetAccount'] ?? null),
                'reference'               => $this->plainText($transfer['reference'] ?? $transfer['details']['reference'] ?? null),
                'booked_at'               => Carbon::parse($transfer['created'], 'UTC'),
                'provider_updated_at'     => Carbon::parse($transfer['created'], 'UTC'),
                'data'                    => ['transfer' => $transfer, 'missing_from_feed' => true, 'parser_version' => self::PARSER_VERSION],
            ]);
            $added++;
        }

        return $added;
    }

    private function recipientName(BankConnection $bankConnection, int|string|null $accountId): ?string
    {
        if (!$accountId) {
            return null;
        }

        try {
            return $this->plainText($this->wiseGet($bankConnection->credentials, '/v1/accounts/'.$accountId)['accountHolderName'] ?? null);
        } catch (RequestException) {
            return null;
        }
    }

    /**
     * Before Wise had balances (and before a currency's balance was opened) a transfer was paid in from a bank, so it never
     * left a balance (INI-241: AW "Selling euros", 100,000 EUR in Jan 2015, the EUR balance opened Dec 2017).
     */
    private function sentBeforeBalanceExisted(BankConnection $bankConnection, array $legs, ?array $transfer): bool
    {
        if (!isset($transfer['created']) || count($legs) !== 1 || $legs[''][0] !== BankTransactionDirectionEnum::OUT) {
            return false;
        }

        $openedAt = $this->balanceOpenedAt($bankConnection)[$legs[''][2]] ?? null;

        return $openedAt && Carbon::parse($transfer['created'], 'UTC')->lt($openedAt);
    }

    /**
     * @return array<string, Carbon> earliest creation of each currency's balance; closed balances are not listed, so they get no rule
     */
    private function balanceOpenedAt(BankConnection $bankConnection): array
    {
        if ($this->balanceOpenedAt === null) {
            $this->balanceOpenedAt = [];
            try {
                $balances = $this->wiseGet($bankConnection->credentials, "/v4/profiles/$bankConnection->external_id/balances", ['types' => 'STANDARD,SAVINGS']) ?? [];
            } catch (RequestException) {
                $balances = [];
            }
            foreach ($balances as $balance) {
                if (!isset($balance['currency'], $balance['creationTime'])) {
                    continue;
                }
                $createdAt = Carbon::parse($balance['creationTime']);
                if (!isset($this->balanceOpenedAt[$balance['currency']]) || $createdAt->lt($this->balanceOpenedAt[$balance['currency']])) {
                    $this->balanceOpenedAt[$balance['currency']] = $createdAt;
                }
            }
        }

        return $this->balanceOpenedAt;
    }

    /**
     * @param \Illuminate\Support\Collection<string, BankTransaction> $existing
     *
     * @return bool|string true written, false unchanged, a string says why the activity was not understood
     */
    private function upsertActivity(BankConnection $bankConnection, array $activity, $existing): bool|string
    {
        $stored = $existing->get($activity['id']);
        if ($stored && ($stored->data['activity']['updatedOn'] ?? null) === $activity['updatedOn'] && ($stored->data['parser_version'] ?? null) === self::PARSER_VERSION) {
            return false;
        }

        $legs = $this->splitCardPaymentLegs($bankConnection, $activity) ?? $this->legs($activity);
        if (is_string($legs)) {
            return $legs;
        }

        $currencyIds = [];
        foreach ($legs as $suffix => [, , $currencyCode]) {
            $currencyIds[$suffix] = $this->currencyIds[$currencyCode] ??= Currency::where('code', $currencyCode)->value('id');
            if (!$currencyIds[$suffix]) {
                return 'unknown currency: '.$currencyCode;
            }
        }

        $transfer = $stored?->data['transfer'] ?? null;
        if (!$transfer && ($activity['resource']['type'] ?? null) === 'TRANSFER') {
            $transfer = $this->fetchTransfer($bankConnection, $activity['resource']['id']);
        }

        if ($this->sentBeforeBalanceExisted($bankConnection, $legs, $transfer)) {
            if (!$stored) {
                return false;
            }
            $legs = [];
        }

        DB::transaction(fn () => $this->writeLegs($bankConnection, $activity, $legs, $currencyIds, $transfer));

        return true;
    }

    private function writeLegs(BankConnection $bankConnection, array $activity, array $legs, array $currencyIds, ?array $transfer): void
    {
        BankTransaction::where('bank_connection_id', $bankConnection->id)
            ->whereIn('provider_transaction_id', array_merge(
                array_map(fn ($suffix) => $activity['id'].$suffix, array_diff(['', self::CONVERSION_CREDIT_SUFFIX, self::SPLIT_SUFFIX], array_keys($legs))),
                ($activity['resource']['type'] ?? null) === 'TRANSFER' ? [self::TRANSFER_PREFIX.$activity['resource']['id']] : []
            ))
            ->delete();

        foreach ($legs as $suffix => $leg) {
            [$direction, $value] = $leg;
            $values = [
                    'group_id'            => $bankConnection->group_id,
                    'organisation_id'     => $bankConnection->organisation_id,
                    'provider_type'       => $activity['type'] ?? null,
                    'direction'           => $direction,
                    'amount'              => $direction === BankTransactionDirectionEnum::OUT ? -$value : $value,
                    'currency_id'         => $currencyIds[$suffix],
                    'account_reference'   => $leg[3] ?? null,
                    'fee_amount'          => $suffix === '' ? $this->bankFee($activity, $transfer, $direction, $value, $leg[2]) : null,
                    'status'              => match ($activity['status'] ?? null) {
                        'COMPLETED' => BankTransactionStatusEnum::BOOKED,
                        'CANCELLED' => BankTransactionStatusEnum::CANCELLED,
                        default     => BankTransactionStatusEnum::PENDING,
                    },
                    'counterparty_name'   => $this->plainText($activity['title'] ?? null),
                    'reference'           => $this->plainText($transfer['reference'] ?? $transfer['details']['reference'] ?? null),
                    'description'         => $this->plainText(trim(($activity['description'] ?? '').(isset($leg[4]) ? ' · '.$leg[4] : ''))),
                    'booked_at'           => Carbon::parse($activity['createdOn']),
                    'provider_updated_at' => Carbon::parse($activity['updatedOn']),
                    'data'                => array_filter(['activity' => $activity, 'transfer' => $transfer, 'parser_version' => self::PARSER_VERSION, 'estimate' => $leg[4] ?? null]),
            ];

            $stored = BankTransaction::where('bank_connection_id', $bankConnection->id)->where('provider_transaction_id', $activity['id'].$suffix)->first();
            if ($stored) {
                $marketplaceOrderIds = $stored->match_state === BankTransactionMatchStateEnum::PAID_BY_MARKETPLACE ? $stored->settledOrderIds() : [];
                $stored->update(array_merge($values, match (true) {
                    $this->paidLineChanged($stored, $values) => $this->flagPaidLineChanged($stored),
                    $this->decisionNoLongerValid($stored, $values) => self::FORGET_DECISION,
                    default => [],
                }));
                if ($marketplaceOrderIds && $stored->match_state === null) {
                    MatchBankTransactions::make()->refreshMarketplaceOrders($marketplaceOrderIds);
                }
            } else {
                BankTransaction::create(array_merge($values, [
                    'bank_connection_id'      => $bankConnection->id,
                    'provider_transaction_id' => $activity['id'].$suffix,
                ]));
            }
        }
    }

    private const array FORGET_DECISION = ['match_state' => null, 'order_id' => null, 'match_data' => [], 'matched_at' => null];

    /**
     * A matching decision is taken on the line as it was; when the bank changes what matters, it is taken again, unless the
     * line already paid something.
     */
    private function decisionNoLongerValid(BankTransaction $stored, array $values): bool
    {
        if ($stored->match_state === null || $stored->match_state === BankTransactionMatchStateEnum::DISMISSED || $stored->payment_id !== null) {
            return false;
        }

        return $this->lineChanged($stored, $values);
    }

    private function paidLineChanged(BankTransaction $stored, array $values): bool
    {
        return ($stored->payment_id !== null || AgentPayment::where(fn ($query) => $query->where('bank_transaction_id', $stored->id)->orWhere('data->'.MatchAgentMoneyTransfers::LINE_KEY, MatchAgentMoneyTransfers::lineKey($stored)))->exists())
            && $stored->match_state !== BankTransactionMatchStateEnum::REVIEW && $this->lineChanged($stored, $values);
    }

    /**
     * Money was already recorded on an order from this line; the bank now says something else (reversed, cancelled,
     * another amount), so a person has to look at the order.
     */
    private function flagPaidLineChanged(BankTransaction $stored): array
    {
        Sentry::captureMessage("Bank line $stored->id changed after it was recorded as paid (order $stored->order_id, payment $stored->payment_id, or an agent transfer)");

        return [
            'match_state' => BankTransactionMatchStateEnum::REVIEW,
            'match_data'  => array_merge($stored->match_data, ['reason' => 'the bank changed this line after it was paid']),
        ];
    }

    private function lineChanged(BankTransaction $stored, array $values): bool
    {
        return $stored->status !== $values['status']
            || $stored->currency_id !== $values['currency_id']
            || $stored->reference !== $values['reference']
            || abs((float)$stored->amount - (float)$values['amount']) > 0.001;
    }

    /**
     * A move between a balance and its savings jar ("To Savings", or "To GBP" back out of it) is same-currency and carries no
     * secondaryAmount; it is two lines like a conversion, the jar side marked with account_reference "jar".
     *
     * @return array<string, array{0: BankTransactionDirectionEnum, 1: float, 2: string, 3?: string|null}>|string keyed by provider id suffix
     */
    public function legs(array $activity): array|string
    {
        $primary = $this->parseAmount($activity['primaryAmount'] ?? '');
        if (!$primary) {
            return 'amount not understood: '.($activity['primaryAmount'] ?? '');
        }

        $secondary = null;
        if (trim(strip_tags($activity['secondaryAmount'] ?? '')) !== '') {
            $secondary = $this->parseAmount($activity['secondaryAmount']);
            if (!$secondary) {
                return 'secondary amount not understood: '.$activity['secondaryAmount'];
            }
        }

        [$incoming, $primaryValue, $primaryCurrency] = $primary;

        if (($activity['type'] ?? null) === 'INTERBALANCE') {
            if ($secondary) {
                return [
                    ''                             => [BankTransactionDirectionEnum::OUT, $secondary[1], $secondary[2]],
                    self::CONVERSION_CREDIT_SUFFIX => [BankTransactionDirectionEnum::IN, $primaryValue, $primaryCurrency],
                ];
            }

            $title = (string)$this->plainText($activity['title'] ?? null);
            if (!str_starts_with($title, 'To ') || $incoming) {
                return 'balance move not understood: '.$title;
            }
            $intoJar = $title !== 'To '.$primaryCurrency;

            return [
                ''                             => [BankTransactionDirectionEnum::OUT, $primaryValue, $primaryCurrency, $intoJar ? null : self::JAR],
                self::CONVERSION_CREDIT_SUFFIX => [BankTransactionDirectionEnum::IN, $primaryValue, $primaryCurrency, $intoJar ? self::JAR : null],
            ];
        }

        if ($incoming) {
            return ['' => [BankTransactionDirectionEnum::IN, $primaryValue, $primaryCurrency]];
        }

        return ['' => [BankTransactionDirectionEnum::OUT, $secondary[1] ?? $primaryValue, $secondary[2] ?? $primaryCurrency]];
    }

    /**
     * A card payment Wise took from two balances shows them as "GBP, USD" with no amounts, and its card transaction and
     * statement endpoints refuse our token. The spent currency's part is what that balance held just before (the last
     * balance snapshot plus the lines since); the rest is estimated in the other currency at Wise's rate of that minute
     * plus its card fee, and replaced by the real amount if Wise ever sends it.
     *
     * @return array<string, array{0: BankTransactionDirectionEnum, 1: float, 2: string, 3?: string|null, 4?: string}>|string|null null when the activity is no such payment
     */
    private function splitCardPaymentLegs(BankConnection $bankConnection, array $activity): array|string|null
    {
        if (!self::isSplitCardPayment($activity)) {
            return null;
        }

        $secondary = trim(strip_tags($activity['secondaryAmount']));

        $primary    = $this->parseAmount($activity['primaryAmount'] ?? '');
        $currencies = array_values(array_unique(array_map('trim', explode(',', $secondary))));
        if (!$primary || $primary[0] || count($currencies) !== 2 || !in_array($primary[2], $currencies, true)) {
            return 'secondary amount not understood: '.$secondary;
        }

        [, $value, $spentCurrency] = $primary;
        $otherCurrency = current(array_diff($currencies, [$spentCurrency]));
        $paidAt        = Carbon::parse($activity['createdOn']);

        $held = $this->balanceBefore($bankConnection, $spentCurrency, $paidAt);
        if ($held === null) {
            return "split card payment: no $spentCurrency balance known before it";
        }
        $fromSpentBalance = round(min(max($held, 0), $value), 2);
        if ($fromSpentBalance >= $value) {
            return "split card payment: the $spentCurrency balance held all of it";
        }

        $rate = $this->wiseGet($bankConnection->credentials, '/v1/rates', [
            'source' => $spentCurrency,
            'target' => $otherCurrency,
            'time'   => $paidAt->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ])[0]['rate'] ?? null;
        if (!$rate) {
            return "split card payment: no $spentCurrency to $otherCurrency rate";
        }

        $converted = round($value - $fromSpentBalance, 2);
        $note      = "$otherCurrency amount estimated, Wise did not give it: $converted $spentCurrency at Wise's rate $rate plus its card fee";

        return array_filter([
            ''                 => [BankTransactionDirectionEnum::OUT, round($converted * $rate * (1 + self::CARD_FX_MARKUP), 2), $otherCurrency, null, $note],
            self::SPLIT_SUFFIX => $fromSpentBalance > 0 ? [BankTransactionDirectionEnum::OUT, $fromSpentBalance, $spentCurrency] : null,
        ]);
    }

    private static function isSplitCardPayment(array $activity): bool
    {
        return (bool)preg_match('/^[A-Z]{3}(\s*,\s*[A-Z]{3})+$/', trim(strip_tags($activity['secondaryAmount'] ?? '')));
    }

    private function balanceBefore(BankConnection $bankConnection, string $currencyCode, Carbon $at): ?float
    {
        $currencyId = $this->currencyIds[$currencyCode] ??= Currency::where('code', $currencyCode)->value('id');
        $snapshot   = BankBalance::where('bank_connection_id', $bankConnection->id)
            ->where('currency_id', $currencyId)
            ->where('taken_at', '<', $at)
            ->latest('taken_at')
            ->first();
        if (!$snapshot) {
            return null;
        }

        return (float)$snapshot->amount + (float)BankTransaction::where('bank_connection_id', $bankConnection->id)
            ->where('currency_id', $currencyId)
            ->whereNull('account_reference')
            ->where('status', '!=', BankTransactionStatusEnum::CANCELLED)
            ->where('booked_at', '>', $snapshot->taken_at)
            ->where('booked_at', '<', $at)
            ->sum('amount');
    }

    /**
     * Wise sends English display strings such as "<positive>+ 1,312,516 HUF</positive>" or "11.99 EUR"; anything else is refused
     * rather than guessed.
     *
     * @return array{0: bool, 1: float, 2: string}|null incoming, value, currency code
     */
    public function parseAmount(string $displayAmount): ?array
    {
        $text = trim(html_entity_decode(strip_tags($displayAmount)));
        if (!preg_match('/^(\+)?\s*((?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?)\s+([A-Z]{3})$/u', $text, $matches)) {
            return null;
        }

        return [
            $matches[1] === '+',
            round((float)str_replace(',', '', $matches[2]), 2),
            $matches[3],
        ];
    }

    /**
     * The bank's own fee on this line: what the payer sent minus what reached us on incoming lines, what left our
     * balance minus what the recipient was sent on outgoing ones. Only when both sides are in the line's currency.
     */
    public function bankFee(array $activity, ?array $transfer, BankTransactionDirectionEnum $direction, float $value, string $currencyCode): ?float
    {
        if (($activity['type'] ?? null) !== 'TRANSFER') {
            return null;
        }

        if ($direction === BankTransactionDirectionEnum::IN) {
            $sent = $this->parseAmount($activity['secondaryAmount'] ?? '');
            $fee  = $sent && $sent[2] === $currencyCode ? round($sent[1] - $value, 2) : null;
        } else {
            $fee = ($transfer['sourceCurrency'] ?? null) === $currencyCode && isset($transfer['sourceValue'])
                ? round($value - (float)$transfer['sourceValue'], 2)
                : null;
        }

        return $fee !== null && $fee > 0 ? $fee : null;
    }

    private function fetchTransfer(BankConnection $bankConnection, string $transferId): ?array
    {
        try {
            return $this->wiseGet($bankConnection->credentials, '/v1/transfers/'.$transferId);
        } catch (RequestException $exception) {
            if (in_array($exception->response->status(), [403, 404])) {
                return null;
            }
            throw $exception;
        }
    }

    private function plainText(?string $value): ?string
    {
        $value = trim(html_entity_decode(strip_tags((string)$value)));

        return $value === '' ? null : $value;
    }
}
