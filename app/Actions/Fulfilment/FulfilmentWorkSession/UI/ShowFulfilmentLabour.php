<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentWorkSession\UI;

use App\Actions\Fulfilment\Fulfilment\UI\ShowFulfilment;
use App\Actions\Inventory\WarehouseTeam\UI\GetWarehouseTeamDashboard;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentLabourAuthorisation;
use App\Enums\Catalogue\Asset\AssetStateEnum;
use App\Enums\Fulfilment\FulfilmentCustomer\FulfilmentCustomerStatusEnum;
use App\Enums\Fulfilment\FulfilmentWorkSession\FulfilmentWorkSessionActivityEnum;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\UI\Fulfilment\FulfilmentLabourTabsEnum;
use App\Http\Resources\Fulfilment\FulfilmentWorkSessionsResource;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * Fulfilment labour (HELP-5242): the dashboard of who is on fulfilment work and what it takes from the warehouse, and
 * the list of the work recorded. Supervisors assign staff, stop and correct from here; the rest only look.
 */
class ShowFulfilmentLabour extends OrgAction
{
    use WithFulfilmentLabourAuthorisation;

    private string $period = 'today';

    private bool $canRecord = false;

    private bool $canCharge = false;

    public function authorize(ActionRequest $request): bool
    {
        $this->canRecord = self::canRecordFulfilmentLabour($request->user(), $this->fulfilment);
        $this->canCharge = $request->user()->authTo([
            "fulfilment-shop.{$this->fulfilment->id}.edit",
            "supervisor-fulfilment-shop.{$this->fulfilment->id}",
        ]);

        return self::canSeeFulfilmentLabour($request->user(), $this->fulfilment);
    }

    public function handle(Fulfilment $fulfilment): Fulfilment
    {
        return $fulfilment;
    }

    public function asController(Organisation $organisation, Fulfilment $fulfilment, ActionRequest $request): Fulfilment
    {
        $this->initialisationFromFulfilment($fulfilment, $request)->withTab(FulfilmentLabourTabsEnum::values());

        $period       = $request->input('period');
        $this->period = in_array($period, GetWarehouseTeamDashboard::PERIODS, true) ? $period : 'today';

        return $this->handle($fulfilment);
    }

    /**
     * Anybody still working in the organisation can be lent to fulfilment, so the picker is not limited to a
     * department; those clocked in now come first.
     *
     * @return Collection<int, array{id: int, name: string, is_clocked_in: bool}>
     */
    private function staff(Fulfilment $fulfilment): Collection
    {
        return DB::table('employees')
            ->where('employees.organisation_id', $fulfilment->organisation_id)
            ->whereIn('employees.state', [EmployeeStateEnum::WORKING->value, EmployeeStateEnum::LEAVING->value])
            ->whereNull('employees.deleted_at')
            ->select(['employees.id', 'employees.contact_name', 'employees.alias'])
            ->selectRaw(GetFulfilmentLabourDashboard::isClockedInSql().' as is_clocked_in')
            ->orderByDesc('is_clocked_in')
            ->orderBy('employees.contact_name')
            ->get()
            ->map(fn ($employee) => [
                'id'            => $employee->id,
                'name'          => $employee->contact_name ?: $employee->alias,
                'is_clocked_in' => (bool) $employee->is_clocked_in,
            ]);
    }

    /**
     * @return Collection<int, array{id: int, name: string}>
     */
    private function customers(Fulfilment $fulfilment): Collection
    {
        return DB::table('fulfilment_customers')
            ->join('customers', 'customers.id', '=', 'fulfilment_customers.customer_id')
            ->where('fulfilment_customers.fulfilment_id', $fulfilment->id)
            ->where('fulfilment_customers.status', '!=', FulfilmentCustomerStatusEnum::LOST->value)
            ->orderBy('customers.name')
            ->get(['fulfilment_customers.id', 'customers.name'])
            ->map(fn ($customer) => ['id' => $customer->id, 'name' => $customer->name]);
    }

    /**
     * The services a job can be charged as: the ones ChargeFulfilmentWorkSession accepts.
     *
     * @return Collection<int, array{id: int, code: string, name: string, price: float}>
     */
    private function services(Fulfilment $fulfilment): Collection
    {
        return DB::table('assets')
            ->where('shop_id', $fulfilment->shop_id)
            ->where('model_type', 'Service')
            ->where('state', AssetStateEnum::ACTIVE->value)
            ->whereNotNull('current_historic_asset_id')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'price'])
            ->map(fn ($service) => ['id' => $service->id, 'code' => $service->code, 'name' => $service->name, 'price' => (float) $service->price]);
    }

    public function htmlResponse(Fulfilment $fulfilment, ActionRequest $request): Response
    {
        $title     = __('Fulfilment labour');
        $dashboard = fn () => GetFulfilmentLabourDashboard::run($fulfilment, $this->period, $request->string('from')->value() ?: null, $request->string('to')->value() ?: null);
        $sessions  = fn () => FulfilmentWorkSessionsResource::collection(IndexFulfilmentWorkSessions::run($fulfilment, FulfilmentLabourTabsEnum::SESSIONS->value));

        return Inertia::render(
            'Org/Fulfilment/Labour',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => [
                        'icon'  => ['fal', 'fa-user-clock'],
                        'title' => $title,
                    ],
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => FulfilmentLabourTabsEnum::navigation(),
                ],
                'can_record'  => $this->canRecord,
                'timezone'    => $fulfilment->organisation->timezone->name ?? 'UTC',
                'activities'  => collect(FulfilmentWorkSessionActivityEnum::labels())->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
                'staff'       => $this->canRecord ? fn () => $this->staff($fulfilment) : [],
                'customers'   => $this->canRecord ? fn () => $this->customers($fulfilment) : [],
                'can_charge'  => $this->canCharge,
                'services'    => $this->canCharge ? fn () => $this->services($fulfilment) : [],
                'currency'    => $fulfilment->shop->currency->code,
                'routes'      => [
                    'store'  => [
                        'name'       => 'grp.models.fulfilment.work_sessions.store',
                        'parameters' => ['fulfilment' => $fulfilment->id],
                    ],
                    'update' => ['name' => 'grp.models.fulfilment_work_session.update'],
                    'delete' => ['name' => 'grp.models.fulfilment_work_session.delete'],
                    'charge'   => ['name' => 'grp.models.fulfilment_work_session.charge'],
                    'uncharge' => ['name' => 'grp.models.fulfilment_work_session.uncharge'],
                ],

                FulfilmentLabourTabsEnum::DASHBOARD->value => $this->tab == FulfilmentLabourTabsEnum::DASHBOARD->value ? $dashboard : Inertia::optional($dashboard),
                FulfilmentLabourTabsEnum::SESSIONS->value  => $this->tab == FulfilmentLabourTabsEnum::SESSIONS->value ? $sessions : Inertia::optional($sessions),
            ]
        )->table(IndexFulfilmentWorkSessions::make()->tableStructure($fulfilment, FulfilmentLabourTabsEnum::SESSIONS->value));
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowFulfilment::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.fulfilments.show.operations.labour',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Labour'),
                    ],
                ],
            ]
        );
    }
}
