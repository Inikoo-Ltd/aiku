<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Accounting\BankBalance\UI\ShowCash;
use App\Enums\Accounting\BankConnection\BankConnectionProviderEnum;
use App\Enums\Accounting\BankTransaction\BankTransactionStatusEnum;
use App\Enums\SysAdmin\Authorisation\OrganisationPermissionsEnum;
use App\Models\Helpers\Currency;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Single bank lines with who was paid, for the people who may read them one by one on the Bank outgoing screen
 * (bank-outgoing-itemised) and who were given bank data through their assistant (bank-balances-assistant), both
 * personally for that organisation: the lines add up to what the bank holds, and payments out include wages.
 */
#[Description('The lines of the connected bank accounts of an organisation (Wise, Fio banka, Tatra banka, PayPal), money in and out, with who paid or was paid and the reference. Payments out show the name and reference only, as on the Bank outgoing screen. Filter by dates, direction, currency, bank account, the category a payment out was filed under on the Bank outgoing screen, and search words. Always gives the totals of every line matching the filters (per currency, per year in the organisation currency, and per other side), then the newest lines up to limit. coverage says from which day each bank account has lines in Aiku: a period before that is not in the figures. Use it for: how much did we pay a supplier or agent (e.g. AW India) per year, find a payment by name, reference or amount, what came in from a marketplace. Only for the people a group administrator gave both itemised bank payments and bank data through the assistant, organisation by organisation.')]
#[IsReadOnly]
class BankTransactionsTool extends Tool
{
    public const int DEFAULT_LIMIT = 100;

    public const int MAX_LIMIT = 500;

    public const int PAYEES_LISTED = 20;

    /**
     * Payments out show on the Bank outgoing screen with name and reference only, so their description and the payee's
     * account (staff bank accounts on wages) are neither searched nor shown.
     */
    private const string SEARCHED_TEXT_SQL = "concat_ws(' ', bank_transactions.counterparty_name, bank_transactions.reference, case when bank_transactions.direction = 'in' then concat_ws(' ', bank_transactions.description, bank_transactions.counterparty_account) end)";

    public const array CATEGORIES = ['suppliers', 'own_companies', 'staff', 'tax', 'services', 'customer_refunds', 'bank_fees', 'other', 'needs_person'];

    public function shouldRegister(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && $this->grantedOrganisationIds($user) !== [];
    }

    public function handle(Request $request): Response
    {
        $request->validate([
            'organisation' => ['required', 'string'],
            'from'         => ['sometimes', 'date'],
            'to'           => ['sometimes', 'date'],
            'direction'    => ['sometimes', 'in:in,out'],
            'search'       => ['sometimes', 'string', 'max:200'],
            'currency'     => ['sometimes', 'string', 'size:3'],
            'bank_account' => ['sometimes', 'string', 'max:100'],
            'category'     => ['sometimes', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'limit'        => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_LIMIT],
        ]);

        /** @var User $user */
        $user = $request->user();
        setPermissionsTeamId($user->group_id);

        $readable     = $this->readableOrganisations($user);
        $identifier   = strtolower((string) $request->string('organisation'));
        $organisation = $readable->first(fn (Organisation $organisation) => in_array($identifier, [strtolower($organisation->slug), strtolower($organisation->code), strtolower($organisation->name)], true));

        if (!$organisation) {
            return Response::error($readable->isEmpty()
                ? 'Reading bank lines is not enabled for this user. Do not retry; a group administrator gives it organisation by organisation on the user\'s permissions page (itemised bank payments and bank data through the assistant, both), and accounting access is needed too.'
                : "This user may not read the bank lines of '$identifier'. Use one of these codes exactly: ".$readable->pluck('code')->implode(', ').'.');
        }

        $from = $request->has('from') ? Carbon::parse($request->string('from'))->startOfDay() : null;
        $to   = $request->has('to') ? Carbon::parse($request->string('to'))->endOfDay() : null;
        if ($from && $to && $from->gt($to)) {
            return Response::error('from must be on or before to.');
        }
        if ($request->has('category') && $request->string('direction')->toString() === 'in') {
            return Response::error('category is for payments out only: leave direction out or set it to out.');
        }

        $target    = (int) $organisation->currency_id;
        $pivot     = (int) Currency::where('code', config('app.currency_exchange.pivot'))->value('id');
        $rate      = fn (string $currencyId) => ShowCash::exchangeRateSql($pivot, $currencyId, 'bank_transactions.booked_at::date');
        $converted = "case when bank_transactions.currency_id = $target then bank_transactions.amount else round(bank_transactions.amount * ({$rate((string) $target)}) / nullif(({$rate('bank_transactions.currency_id')}), 0), 2) end";

        $lines = fn (): Builder => DB::table('bank_transactions')
            ->join('bank_connections', 'bank_connections.id', 'bank_transactions.bank_connection_id')
            ->join('currencies', 'currencies.id', 'bank_transactions.currency_id')
            ->where('bank_transactions.organisation_id', $organisation->id)
            ->where('bank_transactions.status', BankTransactionStatusEnum::BOOKED->value)
            ->where('bank_transactions.amount', '!=', 0)
            ->when($from, fn (Builder $query) => $query->where('bank_transactions.booked_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->where('bank_transactions.booked_at', '<=', $to))
            ->when($request->has('direction'), fn (Builder $query) => $query->where('bank_transactions.direction', (string) $request->string('direction')))
            ->when($request->has('currency'), fn (Builder $query) => $query->where('currencies.code', strtoupper((string) $request->string('currency'))))
            ->when($request->has('bank_account'), fn (Builder $query) => $query->whereRaw('extensions.remove_accents(bank_connections.name) collate "C" ilike extensions.remove_accents(?)', ['%'.$this->escapeLike((string) $request->string('bank_account')).'%']))
            ->when($request->has('category'), fn (Builder $query) => $query->whereRaw("coalesce(bank_transactions.out_category, 'needs_person') = ?", [(string) $request->string('category')])->where('bank_transactions.direction', 'out'))
            ->when($request->has('search'), function (Builder $query) use ($request) {
                foreach (preg_split('/\s+/', trim((string) $request->string('search')), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    $query->whereRaw(
                        'extensions.remove_accents('.self::SEARCHED_TEXT_SQL.') collate "C" ilike extensions.remove_accents(?)',
                        ['%'.$this->escapeLike($word).'%']
                    );
                }
            });

        $byCurrency = $lines()
            ->selectRaw('currencies.code as currency, bank_transactions.direction, count(*) as lines, sum(bank_transactions.amount) as amount')
            ->groupBy('currencies.code', 'bank_transactions.direction')
            ->orderBy('currencies.code')
            ->orderBy('bank_transactions.direction')
            ->get()
            ->map(fn (object $row) => ['currency' => $row->currency, 'direction' => $row->direction, 'lines' => (int) $row->lines, 'amount' => round((float) $row->amount, 2)]);

        $byYear = $lines()
            ->selectRaw("extract(year from bank_transactions.booked_at)::int as year, bank_transactions.direction, count(*) as lines, sum($converted) as converted, count(*) filter (where ($converted) is null) as not_converted")
            ->groupByRaw('1, 2')
            ->orderByRaw('1, 2')
            ->get()
            ->map(fn (object $row) => ['year' => (int) $row->year, 'direction' => $row->direction, 'lines' => (int) $row->lines, 'converted' => round((float) $row->converted, 2), 'lines_without_rate' => (int) $row->not_converted]);

        $byPayee = $lines()
            ->selectRaw("bank_transactions.counterparty_name as other_side, bank_transactions.direction, count(*) as lines, sum($converted) as converted")
            ->groupBy('bank_transactions.counterparty_name', 'bank_transactions.direction')
            ->orderByRaw('abs(sum('.$converted.')) desc nulls last')
            ->limit(self::PAYEES_LISTED + 1)
            ->get()
            ->map(fn (object $row) => ['other_side' => $row->other_side, 'direction' => $row->direction, 'lines' => (int) $row->lines, 'converted' => round((float) $row->converted, 2)]);

        $limit = $request->has('limit') ? $request->integer('limit') : self::DEFAULT_LIMIT;
        $rows  = $limit === 0 ? collect() : $lines()
            ->select([
                'bank_transactions.id', 'bank_transactions.booked_at', 'bank_transactions.direction', 'bank_transactions.amount', 'bank_transactions.fee_amount',
                'bank_transactions.counterparty_name', 'bank_transactions.counterparty_account', 'bank_transactions.reference', 'bank_transactions.description',
                'bank_transactions.out_category', 'bank_connections.name as bank_account', 'bank_connections.provider', 'currencies.code as currency',
            ])
            ->selectRaw("$converted as converted")
            ->orderByDesc('bank_transactions.booked_at')
            ->orderByDesc('bank_transactions.id')
            ->limit($limit)
            ->get()
            ->map(fn (object $row) => [
                'id'           => $row->id,
                'date'         => Carbon::parse($row->booked_at)->toDateString(),
                'bank'         => BankConnectionProviderEnum::from($row->provider)->label(),
                'bank_account' => $row->bank_account,
                'direction'    => $row->direction,
                'currency'     => $row->currency,
                'amount'       => (float) $row->amount,
                'bank_fee'     => $row->fee_amount === null ? null : (float) $row->fee_amount,
                'converted'    => $row->converted === null ? null : (float) $row->converted,
                'other_side'   => $row->counterparty_name,
                'account'      => $row->direction === 'in' ? $row->counterparty_account : null,
                'reference'    => $row->reference,
                'description'  => $row->direction === 'in' && $row->description !== null ? mb_strimwidth($row->description, 0, 200, '…') : null,
                'category'     => $row->direction === 'out' ? ($row->out_category ?? 'needs_person') : null,
            ]);

        $matching = $byCurrency->sum('lines');

        return Response::json([
            'organisation' => $organisation->name,
            'currency'     => $organisation->currency->code,
            'how_to_read'  => [
                'amount is in the currency of its row and negative for money out; converted is in the organisation currency at the exchange rate of the day of the line, null when there is no rate (such lines are counted in lines_without_rate and left out of converted).',
                'totals cover every line matching the filters; rows are only the newest of them, up to limit. Ask with limit 0 for totals only.',
                'Search matches parts of words, accents ignored, in the other side\'s name and the reference, and for money in also the description and the account; banks spell names differently, so try a shorter word when nothing is found. A payee can also be paid through another bank account of the organisation.',
                'by_other_side lists the names the matching lines add up from, largest first (at most '.self::PAYEES_LISTED.'; more_other_sides is true when there are more): check it holds only the payee you meant before giving a total, and narrow the search when it does not.',
                'Only booked lines are read. Periods before the first_line of a bank account in coverage are not in Aiku, so totals for them are incomplete. Days and years are UTC.',
            ],
            'coverage'     => $this->coverage($organisation),
            'not_connected' => ShowCash::notConnected(collect([$organisation])),
            'totals'       => [
                'lines'       => $matching,
                'by_currency' => $byCurrency->all(),
                'by_year'     => $byYear->all(),
                'by_other_side'    => $byPayee->take(self::PAYEES_LISTED)->all(),
                'more_other_sides' => $byPayee->count() > self::PAYEES_LISTED,
            ],
            'rows_shown'   => $rows->count(),
            'rows'         => $rows->all(),
        ]);
    }

    /**
     * @return array<int, array{bank: string, bank_account: string, first_line: string|null, last_line: string|null}>
     */
    private function coverage(Organisation $organisation): array
    {
        return DB::table('bank_connections')
            ->leftJoin('bank_transactions', fn ($join) => $join->on('bank_transactions.bank_connection_id', 'bank_connections.id')->where('bank_transactions.status', BankTransactionStatusEnum::BOOKED->value))
            ->where('bank_connections.organisation_id', $organisation->id)
            ->groupBy('bank_connections.id', 'bank_connections.name', 'bank_connections.provider')
            ->orderBy('bank_connections.name')
            ->select(['bank_connections.name', 'bank_connections.provider'])
            ->selectRaw('min(bank_transactions.booked_at) as first_line, max(bank_transactions.booked_at) as last_line')
            ->get()
            ->map(fn (object $row) => [
                'bank'         => BankConnectionProviderEnum::from($row->provider)->label(),
                'bank_account' => $row->name,
                'first_line'   => $row->first_line ? Carbon::parse($row->first_line)->toDateString() : null,
                'last_line'    => $row->last_line ? Carbon::parse($row->last_line)->toDateString() : null,
            ])
            ->all();
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    /**
     * @return array<int, int>
     */
    private function grantedOrganisationIds(User $user): array
    {
        return array_values(array_intersect(
            $user->itemisedBankOutgoingOrganisationIds(),
            $user->personalOrganisationPermissionIds(OrganisationPermissionsEnum::BANK_BALANCES_ASSISTANT)
        ));
    }

    /**
     * @return Collection<int, Organisation>
     */
    private function readableOrganisations(User $user): Collection
    {
        return Organisation::whereIn('id', $this->grantedOrganisationIds($user))
            ->orderBy('id')
            ->get()
            ->filter(fn (Organisation $organisation) => $user->canSeeItemisedBankOutgoing($organisation) && $user->canReadBankBalancesThroughAssistant($organisation))
            ->values();
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'organisation' => $schema->string()->description('Organisation slug, code or name, e.g. sk')->required(),
            'from'         => $schema->string()->description('First day (Y-m-d), default: since the first line'),
            'to'           => $schema->string()->description('Last day (Y-m-d), default: today'),
            'direction'    => $schema->string()->enum(['in', 'out'])->description('in = money received, out = money paid; default both'),
            'search'       => $schema->string()->description('Words that must all appear in the other side\'s name or the reference (for money in also the description or the account), e.g. "aw india"'),
            'currency'     => $schema->string()->description('Currency code of the lines, e.g. EUR'),
            'bank_account' => $schema->string()->description('Part of the bank account name, e.g. Tatra, Wise, Fio, PayPal'),
            'category'     => $schema->string()->enum(self::CATEGORIES)->description('Payments out only: the category of the Bank outgoing screen'),
            'limit'        => $schema->integer()->description('Newest lines to list, default '.self::DEFAULT_LIMIT.', at most '.self::MAX_LIMIT.'; 0 for totals only'),
        ];
    }
}
