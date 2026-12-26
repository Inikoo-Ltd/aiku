<?php

/*
 * author Arya Permana - Kirin
 * created on 07-02-2025-11h-34m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Retina\Fulfilment\StoredItem\UI;

use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Actions\Fulfilment\StoredItem\UI\GetStoredItemShowcase;
use App\Actions\Fulfilment\StoredItem\UI\IndexStoredItemMovements;
use App\Actions\Fulfilment\StoredItem\UI\IndexStoredItemPallets;
use App\Actions\Fulfilment\StoredItemAuditDelta\UI\IndexStoredItemAuditDeltas;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Helpers\Media\UI\IndexAttachments;
use App\Actions\Retina\Fulfilment\StoredItems\UI\IndexRetinaStoredItems;
use App\Actions\RetinaAction;
use App\Enums\Fulfilment\StoredItem\StoredItemAttachmentScopeEnum;
use App\Enums\UI\Fulfilment\StoredItemTabsEnum;
use App\Http\Resources\Fulfilment\PalletsInStoredItemResource;
use App\Http\Resources\Fulfilment\StoredItemAuditDeltasResource;
use App\Http\Resources\Fulfilment\StoredItemMovementsResource;
use App\Http\Resources\Fulfilment\StoredItemResource;
use App\Http\Resources\Helpers\Attachment\AttachmentsResource;
use App\Http\Resources\History\HistoryResource;
use App\Models\Fulfilment\StoredItem;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * @property StoredItem $storedItem
 */
class ShowRetinaStoredItem extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || $this->retinaCustomerOwnsRouteModels($request);
    }

    public function asController(StoredItem $storedItem, ActionRequest $request): StoredItem
    {
        $this->initialisation($request)->withTab(StoredItemTabsEnum::values());

        return $this->handle($storedItem);
    }

    public function handle(StoredItem $storedItem): StoredItem
    {
        return $storedItem;
    }

    public function htmlResponse(StoredItem $storedItem, ActionRequest $request): Response
    {
        return Inertia::render(
            'Storage/RetinaStoredItem',
            [
                'title'       => __('Stored Item'),
                'breadcrumbs' => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    request()->route()->originalParameters()
                ),
                'pageHead'    => [
                    'icon'          =>
                        [
                            'icon'  => ['fal', 'fa-narwhal'],
                            'title' => __('Stored Item')
                        ],
                    'model'  => __('Stored Item'),
                    'title'  => $storedItem->slug,
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => StoredItemTabsEnum::navigation(),
                ],


                'attachmentRoutes' => [
                    'attachRoute' => [
                        'name'       => 'retina.models.stored-items.attachment.attach',
                        'parameters' => [
                            'storedItem' => $storedItem->id,
                        ],
                        'method'     => 'post'
                    ],
                    'detachRoute' => [
                        'name'       => 'retina.models.stored-items.attachment.detach',
                        'parameters' => [
                            'storedItem' => $storedItem->id,
                        ],
                        'method'     => 'delete'
                    ]
                ],

                'option_attach_file' => StoredItemAttachmentScopeEnum::options(),

                StoredItemTabsEnum::SHOWCASE->value => $this->tab == StoredItemTabsEnum::SHOWCASE->value ?
                    fn () => GetStoredItemShowcase::run($storedItem)
                    : Inertia::optional(fn () => GetStoredItemShowcase::run($storedItem)),

                StoredItemTabsEnum::PALLETS->value => $this->tab == StoredItemTabsEnum::PALLETS->value ?
                    fn () => PalletsInStoredItemResource::collection(IndexStoredItemPallets::run($storedItem, StoredItemTabsEnum::PALLETS->value))
                    : Inertia::optional(fn () => PalletsInStoredItemResource::collection(IndexStoredItemPallets::run($storedItem, StoredItemTabsEnum::PALLETS->value))),

                StoredItemTabsEnum::AUDITS->value => $this->tab == StoredItemTabsEnum::AUDITS->value ?
                fn () => StoredItemAuditDeltasResource::collection(IndexStoredItemAuditDeltas::run($storedItem, prefix: StoredItemTabsEnum::AUDITS->value))
                : Inertia::optional(fn () => StoredItemAuditDeltasResource::collection(IndexStoredItemAuditDeltas::run($storedItem, prefix: StoredItemTabsEnum::AUDITS->value))),

                StoredItemTabsEnum::MOVEMENTS->value => $this->tab == StoredItemTabsEnum::MOVEMENTS->value ?
                    fn () =>  StoredItemMovementsResource::collection(IndexStoredItemMovements::run($storedItem, StoredItemTabsEnum::MOVEMENTS->value))
                    : Inertia::optional(fn () => StoredItemMovementsResource::collection(IndexStoredItemMovements::run($storedItem, StoredItemTabsEnum::MOVEMENTS->value))),

                StoredItemTabsEnum::ATTACHMENTS->value => $this->tab == StoredItemTabsEnum::ATTACHMENTS->value ?
                    fn () => AttachmentsResource::collection(IndexAttachments::run($storedItem, StoredItemTabsEnum::ATTACHMENTS->value))
                    : Inertia::optional(fn () => AttachmentsResource::collection(IndexAttachments::run($storedItem, StoredItemTabsEnum::ATTACHMENTS->value))),

                StoredItemTabsEnum::HISTORY->value => $this->tab == StoredItemTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($storedItem, StoredItemTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($storedItem, StoredItemTabsEnum::HISTORY->value))),

            ]
        )->table(IndexHistory::make()->tableStructure(prefix: StoredItemTabsEnum::HISTORY->value))
            ->table(IndexStoredItemAuditDeltas::make()->tableStructure($storedItem, StoredItemTabsEnum::AUDITS->value))
            ->table(IndexStoredItemMovements::make()->tableStructure($storedItem, StoredItemTabsEnum::MOVEMENTS->value))
            ->table(IndexStoredItemPallets::make()->tableStructure($storedItem, StoredItemTabsEnum::PALLETS->value))
            ->table(IndexAttachments::make()->tableStructure(StoredItemTabsEnum::ATTACHMENTS->value));
    }


    public function jsonResponse(StoredItem $storedItem): StoredItemResource
    {
        return new StoredItemResource($storedItem);
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters, $suffix = ''): array
    {
        $headCrumb = function (StoredItem $storedItem, array $routeParameters, string $suffix) {
            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Stored Items')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $storedItem->slug,
                        ],

                    ],
                    'suffix'         => $suffix
                ],
            ];
        };

        $storedItem = StoredItem::where('slug', $routeParameters['storedItem'])->first();


        return match ($routeName) {
            'retina.fulfilment.itemised_storage.stored_items.show' =>
            array_merge(
                IndexRetinaStoredItems::make()->getBreadcrumbs(
                ),
                $headCrumb(
                    $storedItem,
                    [
                        'index' => [
                            'name'       => 'retina.fulfilment.itemised_storage.stored_items.index',
                            'parameters' => $routeParameters
                        ],
                        'model' => [
                            'name'       => 'retina.fulfilment.itemised_storage.stored_items.show',
                            'parameters' => [
                                'storedItem' => $storedItem
                            ]
                        ]
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

    public function getPrevious(StoredItem $storedItem, ActionRequest $request): ?array
    {
        $previous = StoredItem::where('slug', '<', $storedItem->slug)->orderBy('id', 'desc')->first();
        return $this->getNavigation($previous, $request->route()->getName());

    }

    public function getNext(StoredItem $storedItem, ActionRequest $request): ?array
    {
        $next = StoredItem::where('slug', '>', $storedItem->slug)->orderBy('id')->first();
        return $this->getNavigation($next, $request->route()->getName());
    }

    private function getNavigation(?StoredItem $storedItem, string $routeName): ?array
    {
        if (!$storedItem) {
            return null;
        }

        return match ($routeName) {
            'retina.fulfilment.itemised_storage.stored_items.show' => [
                'label' => $storedItem->reference,
                'route' => [
                    'name'      => $routeName,
                    'parameters' => [
                        'storedItem'              => $storedItem->slug
                    ]

                ]
            ],
        };
    }
}
