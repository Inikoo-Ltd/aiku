<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 04 Dec 2023 16:24:47 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User\UI;

use App\Actions\OrgAction;
use App\Actions\SysAdmin\User\GetAiAssistantAccess;
use App\Actions\SysAdmin\User\UI\Traits\HasPermissionsForm;
use App\Actions\Traits\Authorisations\WithUserPermissionsEditAuthorisation;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\SysAdmin\Authorisation\OrganisationPermissionsEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class EditUser extends OrgAction
{
    use HasPermissionsForm;
    use WithUserPermissionsEditAuthorisation;

    public function handle(User $user): User
    {
        return $user;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($request->user()->authTo("sysadmin.view")) {
            return true;
        }

        return $request->route('employee') && $this->canEditUserAsHumanResources($request->user(), $request->route('user'));
    }

    public function asController(User $user, ActionRequest $request): User
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($user);
    }

    public function inEmployee(Organisation $organisation, Employee $employee, User $user, ActionRequest $request): User
    {
        abort_unless($employee->organisation_id === $organisation->id && $employee->users()->whereKey($user->id)->exists(), 404);

        $this->initialisation($organisation, $request);

        return $this->handle($user);
    }

    public function htmlResponse(User $user, ActionRequest $request): Response
    {
        $assistantHelp = GetAiAssistantAccess::help();

        $permissionsData = $this->getPermissionsFormData($user);

        return Inertia::render("EditModel", [
            "title"       => __("Editing user").' '.$user->username,
            "breadcrumbs" => $this->getBreadcrumbs(
                $request->route()->getName(),
                $request->route()->originalParameters()
            ),
            "pageHead"    => [
                "title"   => $user->username,
                "icon"    => 'fal fa-user-circle',
                "model"   => __('User'),
                "actions" => [
                    [
                        "type"  => "button",
                        "style" => "exitEdit",
                        "route" => [
                            "name"       => preg_replace('/edit$/', "show", $request->route()->getName()),
                            "parameters" => array_values($request->route()->originalParameters()),
                        ],
                    ],
                ],
            ],


            "formData" => [
                "blueprint" => [
                    [
                        "label"   => __("Access"),
                        "title"   => __("access"),
                        "icon"    => "fal fa-door-closed",
                        "current" => true,
                        "fields"  => [
                            "status" => [
                                "type"        => "toggle",
                                "label"       => __("Can login"),
                                "value"       => $user->status,
                                ...($this->hasLeft($user) ? [
                                    "saveConfirmation" => [
                                        "title"       => __("Give the login back to somebody who is not working?"),
                                        "description" => __("This person is not working here any more. Say why they need to log in again; it is kept in their history."),
                                        "yesLabel"    => __("Yes, give it back"),
                                        "whenValueIs" => true,
                                        "reasonField" => "reason",
                                        "reasonLabel" => __("Reason"),
                                    ],
                                ] : []),
                            ],
                            ...($this->canChangeAiAssistantAccess($request->user()) && $request->user()->id !== $user->id ? [
                                "can_use_verba_ai" => [
                                    "type"        => "toggle",
                                    "icon"        => "fal fa-robot",
                                    "label"       => __("Can ask Aiku in Verba without an AI assistant of their own"),
                                    "value"       => $user->can_use_verba_ai,
                                    "help"        => [
                                        'title' => __('Ask Aiku in Verba'),
                                        'items' => [
                                            __('Aiku answers when they write @Aiku in Verba or send it a direct message.'),
                                            __('It only looks things up, and only what this person can see in Aiku. It cannot change anything.'),
                                        ],
                                        'note'  => __('These answers cost us money, so there is a daily limit for each person and for everyone. Someone who has their own AI assistant connected uses that one instead, at no cost to us.'),
                                    ],
                                ],
                                "can_use_mcp" => [
                                    "type"        => "toggle",
                                    "icon"        => "fal fa-robot",
                                    "label"       => __("Can connect AI assistant"),
                                    "value"       => $user->can_use_mcp,
                                "help"             => $assistantHelp['can_use_mcp'],
                                ],
                                ...($user->can_use_mcp ? [
                                    "can_use_mcp_sql" => [
                                        "type"             => "toggle",
                                        "label"            => __("Super intelligence")." 🧠",
                                        "value"            => $user->can_use_mcp_sql,
                                        "help"             => $assistantHelp['can_use_mcp_sql'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Give their personal AI super intelligence?"),
                                        "confirmLabel"     => __("Proceed at your own risk"),
                                        "warningTextHtml"  => __("Their own AI assistant will know <strong>everything in Aiku</strong> — sales, products, stock, customers, suppliers, staff and payments — across <strong>every shop and organisation</strong>, and can ask <strong>any question</strong> of the data. It can <strong>only read</strong>: it can never change or delete anything."),
                                        "warningBox"       => __("This bypasses permissions: their AI will see data this person cannot see in Aiku. Only for people you trust with all company data."),
                                    ],
                                    "can_use_mcp_discontinue" => [
                                        "type"             => "toggle",
                                        "boxedTitle"       => __("Through their AI assistant"),
                                        "boxedGroup"       => __("Goods"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-ban",
                                        "label"            => __("Can discontinue SKOs"),
                                        "value"            => $user->can_use_mcp_discontinue,
                                        "help"             => $assistantHelp['can_use_mcp_discontinue'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant discontinue SKOs?"),
                                        "confirmLabel"     => __("Yes, they decide product status"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>preview and confirm</strong> a SKO going to discontinuing, discontinued, suspended or back to active, <strong>across every organisation</strong> carrying the stock. Every change is audited with their name, the reason and the exact request text."),
                                        "warningBox"       => __("This is a write permission. Only for the people who decide product status."),
                                    ],
                                    "can_use_mcp_goods" => [
                                        "type"             => "toggle",
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-atom",
                                        "label"            => __("Can edit trade units"),
                                        "value"            => $user->can_use_mcp_goods,
                                        "help"             => $assistantHelp['can_use_mcp_goods'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant edit trade units?"),
                                        "confirmLabel"     => __("Yes, they look after our product data"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>change the properties of trade units</strong>: names, weights, ingredients, origin, customs and safety codes, which reach <strong>every product and organisation</strong> selling them. It can also <strong>give a barcode</strong> to a trade unit that has none, but never takes one from another item. It still needs the goods edit permission this person has in Aiku. Every change is kept in the AI changes log with their name and the exact request text. The conversations it reads are sent to the company behind their assistant."),
                                        "warningBox"       => __("This is a write permission. Only for the people who look after product data."),
                                    ],
                                    "can_use_mcp_prices" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Catalogue"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-tags",
                                        "label"            => __("Can change master prices"),
                                        "value"            => $user->can_use_mcp_prices,
                                        "help"             => $assistantHelp['can_use_mcp_prices'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant change prices?"),
                                        "confirmLabel"     => __("Yes, they set our prices"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>save master prices</strong>, which <strong>every shop following the master</strong> then sells at, in every currency. It still needs the master edit permission this person has in Aiku. Every save is kept in the AI changes log with their name and the exact request text, and can be reverted there."),
                                        "warningBox"       => __("This is a write permission that changes what customers pay. Only for the people who set our prices."),
                                    ],
                                    "can_use_mcp_web" => [
                                        "type"             => "toggle",
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-layer-group",
                                        "label"            => __("Can change product families"),
                                        "value"            => $user->can_use_mcp_web,
                                        "help"             => $assistantHelp['can_use_mcp_web'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant change product families?"),
                                        "confirmLabel"     => __("Yes, they look after our families"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>change the related products</strong> shown on family pages, <strong>move products to another family</strong> and set their <strong>golden product</strong> flag. When a shop follows the master catalogue the change is made on the <strong>master</strong> and reaches <strong>every shop following it</strong>. It still needs the same product or master edit permissions this person has in Aiku."),
                                        "warningBox"       => __("This is a write permission. Only for the people who look after the catalogue."),
                                    ],
                                    "can_use_mcp_webpages" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Websites"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-file-alt",
                                        "label"            => __("Can edit webpages"),
                                        "value"            => $user->can_use_mcp_webpages,
                                        "help"             => $assistantHelp['can_use_mcp_webpages'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant edit webpages?"),
                                        "confirmLabel"     => __("Yes, they write our webpages"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>change the texts of shop webpages</strong>: headings, paragraphs, links and button labels. The change is saved as a <strong>draft</strong>: customers only see it once someone <strong>publishes</strong> the page, and the shop's web editors get a task to review it. It still needs the website edit permission this person has in Aiku, shop by shop. Every change is kept in the AI changes log with their name and the exact request text, and can be undone there."),
                                        "warningBox"       => __("This is a write permission on the websites that sell. Only for the people who write our webpages."),
                                    ],
                                    "can_use_mcp_redirects" => [
                                        "type"             => "toggle",
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-external-link",
                                        "label"            => __("Can change redirects"),
                                        "value"            => $user->can_use_mcp_redirects,
                                        "help"             => $assistantHelp['can_use_mcp_redirects'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant change redirects?"),
                                        "confirmLabel"     => __("Yes, they look after the websites"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>point the redirects of closed pages to other live pages</strong> of the same website. A redirect changes the <strong>live website at once</strong>, there is no draft. It still needs the website edit permission this person has in Aiku, shop by shop. Every change is kept in the AI changes log with their name and the exact request text, and can be undone there."),
                                        "warningBox"       => __("This is a write permission on the websites that sell. Only for the people who look after the websites."),
                                    ],
                                    "can_use_mcp_mailshots" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Marketing"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-mail-bulk",
                                        "label"            => __("Can write newsletters and marketing emails"),
                                        "value"            => $user->can_use_mcp_mailshots,
                                        "help"             => $assistantHelp['can_use_mcp_mailshots'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant write newsletters and marketing emails?"),
                                        "confirmLabel"     => __("Yes, they write our emails"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>change the subject, preview text and texts</strong> of newsletters and marketing emails that are not sent or scheduled yet. The texts are saved as a <strong>draft</strong> in the email workshop: <strong>nothing is sent</strong> until a person publishes and sends it. A new subject is kept on the email straight away. It still needs the marketing edit permission this person has in Aiku, shop by shop. Every change is kept in the AI changes log with their name and the exact request text, and can be undone there."),
                                        "warningBox"       => __("This is a write permission on emails that go to customers. Only for the people who write our newsletters."),
                                    ],
                                    "can_use_mcp_mailshot_schedule" => [
                                        "type"             => "toggle",
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-calendar-alt",
                                        "label"            => __("Can schedule newsletters and marketing emails"),
                                        "value"            => $user->can_use_mcp_mailshot_schedule,
                                        "help"             => $assistantHelp['can_use_mcp_mailshot_schedule'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant schedule newsletters and marketing emails?"),
                                        "confirmLabel"     => __("Yes, they schedule our emails"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>schedule newsletters and marketing emails</strong> that are published in the workshop, in several shops at once, after showing them the time and the number of recipients. At that time the email <strong>goes to the customers</strong>, and an email sent cannot be taken back. It still needs the marketing edit permission this person has in Aiku, shop by shop. Every change is kept in the AI changes log with their name and the exact request text."),
                                        "warningBox"       => __("This sends emails to customers. Only for the people who already schedule our newsletters."),
                                    ],
                                    "can_use_mcp_offers" => [
                                        "type"             => "toggle",
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-tags",
                                        "label"            => __("Can change offers"),
                                        "value"            => $user->can_use_mcp_offers,
                                        "help"             => $assistantHelp['can_use_mcp_offers'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant change offers?"),
                                        "confirmLabel"     => __("Yes, they run our offers"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>create, change and end family offers</strong>, in several shops at once. An offer that has started changes <strong>what customers pay at once</strong>, there is no draft. It still needs the offers edit permission this person has in Aiku, shop by shop. Every change is kept in the AI changes log with their name and the exact request text, and can be undone there."),
                                        "warningBox"       => __("This is a write permission that changes what customers pay. Only for the people who run our offers."),
                                    ],
                                    "can_use_mcp_procurement" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Procurement"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-clipboard-list",
                                        "label"            => __("Can add to the manufacturing hub shopping list"),
                                        "value"            => $user->can_use_mcp_procurement,
                                        "help"             => $assistantHelp['can_use_mcp_procurement'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant fill the shopping list?"),
                                        "confirmLabel"     => __("Yes, they buy from the hub"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>add SKOs and change quantities</strong> on the shopping list to the manufacturing hub, for the organisations where this person can edit procurement. The hub prepares and ships what is on the list."),
                                        "warningBox"       => __("This is a write permission. Only for the people who plan purchasing."),
                                    ],
                                    "can_use_mcp_place_orders" => [
                                        "type"             => "toggle",
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-paper-plane",
                                        "label"            => __("Can place orders to the manufacturing hub, partners and suppliers"),
                                        "value"            => $user->can_use_mcp_place_orders,
                                        "help"             => $assistantHelp['can_use_mcp_place_orders'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant place orders?"),
                                        "confirmLabel"     => __("Yes, they place our orders"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>submit the basket</strong> to the manufacturing hub, which then starts producing it, <strong>place rescue purchase orders</strong> with the other partners, which go straight to the partner's warehouse, and <strong>submit purchase orders to suppliers</strong>, including those bought through an agent. It needs the same procurement edit permission this person has in Aiku. Orders it places cannot be undone from the AI changes log."),
                                        "warningBox"       => __("This is a write permission that spends money. Only for the people who place our orders."),
                                    ],
                                    "can_use_mcp_costing" => [
                                        "type"             => "toggle",
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-box-usd",
                                        "label"            => __("Can save stock delivery costs"),
                                        "value"            => $user->can_use_mcp_costing,
                                        "help"             => $assistantHelp['can_use_mcp_costing'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant cost stock deliveries?"),
                                        "confirmLabel"     => __("Yes, they cost our deliveries"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>save the landed costs</strong> (shipping, duty and extra expenses) of stock deliveries, which decide <strong>the value of the stock put away</strong> and the margins. It still needs the procurement or accounting edit permission this person has in Aiku. Every save is kept in the AI changes log with their name and the exact request text, and can be reverted there until the delivery is costed."),
                                        "warningBox"       => __("This is a write permission that changes the value of our stock. Only for the people who cost our deliveries."),
                                    ],
                                    "can_use_mcp_locations" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Warehouse"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-inventory",
                                        "label"            => __("Can put SKOs on locations"),
                                        "value"            => $user->can_use_mcp_locations,
                                        "help"             => $assistantHelp['can_use_mcp_locations'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant put SKOs on locations?"),
                                        "confirmLabel"     => __("Yes, they look after where stock is kept"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>add SKOs to warehouse locations</strong>, many at a time, after showing the list. It never moves stock, changes a quantity or takes a SKO off a location that holds stock. It still needs the stock edit permission this person has in Aiku. Every change is kept in the AI changes log with their name and the exact request text, and can be reverted there while the location is still empty."),
                                        "warningBox"       => __("This is a write permission. Only for the people who look after where stock is kept."),
                                    ],
                                    "can_use_mcp_production" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Production"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-hammer",
                                        "label"            => __("Can set up artefacts, raw materials and recipes"),
                                        "value"            => $user->can_use_mcp_production,
                                        "help"             => $assistantHelp['can_use_mcp_production'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant set up production?"),
                                        "confirmLabel"     => __("Yes, they design the products we make"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>create and edit artefacts, raw materials and tasks</strong>, change raw material costs and <strong>replace the recipe steps</strong> of artefacts. It works in the productions where this person is a group or organisation admin, can edit R&D, or is a shop admin or shopkeeper in one of the organisation's shops. Job orders not yet received pick up the new steps."),
                                        "warningBox"       => __("This is a write permission. Only for the people who set up what production makes."),
                                    ],
                                    "can_use_mcp_customer_service" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Customer service"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-headset",
                                        "label"            => __("Can serve customers"),
                                        "value"            => $user->can_use_mcp_customer_service,
                                        "help"             => $assistantHelp['can_use_mcp_customer_service'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant serve customers?"),
                                        "confirmLabel"     => __("Yes, they look after our customers"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to list the chats waiting on them, read a chat with the customer's details, orders and the shop's rules, and save draft replies on it for them to send. Given the ID of a chat, it will also be able to <strong>reply to the customer</strong> in their name, assign and close the chat, <strong>credit the customer's balance</strong> or send a replacement for a claim, and on the customer's orders <strong>change the delivery address, add notes and add, remove or change products</strong> until packing starts. It still needs the customer service and order permissions this person has in the shop. Every change is kept in the AI changes log with their name and the exact request text."),
                                        "warningBox"       => __("This is a write permission that writes to customers and gives them money. Only for customer service staff."),
                                    ],
                                    "can_use_mcp_settings" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Settings"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-sliders-h",
                                        "label"            => __("Can change who gets Ask CRM and Ask warehouse questions"),
                                        "value"            => $user->can_use_mcp_settings,
                                        "help"             => $assistantHelp['can_use_mcp_settings'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant change shop Verba settings?"),
                                        "confirmLabel"     => __("Yes, they decide who answers these questions"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>add and remove staff</strong> on the Ask CRM and Ask warehouse lists of a shop, or of every shop of an organisation at once, after showing what will change. It still needs to be an admin of the shop or the organisation in Aiku. Every change is kept in the AI changes log with their name and the exact request text, and can be reverted there."),
                                        "warningBox"       => __("This is a write permission. Only for the managers who decide who answers staff questions."),
                                    ],
                                    "can_use_mcp_verba_as_me" => [
                                        "type"             => "toggle",
                                        "boxedGroup"       => __("Verba"),
                                        "boxed"            => true,
                                        "compact"          => true,
                                        "icon"             => "fal fa-comments",
                                        "label"            => __("Can message colleagues in Verba as them"),
                                        "value"            => $user->can_use_mcp_verba_as_me,
                                        "help"             => $assistantHelp['can_use_mcp_verba_as_me'],
                                        "noSaveButton"     => true,
                                        "submitOnConfirm"  => true,
                                        "warnOnEnableOnly" => true,
                                        "warnTitle"        => __("Let their AI assistant message colleagues as them?"),
                                        "confirmLabel"     => __("Yes, only their own assistant uses their login"),
                                        "warningTextHtml"  => __("Their AI assistant will be able to <strong>send a colleague a Verba direct message from them</strong>, starting the chat if they never had one, after showing the message and getting their yes. Anyone using an assistant or agent signed in to Aiku with their login can do the same, for example a shared agent in Slack."),
                                        "warningBox"       => __("Only switch this on when no shared agent uses their Aiku login."),
                                    ],
                                ] : []),
                            ] : []),
                        ],
                    ],
                    [
                        "label"   => __("Credentials"),
                        "title"   => __("id"),
                        "icon"    => "fal fa-key",
                        "current" => false,
                        "fields"  => [
                            "username" => [
                                "type"        => "input",
                                "label"       => __("Username"),
                                "placeholder" => "username",
                                "value"       => $user->username ?? '',
                            ],
                            "email"    => [
                                "type"        => "input",
                                "label"       => __("Email"),
                                "placeholder" => __("example@mail.com"),
                                "value"       => $user->email ?? '',
                            ],
                            "password" => [
                                "type"        => "password",
                                "label"       => __("Password"),
                                "placeholder" => "********",
                                "value"       => '',
                            ],
                        ],
                    ],
                    "permissions" => [
                        "label"   => __("Permissions"),
                        "title"   => __("Permissions"),
                        "icon"    => "fa-light fa-user-lock",
                        "current" => false,
                        "fields"  => [
                            "permissions" => [
                                ...$this->getPermissionsFieldDefinition($user, $permissionsData, $request->user()),
                            ],
                        ],
                    ],
                    ...($request->user()->authTo('sysadmin.view') && !$user->is_bot ? [
                        "access_administrator" => [
                            "label"   => __("Giving access"),
                            "title"   => __("Giving access"),
                            "icon"    => "fal fa-user-shield",
                            "current" => false,
                            "fields"  => [
                                "access_administrator" => [
                                    "type"         => "accessAdministrator",
                                    "label"        => __("Giving access"),
                                    "noTitle"      => true,
                                    "full"         => true,
                                    "noSaveButton" => true,
                                    "value"        => null,
                                    "person"       => $user->contact_name ?? $user->username,
                                    "gives_access" => $this->accessAdministrators($user)->contains('id', $user->id),
                                    "holders"      => $this->accessAdministrators($user)->where('id', '!=', $user->id)->values()->all(),
                                    "can_edit"     => $request->user()->canGiveAccess(),
                                    "is_self"      => $request->user()->id === $user->id,
                                    "update_route" => [
                                        "method"     => "patch",
                                        "name"       => "grp.models.user.access_administrator.update",
                                        "parameters" => [$user->id],
                                    ],
                                ],
                            ],
                        ],
                        "sensitive_information" => [
                            "label"   => __("Sensitive information"),
                            "title"   => __("Sensitive information"),
                            "icon"    => "fal fa-user-lock",
                            "current" => false,
                            "fields"  => [
                                "sensitive_information" => [
                                    "type"          => "sensitiveInformation",
                                    "label"         => __("Sensitive information"),
                                    "noTitle"       => true,
                                    "full"          => true,
                                    "noSaveButton"  => true,
                                    "value"         => null,
                                    "person"        => $user->contact_name ?? $user->username,
                                    "organisations" => $this->sensitiveInformationOrganisations($user),
                                    "can_edit"      => $request->user()->isGroupAdminThemselves() && $request->user()->canGiveAccess(),
                                    "is_self"       => $request->user()->id === $user->id,
                                    "update_route"  => [
                                        "method"     => "patch",
                                        "name"       => "grp.models.user.sensitive_information.update",
                                        "parameters" => [$user->id],
                                    ],
                                ],
                            ],
                        ],
                    ] : []),


                ],
                "args"      => [
                    "updateRoute" => [
                        "name"       => "grp.models.user.update",
                        "parameters" => [$user->id],
                    ],
                ],
            ],
        ]);
    }

    /**
     * What each AI assistant switch lets the assistant do, shown behind the (?) beside the switch.
     *
     * @return array<string, array{title: string, items: array<int, string>, note: string}>
     */
    /**
     * Each organisation with whether this person was given its sensitive information and everybody else who was, so
     * whoever gives it sees who already has that power.
     *
     * @return list<array{id: int, code: string, name: string, can_see: bool, holders: list<array{id: int, name: string, active: bool}>}>
     */
    private function sensitiveInformationOrganisations(User $user): array
    {
        $holders = DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->join('users', 'users.id', '=', 'model_has_permissions.model_id')
            ->where('model_has_permissions.model_type', $user->getMorphClass())
            ->where('permissions.scope_type', 'Organisation')
            ->whereRaw('permissions.name = ? || permissions.scope_id', [OrganisationPermissionsEnum::SENSITIVE_INFORMATION->value.'.'])
            ->where('users.group_id', $user->group_id)
            ->whereNull('users.deleted_at')
            ->orderByRaw('coalesce(users.contact_name, users.username)')
            ->get(['permissions.scope_id', 'users.id', 'users.username', 'users.contact_name', 'users.status'])
            ->groupBy('scope_id');

        return $user->group->organisations()
            ->whereNot('type', OrganisationTypeEnum::AGENT)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Organisation $organisation) => [
                'id'      => $organisation->id,
                'code'    => $organisation->code,
                'name'    => $organisation->name,
                'can_see' => $holders->get($organisation->id, collect())->contains('id', $user->id),
                'holders' => $holders->get($organisation->id, collect())
                    ->where('id', '!=', $user->id)
                    ->map(fn (object $holder) => ['id' => (int) $holder->id, 'name' => $holder->contact_name ?? $holder->username, 'active' => (bool) $holder->status])
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    private function hasLeft(User $user): bool
    {
        return !$user->status && Employee::where('user_id', $user->id)
            ->whereIn('state', [EmployeeStateEnum::LEFT->value, EmployeeStateEnum::LEAVING->value])
            ->exists();
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return ShowUser::make()->getBreadcrumbs(
            routeName: preg_replace('/edit$/', "show", $routeName),
            routeParameters: $routeParameters,
            suffix: "(".__("editing").")"
        );
    }
}
