<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026 16:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Accounting\BankBalance\UI\ShowCash;
use App\Enums\Accounting\BankConnection\BankConnectionProviderEnum;
use App\Enums\SysAdmin\Authorisation\OrganisationPermissionsEnum;
use App\Models\Accounting\BankBalance;
use App\Models\Helpers\Currency;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * What the banks hold is read through an assistant only by the people given bank-balances-assistant.{organisation}
 * one by one, on top of accounting view (User::canReadBankBalancesThroughAssistant). No SQL login reads bank_balances,
 * so this tool is offered to SQL users too.
 */
#[Description('What the connected banks of an organisation hold (Wise, Fio banka, Tatra banka, PayPal): one row per bank account and currency with the amount, the money on hold, the amount converted to the organisation currency and when it was read, plus the total. Without from it gives the last reading of each bank on or before date (today by default), which is the balance to use for a cash flow row. With from it gives one row per day read between from and date, at most 92 days. Balances are saved once a day since each bank was connected to Aiku in November 2026; banks not connected yet are listed in not_connected and their money is not in the figures. Use it for: how much cash do we have, what did each bank hold on a given day, fill in the weekly cash flow. Only for the people a group administrator gave this to, organisation by organisation.')]
#[IsReadOnly]
class BankBalancesTool extends Tool
{
    public const int MAX_DAYS = 92;

    public function shouldRegister(Request $request): bool
    {
        return (bool) $request->user()?->personalOrganisationPermissionIds(OrganisationPermissionsEnum::BANK_BALANCES_ASSISTANT);
    }

    public function handle(Request $request): Response
    {
        $request->validate([
            'organisation' => ['required', 'string'],
            'date'         => ['sometimes', 'date'],
            'from'         => ['sometimes', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        setPermissionsTeamId($user->group_id);

        $readable     = $this->readableOrganisations($user);
        $identifier   = strtolower((string) $request->string('organisation'));
        $organisation = $readable->first(fn (Organisation $organisation) => in_array($identifier, [strtolower($organisation->slug), strtolower($organisation->code), strtolower($organisation->name)], true));

        if (!$organisation) {
            return Response::error($readable->isEmpty()
                ? 'Reading bank balances is not enabled for this user. Do not retry; a group administrator gives it organisation by organisation on the user\'s permissions page, and accounting access is needed too.'
                : "This user may not read the bank balances of '$identifier'. Use one of these codes exactly: ".$readable->pluck('code')->implode(', ').'.');
        }

        $date = $request->has('date') ? Carbon::parse($request->string('date'))->toDateString() : now()->toDateString();
        $from = $request->has('from') ? Carbon::parse($request->string('from'))->toDateString() : null;

        if ($from !== null && ($from > $date || Carbon::parse($from)->diffInDays($date) > self::MAX_DAYS)) {
            return Response::error('from must be on or before date and at most '.self::MAX_DAYS.' days before it.');
        }

        $target = (int) $organisation->currency_id;
        $pivot  = (int) Currency::where('code', config('app.currency_exchange.pivot'))->value('id');
        $rate   = fn (string $currencyId) => ShowCash::exchangeRateSql($pivot, $currencyId, 'bank_balances.date');

        $rows = BankBalance::query()
            ->where('bank_balances.organisation_id', $organisation->id)
            ->where(fn ($query) => $query->where('bank_balances.amount', '!=', 0)->orWhere('bank_balances.reserved_amount', '!=', 0))
            ->when(
                $from,
                fn ($query) => $query->whereBetween('bank_balances.date', [$from, $date]),
                fn ($query) => $query->whereRaw('bank_balances.date = (select max(latest.date) from bank_balances latest where latest.bank_connection_id = bank_balances.bank_connection_id and latest.date <= ?)', [$date])
            )
            ->join('currencies', 'currencies.id', 'bank_balances.currency_id')
            ->join('bank_connections', 'bank_connections.id', 'bank_balances.bank_connection_id')
            ->select(['bank_balances.date', 'bank_connections.name', 'bank_connections.provider', 'currencies.code', 'bank_balances.amount', 'bank_balances.reserved_amount', 'bank_balances.taken_at'])
            ->selectRaw("case when bank_balances.currency_id = $target then 1 else ({$rate((string) $target)}) / nullif(({$rate('bank_balances.currency_id')}), 0) end as rate")
            ->orderBy('bank_balances.date')
            ->orderBy('bank_connections.name')
            ->orderBy('currencies.code')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'date'      => Carbon::parse($row->date)->toDateString(),
                'bank'      => BankConnectionProviderEnum::from($row->provider)->label(),
                'account'   => $row->name,
                'currency'  => $row->code,
                'amount'    => (float) $row->amount,
                'on_hold'   => (float) $row->reserved_amount,
                'converted' => $row->rate === null ? null : round((float) $row->amount * (float) $row->rate, 2),
                'read_at'   => Carbon::parse($row->taken_at)->toIso8601String(),
            ]);

        return Response::json([
            'organisation'  => $organisation->name,
            'currency'      => $organisation->currency->code,
            'from'          => $from,
            'date'          => $date,
            'how_to_read'   => [
                'amount and on_hold are in the currency of their row; converted and totals are amount in the organisation currency at the exchange rate of the day of the row. converted is null when there is no exchange rate, and such a row is not in the totals.',
                'on_hold is money the bank is holding back, shown apart from amount as on the Cash page of Aiku.',
                'Without from, each bank account shows its last reading on or before date: a row dated earlier means that bank was not read on date. With from, a day missing for a bank account was not read: use its previous day.',
                'Balances of zero are left out. Days are UTC days and the last reading of a day is the one kept.',
            ],
            'totals'        => $from === null
                ? [$date => round($rows->sum('converted'), 2)]
                : $rows->groupBy('date')->map(fn (Collection $day) => round($day->sum('converted'), 2))->all(),
            'rows'          => $rows->all(),
            'not_connected' => ShowCash::notConnected(collect([$organisation])),
        ]);
    }

    /**
     * @return Collection<int, Organisation>
     */
    private function readableOrganisations(User $user): Collection
    {
        return Organisation::whereIn('id', $user->personalOrganisationPermissionIds(OrganisationPermissionsEnum::BANK_BALANCES_ASSISTANT))
            ->orderBy('id')
            ->get()
            ->filter(fn (Organisation $organisation) => $user->canReadBankBalancesThroughAssistant($organisation))
            ->values();
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'organisation' => $schema->string()->description('Organisation slug, code or name, e.g. sk')->required(),
            'date'         => $schema->string()->description('The day to read (Y-m-d), default today'),
            'from'         => $schema->string()->description('First day (Y-m-d) of a daily history ending on date; omit for the balances of date only'),
        ];
    }
}
