<?php

/*
 * author Louis Perez
 * created on 20-11-2025-16h-35m
 * github: https://github.com/louis-perez
 * copyright 2025
*/

namespace App\Actions\Inventory\OrgStock\UI;

use App\Actions\Inventory\UI\ShowInventoryDashboard;
use App\Actions\Inventory\OrgStock\WithOrgStockConsumables;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Enums\UI\Procurement\OrgStockTabsEnum;
use App\Http\Resources\Inventory\OrgStockResource;
use App\Models\Goods\StockFamily;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockFamily;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditOrgStock extends OrgAction
{
    use WithInventoryAuthorisation;
    use WithOrgStockConsumables;

    private Organisation|StockFamily $parent;

    public function handle(OrgStock $orgStock): OrgStock
    {
        return $orgStock;
    }


    public function asController(Organisation $organisation, Warehouse $warehouse, OrgStock $orgStock, ActionRequest $request): OrgStock
    {
        $this->parent = $organisation;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(OrgStockTabsEnum::values());
        abort_unless($orgStock->organisation_id === $warehouse->organisation_id, 404);

        return $this->handle($orgStock);
    }

    public function inStockFamily(Organisation $organisation, Warehouse $warehouse, OrgStockFamily $orgStockFamily, OrgStock $orgStock, ActionRequest $request): OrgStock
    {
        return $this->asController($organisation, $warehouse, $orgStock, $request);
    }

    public function htmlResponse(OrgStock $orgStock, ActionRequest $request): Response
    {
        $warning = null;
        $warning = [
            'type'  => 'warning',
            'title' => __('Important'),
            'text'  => __('Products relies on SKO data. Editing it would affect the related product display behavior'),
            'icon'  => ['fas', 'fa-exclamation-triangle']
        ];

        return Inertia::render(
            'EditModel',
            [
                'title'       => __('Editing SKO').' '.$orgStock->code,
                'warning'     => $warning,
                'breadcrumbs' => $this->getBreadcrumbs(
                    $orgStock,
                    $request->route()->getName(),
                    $request->route()->originalParameters(),
                    '(editing)'
                ),
                'navigation' => [],
                'pageHead'                        => [
                    'icon'  => [
                        'title' => __('Sku'),
                        'icon'  => 'fal fa-box'
                    ],
                    'model' => __('SKO'),
                    'title' => $orgStock->code,
                    'actions'   => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => [
                                'name'       => preg_replace('/edit$/', 'show', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ]
                    ]
                ],
                'formData' => [
                    'blueprint' => $this->getBlueprint($orgStock),
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.org.warehouses.show.inventory.org_stocks.update',
                            'parameters' => Arr::except($request->route()->originalParameters(), ['orgStockFamily']),
                        ],
                    ]
                ]

            ]
        );
    }

    /**
     * @throws \Exception
     */
    public function getBlueprint(OrgStock $orgStock): array
    {
        return [
            [
                'label'  => __('Stock Data'),
                'icon'   => 'fa-light fa-fingerprint',
                'fields' => [
                    'is_on_demand'        => [
                        'type'  => 'toggle',
                        'label' => __('Is On Demand'),
                        'value' => $orgStock->is_on_demand,
                        'information'   => __("Products using this SKO are treated as always available: they never go out of stock, the webshop shows 'Unlimited quantity available' (when all the product's SKOs are on demand), and Shopify/WooCommerce keep accepting orders even with empty stock."),
                    ],
                    'is_fresh'            => [
                        'type'        => 'toggle',
                        'label'       => __('Made fresh'),
                        'value'       => $orgStock->is_fresh,
                        'information' => __('Made only for orders already placed, never kept on the shelf. It is not counted as out of stock and does not add to the lost revenue in the stock reports.'),
                    ],
                    'is_made_in_house'    => [
                        'type'        => 'toggle',
                        'label'       => __('Made in-house'),
                        'value'       => $orgStock->is_made_in_house,
                        'information' => __('Our production makes it, so it needs an artefact (recipe) before job orders can be raised for it. SKOs made in-house without an artefact are flagged in the SKO list and on the trade unit composition.'),
                    ],
                    'is_excluded_from_auto_ordering' => [
                        'type'        => 'toggle',
                        'label'       => __('Do not auto order'),
                        'value'       => $orgStock->is_excluded_from_auto_ordering,
                        'information' => __('Procurement auto-fill proposals skip this SKO. It can still be added to shopping lists by hand.'),
                    ],
                    'tariff_code' => [
                        'type'        => 'input',
                        'label'       => ($orgStock->hasTariffCodeHeadingMismatch() ? '⚠ ' : '').__('Tariff code'),
                        'value'       => $orgStock->tariff_code,
                        'information' => $orgStock->hasTariffCodeHeadingMismatch()
                            ? __('The heading (first 6 digits) differs from the trade unit code :code. Check which one is right.', ['code' => $orgStock->tradeUnits->first()->tariff_code])
                            : __('The code this organisation declares at customs. Other national digits than the trade unit code (:code) are fine, the first 6 digits should match. Leave empty to use the trade unit code.', ['code' => $orgStock->tradeUnits->first()?->tariff_code ?? '-']),
                    ],
                    'minimum_stock' => [
                        'type'        => 'input',
                        'label'       => __('Minimum stock (SKOs)'),
                        'value'       => $orgStock->minimum_stock !== null ? (float) $orgStock->minimum_stock : null,
                        'information' => __('When the stock in all locations falls below this level the SKO shows in Below minimum stock on the inventory dashboard, so it can be reordered in time. Leave empty to not watch it.'),
                        'options'     => ['inputType' => 'number']
                    ],
                    ...($orgStock->measured_lead_time_days !== null ? [] : [
                        'estimated_lead_time_days' => [
                            'type'    => 'input',
                            'label'   => __('Estimated delivery time (days)'),
                            'value'   => $orgStock->estimated_lead_time_days,
                            'options' => ['inputType' => 'number']
                        ],
                    ]),
                ]
            ],
            [
                'label'  => __('Warehouse instructions'),
                'icon'   => 'fal fa-sticky-note',
                'fields' => [
                    'note_to_pickers' => [
                        'type'        => 'textarea',
                        'label'       => __('Note to pickers'),
                        'placeholder' => __('Shown to the picker on every delivery note containing this SKO. Use :qty for the number of products ordered, eg "add :qty import address label(s)"'),
                        'value'       => $orgStock->note_to_pickers
                    ],
                    'consumables'     => [
                        'type'        => 'textarea',
                        'label'       => __('Consumables'),
                        'information' => __('Items the packer adds to the box for each product ordered that uses this SKO, kept at the packing bench and not picked from stock'),
                        'placeholder' => __('One per line, eg "IAL01 x 1"'),
                        'value'       => $this->consumablesAsText($orgStock)
                    ],
                    'note_to_packers' => [
                        'type'        => 'textarea',
                        'label'       => __('Note to packers'),
                        'placeholder' => __('Shown to the packer on every delivery note containing this SKO. Use :qty for the number of products ordered'),
                        'value'       => $orgStock->note_to_packers
                    ],
                ]
            ]
        ];
    }

    public function jsonResponse(OrgStock $orgStock): OrgStockResource
    {
        return new OrgStockResource($orgStock);
    }

    public function getBreadcrumbs(OrgStock $orgStock, string $routeName, array $routeParameters, $suffix = null): array
    {
        $headCrumb = function (OrgStock $orgStock, array $routeParameters, $suffix) {
            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('SKOs')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $orgStock->code,
                        ],
                    ],
                    'suffix'         => $suffix,

                ],
            ];
        };

        return match ($routeName) {
            'grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.edit' =>
                ShowOrgStock::make()->getBreadcrumbs($orgStock, preg_replace('/\.edit$/', '.show', $routeName), $routeParameters, $suffix),
            'grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.active_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.in_process_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.discontinuing_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.discontinued_org_stocks.edit',
            'grp.org.warehouses.show.inventory.org_stocks.abnormality_org_stocks.edit' =>
                array_merge(
                    (new ShowInventoryDashboard())->getBreadcrumbs($routeParameters),
                    $headCrumb(
                        $orgStock,
                        [
                            'index' => [
                                'name'       => preg_replace('/\.edit$/', '.index', $routeName),
                                'parameters' => $routeParameters
                            ],
                            'model' => [
                                'name'       => preg_replace('/\.edit$/', '.show', $routeName),
                                'parameters' => $routeParameters
                            ]
                        ],
                        $suffix
                    )
                ),

            default => []
        };
    }
}
