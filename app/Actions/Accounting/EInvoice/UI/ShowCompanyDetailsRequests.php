<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\EInvoice\UI;

use App\Actions\Accounting\EInvoice\VerifyCustomerDic;
use App\Actions\Accounting\UI\ShowAccountingDashboard;
use App\Actions\OrgAction;
use App\Actions\Retina\SysAdmin\UpdateRetinaCustomer;
use App\Actions\Traits\Authorisations\WithAccountingAuthorisation;
use App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum;
use App\InertiaTable\InertiaTable;
use App\Models\CRM\CustomerCompanyDetailsLog;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Carbon\CarbonPeriod;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilderBase;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * How the company details request (HELP-4976) is doing: from each customer's latest email, how many it reached, who
 * opened the link, saved, and is now confirmed by the register, by send date and shop; what went wrong and for how many;
 * and everything recorded, newest first. Opens are indicative, since email scanners open emails and links too. Updated
 * counts customers who gave an IČO or DIČ in their account after the email, from the audits (IČ DPH changes have none). Confirmed counts
 * every customer the register now confirms, also those who changed it in their account or whom staff changed. Details
 * the register could not confirm wait in the list to check until the customer has them or the register confirms it.
 */
class ShowCompanyDetailsRequests extends OrgAction
{
    use WithAccountingAuthorisation;

    public const string TIMEZONE = 'Europe/Bratislava';

    public const array STEPS = ['sent', 'delivered', 'opened', 'visited', 'saved', 'updated', 'sent_for_check', 'confirmed'];

    public const array PROBLEMS = [
        CustomerCompanyDetailsLog::EMAIL_FAILED,
        CustomerCompanyDetailsLog::SAVE_REFUSED,
        CustomerCompanyDetailsLog::LINK_REJECTED,
        CustomerCompanyDetailsLog::ERROR,
    ];

    private bool $onlyProblems = false;

    public static function appliesTo(Organisation $organisation): bool
    {
        return in_array('SK', Arr::get($organisation->settings, 'e_invoicing.countries') ?? [], true);
    }

    /**
     * @return array<string, string>
     */
    public static function eventLabels(): array
    {
        return [
            CustomerCompanyDetailsLog::EMAIL_SENT      => __('Email sent'),
            CustomerCompanyDetailsLog::EMAIL_FAILED    => __('Email failed'),
            CustomerCompanyDetailsLog::EMAIL_SKIPPED   => __('Email skipped'),
            CustomerCompanyDetailsLog::SAMPLE_SENT     => __('Sample sent'),
            CustomerCompanyDetailsLog::LINK_CHECKED    => __('Link checked automatically'),
            CustomerCompanyDetailsLog::PAGE_OPENED     => __('Page opened'),
            CustomerCompanyDetailsLog::SENT_TO_ACCOUNT => __('Sent to their account'),
            CustomerCompanyDetailsLog::LOG_IN_CLICKED  => __('Log in clicked'),
            CustomerCompanyDetailsLog::SAVED           => __('Details saved'),
            CustomerCompanyDetailsLog::SENT_FOR_CHECK  => __('Sent for us to check'),
            CustomerCompanyDetailsLog::SAVE_REFUSED    => __('Save refused'),
            CustomerCompanyDetailsLog::LINK_REJECTED   => __('Link not accepted'),
            CustomerCompanyDetailsLog::ERROR           => __('Error'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function reasonLabels(): array
    {
        return [
            'no_email'                    => __('The customer has no email'),
            'no_website'                  => __('The shop has no website'),
            'no_template'                 => __('The shop has no email template'),
            'already_sent'                => __('Already sent in the last day'),
            'provider_error'              => __('The email provider refused it'),
            'exception'                   => __('It crashed while sending'),
            'ico_length'                  => __('IČO is not 6 to 8 digits'),
            'ico_missing'                 => __('No IČO given'),
            'ico_not_in_register'         => __('IČO is not in the register'),
            'ico_under_another_name'      => __('The register has the IČO under another name'),
            'dic_missing'                 => __('No DIČ given'),
            'dic_invalid'                 => __('Not a valid DIČ'),
            'dic_differs_from_register'   => __('DIČ is not the register\'s'),
            'vat_number_differs_from_dic' => __('IČ DPH is not SK and the DIČ'),
            'not_a_vat_payer'             => __('IČ DPH is not in the list of VAT payers'),
            'register_unavailable'        => __('The register did not answer'),
            'nothing_to_save'             => __('Nothing new was filled in'),
            'details_just_changed'        => __('Their details changed meanwhile'),
            'invalid_input'               => __('Not accepted on saving'),
            'link_changed'                => __('The link was changed or cut'),
            'link_expired'                => __('The link has expired'),
            'not_found'                   => __('Page not found'),
            'session_expired'             => __('The page was open too long'),
            'too_many_attempts'           => __('Too many attempts'),
            'redirected_elsewhere'        => __('Sent to another page'),
        ];
    }

    public static function reasonLabel(?string $reason): ?string
    {
        return match (true) {
            $reason === null => null,
            str_starts_with($reason, 'http_5') => __('The page crashed (:code)', ['code' => substr($reason, 5)]),
            default => self::reasonLabels()[$reason] ?? $reason,
        };
    }

    private static function logs(Organisation $organisation): QueryBuilderBase
    {
        return DB::table('customer_company_details_logs as logs')
            ->join('customers', 'customers.id', '=', 'logs.customer_id')
            ->where('customers.organisation_id', $organisation->id);
    }

    /**
     * @return array{totals: array<string, int>, waves: array<int, array<string, mixed>>, shops: array<int, array<string, mixed>>, problems: array<int, array<string, mixed>>, daily: array<int, array<string, mixed>>}
     */
    public static function summary(Organisation $organisation): array
    {
        $requests = self::logs($organisation)
            ->where('logs.event', CustomerCompanyDetailsLog::EMAIL_SENT)
            ->selectRaw('distinct on (logs.customer_id) logs.customer_id, logs.created_at, logs.dispatched_email_id')
            ->orderBy('logs.customer_id')
            ->orderByDesc('logs.created_at');

        $did = fn (string ...$events) => "exists (select 1 from customer_company_details_logs as later where later.customer_id = requests.customer_id and later.created_at >= requests.created_at and later.event in ('".implode("', '", $events)."'))";

        $delivered = "'".implode("', '", array_map(fn (DispatchedEmailStateEnum $state) => $state->value, [
            DispatchedEmailStateEnum::DELIVERED, DispatchedEmailStateEnum::OPENED, DispatchedEmailStateEnum::CLICKED, DispatchedEmailStateEnum::SPAM, DispatchedEmailStateEnum::UNSUBSCRIBED,
        ]))."'";
        $bounced   = "'".implode("', '", array_map(fn (DispatchedEmailStateEnum $state) => $state->value, [
            DispatchedEmailStateEnum::HARD_BOUNCE, DispatchedEmailStateEnum::SOFT_BOUNCE, DispatchedEmailStateEnum::REJECTED_BY_PROVIDER, DispatchedEmailStateEnum::ERROR,
        ]))."'";
        $saved     = $did(CustomerCompanyDetailsLog::SAVED);
        $sent      = $did(CustomerCompanyDetailsLog::SENT_FOR_CHECK);
        $updated   = "exists (select 1 from audits where audits.auditable_type = 'Customer' and audits.auditable_id = requests.customer_id
            and audits.user_type = 'WebUser' and audits.created_at >= requests.created_at and coalesce(audits.url, '') not like '%/company-details/%'
            and (coalesce(audits.new_values->>'peppol_id', '') <> '' or coalesce(audits.new_values->>'identity_document_number', '') <> ''))";

        $rows = DB::query()->fromSub($requests, 'requests')
            ->join('customers', 'customers.id', '=', 'requests.customer_id')
            ->join('shops', 'shops.id', '=', 'customers.shop_id')
            ->leftJoin('dispatched_emails', 'dispatched_emails.id', '=', 'requests.dispatched_email_id')
            ->selectRaw("(requests.created_at at time zone '".self::TIMEZONE."')::date as sent_on, shops.code as shop, count(*) as sent")
            ->selectRaw("count(*) filter (where dispatched_emails.state in ($delivered)) as delivered")
            ->selectRaw("count(*) filter (where dispatched_emails.state in ($bounced)) as bounced")
            ->selectRaw("count(*) filter (where dispatched_emails.first_read_at is not null or dispatched_emails.state in ('opened', 'clicked')) as opened")
            ->selectRaw('count(*) filter (where '.$did(CustomerCompanyDetailsLog::PAGE_OPENED, CustomerCompanyDetailsLog::SENT_TO_ACCOUNT).') as visited')
            ->selectRaw("count(*) filter (where $saved) as saved")
            ->selectRaw("count(*) filter (where $updated) as updated")
            ->selectRaw("count(*) filter (where $sent) as sent_for_check")
            ->selectRaw('count(*) filter (where '.$did(CustomerCompanyDetailsLog::SAVE_REFUSED, CustomerCompanyDetailsLog::ERROR)." and not $saved and not $sent and not $updated) as stuck")
            ->selectRaw("count(*) filter (where customers.data->'dic_verification'->>'status' in ('matched', 'filled')) as confirmed")
            ->groupByRaw('1, 2')
            ->get();

        $totals  = fn (Collection $group) => collect([...self::STEPS, 'bounced', 'stuck'])->mapWithKeys(fn (string $step) => [$step => (int)$group->sum($step)])->all();
        $grouped = fn (string $key) => $rows->groupBy($key)->map(fn (Collection $group, string $label) => ['label' => $label, ...$totals($group)]);

        $problems = self::logs($organisation)
            ->whereIn('logs.event', self::PROBLEMS)
            ->selectRaw("logs.event, logs.reason, count(*) as times, count(distinct logs.customer_id) as customers, max(logs.created_at) as last_at")
            ->groupBy('logs.event', 'logs.reason')
            ->orderByDesc('customers')
            ->get()
            ->map(fn (object $row) => [
                'event'     => $row->event,
                'label'     => self::eventLabels()[$row->event] ?? $row->event,
                'reason'    => self::reasonLabel($row->reason),
                'times'     => (int)$row->times,
                'customers' => (int)$row->customers,
                'last_at'   => $row->last_at,
            ])->all();

        $daily = self::logs($organisation)
            ->whereIn('logs.event', [CustomerCompanyDetailsLog::PAGE_OPENED, CustomerCompanyDetailsLog::SENT_TO_ACCOUNT, CustomerCompanyDetailsLog::SAVED, ...self::PROBLEMS])
            ->whereExists(fn (QueryBuilderBase $request) => $request->selectRaw('1')->from('customer_company_details_logs as requests')
                ->whereColumn('requests.customer_id', 'logs.customer_id')
                ->whereColumn('requests.created_at', '<=', 'logs.created_at')
                ->where('requests.event', CustomerCompanyDetailsLog::EMAIL_SENT))
            ->selectRaw("(logs.created_at at time zone '".self::TIMEZONE."')::date as day")
            ->selectRaw("count(distinct logs.customer_id) filter (where logs.event in ('page_opened', 'sent_to_account')) as visited")
            ->selectRaw("count(distinct logs.customer_id) filter (where logs.event = 'saved') as saved")
            ->selectRaw("count(distinct logs.customer_id) filter (where logs.event in ('save_refused', 'link_rejected', 'error')) as problems")
            ->groupByRaw('1')
            ->get()
            ->keyBy('day');
        $firstDay = $rows->min('sent_on');
        $days     = $firstDay ? collect(CarbonPeriod::create($firstDay, now(self::TIMEZONE)->toDateString()))->map(fn ($day) => $day->toDateString()) : collect();

        return [
            'totals'   => $totals($rows),
            'waves'    => $grouped('sent_on')->sortKeys()->values()->all(),
            'shops'    => $grouped('shop')->sortByDesc('sent')->values()->all(),
            'problems' => $problems,
            'daily'    => $days->map(fn (string $day) => [
                'day'      => $day,
                'visited'  => (int)($daily[$day]->visited ?? 0),
                'saved'    => (int)($daily[$day]->saved ?? 0),
                'problems' => (int)($daily[$day]->problems ?? 0),
            ])->values()->all(),
        ];
    }

    /**
     * The latest details each customer sent that the register could not confirm, while we still do not hold them.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function toCheck(Organisation $organisation): array
    {
        return CustomerCompanyDetailsLog::query()
            ->where('event', CustomerCompanyDetailsLog::SENT_FOR_CHECK)
            ->whereHas('customer', fn (Builder $customer) => $customer->where('organisation_id', $organisation->id)->whereNull('deleted_at'))
            ->with(['customer.shop', 'customer.taxNumber'])
            ->latest('id')
            ->get()
            ->unique('customer_id')
            ->map(function (CustomerCompanyDetailsLog $log) use ($organisation) {
                $customer = $log->customer;
                $held     = [
                    'ico'        => VerifyCustomerDic::ico($customer),
                    'dic'        => UpdateRetinaCustomer::dicFor($customer),
                    'vat_number' => $customer->taxNumber?->number,
                ];
                $digits   = fn (?string $value, string $field) => str_pad((string)preg_replace('/\D/', '', (string)$value), $field === 'ico' ? 8 : 0, '0', STR_PAD_LEFT);
                $typed    = collect(Arr::get($log->data, 'input', []))
                    ->filter(fn (string $value, string $field) => preg_match('/\d/', $value) && $digits($value, $field) !== $digits($held[$field] ?? null, $field));
                $isConfirmed = in_array(Arr::get($customer->data ?? [], 'dic_verification.status'), [VerifyCustomerDic::MATCHED, VerifyCustomerDic::FILLED], true);

                return $isConfirmed || $typed->isEmpty() ? null : [
                    'id'             => $log->id,
                    'created_at'     => $log->created_at,
                    'reference'      => $customer->reference,
                    'name'           => $customer->company_name ?: $customer->name,
                    'typed'          => $typed->all(),
                    'held'           => array_filter($held),
                    'reason_label'   => self::reasonLabel($log->reason),
                    'registered'     => Arr::get($log->data, 'registered'),
                    'customer_route' => [
                        'name'       => 'grp.org.shops.show.crm.customers.show',
                        'parameters' => [$organisation->slug, $customer->shop->slug, $customer->slug],
                    ],
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function handle(Organisation $organisation, bool $onlyProblems = false): LengthAwarePaginator
    {
        $search = AllowedFilter::callback('global', function (Builder $query, mixed $value) {
            $value = trim((string)$value);
            $query->where(fn (Builder $query) => $query
                ->whereWith('customers.reference', $value)
                ->orWhereWith('customers.name', $value)
                ->orWhereWith('customers.company_name', $value));
        });

        $query = CustomerCompanyDetailsLog::query()
            ->join('customers', 'customers.id', '=', 'customer_company_details_logs.customer_id')
            ->join('shops', 'shops.id', '=', 'customers.shop_id')
            ->leftJoin('dispatched_emails', 'dispatched_emails.id', '=', 'customer_company_details_logs.dispatched_email_id')
            ->where('customers.organisation_id', $organisation->id)
            ->when($onlyProblems, fn (Builder $query) => $query->whereIn('customer_company_details_logs.event', self::PROBLEMS))
            ->select([
                'customer_company_details_logs.*',
                'customers.reference',
                'customers.slug as customer_slug',
                'customers.name',
                'customers.company_name',
                'shops.code as shop_code',
                'shops.slug as shop_slug',
                'dispatched_emails.state as email_state',
            ]);

        return QueryBuilder::for($query)
            ->defaultSort('-id')
            ->allowedSorts([\Spatie\QueryBuilder\AllowedSort::field('id', 'customer_company_details_logs.id')])
            ->allowedFilters([$search])
            ->withPaginator(null, tableName: request()->route()?->getName())
            ->withQueryString();
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->withGlobalSearch()
                ->withLabelRecord([__('record'), __('records')])
                ->withEmptyState(['title' => __('Nothing has happened yet')])
                ->column(key: 'id', label: __('When'), sortable: true)
                ->column(key: 'reference', label: __('Customer'))
                ->column(key: 'shop_code', label: __('Shop'))
                ->column(key: 'event', label: __('What happened'))
                ->column(key: 'details', label: __('Details'))
                ->defaultSort('-id');
        };
    }

    public function asController(Organisation $organisation, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisation($organisation, $request);
        abort_unless(self::appliesTo($organisation), 404);
        $this->onlyProblems = $request->query('show') === 'problems';

        return $this->handle($organisation, $this->onlyProblems);
    }

    public function htmlResponse(LengthAwarePaginator $logs, ActionRequest $request): Response
    {
        $title  = __('Company details requests');
        $states = DispatchedEmailStateEnum::labels();

        return Inertia::render(
            'Org/Accounting/CompanyDetailsRequests',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->getName(), $request->route()->originalParameters()),
                'title'       => $title,
                'pageHead'    => [
                    'icon'  => ['fal', 'fa-envelope-open-text'],
                    'title' => $title,
                ],
                'summary'      => fn () => self::summary($this->organisation),
                'toCheck'      => fn () => self::toCheck($this->organisation),
                'onlyProblems' => $this->onlyProblems,
                'data'         => $logs->through(fn (CustomerCompanyDetailsLog $log) => [
                    'id'             => $log->id,
                    'created_at'     => $log->created_at,
                    'reference'      => $log->reference,
                    'name'           => $log->company_name ?: $log->name,
                    'shop_code'      => $log->shop_code,
                    'event'          => $log->event,
                    'event_label'    => self::eventLabels()[$log->event] ?? $log->event,
                    'reason_label'   => self::reasonLabel($log->reason),
                    'email_state'    => $log->email_state ? ($states[$log->email_state] ?? $log->email_state) : null,
                    'input'          => Arr::get($log->data, 'input', []),
                    'changes'        => Arr::get($log->data, 'changes', []),
                    'messages'       => Arr::flatten(Arr::get($log->data, 'messages', [])),
                    'exception'      => Arr::get($log->data, 'exception'),
                    'user_agent'     => Arr::get($log->data, 'user_agent'),
                    'customer_route' => [
                        'name'       => 'grp.org.shops.show.crm.customers.show',
                        'parameters' => [$this->organisation->slug, $log->shop_slug, $log->customer_slug],
                    ],
                ]),
            ]
        )->table($this->tableStructure());
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return array_merge(
            ShowAccountingDashboard::make()->getBreadcrumbs('grp.org.accounting.dashboard', $routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => $routeName, 'parameters' => $routeParameters],
                        'label' => __('Company details requests'),
                        'icon'  => 'fal fa-bars',
                    ],
                ],
            ]
        );
    }
}
