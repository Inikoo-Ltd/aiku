<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\Settings\UI;

use App\Actions\SupplyChain\AgentMonthlyInvoice\CalculateAgentCommission;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentFeeBillingEnum;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyBillingModeEnum;
use App\Actions\SupplyChain\Agent\UpdateAgentMonthlyBilling;
use App\Actions\GoodsIn\StockDelivery\ReopenStockDeliveryCosting;
use App\Actions\OrgAction;
use App\Actions\Procurement\OrgAgent\UpdateOrgAgentChoPenaltyPercentage;
use App\Actions\Procurement\OrgAgent\UpdateOrgAgentFeePercentage;
use App\Actions\Procurement\UI\ShowProcurementDashboard;
use App\Actions\SupplyChain\AgentInvoice\SyncAgentInvoiceChargesFromLedger;
use App\Actions\SupplyChain\Supplier\UpdateSupplierAgentFeePercentage;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryTypeEnum;
use App\Enums\SupplyChain\Agent\AgentSupplierPaymentRouteEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Helpers\Currency;
use App\Models\Procurement\OrgAgent;
use App\Models\SupplyChain\Agent;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\Permission;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditProcurementSettings extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo(['org-admin.'.$this->organisation->id, 'org-supervisor.'.$this->organisation->id.'.procurement']);
    }

    public function asController(Organisation $organisation, ActionRequest $request): Organisation
    {
        $this->initialisation($organisation, $request);

        return $organisation;
    }

    public function htmlResponse(Organisation $organisation, ActionRequest $request): Response
    {
        $agentCode = $organisation->agent?->code;
        $title     = $agentCode ? __(':agent agent settings', ['agent' => $agentCode]) : __('Procurement settings');
        $mailbox   = Arr::get($organisation->settings, 'procurement.gmail', []);
        $whatsapp  = Arr::get($organisation->settings, 'procurement.whatsapp', []);

        return Inertia::render(
            'EditModel',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $agentCode ?? $title,
                    'model' => $agentCode ? __('Agent settings') : null,
                    'icon'  => ['fal', 'fa-cog'],
                ],
                'formData'    => [
                    'blueprint' => [
                        [
                            'label'  => __('Supplier mailbox'),
                            'icon'   => 'fa-light fa-envelope',
                            'fields' => [
                                'mailbox' => [
                                    'type'         => 'mailbox_connect',
                                    'noTitle'      => true,
                                    'noSaveButton' => true,
                                    'value'        => [
                                        'connected'        => filled(Arr::get($mailbox, 'email')),
                                        'email'            => Arr::get($mailbox, 'email'),
                                        'connected_at'     => Arr::get($mailbox, 'connected_at'),
                                        'revoked_at'       => Arr::get($mailbox, 'revoked_at'),
                                        'connect_url'      => route('grp.org.procurement.settings.mailbox.connect', [$organisation->slug]),
                                        'disconnect_route' => [
                                            'name'       => 'grp.org.procurement.settings.mailbox.disconnect',
                                            'parameters' => [$organisation->slug],
                                        ],
                                        'texts'            => [
                                            'connected'       => __('Emails between staff and suppliers go through this mailbox.'),
                                            'not_connected'   => __('Sign in with the address suppliers write to, for example purchasing@ of this organisation, not with your own account. The account you pick is the inbox that gets connected.'),
                                            'success'         => __('This organisation\'s procurement mailbox is now connected.'),
                                            'confirm_disconnect' => __('Disconnect this mailbox? Supplier emails will stop arriving in Aiku.'),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        [
                            'label'  => __('Supplier WhatsApp'),
                            'icon'   => 'fab fa-whatsapp',
                            'fields' => [
                                'whatsapp_display_phone'           => [
                                    'type'        => 'input',
                                    'label'       => __('Phone number'),
                                    'placeholder' => '+44 7700 900000',
                                    'information' => __('A WhatsApp Business number of its own for procurement, not a shop number, registered under this organisation\'s Meta app.'),
                                    'value'       => Arr::get($whatsapp, 'display_phone'),
                                ],
                                'whatsapp_phone_number_id'         => [
                                    'type'        => 'input',
                                    'label'       => __('Phone number ID'),
                                    'information' => __('From Meta WhatsApp Manager, API setup. Messages to this number arrive in the procurement inbox.'),
                                    'value'       => Arr::get($whatsapp, 'phone_number_id'),
                                ],
                                'whatsapp_waba_id'                 => [
                                    'type'  => 'input',
                                    'label' => __('WhatsApp Business Account ID'),
                                    'value' => Arr::get($whatsapp, 'waba_id'),
                                ],
                                'whatsapp_phone_status'            => [
                                    'type'         => 'whatsapp_phone_status',
                                    'label'        => __('Status'),
                                    'information'  => __('Ask Meta whether this number is live and whether the WhatsApp Business Account delivers its messages to Aiku.'),
                                    'noSaveButton' => true,
                                    'value'        => Arr::get($whatsapp, 'last_status_check'),
                                    'routes'       => [
                                        'status'          => ['name' => 'grp.org.procurement.settings.whatsapp_phone.status', 'parameters' => [$organisation->slug]],
                                        'subscribed_apps' => ['name' => 'grp.org.procurement.settings.whatsapp_app.subscribed', 'parameters' => [$organisation->slug]],
                                    ],
                                ],
                                'whatsapp_message_template'        => [
                                    'type'        => 'input',
                                    'label'       => __('Message template'),
                                    'information' => __('Approved template used when the supplier has not written in 24 hours. Its body must have one variable, which carries the message.').$this->templateFetchStatus($whatsapp, 'message_template'),
                                    'value'       => Arr::get($whatsapp, 'message_template'),
                                ],
                                'whatsapp_purchase_order_template' => [
                                    'type'        => 'input',
                                    'label'       => __('Purchase order template'),
                                    'information' => __('Approved template with a document header and one body variable for the order reference, used to send purchase orders.').$this->templateFetchStatus($whatsapp, 'purchase_order_template'),
                                    'value'       => Arr::get($whatsapp, 'purchase_order_template'),
                                ],
                                'whatsapp_template_language'       => [
                                    'type'        => 'input',
                                    'label'       => __('Template language'),
                                    'placeholder' => 'en',
                                    'value'       => Arr::get($whatsapp, 'template_language'),
                                ],
                            ],
                        ],
                        [
                            'label'  => __('Shipping'),
                            'icon'   => 'fal fa-ship',
                            'fields' => [
                                'purchase_order_delivery_address' => [
                                    'type'        => 'textarea',
                                    'label'       => __('Purchase order delivery address'),
                                    'information' => __('The address suppliers ship purchase orders to, printed as Deliver to. Add a contact phone on its own line. Leave empty to use the address of this organisation\'s warehouse, or only the organisation name when it has no warehouse.'),
                                    'help'        => [
                                        'title' => __('Where this address shows'),
                                        'items' => [
                                            __('The purchase order page, in the delivery address box. An order going to this address shows "To our warehouse".'),
                                            __('The purchase order PDF sent to the supplier or agent by email or WhatsApp, under Deliver to.'),
                                            __('The proforma invoice PDF of a purchase order.'),
                                            __('The PDF of the orders placed with an agent.'),
                                            __('New containers an agent creates for this organisation, as their Deliver to.'),
                                            __('The pencil on a purchase order\'s delivery address, as the organisation default.'),
                                        ],
                                        'note'  => __('Draft purchase orders follow this address until they are submitted, then keep the address they went out with: change a submitted order with the pencil on its page, and an existing container from its edit page. The company name and address at the top of the purchase order PDF come from the organisation settings, not from here.'),
                                    ],
                                    'value'       => Arr::get($organisation->settings, 'procurement.delivery_address'),
                                ],
                                ...($organisation->type === OrganisationTypeEnum::AGENT ? [
                                    'default_delivery_type' => [
                                        'type'        => 'select',
                                        'label'       => __('Usually ships by'),
                                        'information' => __('New shipments start with it, and the orders hub shows its icon for shipments on the way.'),
                                        'options'     => StockDeliveryTypeEnum::selectOptions(),
                                        'value'       => StockDeliveryTypeEnum::usualFor($organisation)->value,
                                    ],
                                ] : []),
                            ],
                        ],
                        [
                            'label'  => __('Delivery feedback'),
                            'icon'   => 'fal fa-clipboard-check',
                            'fields' => [
                                'delivery_buyer_id' => [
                                    'type'        => 'select',
                                    'label'       => __('Delivery buyer'),
                                    'information' => __('Owns delivery discrepancies and is told of delivery feedback when no buyer can be told from the purchase orders.'),
                                    'options'     => $this->procurementUsers($organisation),
                                    'value'       => Arr::get($organisation->settings, 'procurement.delivery_buyer_id'),
                                ],
                            ],
                        ],
                        [
                            'label'  => __('Costing'),
                            'icon'   => 'fal fa-coins',
                            'fields' => [
                                'costing_reminder_user_id' => [
                                    'type'        => 'select',
                                    'label'       => __('Costing reminder goes to'),
                                    'searchable'  => true,
                                    'information' => __('Is reminded every day of the deliveries booked in without their costs. With nobody chosen, every procurement clerk and supervisor is reminded.'),
                                    'options'     => ReopenStockDeliveryCosting::assignableUsers($organisation)->map(fn (User $user) => ['value' => $user->id, 'label' => $user->contact_name ?: $user->username])->all(),
                                    'value'       => Arr::get($organisation->settings, 'procurement.costing_reminder_user_id'),
                                ],
                            ],
                        ],
                        ...$this->agentFeeSections($organisation, $request->user()),
                    ],
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.org.procurement.settings.update',
                            'parameters' => [$organisation->slug],
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * What this agent charges: each client's default agent fee, overridden by a supplier's own fee on that supplier's
     * goods, less the client's CHO penalty on the goods of an order that missed clean hand over. The agent's procurement
     * editors set the fees; only group admins set the CHO penalty.
     *
     * @return list<array<string, mixed>>
     */
    private function agentFeeSections(Organisation $organisation, User $user): array
    {
        $agent = $organisation->agent;
        if (!$agent) {
            return [];
        }

        $orgAgents = OrgAgent::where('agent_id', $agent->id)
            ->where('organisation_id', '!=', $organisation->id)
            ->with('organisation:id,code,name')
            ->get()
            ->sortBy(fn (OrgAgent $orgAgent) => $orgAgent->organisation->name, SORT_NATURAL | SORT_FLAG_CASE);

        if ($orgAgents->isEmpty()) {
            return [];
        }

        $canEditFees       = $user->authTo("procurement.$organisation->id.edit");
        $canEditChoPenalty = $user->isGroupAdminThemselves();
        $percentageBind    = ['step' => '0.5', 'maxFractionDigits' => 2, 'min' => 0, 'max' => 100, 'suffix' => '%'];
        $defaultFee        = SyncAgentInvoiceChargesFromLedger::DEFAULT_AGENT_FEE_PERCENTAGE;

        $fields = [];
        foreach ($orgAgents as $orgAgent) {
            $client = "[{$orgAgent->organisation->code}] {$orgAgent->organisation->name}";

            $fields[UpdateOrgAgentFeePercentage::fieldName($orgAgent)] = [
                'type'        => 'input_number',
                'bind'        => [...$percentageBind, 'placeholder' => "$defaultFee%"],
                'label'       => __('Default agent fee · :client', ['client' => $client]),
                'information' => __('Charged on the goods of each container for this client. A supplier with its own fee is charged that instead. Empty is :percentage%. Applies to agent invoices issued after the change.', ['percentage' => $defaultFee]),
                'readonly'    => !$canEditFees,
                'value'       => $orgAgent->agent_fee_percentage !== null ? (float) $orgAgent->agent_fee_percentage : null,
                'updateRoute' => [
                    'name'       => 'grp.models.org_agent.agent_fee.update',
                    'parameters' => $orgAgent->id,
                ],
            ];

            if (!$canEditChoPenalty) {
                continue;
            }

            $fields[UpdateOrgAgentChoPenaltyPercentage::fieldName($orgAgent)] = [
                'type'        => 'input_number',
                'bind'        => $percentageBind,
                'label'       => __('CHO penalty · :client', ['client' => $client]),
                'information' => __('Points taken off the agent fee on the goods of an order that missed clean hand over (CHO), never below 0%. Empty or 0 is no penalty. Applies to agent invoices issued after the change. Only group admins can change it.'),
                'value'       => $orgAgent->cho_penalty_percentage !== null ? (float) $orgAgent->cho_penalty_percentage : null,
                'updateRoute' => [
                    'name'       => 'grp.models.org_agent.cho_penalty.update',
                    'parameters' => $orgAgent->id,
                ],
            ];
        }

        $suppliersWithOwnFee = Supplier::where('agent_id', $agent->id)
            ->whereNotNull('agent_fee_percentage')
            ->orderBy('code')
            ->get(['id', 'code', 'full_name', 'agent_fee_percentage']);

        foreach ($suppliersWithOwnFee as $supplier) {
            $fields[UpdateSupplierAgentFeePercentage::fieldName($supplier)] = [
                'type'        => 'input_number',
                'bind'        => $percentageBind,
                'label'       => __('Supplier fee · :supplier', ['supplier' => trim("$supplier->code $supplier->full_name")]),
                'information' => __("Charged on this supplier's goods for every client, instead of the client's default agent fee. Empty goes back to the default agent fee. Give another supplier its own fee from the Agent ledger."),
                'readonly'    => !$canEditFees,
                'value'       => (float) $supplier->agent_fee_percentage,
                'updateRoute' => [
                    'name'       => 'grp.models.supplier.agent_fee.update',
                    'parameters' => $supplier->id,
                ],
            ];
        }

        return [
            [
                'label'  => __('Agent fee'),
                'title'  => __('Agent fee'),
                'icon'   => 'fal fa-percent',
                'fields' => $fields,
            ],
            $this->monthlyBillingSection($agent, $orgAgents, UpdateAgentMonthlyBilling::canEdit($agent, $user)),
            [
                'label'  => __('Supplier payments'),
                'title'  => __('Supplier payments'),
                'icon'   => 'fal fa-file-invoice-dollar',
                'fields' => [
                    'supplier_payment_route' => [
                        'type'        => 'radio',
                        'mode'        => 'card',
                        'columns'     => 1,
                        'valueProp'   => 'value',
                        'label'       => __('Suppliers are paid'),
                        'information' => __('Who pays the suppliers of this agent. A supplier with its own route, set on its edit page, keeps that instead. With Direct the agent no longer asks for the goods of those orders, and the buying company records its payments on each order. Only agents admins can change it.'),
                        'required'    => true,
                        'readonly'    => !UpdateAgentMonthlyBilling::canEdit($agent, $user),
                        'options'     => AgentSupplierPaymentRouteEnum::cardOptions(),
                        'value'       => $agent->supplier_payment_route->value,
                        'updateRoute' => [
                            'name'       => 'grp.models.agent.supplier_payment_route.update',
                            'parameters' => $agent->id,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, OrgAgent>  $orgAgents
     */
    private function monthlyBillingSection(Agent $agent, \Illuminate\Support\Collection $orgAgents, bool $canEdit): array
    {
        return [
            'key'    => 'monthly_invoices',
            'label'  => __('Recurring invoicing'),
            'title'  => __('Recurring invoicing'),
            'icon'   => 'fal fa-file-invoice-dollar',
            'fields' => [
                'recurring_invoicing' => [
                    'type'          => 'agent_recurring_invoicing',
                    'full'          => true,
                    'noSaveButton'  => true,
                    'noTitle'       => true,
                    'readonly'      => !$canEdit,
                    'value'         => [
                        'monthly_billing_currency_id'     => $agent->monthly_billing_currency_id,
                        'charges_retainer'                => $agent->charges_retainer,
                        'monthly_retainer_amount'         => $agent->monthly_retainer_amount !== null ? (float) $agent->monthly_retainer_amount : null,
                        'agent_fee_monthly'               => $agent->agent_fee_billing === AgentFeeBillingEnum::MONTHLY,
                        'monthly_billing_mode'            => $agent->monthly_billing_mode?->value,
                        'monthly_billing_organisation_id' => $agent->monthly_billing_organisation_id,
                        'monthly_invoice_day'             => $agent->monthly_invoice_day,
                    ],
                    'currencies'    => Currency::whereIn('code', ['USD', 'GBP', 'EUR'])->orWhere('id', $agent->organisation->currency_id)->get(['id', 'code', 'name'])
                        ->sortBy(fn (Currency $currency) => array_search($currency->code, ['USD', 'GBP', 'EUR']) === false ? 9 : array_search($currency->code, ['USD', 'GBP', 'EUR']))
                        ->map(fn (Currency $currency) => ['value' => $currency->id, 'code' => $currency->code, 'label' => $currency->name])->values()->all(),
                    'organisations' => $orgAgents->map(fn (OrgAgent $orgAgent) => ['value' => $orgAgent->organisation_id, 'label' => "[{$orgAgent->organisation->code}] {$orgAgent->organisation->name}"])->values()->all(),
                    'modes'         => [
                        ['value' => AgentMonthlyBillingModeEnum::ONE_ORGANISATION->value, 'title' => __('A. One organisation'), 'description' => __('It gets all the invoices, with each partner’s commission listed inside, to reinvoice the partners by hand.')],
                        ['value' => AgentMonthlyBillingModeEnum::EACH_ORGANISATION->value, 'title' => __('B. Distributed'), 'description' => __('Each organisation gets its own invoices: the commission of its orders and its share of the retainer by its goods over the last 12 months.')],
                    ],
                    'default_fee'   => SyncAgentInvoiceChargesFromLedger::DEFAULT_AGENT_FEE_PERCENTAGE.'%',
                    'next_invoice'  => CalculateAgentCommission::nextInvoiceEstimate($agent),
                    'updateRoute'   => ['name' => 'grp.models.agent.monthly_billing.update', 'parameters' => $agent->id],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    private function procurementUsers(Organisation $organisation): array
    {
        $permissions = Permission::whereIn('name', ["procurement.$organisation->id", "procurement.$organisation->id.edit"])->pluck('name')->all();

        return ($permissions ? User::permission($permissions)->where('status', true)->orderBy('contact_name')->get(['users.id', 'users.username', 'users.contact_name']) : collect())
            ->map(fn (User $user) => ['value' => $user->id, 'label' => $user->contact_name ?: $user->username])
            ->all();
    }

    private function templateFetchStatus(array $whatsapp, string $key): string
    {
        $fetch = Arr::get($whatsapp, "{$key}_meta");

        if (! $fetch) {
            return '';
        }

        if ($fetch['fetch_status'] !== 'found') {
            return ' '.__('Meta: :error', ['error' => $fetch['error']]);
        }

        return ' '.__('Meta: :status, :language.', ['status' => Arr::get($fetch, 'template.status'), 'language' => Arr::get($fetch, 'template.language')]);
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowProcurementDashboard::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'grp.org.procurement.settings.edit',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Settings'),
                    ],
                ],
            ]
        );
    }
}
