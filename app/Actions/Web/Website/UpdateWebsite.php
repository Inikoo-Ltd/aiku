<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Tue, 18 Oct 2022 11:30:40 British Summer Time, Sheffield, UK
 *  Copyright (c) 2022, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Website;

use App\Actions\Iris\ProductionCalculator\CalculateIrisProductionEstimate;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantBudget;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Traits\UI\WithFavicon;
use App\Actions\Traits\UI\WithLogo;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Web\Website\LlmsTxt\StoreLlmsTxt;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Http\Resources\Web\WebsiteResource;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Web\Website;
use App\Rules\IUnique;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Lorisleiva\Actions\ActionRequest;

class UpdateWebsite extends OrgAction
{
    use WithActionUpdate;
    use WithWebEditAuthorisation;
    use WithLogo;
    use WithFavicon;

    private Website $website;


    public function handle(Website $website, array $modelData): Website
    {
        $previousLogo    = $website->logo;
        $previousFavicon = $website->favicon;
        $website         = $this->processWebsiteLogo($modelData, $website);
        $website         = $this->processWebsiteFavicon($modelData, $website);
        $website->load('logo', 'favicon');
        $this->recordImageChange($website, 'logo', $previousLogo, $website->logo);
        $this->recordImageChange($website, 'favicon', $previousFavicon, $website->favicon);
        data_forget($modelData, 'image');
        data_forget($modelData, 'favicon');

        $shopUpdateData = [];
        if (Arr::has($modelData, "marketing_opt_in_label")) {
            data_set($shopUpdateData, "settings.registration.marketing_opt_in_label", Arr::pull($modelData, 'marketing_opt_in_label'));
        }

        if (Arr::has($modelData, "marketing_opt_in_default")) {
            data_set($shopUpdateData, "settings.registration.marketing_opt_in_default", Arr::pull($modelData, 'marketing_opt_in_default'));
        }

        if (Arr::has($modelData, "whatsapp_newsletter_label")) {
            data_set($shopUpdateData, "settings.registration.whatsapp_newsletter_label", Arr::pull($modelData, 'whatsapp_newsletter_label'));
        }

        if (Arr::has($modelData, "whatsapp_newsletter_default")) {
            data_set($shopUpdateData, "settings.registration.whatsapp_newsletter_default", Arr::pull($modelData, 'whatsapp_newsletter_default'));
        }

        if (Arr::has($modelData, "required_phone_number")) {
            data_set($shopUpdateData, "settings.registration.require_phone_number", Arr::pull($modelData, 'required_phone_number'));
        }

        if (Arr::has($modelData, "company_name_label")) {
            data_set($shopUpdateData, "settings.registration.company_name_label", Arr::pull($modelData, "company_name_label"));
        }

        if (Arr::has($modelData, "company_name_placeholder")) {
            data_set($shopUpdateData, "settings.registration.company_name_placeholder", Arr::pull($modelData, "company_name_placeholder"));
        }

        if (Arr::has($modelData, "tax_number_is_required")) {
            data_set($shopUpdateData, "settings.registration.tax_number_is_required", Arr::pull($modelData, "tax_number_is_required"));
        }

        if (!empty($shopUpdateData)) {
            $shop = $website->shop;
            UpdateShop::run($shop, $shopUpdateData);
        }

        $hydrateDescriptionOverview = false;
        if (Arr::has($modelData, 'description_has_overview')) {
            data_set($modelData, 'settings.catalogue_pages.description_has_overview', Arr::pull($modelData, 'description_has_overview'));
            $hydrateDescriptionOverview = true;
        }

        if (Arr::has($modelData, "jira_help_desk_widget")) {
            data_set($modelData, "settings.jira_help_desk_widget", Arr::pull($modelData, "jira_help_desk_widget"));
        }

        if (Arr::has($modelData, "enable_chat")) {
            data_set($modelData, "settings.enable_chat", Arr::pull($modelData, "enable_chat"));
        }

        if (Arr::has($modelData, "view_contact_options_panel")) {
            data_set($modelData, "settings.view_contact_options_panel", Arr::pull($modelData, "view_contact_options_panel"));
        }

        if (Arr::has($modelData, "data_contact_options_panel")) {
            $previousSettings = $website->settings;
            $settings         = $previousSettings ?? [];
            data_set($settings, "data_contact_options_panel", Arr::pull($modelData, "data_contact_options_panel"));
            $website->settings = $settings;
            $website->saveQuietly();
            $this->recordSettingsChange($website, $previousSettings, $settings);
        }

        if (Arr::has($modelData, "google_tag_id")) {
            data_set($modelData, "settings.google_tag_id", Arr::pull($modelData, "google_tag_id"));
        }

        if (Arr::has($modelData, "own_cookie_banner")) {
            data_set($modelData, "settings.own_cookie_banner", (bool) Arr::pull($modelData, "own_cookie_banner"));
        }

        if (Arr::has($modelData, "google_tag_gateway_path")) {
            data_set($modelData, "settings.google_tag_gateway_path", Arr::pull($modelData, "google_tag_gateway_path"));
        }

        if (Arr::has($modelData, "ga4_measurement_id")) {
            data_set($modelData, "settings.ga4_measurement_id", Arr::pull($modelData, "ga4_measurement_id"));
        }

        if (Arr::has($modelData, "ga4_api_secret")) {
            data_set($modelData, "settings.ga4_api_secret", Arr::pull($modelData, "ga4_api_secret"));
        }

        if (Arr::has($modelData, "gsc_content")) {
            data_set($modelData, "settings.gsc_content", Arr::pull($modelData, "gsc_content"));
        }

        if (Arr::has($modelData, "catalogue_template")) {
            data_set($modelData, "settings.catalogue_template", Arr::pull($modelData, "catalogue_template"));
        }


        if (Arr::has($modelData, "sound_player_style")) {
            data_set($modelData, "settings.sound_player_style", Arr::pull($modelData, "sound_player_style"));
        }

        if (Arr::has($modelData, "return_policy")) {
            data_set($modelData, "settings.return_policy", Arr::pull($modelData, "return_policy"));
        }

        if (Arr::has($modelData, "script_website")) {
            data_set($modelData, "settings.script_website.header", Arr::pull($modelData, "script_website"));
        }

        if (Arr::has($modelData, "welcome_message")) {
            data_set($modelData, "settings.welcome_message", Arr::pull($modelData, "welcome_message"));
        }

        if (Arr::has($modelData, "privacy_policy_url")) {
            data_set($modelData, "settings.privacy_policy_url", Arr::pull($modelData, "privacy_policy_url") ?: null);
        }

        if (Arr::has($modelData, 'title_recommender')) {
            data_set($modelData, 'settings.recommender_web_block.title', Arr::pull($modelData, 'title_recommender'));
        }
        if (Arr::has($modelData, 'min_amt_shown_recommender')) {
            data_set($modelData, 'settings.recommender_web_block.min_amt_shown', Arr::pull($modelData, 'min_amt_shown_recommender', 5));
        }
        if (Arr::has($modelData, 'max_amt_shown_recommender')) {
            data_set($modelData, 'settings.recommender_web_block.max_amt_shown', Arr::pull($modelData, 'max_amt_shown_recommender', 100));
        }

        if (Arr::has($modelData, 'title_product_category_recommender')) {
            data_set($modelData, 'settings.recommender_product_category_web_block.title', Arr::pull($modelData, 'title_product_category_recommender'));
        }

        if (Arr::has($modelData, 'min_amt_shown_recommender_product_category')) {
            data_set($modelData, 'settings.recommender_product_category_web_block.min_amt_shown', Arr::pull($modelData, 'min_amt_shown_recommender_product_category', 5));
        }

        if (Arr::has($modelData, 'max_amt_shown_recommender_product_category')) {
            data_set($modelData, 'settings.recommender_product_category_web_block.max_amt_shown', Arr::pull($modelData, 'max_amt_shown_recommender_product_category', 100));
        }

        if (Arr::has($modelData, 'webpage_title_prefix')) {
            data_set($modelData, 'settings.webpage.title_prefix', Arr::pull($modelData, 'webpage_title_prefix', null));
        }

        if (Arr::has($modelData, 'webpage_title_suffix')) {
            data_set($modelData, 'settings.webpage.title_suffix', Arr::pull($modelData, 'webpage_title_suffix', null));
        }
        foreach (['hreflang_group' => 'group', 'hreflang_code' => 'code', 'hreflang_x_default' => 'x_default'] as $field => $key) {
            if (Arr::has($modelData, $field)) {
                data_set($modelData, "settings.hreflang.$key", Arr::pull($modelData, $field));
            }
        }

        if (Arr::has($modelData, 'show_price')) {
            data_set($modelData, 'settings.webpage.show_price', Arr::pull($modelData, 'show_price', false));
        }

        if (Arr::has($modelData, 'shopping_assistant_enabled')) {
            data_set($modelData, 'settings.shopping_assistant.enabled', (bool)Arr::pull($modelData, 'shopping_assistant_enabled'));
        }

        if (Arr::has($modelData, 'search_keep_exploring')) {
            data_set($modelData, 'settings.search_keep_exploring', (bool)Arr::pull($modelData, 'search_keep_exploring'));
        }

        if (Arr::has($modelData, 'shopping_assistant_name')) {
            data_set($modelData, 'settings.shopping_assistant.name', Arr::pull($modelData, 'shopping_assistant_name'));
        }

        $budgetChanged = Arr::has($modelData, 'shopping_assistant_monthly_budget');
        if ($budgetChanged) {
            $budget = Arr::pull($modelData, 'shopping_assistant_monthly_budget');
            data_set($modelData, 'settings.shopping_assistant.monthly_budget', is_numeric($budget) ? (float) $budget : null);
        }

        foreach (array_keys(CalculateIrisProductionEstimate::PRODUCT_TYPE_DEFAULTS) as $productType) {
            foreach (CalculateIrisProductionEstimate::SETTING_KEYS as $key) {
                if (Arr::has($modelData, "production_calculator_{$productType}_{$key}")) {
                    data_set($modelData, "settings.production_calculator.$productType.$key", (float) Arr::pull($modelData, "production_calculator_{$productType}_{$key}"));
                }
            }
        }

        // Handle LLMs.txt file upload
        if (Arr::has($modelData, 'llms_txt') && $modelData['llms_txt'] instanceof \Illuminate\Http\UploadedFile) {
            $file = Arr::pull($modelData, 'llms_txt');
            StoreLlmsTxt::make()->action($website, [], $file);
        }
        data_forget($modelData, 'llms_txt');

        $website = $this->update($website, $modelData, ['data', 'settings']);

        if ($budgetChanged) {
            GetShoppingAssistantBudget::forget($website);
        }

        $changes = Arr::except($website->getChanges(), ['updated_at', 'last_fetched_at']);

        if ($hydrateDescriptionOverview) {
            WebsiteGenerateFamiliesOverviewPages::dispatch($website);
        }

        if (Arr::hasAny($changes, ['domain', 'settings'])) {
            BreakWebsiteCache::run($website, CrawlTriggerEnum::WEBSITE_UPDATE);
        }

        return $website;
    }


    public function rules(): array
    {
        $rules = [
            'domain'                                     => [
                'sometimes',
                'required',
                'ascii',
                'lowercase',
                'max:255',
                new IUnique(
                    table: 'websites',
                    extraConditions: [
                        [
                            'column' => 'group_id',
                            'value'  => $this->organisation->group_id
                        ],
                        [
                            'column'   => 'status',
                            'operator' => '=',
                            'value'    => true
                        ],
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->website->id
                        ],
                    ]
                )
            ],
            'code'                                       => [
                'sometimes',
                'required',
                'ascii',
                'lowercase',
                'max:64',
                'alpha_dash',
                new IUnique(
                    table: 'websites',
                    extraConditions: [

                        ['column' => 'group_id', 'value' => $this->organisation->group_id],
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->website->id
                        ],
                    ]
                ),

            ],
            'name'                                       => ['sometimes', 'required', 'string', 'max:255'],
            'launched_at'                                => ['sometimes', 'date'],
            'state'                                      => ['sometimes', Rule::enum(WebsiteStateEnum::class)],
            'status'                                     => ['sometimes', 'boolean'],
            'google_tag_id'                              => ['sometimes', 'nullable', 'string', 'regex:/^GTM-[A-Z0-9]+$/'],
            'google_tag_gateway_path'                    => ['sometimes', 'nullable', 'string', 'regex:/^\/[A-Za-z0-9]+$/'],
            'ga4_measurement_id'                         => ['sometimes', 'nullable', 'string', 'regex:/^G-[A-Z0-9]+$/'],
            'ga4_api_secret'                             => ['sometimes', 'nullable', 'string', 'max:255'],
            'gsc_content'                                => ['sometimes', 'nullable', 'string', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'catalogue_template'                         => ['sometimes', 'array'],
            'sound_player_style'                         => ['sometimes', 'string', Rule::in(['rainbow', 'mono', 'wave', 'equalizer', 'minimal'])],
            'jira_help_desk_widget'                      => ['sometimes', 'nullable', 'string'],
            'return_policy'                              => ['sometimes', 'string'],
            'image'                                      => ['sometimes', 'nullable', File::image()->max(12 * 1024)],
            'favicon'                                    => ['sometimes', 'nullable', File::image()->max(12 * 1024)],
            'marketing_opt_in_label'                     => ['sometimes', 'string'],
            'marketing_opt_in_default'                   => ['sometimes', 'boolean'],
            'whatsapp_newsletter_label'                  => ['sometimes', 'string'],
            'whatsapp_newsletter_default'                => ['sometimes', 'boolean'],
            'script_website'                             => ['sometimes', 'nullable', 'string'],
            'llms_txt'                                   => ['sometimes', 'nullable', File::types(['txt'])->max(50)], // 50KB max
            'enable_chat'                                => ['sometimes', 'boolean'],
            'own_cookie_banner'                          => ['sometimes', 'boolean'],
            'view_contact_options_panel'                 => ['sometimes', 'boolean'],
            'data_contact_options_panel'                 => ['sometimes', 'nullable', 'array'],
            'data_contact_options_panel.*.icon'          => ['sometimes', 'nullable'],
            'data_contact_options_panel.*.label'         => ['sometimes', 'nullable', 'string', 'max:255'],
            'data_contact_options_panel.*.url'           => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_has_overview'                   => ['sometimes', 'boolean'],
            'welcome_message'                            => ['sometimes', 'nullable', 'string'],
            'privacy_policy_url'                         => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'company_name_label'                         => ['sometimes', 'nullable', 'string'],
            'company_name_placeholder'                   => ['sometimes', 'nullable', 'string'],
            'tax_number_is_required'                     => ['sometimes', 'nullable', 'boolean'],
            'title_recommender'                          => ['sometimes', 'nullable', 'string'],
            'min_amt_shown_recommender'                  => ['sometimes', 'numeric', 'min:1'],
            'max_amt_shown_recommender'                  => ['sometimes', 'numeric', 'min:1'],
            'title_product_category_recommender'         => ['sometimes', 'nullable', 'string'],
            'min_amt_shown_recommender_product_category' => ['sometimes', 'numeric', 'min:1'],
            'max_amt_shown_recommender_product_category' => ['sometimes', 'numeric', 'min:1'],
            'webpage_title_prefix'                       => ['sometimes', 'nullable', 'string'],
            'webpage_title_suffix'                       => ['sometimes', 'nullable', 'string'],
            'show_price'                                 => ['sometimes', 'nullable', 'boolean'],
            'shopping_assistant_enabled'                 => ['sometimes', 'boolean'],
            'shopping_assistant_name'                    => ['sometimes', 'nullable', 'string', 'max:30'],
            'shopping_assistant_monthly_budget'          => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'search_keep_exploring'                      => ['sometimes', 'boolean'],
            ...$this->productionCalculatorRules(),
            'hreflang_group'                             => ['sometimes', 'nullable', 'string', 'max:64'],
            'hreflang_code'                              => ['sometimes', 'nullable', 'string', 'regex:/^[a-z]{2,3}(-[A-Z]{2})?$/'],
            'hreflang_x_default'                         => ['sometimes', 'boolean'],
        ];

        if (!$this->strict) {
            $rules['last_fetched_at'] = ['sometimes', 'date'];
            $rules['domain']          = [
                'sometimes',
                'required',
                'ascii',
                'lowercase',
                'max:255',
                new IUnique(
                    table: 'websites',
                    extraConditions: [
                        [
                            'column' => 'organisation_id',
                            'value'  => $this->organisation->id
                        ],
                        [
                            'column'   => 'status',
                            'operator' => '=',
                            'value'    => true
                        ],
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->website->id
                        ],
                    ]
                )
            ];
        }

        return $rules;
    }

    public function action(Website $website, array $modelData, int $hydratorsDelay = 0, $strict = true, bool $audit = true): Website
    {
        if (!$audit) {
            Website::disableAuditing();
        }
        $this->strict         = $strict;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->asAction       = true;
        $this->website        = $website;

        $this->initialisation($website->organisation, $modelData);

        return $this->handle($website, $this->validatedData);
    }

    public function asController(Website $website, ActionRequest $request): Website
    {
        $this->website = $website;
        $this->initialisationFromShop($website->shop, $request);

        return $this->handle($website, $this->validatedData);
    }


    public function inFulfilment(Fulfilment $fulfilment, Website $website, ActionRequest $request): Website
    {
        $this->website = $website;
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle($website, $this->validatedData);
    }

    public function jsonResponse(Website $website): WebsiteResource
    {
        return new WebsiteResource($website);
    }

    private function productionCalculatorRules(): array
    {
        $rules = [];
        foreach (array_keys(CalculateIrisProductionEstimate::PRODUCT_TYPE_DEFAULTS) as $productType) {
            foreach (CalculateIrisProductionEstimate::SETTING_KEYS as $key) {
                $rules["production_calculator_{$productType}_{$key}"] = ['sometimes', 'required', $key === 'batch_minimum' ? 'integer' : 'numeric', $key === 'batch_minimum' ? 'min:1' : 'min:0', 'max:1000000'];
            }
        }

        return $rules;
    }
}
