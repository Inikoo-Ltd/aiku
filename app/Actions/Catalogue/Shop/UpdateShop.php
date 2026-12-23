<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Fri, 26 Aug 2022 02:04:48 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia F
 */

namespace App\Actions\Catalogue\Shop;

use App\Actions\Helpers\Translations\SyncShopTextsFromMaster;
use App\Actions\Catalogue\Collection\SyncCollectionWebsiteOrderFromMaster;
use App\Models\Catalogue\Collection;
use App\Actions\Ordering\Order\CheckClaimCompensation;
use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateProductsInOtherShops;
use App\Actions\Catalogue\Product\Hydrators\HydrateProductsStockFromOtherWarehouses;
use App\Actions\Ordering\Order\UpdateState\RerouteOrderHeldForOtherWarehouse;
use App\Actions\CRM\Appointment\Zoom\ZoomClient;
use App\Actions\Catalogue\Shop\External\Faire\UpdateShippingFaireOrder;
use App\Actions\Retina\Dropshipping\Portfolio\ZentradaWebApi;
use App\Models\Helpers\Country;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;
use App\Actions\CRM\Appointment\Widget\EnableShopAppointmentWidget;
use App\Actions\Chat\Widget\EnableShopChatWidget;
use App\Actions\CRM\Customer\GetCustomerStateByLastInvoice;
use App\Actions\CRM\Customer\PdfCustomerLetterOfAuthorisation;
use App\Actions\Iris\Docs\PurgeIrisDocsFromVarnish;
use App\Actions\Ordering\PreOrder\GetPreOrderText;
use App\Enums\SysAdmin\Authorisation\ShopPermissionsEnum;
use App\Actions\Catalogue\Product\DiscontinueProductsInClosedShop;
use App\Actions\Ordering\Order\CancelOrdersInClosedShop;
use App\Actions\Catalogue\Product\Hydrators\ProductHydratePricesFromMaster;
use App\Actions\Helpers\Address\UpdateAddress;
use App\Actions\Helpers\Media\SaveModelImage;
use App\Actions\Helpers\Media\StoreMediaFromFile;
use App\Actions\Masters\MasterShop\Hydrators\MasterShopHydrateShops;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateShops;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateShops;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithModelAddressActions;
use App\Actions\Web\Website\BlockedCountries\SyncWebsiteBlockedCountries;
use App\Actions\Web\Website\UpdateWebsite;
use App\Enums\Catalogue\Review\ReviewAutoPublishingEnum;
use App\Enums\Catalogue\Review\ReviewContextEnum;
use App\Enums\Catalogue\Review\ReviewRatingDimensionEnum;
use App\Enums\Catalogue\Review\ReviewValidationScopeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\CrossDispatch\WarehouseRouterRuleEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Enums\Comms\Ses\SesRegionEnum;
use App\Enums\Helpers\SerialReference\SerialReferenceModelEnum;
use App\Http\Resources\Catalogue\ShopResource;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Media;
use App\Models\Helpers\SerialReference;
use App\Models\Inventory\Warehouse;
use App\Models\Reviews\ReviewRatingLabel;
use App\Models\SysAdmin\Organisation;
use App\Rules\IUnique;
use App\Rules\Phone;
use App\Rules\ValidAddress;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Illuminate\Validation\Validator;
use App\Models\Ordering\SalesChannel;
use Closure;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Actions\Web\Website\BreakWebsiteCache;
use App\Actions\Helpers\ClearCacheByWildcard;
use App\Actions\Comms\Outbox\TranslateEmailTexts;
use App\Actions\Web\Website\BreakWebsiteIrisCache;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Events\AuditCustom;

class UpdateShop extends OrgAction
{
    use WithActionUpdate;
    use WithModelAddressActions;
    use WithNoStrictRules;

    /**
     * The registration settings the register page is built from, so a change to one of them
     * leaves the cached page describing a form the shop no longer asks.
     */
    private const REGISTER_PAGE_SETTINGS = [
        'marketing_opt_in_label',
        'marketing_opt_in_default',
        'whatsapp_newsletter_label',
        'whatsapp_newsletter_default',
    ];

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo(['org-admin.' . $this->shop->organisation_id, 'shop-admin.' . $this->shop->id]);
    }

    public const array CLAIM_SETTINGS = [
        'self_service'         => 'bool',
        'auto_approve'         => 'bool',
        'max_claim_amount'     => 'float',
        'window_days'          => 'int',
        'allowance_floor'      => 'float',
        'allowance_share'      => 'float',
        'max_claims_in_window' => 'int',
        'claim_days'           => 'int',
        'reply_hours'          => 'int',
    ];

    /**
     * INI-485: a shop may not count other warehouses until orders can be sent there (step 7) and management decides to go live.
     */
    public const bool STOCK_FROM_OTHER_WAREHOUSES_IS_LIVE = false;

    public function afterValidator(Validator $validator, ActionRequest $request): void
    {
        if (!self::STOCK_FROM_OTHER_WAREHOUSES_IS_LIVE && !empty($this->get('stock_from_other_warehouses'))) {
            $validator->errors()->add('stock_from_other_warehouses', self::stockFromOtherWarehousesNotLiveMessage());
        }

        if (!$this->asAction && collect(array_keys(self::CLAIM_SETTINGS))->contains(fn (string $setting) => $request->has("claims_$setting")) && !$request->user()->authTo('org-admin.' . $this->shop->organisation_id)) {
            $validator->errors()->add('claims_self_service', __('Only organisation admins can change the claim settings.'));
        }

        if (!$this->asAction && $request->has('faire_order_from_days') && !$request->user()->authTo('org-admin.' . $this->shop->organisation_id)) {
            $validator->errors()->add('faire_order_from_days', __('Only organisation admins can change the days to dispatch.'));
        }

        $stockElsewhereKey = collect(['stock_from_other_warehouses', 'warehouse_router_mode', 'warehouse_router_rules', ...array_map(fn (string $key) => "stock_elsewhere_$key", array_keys(Shop::STOCK_ELSEWHERE_DEFAULTS))])
            ->first(fn (string $key) => $request->has($key));
        if (!$this->asAction && $stockElsewhereKey && !$request->user()->authTo(['organisations.edit', 'org-admin.' . $this->shop->organisation_id])) {
            $validator->errors()->add($stockElsewhereKey, __('Only organisation admins can change how this shop uses the warehouses of other companies.'));
        }
    }

    public function handle(Shop $shop, array $modelData): Shop
    {
        $originalReviewSettings   = Arr::get($shop->settings ?? [], 'reviews');
        $originalWebsiteLanguageCodes = $shop->websiteLanguageCodes();
        $reviewRatingLabelsTouched = Arr::exists($modelData, 'review_rating_labels');

        $originalViewContactOptionsPanel = Arr::get($shop->settings ?? [], 'chat.view_contact_options_panel');
        $originalDataContactOptionsPanel = Arr::get($shop->settings ?? [], 'chat.data_contact_options_panel');
        $originalEnableChat              = Arr::get($shop->settings ?? [], 'chat.enable_chat');
        $originalChatEnabled             = (bool) Arr::get($shop->settings ?? [], 'chat.enabled', ShopPermissionsEnum::shopHasChat($shop));

        $originalStockFromOtherWarehouses   = Shop::wellFormedStockFromOtherWarehouses(Arr::get($shop->settings ?? [], 'stock_from_other_warehouses'));
        $originalStockElsewhereMarksNew     = $shop->stockElsewhereSetting('marks_new');
        $originalPackagingAndInsertsEnabled = (bool) Arr::get($shop->settings ?? [], 'packaging_and_inserts.enabled', false);

        /* Read off the shop rather than the payload because the two callers name these
           differently: the shop screen sends them flat and they are nested below, while
           UpdateWebsite nests them itself and arrives with settings.registration already
           built. Committed state is the one shape both agree on. */
        $originalRegistrationSettings = Arr::only(
            Arr::get($shop->settings ?? [], 'registration', []),
            self::REGISTER_PAGE_SETTINGS
        );

        if ($reviewRatingLabelsTouched) {
            $this->syncReviewRatingLabels($shop, Arr::get($modelData, 'review_rating_labels'));
        }

        $reHydrateChildPrices = false;

        if (Arr::has($modelData, 'invoice_serial_references')) {
            $shop = $this->updateInvoiceSerialReferences($shop, Arr::pull($modelData, 'invoice_serial_references'));
        }

        $oldMasterShop = $shop->masterShop;

        if (Arr::exists($modelData, 'address')) {
            $addressData = Arr::get($modelData, 'address');
            Arr::forget($modelData, 'address');
            $previousAddress = $this->addressLeaves('address', $shop->address);
            $shop            = $this->updateModelAddress($shop, $addressData);
            $this->recordJsonChanges($shop, $previousAddress, $this->addressLeaves('address', $shop->address()->first()));
        }

        if (Arr::has($modelData, 'image')) {
            $image = Arr::get($modelData, 'image');
            data_forget($modelData, 'image');
            $imageData = [
                'path'         => $image->getPathName(),
                'originalName' => $image->getClientOriginalName(),
                'extension'    => $image->getClientOriginalExtension(),
            ];
            $previousImage = $shop->image;
            $shop          = SaveModelImage::run(
                model: $shop,
                imageData: $imageData,
                scope: 'avatar'
            );
            $this->recordImageChange($shop, 'image', $previousImage, $shop->image);
        }

        foreach (['signature', 'logo'] as $letterImage) {
            if (Arr::has($modelData, "letter_of_authorisation_$letterImage")) {
                $this->saveLetterOfAuthorisationImage($shop, $letterImage, Arr::pull($modelData, "letter_of_authorisation_$letterImage"));
                $shop->refresh();
            }
        }

        $bannedCountriesUpdated = false;
        $oldBannedCountries = null;
        $newBannedCountries = null;
        if (Arr::has($modelData, 'banned_countries')) {
            $bannedCountries = Arr::pull($modelData, 'banned_countries');

            data_set($modelData, 'banned_country_regions', Arr::get($bannedCountries, 'banned_list', []));
            data_set($modelData, 'settings.banned_countries.is_follow_organisation_banned_list', (bool)Arr::get($bannedCountries, 'is_follow_organisation_banned_list', false));

            $bannedIPCountries = array_filter(data_get($bannedCountries, 'banned_list', []), fn ($item) => $item['ip_block']);

            if ($shop->website) {
                SyncWebsiteBlockedCountries::run($shop->website, $bannedIPCountries);
            }

            $newBannedCountriesFull = Arr::get($bannedCountries, 'banned_list', []);
            $oldBannedCountriesFull = $shop->banned_country_regions ?? [];

            if ($oldBannedCountriesFull !== $newBannedCountriesFull) {
                $oldBannedCountries = [];
                $newBannedCountries = [];

                foreach ($newBannedCountriesFull as $key => $value) {
                    $oldVal = $oldBannedCountriesFull[$key] ?? null;

                    // Sort arrays by key to ensure consistent json_encode
                    $valToCompare = is_array($value) ? $value : [];
                    $oldToCompare = is_array($oldVal) ? $oldVal : [];
                    ksort($valToCompare);
                    ksort($oldToCompare);

                    // Normalize boolean/string types for comparison
                    // $jsonNew = json_encode($valToCompare);
                    // $jsonOld = json_encode($oldToCompare);

                    // Simple loose check to avoid type issues like "0" vs false, or "" vs null
                    // If they are not loosely equal, or if json differs
                    if ($oldToCompare != $valToCompare) {
                        $oldBannedCountries[$key] = $oldVal;
                        $newBannedCountries[$key] = $value;
                    }
                }
                foreach ($oldBannedCountriesFull as $key => $value) {
                    if (!array_key_exists($key, $newBannedCountriesFull)) {
                        $oldBannedCountries[$key] = $value;
                        $newBannedCountries[$key] = null;
                    }
                }

                if (!empty($oldBannedCountries) || !empty($newBannedCountries)) {
                    $bannedCountriesUpdated = true;
                }
            }
        }

        if (Arr::has($modelData, 'enabled_languages')) {
            data_set($modelData, 'settings.enabled_languages', array_values(array_unique(array_map('intval', Arr::pull($modelData, 'enabled_languages') ?? []))));
        }

        if (Arr::has($modelData, 'preview_languages')) {
            data_set($modelData, 'settings.preview_languages', array_values(array_unique(array_map('intval', Arr::pull($modelData, 'preview_languages') ?? []))));
        }

        if (Arr::has($modelData, 'settings.enabled_languages') || Arr::has($modelData, 'settings.preview_languages')) {
            $enabledLanguages = Arr::get($modelData, 'settings.enabled_languages', Arr::get($shop->settings ?? [], 'enabled_languages', []));
            $previewLanguages = Arr::get($modelData, 'settings.preview_languages', Arr::get($shop->settings ?? [], 'preview_languages', []));
            data_set($modelData, 'settings.preview_languages', array_values(array_diff(array_map('intval', $previewLanguages ?? []), array_map('intval', $enabledLanguages ?? []))));
        }

        if (Arr::has($modelData, 'display_currencies')) {
            data_set($modelData, 'settings.display_currencies', array_values(array_diff(array_unique(Arr::pull($modelData, 'display_currencies') ?? []), [$shop->currency->code])));
        }

        if (Arr::has($modelData, 'channel_languages')) {
            data_set($modelData, 'settings.channel_languages', (bool) Arr::pull($modelData, 'channel_languages'));
        }

        $documentLanguagesTouched = Arr::has($modelData, 'document_languages') && (bool) Arr::get($modelData, 'document_languages') !== $shop->issuesDocumentsInCustomerLanguage();
        if (Arr::has($modelData, 'document_languages')) {
            data_set($modelData, 'settings.document_languages', (bool) Arr::pull($modelData, 'document_languages'));
        }

        $emailLanguagesTouched = Arr::has($modelData, 'email_languages') && (bool) Arr::get($modelData, 'email_languages') !== $shop->sendsEmailsInCustomerLanguage();
        if (Arr::has($modelData, 'email_languages')) {
            data_set($modelData, 'settings.email_languages', (bool) Arr::pull($modelData, 'email_languages'));
        }

        if (Arr::has($modelData, 'chat_enabled')) {
            data_set($modelData, 'settings.chat.enabled', (bool) Arr::pull($modelData, 'chat_enabled'));
        }

        if (Arr::has($modelData, 'staff_chat_crm_user_ids')) {
            data_set($modelData, 'settings.staff_chat.crm_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'staff_chat_crm_user_ids'))));
        }

        if (Arr::has($modelData, 'staff_chat_warehouse_user_ids')) {
            data_set($modelData, 'settings.staff_chat.warehouse_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'staff_chat_warehouse_user_ids'))));
        }

        if (Arr::has($modelData, 'staff_chat_warehouse_backup_user_ids')) {
            data_set($modelData, 'settings.staff_chat.warehouse_backup_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'staff_chat_warehouse_backup_user_ids'))));
        }

        if (Arr::has($modelData, 'staff_chat_crm_backup_user_ids')) {
            data_set($modelData, 'settings.staff_chat.crm_backup_user_ids', array_values(array_map('intval', Arr::pull($modelData, 'staff_chat_crm_backup_user_ids'))));
        }

        if (Arr::has($modelData, 'newsletter_to_suppliers')) {
            data_set($modelData, 'settings.newsletter.send_to_suppliers', (bool) Arr::pull($modelData, 'newsletter_to_suppliers'));
        }

        if (Arr::has($modelData, 'excess_refund_mode')) {
            data_set($modelData, 'settings.excess_refund.mode', Arr::pull($modelData, 'excess_refund_mode'));
        }

        if (Arr::has($modelData, 'packaging_and_inserts_enabled')) {
            data_set($modelData, 'settings.packaging_and_inserts.enabled', (bool) Arr::pull($modelData, 'packaging_and_inserts_enabled'));
        }

        foreach (array_keys(Shop::STOCK_ELSEWHERE_DEFAULTS) as $stockElsewhereSetting) {
            if (Arr::has($modelData, "stock_elsewhere_$stockElsewhereSetting")) {
                $value = Arr::pull($modelData, "stock_elsewhere_$stockElsewhereSetting");
                data_set($modelData, "settings.stock_elsewhere.$stockElsewhereSetting", $stockElsewhereSetting === 'marks_new' ? (bool) $value : $value);
            }
        }

        if (Arr::has($modelData, 'warehouse_router_mode')) {
            data_set($modelData, 'settings.warehouse_router.mode', Arr::pull($modelData, 'warehouse_router_mode'));
        }

        if (Arr::has($modelData, 'warehouse_router_rules')) {
            data_set($modelData, 'settings.warehouse_router.rules', array_map(
                fn (array $entry) => ['rule' => $entry['rule'], 'enabled' => (bool) $entry['enabled']],
                array_values(Arr::pull($modelData, 'warehouse_router_rules'))
            ));
        }

        if (Arr::has($modelData, 'stock_from_other_warehouses')) {
            data_set($modelData, 'settings.stock_from_other_warehouses', array_map(
                fn (array $entry) => ['organisation_id' => (int) $entry['organisation_id'], 'safety_margin' => (int) $entry['safety_margin']],
                array_values(Arr::pull($modelData, 'stock_from_other_warehouses') ?? [])
            ));
        }

        foreach (self::zentradaSettingFields() as $field => $cast) {
            if (Arr::has($modelData, "zentrada_$field")) {
                $value = Arr::pull($modelData, "zentrada_$field");
                data_set($modelData, "settings.zentrada.$field", match (true) {
                    $cast === 'bool'  => (bool) $value,
                    blank($value)     => null,
                    $cast === 'int'   => (int) $value,
                    $cast === 'float' => (float) $value,
                    default           => trim((string) $value),
                });
            }
        }

        foreach (array_keys(Shop::UNPAID_CHANNEL_ORDER_DEFAULTS) as $unpaidSetting) {
            if (Arr::has($modelData, "unpaid_channel_orders_$unpaidSetting")) {
                $value = Arr::pull($modelData, "unpaid_channel_orders_$unpaidSetting");
                data_set($modelData, "settings.unpaid_channel_orders.$unpaidSetting", $unpaidSetting === 'enabled' ? (bool) $value : (int) $value);
            }
        }

        $unpaidDays = ['reminder_day', 'final_reminder_day', 'cancel_after_days'];
        if (Arr::hasAny($modelData, array_map(fn ($day) => "settings.unpaid_channel_orders.$day", $unpaidDays))) {
            $days = array_map(fn ($day) => Arr::get($modelData, "settings.unpaid_channel_orders.$day", $shop->unpaidChannelOrderSetting($day)), array_combine($unpaidDays, $unpaidDays));

            if ($days['final_reminder_day'] <= $days['reminder_day'] || $days['cancel_after_days'] <= $days['final_reminder_day']) {
                $field = collect($unpaidDays)->first(fn ($day) => Arr::has($modelData, "settings.unpaid_channel_orders.$day"));
                throw ValidationException::withMessages([
                    "unpaid_channel_orders_$field" => __('The days have to go up: reminder on day :reminder, final reminder on day :final, cancelled on day :cancel.', ['reminder' => $days['reminder_day'], 'final' => $days['final_reminder_day'], 'cancel' => $days['cancel_after_days']]),
                ]);
            }
        }

        if (Arr::has($modelData, 'customer_returns_enabled')) {
            data_set($modelData, 'settings.customer_returns.enabled', (bool) Arr::pull($modelData, 'customer_returns_enabled'));
        }

        if (Arr::has($modelData, 'customer_returns_window_days')) {
            data_set($modelData, 'settings.customer_returns.window_days', (int) Arr::pull($modelData, 'customer_returns_window_days'));
        }

        foreach (self::CLAIM_SETTINGS as $claimSetting => $cast) {
            if (Arr::has($modelData, "claims_$claimSetting")) {
                $value = Arr::pull($modelData, "claims_$claimSetting");
                data_set($modelData, "settings.claims.$claimSetting", match ($cast) {
                    'bool' => (bool) $value,
                    'int' => (int) $value,
                    default => (float) $value,
                });
            }
        }

        foreach (array_keys(Shop::UNPAID_BANK_ORDER_DEFAULTS) as $unpaidSetting) {
            if (Arr::has($modelData, "unpaid_bank_orders_$unpaidSetting")) {
                $value = Arr::pull($modelData, "unpaid_bank_orders_$unpaidSetting");
                data_set($modelData, "settings.unpaid_bank_orders.$unpaidSetting", $unpaidSetting === 'enabled' ? (bool) $value : (int) $value);
            }
        }

        if (Arr::hasAny($modelData, ['settings.unpaid_bank_orders.reminder_every_days', 'settings.unpaid_bank_orders.cancel_after_days'])) {
            $reminderEveryDays = Arr::get($modelData, 'settings.unpaid_bank_orders.reminder_every_days', $shop->unpaidBankOrderSetting('reminder_every_days'));
            $cancelAfterDays   = Arr::get($modelData, 'settings.unpaid_bank_orders.cancel_after_days', $shop->unpaidBankOrderSetting('cancel_after_days'));

            if ($cancelAfterDays <= $reminderEveryDays) {
                throw ValidationException::withMessages([
                    Arr::has($modelData, 'settings.unpaid_bank_orders.cancel_after_days') ? 'unpaid_bank_orders_cancel_after_days' : 'unpaid_bank_orders_reminder_every_days' => __('The order has to be cancelled after the first reminder: day :cancel is not after day :reminder.', ['cancel' => $cancelAfterDays, 'reminder' => $reminderEveryDays]),
                ]);
            }
        }

        foreach (array_keys(Shop::PRE_ORDER_DEFAULTS) as $preOrderSetting) {
            if (Arr::has($modelData, "pre_order_$preOrderSetting")) {
                data_set($modelData, "settings.pre_orders.$preOrderSetting", Arr::pull($modelData, "pre_order_$preOrderSetting"));
            }
        }

        foreach ($this->preOrderTextFields($shop) as $field => $path) {
            if (array_key_exists($field, $modelData)) {
                $text = trim((string) Arr::pull($modelData, $field));
                data_set($modelData, "settings.$path", $text === '' ? null : $text);
            }
        }

        if (Arr::has($modelData, 'dispatch_require_shipping')) {
            data_set($modelData, 'settings.dispatch.require_shipping', Arr::pull($modelData, 'dispatch_require_shipping'));
        }

        if (Arr::has($modelData, 'payment_settlement_tolerance')) {
            data_set($modelData, 'settings.accounting.payment_settlement_tolerance', Arr::pull($modelData, 'payment_settlement_tolerance'));
        }

        foreach (['losing_after_days', 'lost_after_days'] as $customerStateSetting) {
            if (Arr::has($modelData, "customer_$customerStateSetting")) {
                data_set($modelData, "settings.customer.$customerStateSetting", (int) Arr::pull($modelData, "customer_$customerStateSetting"));
            }
        }

        if (Arr::hasAny($modelData, ['settings.customer.losing_after_days', 'settings.customer.lost_after_days'])) {
            $customerLosingAfterDays = Arr::get($modelData, 'settings.customer.losing_after_days', GetCustomerStateByLastInvoice::make()->losingAfterDays($shop));
            $customerLostAfterDays   = Arr::get($modelData, 'settings.customer.lost_after_days', GetCustomerStateByLastInvoice::make()->lostAfterDays($shop));

            if ($customerLostAfterDays <= $customerLosingAfterDays) {
                throw ValidationException::withMessages([
                    Arr::has($modelData, 'settings.customer.lost_after_days') ? 'customer_lost_after_days' : 'customer_losing_after_days' => __('Dormant has to start after Potential Comebacks: :lost days is not more than :losing days.', ['lost' => $customerLostAfterDays, 'losing' => $customerLosingAfterDays]),
                ]);
            }
        }

        if (Arr::has($modelData, 'identity_document_number_label')) {
            data_set($modelData, 'settings.customer.identity_document_number', Arr::pull($modelData, 'identity_document_number_label'));
        }

        if (Arr::has($modelData, 'identity_document_number_alt_label')) {
            data_set($modelData, 'settings.customer.identity_document_number_alt', Arr::pull($modelData, 'identity_document_number_alt_label'));
        }

        // Catalogue Descriptions etc.

        $textsSwitchedToMaster = array_values(array_filter(SyncShopTextsFromMaster::TYPES, fn (string $type) => Arr::get($modelData, $type.'_follow_master')
            && !data_get($shop->settings, 'catalog.'.$type.'_follow_master')));

        if (Arr::has($modelData, 'collection_follow_master')) {
            data_set($modelData, 'settings.catalog.collection_follow_master', Arr::pull($modelData, 'collection_follow_master'));
        }

        if (Arr::has($modelData, 'department_follow_master')) {
            data_set($modelData, 'settings.catalog.department_follow_master', Arr::pull($modelData, 'department_follow_master'));
        }

        if (Arr::has($modelData, 'sub_department_follow_master')) {
            data_set($modelData, 'settings.catalog.sub_department_follow_master', Arr::pull($modelData, 'sub_department_follow_master'));
        }

        if (Arr::has($modelData, 'family_follow_master')) {
            data_set($modelData, 'settings.catalog.family_follow_master', Arr::pull($modelData, 'family_follow_master'));
        }

        if (Arr::has($modelData, 'product_follow_master')) {
            data_set($modelData, 'settings.catalog.product_follow_master', Arr::pull($modelData, 'product_follow_master'));
        }

        if (Arr::has($modelData, 'related_product_follow_master')) {
            data_set($modelData, 'settings.catalog.related_product_follow_master', Arr::pull($modelData, 'related_product_follow_master'));
        }

        if (Arr::has($modelData, 'shopkeeper_in_charge_id')) {
            data_set($modelData, 'settings.catalog.shopkeeper_in_charge_id', Arr::pull($modelData, 'shopkeeper_in_charge_id'));
        }

        if (Arr::has($modelData, 'related_product_categories_follow_master')) {
            data_set($modelData, 'settings.catalog.related_product_categories_follow_master', Arr::pull($modelData, 'related_product_categories_follow_master'));
        }

        if (Arr::has($modelData, 'follow_master_pricing')) {
            $followMasterPricing = Arr::pull($modelData, 'follow_master_pricing');
            data_set($modelData, 'settings.catalog.follow_master_pricing', $followMasterPricing);

            if ($followMasterPricing) {
                $reHydrateChildPrices = true;
            }
        }

        // Catalogue Indexing etc.

        if (Arr::has($modelData, 'family_indexing_follow_master')) {
            data_set($modelData, 'settings.catalog.family_indexing_follow_master', Arr::pull($modelData, 'family_indexing_follow_master'));
        }

        if (Arr::has($modelData, 'family_order_follow_master')) {
            data_set($modelData, 'settings.catalog.family_order_follow_master', Arr::pull($modelData, 'family_order_follow_master'));
        }

        $collectionProductOrderSwitchedToMaster = false;
        if (Arr::has($modelData, 'collection_product_order_follow_master')) {
            $collectionProductOrderSwitchedToMaster = Arr::get($modelData, 'collection_product_order_follow_master')
                && !data_get($shop->settings, 'catalog.collection_product_order_follow_master', true);
            data_set($modelData, 'settings.catalog.collection_product_order_follow_master', Arr::pull($modelData, 'collection_product_order_follow_master'));
        }

        // Stock on Iris

        if (Arr::has($modelData, 'hold_orders_until_shipping_paid')) {
            data_set($modelData, 'settings.orders.hold_until_shipping_paid', (bool)Arr::pull($modelData, 'hold_orders_until_shipping_paid'));
        }

        if (Arr::has($modelData, 'send_orders_before_filled')) {
            data_set($modelData, 'settings.orders.send_before_filled', (bool)Arr::pull($modelData, 'send_orders_before_filled'));
        }

        if (Arr::has($modelData, 'allow_stocks_to_be_shown_on_iris')) {
            data_set($modelData, 'settings.catalog.allow_stocks_to_be_shown_on_iris', Arr::pull($modelData, 'allow_stocks_to_be_shown_on_iris'));
        }

        if (Arr::has($modelData, 'allow_incoming_stocks_to_be_shown_on_iris')) {
            data_set($modelData, 'settings.catalog.allow_incoming_stocks_to_be_shown_on_iris', Arr::pull($modelData, 'allow_incoming_stocks_to_be_shown_on_iris'));
        }

        if (Arr::exists($modelData, 'portal_link')) {
            if (Arr::get($modelData, 'portal_link') === null) {
                data_set($modelData, 'portal_link', '');
            }
        }


        foreach ($modelData as $key => $value) {
            data_set(
                $modelData,
                match ($key) {
                    'shopify_shop_name' => 'settings.shopify.shop_name',
                    'shopify_api_key' => 'settings.shopify.api_key',
                    'shopify_api_secret' => 'settings.shopify.api_secret',
                    'shopify_access_token' => 'settings.shopify.access_token',
                    'registration_number' => 'data.registration_number',
                    'vat_number' => 'data.vat_number',
                    'ebay_redirect_key' => 'settings.ebay.redirect_key',
                    'ebay_marketplace_id' => 'settings.ebay.marketplace_id',
                    'ebay_warehouse_city' => 'settings.ebay.warehouse_city',
                    'ebay_warehouse_state' => 'settings.ebay.warehouse_state',
                    'ebay_warehouse_country' => 'settings.ebay.warehouse_country',
                    'faire_access_token' => 'settings.faire.access_token',
                    'faire_order_from_days' => 'settings.faire.order_from_days',
                    'faire_is_shipping_by_external' => 'settings.faire.is_shipping_by_external',
                    'faire_dont_send_first_orders_automatically_to_warehouse' => 'settings.faire.dont_send_first_orders_automatically_to_warehouse',
                    'faire_funded_shipping_rates' => 'settings.faire.funded_shipping_rates',
                    'wix_access_token' => 'settings.wix.access_token',
                    'wix_order_from_days' => 'settings.wix.order_from_days',
                    'shopify_order_from_days' => 'settings.shopify.order_from_days',
                    'shopify_location_id' => 'settings.shopify.location_id',
                    'gads_customer_id' => 'settings.google_ads.customer_id',
                    'gads_login_customer_id' => 'settings.google_ads.login_customer_id',
                    'gads_user_list_id' => 'settings.google_ads.user_list_id',
                    'gads_audience_scope' => 'settings.google_ads.audience_scope',
                    'meta_ads_ad_account_id' => 'settings.meta_ads.ad_account_id',
                    'meta_ads_access_token' => 'settings.meta_ads.access_token',
                    'meta_ads_campaign_name_prefix' => 'settings.meta_ads.campaign_name_prefix',
                    'meta_social_facebook_page_id' => 'settings.meta_social.facebook_page_id',
                    'meta_social_instagram_account_id' => 'settings.meta_social.instagram_account_id',
                    'meta_social_access_token' => 'settings.meta_social.access_token',
                    'mailbox_sender_name' => 'settings.gmail.sender_name',
                    'appointment_notify_shop' => 'settings.appointments.notify_shop',
                    'appointment_notify_email' => 'settings.appointments.notify_email',
                    'appointment_notify_staff' => 'settings.appointments.notify_staff',
                    'appointment_one_at_a_time' => 'settings.appointments.one_at_a_time',
                    'letter_of_authorisation_enabled' => 'settings.letter_of_authorisation.enabled',
                    'letter_of_authorisation_company_name' => 'settings.letter_of_authorisation.company_name',
                    'letter_of_authorisation_body' => 'settings.letter_of_authorisation.body',
                    'letter_of_authorisation_footer' => 'settings.letter_of_authorisation.footer',
                    'letter_of_authorisation_signatory' => 'settings.letter_of_authorisation.signatory',
                    'enable_chat' => 'settings.chat.enable_chat',
                    'portal_link' => 'settings.portal.link',
                    'review_rating_labels' => 'settings.reviews.rating_labels',
                    'bank_transfer_instructions_for_email' => 'settings.bank_transfer_instructions_for_email',
                    'access_id' => 'settings.email.provider.failover.access_id',
                    'access_key' => 'settings.email.provider.failover.access_key',
                    'region' => 'settings.email.provider.failover.region',
                    'customer_notification_access_id' => 'settings.email.provider.customer_notification.access_id',
                    'customer_notification_access_key' => 'settings.email.provider.customer_notification.access_key',
                    'customer_notification_region' => 'settings.email.provider.customer_notification.region',
                    'enable_whatsapp' => 'settings.whatsapp.enabled',
                    'whatsapp_phone_number_id' => 'settings.whatsapp.phone_number_id',
                    'whatsapp_waba_id' => 'settings.whatsapp.waba_id',
                    'whatsapp_phone_number' => 'settings.whatsapp.phone_number',
                    default => $key
                },
                $value
            );
        }

        // A number typed in by hand is a Cloud API one under the organisation's token, so the
        // mode and business token an Embedded Signup left for the previous number do not carry over.
        if (Arr::has($modelData, 'whatsapp_phone_number_id') && $modelData['whatsapp_phone_number_id'] !== Arr::get($shop->settings, 'whatsapp.phone_number_id')) {
            data_set($modelData, 'settings.whatsapp.mode', null);
            data_set($modelData, 'settings.whatsapp.access_token', null);
        }

        data_forget($modelData, 'shopify_shop_name');
        data_forget($modelData, 'shopify_api_key');
        data_forget($modelData, 'shopify_api_secret');
        data_forget($modelData, 'shopify_access_token');
        data_forget($modelData, 'registration_number');
        data_forget($modelData, 'vat_number');
        data_forget($modelData, 'ebay_redirect_key');
        data_forget($modelData, 'ebay_marketplace_id');
        data_forget($modelData, 'ebay_warehouse_country');
        data_forget($modelData, 'ebay_warehouse_city');
        data_forget($modelData, 'ebay_warehouse_state');
        data_forget($modelData, 'faire_access_token');
        data_forget($modelData, 'faire_order_from_days');
        data_forget($modelData, 'faire_is_shipping_by_external');
        data_forget($modelData, 'faire_dont_send_first_orders_automatically_to_warehouse');
        data_forget($modelData, 'faire_funded_shipping_rates');
        data_forget($modelData, 'is_shipping_by_external');
        data_forget($modelData, 'wix_access_token');
        data_forget($modelData, 'wix_order_from_days');
        data_forget($modelData, 'shopify_order_from_days');
        data_forget($modelData, 'shopify_location_id');
        data_forget($modelData, 'gads_customer_id');
        data_forget($modelData, 'gads_login_customer_id');
        data_forget($modelData, 'gads_user_list_id');
        data_forget($modelData, 'gads_audience_scope');
        data_forget($modelData, 'meta_ads_ad_account_id');
        data_forget($modelData, 'meta_ads_access_token');
        data_forget($modelData, 'meta_ads_campaign_name_prefix');
        data_forget($modelData, 'meta_social_facebook_page_id');
        data_forget($modelData, 'meta_social_instagram_account_id');
        data_forget($modelData, 'meta_social_access_token');
        data_forget($modelData, 'mailbox_sender_name');
        data_forget($modelData, 'appointment_notify_shop');
        data_forget($modelData, 'appointment_notify_email');
        data_forget($modelData, 'appointment_notify_staff');
        data_forget($modelData, 'appointment_one_at_a_time');
        data_forget($modelData, 'letter_of_authorisation_enabled');
        data_forget($modelData, 'letter_of_authorisation_company_name');
        data_forget($modelData, 'letter_of_authorisation_body');
        data_forget($modelData, 'letter_of_authorisation_footer');
        data_forget($modelData, 'letter_of_authorisation_signatory');
        data_forget($modelData, 'portal_link');
        data_forget($modelData, 'bank_transfer_instructions_for_email');
        data_forget($modelData, 'review_rating_labels');
        data_forget($modelData, 'access_id');
        data_forget($modelData, 'access_key');
        data_forget($modelData, 'region');
        data_forget($modelData, 'customer_notification_access_id');
        data_forget($modelData, 'customer_notification_access_key');
        data_forget($modelData, 'customer_notification_region');
        data_forget($modelData, 'enable_whatsapp');
        data_forget($modelData, 'whatsapp_phone_number_id');
        data_forget($modelData, 'whatsapp_waba_id');
        data_forget($modelData, 'whatsapp_phone_number');


        if (Arr::exists($modelData, 'gmail_showroom_senders')) {
            $senders = array_values(array_filter(array_map(
                'strtolower',
                (array) Arr::pull($modelData, 'gmail_showroom_senders')
            )));

            $settings = $shop->settings ?? [];
            $labeledSenders = Arr::get($settings, 'gmail.labeled_senders', []);
            $labeledSenders = array_filter($labeledSenders, fn ($label) => $label !== 'aiku/showroom');
            foreach ($senders as $sender) {
                $labeledSenders[$sender] = 'aiku/showroom';
            }
            data_set($settings, 'gmail.labeled_senders', $labeledSenders);

            $previousSettings = $shop->settings;
            $shop->settings   = $settings;
            $shop->saveQuietly();
            $this->recordSettingsChange($shop, $previousSettings, $settings);
        }

        // Zero and blank both mean "no opinion": the shop is left following the group's time
        // rather than storing a nought that would put every conversation in the queue at once.
        foreach (['website', 'whatsapp'] as $chatChannel) {
            $field = "chat_unclaimed_{$chatChannel}_seconds";

            if (!Arr::exists($modelData, $field)) {
                continue;
            }

            $seconds = (int) Arr::pull($modelData, $field);

            data_set($modelData, "settings.chat.unclaimed_after_seconds.$chatChannel", $seconds > 0 ? $seconds : null);
        }

        if (Arr::exists($modelData, 'chat_unclaimed_email_hours')) {
            $seconds = (int) round((float) Arr::pull($modelData, 'chat_unclaimed_email_hours') * 3600);

            data_set($modelData, 'settings.chat.unclaimed_after_seconds.email', $seconds > 0 ? $seconds : null);
        }

        foreach (['start', 'end'] as $edge) {
            if (Arr::exists($modelData, "chat_hours_$edge")) {
                data_set($modelData, "settings.chat.hours.$edge", Arr::pull($modelData, "chat_hours_$edge") ?: null);
            }
        }

        if (Arr::exists($modelData, 'chat_email_split_new_threads')) {
            data_set($modelData, 'settings.chat.email_split_new_threads', (bool) Arr::pull($modelData, 'chat_email_split_new_threads'));
        }

        if (Arr::exists($modelData, 'chat_instant_drafts')) {
            data_set($modelData, 'settings.chat.instant_drafts', (bool) Arr::pull($modelData, 'chat_instant_drafts'));
        }

        if (Arr::exists($modelData, 'chat_email_offline_replies')) {
            data_set($modelData, 'settings.chat.email_offline_replies', (bool) Arr::pull($modelData, 'chat_email_offline_replies'));
        }

        if (Arr::exists($modelData, 'chat_whatsapp_offline_replies')) {
            data_set($modelData, 'settings.chat.whatsapp_offline_replies', (bool) Arr::pull($modelData, 'chat_whatsapp_offline_replies'));
        }

        $viewContactOptionsPanel = null;
        if (Arr::exists($modelData, 'view_contact_options_panel')) {
            $viewContactOptionsPanel = (bool) Arr::pull($modelData, 'view_contact_options_panel');
            data_set($modelData, 'settings.chat.view_contact_options_panel', $viewContactOptionsPanel);
        }

        $dataContactOptionsPanel = null;
        if (Arr::exists($modelData, 'data_contact_options_panel')) {
            $dataContactOptionsPanel = Arr::pull($modelData, 'data_contact_options_panel');
            $previousSettings = $shop->settings;
            $settings         = $previousSettings ?? [];
            data_set($settings, 'chat.data_contact_options_panel', $dataContactOptionsPanel);
            $shop->settings = $settings;
            $shop->saveQuietly();
            $this->recordSettingsChange($shop, $previousSettings, $settings);
        }

        if (Arr::exists($modelData, 'enable_chat') || !is_null($viewContactOptionsPanel) || !is_null($dataContactOptionsPanel)) {
            $websiteData = [];

            if (Arr::exists($modelData, 'enable_chat')) {
                $websiteData['enable_chat'] = Arr::pull($modelData, 'enable_chat');
            }

            if (!is_null($viewContactOptionsPanel)) {
                $websiteData['view_contact_options_panel'] = $viewContactOptionsPanel;
            }

            if (!is_null($dataContactOptionsPanel)) {
                $websiteData['data_contact_options_panel'] = $dataContactOptionsPanel;
            }

            UpdateWebsite::make()->action(
                website: $shop->website,
                modelData: $websiteData,
                strict: false
            );
        }

        if (Arr::exists($modelData, 'widget_key')) {
            $widgetKey = Arr::pull($modelData, 'widget_key');
            if ($widgetKey === null) {
                $widgetKey = '';
            }
            UpdateWebsite::make()->action(
                website: $shop->website,
                modelData: ['jira_help_desk_widget' => $widgetKey],
                strict: false
            );
        }

        $currentChannelIds = $shop->salesChannels()->allRelatedIds()->toArray();
        $hasChannelUpdates = false;
        $keys              = array_keys($modelData);
        foreach ($keys as $key) {
            if (str_starts_with($key, 'sales_channel_')) {
                $hasChannelUpdates = true;
                $channelId         = (int)str_replace('sales_channel_', '', $key);
                $isActive          = $modelData[$key];
                if ($isActive === true) {
                    if (!in_array($channelId, $currentChannelIds)) {
                        $currentChannelIds[] = $channelId;
                    }
                } else {
                    $currentChannelIds = array_diff($currentChannelIds, [$channelId]);
                }
                unset($modelData[$key]);
            }
        }
        if ($hasChannelUpdates) {
            $previousChannels = $this->salesChannelNames($shop);
            $shop->salesChannels()->sync(array_values($currentChannelIds));
            $this->recordJsonChanges($shop, ['sales_channels' => $previousChannels], ['sales_channels' => $this->salesChannelNames($shop)]);
        }

        if (Arr::exists($modelData, 'collection_address')) {
            $collectionAddressData = Arr::get($modelData, 'collection_address');
            Arr::forget($modelData, 'collection_address');

            $previousCollectionAddress = $this->addressLeaves('collection_address', $shop->collectionAddress);

            if ($shop->collection_address_id) {
                UpdateAddress::run($shop->collectionAddress, $collectionAddressData);
            } else {
                $shop = $this->addAddressToModelFromArray(model: $shop, addressData: $collectionAddressData, updateLocation: false, updateAddressField: 'collection_address_id');
            }

            $this->recordJsonChanges($shop, $previousCollectionAddress, $this->addressLeaves('collection_address', $shop->collectionAddress()->first()));
        }

        if (Arr::exists($modelData, 'required_approval')) {
            data_set($modelData, "settings.registration.require_approval", Arr::pull($modelData, 'required_approval'));
        }

        if (Arr::exists($modelData, 'required_phone_number')) {
            data_set($modelData, "settings.registration.require_phone_number", Arr::pull($modelData, 'required_phone_number'));
        }

        if (Arr::exists($modelData, 'marketing_opt_in_label')) {
            data_set($modelData, "settings.registration.marketing_opt_in_label", Arr::pull($modelData, 'marketing_opt_in_label'));
        }

        if (Arr::exists($modelData, 'marketing_opt_in_default')) {
            data_set($modelData, "settings.registration.marketing_opt_in_default", Arr::pull($modelData, 'marketing_opt_in_default'));
        }

        if (Arr::exists($modelData, 'whatsapp_newsletter_label')) {
            data_set($modelData, "settings.registration.whatsapp_newsletter_label", Arr::pull($modelData, 'whatsapp_newsletter_label'));
        }

        if (Arr::exists($modelData, 'whatsapp_newsletter_default')) {
            data_set($modelData, "settings.registration.whatsapp_newsletter_default", Arr::pull($modelData, 'whatsapp_newsletter_default'));
        }

        if (Arr::exists($modelData, 'stand_alone_invoice_numbers')) {
            data_set($modelData, "settings.invoicing.stand_alone_invoice_numbers", Arr::pull($modelData, 'stand_alone_invoice_numbers'));
        }

        if (Arr::exists($modelData, 'download_pdf_columns')) {
            $columnsMap = [];
            foreach (Arr::pull($modelData, 'download_pdf_columns') as $col) {
                $columnsMap[$col['key']] = (bool)$col['value'];
            }
            data_set($modelData, "settings.invoicing.download_pdf_columns", $columnsMap);
        }

        if (Arr::exists($modelData, 'reviews')) {
            data_set($modelData, 'settings.reviews.enabled', (bool)Arr::pull($modelData, 'reviews'));
        }

        if (Arr::exists($modelData, 'review_visibility')) {
            $visibility = Arr::pull($modelData, 'review_visibility');
            data_set($modelData, 'settings.reviews.visibility.private', (bool)data_get($visibility, 'visibility.private', false));
            data_set($modelData, 'settings.reviews.visibility.public', (bool)data_get($visibility, 'visibility.public', true));
        }

        if (Arr::exists($modelData, 'review_publishing')) {
            $reviewPublishing   = Arr::pull($modelData, 'review_publishing');
            $autoPublishingMode = Arr::get($reviewPublishing, 'auto_publishing.mode');

            data_set($modelData, 'settings.reviews.auto_publishing.mode', $autoPublishingMode);
            data_set(
                $modelData,
                'settings.reviews.auto_publishing.delay_hours',
                $autoPublishingMode === ReviewAutoPublishingEnum::DELAY->value
                    ? (int)Arr::get($reviewPublishing, 'auto_publishing.delay_hours', 24)
                    : null
            );

            if (Arr::has($shop->settings ?? [], 'reviews.auto_publishing.delay')) {
                $settings = $shop->settings;
                Arr::forget($settings, 'reviews.auto_publishing.delay');
                $shop->updateQuietly(['settings' => $settings]);
                $shop->refresh();
            }
        }

        if (Arr::exists($modelData, 'review_public_rating_threshold')) {
            data_set($modelData, 'settings.reviews.public_rating_threshold', (int)Arr::pull($modelData, 'review_public_rating_threshold'));
        }

        if (Arr::exists($modelData, 'review_minimum_rating_to_show')) {
            data_set($modelData, 'settings.reviews.minimum_rating_to_show', (int)Arr::pull($modelData, 'review_minimum_rating_to_show'));
        }

        if (Arr::exists($modelData, 'review_minimum_reviews_to_show')) {
            data_set($modelData, 'settings.reviews.minimum_reviews_to_show', (int)Arr::pull($modelData, 'review_minimum_reviews_to_show'));
        }

        if (Arr::exists($modelData, 'review_show_staff_who_reply')) {
            data_set($modelData, 'settings.reviews.show_staff_who_reply', (bool)Arr::pull($modelData, 'review_show_staff_who_reply'));
        }

        if (Arr::exists($modelData, 'review_add_other_shops')) {
            data_set($modelData, 'settings.reviews.add_other_shops', (bool)Arr::pull($modelData, 'review_add_other_shops'));
        }

        if (Arr::exists($modelData, 'review_validation_scope')) {
            foreach (Arr::pull($modelData, 'review_validation_scope') ?? [] as $row) {
                $context = data_get($row, 'context');

                if (!$context) {
                    continue;
                }

                data_set($modelData, "settings.reviews.validation_scope.$context.enabled", (bool)data_get($row, 'enabled', false));
                data_set($modelData, "settings.reviews.validation_scope.$context.scope", data_get($row, 'scope'));
            }
        }

        if (Arr::exists($modelData, 'review_approval_required')) {
            data_set($modelData, 'settings.reviews.data.approval_required', (bool)Arr::pull($modelData, 'review_approval_required'));
        }

        if (Arr::exists($modelData, 'review_hours_after_dispatched')) {
            data_set($modelData, 'settings.reviews.data.hours_after_dispatched', (int)Arr::pull($modelData, 'review_hours_after_dispatched'));
        }

        if (Arr::exists($modelData, 'review_allow_reactions')) {
            data_set($modelData, 'settings.reviews.allow_reactions', Arr::pull($modelData, 'review_allow_reactions'));
        }

        $appointmentWidgetEnabled = Arr::has($modelData, 'appointment_widget_enabled') ? (bool) Arr::pull($modelData, 'appointment_widget_enabled') : null;

        $modelData = $this->applyZoomSettings($shop, $modelData);

        if (Arr::exists($modelData, 'review_allow_reply_reactions')) {
            data_set($modelData, 'settings.reviews.allow_reply_reactions', Arr::pull($modelData, 'review_allow_reply_reactions'));
        }

        $shop    = $this->update($shop, $modelData, ['data', 'settings']);

        if (Arr::has($modelData, 'settings.stock_elsewhere.marks_new') && $shop->stockElsewhereSetting('marks_new') !== $originalStockElsewhereMarksNew) {
            DB::afterCommit(fn () => HydrateProductsStockFromOtherWarehouses::dispatch($shop));
        }

        if (Arr::has($modelData, 'settings.stock_from_other_warehouses')) {
            DB::afterCommit(function () use ($shop, $originalStockFromOtherWarehouses) {
                OrgStockHydrateProductsInOtherShops::forgetShopsListing();
                $stockFromOtherWarehouses = Shop::wellFormedStockFromOtherWarehouses(Arr::get($shop->settings, 'stock_from_other_warehouses'));
                if ($stockFromOtherWarehouses != $originalStockFromOtherWarehouses) {
                    HydrateProductsStockFromOtherWarehouses::dispatch($shop);
                }
                if (array_diff(array_column($originalStockFromOtherWarehouses, 'organisation_id'), array_column($stockFromOtherWarehouses, 'organisation_id'))) {
                    RerouteOrderHeldForOtherWarehouse::dispatchForShop($shop);
                }
            });
        }
        $changes = $shop->getChanges();
        $shop->refresh();

        foreach ($textsSwitchedToMaster as $type) {
            SyncShopTextsFromMaster::dispatch($shop, $type);
        }

        if ($collectionProductOrderSwitchedToMaster) {
            Collection::where('shop_id', $shop->id)->whereNotNull('master_collection_id')->get()
                ->each(fn (Collection $collection) => SyncCollectionWebsiteOrderFromMaster::dispatch($collection));
        }

        if (!is_null($appointmentWidgetEnabled)) {
            EnableShopAppointmentWidget::run($shop, $appointmentWidgetEnabled);
            $shop->refresh();
        }

        /*
         * The toggle is only half of it: the chat permissions are built from this setting, so a
         * shop switched on without seeding them is one whose conversations no agent can open.
         * Switching it off drops them again. The key survives, so turning chat back on does not
         * mean editing every storefront embed; it is the config endpoint that refuses to answer
         * while chat is off.
         */
        $chatEnabled = (bool) Arr::get($shop->settings ?? [], 'chat.enabled', $originalChatEnabled);

        if ($chatEnabled !== $originalChatEnabled) {
            EnableShopChatWidget::run($shop, $chatEnabled);
            $shop->refresh();
        }

        $chatSettingsChanged =
            Arr::get($shop->settings ?? [], 'chat.view_contact_options_panel') != $originalViewContactOptionsPanel
            || Arr::get($shop->settings ?? [], 'chat.data_contact_options_panel') != $originalDataContactOptionsPanel
            || Arr::get($shop->settings ?? [], 'chat.enable_chat') != $originalEnableChat;

        if ($shop->website && ($reviewRatingLabelsTouched || Arr::get($shop->settings ?? [], 'reviews') != $originalReviewSettings || $chatSettingsChanged)) {
            BreakWebsiteCache::run($shop->website, CrawlTriggerEnum::WEBSITE_UPDATE);
        }

        if ($shop->website && $shop->websiteLanguageCodes() != $originalWebsiteLanguageCodes) {
            BreakWebsiteCache::run($shop->website, null);
        }

        if ($shop->website && $documentLanguagesTouched) {
            ClearCacheByWildcard::run("irisData:website:{$shop->website->id}:*");
        }

        if ($emailLanguagesTouched || $shop->websiteLanguageCodes() != $originalWebsiteLanguageCodes) {
            TranslateEmailTexts::dispatchIfTranslated($shop);
        }

        if ($shop->website && (bool) Arr::get($shop->settings ?? [], 'packaging_and_inserts.enabled', false) !== $originalPackagingAndInsertsEnabled) {
            BreakWebsiteIrisCache::run($shop->website);
        }

        /* Compared by value rather than read off getChanges(), which reports the whole settings
           blob because the column is written as a json merge and so cannot say which key moved.

           Only a live register page is worth breaking: the cache is written by the branch that
           serves it, so anything else has nothing stored to forget. */
        $registrationSettingsChanged = Arr::only(
            Arr::get($shop->settings ?? [], 'registration', []),
            self::REGISTER_PAGE_SETTINGS
        ) != $originalRegistrationSettings;

        if ($registrationSettingsChanged) {
            $registerPage = $shop->website?->registerPage;

            if ($registerPage && $registerPage->state == WebpageStateEnum::LIVE) {
                BreakWebpageCache::run($registerPage);
            }
        }

        if (Arr::hasAny($changes, ['state', 'type'])) {
            if (Shop::wellFormedStockFromOtherWarehouses(Arr::get($shop->settings, 'stock_from_other_warehouses')) || $shop->products()->whereRaw('available_quantity_elsewhere > 0')->exists()) {
                DB::afterCommit(fn () => HydrateProductsStockFromOtherWarehouses::dispatch($shop));
            }
            GroupHydrateShops::dispatch($shop->group)->delay($this->hydratorsDelay);
            OrganisationHydrateShops::dispatch($shop->organisation)->delay($this->hydratorsDelay);
            if ($shop->master_shop_id) {
                MasterShopHydrateShops::dispatch($shop->masterShop)->delay($this->hydratorsDelay);
            }
        }

        if (Arr::has($changes, 'state') && $shop->state == ShopStateEnum::CLOSED) {
            DiscontinueProductsInClosedShop::dispatch($shop)->delay($this->hydratorsDelay);
            CancelOrdersInClosedShop::dispatch($shop)->delay($this->hydratorsDelay);
        }

        if (Arr::hasAny($changes, ['master_shop_id'])) {
            if ($shop->master_shop_id) {
                MasterShopHydrateShops::dispatch($shop->masterShop)->delay($this->hydratorsDelay);
            }
            if ($oldMasterShop) {
                MasterShopHydrateShops::dispatch($oldMasterShop)->delay($this->hydratorsDelay);
            }
        }

        if ($reHydrateChildPrices) {
            ProductHydratePricesFromMaster::dispatch($shop);
        }

        if ($bannedCountriesUpdated) {
            $oldFlattened = [];
            $newFlattened = [];
            $cast = fn ($v) => match($v) {
                'true', '1' => true, 'false', '0' => false, default => $v
            };

            foreach ($oldBannedCountries as $code => $oldVal) {
                $newVal = $newBannedCountries[$code] ?? null;
                $keys = array_unique(array_merge(array_keys((array) $oldVal), array_keys((array) $newVal)));

                foreach ($keys as $prop) {
                    $o = $cast(((array) $oldVal)[$prop] ?? null);
                    $n = $cast(((array) $newVal)[$prop] ?? null);

                    if ($o != $n) {
                        $oldFlattened["banned_country_{$code}_{$prop}"] = $o;
                        $newFlattened["banned_country_{$code}_{$prop}"] = $n;
                    }
                }
            }

            $shop->auditCustomOld = $oldFlattened;
            $shop->auditCustomNew = $newFlattened;
            $shop->auditEvent = 'update';
            $shop->isCustomEvent = true;
            Event::dispatch(new AuditCustom($shop));
        }

        PurgeIrisDocsFromVarnish::forShop($shop);

        return $shop;
    }

    /**
     * @return array<int, string>
     */
    private function salesChannelNames(Shop $shop): array
    {
        return $shop->salesChannels()->pluck('name')->sort()->values()->all();
    }

    protected function saveLetterOfAuthorisationImage(Shop $shop, string $letterImage, UploadedFile $file): void
    {
        $previousMediaId = Arr::get($shop->settings, "letter_of_authorisation.{$letterImage}_media_id");

        $media = StoreMediaFromFile::run(
            $shop,
            [
                'path'         => $file->getPathname(),
                'originalName' => $file->getClientOriginalName(),
                'extension'    => $file->getClientOriginalExtension(),
                'checksum'     => md5_file($file->getPathname()),
            ],
            "letter_of_authorisation_$letterImage"
        );

        $previousSettings = $shop->settings;
        $settings         = $previousSettings ?? [];
        data_set($settings, "letter_of_authorisation.{$letterImage}_media_id", $media->id);
        $shop->settings = $settings;
        $shop->save();
        $this->recordSettingsChange($shop, $previousSettings, $settings);

        if ($previousMediaId && $previousMediaId != $media->id) {
            Media::find($previousMediaId)?->delete();
        }
    }

    public function updateInvoiceSerialReferences(Shop $shop, array $modelData): Shop
    {
        $invoiceSerialReference = SerialReference::where('model', SerialReferenceModelEnum::INVOICE)
            ->where('container_type', 'Shop')
            ->where('container_id', $shop->id)->first();

        $previousInvoiceNumbering = [
            'invoice_numbers_format' => $invoiceSerialReference->format,
            'invoice_numbers_serial' => $invoiceSerialReference->serial,
        ];

        $invoiceSerialReference->updateQuietly(
            [
                'format' => $modelData['stand_alone_invoice_numbers_format'],
                'serial' => $modelData['stand_alone_invoice_numbers_serial'],
            ]
        );


        $refundSerialReference = SerialReference::where('model', SerialReferenceModelEnum::REFUND)
            ->where('container_type', 'Shop')
            ->where('container_id', $shop->id)->first();

        $previousInvoiceNumbering += [
            'refund_numbers_format' => $refundSerialReference->format,
            'refund_numbers_serial' => $refundSerialReference->serial,
        ];

        $refundSerialReference->updateQuietly(
            [
                'format' => $modelData['stand_alone_refund_numbers_format'],
                'serial' => $modelData['stand_alone_refund_numbers_serial'],
            ]
        );

        $previousSettings = $shop->settings ?? [];
        $settings         = $shop->settings;
        data_set($settings, 'invoicing.stand_alone_invoice_numbers', $modelData['stand_alone_invoice_numbers']);
        data_set($settings, 'invoicing.stand_alone_refund_numbers', $modelData['stand_alone_refund_numbers']);

        $shop->updateQuietly([
            'settings' => $settings,
        ]);
        $shop->refresh();
        $invoiceSerialReference->refresh();
        $refundSerialReference->refresh();

        $this->recordJsonChanges(
            $shop,
            [...$previousInvoiceNumbering, ...$this->dotJsonLeaves(['settings' => $previousSettings])],
            [
                'invoice_numbers_format' => $invoiceSerialReference->format,
                'invoice_numbers_serial' => $invoiceSerialReference->serial,
                'refund_numbers_format'  => $refundSerialReference->format,
                'refund_numbers_serial'  => $refundSerialReference->serial,
                ...$this->dotJsonLeaves(['settings' => $settings]),
            ]
        );

        return $shop;
    }

    protected function syncReviewRatingLabels(Shop $shop, ?array $reviewRatingLabels): void
    {
        $baseQuery = ReviewRatingLabel::query()
            ->where('model_type', 'shop')
            ->where('model_id', $shop->id);

        if ($reviewRatingLabels === null) {
            $baseQuery->delete();

            return;
        }

        $keepKeys = [];

        foreach (ReviewContextEnum::values() as $reviewContext) {
            foreach (ReviewRatingDimensionEnum::values() as $index => $dimension) {
                $label = trim((string)data_get($reviewRatingLabels, "$reviewContext.$dimension", ''));

                if ($label === '') {
                    continue;
                }

                $keepKey            = "$reviewContext:$dimension";
                $keepKeys[$keepKey] = true;

                ReviewRatingLabel::query()->updateOrCreate(
                    [
                        'model_type'     => 'shop',
                        'model_id'       => $shop->id,
                        'review_context' => $reviewContext,
                        'dimension'      => $dimension,
                    ],
                    [
                        'label'      => $label,
                        'sort_order' => $index,
                        'is_active'  => true,
                    ]
                );
            }
        }

        $baseQuery
            ->get()
            ->each(function (ReviewRatingLabel $reviewRatingLabel) use ($keepKeys): void {
                $reviewContext = $reviewRatingLabel->review_context instanceof ReviewContextEnum
                    ? $reviewRatingLabel->review_context->value
                    : (string)$reviewRatingLabel->review_context;
                $dimension     = $reviewRatingLabel->dimension instanceof ReviewRatingDimensionEnum
                    ? $reviewRatingLabel->dimension->value
                    : (string)$reviewRatingLabel->dimension;
                $key           = "$reviewContext:$dimension";

                if (!isset($keepKeys[$key])) {
                    $reviewRatingLabel->delete();
                }
            });
    }

    /**
     * @return array<string, 'int'|'float'|'bool'|'string'>
     */
    public static function zentradaSettingFields(): array
    {
        $fields = [
            'promotion_discount'        => 'float',
            'import_orders'             => 'bool',
            'customer_reference'        => 'string',
            'non_eu_customer_reference' => 'string',
            'orders_user_id'            => 'int',
        ];
        foreach (range(1, ZentradaWebApi::MAX_VOLUME_TIERS) as $tier) {
            $fields["tier_{$tier}_quantity"] = 'int';
            $fields["tier_{$tier}_discount"] = 'float';
        }

        return $fields;
    }

    public function rules(): array
    {
        $rules = [
            'staff_chat_crm_user_ids'        => ['sometimes', 'array'],
            'staff_chat_crm_user_ids.*'      => ['integer', 'exists:users,id'],
            'staff_chat_crm_backup_user_ids'   => ['sometimes', 'array'],
            'staff_chat_crm_backup_user_ids.*' => ['integer', 'exists:users,id'],
            'staff_chat_warehouse_user_ids'          => ['sometimes', 'array'],
            'staff_chat_warehouse_user_ids.*'        => ['integer', 'exists:users,id'],
            'staff_chat_warehouse_backup_user_ids'   => ['sometimes', 'array'],
            'staff_chat_warehouse_backup_user_ids.*' => ['integer', 'exists:users,id'],
            'invoice_serial_references'   => ['sometimes', 'array'],
            'registration_needs_approval' => ['sometimes', 'boolean'],
            'stand_alone_invoice_numbers' => ['sometimes', 'boolean'],
            'master_shop_id'              => [
                'sometimes',
                'nullable',
                Rule::Exists('master_shops', 'id')->where('group_id', $this->organisation->group_id)

            ],

            'name'                                                    => ['sometimes', 'required', 'string', 'max:255'],
            'short_name'                                              => ['sometimes', 'nullable', 'string', 'max:32'],
            'code'                                                    => [
                'sometimes',
                'required',
                'max:8',
                'alpha_dash',
                new IUnique(
                    table: 'shops',
                    extraConditions: [

                        ['column' => 'group_id', 'value' => $this->organisation->group_id],
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->shop->id
                        ],
                    ]
                ),

            ],
            'contact_name'                                            => ['sometimes', 'nullable', 'string', 'max:255'],
            'company_name'                                            => ['sometimes', 'nullable', 'string', 'max:255'],
            'email'                                                   => ['sometimes', 'nullable', 'email'],
            'phone'                                                   => ['sometimes', 'nullable'],
            'identity_document_number_label'                          => ['sometimes', 'nullable', 'string'],
            'identity_document_number_alt_label'                      => ['sometimes', 'nullable', 'string'],
            'identity_document_number'                                => ['sometimes', 'nullable', 'string'],
            'identity_document_number_alt'                            => ['sometimes', 'nullable', 'string'],
            'identity_document_type'                                  => ['sometimes', 'nullable', 'string'],
            'type'                                                    => ['sometimes', 'required', $this->organisation->type === OrganisationTypeEnum::DIGITAL_AGENCY ? Rule::enum(ShopTypeEnum::class) : Rule::enum(ShopTypeEnum::class)->except([ShopTypeEnum::DIGITAL_AGENCY])],
            'currency_id'                                             => ['sometimes', 'required', 'exists:currencies,id'],
            'country_id'                                              => ['sometimes', 'required', 'exists:countries,id'],
            'language_id'                                             => ['sometimes', 'required', 'exists:languages,id'],
            'timezone_id'                                             => ['sometimes', 'required', 'exists:timezones,id'],
            'address'                                                 => ['sometimes', 'required', new ValidAddress(requireFullAddress: !$this->asAction)],
            'collection_address'                                      => ['sometimes', 'required', new ValidAddress(requireFullAddress: !$this->asAction)],
            'state'                                                   => $this->asAction
                ? ['sometimes', Rule::enum(ShopStateEnum::class)]
                : ['prohibited'],
            'shopify_shop_name'                                       => ['sometimes', 'string'],
            'shopify_api_key'                                         => ['sometimes', 'string'],
            'shopify_api_secret'                                      => ['sometimes', 'string'],
            'shopify_access_token'                                    => ['sometimes', 'string'],
            'registration_number'                                     => ['sometimes', 'string'],
            'vat_number'                                              => ['sometimes', 'string'],
            'ebay_redirect_key'                                       => ['sometimes', 'string'],
            'ebay_marketplace_id'                                     => ['sometimes', 'string'],
            'ebay_warehouse_city'                                     => ['sometimes', 'string'],
            'ebay_warehouse_state'                                    => ['sometimes', 'string'],
            'ebay_warehouse_country'                                  => ['sometimes', 'string'],
            'faire_access_token'                                      => ['sometimes', 'string'],
            'faire_order_from_days'                                   => ['sometimes', 'integer', 'min:1', 'max:21'],
            'faire_is_shipping_by_external'                           => ['sometimes', 'boolean'],
            'faire_dont_send_first_orders_automatically_to_warehouse' => ['sometimes', 'boolean'],
            'faire_funded_shipping_rates'                             => [
                'sometimes',
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail) {
                    foreach (preg_split('/\R/', (string)$value) as $line) {
                        if (trim($line) !== '' && !preg_match(UpdateShippingFaireOrder::FUNDED_SHIPPING_RATE_LINE, trim($line))) {
                            $fail(__('Each line needs a country code and two prices, like SK 5.04 6.49. This line is not: :line', ['line' => trim($line)]));

                            return;
                        }
                    }
                    $countryCodes = array_keys(UpdateShippingFaireOrder::parseFundedShippingRates((string)$value));
                    $unknown      = array_diff($countryCodes, Country::whereIn('code', $countryCodes)->pluck('code')->all());
                    if ($unknown) {
                        $fail(__('These are not country codes: :codes', ['codes' => implode(', ', $unknown)]));
                    }
                },
            ],
            'wix_access_token'                                        => ['sometimes', 'string'],
            'wix_order_from_days'                                     => ['sometimes', 'string'],
            'shopify_order_from_days'                                 => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
            'shopify_location_id'                                     => ['sometimes', 'nullable', 'string', 'starts_with:gid://shopify/Location/'],
            'gads_customer_id'                                        => ['sometimes', 'nullable', 'string'],
            'gads_login_customer_id'                                  => ['sometimes', 'nullable', 'string'],
            'gads_user_list_id'                                       => ['sometimes', 'nullable', 'string'],
            'gads_audience_scope'                                     => ['sometimes', 'nullable', 'in:subscribed,all'],
            'meta_ads_ad_account_id'                                  => ['sometimes', 'nullable', 'string'],
            'meta_ads_access_token'                                   => ['sometimes', 'nullable', 'string'],
            'meta_ads_campaign_name_prefix'                           => ['sometimes', 'nullable', 'string'],
            'meta_social_facebook_page_id'                            => ['sometimes', 'nullable', 'string', 'regex:/^\d*$/'],
            'meta_social_instagram_account_id'                        => ['sometimes', 'nullable', 'string', 'regex:/^\d*$/'],
            'meta_social_access_token'                                => ['sometimes', 'nullable', 'string'],
            'mailbox_sender_name'                                     => ['sometimes', 'nullable', 'string', 'max:128'],
            'letter_of_authorisation_enabled'                         => ['sometimes', 'boolean'],
            'letter_of_authorisation_company_name'                    => ['sometimes', 'nullable', 'string', 'max:255'],
            'letter_of_authorisation_body'                            => ['sometimes', 'nullable', 'string', 'max:20000'],
            'letter_of_authorisation_signatory'                       => ['sometimes', 'nullable', 'string', 'max:255'],
            'letter_of_authorisation_footer'                          => ['sometimes', 'nullable', 'string', 'max:5000'],
            'letter_of_authorisation_logo'                            => ['sometimes', File::image()->types(['png', 'jpg', 'jpeg'])->max(4 * 1024)],
            'letter_of_authorisation_signature'                       => ['sometimes', File::image()->types(['png', 'jpg', 'jpeg'])->max(2 * 1024)],
            'enable_chat'                                             => ['sometimes', 'boolean'],
            'chat_enabled'                                            => ['sometimes', 'boolean'],
            'appointment_widget_enabled'                              => ['sometimes', 'boolean'],
            'appointment_notify_shop'                                 => ['sometimes', 'boolean'],
            'appointment_notify_email'                                => ['sometimes', 'nullable', 'email', 'max:255'],
            'appointment_notify_staff'                                => ['sometimes', 'boolean'],
            'appointment_one_at_a_time'                               => ['sometimes', 'boolean'],
            'zoom_account_id'                                         => ['sometimes', 'nullable', 'string', 'max:255'],
            'zoom_client_id'                                          => ['sometimes', 'nullable', 'string', 'max:255'],
            'zoom_client_secret'                                      => ['sometimes', 'nullable', 'string', 'max:255'],
            'zoom_host_email'                                         => ['sometimes', 'nullable', 'email', 'max:255'],
            'gmail_showroom_senders'                                  => [
                'sometimes',
                'nullable',
                'array',
                function (string $attribute, mixed $senders, Closure $fail) {
                    foreach ((array) $senders as $sender) {
                        if (! is_string($sender) || ! preg_match('/^[^@\s]*@[^@\s]+\.[^@\s]+$/', $sender)) {
                            $fail(__('":sender" is not an email address or @domain', ['sender' => is_string($sender) ? $sender : '']));
                        }
                    }
                },
            ],
            'chat_hours_start'                                        => ['sometimes', 'nullable', 'date_format:H:i'],
            'chat_hours_end'                                          => ['sometimes', 'nullable', 'date_format:H:i'],
            'chat_unclaimed_website_seconds'                          => ['sometimes', 'nullable', 'integer', 'min:0', 'max:604800'],
            'chat_unclaimed_whatsapp_seconds'                         => ['sometimes', 'nullable', 'integer', 'min:0', 'max:604800'],
            'chat_unclaimed_email_hours'                              => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:168'],
            'chat_email_offline_replies'                              => ['sometimes', 'boolean'],
            'chat_instant_drafts'                                     => ['sometimes', 'boolean'],
            'chat_email_split_new_threads'                            => ['sometimes', 'boolean'],
            'chat_whatsapp_offline_replies'                           => ['sometimes', 'boolean'],
            'send_chat_ai_suggestions'                                => ['sometimes', 'boolean'],
            'view_contact_options_panel'                              => ['sometimes', 'boolean'],
            'data_contact_options_panel'                              => ['sometimes', 'nullable', 'array'],
            'data_contact_options_panel.*.icon'                       => ['sometimes', 'nullable'],
            'data_contact_options_panel.*.label'                      => ['sometimes', 'nullable', 'string', 'max:255'],
            'data_contact_options_panel.*.url'                        => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_shipping_by_external'                                 => ['sometimes', 'boolean'],
            'portal_link'                                             => ['sometimes', 'nullable', 'string'],
            'widget_key'                                              => ['sometimes', 'nullable', 'string'],
            'required_approval'                                       => ['sometimes', 'boolean'],
            'required_phone_number'                                   => ['sometimes', 'boolean'],
            'marketing_opt_in_default'                                => ['sometimes', 'boolean'],
            'marketing_opt_in_label'                                  => ['sometimes', 'string'],
            'whatsapp_newsletter_default'                             => ['sometimes', 'boolean'],
            'whatsapp_newsletter_label'                               => ['sometimes', 'string'],
            'invoice_footer'                                          => ['sometimes', 'string', 'max:10000'],
            'download_pdf_columns'                                    => ['sometimes', 'array'],
            'extra_languages'                                         => ['sometimes', 'array', 'nullable'],
            'enabled_languages'                                       => ['sometimes', 'array', 'nullable'],
            'channel_languages'                                       => ['sometimes', 'boolean'],
            'document_languages'                                      => ['sometimes', 'boolean'],
            'email_languages'                                         => ['sometimes', 'boolean'],
            'enabled_languages.*'                                     => ['integer', Rule::exists('languages', 'id')->where('status', true)],
            'preview_languages'                                       => ['sometimes', 'array', 'nullable'],
            'preview_languages.*'                                     => ['integer', Rule::exists('languages', 'id')->where('status', true)],
            'image'                                                   => [
                'sometimes',
                'nullable',
                File::image()
                    ->max(12 * 1024)
            ],
            'colour'                                                  => ['sometimes', 'string'],
            'collection_follow_master'                                => ['sometimes', 'boolean'],
            'department_follow_master'                                => ['sometimes', 'boolean'],
            'sub_department_follow_master'                            => ['sometimes', 'boolean'],
            'family_follow_master'                                    => ['sometimes', 'boolean'],
            'product_follow_master'                                   => ['sometimes', 'boolean'],
            'related_product_follow_master'                           => ['sometimes', 'boolean'],
            'shopkeeper_in_charge_id'                                 => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'related_product_categories_follow_master'                => ['sometimes', 'boolean'],
            'family_indexing_follow_master'                           => ['sometimes', 'boolean'],
            'family_order_follow_master'                              => ['sometimes', 'boolean'],
            'collection_product_order_follow_master'                  => ['sometimes', 'boolean'],
            'allow_stocks_to_be_shown_on_iris'                        => ['sometimes', 'boolean'],
            'send_orders_before_filled'                               => ['sometimes', 'boolean'],
            'hold_orders_until_shipping_paid'                         => ['sometimes', 'boolean'],
            'allow_incoming_stocks_to_be_shown_on_iris'               => ['sometimes', 'boolean'],
            'product_price_currency_exchange'                         => ['sometimes', 'numeric', 'min:0'],
            'proforma_footer'                                         => ['sometimes', 'string', 'max:10000'],
            'zero_tax_invoice_footer'                                 => ['sometimes', 'nullable', 'string', 'max:10000'],
            'family_webpage_split_description'                        => ['sometimes', 'boolean'],
            'reviews'                                                 => ['sometimes', 'boolean'],
            'review_rating_labels'                                    => ['sometimes', 'nullable', 'array'],
            'review_rating_labels.*'                                  => ['sometimes', 'array'],
            'review_rating_labels.*.*'                                => ['sometimes', 'nullable', 'string', 'max:255'],
            'review_visibility'                                       => ['sometimes', 'nullable', 'array'],
            'review_visibility.visibility.private'                    => ['sometimes', 'boolean'],
            'review_visibility.visibility.public'                     => ['sometimes', 'boolean'],
            'review_publishing'                                       => ['sometimes', 'nullable', 'array'],
            'review_publishing.auto_publishing.mode'                  => ['sometimes', 'required', Rule::enum(ReviewAutoPublishingEnum::class)],
            'review_publishing.auto_publishing.delay_hours'           => ['sometimes', 'nullable', 'integer', 'min:1', 'required_if:review_publishing.auto_publishing.mode,' . ReviewAutoPublishingEnum::DELAY->value],
            'review_public_rating_threshold'                          => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'review_minimum_rating_to_show'                           => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'review_minimum_reviews_to_show'                          => ['sometimes', 'nullable', 'integer', 'min:0'],
            'review_show_staff_who_reply'                             => ['sometimes', 'boolean'],
            'review_add_other_shops'                                  => ['sometimes', 'boolean'],
            'review_validation_scope'                                 => ['sometimes', 'nullable', 'array'],
            'review_validation_scope.*.context'                       => ['sometimes', 'required', 'string'],
            'review_validation_scope.*.label'                         => ['sometimes', 'nullable', 'string'],
            'review_validation_scope.*.enabled'                       => ['sometimes', 'boolean'],
            'review_validation_scope.*.scope'                         => ['sometimes', 'nullable', Rule::enum(ReviewValidationScopeEnum::class)],
            'review_approval_required'                                => ['sometimes', 'boolean'],
            'review_hours_after_dispatched'                           => ['sometimes', 'nullable', 'integer', 'min:1'],
            'review_allow_reactions'                                  => ['sometimes', 'boolean'],
            'review_allow_reply_reactions'                            => ['sometimes', 'boolean'],
            'dispatch_require_shipping'                               => ['sometimes', 'boolean'],
            'excess_refund_mode'                                       => ['sometimes', Rule::in(['credit', 'refund'])],
            'packaging_and_inserts_enabled'                           => ['sometimes', 'boolean'],
            'zentrada_promotion_discount'                             => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99.99'],
            'zentrada_tier_1_quantity'                                 => ['sometimes', 'nullable', 'integer', 'min:2'],
            'zentrada_tier_1_discount'                                 => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99.99'],
            'zentrada_tier_2_quantity'                                 => ['sometimes', 'nullable', 'integer', 'min:2'],
            'zentrada_tier_2_discount'                                 => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99.99'],
            'zentrada_tier_3_quantity'                                 => ['sometimes', 'nullable', 'integer', 'min:2'],
            'zentrada_tier_3_discount'                                 => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99.99'],
            'zentrada_import_orders'                                  => ['sometimes', 'boolean'],
            'zentrada_customer_reference'                             => ['sometimes', 'nullable', 'string', 'max:64', Rule::exists('customers', 'reference')->where('shop_id', $this->shop->id)],
            'zentrada_non_eu_customer_reference'                      => ['sometimes', 'nullable', 'string', 'max:64', Rule::exists('customers', 'reference')->where('shop_id', $this->shop->id)],
            'zentrada_orders_user_id'                                 => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'newsletter_to_suppliers'                                 => ['sometimes', 'boolean'],
            'pre_order_enabled'                                       => ['sometimes', 'boolean'],
            'pre_order_deposit_percentage'                            => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'pre_order_full_payment_below'                            => ['sometimes', 'numeric', 'min:0'],
            'pre_order_default_lead_time_days'                        => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'pre_order_dispatch_range_weeks'                          => ['sometimes', 'integer', 'min:0', 'max:52'],
            'pre_order_balance_due_days'                              => ['sometimes', 'integer', 'min:1', 'max:90'],
            'pre_order_balance_first_reminder_day'                    => ['sometimes', 'integer', 'min:1', 'max:90'],
            'pre_order_balance_second_reminder_day'                   => ['sometimes', 'integer', 'min:1', 'max:90'],
            'pre_order_balance_cancel_after_days'                     => ['sometimes', 'integer', 'min:1', 'max:180'],
            'pre_order_free_cancellation_working_days'                => ['sometimes', 'integer', 'min:0', 'max:30'],
            'pre_order_late_cancellation_days'                        => ['sometimes', 'integer', 'min:1', 'max:365'],
            'pre_order_pallet_weight_kg'                              => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'pre_order_pallet_longest_side_cm'                        => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'pre_order_pallet_quote_tolerance_percentage'             => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'pre_order_pallet_rates'                                  => ['sometimes', 'array'],
            'pre_order_pallet_rates.*.country_code'                   => ['required', 'string', 'size:2'],
            'pre_order_pallet_rates.*.amount'                         => ['required', 'numeric', 'min:0'],
            'payment_settlement_tolerance'                            => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'unpaid_channel_orders_enabled'                           => ['sometimes', 'boolean'],
            'unpaid_channel_orders_reminder_day'                      => ['sometimes', 'integer', 'min:1', 'max:60'],
            'unpaid_channel_orders_final_reminder_day'                => ['sometimes', 'integer', 'min:2', 'max:90'],
            'unpaid_channel_orders_cancel_after_days'                 => ['sometimes', 'integer', 'min:3', 'max:120'],
            'claims_self_service'                                     => ['sometimes', 'boolean'],
            'claims_auto_approve'                                     => ['sometimes', 'boolean'],
            'customer_returns_enabled'                                => ['sometimes', 'boolean'],
            'customer_returns_window_days'                            => ['sometimes', 'integer', 'min:1', 'max:365'],
            'claims_max_claim_amount'                                 => ['sometimes', 'numeric', 'min:0', 'max:100000'],
            'claims_window_days'                                      => ['sometimes', 'integer', 'min:1', 'max:365'],
            'claims_allowance_floor'                                  => ['sometimes', 'numeric', 'min:0', 'max:100000'],
            'claims_allowance_share'                                  => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'claims_max_claims_in_window'                             => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'claims_claim_days'                                       => ['sometimes', 'integer', 'min:1', 'max:'.CheckClaimCompensation::MAX_AGE_DAYS],
            'claims_reply_hours'                                      => ['sometimes', 'integer', 'min:1', 'max:720'],
            'unpaid_bank_orders_enabled'                              => ['sometimes', 'boolean'],
            'unpaid_bank_orders_reminder_every_days'                  => ['sometimes', 'integer', 'min:1', 'max:60'],
            'unpaid_bank_orders_cancel_after_days'                    => ['sometimes', 'integer', 'min:2', 'max:180'],
            'customer_losing_after_days'                              => ['sometimes', 'integer', 'min:1', 'max:3650'],
            'customer_lost_after_days'                                => ['sometimes', 'integer', 'min:2', 'max:3650'],
            'bank_transfer_instructions_for_email'                    => ['sometimes', 'nullable', 'string', 'max:10000'],
            'access_id'                                               => ['sometimes', 'nullable', 'string'],
            'access_key'                                              => ['sometimes', 'nullable', 'string'],
            'region'                                                  => ['sometimes', 'nullable', Rule::enum(SesRegionEnum::class)],
            'customer_notification_access_id'                         => ['sometimes', 'nullable', 'string'],
            'customer_notification_access_key'                        => ['sometimes', 'nullable', 'string'],
            'customer_notification_region'                            => ['sometimes', 'nullable', Rule::enum(SesRegionEnum::class)],
            'enable_whatsapp'                                         => ['sometimes', 'boolean'],
            'whatsapp_phone_number_id'                                => ['sometimes', 'nullable', 'required_if:enable_whatsapp,true', 'string'],
            'whatsapp_waba_id'                                        => ['sometimes', 'nullable', 'required_if:enable_whatsapp,true', 'string'],
            'whatsapp_phone_number'                                   => ['sometimes', 'nullable', 'required_if:enable_whatsapp,true', new Phone()],
            'follow_master_pricing'                                   => ['sometimes', 'boolean'],
            'banned_countries'                                        => ['sometimes', 'nullable', 'array'],
            'banned_countries.is_follow_organisation_banned_list'     => ['sometimes', 'boolean'],
            'banned_countries.banned_list'                            => ['sometimes', 'nullable', 'array'],
            'banned_countries.banned_list.*'                          => ['required', 'array'],
            'banned_countries.banned_list.*.postcode'                 => [
                'sometimes',
                'string',
                'nullable',
                function (string $attribute, mixed $value, Closure $fail) {
                    if ($value === null || $value === '') {
                        return;
                    }

                    // Just to check whether valid regex or not. Would throw false if it's an invalid regex since preg_match would not compile
                    if (@preg_match($value, '') === false) {
                        $fail('Invalid Postcode regex');
                    }
                },
            ],
            'banned_countries.banned_list.*.billing'                  => ['required', 'boolean'],
            'banned_countries.banned_list.*.delivery'                 => ['required', 'boolean'],
            'banned_countries.banned_list.*.ip_block'                 => ['required', 'boolean'],
        ];

        $channelIds = SalesChannel::pluck('id');
        foreach ($channelIds as $id) {
            $rules['sales_channel_' . $id] = ['sometimes', 'boolean'];
        }

        foreach ($this->preOrderTextFields($this->shop) as $field => $path) {
            $rules[$field] = ['sometimes', 'nullable', 'string', 'max:5000'];
        }

        if ($this->has('display_currencies')) {
            $rules['display_currencies']   = [$this->shop->type === ShopTypeEnum::DROPSHIPPING ? 'nullable' : 'prohibited', 'array'];
            $rules['display_currencies.*'] = ['string', Rule::in([...Shop::currencyCodesWithExchangeRate(), $this->shop->currency->code])];
        }

        if ($this->has('stock_from_other_warehouses')) {
            $rules['stock_from_other_warehouses']                   = [$this->shop->type === ShopTypeEnum::DROPSHIPPING ? 'nullable' : 'prohibited', 'array'];
            $rules['stock_from_other_warehouses.*']                 = ['array'];
            $rules['stock_from_other_warehouses.*.organisation_id'] = ['required', 'integer', 'distinct', Rule::in($this->shop->crossDispatchDirections()->filter->isCrossDispatchEnabled()->keys()->all())];
            $rules['stock_from_other_warehouses.*.safety_margin']   = ['required', 'integer', 'min:0'];
        }

        $rules['stock_elsewhere_only_elsewhere'] = ['sometimes', Rule::in(['send', 'hold'])];
        $rules['stock_elsewhere_mixed']          = ['sometimes', Rule::in(['hold', 'home'])];
        $rules['stock_elsewhere_marks_new']      = ['sometimes', 'boolean'];

        if ($this->has('warehouse_router_mode')) {
            $rules['warehouse_router_mode'] = [$this->shop->type === ShopTypeEnum::DROPSHIPPING ? 'required' : 'prohibited', Rule::in(Shop::WAREHOUSE_ROUTER_MODES)];
        }
        if ($this->has('warehouse_router_rules')) {
            $rules['warehouse_router_rules']           = [$this->shop->type === ShopTypeEnum::DROPSHIPPING ? 'required' : 'prohibited', 'array', 'size:'.count(WarehouseRouterRuleEnum::cases())];
            $rules['warehouse_router_rules.*.rule']    = ['required', 'distinct', Rule::enum(WarehouseRouterRuleEnum::class)];
            $rules['warehouse_router_rules.*.enabled'] = ['required', 'boolean'];
        }

        if (!$this->strict) {
            $rules = $this->noStrictUpdateRules($rules);
        }

        return $rules;
    }

    public static function stockFromOtherWarehousesNotLiveMessage(): string
    {
        return __('Not available yet: orders cannot be sent to another warehouse until dispatch from other warehouses is finished.');
    }

    public function getValidationMessages(): array
    {
        return [
            'stock_from_other_warehouses.prohibited'                => __('Only dropshipping shops can count the stock of other warehouses.'),
            'stock_from_other_warehouses.*.organisation_id.in'       => __('This warehouse does not ship for this shop: ask for the direction to be switched on in Dispatch from other warehouses first.'),
            'stock_from_other_warehouses.*.organisation_id.distinct' => __('This warehouse is listed twice.'),
            'stock_from_other_warehouses.*.safety_margin.required'   => __('Type how many SKOs to keep back, 0 for none.'),
            'stock_from_other_warehouses.*.safety_margin.integer'    => __('The safety margin is a whole number of SKOs, 0 or more.'),
            'stock_from_other_warehouses.*.safety_margin.min'        => __('The safety margin is a whole number of SKOs, 0 or more.'),
        ];
    }

    /**
     * One field per customer pre-order text and shop language (HELP-3678).
     *
     * @return array<string, string> field => settings path
     */
    public function preOrderTextFields(?Shop $shop): array
    {
        if (!$shop) {
            return [];
        }

        $fields = [];
        foreach (GetPreOrderText::make()->locales($shop) as $locale) {
            foreach (array_keys(GetPreOrderText::TEXTS) as $key) {
                $fields["pre_order_text__{$locale}__$key"] = "pre_orders.texts.$locale.$key";
            }
        }

        return $fields;
    }

    public function action(Shop $shop, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): Shop
    {
        if (!$audit) {
            Warehouse::disableAuditing();
        }
        $this->asAction       = true;
        $this->shop           = $shop;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->strict         = $strict;
        $this->initialisation($shop->organisation, $modelData);

        return $this->handle($shop, $this->validatedData);
    }

    private function applyZoomSettings(Shop $shop, array $modelData): array
    {
        $fields = ['account_id', 'client_id', 'client_secret', 'host_email'];
        $sent   = array_filter($fields, fn (string $field) => Arr::exists($modelData, 'zoom_'.$field));

        if (!$sent) {
            return $modelData;
        }

        $zoom = Arr::get($shop->settings, 'zoom', []);

        foreach ($sent as $field) {
            $value = trim((string) Arr::pull($modelData, 'zoom_'.$field));

            if ($field === 'client_secret') {
                if ($value !== '') {
                    $zoom['client_secret'] = Crypt::encryptString($value);
                }
                continue;
            }

            $zoom[$field] = $value;
        }

        $accountId    = Arr::get($zoom, 'account_id');
        $clientId     = Arr::get($zoom, 'client_id');
        $clientSecret = Arr::get($zoom, 'client_secret') ? Crypt::decryptString($zoom['client_secret']) : null;

        if ($accountId && $clientId && $clientSecret) {
            try {
                ZoomClient::make()->requestAccessToken($accountId, $clientId, $clientSecret);
            } catch (Throwable) {
                throw ValidationException::withMessages([
                    'zoom_'.Arr::first($sent) => __('Zoom did not accept these details. Check the account ID, client ID and client secret of the Server-to-Server OAuth app.'),
                ]);
            }
        }

        data_set($modelData, 'settings.zoom', $zoom);

        return $modelData;
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): Shop
    {
        $this->shop = $shop;
        if ($request->hasFile('letter_of_authorisation_signature') && !PdfCustomerLetterOfAuthorisation::canSign($request->user(), $shop)) {
            abort(403, __('Only an organisation or group admin can upload the signature.'));
        }
        $this->initialisation($organisation, $request);

        return $this->handle($shop, $this->validatedData);
    }

    public function jsonResponse(Shop $shop): ShopResource
    {
        return new ShopResource($shop);
    }
}
