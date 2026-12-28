<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 04 Dec 2023 16:15:10 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Organisation;

use Illuminate\Support\Carbon;
use App\Actions\Accounting\EInvoice\SendEInvoice;
use App\Actions\Helpers\Address\UpdateAddress;
use App\Actions\Helpers\Media\SaveModelImage;
use App\Actions\OrgAction;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Comms\Ses\SesRegionEnum;
use App\Models\Catalogue\PreferredShipping;
use App\Models\HumanResources\WorkSchedule;
use App\Models\HumanResources\WorkScheduleDay;
use App\Models\SysAdmin\Organisation;
use App\Rules\Phone;
use App\Rules\ValidAddress;
use Illuminate\Http\UploadedFile;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\File;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\HumanResources\WorkSchedule\UpdateWorkSchedule;

class UpdateOrganisation extends OrgAction
{
    use WithActionUpdate;
    use WithNoStrictRules;

    /**
     * A plain Y-m-d is kept as it is; a timestamp from a browser in another timezone is read as the day it is in the organisation.
     */
    private function startsOnDate(Organisation $organisation, string $startsOn): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startsOn)) {
            return $startsOn;
        }

        return Carbon::parse($startsOn)->setTimezone($organisation->timezone?->name ?? 'UTC')->toDateString();
    }

    public function handle(Organisation $organisation, array $modelData): Organisation
    {
        if (Arr::has($modelData, 'ui_name')) {
            data_set($modelData, "settings.ui.name", Arr::pull($modelData, 'ui_name'));
        }
        if (Arr::has($modelData, 'google_client_id')) {
            data_set($modelData, "settings.google.id", Arr::pull($modelData, 'google_client_id'));
        }
        if (Arr::has($modelData, 'google_client_secret')) {
            data_set($modelData, "settings.google.secret", Arr::pull($modelData, 'google_client_secret'));
        }
        if (Arr::has($modelData, 'google_drive_folder_key')) {
            data_set($modelData, "settings.google.drive.folder", Arr::pull($modelData, 'google_drive_folder_key'));
        }

        if (Arr::has($modelData, 'access_id')) {
            data_set($modelData, "settings.email.provider.failover.access_id", Arr::pull($modelData, 'access_id'));
        }
        if (Arr::has($modelData, 'access_key')) {
            data_set($modelData, "settings.email.provider.failover.access_key", Arr::pull($modelData, 'access_key'));
        }
        if (Arr::has($modelData, 'region')) {
            data_set($modelData, "settings.email.provider.failover.region", Arr::pull($modelData, 'region'));
        }

        if (Arr::has($modelData, 'customer_notification_access_id')) {
            data_set($modelData, "settings.email.provider.customer_notification.access_id", Arr::pull($modelData, 'customer_notification_access_id'));
        }
        if (Arr::has($modelData, 'customer_notification_access_key')) {
            data_set($modelData, "settings.email.provider.customer_notification.access_key", Arr::pull($modelData, 'customer_notification_access_key'));
        }
        if (Arr::has($modelData, 'customer_notification_region')) {
            data_set($modelData, "settings.email.provider.customer_notification.region", Arr::pull($modelData, 'customer_notification_region'));
        }

        if (Arr::has($modelData, 'meta_access_key')) {
            data_set($modelData, "settings.meta.access_key", Arr::pull($modelData, 'meta_access_key'));
        }

        if (Arr::has($modelData, 'meta_app_id')) {
            data_set($modelData, "settings.meta.app_id", Arr::pull($modelData, 'meta_app_id'));
        }

        if (Arr::has($modelData, 'meta_app_secret')) {
            data_set($modelData, "settings.meta.app_secret", Arr::pull($modelData, 'meta_app_secret'));
        }

        if (Arr::has($modelData, 'meta_embedded_signup_config_id')) {
            data_set($modelData, "settings.meta.embedded_signup_config_id", Arr::pull($modelData, 'meta_embedded_signup_config_id'));
        }


        if (Arr::has($modelData, 'show_omega')) {
            data_set($modelData, "settings.invoice_export.show_omega", Arr::pull($modelData, 'show_omega'));
        }

        if (Arr::has($modelData, 'attach_isdoc_to_pdf')) {
            data_set($modelData, "settings.invoice_export.attach_isdoc_to_pdf", Arr::pull($modelData, 'attach_isdoc_to_pdf'));
        }

        if (Arr::has($modelData, 'e_invoice_starts_on')) {
            $startsOn = Arr::pull($modelData, 'e_invoice_starts_on');
            data_set($modelData, 'settings.e_invoicing.starts_on', $startsOn ? $this->startsOnDate($organisation, (string)$startsOn) : null);
        }

        if (Arr::has($modelData, 'e_invoice_countries')) {
            data_set($modelData, 'settings.e_invoicing.countries', array_values(array_unique(Arr::pull($modelData, 'e_invoice_countries') ?? [])));
        }

        if (Arr::has($modelData, 'e_invoice_alert_user_ids')) {
            data_set($modelData, 'settings.e_invoicing.alert_user_ids', array_values(array_unique(array_map('intval', Arr::pull($modelData, 'e_invoice_alert_user_ids') ?? []))));
        }

        if (Arr::has($modelData, 'order_release')) {
            $orderRelease = Arr::pull($modelData, 'order_release');
            data_set($modelData, 'settings.order_release.except_countries', (bool)Arr::get($orderRelease, 'except_countries'));
            data_set($modelData, 'settings.order_release.hold_countries', array_values(array_unique(Arr::get($orderRelease, 'countries') ?? [])));
            data_set($modelData, 'settings.order_release.new_customers_only', (bool)Arr::get($orderRelease, 'new_customers_only', true));
            data_set($modelData, 'settings.order_release.exclude_dropshipping', (bool)Arr::get($orderRelease, 'exclude_dropshipping', false));
        }

        if (Arr::has($modelData, 'show_tax_liability_date')) {
            data_set($modelData, "settings.invoicing.show_tax_liability_date", Arr::pull($modelData, 'show_tax_liability_date'));
        }

        if (Arr::has($modelData, 'staff_chat_crm_user_ids')) {
            data_set($modelData, 'settings.staff_chat.crm_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'staff_chat_crm_user_ids'))));
        }

        if (Arr::has($modelData, 'staff_chat_warehouse_user_ids')) {
            data_set($modelData, 'settings.staff_chat.warehouse_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'staff_chat_warehouse_user_ids'))));
        }

        if (Arr::has($modelData, 'staff_chat_crm_backup_user_ids')) {
            data_set($modelData, 'settings.staff_chat.crm_backup_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'staff_chat_crm_backup_user_ids'))));
        }

        if (Arr::has($modelData, 'sales_leads_manager_user_ids')) {
            data_set($modelData, 'settings.sales_leads.manager_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'sales_leads_manager_user_ids') ?? [])));
        }

        if (Arr::has($modelData, 'sales_leads_threshold_eur')) {
            $threshold = Arr::pull($modelData, 'sales_leads_threshold_eur');
            data_set($modelData, 'settings.sales_leads.threshold_eur', is_numeric($threshold) && (float) $threshold > 0 ? (float) $threshold : null);
        }

        if (Arr::has($modelData, 'pallet_ledger_org_stock_ids')) {
            data_set($modelData, 'settings.pallet_ledger.org_stock_ids', array_values(array_unique(array_map('intval', Arr::pull($modelData, 'pallet_ledger_org_stock_ids') ?? []))));
        }

        if (Arr::has($modelData, 'pallet_ledger_recharge_asset_ids')) {
            data_set($modelData, 'settings.pallet_ledger.recharge_asset_ids', array_values(array_unique(array_map('intval', Arr::pull($modelData, 'pallet_ledger_recharge_asset_ids') ?? []))));
        }

        foreach (['stock_deliveries', 'fulfilment_deliveries'] as $palletGoodsInKind) {
            if (Arr::has($modelData, "pallet_ledger_goods_in_required_$palletGoodsInKind")) {
                data_set($modelData, "settings.pallet_ledger.goods_in_required_$palletGoodsInKind", (bool) Arr::pull($modelData, "pallet_ledger_goods_in_required_$palletGoodsInKind"));
            }
        }

        if (Arr::has($modelData, 'restock_questions_enabled')) {
            data_set($modelData, 'settings.restock_questions.enabled', (bool) Arr::pull($modelData, 'restock_questions_enabled'));
        }

        if (Arr::has($modelData, 'restock_questions_user_ids')) {
            data_set($modelData, 'settings.restock_questions.user_ids', array_values(array_map('intval', Arr::pull($modelData, 'restock_questions_user_ids') ?? [])));
        }

        if (Arr::has($modelData, 'staff_chat_warehouse_backup_user_ids')) {
            data_set($modelData, 'settings.staff_chat.warehouse_backup_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'staff_chat_warehouse_backup_user_ids'))));
        }

        if (Arr::has($modelData, 'procurement_shop_ids')) {
            data_set($modelData, 'settings.procurement.shop_ids', array_values(array_unique(array_map('intval', Arr::pull($modelData, 'procurement_shop_ids')))));
        }

        foreach (['delivery_tolerance_percentage', 'delivery_tolerance_amount'] as $toleranceField) {
            if (Arr::has($modelData, $toleranceField)) {
                data_set($modelData, 'settings.procurement.'.$toleranceField, (float) Arr::pull($modelData, $toleranceField));
            }
        }

        if (Arr::has($modelData, 'procurement_shop_id')) {
            data_set($modelData, 'settings.procurement.shop_id', Arr::pull($modelData, 'procurement_shop_id'));
        }

        if (Arr::has($modelData, 'default_shelf_life_days')) {
            data_set($modelData, 'settings.make_queue.default_shelf_life_days', (int) Arr::pull($modelData, 'default_shelf_life_days'));
        }

        if (Arr::has($modelData, 'margin_break_even_pct')) {
            data_set($modelData, 'settings.margins.break_even_pct', (float) Arr::pull($modelData, 'margin_break_even_pct'));
        }

        if (Arr::has($modelData, 'allow_waiting')) {
            data_set($modelData, 'settings.orders.allow_waiting', Arr::pull($modelData, 'allow_waiting'));
        }

        if (Arr::has($modelData, 'allow_picker_set_not_picked')) {
            data_set($modelData, 'settings.orders.allow_picker_set_not_picked', Arr::pull($modelData, 'allow_picker_set_not_picked'));
        }

        if (Arr::has($modelData, 'allow_stock_controller_set_not_picked')) {
            data_set($modelData, 'settings.orders.allow_stock_controller_set_not_picked', Arr::pull($modelData, 'allow_stock_controller_set_not_picked'));
        }

        if (Arr::has($modelData, 'allow_picker_choose_location')) {
            data_set($modelData, 'settings.orders.allow_picker_choose_location', Arr::pull($modelData, 'allow_picker_choose_location'));
        }

        if (Arr::has($modelData, 'allow_scan_to_pick')) {
            data_set($modelData, 'settings.orders.allow_scan_to_pick', Arr::pull($modelData, 'allow_scan_to_pick'));
        }

        if (Arr::has($modelData, 'compliance_buffer_days')) {
            data_set($modelData, 'settings.procurement.compliance_buffer_days', Arr::pull($modelData, 'compliance_buffer_days'));
        }

        if (Arr::has($modelData, 'purchase_order_cc')) {
            data_set($modelData, 'settings.procurement.purchase_order_cc', self::emailList(Arr::pull($modelData, 'purchase_order_cc')));
        }

        foreach (['name', 'address', 'email', 'role', 'short', 'code', 'position'] as $operatorField) {
            if (Arr::has($modelData, 'gpsr_operator_'.$operatorField)) {
                data_set($modelData, 'settings.gpsr.operator.'.$operatorField, Arr::pull($modelData, 'gpsr_operator_'.$operatorField));
            }
        }

        foreach (['eu', 'uk'] as $market) {
            if (Arr::has($modelData, "gpsr_{$market}_responsible_organisation_id")) {
                data_set($modelData, "settings.gpsr.{$market}_responsible_organisation_id", Arr::pull($modelData, "gpsr_{$market}_responsible_organisation_id"));
            }
        }

        if (Arr::has($modelData, 'allow_scan_to_pack')) {
            data_set($modelData, 'settings.orders.allow_scan_to_pack', Arr::pull($modelData, 'allow_scan_to_pack'));
        }

        if (Arr::has($modelData, 'box_packing_list')) {
            data_set($modelData, 'settings.dispatching.box_packing_list', Arr::pull($modelData, 'box_packing_list'));
        }

        if (Arr::has($modelData, 'box_packing_list_destinations')) {
            data_set($modelData, 'settings.dispatching.box_packing_list_destinations', collect(Arr::pull($modelData, 'box_packing_list_destinations'))
                ->map(fn (array $rule) => [
                    'country_id' => Arr::get($rule, 'country_id'),
                    'postcode'   => Arr::get($rule, 'postcode') ?: null,
                ])
                ->values()
                ->all());
        }


        if (Arr::has($modelData, 'address')) {
            $addressData = Arr::get($modelData, 'address');
            Arr::forget($modelData, 'address');
            $previousAddress = $this->addressLeaves('address', $organisation->address);
            UpdateAddress::run($organisation->address, $addressData);
            $this->recordJsonChanges($organisation, $previousAddress, $this->addressLeaves('address', $organisation->address()->first()));
            $organisation->updateQuietly(
                [
                    'location' => $organisation->address->getLocation()
                ]
            );
        }

        if (Arr::has($modelData, 'logo')) {
            /** @var UploadedFile $image */
            $image = Arr::get($modelData, 'logo');
            data_forget($modelData, 'logo');
            $imageData    = [
                'path'         => $image->getPathName(),
                'originalName' => $image->getClientOriginalName(),
                'extension'    => $image->getClientOriginalExtension(),
            ];
            $previousLogo = $organisation->image;
            $organisation = SaveModelImage::run(
                model: $organisation,
                imageData: $imageData,
                scope: 'logo'
            );
            $this->recordImageChange($organisation, 'logo', $previousLogo, $organisation->image);
        }

        if (Arr::has($modelData, 'working_hours')) {
            $workingHours = Arr::pull($modelData, 'working_hours');
            $workSchedule = $organisation->workSchedules()->first();
            if ($workSchedule) {
                $previousWorkingHours = $this->workingHoursLeaves($workSchedule);
                app(UpdateWorkSchedule::class)->action($organisation, $workSchedule, ['working_hours' => $workingHours]);
                $this->recordJsonChanges($organisation, $previousWorkingHours, $this->workingHoursLeaves($workSchedule));
            }
        }

        if (Arr::has($modelData, 'time_format')) {
            data_set($modelData, 'settings.time_format', Arr::pull($modelData, 'time_format'));
        }

        if (Arr::has($modelData, 'hr_annual_leave_days')) {
            data_set($modelData, "settings.hr.leave_quota.annual_leave_days", Arr::pull($modelData, 'hr_annual_leave_days'));
        }

        foreach (['hr_leave_from_age' => 'from_age', 'hr_leave_days_from_age' => 'days_from_age', 'hr_leave_child_carer_days' => 'child_carer_days'] as $field => $key) {
            if (Arr::has($modelData, $field)) {
                data_set($modelData, "settings.hr.leave_quota.$key", Arr::pull($modelData, $field));
            }
        }

        if (Arr::has($modelData, 'hr_probation_period_days')) {
            data_set($modelData, "settings.hr.probation_period_days", Arr::pull($modelData, 'hr_probation_period_days'));
        }

        if (Arr::has($modelData, 'banned_countries')) {
            $bannedCountries = Arr::pull($modelData, 'banned_countries');
            data_set($modelData, 'banned_country_regions', Arr::get($bannedCountries, 'banned_list', []));
        }

        if (Arr::has($modelData, 'preferred_shipping')) {
            $preferredShippingRows = Arr::pull($modelData, 'preferred_shipping');

            $importantPerScope = collect($preferredShippingRows)->where('important', true)->countBy(fn ($row) => implode('|', [
                Arr::get($row, 'trade_scope', 'b2b'),
                Arr::get($row, 'shop_id'),
                (int) Arr::get($row, 'priority_only', false),
                Arr::get($row, 'country_id'),
                strtoupper(preg_replace('/\s+/', '', Arr::get($row, 'postcode') ?? '')),
                Arr::get($row, 'min_weight'),
                Arr::get($row, 'max_weight'),
            ]));
            if ($importantPerScope->max() > 1) {
                throw ValidationException::withMessages(['preferred_shipping' => __('Only one rule per destination can be marked as important')]);
            }

            $previousPreferredShipping = $this->preferredShippingLeaves($organisation);
            PreferredShipping::withoutAuditing(fn () => $this->savePreferredShipping($organisation, $preferredShippingRows));
            $this->recordJsonChanges($organisation, $previousPreferredShipping, $this->preferredShippingLeaves($organisation));
        }

        $previousBannedCountries = $organisation->banned_country_regions;

        $organisation = $this->update($organisation, $modelData, ['data', 'settings']);

        if (Arr::has($modelData, 'banned_country_regions')) {
            $this->recordJsonChanges(
                $organisation,
                $this->dotJsonLeaves(['banned_countries' => $previousBannedCountries ?? []]),
                $this->dotJsonLeaves(['banned_countries' => $organisation->banned_country_regions ?? []])
            );
        }

        $organisation->refresh();


        return $organisation;
    }


    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function savePreferredShipping(Organisation $organisation, array $rows): void
    {
        $keptIds = [];
        foreach ($rows as $row) {
            $rowData = Arr::only($row, ['shipper_id', 'shop_id', 'country_id', 'postcode', 'important', 'priority_only', 'trade_scope', 'min_weight', 'max_weight', 'volumetric_divisor']);

            $preferredShipping = Arr::get($row, 'id') ? $organisation->preferredShippings()->find($row['id']) : null;
            if ($preferredShipping) {
                $preferredShipping->update($rowData);
            } else {
                data_set($rowData, 'group_id', $organisation->group_id);
                $preferredShipping = $organisation->preferredShippings()->create($rowData);
            }
            $keptIds[] = $preferredShipping->id;
        }

        foreach ($organisation->preferredShippings()->whereNotIn('id', $keptIds)->get() as $obsoleteRule) {
            $obsoleteRule->delete();
        }
    }

    /**
     * The rules are recorded on the organisation, by name, because its changelog does not list the history of each rule.
     *
     * @return array<string, mixed>
     */
    private function preferredShippingLeaves(Organisation $organisation): array
    {
        $rules = $organisation->preferredShippings()->with(['shipper', 'shop', 'country'])->orderBy('id')->get()
            ->mapWithKeys(fn (PreferredShipping $rule) => ["rule_$rule->id" => [
                'shipper' => $rule->shipper?->name,
                'shop'    => $rule->shop?->code,
                'country' => $rule->country?->name,
                ...$rule->only(['postcode', 'important', 'priority_only', 'trade_scope', 'min_weight', 'max_weight', 'volumetric_divisor']),
            ]])
            ->all();

        return $this->dotJsonLeaves(['preferred_shipping' => $rules]);
    }

    /**
     * A day that is switched off and a day that was never set up both mean nobody works, so neither has a value.
     *
     * @return array<string, string|int|null>
     */
    private function workingHoursLeaves(WorkSchedule $workSchedule): array
    {
        return $workSchedule->days()->with('breaks')->where('is_working_day', true)->orderBy('day_of_week')->get()
            ->mapWithKeys(function (WorkScheduleDay $day) {
                $parts = [substr($day->start_time, 0, 5).' - '.substr($day->end_time, 0, 5)];

                foreach ($day->breaks->sortBy('start_time') as $break) {
                    $parts[] = trim("$break->break_name {$break->start_time->format('H:i')} - {$break->end_time->format('H:i')}").($break->is_paid ? ' (paid)' : ' (unpaid)');
                }

                $key = 'working_hours.'.Carbon::getDays()[$day->day_of_week % 7];

                return [$key => implode(', ', $parts), "$key.unpaid_break_minutes" => $day->unpaid_break_minutes];
            })
            ->all();
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if (collect($request->keys())->contains(fn (string $key) => str_starts_with($key, 'gpsr_')) && !$request->user()->authTo('sysadmin.edit')) {
            return false;
        }

        return $request->user()->authTo(
            [
                'org-admin.'.$this->organisation->id
            ]
        );
    }

    /**
     * @return array<int, string>
     */
    public static function emailList(?string $emails): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $email) => Str::lower(trim($email)), preg_split('/[\s,;]+/', (string) $emails)))));
    }

    private function hasGpsrOperatorRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ($value && !Organisation::find($value)?->getGpsrOperator()) {
                $fail(__('That organisation has no importer details yet.'));
            }
        };
    }

    private function canAllEditAccountsRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (is_array($value) && collect($value)->diff(SendEInvoice::accountsEditors($this->organisation)->pluck('id'))->isNotEmpty()) {
                $fail(__('Only active people who can edit the accounts of this organisation can be chosen.'));
            }
        };
    }

    public function rules(): array
    {
        $rules = [
            'name'                                  => ['sometimes', 'required', 'string', 'max:255'],
            'ui_name'                               => ['sometimes', 'required', 'string', 'max:32'],
            'contact_name'                          => ['sometimes', 'string', 'max:255'],
            'google_client_id'                      => ['sometimes', 'string'],
            'google_client_secret'                  => ['sometimes', 'string'],
            'show_omega'                            => ['sometimes', 'boolean'],
            'attach_isdoc_to_pdf'                   => ['sometimes', 'boolean'],
            'show_tax_liability_date'               => ['sometimes', 'boolean'],
            'e_invoice_countries'                   => ['sometimes', 'nullable', 'array'],
            'e_invoice_starts_on'                   => ['sometimes', 'nullable', 'date'],
            'e_invoice_countries.*'                 => ['string', Rule::exists('countries', 'code')],
            'e_invoice_alert_user_ids'              => ['sometimes', 'nullable', 'array', $this->canAllEditAccountsRule()],
            'e_invoice_alert_user_ids.*'            => ['integer'],
            'order_release'                         => ['sometimes', 'array'],
            'order_release.except_countries'        => ['required_with:order_release', 'boolean'],
            'order_release.countries'               => ['present_with:order_release', 'nullable', 'array'],
            'order_release.new_customers_only'      => ['sometimes', 'boolean'],
            'order_release.exclude_dropshipping'    => ['sometimes', 'boolean'],
            'order_release.countries.*'             => ['string', Rule::exists('countries', 'code')],
            'google_drive_folder_key'               => ['sometimes', 'string'],
            'access_id'                             => ['sometimes', 'string', 'nullable'],
            'access_key'                            => ['sometimes', 'string', 'nullable'],
            'region'                                => ['sometimes', 'nullable', Rule::enum(SesRegionEnum::class)],
            'customer_notification_access_id'       => ['sometimes', 'string', 'nullable'],
            'customer_notification_access_key'      => ['sometimes', 'string', 'nullable'],
            'customer_notification_region'          => ['sometimes', 'nullable', Rule::enum(SesRegionEnum::class)],
            'meta_access_key'                       => ['sometimes', 'string', 'nullable'],
            'meta_app_id'                           => ['sometimes', 'string', 'nullable'],
            'meta_app_secret'                       => ['sometimes', 'string', 'nullable'],
            'meta_embedded_signup_config_id'        => ['sometimes', 'string', 'nullable'],
            'address'                               => ['sometimes', 'required', new ValidAddress(requireFullAddress: !$this->asAction)],
            'language_id'                           => ['sometimes', 'exists:languages,id'],
            'timezone_id'                           => ['sometimes', 'exists:timezones,id'],
            'time_format'                           => ['sometimes', Rule::in(Organisation::TIME_FORMATS)],
            'currency_id'                           => ['sometimes', 'exists:currencies,id'],
            'email'                                 => ['sometimes', 'nullable', 'email'],
            'phone'                                 => ['sometimes', 'nullable', new Phone()],
            'logo'                                  => [
                'sometimes',
                'nullable',
                File::image()
                    ->max(12 * 1024)
            ],
            'colour'                                => ['sometimes', 'string'],
            'working_hours'                         => ['sometimes', 'array'],
            'hr_annual_leave_days'                  => ['sometimes', 'required', 'integer', 'min:0', 'max:365'],
            'hr_leave_from_age'                     => ['sometimes', 'nullable', 'integer', 'min:15', 'max:100'],
            'hr_leave_days_from_age'                => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'hr_leave_child_carer_days'             => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'hr_probation_period_days'              => ['sometimes', 'required', 'integer', 'min:0', 'max:365'],
            'allow_waiting'                         => ['sometimes', 'boolean'],
            'margin_break_even_pct'                 => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'default_shelf_life_days'               => ['sometimes', 'integer', 'min:1', 'max:3650'],
            'delivery_tolerance_percentage'         => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'delivery_tolerance_amount'             => ['sometimes', 'numeric', 'min:0'],
            'procurement_shop_ids'                  => ['sometimes', 'array'],
            'procurement_shop_ids.*'                => ['integer', Rule::exists('shops', 'id')->where('organisation_id', $this->organisation->id)->whereNot('type', ShopTypeEnum::EXTERNAL->value)],
            'procurement_shop_id'                   => ['sometimes', 'nullable', 'integer', Rule::exists('shops', 'id')->where('organisation_id', $this->organisation->id)],
            'allow_picker_set_not_picked'           => ['sometimes', 'boolean'],
            'allow_stock_controller_set_not_picked' => ['sometimes', 'boolean'],
            'allow_picker_choose_location'          => ['sometimes', 'boolean'],
            'allow_scan_to_pick'                    => ['sometimes', 'boolean'],
            'allow_scan_to_pack'                    => ['sometimes', 'boolean'],
            'compliance_buffer_days'                => ['sometimes', 'integer', 'min:0', 'max:120'],
            'gpsr_operator_name'                    => ['sometimes', 'required', 'string', 'max:255'],
            'gpsr_operator_address'                 => ['sometimes', 'required', 'string', 'max:255'],
            'gpsr_operator_email'                   => ['sometimes', 'nullable', 'email'],
            'gpsr_operator_role'                    => ['sometimes', 'nullable', 'string', 'max:64'],
            'gpsr_operator_short'                   => ['sometimes', 'nullable', 'string', 'max:64'],
            'gpsr_operator_code'                    => ['sometimes', 'nullable', 'string', 'max:8'],
            'gpsr_operator_position'                => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99'],
            'gpsr_eu_responsible_organisation_id'   => ['sometimes', 'nullable', Rule::exists('organisations', 'id')->where('group_id', $this->organisation->group_id), $this->hasGpsrOperatorRule()],
            'gpsr_uk_responsible_organisation_id'   => ['sometimes', 'nullable', Rule::exists('organisations', 'id')->where('group_id', $this->organisation->group_id), $this->hasGpsrOperatorRule()],
            'purchase_order_cc'                     => [
                'sometimes',
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) {
                    foreach (self::emailList($value) as $email) {
                        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $fail(__(':email is not a valid email address.', ['email' => $email]));
                        }
                    }
                },
            ],
            'staff_chat_crm_user_ids'               => ['sometimes', 'array'],
            'staff_chat_crm_user_ids.*'              => ['integer', Rule::exists('users', 'id')->where('group_id', $this->organisation->group_id)],
            'staff_chat_warehouse_user_ids'         => ['sometimes', 'array'],
            'staff_chat_warehouse_user_ids.*'        => ['integer', Rule::exists('users', 'id')->where('group_id', $this->organisation->group_id)],
            'staff_chat_crm_backup_user_ids'         => ['sometimes', 'array'],
            'staff_chat_crm_backup_user_ids.*'       => ['integer', Rule::exists('users', 'id')->where('group_id', $this->organisation->group_id)],
            'sales_leads_manager_user_ids'          => ['sometimes', 'nullable', 'array', 'max:5'],
            'sales_leads_manager_user_ids.*'         => ['integer', Rule::exists('users', 'id')->where('group_id', $this->organisation->group_id)->where('status', true)],
            'sales_leads_threshold_eur'             => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'restock_questions_enabled'             => ['sometimes', 'boolean'],
            'pallet_ledger_org_stock_ids'           => ['sometimes', 'nullable', 'array', 'max:20'],
            'pallet_ledger_org_stock_ids.*'         => ['integer', Rule::exists('org_stocks', 'id')->where('organisation_id', $this->organisation->id)],
            'pallet_ledger_recharge_asset_ids'      => ['sometimes', 'nullable', 'array', 'max:20'],
            'pallet_ledger_recharge_asset_ids.*'    => ['integer', Rule::exists('assets', 'id')->where('organisation_id', $this->organisation->id)],
            'pallet_ledger_goods_in_required_stock_deliveries'      => ['sometimes', 'boolean'],
            'pallet_ledger_goods_in_required_fulfilment_deliveries' => ['sometimes', 'boolean'],
            'restock_questions_user_ids'            => ['sometimes', 'nullable', 'array', 'max:10'],
            'restock_questions_user_ids.*'          => ['integer', Rule::exists('users', 'id')->where('group_id', $this->organisation->group_id)->where('status', true)],
            'staff_chat_warehouse_backup_user_ids'   => ['sometimes', 'array'],
            'staff_chat_warehouse_backup_user_ids.*' => ['integer', Rule::exists('users', 'id')->where('group_id', $this->organisation->group_id)],
            'banned_countries'                      => ['sometimes', 'nullable', 'array'],
            'banned_countries.banned_list'          => ['sometimes', 'nullable', 'array'],
            'banned_countries.banned_list.*'        => ['required', 'array'],
            'banned_countries.banned_list.*.postcode' => ['sometimes', 'string', 'nullable'],
            'banned_countries.banned_list.*.billing'  => ['required', 'boolean'],
            'banned_countries.banned_list.*.delivery' => ['required', 'boolean'],
            'preferred_shipping'                      => ['sometimes', 'array'],
            'preferred_shipping.*.id'                 => ['sometimes', 'nullable', 'integer', Rule::exists('preferred_shippings', 'id')->where('organisation_id', $this->organisation->id)],
            'preferred_shipping.*.shop_id'            => ['sometimes', 'nullable', 'integer', Rule::exists('shops', 'id')->where('organisation_id', $this->organisation->id)],
            'preferred_shipping.*.shipper_id'         => ['required', 'integer', Rule::exists('shippers', 'id')->where('organisation_id', $this->organisation->id)],
            'preferred_shipping.*.country_id'         => ['sometimes', 'nullable', 'integer', Rule::exists('countries', 'id')->where('status', true)],
            'preferred_shipping.*.postcode'           => ['sometimes', 'nullable', 'string', 'max:255'],
            'preferred_shipping.*.important'          => ['sometimes', 'boolean'],
            'preferred_shipping.*.priority_only'      => ['sometimes', 'boolean'],
            'preferred_shipping.*.trade_scope'        => ['sometimes', Rule::in(['b2b', 'b2c'])],
            'preferred_shipping.*.min_weight'         => ['sometimes', 'nullable', 'integer', 'min:0'],
            'preferred_shipping.*.max_weight'         => ['sometimes', 'nullable', 'integer', 'min:1'],
            'preferred_shipping.*.volumetric_divisor' => ['sometimes', 'nullable', 'integer', 'between:1000,10000'],
            'box_packing_list'                           => ['sometimes', 'boolean'],
            'box_packing_list_destinations'              => ['sometimes', 'nullable', 'array'],
            'box_packing_list_destinations.*.country_id' => ['nullable', 'required_without:box_packing_list_destinations.*.postcode', 'integer', Rule::exists('countries', 'id')],
            'box_packing_list_destinations.*.postcode'   => ['nullable', 'required_without:box_packing_list_destinations.*.country_id', 'string', 'max:255'],
        ];

        if (!$this->strict) {
            $rules['source'] = ['sometimes', 'array'];
            $rules           = $this->noStrictUpdateRules($rules);
        }

        return $rules;
    }

    public function getValidationMessages(): array
    {
        return [
            'procurement_shop_ids.*.exists' => __('Only this organisation\'s own shops can be listed, not external ones.'),
            'preferred_shipping.*.shipper_id.required' => __('Pick a shipper, or delete the rule.'),
            'preferred_shipping.*.volumetric_divisor.between' => __('The volumetric number is between 1000 and 10000 (carriers use 5000 or 6000), or empty.'),
        ];
    }

    public function asController(Organisation $organisation, ActionRequest $request): Organisation
    {
        $this->initialisation($organisation, $request);

        return $this->handle(
            organisation: $organisation,
            modelData: $this->validatedData
        );
    }

    public function action(Organisation $organisation, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): Organisation
    {
        $this->strict = $strict;
        if (!$audit) {
            Organisation::disableAuditing();
        }
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisation($organisation, $modelData);

        return $this->handle($organisation, $this->validatedData);
    }
}
