<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 19 May 2023 11:40:54 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Website\UI;

use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantBudget;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantSettings;
use App\Actions\Iris\ProductionCalculator\CalculateIrisProductionEstimate;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Web\Website\WebsiteTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Website;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditWebsite extends OrgAction
{
    use WithWebAuthorisation;

    private Fulfilment|Shop $parent;

    public function handle(Website $website): Website
    {
        return $website;
    }


    public function asController(Organisation $organisation, Shop $shop, Website $website, ActionRequest $request): Website
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request);

        return $this->handle($website);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, ActionRequest $request): Website
    {
        $this->parent = $fulfilment;
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle($website);
    }


    /**
     * @throws Exception
     */
    public function htmlResponse(Website $website, ActionRequest $request): Response
    {
        if ($website->shop->type == ShopTypeEnum::FULFILMENT) {
            $args = [
                'updateRoute' => [
                    'name'       => 'grp.models.fulfilment.website.update',
                    'parameters' => [
                        $website->shop->fulfilment->id,
                        $website->id,
                    ]
                ],
            ];
        } else {
            $args = [
                'updateRoute' => [
                    'name'       => 'grp.models.website.update',
                    'parameters' => [
                        [

                            $website->id,
                        ]
                    ]
                ],
            ];
        }

        $blueprints = [];


        $blueprints[] = [
            'label'  => __('ID/Domain'),
            'icon'   => 'fa-light fa-id-card',
            'fields' => [
                'code'                  => [
                    'type'     => 'input',
                    'label'    => __('Code'),
                    'value'    => $website->code,
                    'required' => true,
                ],
                'name'                  => [
                    'type'     => 'input',
                    'label'    => __('Name'),
                    'value'    => $website->name,
                    'required' => true,
                ],
                'domain'                => [
                    'type'      => 'inputWithAddOn',
                    'label'     => __('domain'),
                    'leftAddOn' => [
                        'label' => 'https://www.'
                    ],
                    'value'     => $website->domain,
                    'required'  => true,
                ],
                'google_tag_id'         => [
                    'type'        => 'input',
                    'information' => __('This only available for Google Tag Manager Container ID'),
                    'label'       => __('GTM container ID'),
                    'value'       => Arr::get($website->settings, "google_tag_id"),
                    'placeholder' => 'GTM-ABC456GH',
                    'required'    => false,
                ],
                'google_tag_gateway_path' => [
                    'type'        => 'input',
                    'information' => __('Path the Google tag gateway serves GTM from on this domain, as set up in Cloudflare, so ad blockers do not stop it. Empty loads GTM from Google'),
                    'label'       => __('Google tag gateway path'),
                    'value'       => Arr::get($website->settings, "google_tag_gateway_path"),
                    'placeholder' => '/gtg',
                    'required'    => false,
                ],
                'own_cookie_banner'     => [
                    'type'        => 'toggle',
                    'information' => __('Show our own cookie banner in the visitor\'s language instead of the CookieScript one. Turn it on only after the CookieScript tag has been removed from this website\'s GTM container, or visitors will see two banners'),
                    'label'       => __('Own cookie banner'),
                    'value'       => (bool) Arr::get($website->settings, 'own_cookie_banner', false),
                ],
                'ga4_measurement_id'    => [
                    'type'        => 'input',
                    'information' => __('GA4 property that receives purchases sent from the server, so an order is counted even when the browser never reports it'),
                    'label'       => __('GA4 measurement ID'),
                    'value'       => Arr::get($website->settings, "ga4_measurement_id"),
                    'placeholder' => 'G-ABC123DEF4',
                    'required'    => false,
                ],
                'ga4_api_secret'        => [
                    'type'        => 'purePassword',
                    'information' => __('GA4 Admin → Data streams → Measurement Protocol API secrets'),
                    'label'       => __('GA4 Measurement Protocol API secret'),
                    'value'       => Arr::get($website->settings, "ga4_api_secret"),
                    'required'    => false,
                ],
                "image"                 => [
                    "information" => __("Shown on the login and register pages and on review replies. It is not the logo in the website header."),
                    "type"        => "image_crop_square",
                    "label"       => __("Login page logo"),
                    "value"       => $website->imageSources(320, 320),
                    'link'        => [
                        'label' => __('Looking for the logo in the website header? Change it here (animated GIFs work there too)'),
                        'route' => [
                            'name'       => preg_replace('/edit$/', 'workshop.header', $request->route()->getName()),
                            'parameters' => $request->route()->originalParameters(),
                        ],
                    ],
                    'options'     => [
                        "minAspectRatio" => 1,
                        "maxAspectRatio" => 12 / 4,
                    ]
                ],
                "favicon"               => [
                    "information" => __("Will show on browsers tab icon in size 18x18 pixels."),
                    "type"        => "image_crop_square",
                    "label"       => __("Favicon"),
                    "value"       => $website->faviconSources(160, 160),
                    'options'     => [
                        'aspectRatio' => 1
                    ]
                ],
            ]
        ];

        $blueprints[] = [
            'label'  => __('Languages (hreflang)'),
            'icon'   => 'fal fa-language',
            'fields' => [
                'hreflang_group'     => [
                    'type'        => 'input',
                    'information' => __('Websites with the same group link their matching pages to each other for search engines, by master product, master category and home page. Use one group per brand, for example aw-gifts. Leave empty to show no alternates.'),
                    'label'       => __('Group'),
                    'value'       => data_get($website->settings, 'hreflang.group'),
                    'placeholder' => 'aw-gifts',
                    'required'    => false,
                ],
                'hreflang_code'      => [
                    'type'        => 'input',
                    'information' => __('Language of the website, with a region only when another website in the group has the same language, for example en-GB. Empty uses the shop language: :language', ['language' => $website->shop->language?->code ?? '-']),
                    'label'       => __('Language code'),
                    'value'       => data_get($website->settings, 'hreflang.code'),
                    'placeholder' => $website->shop->language?->code,
                    'required'    => false,
                ],
                'hreflang_x_default' => [
                    'type'        => 'toggle',
                    'information' => __('Search engines send visitors whose language has no website in the group here. Turn it on for one website per group.'),
                    'label'       => __('Default for other languages (x-default)'),
                    'value'       => (bool)data_get($website->settings, 'hreflang.x_default', false),
                ],
            ]
        ];

        if (in_array($website->type, [WebsiteTypeEnum::B2B, WebsiteTypeEnum::DROPSHIPPING])) {
            $blueprints[] = [
                'label'  => __('Catalogue Pages'),
                'icon'   => 'fa-solid fa-browser',
                'fields' => [
                    'description_has_overview'  => [
                        'type'          => 'toggle',
                        'information'   => __('Toggle whether or not Department Pages have a dedicated overview page that lists all of the families under that department'),
                        'label'         => __('Department Pages has Family Overview'),
                        'value'         => data_get($website->settings, 'catalogue_pages.description_has_overview', false),
                    ]
                ]
            ];
            $blueprints[] = [
                'label'  => __('Webpage'),
                'icon'   => 'fa-light fa-browser',
                'fields' => [
                    'webpage_title_prefix'  => [
                        'type'          => 'input',
                        'information'   => __('Would add the set prefix to all of the webpages title. This would not override individual webpage setting (if exists)'),
                        'label'         => __('Title Prefix'),
                        'value'         => data_get($website->settings, 'webpage.title_prefix', null),
                    ],
                    'webpage_title_suffix'  => [
                        'type'          => 'input',
                        'information'   => __('Would add the set suffix to all of the webpages title. This would not override individual webpage setting (if exists)'),
                        'label'         => __('Title Suffix'),
                        'value'         => data_get($website->settings, 'webpage.title_suffix', null),
                    ],
                    'show_price'  => [
                        'type'          => 'toggle',
                        'information'   => __('Toggle whether or not the price is shown when logged out on the webpage. This would not override individual webpage setting (if exists)'),
                        'label'         => __('Show Price on Webpage'),
                        'value'         => data_get($website->settings, 'webpage.show_price', false),
                    ]
                ]
            ];
            $blueprints[] = [
                'label'  => __('AI shopping assistant'),
                'icon'   => 'fa-light fa-robot',
                'fields' => [
                    'shopping_assistant_enabled' => [
                        'type'        => 'toggle',
                        'information' => __('Logged in customers of a B2B shop can ask the assistant for product ideas'),
                        'label'       => __('AI shopping assistant'),
                        'value'       => (bool)data_get($website->settings, 'shopping_assistant.enabled', false),
                    ],
                    'shopping_assistant_name'    => [
                        'type'        => 'input',
                        'information' => __('Name the assistant shows to customers'),
                        'label'       => __('Assistant name'),
                        'value'       => data_get($website->settings, 'shopping_assistant.name'),
                        'placeholder' => GetShoppingAssistantSettings::groupName($website->group_id) ?: config('services.shopping_assistant.name'),
                        'required'    => false,
                    ],
                    'shopping_assistant_monthly_budget' => [
                        'type'        => 'input_number',
                        'information' => __('New questions stop for the rest of the month when the AI cost reaches this amount. Left empty: :default. Spent this month: :spent.', [
                            'default' => 'US$'.number_format((float) config('services.shopping_assistant.monthly_budget'), 2),
                            'spent'   => 'US$'.number_format(GetShoppingAssistantBudget::run($website)['spent'], 2),
                        ]),
                        'label'       => __('Monthly AI budget'),
                        'bind'        => [
                            'mode'              => 'currency',
                            'currency'          => 'USD',
                            'min'               => 0,
                            'minFractionDigits' => 2,
                            'maxFractionDigits' => 2,
                        ],
                        'value'       => is_numeric($budget = data_get($website->settings, 'shopping_assistant.monthly_budget')) ? (float) $budget : null,
                        'required'    => false,
                    ],
                ]
            ];
            $blueprints[] = [
                'label'  => __('Search page'),
                'icon'   => 'fa-light fa-browser',
                'fields' => [
                    'search_keep_exploring' => [
                        'type'        => 'toggle',
                        'information' => __('Shows related searches, families and products under the search results'),
                        'label'       => __('Keep exploring suggestions on the search page'),
                        'value'       => (bool)data_get($website->settings, 'search_keep_exploring', false),
                    ],
                ]
            ];
            if ($website->type === WebsiteTypeEnum::B2B) {
                $blueprints[] = $this->productionCalculatorBlueprint($website);
            }
            $blueprints[] = [
                'label'  => __('Sound Player'),
                'icon'   => 'fal fa-music',
                'fields' => [
                    'sound_player_style' => [
                        'type'        => 'select',
                        'mode'        => 'single',
                        'information' => __('Look of the sound sample player shown on products with an audio sample'),
                        'label'       => __('Sound player style'),
                        'options'     => [
                            ['value' => 'rainbow', 'label' => __('Rainbow bars (animated)')],
                            ['value' => 'mono', 'label' => __('Monochrome bars (animated)')],
                            ['value' => 'wave', 'label' => __('Soft wave (animated)')],
                            ['value' => 'equalizer', 'label' => __('Bottom equalizer (animated)')],
                            ['value' => 'minimal', 'label' => __('Minimal (no animation)')],
                        ],
                        'value'       => data_get($website->settings, 'sound_player_style', 'rainbow'),
                    ]
                ]
            ];
            $blueprints[] = [
                'label'  => __('Related Products Web Block'),
                'icon'   => 'fad fa-th',
                'fields' => [
                    'title_recommender'  => [
                        'type'          => 'textEditor',
                        'label'         => __('Title'),
                        'value'         => data_get($website->settings, 'recommender_web_block.title', null),
                    ],
                    'min_amt_shown_recommender'  => [
                        'type'          => 'input_number',
                        'label'         => __('Min Amount'),
                        'min'           => 1,
                        'information'   => __('If product count is less than min amount, then that web block will not be shown'),
                        'value'         => data_get($website->settings, 'recommender_web_block.min_amt_shown', 5),
                    ],
                    'max_amt_shown_recommender'  => [
                        'type'          => 'input_number',
                        'label'         => __('Max Amount'),
                        'min'           => 1,
                        'information'   => __('If product count is more than max amount, then the exceeding products will not be shown'),
                        'value'         => data_get($website->settings, 'recommender_web_block.description_has_overview', 100),
                    ]
                ]
            ];
            $blueprints[] = [
               'label'  => __('Related Products Category Web Block'),
               'icon'   => 'fad fa-folder-tree',
               'fields' => [
                   'title_product_category_recommender'  => [
                       'type'          => 'textEditor',
                       'label'         => __('Title'),
                       'value'         => data_get($website->settings, 'recommender_product_category_web_block.title', null),
                   ],
                   'min_amt_shown_recommender_product_category'  => [
                       'type'          => 'input_number',
                       'label'         => __('Min Amount'),
                       'min'           => 1,
                       'information'   => __('If product count is less than min amount, then that web block will not be shown'),
                       'value'         => data_get($website->settings, 'recommender_product_category_web_block.min_amt_shown', 5),
                   ],
                   'max_amt_shown_recommender_product_category'  => [
                       'type'          => 'input_number',
                       'label'         => __('Max Amount'),
                       'min'           => 1,
                       'information'   => __('If product count is more than max amount, then the exceeding products will not be shown'),
                       'value'         => data_get($website->settings, 'recommender_product_category_web_block.description_has_overview', 100),
                   ]
               ]
            ];
            $blueprints[] = [
                'label'  => __('Registration'),
                'icon'   => 'fa-light fa-id-card',
                'fields' => [

                    'approval'           => [
                        'hidden'   => true,
                        'type'     => 'toggle',
                        'label'    => __('Registrations Approval'),
                        'value'    => false,
                    ],

                    'web_registrations'  => [
                        'hidden'   => true,
                        'type'     => 'webRegistrations',
                        'label'    => __('Registration'),
                        'value'    => [
                            [
                                'key'      => 'telephone',
                                'name'     => __('Telephone'),
                                'show'     => true,
                                'required' => false,
                            ],
                            [
                                'key'      => 'address',
                                'name'     => __('Address'),
                                'show'     => false,
                                'required' => false,
                            ],
                            [
                                'key'      => 'company',
                                'name'     => __('Company'),
                                'show'     => false,
                                'required' => false,
                            ],
                            [
                                'key'      => 'contact_name',
                                'name'     => __('Contact name'),
                                'show'     => false,
                                'required' => false,
                            ],
                            [
                                'key'      => 'registration_number',
                                'name'     => __('Registration number'),
                                'show'     => true,
                                'required' => false,
                            ],
                            [
                                'key'      => 'tax_number',
                                'name'     => __('Tax number'),
                                'show'     => false,
                                'required' => false,
                            ],
                            [
                                'key'      => 'terms_and_conditions',
                                'name'     => __('Terms and conditions'),
                                'show'     => true,
                                'required' => true,
                            ],
                            [
                                'key'      => 'marketing',
                                'name'     => __('Marketing'),
                                'show'     => false,
                                'required' => false,
                            ],
                        ],
                        'required' => true,
                        'options'  => [
                            [
                                'key'      => 'telephone',
                                'name'     => __('Telephone'),
                                'show'     => true,
                                'required' => false,
                            ],
                            [
                                'key'      => 'address',
                                'name'     => __('Address'),
                                'show'     => false,
                                'required' => false,
                            ],
                            [
                                'key'      => 'company',
                                'name'     => __('Company'),
                                'show'     => false,
                                'required' => false,
                            ],
                            [
                                'key'      => 'contact_name',
                                'name'     => __('Contact name'),
                                'show'     => false,
                                'required' => false,
                            ],
                            [
                                'key'      => 'registration_number',
                                'name'     => __('Registration number'),
                                'show'     => true,
                                'required' => false,
                            ],
                            [
                                'key'      => 'tax_number',
                                'name'     => __('Tax number'),
                                'show'     => false,
                                'required' => false,
                            ],
                            [
                                'key'      => 'terms_and_conditions',
                                'name'     => __('Terms and conditions'),
                                'show'     => true,
                                'required' => false,
                            ],
                            [
                                'key'      => 'marketing',
                                'name'     => __('Marketing'),
                                'show'     => false,
                                'required' => false,
                            ],
                        ]
                    ],
                    'marketing_opt_in_label' => [
                        'type'  => 'input',
                        'label' => __('Marketing opt-in label'),
                        'placeholder'   => __('Opt in to our newsletter for updates and offers.'),
                        'value' => Arr::get($website->shop->settings, 'registration.marketing_opt_in_label', ''),
                    ],
                    'marketing_opt_in_default' => [
                        'type'  => 'toggle',
                        'label' => __('Marketing opt-in set as checked'),
                        'value' => Arr::get($website->shop->settings, 'registration.marketing_opt_in_default', false),
                    ],
                    'whatsapp_newsletter_label' => [
                        'type'  => 'input',
                        'label' => __('WhatsApp newsletter opt-in label'),
                        'placeholder'   => __('Opt in to receive our newsletter and offers via WhatsApp.'),
                        'value' => Arr::get($website->shop->settings, 'registration.whatsapp_newsletter_label', ''),
                    ],
                    'whatsapp_newsletter_default' => [
                        'type'  => 'toggle',
                        'label' => __('WhatsApp newsletter opt-in set as checked'),
                        'value' => Arr::get($website->shop->settings, 'registration.whatsapp_newsletter_default', false),
                    ],
                    'company_name_label' => [
                        'type'  => 'input',
                        'label' => __('Company name label'),
                        'information' => __('If enabled, the company field will be shown on the registration form with a custom label.'),
                        'value' => Arr::get($website->shop->settings, 'registration.company_name_label'),
                    ],
                    'company_name_placeholder' => [
                        'type'  => 'input',
                        'label' => __('Company name placeholder'),
                        'information' => __('If enabled, a custom placeholder will be shown in the company field on the registration form.'),
                        'value' => Arr::get($website->shop->settings, 'registration.company_name_placeholder'),
                    ],
                     'tax_number_is_required' => [
                        'type'  => 'toggle',
                        'label' => __('Tax number is required'),
                        'information' => __('If enabled, the tax number field will be required on the registration form.'),
                        'value' => Arr::get($website->shop->settings, 'registration.tax_number_is_required', false),
                    ],
                ]
            ];
            $blueprints[] = [
                'label'  => __('Return Policy'),
                'icon'   => 'fa-light fa-exchange',
                'fields' => [
                    'return_policy' => [
                        'type'     => 'editor',
                        'label'    => __('Return Policy'),
                        'value'    => Arr::get($website->settings, 'return_policy'),
                        'required' => false,
                    ],
                ]
            ];
        }

        $blueprints[] = [
            'label'  => __('LLMs.txt'),
            'icon'   => 'fa-light fa-robot',
            'fields' => [
                'llms_txt' => [
                    'type'        => 'file_upload',
                    'label'       => __('Additional information'),
                    'placeholder' => __('Upload a .txt file (max 50KB)'),
                    'required'    => false,
                    'value'       => Arr::get($website->settings, 'llms_txt.filename'),
                    'accept'      => '.txt,text/plain',
                    'information' => __('The llms.txt served at /llms.txt is generated from the website settings (shop type, whether prices need registration, catalogue URLs). Anything uploaded here is appended as additional information; it cannot replace the generated part.'),
                ],
            ]
        ];

        $blueprints[] = [
            'label' => __('Retina'),
            'icon' => 'fal fa-chart-network',
            'fields' => [
                'welcome_message' => [
                    'type' => 'textEditor',
                    'routeGetInternalLink' => [
                        'name' => 'grp.org.shops.show.web.webpages.index',
                        'parameters' => [
                            'shop' => $website->shop->slug,
                            'organisation' => $website->organisation->slug,
                            'website' => $website?->slug
                        ]
                    ],
                    'options' => [
                        'counter' => true,
                    ],
                    'label' => __('Welcome Message'),
                    'required' => false,
                    'value' => Arr::get($website->settings, 'welcome_message'),
                    'full' => true,
                    'information' => __('Displayed on the Retina dashboard as the main text.'),
                    'toggle' => [
                        'heading2',
                        'heading3',
                        'fontSize',
                        'bold',
                        'italic',
                        'underline',
                        'bulletList',
                        "fontFamily",
                        'orderedList',
                        'blockquote',
                        'divider',
                        'alignLeft',
                        'alignRight',
                        "customLink",
                        'alignCenter',
                        'undo',
                        'redo',
                        'highlight',
                        'color',
                        'clear',
                        'query'
                    ],
                ],
                'privacy_policy_url' => [
                    'type'        => 'input',
                    'label'       => __('WhatsApp privacy policy link'),
                    'placeholder' => Website::DEFAULT_PRIVACY_POLICY_URL,
                    'information' => __('Shown on the WhatsApp updates card of the Retina dashboard. Leave empty to use :url', ['url' => Website::DEFAULT_PRIVACY_POLICY_URL]),
                    'value'       => Arr::get($website->settings, 'privacy_policy_url'),
                    'required'    => false,
                ],

            ]
        ];

        return Inertia::render(
            'EditModel',
            [
                'title'       => __("Website's settings"),
                'breadcrumbs' => $this->getBreadcrumbs(
                    $website,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => [
                    'previous' => $this->getPrevious($website, $request),
                    'next'     => $this->getNext($website, $request),
                ],
                'pageHead'    => [
                    'title'     => __('Settings'),
                    'container' => [
                        'icon'    => ['fal', 'fa-globe'],
                        'tooltip' => __('Website'),
                        'label'   => Str::possessive($website->name)
                    ],

                    'iconRight' =>
                        [
                            'icon'  => ['fal', 'sliders-h'],
                            'title' => __("Website's settings")
                        ],

                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'label' => __('Exit settings'),
                            'route' => [
                                'name'       => preg_replace('/edit$/', 'show', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ]
                    ],
                ],
                'formData'    => [
                    'blueprint' => $blueprints,
                    'args'      => $args
                ],

            ]
        );
    }

    public function getBreadcrumbs(Website $website, string $routeName, array $routeParameters): array
    {
        return ShowWebsite::make()->getBreadcrumbs(
            $website,
            $routeName,
            $routeParameters,
            suffix: '('.__('Editing').')'
        );
    }

    public function getPrevious(Website $website, ActionRequest $request): ?array
    {
        $previous = Website::where('code', '<', $website->code)->orderBy('code', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(Website $website, ActionRequest $request): ?array
    {
        $next = Website::where('code', '>', $website->code)->orderBy('code')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?Website $website, string $routeName): ?array
    {
        if (!$website) {
            return null;
        }

        return match ($routeName) {
            'grp.org.shops.show.web.websites.edit' => [
                'label' => $website->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $website->shop->organisation->slug,
                        'shop'         => $website->shop->slug,
                        'website'      => $website->slug
                    ]
                ]
            ],
            'grp.org.fulfilments.show.web.websites.edit' => [
                'label' => $website->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $this->parent->organisation->slug,
                        'fulfilment'   => $this->parent->slug,
                        'website'      => $website->slug
                    ]
                ]
            ]
        };
    }

    private function productionCalculatorBlueprint(Website $website): array
    {
        $currency = $website->shop->currency->code;
        $money    = ['mode' => 'currency', 'currency' => $currency, 'min' => 0, 'minFractionDigits' => 2, 'maxFractionDigits' => 2];
        $fields   = [];

        foreach (CalculateIrisProductionEstimate::productTypeLabels() as $productType => $productLabel) {
            $settings = CalculateIrisProductionEstimate::settings($website, $productType);
            foreach ([
                'price_low'       => [__('Price per piece, low'), $money],
                'price_high'      => [__('Price per piece, high'), $money],
                'batch_minimum'   => [__('Batch minimum (pieces per design)'), ['min' => 1]],
                'bespoke_minimum' => [__('Fully bespoke minimum per design'), $money],
                'development_fee' => [__('Development fee per design'), $money],
            ] as $key => [$label, $bind]) {
                $fields["production_calculator_{$productType}_{$key}"] = [
                    'type'     => 'input_number',
                    'label'    => $productLabel.': '.$label,
                    'bind'     => $bind,
                    'value'    => $settings[$key],
                    'required' => true,
                ];
            }
        }

        return [
            'label'  => __('Own-brand production calculator'),
            'icon'   => 'fal fa-industry-alt',
            'fields' => $fields,
        ];
    }
}
