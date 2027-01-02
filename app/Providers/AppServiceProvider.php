<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Thu, 18 Aug 2022 23:16:20 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Inikoo
 *  Version 4.0
 */

namespace App\Providers;

use App\Actions\Api\Group\Offline\MobileOfflineHandlerRegistry;
use App\Services\GeocoderService;
use App\Spreadsheets\ValueBinder;
use App\Spreadsheets\Xlsx;
use App\Models\SysAdmin\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Log\Context\Repository as ContextRepository;
use App\Models\Helpers\TaxNumber;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Nightwatch\Facades\Nightwatch;
use App\Jobs\BoundedUniqueJobDecorator;
use Lorisleiva\Actions\ActionManager;
use Lorisleiva\Actions\Concerns\AsCommand;
use Lorisleiva\Actions\DesignPatterns\CommandDesignPattern;
use Lorisleiva\Actions\DesignPatterns\ControllerDesignPattern;
use Lorisleiva\Actions\Facades\Actions;
use Lorisleiva\Lody\ClassnameLazyCollection;
use Lorisleiva\Lody\Lody;
use Illuminate\Support\Facades\Event;
use App\Events\BroadcastPurchaseOrderLastEdited;
use OwenIt\Auditing\Events\Audited;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;
use Laravel\Nightwatch\Records\OutgoingRequest;

/**
 * @method forPage(mixed $page, mixed $perPage)
 * @method count()
 */
class AppServiceProvider extends ServiceProvider
{
    /** @var array<int, class-string>|null */
    private static ?array $actionCommands = null;

    /**
     * Internal traffic between our servers is not recorded, except Typesense: litio reaches it at
     * 10.0.0.3:8108 while boro uses localhost, so without it litio's searches look like they never
     * call the index. Fio carries its token in the URL path.
     */
    public static function nightwatchSkipsOutgoingUrl(string $url): bool
    {
        if (str_contains($url, 'fioapi.fio.cz')) {
            return true;
        }

        return str_contains($url, '10.0.0.') && !str_contains($url, ':8108/');
    }

    public function register(): void
    {
        $this->useProcessReadHosts();
        $this->useProcessOctaneStateFile();

        $this->app->bind(\Inertia\Ssr\Gateway::class, \App\Services\ReportingSsrGateway::class);

        /**
         * ListenerDesignPattern is deliberately excluded: laravel-actions v2.10.2 backtrace
         * heuristic wrapped Action::make() in a ListenerDecorator when called from model
         * event closures (Dispatcher::invokeListeners), breaking calls like
         * HydrateIsInWebsite::make()->fromWebpage(). No action is used as an event listener;
         * if one ever is, re-add ListenerDesignPattern here knowingly.
         */
        $this->app->scoped(ActionManager::class, function () {
            return new ActionManager([
                new ControllerDesignPattern(),
                new CommandDesignPattern(),
            ]);
        });

        $this->app->scoped(MobileOfflineHandlerRegistry::class);

        $this->app->singleton(GeocoderService::class, function ($app) {
            return new GeocoderService();
        });
    }

    /**
     * Only supervisor programs that may read the replica set PROCESS_DB_READ_HOSTS, read at runtime so it
     * survives config:cache; every other process keeps the configured read hosts.
     * Queue workers never reset sticky, so each job starts reading the replica again; reads after a write
     * inside the same job still go to the primary.
     */
    private function useProcessReadHosts(): void
    {
        $readHosts = array_values(array_filter(array_map('trim', explode(',', (string) getenv('PROCESS_DB_READ_HOSTS')))));
        if (!$readHosts) {
            return;
        }

        foreach (['aiku', 'aiku_no_sticky'] as $connection) {
            config(["database.connections.$connection.read.host" => $readHosts]);
        }

        Event::listen(JobProcessing::class, fn () => DB::connection('aiku')->forgetRecordModificationState());
    }

    private function useProcessOctaneStateFile(): void
    {
        $stateFile = trim((string) getenv('PROCESS_OCTANE_STATE_FILE'));
        if ($stateFile !== '') {
            config(['octane.state_file' => storage_path($stateFile)]);
        }
    }


    /**
     * Same as Actions::registerCommands(), but without loading app/Actions (over 9,000 files) on every start. A deploy
     * writes the list of command actions once (action-commands:cache) and it is read from there. Without that list, as on
     * a dev machine and in the tests, app/Actions is scanned once per process: the tests boot the application again for
     * each test.
     */
    private function registerActionCommands(): void
    {
        self::$actionCommands ??= self::cachedActionCommands() ?? self::scanActionCommands();

        foreach (self::$actionCommands as $action) {
            Actions::registerCommandsForAction($action);
        }
    }

    public static function actionCommandsCachePath(): string
    {
        return getenv('APP_ACTION_COMMANDS_CACHE') ?: app()->bootstrapPath('cache/action-commands.php');
    }

    /**
     * @return array<int, class-string>
     */
    public static function scanActionCommands(): array
    {
        return self::commandActionsIn(Lody::classes('app/Actions'));
    }

    /**
     * Null without a list, when the file cannot be read as one, and when it names a class that is not a command action
     * (deleted or changed since the list was written): the caller then scans app/Actions, as it did before the list
     * existed.
     *
     * @return array<int, class-string>|null
     */
    public static function cachedActionCommands(): ?array
    {
        $path = self::actionCommandsCachePath();
        if (!is_file($path)) {
            return null;
        }

        try {
            $listed = require $path;

            return is_array($listed) && $listed && self::commandActionsIn(ClassnameLazyCollection::make($listed)->classExists()) === $listed ? $listed : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<int, class-string>
     */
    private static function commandActionsIn(ClassnameLazyCollection $classes): array
    {
        return $classes
            ->isNotAbstract()
            ->hasTrait(AsCommand::class)
            ->filter(fn (string $action): bool => property_exists($action, 'commandSignature') || method_exists($action, 'getCommandSignature'))
            ->values()
            ->all();
    }

    public function boot(): void
    {
        IOFactory::registerReader('Xlsx', Xlsx::class);
        Cell::setValueBinder(new ValueBinder());

        ini_set('pcre.backtrack_limit', '10000000');
        ini_set('pcre.recursion_limit', '10000000');

        Context::dehydrating(fn (ContextRepository $context) => $context->forgetHidden(TaxNumber::KEEP_CURRENT_ORDERS));

        ResetPassword::toMailUsing(function (User $user, string $token): MailMessage {
            $message = (new MailMessage())
                ->subject(__('Reset your Aiku password'))
                ->line(__('You are receiving this email because we received a password reset request for your account.'))
                ->action(__('Reset Password'), route('grp.email.reset-password.show', [
                    'token' => $token,
                    'email' => $user->getEmailForPasswordReset(),
                ]))
                ->line(__('This password reset link will expire in :count minutes.', ['count' => config('auth.passwords.users.expire')]))
                ->line(__('If you did not request a password reset, no further action is required.'));

            if (app()->isProduction()) {
                $message->mailer('ses')->from('help@aiku.io', 'Aiku');
            }

            return $message;
        });

        Paginator::queryStringResolver(function (): array {
            parse_str((string) request()->server('QUERY_STRING'), $queryString);

            return $queryString;
        });

        Event::listen(fn (Audited $event) => BroadcastPurchaseOrderLastEdited::fromAudited($event));

        Event::listen(fn (\Illuminate\Auth\Events\Logout $event) => $event->user instanceof \App\Models\SysAdmin\User
            ? \App\Models\Chat\StaffHelpGrant::where('helper_user_id', $event->user->id)->whereNull('ended_at')->get()
                ->each(fn (\App\Models\Chat\StaffHelpGrant $grant) => $grant->end(\App\Models\Chat\StaffHelpGrant::HELPER_LOGGED_OUT))
            : null);

        Event::listen(function (CommandStarting $event) {
            if (in_array($event->command, [
                'comms:archive_dispatched_emails',
                'helpers:archive_audits',
                'inertia:start-ssr --runtime bun'
            ])) {
                Nightwatch::dontSample();
            }
        });

        Nightwatch::rejectOutgoingRequests(fn (OutgoingRequest $request) => self::nightwatchSkipsOutgoingUrl($request->url));

        if ($this->app->runningUnitTests()) {
            // ponytail: single PDO in tests; a real second connection self-deadlocks when
            // sync-queued hydrators run inside an open transaction holding the same row locks
            DB::extend('aiku_no_sticky', fn () => DB::connection('aiku'));
        }

        ParallelTesting::setUpTestCase(function ($token, $testCase) {
            $databaseName = env('DB_DATABASE_TEST', 'aiku_test')."_".$token;

            $testCasePath = get_class($testCase);

            if (str_contains($testCasePath, 'Tests\Feature\\')) {
                config(['database.connections.aiku.database' => $databaseName]);
                config(['database.connections.aiku_no_sticky.database' => $databaseName]);
                DB::purge('aiku_no_sticky');
                DB::purge('aiku');
                DB::reconnect('aiku');
            }
        });


        ActionManager::useUniqueJobDecorator(BoundedUniqueJobDecorator::class);

        if ($this->app->runningInConsole()) {
            $this->registerActionCommands();
            $this->optimizes(clear: 'action-commands:clear');
            $this->optimizes(clear: 'ziggy-routes:clear', key: 'ziggy-routes');
        }

        Vite::macro('flushPreloadedAssets', function () {
            $this->preloadedAssets = [];
        });

        Relation::morphMap(
            [
                // Accounting
                'TopUp'                            => 'App\Models\Accounting\TopUp',
                'CreditTransaction'                => 'App\Models\Accounting\CreditTransaction',
                'MitSavedCard'                     => 'App\Models\Accounting\MitSavedCard',
                'InvoiceCategory'                  => 'App\Models\Accounting\InvoiceCategory',
                'Invoice'                          => 'App\Models\Accounting\Invoice',
                'InvoiceTransaction'               => 'App\Models\Accounting\InvoiceTransaction',
                'OrgPaymentServiceProvider'        => 'App\Models\Accounting\OrgPaymentServiceProvider',
                'OrgPaymentServiceProviderShop'    => 'App\Models\Accounting\OrgPaymentServiceProviderShop',
                'Payment'                          => 'App\Models\Accounting\Payment',
                'BankTransaction'                  => 'App\Models\Accounting\BankTransaction',
                'PaymentAccount'                   => 'App\Models\Accounting\PaymentAccount',
                'PaymentAccountShop'               => 'App\Models\Accounting\PaymentAccountShop',
                'PaymentServiceProvider'           => 'App\Models\Accounting\PaymentServiceProvider',
                'TopUpPaymentApiPoint'             => 'App\Models\Accounting\TopUpPaymentApiPoint',
                'MiscPaymentApiPoint'              => 'App\Models\Accounting\MiscPaymentApiPoint',
                'OrderPaymentApiPoint'             => 'App\Models\Accounting\OrderPaymentApiPoint',

                // Assets
                'Country'                          => 'App\Models\Helpers\Country',
                'Currency'                         => 'App\Models\Helpers\Currency',
                'Language'                         => 'App\Models\Helpers\Language',
                'TariffCode'                       => 'App\Models\Helpers\TariffCode',
                'Timezone'                         => 'App\Models\Helpers\Timezone',

                // Billables
                'Charge'                           => 'App\Models\Billables\Charge',
                'Rental'                           => 'App\Models\Billables\Rental',
                'Service'                          => 'App\Models\Billables\Service',

                // CRM
                'Customer'                         => 'App\Models\CRM\Customer',
                'CustomerNote'                     => 'App\Models\CRM\CustomerNote',
                'Favourite'                        => 'App\Models\CRM\Favourite',
                'TrafficSourceCampaign'            => 'App\Models\CRM\TrafficSourceCampaign',
                'Poll'                             => 'App\Models\CRM\Poll',
                'Appointment'                      => 'App\Models\CRM\Appointment',
                'AppointmentType'                  => 'App\Models\CRM\AppointmentType',
                'PollOption'                       => 'App\Models\CRM\PollOption',
                'PollReply'                        => 'App\Models\CRM\PollReply',
                'Prospect'                         => 'App\Models\CRM\Prospect',
                'WebUser'                          => 'App\Models\CRM\WebUser',
                'ShoppingAssistantConversation'    => 'App\Models\CRM\ShoppingAssistant\ShoppingAssistantConversation',
                'ShoppingAssistantMessage'         => 'App\Models\CRM\ShoppingAssistant\ShoppingAssistantMessage',
                'CustomerClaim'                    => 'App\Models\CRM\CustomerClaim\CustomerClaim',

                // Dispatching
                'Box'                              => 'App\Models\Dispatching\Box',
                'ShipperAccount'                   => 'App\Models\Dispatching\ShipperAccount',
                'Trolley'                          => 'App\Models\Dispatching\Trolley',
                'DeliveryNote'                     => 'App\Models\Dispatching\DeliveryNote',
                'DeliveryNoteItem'                 => 'App\Models\Dispatching\DeliveryNoteItem',
                'PdfLabel'                         => 'App\Models\Dispatching\PdfLabel',
                'Picking'                          => 'App\Models\Dispatching\Picking',
                'PickingSession'                   => 'App\Models\Inventory\PickingSession',
                'Shipment'                         => 'App\Models\Dispatching\Shipment',
                'Shipper'                          => 'App\Models\Dispatching\Shipper',
                'WaitingItem'                      => 'App\Models\Dispatching\WaitingItem',
                'Return'                           => 'App\Models\Dispatching\Return',
                'ReturnItem'                       => 'App\Models\GoodsIn\ReturnItem',

                // Goods In
                'OrderReturn'                      => 'App\Models\GoodsIn\OrderReturn',
                'Sowing'                           => 'App\Models\GoodsIn\Sowing',
                'StockDelivery'                    => 'App\Models\GoodsIn\StockDelivery',
                'StockDeliveryItem'                => 'App\Models\GoodsIn\StockDeliveryItem',
                'StockDeliveryServiceInvoice'      => 'App\Models\GoodsIn\StockDeliveryServiceInvoice',
                'StockDeliveryCost'                => 'App\Models\GoodsIn\StockDeliveryCost',
                'StockDeliveryClaim'               => 'App\Models\GoodsIn\StockDeliveryClaim',
                'StockDeliveryCustomsLine'         => 'App\Models\GoodsIn\StockDeliveryCustomsLine',
                'ReturnDeliveryNote'               => 'App\Models\GoodsIn\ReturnDeliveryNote',

                // Dropshipping
                'Bundle'                           => 'App\Models\Dropshipping\Bundle',
                'CustomerClient'                   => 'App\Models\Dropshipping\CustomerClient',
                'Portfolio'                        => 'App\Models\Dropshipping\Portfolio',
                'ShopifyUser'                      => 'App\Models\Dropshipping\ShopifyUser',
                'TiktokUser'                       => 'App\Models\Dropshipping\TiktokUser',
                'WooCommerceUser'                  => 'App\Models\Dropshipping\WooCommerceUser',
                'EbayUser'                         => 'App\Models\Dropshipping\EbayUser',
                'AmazonUser'                       => 'App\Models\Dropshipping\AmazonUser',
                'CustomerSalesChannel'             => 'App\Models\Dropshipping\CustomerSalesChannel',
                'MagentoUser'                      => 'App\Models\Dropshipping\MagentoUser',
                'AllegroUser'                      => 'App\Models\Dropshipping\AllegroUser',
                'WixUser'                          => 'App\Models\Dropshipping\WixUser',

                // Fulfilment
                'StoredItemAudit'                  => 'App\Models\Fulfilment\StoredItemAudit',
                'RentalAgreementClause'            => 'App\Models\Fulfilment\RentalAgreementClause',
                'FulfilmentCustomer'               => 'App\Models\Fulfilment\FulfilmentCustomer',
                'Pallet'                           => 'App\Models\Fulfilment\Pallet',
                'PalletDelivery'                   => 'App\Models\Fulfilment\PalletDelivery',
                'PalletReturn'                     => 'App\Models\Fulfilment\PalletReturn',
                'StoredItem'                       => 'App\Models\Fulfilment\StoredItem',
                'Fulfilment'                       => 'App\Models\Fulfilment\Fulfilment',
                'StoredItemMovement'               => 'App\Models\Fulfilment\StoredItemMovement',
                'PalletStoredItem'                 => 'App\Models\Fulfilment\PalletStoredItem',
                'PalletDeliveryPallet'             => 'App\Models\Fulfilment\PalletDeliveryPallet',
                'RentalAgreement'                  => 'App\Models\Fulfilment\RentalAgreement',
                'RecurringBill'                    => 'App\Models\Fulfilment\RecurringBill',
                'Space'                            => 'App\Models\Fulfilment\Space',


                // Goods
                'Ingredient'                       => 'App\Models\Goods\Ingredient',
                'MasterAsset'                      => 'App\Models\Masters\MasterAsset',
                'MasterAssetPriceTip'              => 'App\Models\Masters\MasterAssetPriceTip',
                'MasterAssetPartnerPrice'          => 'App\Models\Masters\MasterAssetPartnerPrice',
                'MasterAssetCompetitorProduct'     => 'App\Models\Masters\MasterAssetCompetitorProduct',
                'Competitor'                       => 'App\Models\Masters\Competitor',
                'CompetitorPriceCheck'             => 'App\Models\Masters\CompetitorPriceCheck',
                'MasterVariant'                    => 'App\Models\Masters\MasterVariant',
                'MasterCollection'                 => 'App\Models\Masters\MasterCollection',
                'MasterProductCategory'            => 'App\Models\Masters\MasterProductCategory',
                'MasterShop'                       => 'App\Models\Masters\MasterShop',
                'Stock'                            => 'App\Models\Goods\Stock',
                'StockFamily'                      => 'App\Models\Goods\StockFamily',
                'TradeUnit'                        => 'App\Models\Goods\TradeUnit',
                'TradeUnitFamily'                  => 'App\Models\Goods\TradeUnitFamily',
                'ProductDevelopment'               => 'App\Models\Goods\ProductDevelopment',
                'ProductDevelopmentItem'           => 'App\Models\Goods\ProductDevelopmentItem',
                'ProductDevelopmentChecklistItem'  => 'App\Models\Goods\ProductDevelopmentChecklistItem',
                'ProductDevelopmentFile'           => 'App\Models\Goods\ProductDevelopmentFile',
                'ProductDevelopmentDesignRound'    => 'App\Models\Goods\ProductDevelopmentDesignRound',
                'ProductDevelopmentDesignSection'  => 'App\Models\Goods\ProductDevelopmentDesignSection',
                'ProductDevelopmentArtwork'        => 'App\Models\Goods\ProductDevelopmentArtwork',
                'ProductDevelopmentComponent'      => 'App\Models\Goods\ProductDevelopmentComponent',
                'ProductDevelopmentSample'         => 'App\Models\Goods\ProductDevelopmentSample',
                'ProductDevelopmentStage'          => 'App\Models\Goods\ProductDevelopmentStage',
                'ProductDevelopmentComment'        => 'App\Models\Goods\ProductDevelopmentComment',
                'TradeUnitTariffCodeOverride'      => 'App\Models\Goods\TradeUnitTariffCodeOverride',


                // Helpers
                'Address'                          => 'App\Models\Helpers\Address',
                'Audit'                            => 'App\Models\Helpers\Audit',
                'Barcode'                          => 'App\Models\Helpers\Barcode',
                'CurrencyExchange'                 => 'App\Models\Helpers\CurrencyExchange',
                'Deployment'                       => 'App\Models\Helpers\Deployment',
                'Fetch'                            => 'App\Models\Transfers\Fetch',
                'FetchRecord'                      => 'App\Models\Transfers\FetchRecord',
                'Feedback'                         => 'App\Models\Helpers\Feedback',
                'Query'                            => 'App\Models\Helpers\Query',
                'SerialReference'                  => 'App\Models\Helpers\SerialReference',
                'Snapshot'                         => 'App\Models\Helpers\Snapshot',
                'Tag'                              => 'App\Models\Helpers\Tag',
                'Ticket'                           => 'App\Models\Helpers\Ticket',
                'TicketComment'                    => 'App\Models\Helpers\TicketComment',
                'TicketProject'                    => 'App\Models\Helpers\TicketProject',
                'TaxNumber'                        => 'App\Models\Helpers\TaxNumber',
                'Upload'                           => 'App\Models\Helpers\Upload',
                'UploadRecord'                     => 'App\Models\Helpers\UploadRecord',
                'Media'                            => 'App\Models\Helpers\Media',

                // Human Resources
                'AttendanceAdjustment'             => 'App\Models\HumanResources\AttendanceAdjustment',
                'JobPosition'                      => 'App\Models\HumanResources\JobPosition',
                'LeaveType'                        => 'App\Models\HumanResources\LeaveType',
                'OvertimeType'                     => 'App\Models\HumanResources\OvertimeType',
                'Employee'                         => 'App\Models\HumanResources\Employee',
                'Workplace'                        => 'App\Models\HumanResources\Workplace',
                'Clocking'                         => 'App\Models\HumanResources\Clocking',
                'ClockingMachine'                  => 'App\Models\HumanResources\ClockingMachine',
                'EmployeeJobPosition'              => 'App\Models\HumanResources\EmployeeJobPosition',
                'TimeTracker'                      => 'App\Models\HumanResources\TimeTracker',
                'Holiday'                          => 'App\Models\HumanResources\Holiday',

                // Inventory
                'PickedBay'                        => 'App\Models\Inventory\PickedBay',
                'PackingBench'                     => 'App\Models\Dispatching\PackingBench',
                'Warehouse'                        => 'App\Models\Inventory\Warehouse',
                'WarehouseArea'                    => 'App\Models\Inventory\WarehouseArea',
                'Location'                         => 'App\Models\Inventory\Location',
                'OrgStock'                         => 'App\Models\Inventory\OrgStock',
                'LocationOrgStock'                 => 'App\Models\Inventory\LocationOrgStock',
                'LostAndFoundStock'                => 'App\Models\Inventory\LostAndFoundStock',
                'OrgStockMovement'                 => 'App\Models\Inventory\OrgStockMovement',
                'OrgStockFamily'                   => 'App\Models\Inventory\OrgStockFamily',

                // Comms
                'DispatchedEmail'                  => 'App\Models\Comms\DispatchedEmail',
                'EmailAddress'                     => 'App\Models\Comms\EmailAddress',
                'EmailTemplate'                    => 'App\Models\Comms\EmailTemplate',
                'EmailTrackingEvent'               => 'App\Models\Comms\EmailTrackingEvent',
                'PostRoom'                         => 'App\Models\Comms\PostRoom',
                'Mailshot'                         => 'App\Models\Comms\Mailshot',
                'HostedVideo'                      => 'App\Models\Helpers\HostedVideo',
                'Outbox'                           => 'App\Models\Comms\Outbox',
                'SenderEmail'                      => 'App\Models\Comms\SenderEmail',
                'SesNotification'                  => 'App\Models\Comms\SesNotification',
                'EmailCopy'                        => 'App\Models\Comms\EmailCopy',
                'Email'                            => 'App\Models\Comms\Email',
                'EmailBulkRun'                     => 'App\Models\Comms\EmailBulkRun',
                'EmailOngoingRun'                  => 'App\Models\Comms\EmailOngoingRun',
                'OutBoxHasSubscriber'              => 'App\Models\Comms\OutBoxHasSubscriber',
                'BackInStockReminderSnapshot'      => 'App\Models\Comms\BackInStockReminderSnapshot',
                'BackInStockReminder'              => 'App\Models\Comms\BackInStockReminder',
                'ChatEmailRecipient'               => 'App\Models\Comms\ChatEmailRecipient',
                'ExternalSubscriberEmailRecipient' => 'App\Models\Comms\ExternalSubscriberEmailRecipient',
                'TestEmailRecipient'               => 'App\Models\Comms\TestEmailRecipient',
                'WhatsappSubscriber'               => 'App\Models\Comms\WhatsappSubscriber',
                'MetaChatSession'                  => 'App\Models\Chat\MetaChatSession',
                'ChatSession'                      => 'App\Models\Chat\ChatSession',
                'SlackChannel'                     => 'App\Models\Chat\SlackChannel',
                'ClaudeRoutine'                    => 'App\Models\Chat\ClaudeRoutine',

                // Catalogue
                'Subscription'                     => 'App\Models\Catalogue\Subscription',
                'Variant'                          => 'App\Models\Catalogue\Variant',
                'PreferredShipping'                => 'App\Models\Catalogue\PreferredShipping',
                'Shop'                             => 'App\Models\Catalogue\Shop',
                'ProductCategory'                  => 'App\Models\Catalogue\ProductCategory',
                'Asset'                            => 'App\Models\Catalogue\Asset',
                'HistoricAsset'                    => 'App\Models\Catalogue\HistoricAsset',
                'Product'                          => 'App\Models\Catalogue\Product',
                'Collection'                       => 'App\Models\Catalogue\Collection',
                'Shipping'                         => 'App\Models\Catalogue\Shipping',
                'Packaging'                        => 'App\Models\Billables\Packaging',
                'Leaflet'                          => 'App\Models\Billables\Leaflet',
                'ModelHasLeaflet'                  => 'App\Models\Billables\ModelHasLeaflet',
                'CustomerHasPackaging'             => 'App\Models\CRM\CustomerHasPackaging',
                'DeliveryNoteLeaflet'              => 'App\Models\Dispatching\DeliveryNoteLeaflet',
                'PalletReturnLeaflet'              => 'App\Models\Fulfilment\PalletReturnLeaflet',

                // Discounts
                'Offer'                            => 'App\Models\Discounts\Offer',
                'OfferCampaign'                    => 'App\Models\Discounts\OfferCampaign',
                'OfferAllowance'                   => 'App\Models\Discounts\OfferAllowance',

                // Notifications
                'FcmToken'                         => 'App\Models\Notifications\FcmToken',

                // Ordering
                'Adjustment'                       => 'App\Models\Ordering\Adjustment',
                'Order'                            => 'App\Models\Ordering\Order',
                'Purge'                            => 'App\Models\Ordering\Purge',
                'SalesChannel'                     => 'App\Models\Ordering\SalesChannel',
                'ShippingZone'                     => 'App\Models\Billables\ShippingZone',
                'ShippingZoneSchema'               => 'App\Models\Billables\ShippingZoneSchema',
                'Transaction'                      => 'App\Models\Ordering\Transaction',
                'ShippingCountry'                  => 'App\Models\Ordering\ShippingCountry',

                // Procurement
                'OrgAgent'                         => 'App\Models\Procurement\OrgAgent',
                'OrgSupplier'                      => 'App\Models\Procurement\OrgSupplier',
                'OrgSupplierProduct'               => 'App\Models\Procurement\OrgSupplierProduct',
                'PurchaseOrder'                    => 'App\Models\Procurement\PurchaseOrder',
                'ProcurementNote'                  => 'App\Models\Procurement\ProcurementNote',
                'AgentWarehouseStock'              => 'App\Models\Procurement\AgentWarehouseStock',
                'AgentGoodsReceipt'                => 'App\Models\Procurement\AgentGoodsReceipt',
                'AgentGoodsReceiptItem'            => 'App\Models\Procurement\AgentGoodsReceiptItem',
                'SupplierAgreedTerm'               => 'App\Models\Procurement\SupplierAgreedTerm',
                'PurchaseOrderTransaction'         => 'App\Models\Procurement\PurchaseOrderTransaction',
                'OrgPartner'                       => 'App\Models\Procurement\OrgPartner',


                // Supply Chain
                'SupplierSubmission'               => 'App\Models\SupplyChain\SupplierSubmission',
                'AgentSupplierPurchaseOrder'       => 'App\Models\SupplyChain\AgentSupplierPurchaseOrder',
                'HistoricSupplierProduct'          => 'App\Models\SupplyChain\HistoricSupplierProduct',
                'SupplierProductTradeUnit'         => 'App\Models\SupplyChain\SupplierProductTradeUnit',
                'SupplierProduct'                  => 'App\Models\SupplyChain\SupplierProduct',
                'SupplierProductPackingSpec'       => 'App\Models\SupplyChain\SupplierProductPackingSpec',
                'Supplier'                         => 'App\Models\SupplyChain\Supplier',
                'SupplierPortalProfile'            => 'App\Models\SupplyChain\SupplierPortalProfile',
                'Agent'                            => 'App\Models\SupplyChain\Agent',
                'AgentPayment'                     => 'App\Models\SupplyChain\AgentPayment',
                'DepositRequest'                   => 'App\Models\SupplyChain\DepositRequest',

                // Sysadmin
                'Admin'                            => 'App\Models\SysAdmin\Admin',
                'Group'                            => 'App\Models\SysAdmin\Group',
                'Guest'                            => 'App\Models\SysAdmin\Guest',
                'Organisation'                     => 'App\Models\SysAdmin\Organisation',
                'UserHasAuthorisedModels'          => 'App\Models\SysAdmin\UserHasAuthorisedModels',
                'User'                             => 'App\Models\SysAdmin\User',
                'Permission'                       => 'App\Models\SysAdmin\Permission',
                'Role'                             => 'App\Models\SysAdmin\Role',

                // Web
                'Redirect'                         => 'App\Models\Web\Redirect',
                'WebLayoutTemplate'                => 'App\Models\Web\WebLayoutTemplate',
                'Website'                          => 'App\Models\Web\Website',
                'Webpage'                          => 'App\Models\Web\Webpage',
                'StaticWebsite'                    => 'App\Models\Web\StaticWebsite',
                'StaticWebpage'                    => 'App\Models\Web\StaticWebpage',
                'StaticWebsiteComponent'           => 'App\Models\Web\StaticWebsiteComponent',
                'SeoContentSuggestion'             => 'App\Models\Web\SeoContentSuggestion',
                'WebBlock'                         => 'App\Models\Web\WebBlock',
                'WebBlockType'                     => 'App\Models\Web\WebBlockType',
                'Banner'                           => 'App\Models\Web\Banner',
                'Announcement'                     => 'App\Models\Web\Announcement',
                'WebsiteDialog'                    => 'App\Models\Web\WebsiteDialog',

                'StaffTask'                        => 'App\Models\Tasks\StaffTask',

                //Production
                'Production'                       => 'App\Models\Production\Production',
                'JobOrder'                         => 'App\Models\Production\JobOrder',
                'RawMaterial'                      => 'App\Models\Production\RawMaterial',
                'ProductionMaterialRequestItem'    => 'App\Models\Production\ProductionMaterialRequestItem',
                'ManufactureTask'                  => 'App\Models\Production\ManufactureTask',
                'ManufactureTaskSession'           => 'App\Models\Production\ManufactureTaskSession',
                'ManufactureBreak'                 => 'App\Models\Production\ManufactureBreak',
                'ManufactureArtisanDay'            => 'App\Models\Production\ManufactureArtisanDay',
                'ArtisanExclusion'                 => 'App\Models\Production\ArtisanExclusion',
                'ManufactureDayPlan'               => 'App\Models\Production\ManufactureDayPlan',
                'ManufactureDayPlanStep'           => 'App\Models\Production\ManufactureDayPlanStep',
                'ManufacturePayrollAdjustment'     => 'App\Models\Production\ManufacturePayrollAdjustment',
                'ManufactureOvertime'              => 'App\Models\Production\ManufactureOvertime',
                'ManufactureToilTaken'             => 'App\Models\Production\ManufactureToilTaken',
                'Artefact'                         => 'App\Models\Production\Artefact',
                'ArtefactDepartment'                   => 'App\Models\Production\ArtefactDepartment',
                'ArtefactFamily'                   => 'App\Models\Production\ArtefactFamily',
                'WorkArea'                         => 'App\Models\Production\WorkArea',

                //Reviews
                'Review'                           => 'App\Models\Reviews\Review',

            ]
        );
    }
}
