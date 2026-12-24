<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 10 May 2024 20:55:47 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Production\UI;

use App\Actions\Dashboard\ShowOrganisationDashboard;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\OrgAction;
use App\Actions\Production\Artefact\GetArtefactRecipeDoubts;
use App\Actions\Production\Artefact\GetArtefactsCostCompleteness;
use App\Actions\Production\Artefact\UI\IndexArtefacts;
use App\Actions\Production\Artefact\UI\ShowDevelopmentRoom;
use App\Actions\Production\RawMaterial\UI\IndexRawMaterials;
use App\Actions\Traits\Actions\WithActionButtons;
use App\Enums\Production\Artefact\ArtefactLabelStateEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Models\Production\ArtefactLabel;
use App\Enums\UI\Production\ProductionTabsEnum;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Production\ProductionResource;
use App\Models\Production\Production;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowCraftsDashboard extends OrgAction
{
    use WithActionButtons;

    public function handle(Production $production): Production
    {
        return $production;
    }

    public function authorize(ActionRequest $request): bool
    {
        $this->canEdit   = $request->user()->authTo('org-supervisor.'.$this->organisation->id);
        $this->canDelete = $request->user()->authTo('org-supervisor.'.$this->organisation->id);


        return $request->user()->authTo([
            'org-supervisor.'.$this->organisation->id,
            'productions-view.'.$this->organisation->id,
            "productions_operations.{$this->production->id}.view",
            "productions_operations.{$this->production->id}.orchestrate",
            "productions_rd.{$this->production->id}.view",
            "productions_procurement.{$this->production->id}.view",
            "accounting.{$this->organisation->id}.view",
        ]);
    }

    public function asController(Organisation $organisation, Production $production, ActionRequest $request): Production
    {
        $this->initialisationFromProduction($production, $request)->withTab(ProductionTabsEnum::values());

        return $this->handle($production);
    }


    public function htmlResponse(Production $production, ActionRequest $request): Response
    {

        return Inertia::render(
            'Org/Production/CraftsDashboard',
            [
                'title'                            => __('Crafts'),
                'breadcrumbs'                      => $this->getBreadcrumbs($request->route()->originalParameters()),
                'navigation'                       => [
                    'previous' => $this->getPrevious($production, $request),
                    'next'     => $this->getNext($production, $request),
                ],
                'pageHead'                         => [
                    'icon'    =>
                        [
                            'icon'  => ['fal', 'fa-flask-potion'],
                            'title' => __('Craft')
                        ],
                        'iconRight' => [
                            'icon'  => ['fal', 'fa-chart-network'],
                            'title' => __('Craft')
                        ],
                    'title'   => __('Crafts'),
                    'actions' => [


                    ],


                ],
                'stats' => $this->withoutUnreachableLinks($this->getStats($production, $request->route()->originalParameters()), $request->user(), $production),
                'recipesToCheck' => GetArtefactRecipeDoubts::make()->forProduction($production, $request->user()),
                'costCompleteness' => GetArtefactsCostCompleteness::make()->forProduction($production, $request->user()),
                'statsBoxNegativeTitle' => __('Artefact problems'),
                'statsBoxNegative' => $this->withoutUnreachableLinks([
                    [
                        'label' => __('Without recipe'),
                        'icon'  => 'fal fa-exclamation-triangle',
                        'value' => $production->artefacts()->whereDoesntHave('manufactureTasks')->count(),
                        'route' => [
                            'name'       => 'grp.org.productions.show.crafts.artefacts.index',
                            'parameters' => $request->route()->originalParameters()
                        ],
                    ],
                    [
                        'label' => __('Without batch size'),
                        'icon'  => 'fal fa-layer-group',
                        'value' => $production->artefacts()->whereNull('recommended_batch_size')->count(),
                        'route' => [
                            'name'       => 'grp.org.productions.show.crafts.artefacts.index',
                            'parameters' => $request->route()->originalParameters()
                        ],
                    ],
                    [
                        'label' => __('Without shelf life'),
                        'icon'  => 'fal fa-hourglass-half',
                        'value' => $production->artefacts()->whereNull('shelf_life_days')->count(),
                        'route' => [
                            'name'       => 'grp.org.productions.show.crafts.artefacts.index',
                            'parameters' => $request->route()->originalParameters()
                        ],
                    ],
                    [
                        'label' => __('Compliance problems'),
                        'icon'  => 'fal fa-clipboard-check',
                        'value' => $production->artefacts()->whereHas('complianceItems', function ($query) {
                            $query->where('is_required', true)
                                ->where(function ($query) {
                                    $query->whereNull('reference')
                                        ->orWhere('reference', '')
                                        ->orWhere('valid_until', '<', now());
                                });
                        })->count(),
                        'route' => [
                            'name'       => 'grp.org.productions.show.crafts.artefacts.index',
                            'parameters' => $request->route()->originalParameters()
                        ],
                    ],
                ], $request->user(), $production),
                'tabs'                             => [

                    'current'    => $this->tab,
                    'navigation' => ProductionTabsEnum::navigation(),
                ],

                ProductionTabsEnum::SHOWCASE->value => $this->tab == ProductionTabsEnum::SHOWCASE->value ?
                    fn () => GetProductionShowcase::run($production)
                    : Inertia::optional(fn () => GetProductionShowcase::run($production)),





                ProductionTabsEnum::HISTORY->value => $this->tab == ProductionTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($production, ProductionTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($production, ProductionTabsEnum::HISTORY->value)))

            ]
        )->table(IndexHistory::make()->tableStructure(prefix: ProductionTabsEnum::HISTORY->value));
    }


    /**
     * HELP-4818: a card links only to a page its viewer can open; the rest show their count without a link.
     */
    private function withoutUnreachableLinks(array $boxes, User $user, Production $production): array
    {
        $canSeeArtefacts = IndexArtefacts::canSeeProductionArtefacts($user, $production);
        $reachable       = [
            'grp.org.productions.show.crafts.artefacts.index'            => $canSeeArtefacts,
            'grp.org.productions.show.crafts.artefact_families.index'    => $canSeeArtefacts,
            'grp.org.productions.show.crafts.artefact_departments.index' => $canSeeArtefacts,
            'grp.org.productions.show.crafts.labels.index'               => $canSeeArtefacts,
            'grp.org.productions.show.crafts.development'                => ShowDevelopmentRoom::canSeeDevelopmentRoom($user, $production),
            'grp.org.productions.show.crafts.raw_materials.index'        => IndexRawMaterials::canSeeProductionRawMaterials($user, $production),
        ];
        $unlinkUnreachable = function (array $box) use ($reachable): array {
            if (isset($box['route']['name']) && !($reachable[$box['route']['name']] ?? true)) {
                $box['route'] = null;
            }

            return $box;
        };

        return array_map(function (array $box) use ($unlinkUnreachable) {
            $box = $unlinkUnreachable($box);
            if (isset($box['metas'])) {
                $box['metas'] = array_map($unlinkUnreachable, $box['metas']);
            }

            return $box;
        }, $boxes);
    }

    private function getStats(Production $production, array $routeParameters): array
    {
        $artefactCounts = ArtefactStateEnum::count($production);

        $familyStateCounts = $production->artefactFamilies()
            ->groupBy('state')
            ->selectRaw('state, count(*) as number')
            ->pluck('number', 'state');

        $artefactsRoute = fn (array $elements = []) => [
            'name'       => 'grp.org.productions.show.crafts.artefacts.index',
            'parameters' => array_merge($routeParameters, $elements)
        ];

        $byState = fn (ArtefactStateEnum $state) => $artefactsRoute(['artefacts_elements[state]' => $state->value]);

        $familiesByState = fn (ArtefactStateEnum $state) => [
            'name'       => 'grp.org.productions.show.crafts.artefact_families.index',
            'parameters' => array_merge($routeParameters, ['elements[state]' => $state->value]),
        ];

        $familyStateMeta = fn (ArtefactStateEnum $state, string $tooltip, array $icon) => [
            'tooltip' => $tooltip,
            'icon'    => $icon,
            'count'   => (int) ($familyStateCounts[$state->value] ?? 0),
            'route'   => $familiesByState($state),
        ];

        $labelCounts = ArtefactLabel::join('artefacts', 'artefact_labels.artefact_id', 'artefacts.id')
            ->where('artefacts.production_id', $production->id)
            ->selectRaw('count(*) as total')
            ->selectRaw('count(*) filter (where artefact_labels.state = ?) as published', [ArtefactLabelStateEnum::PUBLISHED->value])
            ->first();

        $labelsRoute = fn (array $elements = []) => [
            'name'       => 'grp.org.productions.show.crafts.labels.index',
            'parameters' => array_merge($routeParameters, $elements)
        ];

        $batchesWithPack = $production->artefacts()
            ->join('org_stocks', 'artefacts.org_stock_id', 'org_stocks.id')
            ->whereNotNull('artefacts.recommended_batch_size')
            ->whereNotNull('org_stocks.packed_in');

        $batchesNotWholeSkos = (clone $batchesWithPack)
            ->whereRaw('mod(artefacts.recommended_batch_size, nullif(org_stocks.packed_in, 0)) <> 0')
            ->count();

        $batchesWholeSkos = (clone $batchesWithPack)->count() - $batchesNotWholeSkos;

        return [
            [
                'label' => __('Batches in whole SKOs'),
                'icon'  => 'fal fa-box-open',
                'color' => '#38bdf8',
                'value' => $batchesWholeSkos,
                'route' => $artefactsRoute(['artefacts_elements[batch_size]' => 'assigned']),
                'metas' => [
                    [
                        'tooltip' => __('Batch makes a part SKO, the shop sells another pack size'),
                        'icon'    => ['icon' => 'fal fa-box-open', 'class' => 'text-gray-400'],
                        'count'   => $batchesNotWholeSkos,
                        'route'   => $artefactsRoute(['artefacts_elements[batch_size]' => 'fractional']),
                    ],
                ],
            ],
            [
                'label' => __('Departments'),
                'icon'  => 'fal fa-folder-tree',
                'color' => '#a3e635',
                'value' => $production->artefactDepartments()->count(),
                'route' => [
                    'name'       => 'grp.org.productions.show.crafts.artefact_departments.index',
                    'parameters' => $routeParameters
                ],
                'metas' => [
                    [
                        'tooltip' => __('Artefacts without a department'),
                        'icon'    => ['icon' => 'fal fa-unlink', 'class' => 'text-amber-500'],
                        'count'   => $production->artefacts()->whereNull('artefact_department_id')->count(),
                        'route'   => $artefactsRoute(['artefacts_elements[department]' => 'unassigned']),
                    ],
                ],
            ],
            [
                'label' => __('Families'),
                'icon'  => 'fal fa-folder',
                'color' => '#c084fc',
                'value' => $production->artefactFamilies()->count(),
                'route' => [
                    'name'       => 'grp.org.productions.show.crafts.artefact_families.index',
                    'parameters' => $routeParameters
                ],
                'metas' => [
                    $familyStateMeta(ArtefactStateEnum::ACTIVE, __('Active families'), ['icon' => 'fas fa-check-circle', 'class' => 'text-green-500']),
                    $familyStateMeta(ArtefactStateEnum::IN_PROCESS, __('In process'), ['icon' => 'fal fa-seedling', 'class' => 'text-green-500 animate-pulse']),
                    $familyStateMeta(ArtefactStateEnum::DORMANT, __('Dormant'), ['icon' => 'fas fa-times-circle', 'class' => 'text-amber-500']),
                    $familyStateMeta(ArtefactStateEnum::DISCONTINUED, __('Discontinued'), ['icon' => 'fas fa-times-circle', 'class' => 'text-red-500']),
                    $familyStateMeta(ArtefactStateEnum::CANCELLED, __('Cancelled in development'), ['icon' => 'fal fa-ban', 'class' => 'text-gray-400']),
                    [
                        'tooltip' => __('Artefacts without a family'),
                        'icon'    => ['icon' => 'fal fa-unlink', 'class' => 'text-amber-500'],
                        'count'   => $production->artefacts()->whereNull('artefact_family_id')->count(),
                        'route'   => $artefactsRoute(['artefacts_elements[family]' => 'unassigned']),
                    ],
                ],
            ],
            [
                'label' => __('Artefacts'),
                'icon'  => 'fal fa-hamsa',
                'color' => '#818cf8',
                'value' => collect(ArtefactStateEnum::launched())->sum(fn (ArtefactStateEnum $state) => $artefactCounts[$state->value]),
                'route' => [
                    'name'       => 'grp.org.productions.show.crafts.artefacts.index',
                    'parameters' => $routeParameters
                ],
                'metas' => [
                    [
                        'tooltip' => __('Active artefacts'),
                        'icon'    => ['icon' => 'fas fa-check-circle', 'class' => 'text-green-500'],
                        'count'   => $artefactCounts[ArtefactStateEnum::ACTIVE->value],
                        'route'   => $byState(ArtefactStateEnum::ACTIVE),
                    ],
                    [
                        'tooltip' => __('Dormant'),
                        'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-amber-500'],
                        'count'   => $artefactCounts[ArtefactStateEnum::DORMANT->value],
                        'route'   => $byState(ArtefactStateEnum::DORMANT),
                    ],
                    [
                        'tooltip' => __('Discontinued'),
                        'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-red-500'],
                        'count'   => $artefactCounts[ArtefactStateEnum::DISCONTINUED->value],
                        'route'   => $byState(ArtefactStateEnum::DISCONTINUED),
                    ],
                ],
            ],
            [
                'label' => __('Development'),
                'icon'  => 'fal fa-vial',
                'color' => '#f472b6',
                'value' => $artefactCounts[ArtefactStateEnum::IN_PROCESS->value],
                'route' => [
                    'name'       => 'grp.org.productions.show.crafts.development',
                    'parameters' => $routeParameters
                ],
                'metas' => [
                    [
                        'tooltip' => __('Cancelled before launch'),
                        'icon'    => ['icon' => 'fal fa-ban', 'class' => 'text-gray-400'],
                        'count'   => $artefactCounts[ArtefactStateEnum::CANCELLED->value],
                        'route'   => [
                            'name'       => 'grp.org.productions.show.crafts.development',
                            'parameters' => array_merge($routeParameters, ['tab' => 'cancelled'])
                        ],
                    ],
                ],
            ],
            [
                'label' => __('Labels'),
                'icon'  => 'fal fa-tags',
                'color' => '#fb923c',
                'value' => (int) $labelCounts->total,
                'route' => $labelsRoute(),
                'metas' => [
                    [
                        'tooltip' => __('Published, ready to print from the to produce board'),
                        'icon'    => ['icon' => 'fas fa-check-circle', 'class' => 'text-green-500'],
                        'count'   => (int) $labelCounts->published,
                        'route'   => $labelsRoute(['elements[state]' => ArtefactLabelStateEnum::PUBLISHED->value]),
                    ],
                ],
            ],
            [
                'label' => __('Raw materials'),
                'icon'  => 'fal fa-network-wired',
                'color' => '#2dd4bf',
                'value' => $production->stats->number_raw_materials,
                'route' => [
                    'name'       => 'grp.org.productions.show.crafts.raw_materials.index',
                    'parameters' => $routeParameters
                ],
            ],
        ];
    }

    public function jsonResponse(Production $production): ProductionResource
    {
        return new ProductionResource($production);
    }

    public function getBreadcrumbs(array $routeParameters, $suffix = null): array
    {
        $production = Production::where('slug', $routeParameters['production'])->first();

        return array_merge(
            (new ShowOrganisationDashboard())->getBreadcrumbs(Arr::only($routeParameters, 'organisation')),
            [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => [
                                'name'       => 'grp.org.productions.index',
                                'parameters' => $routeParameters['organisation']
                            ],
                            'label' => __('Factories'),
                            'icon'  => 'fal fa-bars'
                        ],
                        'model' => [
                            'route' => [
                                'name'       => 'grp.org.productions.index',
                                'parameters' => $routeParameters
                            ],
                            'label' => $production?->code,
                            'icon'  => 'fal fa-bars'
                        ],
                    ],
                    'suffix'         => $suffix,

                ],
            ]
        );
    }

    public function getPrevious(Production $production, ActionRequest $request): ?array
    {
        $previous = Production::where('code', '<', $production->code)->where('organisation_id', $production->organisation_id)->orderBy('code', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(Production $production, ActionRequest $request): ?array
    {
        $next = Production::where('code', '>', $production->code)->where('organisation_id', $production->organisation_id)->orderBy('code')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?Production $production, string $routeName): ?array
    {
        if (!$production) {
            return null;
        }

        return match ($routeName) {
            'grp.org.productions.show.crafts.dashboard' => [
                'label' => $production->name,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'  => $this->organisation->slug,
                        'production'    => $production->slug
                    ]

                ]
            ]
        };
    }
}
