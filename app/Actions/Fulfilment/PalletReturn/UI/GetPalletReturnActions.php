<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Apr 2025 14:13:18 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn\UI;

use App\Actions\Fulfilment\PalletReturn\Pdf\WithPalletReturnPrintDocuments;
use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnItemStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsObject;

class GetPalletReturnActions
{
    use AsObject;
    use WithPalletReturnPrintDocuments;

    private bool $isSupervisor = false;
    private string $deleteIcon = 'fal fa-trash-alt';
    private bool $requireShipping = true;

    public function handle(PalletReturn $palletReturn, $canEdit = false, $isSupervisor = false): array
    {
        $this->isSupervisor = $isSupervisor;
        $this->requireShipping = Arr::get($palletReturn->fulfilment->shop->settings, 'dispatch.require_shipping', true);

        if ($palletReturn->deleted_at) {
            return $this->addPdf($palletReturn, []);
        }

        if ($canEdit) {
            $actions = match ($palletReturn->state) {
                PalletReturnStateEnum::IN_PROCESS => $this->getPalletReturnInProcessActions($palletReturn),
                PalletReturnStateEnum::SUBMITTED => $this->getPalletReturnSubmittedActions($palletReturn),
                PalletReturnStateEnum::CONFIRMED => $this->getPalletReturnConfirmedActions($palletReturn),
                PalletReturnStateEnum::PICKING => $this->getPalletReturnPickingActions($palletReturn),
                PalletReturnStateEnum::PICKED =>  $this->getPalletReturnPickedActions($palletReturn),
                PalletReturnStateEnum::DISPATCHED => $this->getPalletReturnDispatchedActions($palletReturn),
                default => []
            };

            $actions = $this->addServicesActions($palletReturn, $actions);
            $actions = $this->addEarlyDelete($palletReturn, $actions);
        } else {
            $actions = [];
        }

        $actions = $this->addPrintButtons($palletReturn, $this->addPdf($palletReturn, $actions));

        return $canEdit ? $this->addCancelButton($palletReturn, $actions) : $actions;
    }


    public function getPalletReturnInProcessActions(PalletReturn $palletReturn): array
    {
        if ($palletReturn->type == PalletReturnTypeEnum::PALLET) {
            $hasSelectedPallet = $palletReturn->pallets()->count() > 0;
            $isDisabled = !($palletReturn->estimated_delivery_date) || !$hasSelectedPallet;

            if (!$hasSelectedPallet) {
                $tooltipSubmit = !($palletReturn->estimated_delivery_date) ? __('Select estimated date before submit') : __('Select pallet before submit');
            } else {
                $tooltipSubmit = !($palletReturn->estimated_delivery_date) ? __('Select estimated date before submit') : __('Submit');
            }

            $buttonSubmit = [
                'type'     => 'button',
                'style'    => 'save',
                'tooltip'  => $tooltipSubmit,
                'label'    => __('Submit').' ('.$palletReturn->stats->number_pallets.')',
                'key'      => 'submit-pallet',
                'route'    => [
                    'method'     => 'post',
                    'name'       => 'grp.models.fulfilment-customer.pallet-return.submit_and_confirm',
                    'parameters' => [
                        'fulfilmentCustomer' => $palletReturn->fulfilmentCustomer->id,
                        'palletReturn'       => $palletReturn->id
                    ]
                ],
                'disabled' => $isDisabled
            ];
        } else {
            $hasSelectedStoredItem = $palletReturn->storedItems()->count() > 0;
            $isDisabled = !($palletReturn->estimated_delivery_date) || !$hasSelectedStoredItem;

            if (!$hasSelectedStoredItem) {
                $tooltipSubmit = !($palletReturn->estimated_delivery_date) ? __('Select estimated date before submit') : __("Select Customer's SKO before submit");
            } else {
                $tooltipSubmit = !($palletReturn->estimated_delivery_date) ? __('Select estimated date before submit') : __('Submit');
            }

            $buttonSubmit = [
                'type'     => 'button',
                'style'    => 'save',
                'tooltip'  => $tooltipSubmit,
                'label'    => __('Submit').' ('.$palletReturn->storedItems()->count().')',
                'key'      => 'submit',
                'route'    => [
                    'method'     => 'post',
                    'name'       => 'grp.models.fulfilment-customer.pallet-return.submit_and_confirm',
                    'parameters' => [
                        'fulfilmentCustomer' => $palletReturn->fulfilmentCustomer->id,
                        'palletReturn'       => $palletReturn->id
                    ]
                ],
                'disabled' => $isDisabled
            ];
        }

        return [
            [
                'type'    => 'button',
                'key'     => 'upload',
                'style'   => 'tertiary',
                'icon'    => 'fal fa-upload',
                'label'   => __('upload'),
                'tooltip' => __('Upload file')
            ],
            $buttonSubmit
        ];
    }

    public function getPalletReturnSubmittedActions(PalletReturn $palletReturn): array
    {
        return [
            [
                'type'    => 'button',
                'style'   => 'save',
                'tooltip' => __('confirm'),
                'label'   => __('Confirm'),
                'key'     => 'confirm',
                'route'   => [
                    'method'     => 'post',
                    'name'       => 'grp.models.fulfilment-customer.pallet-return.confirm',
                    'parameters' => [
                        'organisation'       => $palletReturn->organisation->slug,
                        'fulfilment'         => $palletReturn->fulfilment->slug,
                        'fulfilmentCustomer' => $palletReturn->fulfilmentCustomer->id,
                        'palletReturn'       => $palletReturn->id
                    ]
                ]
            ]
        ];
    }

    public function getPalletReturnConfirmedActions(PalletReturn $palletReturn): array
    {
        $actions = [];


        if ($palletReturn->type == PalletReturnTypeEnum::PALLET) {
            $actions[] =
                [
                    'type'    => 'button',
                    'style'   => 'negative',
                    'label'   => '',
                    'tooltip' => __('Send return back to In Process'),
                    'key'     => 'in process',
                    'icon'    => 'fal fa-arrow-alt-left',
                    'route'   => [
                        'method'     => 'post',
                        'name'       => 'grp.models.pallet-return.revert-to-in-process',
                        'parameters' => [
                            'palletReturn' => $palletReturn->id
                        ]
                    ]
                ];
        }


        $actions[] =
            [
                'type'    => 'button',
                'style'   => 'save',
                'tooltip' => __('Start picking'),
                'label'   => __('Start picking'),
                'key'     => 'start picking',
                'icon'    => 'fal fa-arrow-alt-right',
                'route'   => [
                    'method'     => 'post',
                    'name'       => 'grp.models.fulfilment-customer.pallet-return.picking',
                    'parameters' => [
                        'organisation'       => $palletReturn->organisation->slug,
                        'fulfilment'         => $palletReturn->fulfilment->slug,
                        'fulfilmentCustomer' => $palletReturn->fulfilmentCustomer->id,
                        'palletReturn'       => $palletReturn->id
                    ]
                ]
            ];

        return $actions;
    }

    public function getPalletReturnPickingActions(PalletReturn $palletReturn): array
    {
        $actions = [];
        $baseQuery = $palletReturn->pallets()->whereNot('pallets.state', [PalletStateEnum::DISPATCHED]);
        $palletCount = (clone $baseQuery)->count();
        $completedPickingCount = (clone $baseQuery)
            ->wherePivotIn('state', [
                PalletReturnItemStateEnum::PICKED->value,
                PalletReturnItemStateEnum::NOT_PICKED->value,
                PalletReturnItemStateEnum::CANCEL->value,
            ])
            ->count();
        $canSetAsPicked = $palletCount > 0 && $palletCount === $completedPickingCount;

        if ($canSetAsPicked) {
            $actions[] = [
                'type'      => 'button',
                'style'     => 'save',
                'label'     => __('Finish picking'),
                'key'       => 'finish-picking',
                'icon'      => 'fas fa-monument',
                'iconRight' => 'fal fa-arrow-right',
                'route'     => [
                    'method'     => 'post',
                    'name'       => 'grp.models.fulfilment-customer.pallet-return.picked',
                    'parameters' => [
                        'organisation'       => $palletReturn->organisation->slug,
                        'fulfilment'         => $palletReturn->fulfilment->slug,
                        'fulfilmentCustomer' => $palletReturn->fulfilmentCustomer->id,
                        'palletReturn'       => $palletReturn->id
                    ]
                ],
            ];
        }

        if ($palletReturn->type == PalletReturnTypeEnum::PALLET) {
            // $actions[] =
            //     [
            //         'type'    => 'button',
            //         'style'   => 'save',
            //         'tooltip' => __('Set all pending as picked'),
            //         'label'   => __('Pick all'),
            //         'key'     => 'pick all',
            //         'route'   => [
            //             'method'     => 'post',
            //             'name'       => 'grp.models.fulfilment-customer.pallet-return.picked',
            //             'parameters' => [
            //                 'organisation'       => $palletReturn->organisation->slug,
            //                 'fulfilment'         => $palletReturn->fulfilment->slug,
            //                 'fulfilmentCustomer' => $palletReturn->fulfilmentCustomer->id,
            //                 'palletReturn'       => $palletReturn->id
            //             ]
            //         ]
            //     ];

            $actions[] =
                [
                    'type'    => 'button',
                    'style'   => '',
                    'tooltip' => __('PDF'),
                    'label'   => __('Pickings PDF'),
                    'key'     => 'pdf',
                    'icon'    => 'fal fa-file-pdf',
                    'route'   => [
                        'method'     => 'get',
                        'name'       => 'grp.models.pallet-return.pallet_picking.pdf',
                        'parameters' => [
                            'palletReturn' => $palletReturn->id
                        ]
                    ]
                ];
        } elseif ($palletReturn->type == PalletReturnTypeEnum::STORED_ITEM) {
            $actions[] =
                [
                    'type'    => 'button',
                    'style'   => '',
                    'tooltip' => __('PDF'),
                    'label'   => __('PDF'),
                    'key'     => 'pdf',
                    'icon'    => 'fal fa-file-pdf',
                    'route'   => [
                        'method'     => 'get',
                        'name'       => 'grp.models.pallet-return.stored_item_picking.pdf',
                        'parameters' => [
                            'palletReturn' => $palletReturn->id
                        ]
                    ]
                ];
        }


        return $actions;
    }

    public function getPalletReturnPickedActions(PalletReturn $palletReturn): array
    {
        $actions = [];
        if ($palletReturn->type == PalletReturnTypeEnum::PALLET) {

            $actions[] =
                [
                    'type'    => 'button',
                    'style'   => '',
                    'tooltip' =>  __('Picking sheet'),
                    'label'   => __('Picking sheet'),
                    'key'     => 'pdf',
                    'icon'    => 'fal fa-file-pdf',
                    'route'   => [
                        'method'     => 'get',
                        'name'       => 'grp.models.pallet-return.pallet_picking.pdf',
                        'parameters' => [
                            'palletReturn' => $palletReturn->id
                        ]
                    ]
                ];

        } elseif ($palletReturn->type == PalletReturnTypeEnum::STORED_ITEM) {
            $actions[] =
                [
                    'type'    => 'button',
                    'style'   => '',
                    'tooltip' =>  __('Picking sheet'),
                    'label'   => __('Picking sheet'),
                    'key'     => 'pdf',
                    'icon'    => 'fal fa-file-pdf',
                    'route'   => [
                        'method'     => 'get',
                        'name'       => 'grp.models.pallet-return.stored_item_picking.pdf',
                        'parameters' => [
                            'palletReturn' => $palletReturn->id
                        ]
                    ]
                ];
        }

        $actions[] =
            [
                'type'    => 'button',
                'style'   => 'negative',
                'label'   => __('Revert to Picking'),
                'tooltip' => __('Send return back to picking'),
                'key'     => 'revert-to-picking',
                'icon'    => 'fal fa-arrow-alt-left',
                'route'   => [
                    'method'     => 'post',
                    'name'       => 'grp.models.pallet-return.revert-to-picking',
                    'parameters' => [
                        'palletReturn' => $palletReturn->id
                    ]
                ]
            ];

        $requiresShipmentBeforeDispatch = $this->requireShipping
            && !$palletReturn->is_collection
            && !$palletReturn->shipments()->exists()
            && !$palletReturn->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value)->exists();
        $dispatchTooltip = $requiresShipmentBeforeDispatch
            ? __('Please add shipment before dispatch')
            : ($palletReturn->is_collection ? __('Set as collected') : __('Set as dispatched'));
        $dispatchLabel = $palletReturn->is_collection ? __('Set as Collected') : __('Dispatch');

        $actions[] =
            [
                'type'    => 'button',
                'style'   => 'save',
                'tooltip' => $dispatchTooltip,
                'label'   => $dispatchLabel,
                'key'     => 'Dispatching',
                'route'   => [
                    'method'     => 'post',
                    'name'       => 'grp.models.pallet-return.dispatch',
                    'parameters' => [
                        'palletReturn' => $palletReturn->id
                    ]
                ],
                'disabled' => $requiresShipmentBeforeDispatch

        ];

        return $actions;



    }

    public function addServicesActions(PalletReturn $palletReturn, array $actions): array
    {
        if ($palletReturn->recurringBill && $palletReturn->recurringBill->status == RecurringBillStatusEnum::CURRENT && !$palletReturn->platform_id) {
            $actions[] =
                [
                    'type'   => 'buttonGroup',
                    'key'    => 'upload-add',
                    'button' => [
                        [
                            'type'    => 'button',
                            'style'   => 'secondary',
                            'icon'    => 'fal fa-plus',
                            'label'   => __('Service'),
                            'key'     => 'add-service',
                            'tooltip' => __('Add single service'),
                            'route'   => [
                                'name'       => 'grp.models.pallet-return.transaction.bulk_store',
                                'parameters' => [
                                    'palletReturn' => $palletReturn->id
                                ]
                            ]
                        ],
                        [
                            'type'    => 'button',
                            'style'   => 'secondary',
                            'icon'    => 'fal fa-plus',
                            'key'     => 'add-physical-good',
                            'label'   => __('Physical good'),
                            'tooltip' => __('Add physical good'),
                            'route'   => [
                                'name'       => 'grp.models.pallet-return.transaction.bulk_store',
                                'parameters' => [
                                    'palletReturn' => $palletReturn->id
                                ]
                            ]
                        ],
                    ]
                ];
        }

        return $actions;
    }

    public function addEarlyDelete(PalletReturn $palletReturn, array $actions): array
    {
        if (in_array($palletReturn->state, [
            PalletReturnStateEnum::IN_PROCESS,
            PalletReturnStateEnum::SUBMITTED,
            PalletReturnStateEnum::CONFIRMED,
            PalletReturnStateEnum::PICKING,
        ])) {
            $actions = array_merge([
                [
                    'type'    => 'button',
                    'style'   => 'delete',
                    'label'   => __('Delete'),
                    'tooltip' => __('Delete return'),
                    'key'     => 'delete_return',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.pallet-return.delete',
                        'parameters' => [
                            'palletReturn' => $palletReturn->id
                        ]
                    ]
                ]
            ], $actions);
        }

        return $actions;
    }

    public function addCancelButton(PalletReturn $palletReturn, array $actions): array
    {
        if (in_array($palletReturn->state, [
            PalletReturnStateEnum::IN_PROCESS,
            PalletReturnStateEnum::CONFIRMED,
            PalletReturnStateEnum::PICKING,
            PalletReturnStateEnum::PICKED,
        ])) {
            $actions[] = [
                'type'   => 'button',
                'style'  => 'delete',
                'label'  => __('Cancel'),
                'icon'   => 'fal fa-align-slash',
                'key'    => 'cancel-pallet-return',
                'route'  => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.pallet-return.cancel',
                    'parameters' => [
                        'palletReturn' => $palletReturn->id
                    ]
                ]
            ];
        }

        return $actions;
    }

    public function addPdf(PalletReturn $palletReturn, array $actions): array
    {
        $user = request()->user();

        if ($user && $palletReturn->documentsCanBeReadBy($user) && !in_array($palletReturn->state, [
            PalletReturnStateEnum::IN_PROCESS,
            PalletReturnStateEnum::SUBMITTED
        ])) {
            $actions[] = [
                'type'   => 'button',
                'style'  => 'tertiary',
                'label'  => 'PDF',
                'target' => '_blank',
                'icon'   => 'fal fa-file-pdf',
                'key'    => 'action',
                'route'  => [
                    'name'       => 'grp.models.pallet-return.pdf',
                    'parameters' => [
                        'palletReturn' => $palletReturn->id
                    ]
                ]
            ];
        }

        return $actions;
    }

    public function addPrintButtons(PalletReturn $palletReturn, array $actions): array
    {
        if (in_array($palletReturn->state, [PalletReturnStateEnum::IN_PROCESS, PalletReturnStateEnum::CANCEL])) {
            return $actions;
        }

        $attachedScopes = $palletReturn->attachments()->pluck('model_has_attachments.scope')->unique();

        if ($attachedScopes->intersect(PalletReturnAttachmentScopeEnum::parcelDocumentScopes())->isNotEmpty() || $this->productManualsQuery($palletReturn)->exists()) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'tertiary',
                'label'   => __('Print documents'),
                'tooltip' => __('Invoice and delivery note attached to the return, and the manuals of its products, in one PDF'),
                'target'  => '_blank',
                'icon'    => 'fal fa-print',
                'key'     => 'print-documents',
                'route'   => [
                    'name'       => 'grp.models.pallet-return.print.documents',
                    'parameters' => [
                        'palletReturn' => $palletReturn->id
                    ]
                ]
            ];
        }

        if ($attachedScopes->contains(PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value) || $palletReturn->shipments()->exists()) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'tertiary',
                'label'   => __('Print label'),
                'tooltip' => __('The shipping label the customer attached, or the labels of the shipments'),
                'target'  => '_blank',
                'icon'    => 'fal fa-print',
                'key'     => 'print-shipping-label',
                'route'   => [
                    'name'       => 'grp.models.pallet-return.print.shipping_label',
                    'parameters' => [
                        'palletReturn' => $palletReturn->id
                    ]
                ]
            ];
        }

        return $actions;
    }

    public function getPalletReturnDispatchedActions(PalletReturn $palletReturn): array
    {
        return [
            $this->dispatchedDelete($palletReturn),
        ];
    }

    protected function dispatchedDelete(PalletReturn $palletReturn): array
    {
        if (!$this->isSupervisor) {
            return [
                'supervisor'        => false,
                'supervisors_route' => [
                    'method'     => 'get',
                    'name'       => 'grp.json.fulfilment.supervisors.index',
                    'parameters' => [
                        'fulfilment' => $palletReturn->fulfilment->slug
                    ]
                ],
                'type'              => 'button',
                'style'             => 'red_outline',
                'tooltip'           => __('Delete'),
                'icon'              => $this->deleteIcon,
                'key'               => 'delete_dispatched',
                'ask_why'           => true,
                'route'             => [
                    'method'     => 'delete',
                    'name'       => 'grp.models.pallet-return.dispatched-delete',
                    'parameters' => [
                        'palletReturn' => $palletReturn->id
                    ]
                ]
            ];
        }


        return [
            'supervisor' => true,
            'type'       => 'button',
            'style'      => 'red_outline',
            'tooltip'    => __('Delete'),
            'icon'       => $this->deleteIcon,
            'key'        => 'delete_dispatched',
            'ask_why'    => true,
            'route'      => [
                'method'     => 'delete',
                'name'       => 'grp.models.pallet-return.dispatched-delete',
                'parameters' => [
                    'palletReturn' => $palletReturn->id
                ]
            ]
        ];
    }


}
