<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 26 Nov 2024 21:08:48 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use App\Actions\Comms\SesNotification\ProcessSesNotification;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Comms\Email\ConvertEmailImagesToOriginalFormat;
use App\Actions\Comms\Email\GetEmailWebsiteTheme;
use App\Actions\Comms\Email\UploadImagesToEmail;
use App\Actions\Helpers\Images\GetImgProxyUrl;
use App\Actions\Helpers\Images\ShortenWebsiteImageUrls;
use App\Actions\Comms\ChatEmailRecipient\StoreChatEmailRecipient;
use App\Actions\Comms\DispatchedEmail\HydrateDispatchedEmails;
use App\Actions\Comms\Email\SendResetPasswordEmail;
use App\Actions\Comms\Email\GetEmailSocialIcons;
use App\Actions\Comms\Email\StoreEmail;
use App\Actions\Comms\EmailAddress\StoreEmailAddress;
use App\Actions\Comms\EmailBulkRun\HydrateEmailBulkRuns;
use App\Actions\Comms\EmailBulkRun\StoreEmailBulkRun;
use App\Actions\Comms\EmailCopy\GetEmailCopy;
use App\Actions\Comms\EmailCopy\StoreEmailCopy;
use App\Actions\Comms\EmailCopy\UpdateEmailCopy;
use App\Actions\Comms\EmailDeliveryChannel\EnsureEmailHasUnsubscribeLink;
use App\Actions\Comms\ExternalSubscriberEmailRecipient\StoreExternalSubscriberEmailRecipient;
use App\Actions\Comms\Mailshot\CancelMailshotSchedule;
use App\Actions\Comms\Mailshot\CloneMailshotForSecondWave;
use App\Actions\Comms\Mailshot\DeleteMailshot;
use App\Actions\Comms\Mailshot\DeleteMailshotSecondWave;
use App\Actions\Comms\Mailshot\DeleteMailshotTemplate;
use App\Actions\Comms\Mailshot\Filters\FilterByDepartment;
use App\Actions\Comms\Mailshot\Filters\FilterByFamily;
use App\Actions\Comms\Mailshot\Filters\FilterByFamilyNeverOrdered;
use App\Actions\Comms\Mailshot\Filters\FilterByInterest;
use App\Actions\Comms\Mailshot\Filters\FilterByLocation;
use App\Actions\Comms\Mailshot\Filters\FilterByOrderValue;
use App\Actions\Comms\Mailshot\Filters\FilterByShowroomOrders;
use App\Actions\Comms\Mailshot\Filters\FilterBySubdepartment;
use App\Actions\Comms\Mailshot\Filters\FilterGoldRewardStatus;
use App\Actions\Comms\Mailshot\Filters\FilterOrdersCollection;
use App\Actions\Comms\Mailshot\Filters\FilterOrdersInBasket;
use App\Actions\Comms\Mailshot\Filters\FilterRegisteredNeverOrdered;
use App\Actions\Comms\Mailshot\GetHtmlLayout;
use App\Actions\Comms\Mailshot\GetMailshotMergeContents;
use App\Actions\Comms\Mailshot\GetMailshotMergeTags;
use App\Actions\Comms\Mailshot\GetMailshotRecipientsQueryBuilder;
use App\Actions\Comms\Mailshot\GetMailshotTemplate;
use App\Actions\Comms\Mailshot\GetProspectMailshotMergeTags;
use App\Actions\Comms\Mailshot\HydrateMailshots;
use App\Actions\Comms\Mailshot\MailshotHasUnsubscribeLink;
use App\Actions\Comms\Mailshot\PrepareMailshotRecipients;
use App\Actions\Comms\Mailshot\PrepareMailshotSecondWaveRecipients;
use App\Actions\Comms\Mailshot\PrepareNewsletterRecipients;
use App\Actions\Comms\EmailDeliveryChannel\SendEmailDeliveryChannel;
use App\Actions\Comms\Mailshot\ProcessSendMailshot;
use App\Actions\Comms\Mailshot\PublishMailShot;
use App\Actions\Comms\Mailshot\PublishMailShotSecondWave;
use App\Actions\Comms\Mailshot\ResumeMailshot;
use App\Actions\Comms\Mailshot\RunMailshotScheduled;
use App\Actions\Comms\Mailshot\RunMailshotSecondWave;
use App\Actions\Comms\Mailshot\RunMailshotTrackingUpdates;
use App\Actions\Comms\Mailshot\RunNewsletterScheduled;
use App\Actions\Comms\Mailshot\SendMailShot;
use App\Actions\Comms\Mailshot\RunMailshotAbTestVariants;
use App\Actions\Comms\Mailshot\SendMailshotAbTestWinner;
use App\Actions\Comms\Mailshot\SetMailshotAbTest;
use App\Actions\Comms\Mailshot\PrepareMailshotAbTestRecipients;
use App\Actions\Comms\Mailshot\PrepareMailshotAbTestWinnerRecipients;
use App\Actions\Comms\Mailshot\UI\GetMailshotAbTest;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Validation\ValidationException;
use App\Actions\Comms\Mailshot\SetMailshotAsReady;
use App\Actions\Comms\Mailshot\SetMailshotAsScheduled;
use App\Actions\Comms\Mailshot\SetMailshotSecondWaveStatus;
use App\Actions\Comms\Mailshot\StopMailshot;
use App\Actions\Comms\Mailshot\StoreMailshot;
use App\Actions\Comms\Mailshot\ConvertMailshotToBlog;
use App\Actions\Comms\Mailshot\StoreMailshotAsNewTemplate;
use App\Actions\Comms\Mailshot\StoreMailshotRecipient;
use App\Actions\Comms\Mailshot\StoreMailshotTemplate;
use App\Actions\Comms\Mailshot\UI\GetMailshotShowcase;
use App\Actions\Comms\Mailshot\UI\ShowMailshot;
use App\Actions\Comms\Mailshot\UI\IndexMailshotFromOtherStoreTemplates;
use App\Actions\Comms\Mailshot\UI\IndexPreviousMailshotTemplates;
use App\Actions\Comms\Mailshot\UpdateMailshot;
use App\Actions\Comms\Mailshot\UpdateMailshotRecipientFilter;
use App\Actions\Comms\Mailshot\UpdateMailshotRecipientsStoredAt;
use App\Actions\Comms\Mailshot\UpdateMailshotSecondWave;
use App\Actions\Comms\Mailshot\UpdateMailshotSentState;
use App\Actions\Comms\Mailshot\UpdateMailshotTemplate;
use App\Actions\Comms\Mailshot\UpdateWorkshopMailShot;
use App\Actions\Comms\MailshotRecipient\UI\IndexMailshotRecipients;
use App\Actions\CRM\Customer\GetCustomersQueryByRecipe;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Comms\OrgPostRoom\StoreOrgPostRoom;
use App\Actions\Comms\OrgPostRoom\UpdateOrgPostRoom;
use App\Actions\Comms\Outbox\HydrateOutbox;
use App\Actions\Comms\Outbox\PublishOutbox;
use App\Actions\Comms\Outbox\StoreOutbox;
use App\Actions\Comms\Outbox\UpdateOutbox;
use App\Actions\Comms\OutboxHasSubscribers\DeleteOutboxHasSubscriber;
use App\Actions\Comms\OutboxHasSubscribers\StoreOutboxHasSubscriber;
use App\Actions\Comms\OutboxHasSubscribers\UpdateOutboxHasSubscriber;
use App\Actions\Comms\PostRoom\UpdatePostRoom;
use App\Actions\Comms\TestEmailRecipient\StoreTestEmailRecipient;
use App\Actions\CRM\WebUser\StoreWebUser;
use App\Actions\SysAdmin\Group\Seeders\SeedEmailSocialIcons;
use App\Actions\Maintenance\Comms\RepairEmailSocialIcons;
use App\Actions\SysAdmin\Group\UpdateGroupSettings;
use App\Actions\Web\Website\StoreWebsite;
use App\Enums\Comms\Email\EmailBuilderEnum;
use App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum;
use App\Enums\Comms\EmailDeliveryChannel\EmailDeliveryChannelStateEnum;
use App\Enums\Comms\EmailTrackingEvent\EmailTrackingEventTypeEnum;
use App\Enums\Comms\EmailTemplate\EmailTemplateBuilderEnum;
use App\Enums\Comms\EmailTemplate\EmailTemplateStateEnum;
use App\Enums\Comms\Mailshot\MailshotAbTestWinningMetricEnum;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Enums\Comms\Mailshot\MailshotTypeEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Enums\Comms\Outbox\OutboxTypeEnum;
use App\Enums\Comms\PostRoom\PostRoomCodeEnum;
use App\Enums\Comms\WhatsappCampaign\WhatsappCampaignStateEnum;
use App\Enums\Comms\WhatsappCampaign\WhatsappCampaignTypeEnum;
use App\Enums\Helpers\Snapshot\SnapshotStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\ChatEmailRecipient;
use App\Actions\Comms\Ses\SendSesEmail;
use App\Actions\Comms\Traits\WithSendBulkEmails;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\Email;
use App\Models\Comms\EmailAddress;
use App\Models\Comms\EmailBulkRun;
use App\Models\Comms\EmailCopy;
use App\Models\Comms\EmailOngoingRun;
use App\Models\Comms\EmailTemplate;
use App\Models\Helpers\Media;
use App\Models\Comms\ExternalSubscriberEmailRecipient;
use App\Models\Comms\Mailshot;
use App\Models\Comms\MailshotRecipient;
use App\Models\Comms\OutBoxHasSubscriber;
use App\Models\Comms\Outbox;
use App\Models\Comms\TestEmailRecipient;
use App\Models\Comms\WhatsappCampaign;
use App\Actions\Comms\WhatsappCampaign\RunWhatsappCampaignScheduled;
use App\Actions\Comms\WhatsappCampaign\UpdateWhatsappCampaignSentState;
use App\Actions\Comms\WhatsappCampaign\SendWhatsappDeliveryChannel;
use App\Enums\Comms\WhatsappDeliveryChannel\WhatsappDeliveryChannelStateEnum;
use App\Models\Comms\WhatsappDeliveryChannel;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use App\Models\CRM\Customer;
use App\Models\CRM\WebUser;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Helpers\Snapshot;
use App\Models\Web\Website;
use Config;
use Illuminate\Support\Facades\DB;
use App\Models\Helpers\Address;
use App\Actions\Ordering\Order\StoreOrder;
use App\Http\Resources\CRM\CustomerResource;
use App\Actions\CRM\CustomerComms\UpdateCustomerComms;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Lorisleiva\Actions\Decorators\JobDecorator;
use App\Actions\Comms\BackInStockReminder\UpdateBackInStockReminderSnapshot;
use App\Actions\Comms\Outbox\BackInStockNotification\BulkDeleteBackInStockReminder;
use App\Actions\Comms\Outbox\BackInStockNotification\BulkUpdateBackInStockReminderSnapshot;
use App\Actions\Comms\Outbox\BackInStockNotification\ProcessBackInStockPerOutbox;
use App\Actions\Comms\Outbox\BackInStockNotification\ProcessBackInStockRecipient;
use App\Actions\Comms\Outbox\BackInStockNotification\RunBackInStockEmailBulkRuns;
use App\Actions\Comms\Outbox\CreditBalanceNotification\ProcessCreditBalanceNotification;
use App\Actions\Comms\Outbox\Hydrators\OutboxHydrateTimeSeriesNumberRecords;
use App\Actions\Comms\Outbox\LowStockInBasket\ProcessBasketLowStockRecipients;
use App\Actions\Comms\Outbox\AbandonedCart\ProcessAbandonedCartReminderPerOutbox;
use App\Actions\Comms\Outbox\AbandonedCart\ProcessAbandonedCartReminderRecipients;
use App\Actions\Comms\Outbox\LowStockInBasket\ProcessLowStockInBasketPerOutbox;
use App\Actions\Comms\Outbox\LowStockInBasket\RunBasketLowStockEmailBulkRuns;
use App\Actions\Comms\Outbox\OutOfStockInOrder\ProcessOutOfStockInOrderPerOutbox;
use App\Actions\Comms\Outbox\OutOfStockInOrder\ProcessOutOfStockInOrderRecipients;
use App\Actions\Comms\Outbox\OutOfStockInOrder\RunOutOfStockInOrderEmailBulkRuns;
use App\Actions\Comms\Outbox\PriceChangeNotification\ProcessPriceChangePerOutbox;
use App\Actions\Comms\Outbox\PriceChangeNotification\ProcessPriceChangeRecipients;
use App\Actions\Comms\Outbox\PriceChangeNotification\RunPriceChangeNotificationEmailBulkRuns;
use App\Actions\Comms\Outbox\ProcessOutboxTimeSeriesRecords;
use App\Actions\Comms\Outbox\RedoOutboxTimeSeries;
use App\Actions\Accounting\Invoice\RedoDailyInvoiceTimeSeries;
use App\Actions\Comms\EmailBulkRun\UI\IndexOutboxEmailBulkRuns;
use App\Actions\Comms\Outbox\ReviewReminder\ProcessReviewReminderPerOutbox;
use App\Actions\Comms\Outbox\ReviewReminder\ProcessReviewReminderRecipients;
use App\Actions\Comms\Outbox\ReviewReminder\RunReviewReminderEmailBulkRuns;
use App\Actions\Comms\Outbox\StoreWorkshopOutboxTemplate;
use App\Actions\Comms\Outbox\UI\GetOutboxMergeTagByOutbox;
use App\Actions\Comms\Outbox\UI\GetOutboxShowcase;
use App\Actions\Comms\Outbox\UpdateWorkshopOutbox;
use App\Actions\Comms\OutboxHasSubscribers\Json\GetOutboxUsers;
use App\Actions\Comms\OutboxHasSubscribers\StoreManyOutboxHasSubscriber;
use App\Enums\Comms\Outbox\OutboxCodeEnum as OutboxCode;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Comms\BackInStockReminder;
use App\Models\Comms\BackInStockReminderSnapshot;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

beforeAll(function () {
    loadDBWithShop();
});


beforeEach(
    /**
     * @throws \Throwable
     */
    function () {
        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createShop();
        $this->customer = createCustomer($this->shop);
        $this->group    = $this->organisation->group;

        Config::set(
            'inertia.pages.paths',
            [resource_path('js/Pages/Grp')]
        );
        actingAs($this->user);
    }
);

test('post rooms seeded correctly', function () {
    $postRooms = $this->group->postRooms;
    expect($postRooms->count())->toBe(count(PostRoomCodeEnum::cases()))
        ->and($this->group->commsStats->number_post_rooms)->toBe(count(PostRoomCodeEnum::cases()));
});

test('run seed post rooms command', function () {
    $this->artisan('group:seed_post_rooms '.$this->group->slug)->assertExitCode(0);
    expect($this->group->commsStats->number_post_rooms)->toBe(count(PostRoomCodeEnum::cases()));
});

test('seed organisation outboxes customers command', function () {
    $this->artisan('org:seed_outboxes '.$this->organisation->slug)->assertExitCode(0);
    $this->artisan('org:seed_outboxes')->assertExitCode(0);
    expect($this->group->commsStats->number_outboxes)->toBe($this->group->outboxes()->count())
        ->and($this->organisation->commsStats->number_outboxes)->toBe($this->organisation->outboxes()->count())
        ->and($this->organisation->commsStats->number_outboxes_type_test)->toBe($this->organisation->outboxes()->where('type', OutboxTypeEnum::TEST)->count())
        ->and($this->organisation->commsStats->number_outboxes_state_active)->toBe($this->organisation->outboxes()->where('state', OutboxStateEnum::ACTIVE)->count());
});

test(
    'outbox seeded when shop created',
    function () {
        $shop = StoreShop::make()->action($this->organisation, Shop::factory()->definition());
        expect($shop->group->commsStats->number_outboxes)->toBe($shop->group->outboxes()->count())
            ->and($shop->organisation->commsStats->number_outboxes)->toBe($shop->organisation->outboxes()->count())
            ->and($shop->commsStats->number_outboxes)->toBe($shop->outboxes()->count())
            ->and($shop->outboxes()->where('code', OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER)->exists())->toBeFalse();

        return $shop;
    }
);

test('seed shop outboxes by command', function (Shop $shop) {
    $this->artisan('shop:seed_outboxes')->assertExitCode(0);
    expect($shop->group->commsStats->number_outboxes)->toBe($shop->group->outboxes()->count());
})->depends('outbox seeded when shop created');

test('outbox seeded when website created', function (Shop $shop) {


    $website = StoreWebsite::make()->action(
        $shop,
        Website::factory()->definition()
    );

    expect($website->group->commsStats->number_outboxes)->toBe($website->group->outboxes()->count())
        ->and($website->organisation->commsStats->number_outboxes)->toBe($website->organisation->outboxes()->count())
        ->and($website->shop->commsStats->number_outboxes)->toBe($website->shop->outboxes()->count());

    /** @var Outbox $outbox */
    $forgotPasswordOutbox = $website->shop->outboxes()->where('code', 'password_reminder')->first();

    expect($forgotPasswordOutbox)->toBeInstanceOf(Outbox::class);

    $forgotPasswordEmailOngoingRun = $forgotPasswordOutbox->emailOngoingRun;
    expect($forgotPasswordEmailOngoingRun)->toBeInstanceOf(EmailOngoingRun::class)
        ->and($forgotPasswordEmailOngoingRun->email)->toBeInstanceOf(Email::class)
        ->and($forgotPasswordOutbox->refresh()->state)->toBe(OutboxStateEnum::IN_PROCESS);


    $email = $forgotPasswordEmailOngoingRun->email;

    expect($email->unpublishedSnapshot)->toBeInstanceOf(Snapshot::class)
        ->and($email->liveSnapshot)->toBeInstanceOf(Snapshot::class)
        ->and($email->liveSnapshot->compiled_layout)->toBeNull();


    return $website;
})->depends('outbox seeded when shop created');


test('seed websites outboxes by command', function (Website $website) {
    $this->artisan('website:seed_outboxes '.$website->slug)->assertExitCode(0);
    $this->artisan('website:seed_outboxes')->assertExitCode(0);
    expect($website->group->commsStats->number_outboxes)->toBe($website->group->outboxes()->count());
})->depends('outbox seeded when website created');


test(
    'outbox seeded when fulfilment created',
    function () {
        $fulfilment = createFulfilment($this->organisation);
        expect($fulfilment->group->commsStats->number_outboxes)->toBe($fulfilment->group->outboxes()->count())
            ->and($fulfilment->organisation->commsStats->number_outboxes)->toBe($fulfilment->organisation->outboxes()->count())
            ->and($fulfilment->shop->commsStats->number_outboxes)->toBe($fulfilment->shop->outboxes()->count())
            ->and($fulfilment->shop->outboxes()->where('code', OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER)->exists())->toBeTrue();

        return $fulfilment;
    }
);

test('seed fulfilments outboxes by command', function (Fulfilment $fulfilment) {
    $this->artisan('fulfilment:seed_outboxes '.$fulfilment->slug)->assertExitCode(0);
    $this->artisan('fulfilment:seed_outboxes')->assertExitCode(0);
    expect($fulfilment->group->commsStats->number_outboxes)->toBe($fulfilment->group->outboxes()->count());
})->depends('outbox seeded when fulfilment created');


test(
    'create mailshot',
    function (Shop $shop) {
        /** @var Outbox $outbox */
        $outbox = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();

        $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
        $this->assertModelExists($mailshot);

        return $mailshot;
    }
)->depends('outbox seeded when shop created');

test('update mailshot', function ($mailshot) {
    $mailshot = UpdateMailshot::make()->action($mailshot, Mailshot::factory()->definition());
    $this->assertModelExists($mailshot);

    return $mailshot;
})->depends('create mailshot');


test('test post room hydrator', function ($shop) {
    $postRoom = $this->group->postRooms()->first();

    $orgPostRoom = StoreOrgPostRoom::make()->action(
        $postRoom,
        $shop->organisation,
        []
    );
    $outbox      = StoreOutbox::make()->action(
        $orgPostRoom,
        $shop,
        [
            'code'  => OutboxCodeEnum::INVITE,
            'type'  => OutboxTypeEnum::NEWSLETTER,
            'name'  => 'Test',
            'state' => OutboxStateEnum::ACTIVE
        ]
    );

    expect($outbox)->toBeInstanceOf(Outbox::class)
        ->and($outbox->postRoom->stats->number_outboxes)->toBe(1)
        ->and($outbox->postRoom->stats->number_outboxes_type_newsletter)->toBe(1);

    return $outbox;
})->depends('outbox seeded when shop created');




test('test send email reset password', function () {
    StoreWebsite::make()->action($this->shop, [
        'code'   => 'test1',
        'name'   => 'Test Website',
        'domain' => 'https://test.com',
    ]);

    $webUser = StoreWebUser::make()->action($this->customer, WebUser::factory()->definition());

    /** @var Outbox $outbox */
    $outbox = $webUser->shop->outboxes()->where('code', 'password_reminder')->first();

    $outbox = PublishOutbox::make()->action(
        $outbox,
        [
        'comment' => 'comment',
        'layout' => '{}',
        'compiled_layout' => '<div>test</div>',
    ]
    );

    expect($outbox->state)->toBe(OutboxStateEnum::ACTIVE)
        ->and($outbox->emailOngoingRun)->toBeInstanceOf(EmailOngoingRun::class)
        ->and($outbox->emailOngoingRun->email)->toBeInstanceOf(Email::class)
        ->and($outbox->emailOngoingRun->email->liveSnapshot)->toBeInstanceOf(Snapshot::class)
        ->and($outbox->emailOngoingRun->email->liveSnapshot->compiled_layout)->toBe('<div>test</div>');

    $dispatchedEmail = SendResetPasswordEmail::run($webUser, [
        'url' => 'https://test.com'
    ]);

    expect($dispatchedEmail)->toBeInstanceOf(DispatchedEmail::class);


    return $this->customer;
})->depends('outbox seeded when shop created');

test('UI comms dashboard', function () {
    $response = $this->get(route('grp.org.shops.show.dashboard.comms.dashboard', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/CommsDashboard')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Comms dashboard')
                    ->etc()
            )
            ->has('tabs')
            ->has('breadcrumbs', 3);
    });
});

test('UI index mail outboxes', function () {
    $response = $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.index', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Outboxes')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Outboxes')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 4);
    });
});

test('UI show mail outboxes', function () {
    $outbox   = $this->shop->outboxes()->first();
    $response = $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.show', [$this->organisation->slug, $this->shop->slug, $outbox]));

    $response->assertInertia(function (AssertableInertia $page) use ($outbox) {
        $page
            ->component('Comms/Outbox')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $outbox->name)
                    ->etc()
            )
            ->has('tabs')
            ->has('breadcrumbs', 5);
    });
});

test('UI Index Org Post Rooms', function () {
    $response = $this->get(route('grp.org.shops.show.dashboard.comms.post-rooms.index', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/OrgPostRooms')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Post Room')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 4);
    });
});

test('UI Show Org Post Rooms', function () {
    $orgPostRoom = $this->organisation->orgPostRooms()->first();
    $response    = $this->get(route('grp.org.shops.show.dashboard.comms.post-rooms.show', [$this->organisation->slug, $this->shop->slug, $orgPostRoom->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($orgPostRoom) {
        $page
            ->component('Comms/PostRoom')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $orgPostRoom->name)
                    ->etc()
            )
            ->has('navigation')
            ->has('data')
            ->has('breadcrumbs', 5);
    });
});

test('UI Index MMarketing Mailshots', function () {
    $response = $this->get(route('grp.org.shops.show.marketing.mailshots.index', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Mailshots')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Mailshots')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index Newsletter Mailshots', function () {
    $response = $this->get(route('grp.org.shops.show.marketing.newsletters.index', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Mailshots')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Newsletters')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index PostRoom Overview', function () {
    $response = $this->get(route('grp.overview.comms-marketing.post-rooms.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/PostRooms')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Post Room')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index Outboxes Overview', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.overview.comms-marketing.outboxes.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Outboxes')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Outboxes')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index Newsletter Overview', function () {
    $response = $this->get(route('grp.overview.comms-marketing.newsletters.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Mailshots')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Newsletters')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index Marketing Mailshots Overview', function () {
    $response = $this->get(route('grp.overview.comms-marketing.marketing-mailshots.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Mailshots')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Marketing mailshots')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index Invite Marketing Overview', function () {
    $response = $this->get(route('grp.overview.comms-marketing.invite-mailshots.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Mailshots')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invite mailshots')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index Abandoned Cart Mailshots Overview', function () {
    $response = $this->get(route('grp.overview.comms-marketing.abandoned-cart-mailshots.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Mailshots')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Abandoned cart mailshots')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index Email Bulk Runs Overview', function () {
    $response = $this->get(route('grp.overview.comms-marketing.email-bulk-runs.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Mailshots')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Email Bulk Runs')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index Email Addresses Overview', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.overview.comms-marketing.email-addresses.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/EmailAddresses')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Email Addresses')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});




test('UI edit outbox in fulfilment', function () {
    $fulfilment = Fulfilment::first();
    if (!$fulfilment) {
        $fulfilment = createFulfilment($this->organisation);
    }
    $postRoom = $this->group->postRooms()->first();

    $orgPostRoom = StoreOrgPostRoom::make()->action(
        $postRoom,
        $fulfilment->organisation,
        []
    );

    $outbox = StoreOutbox::make()->action(
        $orgPostRoom,
        $fulfilment,
        [
            'code'  => OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER,
            'type'  => OutboxTypeEnum::USER_NOTIFICATION,
            'state' => OutboxStateEnum::ACTIVE,
            'name'  => 'test sender',
        ]
    );

    $response = $this->get(route('grp.org.fulfilments.show.operations.comms.outboxes.edit', [
        $this->organisation,
        $fulfilment->slug,
        $outbox->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has(
                'formData',
                fn (AssertableInertia $page) => $page
                    ->where('args.updateRoute.name', 'grp.models.fulfilment.outboxes.update')
                    ->etc()
            )
            ->has('breadcrumbs', 4);
    });
});

test('one-click create mailshot redirects to recipients', function () {
    $outbox = $this->shop->outboxes()->where('outboxes.code', OutboxCodeEnum::MARKETING)->first();

    $response = $this->post(route('grp.models.outbox.mailshot.store', [$outbox->id]));

    $mailshot = Mailshot::where('outbox_id', $outbox->id)->latest('id')->first();
    expect($mailshot)->not->toBeNull()
        ->and($mailshot->type)->toBe(MailshotTypeEnum::MARKETING)
        ->and($mailshot->subject)->not->toBeEmpty()
        ->and($mailshot->recipients_recipe)->toBe(['all_customers' => ['value' => true]]);

    $response->assertRedirect(route('grp.org.shops.show.marketing.mailshots.recipients', [
        $this->organisation->slug,
        $this->shop->slug,
        $mailshot->slug
    ]));
});

test('one-click create prospect mailshot redirects to recipients', function () {
    $response = $this->post(route('grp.models.shop.prospect.mailshot.store', [$this->shop->id]));

    $outbox   = $this->shop->outboxes()->where('outboxes.code', OutboxCodeEnum::INVITE)->first();
    $mailshot = Mailshot::where('outbox_id', $outbox->id)->latest('id')->first();
    expect($mailshot)->not->toBeNull()
        ->and($mailshot->type)->toBe(MailshotTypeEnum::INVITE)
        ->and($mailshot->subject)->not->toBeEmpty()
        ->and($mailshot->recipients_recipe)->toBe(['all_prospects' => ['value' => true]]);

    $response->assertRedirect(route('grp.org.shops.show.crm.prospects.mailshots.recipients', [
        $this->organisation->slug,
        $this->shop->slug,
        $mailshot->slug
    ]));
});

test('UI edit mailshot', function (Mailshot $mailShot) {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.shops.show.marketing.mailshots.edit', [
        $this->organisation,
        $this->shop,
        $mailShot->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('formData')
            ->has('breadcrumbs');
    });
})->depends('update mailshot');

test('seed email social icons stores each icon once in our own media', function () {
    $this->artisan('group:seed_email_social_icons')->assertSuccessful();

    $socialIcons = GetEmailSocialIcons::run($this->group);

    expect($socialIcons)->toHaveCount(count(glob(resource_path('art/email_social_icons/*/*.png'))))
        ->and($socialIcons['circle-color/facebook'])->toBeString()->not->toContain('getbee.io')
        ->and(SeedEmailSocialIcons::run($this->group))->toBe(0);
});

test('repair email social icons swaps only beefree social icons for our seeded icons', function (Mailshot $mailShot) {
    SeedEmailSocialIcons::run($this->group);
    $beefreeIcon   = 'https://app-rsrc.getbee.io/public/resources/social-networks-icon-sets/circle-color/facebook@2x.png';
    $unknownIcon   = 'https://app-rsrc.getbee.io/public/resources/social-networks-icon-sets/circle-white/facebook@2x.png';
    $externalImage = 'https://example.com/banner.jpg';

    $email = StoreEmail::make()->action($mailShot, null, [
        'subject'               => 'Social icons repair',
        'body'                  => 'Social icons repair',
        'layout'                => [
            'icons'  => [
                ['image' => ['src' => $beefreeIcon]],
                ['image' => ['src' => $unknownIcon]],
            ],
            'banner' => ['src' => $externalImage],
        ],
        'compiled_layout'       => "<img src=\"$beefreeIcon\"><img src=\"$externalImage\">",
        'state'                 => 'active',
        'builder'               => EmailBuilderEnum::BEEFREE,
        'snapshot_state'        => SnapshotStateEnum::LIVE,
        'snapshot_recyclable'   => true,
        'snapshot_first_commit' => true,
    ], strict: false);
    $mailShot->update(['email_id' => $email->id]);

    $result = RepairEmailSocialIcons::run($email->liveSnapshot);

    $ownIcon  = GetEmailSocialIcons::run($this->group)['circle-color/facebook'];
    $snapshot = $email->refresh()->liveSnapshot;
    expect($result['replaced'])->toBe(1)
        ->and($result['missing'])->toBe([$unknownIcon])
        ->and($snapshot->layout['icons'][0])->toMatchArray(['image' => ['src' => $ownIcon], 'iconSet' => 'circle-color', 'name' => 'facebook'])
        ->and($snapshot->layout['icons'][1]['image']['src'])->toBe($unknownIcon)
        ->and($snapshot->layout['banner']['src'])->toBe($externalImage)
        ->and($snapshot->compiled_layout)->toBe("<img src=\"$ownIcon\"><img src=\"$externalImage\">");

    $this->artisan('repair:email-social-icons')->assertSuccessful();
})->depends('update mailshot');

test('repair email social icons swaps old beefree twitter icons for our own x icons', function (Mailshot $mailShot) {
    SeedEmailSocialIcons::run($this->group);
    $twitterIcon = 'https://app-rsrc.getbee.io/public/resources/social-networks-icon-sets/circle-color/twitter@2x.png';

    $email = StoreEmail::make()->action($mailShot, null, [
        'subject'               => 'Twitter icon repair',
        'body'                  => 'Twitter icon repair',
        'layout'                => ['icons' => [['image' => ['src' => $twitterIcon]]]],
        'compiled_layout'       => "<img src=\"$twitterIcon\">",
        'state'                 => 'active',
        'builder'               => EmailBuilderEnum::BEEFREE,
        'snapshot_state'        => SnapshotStateEnum::LIVE,
        'snapshot_recyclable'   => true,
        'snapshot_first_commit' => true,
    ], strict: false);

    $result = RepairEmailSocialIcons::run($email->liveSnapshot);

    $ownIcon  = GetEmailSocialIcons::run($this->group)['circle-color/x'];
    $snapshot = $email->refresh()->liveSnapshot;
    expect($result)->toBe(['replaced' => 1, 'missing' => []])
        ->and($snapshot->layout['icons'][0])->toMatchArray(['image' => ['src' => $ownIcon], 'iconSet' => 'circle-color', 'name' => 'x'])
        ->and($snapshot->compiled_layout)->toBe("<img src=\"$ownIcon\">");
})->depends('update mailshot');

test('repair email social icons command repairs only the emails of the given shop', function (Mailshot $mailShot) {
    SeedEmailSocialIcons::run($this->group);
    $beefreeIcon = 'https://app-rsrc.getbee.io/public/resources/social-networks-icon-sets/circle-color/facebook@2x.png';
    $ownIcon     = GetEmailSocialIcons::run($this->group)['circle-color/facebook'];

    $email = StoreEmail::make()->action($mailShot, null, [
        'subject'               => 'Social icons repair by shop',
        'body'                  => 'Social icons repair by shop',
        'layout'                => ['icons' => [['image' => ['src' => $beefreeIcon]]]],
        'compiled_layout'       => "<img src=\"$beefreeIcon\">",
        'state'                 => 'active',
        'builder'               => EmailBuilderEnum::BEEFREE,
        'snapshot_state'        => SnapshotStateEnum::LIVE,
        'snapshot_recyclable'   => true,
        'snapshot_first_commit' => true,
    ], strict: false);

    $shop = $mailShot->shop;
    expect($email->shop_id)->toBe($shop->id);

    $this->artisan('repair:email-social-icons', ['shop' => 'no-such-shop-slug'])->assertFailed();
    expect($email->refresh()->liveSnapshot->layout['icons'][0]['image']['src'])->toBe($beefreeIcon);

    $email->updateQuietly(['shop_id' => null]);
    $this->artisan('repair:email-social-icons', ['shop' => $shop->slug])->assertSuccessful();
    expect($email->refresh()->liveSnapshot->layout['icons'][0]['image']['src'])->toBe($beefreeIcon);

    $email->updateQuietly(['shop_id' => $shop->id]);
    $this->artisan('repair:email-social-icons', ['shop' => $shop->slug])->assertSuccessful();
    expect($email->refresh()->liveSnapshot->layout['icons'][0]['image']['src'])->toBe($ownIcon);
})->depends('update mailshot');

test('UI show mailshot in workshop', function (Mailshot $mailShot) {
    $this->withoutExceptionHandling();
    UpdateGroupSettings::make()->action($this->group, [
        'client_id'     => 'xxx',
        'client_secret' => 'xxx',
        'grant_type'    => 'whatever'
    ]);
    $email = StoreEmail::make()->action($mailShot, null, [
        'subject'               => 'Reset Password',
        'body'                  => 'Reset Password',
        'layout'                => ['body' => 'Reset Password'],
        'compiled_layout'       => 'xxx',
        'state'                 => 'active',
        'builder'               => EmailBuilderEnum::BEEFREE,
        'snapshot_state'        => SnapshotStateEnum::LIVE,
        'snapshot_recyclable'   => true,
        'snapshot_first_commit' => true,
    ], strict: false);


    $mailShot->update([
        'email_id' => $email->id
    ]);

    $response = $this->get(route('grp.org.shops.show.marketing.mailshots.workshop', [
        $this->organisation,
        $this->shop,
        $mailShot->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) use ($mailShot) {
        $page
            ->component('Org/Web/Workshop/Mailshot/MailshotWorkshop')
            ->has('title')
            ->has('pageHead', fn (AssertableInertia $page) => $page->where('title', $mailShot->subject)->etc())
            ->has('snapshot')
            ->has('builder')
            ->has('imagesUploadRoute')
            ->has('socialIcons')
            ->where('can_edit', true)
            ->has('openTemplateSelector')
            ->has('updateRoute')
            ->has('loadRoute')
            ->has('publishRoute')
            ->has('breadcrumbs');
    });
})->depends('update mailshot');

test('upload images to email from workshop', function (Mailshot $mailShot) {
    $email = StoreEmail::make()->action($mailShot, null, [
        'subject'               => 'Upload test',
        'body'                  => 'Upload test',
        'layout'                => ['body' => 'Upload test'],
        'compiled_layout'       => 'xxx',
        'state'                 => 'active',
        'builder'               => EmailBuilderEnum::BEEFREE,
        'snapshot_state'        => SnapshotStateEnum::LIVE,
        'snapshot_recyclable'   => true,
        'snapshot_first_commit' => true,
    ], strict: false);

    $uploadRoute = route('grp.models.email.images.store', ['email' => $email->id]);

    $response = postJson($uploadRoute, [
        'images' => [UploadedFile::fake()->image('hero.png', 20, 20)],
    ])->assertSuccessful();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.source.original'))->toBeString()->not->toBeEmpty()
        ->and($email->shop->images()->wherePivot('scope', 'email')->count())->toBe(1);

    $gifResponse = postJson($uploadRoute, [
        'images' => [UploadedFile::fake()->image('banner.gif', 20, 20)],
    ])->assertSuccessful();

    expect($gifResponse->json('data.0.mime_type'))->toBe('image/gif')
        ->and($gifResponse->json('data.0.source.original'))->toBeString()->not->toBeEmpty();

    postJson($uploadRoute, [
        'images' => [UploadedFile::fake()->create('brochure.pdf', 10, 'application/pdf')],
    ])->assertUnprocessable();

    postJson($uploadRoute, [
        'images' => [UploadedFile::fake()->image('hero.webp', 20, 20)],
    ])->assertUnprocessable();

    $animatedGif = function (int $frames): UploadedFile {
        $header = 'GIF89a'.pack('vv', 1080, 1080)."\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF";
        $frame  = "\x00\x21\xF9\x04\x00\x03\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01";

        return UploadedFile::fake()->createWithContent("spin-$frames.gif", $header.substr(str_repeat($frame, $frames), 1)."\x00\x3B");
    };
    postJson($uploadRoute, ['images' => [$animatedGif(86)]])->assertUnprocessable()->assertJsonValidationErrors([
        'images.0' => 'Animated GIF spin-86.gif is too heavy to be shown: it has 86 frames of 1080 x 1080 pixels, and at that size the most is 85.',
    ]);
    postJson($uploadRoute, ['images' => [$animatedGif(85)]])->assertSuccessful()->assertJsonCount(1, 'data');
})->depends('update mailshot');

test('mailshot hydrate', function (Mailshot $mailShot) {
    HydrateMailshots::run($mailShot);
    $this->artisan('hydrate:mailshots --slugs '.$mailShot->slug)->assertExitCode(0);
    expect($mailShot->stats->number_dispatched_emails)->toBe(0);
})->depends('update mailshot');

test('dispatched emails hydrate', function () {
    $dispatchedEmail = DispatchedEmail::first();
    HydrateDispatchedEmails::run($dispatchedEmail);
    $this->artisan('hydrate:dispatched_emails --ids '.$dispatchedEmail->id)->assertExitCode(0);
});

test('outbox hydrate', function () {
    $outbox = Outbox::first();
    HydrateOutbox::run($outbox);
    $this->artisan('hydrate:outboxes --slugs '.$outbox->slug)->assertExitCode(0);
});

test('email bulk runs', function () {
    $emailBulkRun = EmailBulkRun::first();
    if (!$emailBulkRun) {
        $outbox       = createOutboxDirectly($this->shop, OutboxCode::PRICE_CHANGE_NOTIFICATION);
        $emailBulkRun = StoreEmailBulkRun::make()->action($outbox->emailOngoingRun, [
            'subject' => 'Bulk run hydrate',
            'state'   => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING,
        ], strict: false);
    }
    HydrateEmailBulkRuns::run($emailBulkRun);
    $this->artisan('hydrate:email_bulk_runs --ids '.$emailBulkRun->id)->assertExitCode(0);
});

test('comms hydrator', function () {
    $this->artisan('hydrate -s comms')->assertExitCode(0);
});

test('store email address', function () {
    $emailAddress = StoreEmailAddress::run($this->group, 'someone@example.com');
    $this->assertModelExists($emailAddress);
    expect($emailAddress)->toBeInstanceOf(EmailAddress::class)
        ->and($emailAddress->email)->toBe('someone@example.com');

    $sameEmailAddress = StoreEmailAddress::run($this->group, 'someone@example.com');
    expect($sameEmailAddress->id)->toBe($emailAddress->id);
});

test('update post room', function () {
    $postRoom = $this->group->postRooms()->where('code', PostRoomCodeEnum::TEST)->first();

    $postRoom = UpdatePostRoom::make()->action($postRoom, [
        'name' => 'Updated post room',
    ]);
    expect($postRoom->name)->toBe('Updated post room');
});

test('update org post room', function (Shop $shop) {
    $postRoom    = $this->group->postRooms()->first();
    $orgPostRoom = StoreOrgPostRoom::make()->action($postRoom, $shop->organisation, []);

    $orgPostRoom = UpdateOrgPostRoom::make()->action($orgPostRoom, [
        'name' => 'Updated org post room',
    ]);
    expect($orgPostRoom->name)->toBe('Updated org post room');
})->depends('outbox seeded when shop created');

test('store outbox has subscriber', function (Outbox $outbox) {
    $outboxHasSubscriber = StoreOutboxHasSubscriber::make()->action($outbox, [
        'external_email' => 'subscriber@example.com',
    ], strict: false);

    $this->assertModelExists($outboxHasSubscriber);
    expect($outboxHasSubscriber->external_email)->toBe('subscriber@example.com');

    return $outboxHasSubscriber;
})->depends('test post room hydrator');

test('update outbox has subscriber', function (OutBoxHasSubscriber $outboxHasSubscriber) {
    $outboxHasSubscriber = UpdateOutboxHasSubscriber::make()->action($outboxHasSubscriber, [
        'source_id'       => 'external-source-1',
        'external_email'  => 'updated-subscriber@example.com',
    ], strict: false);

    expect($outboxHasSubscriber->source_id)->toBe('external-source-1')
        ->and($outboxHasSubscriber->external_email)->toBe('updated-subscriber@example.com');

    return $outboxHasSubscriber;
})->depends('store outbox has subscriber');

test('delete outbox has subscriber', function (OutBoxHasSubscriber $outboxHasSubscriber) {
    $id = $outboxHasSubscriber->id;
    DeleteOutboxHasSubscriber::make()->handle($outboxHasSubscriber);

    $this->assertModelMissing($outboxHasSubscriber);
    expect(OutBoxHasSubscriber::find($id))->toBeNull();
})->depends('update outbox has subscriber');

test('store test email recipient', function () {
    $testEmailRecipient = StoreTestEmailRecipient::make()->action($this->shop, [
        'name'  => 'Test Recipient',
        'email' => 'test-recipient@example.com',
    ]);

    $this->assertModelExists($testEmailRecipient);
    expect($testEmailRecipient)->toBeInstanceOf(TestEmailRecipient::class)
        ->and($testEmailRecipient->email)->toBe('test-recipient@example.com');
});

test('store chat email recipient', function () {
    $chatEmailRecipient = StoreChatEmailRecipient::make()->action($this->shop, [
        'name'  => 'Chat Recipient',
        'email' => 'chat-recipient@example.com',
    ]);

    $this->assertModelExists($chatEmailRecipient);
    expect($chatEmailRecipient)->toBeInstanceOf(ChatEmailRecipient::class)
        ->and($chatEmailRecipient->email)->toBe('chat-recipient@example.com');
});

test('store external subscriber email recipient', function () {
    $externalSubscriberEmailRecipient = StoreExternalSubscriberEmailRecipient::make()->action($this->group, [
        'name'  => 'External Subscriber',
        'email' => 'external-subscriber@example.com',
    ]);

    $this->assertModelExists($externalSubscriberEmailRecipient);
    expect($externalSubscriberEmailRecipient)->toBeInstanceOf(ExternalSubscriberEmailRecipient::class)
        ->and($externalSubscriberEmailRecipient->email)->toBe('external-subscriber@example.com');
});

test('ensure email has unsubscribe link adds link when missing', function () {
    $html = EnsureEmailHasUnsubscribeLink::run('<html><body>hello</body></html>');
    expect($html)->toContain('unsubscribe_fallback');
});

test('ensure email has unsubscribe link leaves existing link untouched', function () {
    $html = '<html><body>hello {{unsubscribe}}</body></html>';
    expect(EnsureEmailHasUnsubscribeLink::run($html))->toBe($html);
});

test('ensure email has unsubscribe link accepts the workshop unsubscribe url tag', function () {
    $html = '<html><body><a ses:no-track href="[Unsubscribe Url]" style="color:#fff">Unsubscribe</a></body></html>';
    expect(EnsureEmailHasUnsubscribeLink::run($html))->toBe($html);
});

test('ses notification finds the dispatched email by its ses id, falling back to the legacy lookup table', function () {
    $outbox       = $this->shop->outboxes()->first();
    $withSesId    = $outbox->dispatchedEmails()->create(['data' => [], 'ses_id' => 'ses-direct-'.uniqid()]);
    $legacyLinked = $outbox->dispatchedEmails()->create(['data' => []]);
    DB::table('ses_dispatched_emails')->insert([
        'dispatched_email_id' => $legacyLinked->id,
        'ses_id'              => $legacySesId = 'ses-legacy-'.uniqid(),
        'send_at'             => now(),
    ]);

    $processSesNotification = ProcessSesNotification::make();

    expect($processSesNotification->getDispatchedEmail($withSesId->ses_id)?->id)->toBe($withSesId->id)
        ->and($processSesNotification->getDispatchedEmail($legacySesId)?->id)->toBe($legacyLinked->id)
        ->and($processSesNotification->getDispatchedEmail('ses-unknown-'.uniqid()))->toBeNull();
});

test('store email copy', function () {
    $outbox          = $this->shop->outboxes()->first();
    $dispatchedEmail = $outbox->dispatchedEmails()->create([
        'data' => [],
    ]);

    $emailCopy = StoreEmailCopy::make()->action($dispatchedEmail, [
        'subject' => 'Test subject',
        'body'    => 'Test body',
    ]);

    $this->assertModelExists($emailCopy);
    expect($emailCopy->subject)->toBe('Test subject')
        ->and($emailCopy->is_body_encoded)->toBeTrue();

    return $emailCopy;
});

test('update email copy', function (EmailCopy $emailCopy) {
    $emailCopy = UpdateEmailCopy::make()->action($emailCopy, [
        'subject' => 'Updated subject',
    ], strict: false);

    expect($emailCopy->subject)->toBe('Updated subject');

    return $emailCopy;
})->depends('store email copy');

test('get email copy', function (EmailCopy $emailCopy) {
    $data = GetEmailCopy::run($emailCopy->dispatchedEmail);

    expect($data)->toBeArray()
        ->and($data['subject'])->toBe('Updated subject')
        ->and($data['body_preview'])->toBe('Test body');
})->depends('update email copy');

test('cancel mailshot schedule', function (Mailshot $mailshot) {
    $mailshot->update([
        'state'        => MailshotStateEnum::SCHEDULED,
        'scheduled_at' => now()->addDay(),
    ]);

    $mailshot = CancelMailshotSchedule::make()->handle($mailshot);
    expect($mailshot->state)->toBe(MailshotStateEnum::READY)
        ->and($mailshot->scheduled_at)->toBeNull();
})->depends('update mailshot');

test('stop and resume mailshot', function (Mailshot $mailshot) {
    $mailshot->update(['state' => MailshotStateEnum::SENDING]);

    $mailshot = StopMailshot::make()->handle($mailshot, []);
    expect($mailshot->state)->toBe(MailshotStateEnum::STOPPED);

    $mailshot = ResumeMailshot::make()->handle($mailshot, []);
    expect($mailshot->state)->toBe(MailshotStateEnum::SENDING);
})->depends('update mailshot');

test('delete mailshot', function (Shop $shop) {
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());

    $deleted = DeleteMailshot::run($mailshot);

    expect($deleted)->toBeTrue();
    $this->assertSoftDeleted($mailshot);
})->depends('outbox seeded when shop created');

function createMailshotWithPublishedEmail(Shop $shop, Mailshot $mailshot): Mailshot
{
    UpdateGroupSettings::make()->action($shop->organisation->group, [
        'client_id'     => 'xxx',
        'client_secret' => 'xxx',
        'grant_type'    => 'whatever'
    ]);

    PublishMailShot::make()->action($mailshot, [
        'layout'          => ['body' => 'Body'],
        'compiled_layout' => '<div>{{unsubscribe}}</div>',
    ]);

    return $mailshot->refresh();
}

test('create mailshot with recipe for filters', function (Shop $shop) {
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'recipients_recipe' => ['all_customers' => ['value' => true]]]
    ));

    $mailshot = createMailshotWithPublishedEmail($shop, $mailshot);

    $this->assertModelExists($mailshot);

    return $mailshot;
})->depends('outbox seeded when shop created');

test('get mailshot recipients query builder returns null without recipe', function (Mailshot $mailshot) {
    $mailshot->update(['recipients_recipe' => []]);
    $mailshot->refresh();

    expect(GetMailshotRecipientsQueryBuilder::make()->handle($mailshot))->toBeNull();
})->depends('create mailshot with recipe for filters');

test('get mailshot recipients query builder returns builder with recipe', function (Mailshot $mailshot) {
    $mailshot->update(['recipients_recipe' => ['all_customers' => ['value' => true]]]);
    $mailshot->refresh();

    $queryBuilder = GetMailshotRecipientsQueryBuilder::make()->handle($mailshot);

    expect($queryBuilder)->toBeInstanceOf(\Illuminate\Database\Query\Builder::class);
})->depends('create mailshot with recipe for filters');

test('filter by registered never ordered excludes customers with orders', function (Shop $shop) {
    $subscribedCustomer = StoreCustomer::make()->action($shop, array_merge(Customer::factory()->definition(), ['email' => 'never-ordered@example.com']));
    $subscribedCustomer->comms()->update(['is_subscribed_to_marketing' => true]);

    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id)->whereNull('customers.deleted_at');

    $filtered = (new FilterRegisteredNeverOrdered())->apply(clone $baseQuery, [
        'registered_never_ordered' => ['value' => true],
    ]);

    expect($filtered->pluck('customers.id'))->toContain($subscribedCustomer->id);

    $untouched = (new FilterRegisteredNeverOrdered())->apply(clone $baseQuery, []);
    expect($untouched->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter by family never ordered returns query unchanged when empty', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterByFamilyNeverOrdered())->apply(clone $baseQuery, []);

    expect($filtered->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter by family never ordered narrows by family id', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterByFamilyNeverOrdered())->apply(clone $baseQuery, [
        'by_family_never_ordered' => ['value' => [999999]],
    ]);

    expect($filtered->toSql())->toContain('invoice_transactions');
})->depends('outbox seeded when shop created');

test('filter gold reward status filters by last invoiced at', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $goldQuery = (new FilterGoldRewardStatus())->apply(clone $baseQuery, ['gold_reward_status' => ['value' => 'gold']]);
    expect($goldQuery->toSql())->toContain('last_invoiced_at');

    $nonGoldQuery = (new FilterGoldRewardStatus())->apply(clone $baseQuery, ['gold_reward_status' => ['value' => 'non_gold']]);
    expect($nonGoldQuery->toSql())->toContain('last_invoiced_at');

    $noFilterQuery = (new FilterGoldRewardStatus())->apply(clone $baseQuery, []);
    expect($noFilterQuery->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter orders in basket adds exists clause when active', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterOrdersInBasket())->apply(clone $baseQuery, [
        'orders_in_basket' => [
            'value' => [
                'date_range'    => ['2024-01-01', '2024-12-31'],
                'amount_range'  => ['min' => 10, 'max' => 100],
            ],
        ],
    ]);

    expect($filtered->toSql())->toContain('exists');

    $untouched = (new FilterOrdersInBasket())->apply(clone $baseQuery, ['orders_in_basket' => ['value' => false]]);
    expect($untouched->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter by order value adds amount range clause', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterByOrderValue())->apply(clone $baseQuery, [
        'by_order_value' => ['value' => ['amount_range' => ['min' => 5, 'max' => 50]]],
    ]);
    expect($filtered->toSql())->toContain('"orders"."net_amount"')->toContain('"orders"."state"');

    $noRange = (new FilterByOrderValue())->apply(clone $baseQuery, ['by_order_value' => ['value' => ['amount_range' => []]]]);
    expect($noRange->count())->toBe($baseQuery->count());

    $inactive = (new FilterByOrderValue())->apply(clone $baseQuery, []);
    expect($inactive->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter by subdepartment adds behavior clauses', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterBySubdepartment())->apply(clone $baseQuery, [
        'by_subdepartment' => ['value' => ['ids' => [1, 2], 'behaviors' => ['purchased', 'in_basket']]],
    ]);
    expect($filtered->toSql())->toContain('sub_department_id');

    $missingBehaviors = (new FilterBySubdepartment())->apply(clone $baseQuery, [
        'by_subdepartment' => ['value' => ['ids' => [1, 2], 'behaviors' => []]],
    ]);
    expect($missingBehaviors->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter by department applies and-logic single behavior fallback', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterByDepartment())->apply(clone $baseQuery, [
        'by_departments' => ['value' => ['ids' => [1], 'behaviors' => ['purchased', 'basket_not_purchased'], 'combine_logic' => false]],
    ]);
    expect($filtered->toSql())->toContain('department_id');
})->depends('outbox seeded when shop created');

test('filter by showroom orders adds exists clause when active', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterByShowroomOrders())->apply(clone $baseQuery, ['by_showroom_orders' => ['value' => true]]);
    expect($filtered->toSql())->toContain('number_orders_sales_channel_type_showroom');

    $untouched = (new FilterByShowroomOrders())->apply(clone $baseQuery, []);
    expect($untouched->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter by interest narrows by tag ids', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterByInterest())->apply(clone $baseQuery, ['by_interest' => ['value' => ['ids' => [5, 6]]]]);
    expect($filtered->toSql())->toContain('model_has_tags');

    $untouched = (new FilterByInterest())->apply(clone $baseQuery, []);
    expect($untouched->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter orders collection adds exists clause when active', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterOrdersCollection())->apply(clone $baseQuery, ['orders_collection' => ['value' => true]]);
    expect($filtered->toSql())->toContain('number_orders_handing_type_collection');

    $untouched = (new FilterOrdersCollection())->apply(clone $baseQuery, []);
    expect($untouched->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter by family narrows by behaviors', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterByFamily())->apply(clone $baseQuery, [
        'by_family' => ['value' => ['ids' => [1], 'behaviors' => ['purchased', 'favourited', 'basket_not_purchased']]],
    ]);
    expect($filtered->toSql())->toContain('favourites');

    $missing = (new FilterByFamily())->apply(clone $baseQuery, ['by_family' => ['value' => ['ids' => [], 'behaviors' => []]]]);
    expect($missing->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('filter by location narrows by country and postal code', function (Shop $shop) {
    $baseQuery = DB::table('customers')->where('customers.shop_id', $shop->id);

    $filtered = (new FilterByLocation())->apply(clone $baseQuery, [
        'by_location' => ['value' => ['mode' => 'direct', 'country_ids' => [1], 'postal_codes' => ['AB1 2CD']]],
    ]);
    expect($filtered->toSql())->toContain('addresses');

    $untouched = (new FilterByLocation())->apply(clone $baseQuery, []);
    expect($untouched->count())->toBe($baseQuery->count());
})->depends('outbox seeded when shop created');

test('get customers query by recipe applies marketing consent gate', function (Shop $shop) {
    $query = GetCustomersQueryByRecipe::make()->handle($shop->id, ['all_customers' => ['value' => true]]);

    expect($query->toSql())->toContain('customer_comms')
        ->and($query->toSql())->toContain('is_subscribed_to_marketing');

    $noShopQuery = GetCustomersQueryByRecipe::make()->handle(null, []);
    expect($noShopQuery->count())->toBe(0);
})->depends('outbox seeded when shop created');

test('store mailshot recipient', function (Mailshot $mailshot) {
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
        $mailshot,
        $this->customer,
        ['email_address' => 'store-recipient@example.com']
    );
    $channel = \App\Actions\Comms\EmailDeliveryChannel\StoreEmailDeliveryChannel::run($mailshot, [
        'state' => \App\Enums\Comms\EmailDeliveryChannel\EmailDeliveryChannelStateEnum::IN_PROCESS->value,
    ]);

    $recipient = StoreMailshotRecipient::make()->handle($mailshot, [
        'dispatched_email_id' => $dispatchedEmail->id,
        'recipient_type'      => 'Customer',
        'recipient_id'        => $this->customer->id,
        'recipient_name'      => $this->customer->name,
        'channel'             => $channel->id,
    ]);

    $this->assertModelExists($recipient);
    expect($recipient)->toBeInstanceOf(MailshotRecipient::class);

    return $recipient;
})->depends('create mailshot with recipe for filters');

test('get html layout returns live snapshot compiled layout', function (Mailshot $mailshot) {
    $html = GetHtmlLayout::make()->handle($mailshot);

    expect($html)->toBe('<div>{{unsubscribe}}</div>');
})->depends('create mailshot with recipe for filters');

test('mailshot has unsubscribe link detects tag', function (Mailshot $mailshot) {
    expect(MailshotHasUnsubscribeLink::run($mailshot))->toBeTrue();
})->depends('create mailshot with recipe for filters');

test('get mailshot merge tags', function () {
    expect(GetMailshotMergeTags::run())->toBeArray();
});

test('get mailshot merge contents', function () {
    expect(GetMailshotMergeContents::run())->toBeArray();
});

test('get prospect mailshot merge tags', function () {
    expect(GetProspectMailshotMergeTags::run())->toBeArray();
});

test('get mailshot template returns mailshot', function (Mailshot $mailshot) {
    expect(GetMailshotTemplate::make()->handle($mailshot))->toBe($mailshot);
})->depends('create mailshot with recipe for filters');

test('get mailshot showcase', function (Mailshot $mailshot) {
    $showcase = GetMailshotShowcase::run($mailshot);

    expect($showcase)->toBeArray()
        ->and($showcase)->toHaveKey('compiled_layout_size');
})->depends('create mailshot with recipe for filters');

test('publish mailshot', function (Mailshot $mailshot) {
    $mailshot = PublishMailShot::make()->action($mailshot, [
        'layout'          => ['body' => 'Published'],
        'compiled_layout' => '<div>{{unsubscribe}}</div>',
        'comment'         => 'go live',
    ]);

    expect($mailshot->ready_at)->not->toBeNull()
        ->and($mailshot->outbox->refresh()->state)->toBe(OutboxStateEnum::ACTIVE);

    return $mailshot;
})->depends('create mailshot with recipe for filters');

test('update workshop mailshot updates unpublished snapshot', function (Mailshot $mailshot) {
    $mailshot = UpdateWorkshopMailShot::make()->handle($mailshot, [
        'layout' => ['body' => 'Draft content'],
    ]);

    expect($mailshot->email->refresh()->unpublishedSnapshot->layout)->toBe(['body' => 'Draft content']);
})->depends('publish mailshot');

test('while Vimeo videos are switched off the mailshot workshop refuses a new Vimeo video but saves our own', function (Mailshot $mailshot) {
    \App\Actions\SysAdmin\Group\UpdateGroupSettings::make()->action($mailshot->group, ['allow_vimeo_videos' => false]);
    $route = route('grp.models.shop.mailshot.workshop.update', [$mailshot->shop_id, $mailshot->id]);

    $this->patch($route, ['layout' => ['video' => ['src' => 'https://vimeo.com/444555666']]])
        ->assertSessionHasErrors(['layout' => 'Vimeo videos are no longer used. Upload the video instead.']);
    $this->patch($route, ['layout' => ['video' => ['src' => 'https://v.awreels.com/v/'.md5('mailshot').'.mp4']]])->assertSessionHasNoErrors();

    expect(data_get($mailshot->email->refresh()->unpublishedSnapshot->layout, 'video.src'))->toBe('https://v.awreels.com/v/'.md5('mailshot').'.mp4');
})->depends('publish mailshot');

test('set mailshot second wave status creates clone', function (Mailshot $mailshot) {
    $mailshot = SetMailshotSecondWaveStatus::make()->handle($mailshot, ['status' => true]);

    expect($mailshot->is_second_wave_enabled)->toBeTrue()
        ->and($mailshot->secondWave)->toBeInstanceOf(Mailshot::class)
        ->and($mailshot->secondWave->is_second_wave)->toBeTrue();

    return $mailshot;
})->depends('publish mailshot');

test('update mailshot second wave', function (Mailshot $mailshot) {
    $secondWave = UpdateMailshotSecondWave::make()->handle($mailshot, [
        'subject'          => 'Second wave subject',
        'send_delay_hours' => 4,
    ]);

    expect($secondWave->subject)->toBe('Second wave subject')
        ->and($secondWave->send_delay_hours)->toBe(4)
        ->and($secondWave->email->subject)->toBe('Second wave subject');
})->depends('set mailshot second wave status creates clone');

test('publish mailshot second wave', function (Mailshot $mailshot) {
    $secondWave = PublishMailShotSecondWave::make()->action($mailshot->secondWave, [
        'layout'          => ['body' => 'Second wave live'],
        'compiled_layout' => '<div>{{unsubscribe}}</div>',
    ]);

    expect($secondWave->ready_at)->not->toBeNull();
})->depends('set mailshot second wave status creates clone');

test('clone mailshot for second wave directly', function (Mailshot $mailshot) {
    $mailshot->secondWave?->stats()->delete();
    $mailshot->secondWave?->forceDelete();
    $mailshot->refresh();

    $secondWave = CloneMailshotForSecondWave::make()->action($mailshot);

    expect($secondWave->parent_mailshot_id)->toBe($mailshot->id)
        ->and($secondWave->is_second_wave)->toBeTrue()
        ->and($secondWave->subject)->toBe($mailshot->subject.' (2nd)');

    return $secondWave;
})->depends('publish mailshot');

test('delete mailshot second wave', function (Mailshot $secondWave) {
    $result = DeleteMailshotSecondWave::make()->handle($secondWave);

    expect($result)->toBeTrue();
    $this->assertSoftDeleted($secondWave);
})->depends('clone mailshot for second wave directly');

test('update mailshot recipient filter propagates to second wave', function (Mailshot $mailshot) {
    $mailshot->refresh();
    if (!$mailshot->secondWave) {
        CloneMailshotForSecondWave::make()->action($mailshot);
        $mailshot->refresh();
    }

    $mailshot = UpdateMailshotRecipientFilter::make()->handle($mailshot, [
        'recipients_recipe' => ['all_customers' => ['value' => true]],
    ]);

    expect($mailshot->recipients_recipe)->toBe(['all_customers' => ['value' => true]])
        ->and($mailshot->secondWave->refresh()->recipients_recipe)->toBe(['all_customers' => ['value' => true]]);
})->depends('publish mailshot');

test('update mailshot recipients stored at marks stored when counts match', function (Mailshot $mailshot) {
    $mailshot->update(['recipients_stored_at' => null, 'recipients_count' => $mailshot->recipients()->count()]);
    $mailshot->refresh();

    $result = UpdateMailshotRecipientsStoredAt::run($mailshot);

    expect($result)->toBeTrue()
        ->and($mailshot->refresh()->recipients_stored_at)->not->toBeNull();
})->depends('create mailshot with recipe for filters');

test('update mailshot recipients stored at marks mailshot without recipients as sent', function (Mailshot $mailshot) {
    $emptyMailshot                       = $mailshot->replicate();
    $emptyMailshot->state                = MailshotStateEnum::SENDING;
    $emptyMailshot->recipients_count     = 0;
    $emptyMailshot->recipients_stored_at = null;
    $emptyMailshot->sent_at              = null;
    $emptyMailshot->save();

    UpdateMailshotRecipientsStoredAt::run($emptyMailshot);

    $emptyMailshot->refresh();
    expect($emptyMailshot->state)->toBe(MailshotStateEnum::SENT)
        ->and($emptyMailshot->sent_at)->not->toBeNull();
})->depends('create mailshot with recipe for filters');

test('update mailshot recipients stored at is no-op when counts differ', function (Mailshot $mailshot) {
    $mailshot->update(['recipients_stored_at' => null, 'recipients_count' => 5]);
    $mailshot->refresh();

    $result = UpdateMailshotRecipientsStoredAt::run($mailshot);

    expect($result)->toBeFalse()
        ->and($mailshot->refresh()->recipients_stored_at)->toBeNull();
})->depends('create mailshot with recipe for filters');

test('update mailshot sent state reports processing when recipients not stored', function (Mailshot $mailshot) {
    $mailshot->update(['recipients_stored_at' => null]);

    $result = UpdateMailshotSentState::run($mailshot);

    expect($result['msg'])->toBe('emails still processing');
})->depends('create mailshot with recipe for filters');

test('update mailshot sent state reports no channels found', function (Mailshot $mailshot) {
    $mailshot->update(['recipients_stored_at' => now()]);
    $mailshot->channels()->delete();

    $result = UpdateMailshotSentState::run($mailshot);

    expect($result['error'])->toBeTrue()
        ->and($result['msg'])->toBe('no channels found');
})->depends('create mailshot with recipe for filters');

test('update mailshot sent state marks sent when all channels sent', function (Mailshot $mailshot) {
    $mailshot->update(['recipients_stored_at' => now()]);
    $mailshot->channels()->delete();
    $mailshot->channels()->create([
        'state'         => EmailDeliveryChannelStateEnum::SENT,
        'sent_at'       => now(),
        'number_emails' => 1,
    ]);

    $result = UpdateMailshotSentState::run($mailshot);

    expect($result['msg'])->toBe('mailshot sent')
        ->and($mailshot->refresh()->state)->toBe(MailshotStateEnum::SENT);
})->depends('create mailshot with recipe for filters');

test('process send mailshot creates recipient and dispatched email', function (Mailshot $mailshot) {
    $mailshot->recipients()->delete();

    ProcessSendMailshot::make()->handle($mailshot->id, [$this->customer->id]);

    expect($mailshot->recipients()->count())->toBe(1)
        ->and($mailshot->channels()->count())->toBeGreaterThan(0);
})->depends('create mailshot with recipe for filters');

test('process send mailshot sends second wave on low priority ses queue', function (Mailshot $mailshot) {
    Queue::fake();

    $secondWave                 = $mailshot->replicate();
    $secondWave->is_second_wave = true;
    $secondWave->save();

    ProcessSendMailshot::make()->handle($mailshot->id, [$this->customer->id]);
    ProcessSendMailshot::make()->handle($secondWave->id, [$this->customer->id]);

    $sendQueues = Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === SendEmailDeliveryChannel::class)
        ->map(fn ($job) => $job->queue)
        ->sort()
        ->values()
        ->all();

    expect($sendQueues)->toBe(['ses-low', 'ses-send']);
})->depends('create mailshot with recipe for filters');

test('process send mailshot is no-op for missing mailshot', function () {
    ProcessSendMailshot::make()->handle(null, [1]);
    ProcessSendMailshot::make()->handle(999999999, [1]);
    expect(true)->toBeTrue();
});

test('send mailshot dispatches recipients preparation for marketing type', function (Shop $shop) {
    Queue::fake();

    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'state' => MailshotStateEnum::READY]
    ), strict: false);

    $mailshot = SendMailShot::make()->handle($mailshot);

    expect($mailshot->state)->toBe(MailshotStateEnum::SENDING)
        ->and($mailshot->start_sending_at)->not->toBeNull();

    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotRecipients::class);
})->depends('outbox seeded when shop created');

test('send mailshot aborts on second wave', function (Mailshot $mailshot) {
    $mailshot->update(['is_second_wave' => true, 'state' => MailshotStateEnum::READY]);

    expect(fn () => SendMailShot::make()->handle($mailshot))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
})->depends('create mailshot with recipe for filters');

test('send mailshot returns unchanged when not ready', function (Mailshot $mailshot) {
    $mailshot->update(['is_second_wave' => false, 'state' => MailshotStateEnum::IN_PROCESS]);

    $result = SendMailShot::make()->handle($mailshot);

    expect($result->state)->toBe(MailshotStateEnum::IN_PROCESS);
})->depends('create mailshot with recipe for filters');

test('run mailshot scheduled dispatches recipients preparation', function (Shop $shop) {
    Queue::fake();

    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'state' => MailshotStateEnum::SCHEDULED, 'scheduled_at' => now()->subMinute()]
    ), strict: false);

    RunMailshotScheduled::run();

    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotRecipients::class);
    expect($mailshot->refresh()->state)->toBe(MailshotStateEnum::SENDING);
})->depends('outbox seeded when shop created');

test('run newsletter scheduled dispatches recipients preparation', function (Shop $shop) {
    Queue::fake();

    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::NEWSLETTER)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::NEWSLETTER, 'state' => MailshotStateEnum::SCHEDULED, 'scheduled_at' => now()->subMinute()]
    ), strict: false);

    RunNewsletterScheduled::run();

    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareNewsletterRecipients::class);
    expect($mailshot->refresh()->state)->toBe(MailshotStateEnum::SENDING);
})->depends('outbox seeded when shop created');

test('run mailshot second wave dispatches second wave recipients preparation', function (Mailshot $mailshot) {
    Queue::fake();

    $mailshot->refresh();
    if (!$mailshot->secondWave) {
        CloneMailshotForSecondWave::make()->action($mailshot);
        $mailshot->refresh();
    }

    $mailshot->update([
        'state'                   => MailshotStateEnum::SENT,
        'is_second_wave_enabled'  => true,
        'sent_at'                 => now()->subHours(2),
        'send_delay_hours'        => 1,
    ]);

    $secondWave = $mailshot->secondWave;
    $secondWave->update([
        'state'            => MailshotStateEnum::READY,
        'send_delay_hours' => 1,
    ]);

    RunMailshotSecondWave::run();

    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotSecondWaveRecipients::class);
})->depends('publish mailshot');

test('prepare mailshot recipients dispatches process send mailshot for valid emails', function (Shop $shop) {
    Queue::fake();

    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'recipients_recipe' => ['all_customers' => ['value' => true]]]
    ));

    $subscribed = StoreCustomer::make()->action($shop, array_merge(Customer::factory()->definition(), ['email' => 'prepare-recipients@example.com']));
    $subscribed->comms()->update(['is_subscribed_to_marketing' => true]);

    PrepareMailshotRecipients::make()->handle($mailshot);

    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessSendMailshot::class);
    expect($mailshot->refresh()->recipients_prepared_at)->not->toBeNull();
})->depends('outbox seeded when shop created');

test('prepare mailshot recipients deletes disabled second wave', function (Mailshot $mailshot) {
    $mailshot->refresh();
    if (!$mailshot->secondWave) {
        CloneMailshotForSecondWave::make()->action($mailshot);
        $mailshot->refresh();
    }
    $mailshot->update(['is_second_wave_enabled' => false, 'recipients_recipe' => ['all_customers' => ['value' => true]]]);

    PrepareMailshotRecipients::make()->handle($mailshot);

    $this->assertSoftDeleted($mailshot->secondWave()->withTrashed()->first());
})->depends('publish mailshot');

test('prepare newsletter recipients dispatches process send mailshot for subscribed customers', function (Shop $shop) {
    Queue::fake();

    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::NEWSLETTER)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::NEWSLETTER]
    ));

    $subscribed = StoreCustomer::make()->action($shop, array_merge(Customer::factory()->definition(), ['email' => 'newsletter-recipient@example.com']));
    $subscribed->comms()->update(['is_subscribed_to_newsletter' => true]);

    PrepareNewsletterRecipients::make()->handle($mailshot);

    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessSendMailshot::class);
    expect($mailshot->refresh()->recipients_prepared_at)->not->toBeNull();
})->depends('outbox seeded when shop created');

test('UI show newsletter estimates its subscribed recipients', function (Shop $shop) {
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::NEWSLETTER)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::NEWSLETTER]
    ));

    $subscribed = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $subscribed->comms()->update(['is_subscribed_to_newsletter' => true]);

    $expected = PrepareNewsletterRecipients::make()->audienceQuery($mailshot)->count('customers.id');

    $this->get(route('grp.org.shops.show.marketing.newsletters.show', [$shop->organisation, $shop, $mailshot->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('estimatedRecipients', $expected));

    expect($expected)->toBeGreaterThan(0);
})->depends('outbox seeded when shop created');

test('UI show newsletter in process has a workshop button in the page head', function (Shop $shop) {
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::NEWSLETTER)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::NEWSLETTER]
    ));

    expect($mailshot->state)->toBe(MailshotStateEnum::IN_PROCESS);

    $this->get(route('grp.org.shops.show.marketing.newsletters.show', [$shop->organisation, $shop, $mailshot->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('pageHead.actions', function ($actions) use ($shop, $mailshot) {
            $workshopAction = collect($actions)->firstWhere('key', 'workshop');

            return $workshopAction !== null
                && $workshopAction['route']['name'] === 'grp.org.shops.show.marketing.newsletters.workshop'
                && $workshopAction['route']['parameters'] === [
                    'organisation' => $shop->organisation->slug,
                    'shop'         => $shop->slug,
                    'mailshot'     => $mailshot->slug,
                ];
        }));
})->depends('outbox seeded when shop created');

test('prepare mailshot second wave recipients skips when no parent', function (Mailshot $mailshot) {
    $orphan = $mailshot->replicate();
    $orphan->parent_mailshot_id     = null;
    $orphan->is_second_wave         = true;
    $orphan->recipients_prepared_at = null;
    $orphan->save();

    PrepareMailshotSecondWaveRecipients::make()->handle($orphan);

    expect($orphan->refresh()->recipients_prepared_at)->toBeNull();
})->depends('create mailshot with recipe for filters');

test('run mailshot tracking updates dispatches hydrator for active mailshots', function (Mailshot $mailshot) {
    Queue::fake();
    $mailshot->shop->update(['is_aiku' => true, 'state' => \App\Enums\Catalogue\Shop\ShopStateEnum::OPEN]);

    $mailshot->update([
        'state'   => MailshotStateEnum::SENDING,
        'sent_at' => null,
        'start_sending_at' => now(),
        'data'    => [],
    ]);

    RunMailshotTrackingUpdates::run($mailshot->shop->organisation->slug, $mailshot->shop->slug);

    Queue::assertPushed(\App\Jobs\BoundedUniqueJobDecorator::class, fn ($job) => $job->displayName() === \App\Actions\Comms\Mailshot\Hydrators\MailshotHydrateDispatchedEmails::class);
})->depends('create mailshot with recipe for filters');

test('cancel mailshot schedule is no-op when not scheduled', function (Mailshot $mailshot) {
    $mailshot->update(['state' => MailshotStateEnum::IN_PROCESS]);

    $result = CancelMailshotSchedule::make()->handle($mailshot);

    expect($result->state)->toBe(MailshotStateEnum::IN_PROCESS);
})->depends('create mailshot with recipe for filters');

test('set mailshot as scheduled', function (Mailshot $mailshot) {
    $mailshot->update(['state' => MailshotStateEnum::IN_PROCESS, 'is_second_wave' => false]);

    $mailshot = SetMailshotAsScheduled::make()->handle($mailshot, [
        'scheduled_at' => now()->addDay(),
    ]);

    expect($mailshot->state)->toBe(MailshotStateEnum::SCHEDULED)
        ->and($mailshot->ready_at)->not->toBeNull();
})->depends('create mailshot with recipe for filters');

test('set mailshot as scheduled rejects a date that is not in the future', function (Mailshot $mailshot) {
    $mailshot->update(['state' => MailshotStateEnum::READY, 'is_second_wave' => false, 'scheduled_at' => null]);

    foreach ([now(), now()->subMinute()] as $notInTheFuture) {
        expect(fn () => SetMailshotAsScheduled::make()->action($mailshot, ['scheduled_at' => $notInTheFuture]))
            ->toThrow(ValidationException::class);
    }

    expect($mailshot->refresh()->state)->toBe(MailshotStateEnum::READY)
        ->and($mailshot->scheduled_at)->toBeNull();
})->depends('create mailshot with recipe for filters');

test('set mailshot as scheduled throws for second wave', function (Mailshot $mailshot) {
    $mailshot->update(['is_second_wave' => true]);

    expect(fn () => SetMailshotAsScheduled::make()->handle($mailshot, ['scheduled_at' => now()->addDay()]))
        ->toThrow(\Exception::class, 'Action not available for second wave or A/B test version B mailshot');

    $mailshot->update(['is_second_wave' => false]);
})->depends('create mailshot with recipe for filters');

test('set mailshot as ready', function (Mailshot $mailshot) {
    $mailshot->update(['state' => MailshotStateEnum::IN_PROCESS]);

    $mailshot = SetMailshotAsReady::make()->handle($mailshot, []);

    expect($mailshot->state)->toBe(MailshotStateEnum::READY)
        ->and($mailshot->ready_at)->not->toBeNull();
})->depends('create mailshot with recipe for filters');

test('mailshot with default subject cannot be sent or scheduled', function (Mailshot $mailshot) {
    $mailshot->update([
        'is_second_wave' => false,
        'state'          => MailshotStateEnum::READY,
        'subject'        => 'Mailshot '.$mailshot->created_at->format('j M Y'),
    ]);

    expect($mailshot->hasDefaultSubject())->toBeTrue()
        ->and(fn () => SendMailShot::make()->handle($mailshot))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => SetMailshotAsScheduled::make()->handle($mailshot, ['scheduled_at' => now()->addDay()]))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($mailshot->fresh()->state)->toBe(MailshotStateEnum::READY);

    $mailshot->update(['subject' => 'Autumn offers']);

    expect($mailshot->hasDefaultSubject())->toBeFalse();
})->depends('create mailshot with recipe for filters');

test('resume mailshot is no-op when not stopped', function (Mailshot $mailshot) {
    $mailshot->update(['state' => MailshotStateEnum::SENDING]);

    $result = ResumeMailshot::make()->handle($mailshot, []);

    expect($result->state)->toBe(MailshotStateEnum::SENDING);
})->depends('create mailshot with recipe for filters');

test('resume mailshot resumes stopped channels', function (Mailshot $mailshot) {
    $mailshot->update(['state' => MailshotStateEnum::STOPPED]);
    $mailshot->channels()->delete();
    $mailshot->channels()->create(['state' => EmailDeliveryChannelStateEnum::STOPPED, 'number_emails' => 0]);

    $result = ResumeMailshot::make()->handle($mailshot, []);

    expect($result->state)->toBe(MailshotStateEnum::SENDING)
        ->and($result->stopped_at)->toBeNull();
})->depends('create mailshot with recipe for filters');

test('stop mailshot is no-op when not sending', function (Mailshot $mailshot) {
    $mailshot->update(['state' => MailshotStateEnum::READY]);

    $result = StopMailshot::make()->handle($mailshot, []);

    expect($result->state)->toBe(MailshotStateEnum::READY);
})->depends('create mailshot with recipe for filters');

test('delete mailshot returns false for second wave', function (Mailshot $mailshot) {
    $mailshot->refresh();
    if (!$mailshot->secondWave) {
        CloneMailshotForSecondWave::make()->action($mailshot);
        $mailshot->refresh();
    }

    $result = DeleteMailshot::run($mailshot->secondWave);

    expect($result)->toBeFalse();
})->depends('publish mailshot');

test('delete mailshot also removes second wave', function (Shop $shop) {
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
    $mailshot = createMailshotWithPublishedEmail($shop, $mailshot);

    CloneMailshotForSecondWave::make()->action($mailshot);
    $mailshot->refresh();
    $secondWave = $mailshot->secondWave;

    $result = DeleteMailshot::run($mailshot);

    expect($result)->toBeTrue();
    $this->assertSoftDeleted($mailshot);
    $this->assertSoftDeleted($secondWave);
})->depends('outbox seeded when shop created');

function createMarketingMailshotWithSecondWave(Shop $shop): Mailshot
{
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'subject' => 'Autumn offers', 'recipients_recipe' => ['all_customers' => ['value' => true]]]
    ));
    $mailshot = createMailshotWithPublishedEmail($shop, $mailshot);
    $mailshot = SetMailshotSecondWaveStatus::make()->handle($mailshot, ['status' => true]);
    $mailshot->secondWave->update(['state' => MailshotStateEnum::READY, 'send_delay_hours' => 1]);

    return $mailshot->refresh();
}

function markParentMailshotSent(Mailshot $mailshot): Mailshot
{
    $mailshot->update(['state' => MailshotStateEnum::SENT, 'sent_at' => now()->subHours(2)]);

    return $mailshot->refresh();
}

test('second wave subject follows the parent unless a person edited it', function (Shop $shop) {
    $parent = createMarketingMailshotWithSecondWave($shop);

    UpdateMailshot::make()->action($parent, ['subject' => 'Autumn offers renamed']);

    $secondWave = $parent->secondWave->refresh();
    expect($secondWave->subject)->toBe('Autumn offers renamed (2nd)')
        ->and($secondWave->email->subject)->toBe('Autumn offers renamed (2nd)');

    UpdateMailshotSecondWave::make()->handle($parent->refresh(), ['subject' => 'Last chance', 'send_delay_hours' => 4]);
    UpdateMailshot::make()->action($parent->refresh(), ['subject' => 'Autumn offers renamed again']);

    $secondWave = $parent->secondWave->refresh();
    expect($secondWave->subject)->toBe('Last chance')
        ->and($secondWave->email->subject)->toBe('Last chance')
        ->and($secondWave->data['subject_edited_by_user'])->toBeTrue();
})->depends('outbox seeded when shop created');

test('editing only the delay of the second wave keeps the subject following the parent', function (Shop $shop) {
    $parent = createMarketingMailshotWithSecondWave($shop);

    UpdateMailshotSecondWave::make()->handle($parent, ['subject' => $parent->secondWave->subject, 'send_delay_hours' => 6]);
    UpdateMailshot::make()->action($parent->refresh(), ['subject' => 'Winter offers']);

    expect($parent->secondWave->refresh()->subject)->toBe('Winter offers (2nd)')
        ->and($parent->secondWave->send_delay_hours)->toBe(6);
})->depends('outbox seeded when shop created');

test('second wave cannot be edited once it started sending', function (Shop $shop) {
    $parent = createMarketingMailshotWithSecondWave($shop);
    $parent->secondWave->update(['state' => MailshotStateEnum::SENDING, 'start_sending_at' => now()]);

    expect(fn () => UpdateMailshotSecondWave::make()->handle($parent->refresh(), ['subject' => 'Too late', 'send_delay_hours' => 4]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
})->depends('outbox seeded when shop created');

test('second wave with a placeholder subject is not sent and stays ready', function (Shop $shop) {
    Queue::fake();

    $parent = createMarketingMailshotWithSecondWave($shop);
    $parent->update(['subject' => 'Mailshot '.$parent->created_at->format('j M Y')]);
    markParentMailshotSent($parent)->update(['is_second_wave_enabled' => true]);

    RunMailshotSecondWave::run();

    $secondWave = $parent->secondWave->refresh();
    expect($secondWave->state)->toBe(MailshotStateEnum::READY)
        ->and($secondWave->start_sending_at)->toBeNull();
    Queue::assertNotPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotSecondWaveRecipients::class);

    $parent->update(['subject' => 'Autumn offers']);
    RunMailshotSecondWave::run();

    $secondWave->refresh();
    expect($secondWave->state)->toBe(MailshotStateEnum::SENDING)
        ->and($secondWave->subject)->toBe('Autumn offers (2nd)');
    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotSecondWaveRecipients::class);
})->depends('outbox seeded when shop created');

test('run mailshot second wave twice prepares recipients once', function (Shop $shop) {
    Queue::fake();

    $parent = createMarketingMailshotWithSecondWave($shop);
    markParentMailshotSent($parent)->update(['is_second_wave_enabled' => true]);

    RunMailshotSecondWave::run();
    RunMailshotSecondWave::run();

    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotSecondWaveRecipients::class && $job->getParameters()[0]->is($parent->secondWave));
    expect(Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotSecondWaveRecipients::class)->count())->toBe(1);
})->depends('outbox seeded when shop created');

test('switching the second wave off after the parent is sent stops it, and switching on is refused', function (Shop $shop) {
    Queue::fake();

    $parent = markParentMailshotSent(createMarketingMailshotWithSecondWave($shop));
    $parent->update(['is_second_wave_enabled' => true]);

    $parent = SetMailshotSecondWaveStatus::make()->handle($parent, ['status' => false]);

    expect($parent->is_second_wave_enabled)->toBeFalse()
        ->and($parent->secondWave)->toBeNull();
    $this->assertSoftDeleted(Mailshot::withTrashed()->where('parent_mailshot_id', $parent->id)->first());

    RunMailshotSecondWave::run();
    Queue::assertNotPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotSecondWaveRecipients::class);

    expect(fn () => SetMailshotSecondWaveStatus::make()->handle($parent, ['status' => true]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
})->depends('outbox seeded when shop created');

test('second wave cannot be switched off once it started sending', function (Shop $shop) {
    $parent = markParentMailshotSent(createMarketingMailshotWithSecondWave($shop));
    $parent->update(['is_second_wave_enabled' => true]);
    $parent->secondWave->update(['state' => MailshotStateEnum::SENDING, 'start_sending_at' => now()]);

    expect(fn () => SetMailshotSecondWaveStatus::make()->handle($parent->refresh(), ['status' => false]))
        ->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($parent->refresh()->is_second_wave_enabled)->toBeTrue();
})->depends('outbox seeded when shop created');

test('switching the second wave on or off is recorded in the audit log', function (Shop $shop) {
    Mailshot::enableAuditing();
    $parent = createMarketingMailshotWithSecondWave($shop);
    $parent->audits()->update(['created_at' => now()->subMinute()]);

    SetMailshotSecondWaveStatus::make()->handle($parent, ['status' => false]);

    $audit = $parent->audits()->where('event', 'updated')->latest('id')->first();
    expect($audit->old_values['is_second_wave_enabled'])->toBeTrue()
        ->and($audit->new_values['is_second_wave_enabled'])->toBeFalse();
})->depends('outbox seeded when shop created');

test('second wave recipients exclude real opens and clicks even when the state was reset, keep scanner clicks', function (Shop $shop) {
    Queue::fake();

    $parent = createMarketingMailshotWithSecondWave($shop);
    $parent->update(['recipients_recipe' => ['all_customers' => ['value' => true]]]);

    $customers = collect(['untouched', 'opened', 'clicked', 'scanner'])->mapWithKeys(function (string $behaviour) use ($shop, $parent) {
        $customer = StoreCustomer::make()->action($shop, array_merge(Customer::factory()->definition(), ['email' => "wave-{$behaviour}@example.com"]));
        $customer->comms()->update(['is_subscribed_to_marketing' => true]);

        $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
            $parent,
            $customer,
            ['email_address' => "wave-{$behaviour}@example.com"]
        );
        $dispatchedEmail->update(['state' => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::DELIVERED, 'sent_at' => now()->subHours(3)]);
        $parent->recipients()->create([
            'dispatched_email_id' => $dispatchedEmail->id,
            'recipient_type'      => 'Customer',
            'recipient_id'        => $customer->id,
            'recipient_name'      => $customer->name,
            'channel'             => 1,
        ]);

        $eventType = match ($behaviour) {
            'opened' => EmailTrackingEventTypeEnum::OPENED,
            'clicked', 'scanner' => EmailTrackingEventTypeEnum::CLICKED,
            default => null,
        };
        if ($eventType) {
            $dispatchedEmail->emailTrackingEvents()->create([
                'type'       => $eventType,
                'data'       => [],
                'is_scanner' => $behaviour === 'scanner',
                'created_at' => now()->subHours(2),
            ]);
        }

        return [$behaviour => $customer->id];
    });

    markParentMailshotSent($parent)->update(['is_second_wave_enabled' => true]);

    PrepareMailshotSecondWaveRecipients::make()->handle($parent->secondWave->refresh());

    $customerIds = Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessSendMailshot::class)
        ->flatMap(fn ($job) => $job->getParameters()[1])
        ->all();

    expect($customerIds)->toContain($customers['untouched'], $customers['scanner'])
        ->and($customerIds)->not->toContain($customers['opened'])
        ->and($customerIds)->not->toContain($customers['clicked']);
})->depends('outbox seeded when shop created');

test('process send mailshot run twice for the same chunk stores one recipient and sends once', function (Shop $shop) {
    Queue::fake();

    $parent = createMarketingMailshotWithSecondWave($shop);

    ProcessSendMailshot::make()->handle($parent->id, [$this->customer->id]);
    ProcessSendMailshot::make()->handle($parent->id, [$this->customer->id]);

    $recipientsPerChannel = $parent->channels()->get()
        ->map(fn ($channel) => $parent->recipients()->where('channel', $channel->id)->count())
        ->sort()
        ->values()
        ->all();

    expect($parent->recipients()->count())->toBe(1)
        ->and($parent->dispatchedEmails()->count())->toBe(1)
        ->and($recipientsPerChannel)->toBe([0, 1]);
})->depends('outbox seeded when shop created');

test('process send mailshot drops the dispatched email when the recipient row already exists', function (Shop $shop) {
    Queue::fake();

    $parent = createMarketingMailshotWithSecondWave($shop);

    \App\Actions\Comms\Mailshot\StoreMailshotRecipient::mock()
        ->shouldReceive('handle')
        ->andThrow(new \Illuminate\Database\UniqueConstraintViolationException('pgsql', 'insert', [], new \Exception('duplicate')));

    ProcessSendMailshot::make()->handle($parent->id, [$this->customer->id]);

    expect($parent->dispatchedEmails()->count())->toBe(0)
        ->and($parent->recipients()->count())->toBe(0);
})->depends('outbox seeded when shop created');

test('second wave routes need mailshot permission and the mailshot of the route shop', function (Shop $shop) {
    $parent    = createMarketingMailshotWithSecondWave($shop);
    $otherShop = StoreShop::make()->action($this->organisation, Shop::factory()->definition());
    $post      = fn (Shop $routeShop) => route('grp.models.shop.mailshot.second-wave', [$routeShop->id, $parent->id]);
    $patch     = fn (Shop $routeShop) => route('grp.models.shop.mailshot.second-wave.update', [$routeShop->id, $parent->id]);

    $this->post($post($otherShop), ['status' => false])->assertNotFound();
    $this->patch($patch($otherShop), ['subject' => 'Hijack', 'send_delay_hours' => 2])->assertNotFound();

    actingAs(\App\Models\SysAdmin\User::factory()->create(['group_id' => $this->user->group_id, 'language_id' => $this->user->language_id]));

    $this->post($post($shop), ['status' => false])->assertForbidden();
    $this->patch($patch($shop), ['subject' => 'Hijack', 'send_delay_hours' => 2])->assertForbidden();

    expect($parent->refresh()->is_second_wave_enabled)->toBeTrue()
        ->and($parent->secondWave->subject)->toBe('Autumn offers (2nd)');

    actingAs($this->user);
    $this->patch($patch($shop), ['subject' => 'Allowed', 'send_delay_hours' => 2])->assertRedirect();
    expect($parent->secondWave->refresh()->subject)->toBe('Allowed');
})->depends('outbox seeded when shop created');

test('preparing second wave recipients sends nothing for a trashed wave or when the parent switched it off', function (Shop $shop) {
    Queue::fake();

    $parent   = createMarketingMailshotWithSecondWave($shop);
    $customer = StoreCustomer::make()->action($shop, array_merge(Customer::factory()->definition(), ['email' => 'wave-bail@example.com']));
    $customer->comms()->update(['is_subscribed_to_marketing' => true]);
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle($parent, $customer, ['email_address' => 'wave-bail@example.com']);
    $dispatchedEmail->update(['state' => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::DELIVERED, 'sent_at' => now()->subHours(3)]);
    $parent->recipients()->create([
        'dispatched_email_id' => $dispatchedEmail->id,
        'recipient_type'      => 'Customer',
        'recipient_id'        => $customer->id,
        'recipient_name'      => $customer->name,
        'channel'             => 1,
    ]);
    markParentMailshotSent($parent);

    $parent->update(['is_second_wave_enabled' => false]);
    PrepareMailshotSecondWaveRecipients::make()->handle($parent->secondWave->refresh());

    $parent->update(['is_second_wave_enabled' => true]);
    $parent->secondWave->delete();
    PrepareMailshotSecondWaveRecipients::make()->handle(Mailshot::withTrashed()->where('parent_mailshot_id', $parent->id)->first());

    Queue::assertNotPushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessSendMailshot::class);
})->depends('outbox seeded when shop created');

test('a long parent subject is cut so the second wave subject fits', function (Shop $shop) {
    $parent = createMarketingMailshotWithSecondWave($shop);

    UpdateMailshot::make()->action($parent, ['subject' => str_repeat('a', 255)]);

    $secondWave = $parent->secondWave->refresh();
    expect(strlen($secondWave->subject))->toBe(255)
        ->and($secondWave->subject)->toEndWith(' (2nd)')
        ->and($secondWave->email->subject)->toBe($secondWave->subject);
})->depends('outbox seeded when shop created');

test('the database refuses a second recipient row for the same mailshot and customer', function (Shop $shop) {
    $parent = createMarketingMailshotWithSecondWave($shop);
    $rows   = [];

    foreach ([1, 2] as $number) {
        $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle($parent, $this->customer, ['email_address' => "duplicate-{$number}@example.com"]);
        $rows[]          = [
            'mailshot_id'         => $parent->id,
            'dispatched_email_id' => $dispatchedEmail->id,
            'recipient_type'      => 'Customer',
            'recipient_id'        => $this->customer->id,
            'channel'             => 1,
        ];
    }

    DB::table('mailshot_recipients')->insert($rows[0]);

    expect(fn () => DB::table('mailshot_recipients')->insert($rows[1]))->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class);
})->depends('outbox seeded when shop created');

function createMarketingMailshotWithAbTest(Shop $shop, int $sizePercentage = 100): Mailshot
{
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'subject' => 'Winter offers', 'recipients_recipe' => ['all_customers' => ['value' => true]]]
    ));
    $mailshot = createMailshotWithPublishedEmail($shop, $mailshot);

    return SetMailshotAbTest::make()->action($mailshot, ['enabled' => true, 'size_percentage' => $sizePercentage]);
}

function createMarketingSubscribers(Shop $shop, string $emailPrefix, int $count): array
{
    return collect(range(1, $count))->map(function (int $number) use ($shop, $emailPrefix) {
        $customer = StoreCustomer::make()->action($shop, array_merge(Customer::factory()->definition(), ['email' => "$emailPrefix-$number@example.com"]));
        $customer->comms()->update(['is_subscribed_to_marketing' => true]);

        return $customer->id;
    })->all();
}

test('ab test creates version B with its own email, excludes the 2nd wave and is switched off by deleting B', function (Shop $shop) {
    $mailshot = createMarketingMailshotWithAbTest($shop);
    $variant  = $mailshot->abTestVariant;

    expect($variant)->toBeInstanceOf(Mailshot::class)
        ->and($variant->isAbTestVariant())->toBeTrue()
        ->and($variant->state)->toBe(MailshotStateEnum::READY)
        ->and($variant->subject)->toBe('Winter offers')
        ->and($variant->email)->not->toBeNull()
        ->and($variant->email->id)->not->toBe($mailshot->email->id);

    expect(fn () => SetMailshotSecondWaveStatus::make()->handle($mailshot, ['status' => true]))->toThrow(ValidationException::class)
        ->and(fn () => SetMailshotAbTest::make()->action($variant, ['enabled' => true]))->toThrow(ValidationException::class)
        ->and(DeleteMailshot::make()->handle($variant))->toBeFalse();

    SetMailshotAbTest::make()->action($mailshot, ['enabled' => false]);

    $this->assertSoftDeleted($variant);
    expect($mailshot->refresh()->abTestVariant)->toBeNull();
})->depends('outbox seeded when shop created');

test('ab test needs version A designed first so version B starts as a copy of it', function (Shop $shop) {
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'subject' => 'Undesigned offers', 'recipients_recipe' => ['all_customers' => ['value' => true]]]
    ));

    expect(GetMailshotAbTest::run($mailshot->refresh(), true)['needs_version_a_design'])->toBeTrue()
        ->and(fn () => SetMailshotAbTest::make()->action($mailshot, ['enabled' => true]))->toThrow(ValidationException::class)
        ->and($mailshot->abTestVariant()->exists())->toBeFalse();

    $mailshot = createMailshotWithPublishedEmail($shop, $mailshot);

    expect(GetMailshotAbTest::run($mailshot, true)['needs_version_a_design'])->toBeFalse()
        ->and(SetMailshotAbTest::make()->action($mailshot, ['enabled' => true])->abTestVariant->email->liveSnapshot->compiled_layout)
        ->toBe($mailshot->email->liveSnapshot->compiled_layout);
})->depends('outbox seeded when shop created');

test('ab test copies a version A design that is saved but not yet published', function (Shop $shop) {
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'subject' => 'Draft offers', 'recipients_recipe' => ['all_customers' => ['value' => true]]]
    ));

    $this->travel(1)->minute();
    UpdateWorkshopMailShot::make()->handle($mailshot->refresh(), ['layout' => ['body' => 'Draft body']]);

    $variant = SetMailshotAbTest::make()->action($mailshot->refresh(), ['enabled' => true])->abTestVariant;

    expect($variant->email->unpublishedSnapshot->layout)->toBe(['body' => 'Draft body'])
        ->and($variant->email->liveSnapshot?->compiled_layout)->toBeNull()
        ->and($variant->hasEmailDesign())->toBeTrue();

    SetMailshotAbTest::make()->action($mailshot, ['enabled' => false]);
    UpdateWorkshopMailShot::make()->handle($mailshot->refresh(), ['layout' => ['body' => 'Second draft body']]);

    $restoredVariant = SetMailshotAbTest::make()->action($mailshot->refresh(), ['enabled' => true])->abTestVariant;

    expect($restoredVariant->id)->toBe($variant->id)
        ->and($restoredVariant->email->unpublishedSnapshot->layout)->toBe(['body' => 'Second draft body'])
        ->and($restoredVariant->email->liveSnapshot?->compiled_layout)->toBeNull();
})->depends('outbox seeded when shop created');

test('ab test switched back on restores the same version B refreshed from the latest version A', function (Shop $shop) {
    $mailshot = createMarketingMailshotWithAbTest($shop);
    $variant  = $mailshot->abTestVariant;
    $variant->update(['subject' => 'Winter offers, B', 'sender_name' => 'Anna at the shop']);

    SetMailshotAbTest::make()->action($mailshot, ['enabled' => false]);

    $mailshot->update(['subject' => 'Spring offers']);
    PublishMailShot::make()->action($mailshot, [
        'layout'          => ['body' => 'Spring body'],
        'compiled_layout' => '<div>Spring {{unsubscribe}}</div>',
    ]);

    SetMailshotAbTest::make()->action($mailshot->refresh(), ['enabled' => false]);
    $restoredVariant = SetMailshotAbTest::make()->action($mailshot, ['enabled' => true])->abTestVariant;
    $email           = $restoredVariant->email;

    expect($restoredVariant->id)->toBe($variant->id)
        ->and($restoredVariant->subject)->toBe('Spring offers')
        ->and($restoredVariant->sender_name)->toBe($mailshot->sender_name)
        ->and($restoredVariant->state)->toBe(MailshotStateEnum::READY)
        ->and($email->id)->toBe($variant->email->id)
        ->and($email->subject)->toBe('Spring offers')
        ->and($email->liveSnapshot->layout)->toBe(['body' => 'Spring body'])
        ->and($email->liveSnapshot->compiled_layout)->toBe('<div>Spring {{unsubscribe}}</div>')
        ->and($email->unpublishedSnapshot->layout)->toBe(['body' => 'Spring body'])
        ->and(Mailshot::withTrashed()->where('ab_test_variant_of_id', $mailshot->id)->count())->toBe(1);
})->depends('outbox seeded when shop created');

test('ab test route needs the mailshot of the route shop and saves the test size', function (Shop $shop) {
    $mailshot  = createMarketingMailshotWithAbTest($shop);
    $otherShop = StoreShop::make()->action($this->organisation, Shop::factory()->definition());
    $route     = fn (Shop $routeShop) => route('grp.models.shop.mailshot.ab-test', [$routeShop->id, $mailshot->id]);

    $this->post($route($otherShop), ['enabled' => false])->assertNotFound();
    $this->post($route($shop), ['size_percentage' => 5])->assertSessionHasErrors('size_percentage');
    $this->post($route($shop), ['size_percentage' => 30])->assertRedirect();
    $this->post($route($shop), ['variant_delay_seconds' => 604801, 'tracking_hours' => 0, 'winning_metric' => 'revenue'])->assertSessionHasErrors(['variant_delay_seconds', 'tracking_hours', 'winning_metric']);
    $this->post($route($shop), ['tracking_hours' => 30 * 24 + 1])->assertSessionHasErrors('tracking_hours');
    $this->post($route($shop), ['variant_delay_seconds' => 4 * 3600 + 30 * 60 + 15, 'tracking_hours' => 48, 'winning_metric' => 'open_rate', 'auto_send_winner' => true])->assertRedirect();

    expect($mailshot->refresh()->ab_test_size_percentage)->toBe(30)
        ->and($mailshot->ab_test_variant_delay_seconds)->toBe(4 * 3600 + 30 * 60 + 15)
        ->and($mailshot->ab_test_tracking_hours)->toBe(48)
        ->and($mailshot->ab_test_winning_metric)->toBe(MailshotAbTestWinningMetricEnum::OPEN_RATE)
        ->and($mailshot->ab_test_auto_send_winner)->toBeTrue()
        ->and(GetMailshotAbTest::run($mailshot, true)['auto_send_winner'])->toBeTrue()
        ->and(GetMailshotAbTest::run($mailshot, true)['estimated_recipients'])->toBeInt()
        ->and($mailshot->abTestVariant)->not->toBeNull();
})->depends('outbox seeded when shop created');

test('ab test sends a random half of the test group to each version and holds back the rest', function (Shop $shop) {
    Queue::fake();

    $mailshot = createMarketingMailshotWithAbTest($shop, 20);
    createMarketingSubscribers($shop, 'ab-split', 10);

    $prepareAbTest = PrepareMailshotAbTestRecipients::make();
    $testSize      = (int)round($prepareAbTest->validCustomerIds($prepareAbTest->audienceQuery($mailshot))->count() * 20 / 100);

    PrepareMailshotRecipients::make()->handle($mailshot);

    $customerIdsByMailshot = Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessSendMailshot::class)
        ->groupBy(fn ($job) => $job->getParameters()[0])
        ->map(fn ($jobs) => $jobs->flatMap(fn ($job) => $job->getParameters()[1])->all());

    $variant         = $mailshot->abTestVariant->refresh();
    $sentToVersionA  = $customerIdsByMailshot->get($mailshot->id, []);
    $sentToVersionB  = $customerIdsByMailshot->get($variant->id, []);

    expect(count($sentToVersionB))->toBe(intdiv($testSize, 2))
        ->and(count($sentToVersionA))->toBe($testSize - intdiv($testSize, 2))
        ->and(array_intersect($sentToVersionA, $sentToVersionB))->toBeEmpty()
        ->and($variant->state)->toBe(MailshotStateEnum::SENDING)
        ->and($variant->recipients_count)->toBe(count($sentToVersionB))
        ->and($mailshot->refresh()->recipients_count)->toBe(count($sentToVersionA));
})->depends('outbox seeded when shop created');

test('ab test version B sent a set time after A goes to people who did not get A', function (Shop $shop) {
    Queue::fake();

    $mailshot = SetMailshotAbTest::make()->action(createMarketingMailshotWithAbTest($shop, 20), ['variant_delay_seconds' => 90 * 60]);
    $variant  = $mailshot->abTestVariant;
    createMarketingSubscribers($shop, 'ab-delay', 10);

    $prepareAbTest = PrepareMailshotAbTestRecipients::make();
    $testSize      = (int)round($prepareAbTest->validCustomerIds($prepareAbTest->audienceQuery($mailshot))->count() * 20 / 100);
    $sendJobsOf    = fn (Mailshot $version) => Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessSendMailshot::class && $job->getParameters()[0] === $version->id);

    PrepareMailshotRecipients::make()->handle($mailshot);

    $sentToVersionA = $sendJobsOf($mailshot)->flatMap(fn ($job) => $job->getParameters()[1])->all();
    expect(count($sentToVersionA))->toBe($testSize - intdiv($testSize, 2))
        ->and($sendJobsOf($variant))->toBeEmpty()
        ->and($variant->refresh()->state)->toBe(MailshotStateEnum::READY);

    ProcessSendMailshot::make()->handle($mailshot->id, $sentToVersionA);
    $mailshot->update(['state' => MailshotStateEnum::SENT, 'sent_at' => now(), 'start_sending_at' => now()->subHour()]);

    RunMailshotAbTestVariants::run();
    expect($variant->refresh()->state)->toBe(MailshotStateEnum::READY)
        ->and(GetMailshotAbTest::run($mailshot->refresh(), true)['variant_sends_at']->toIso8601String())->toBe($mailshot->start_sending_at->copy()->addMinutes(90)->toIso8601String());

    $mailshot->update(['start_sending_at' => now()->subHours(3)]);
    RunMailshotAbTestVariants::run();

    $sentToVersionB = $sendJobsOf($variant)->flatMap(fn ($job) => $job->getParameters()[1])->all();
    expect($variant->refresh()->state)->toBe(MailshotStateEnum::SENDING)
        ->and(count($sentToVersionB))->toBe(intdiv($testSize, 2))
        ->and(array_intersect($sentToVersionA, $sentToVersionB))->toBeEmpty();
})->depends('outbox seeded when shop created');

test('ab test winner is sent once, after both versions are sent, to everyone who did not get the test', function (Shop $shop) {
    Queue::fake();

    $mailshot = createMarketingMailshotWithAbTest($shop, 20);
    $variant  = $mailshot->abTestVariant;

    [$testedWithA, $testedWithB, $untested] = createMarketingSubscribers($shop, 'ab-winner', 3);
    ProcessSendMailshot::make()->handle($mailshot->id, [$testedWithA]);
    ProcessSendMailshot::make()->handle($variant->id, [$testedWithB]);

    expect(fn () => SendMailshotAbTestWinner::make()->action($mailshot, ['winner_mailshot_id' => $variant->id]))->toThrow(ValidationException::class);

    $mailshot->update(['state' => MailshotStateEnum::SENT, 'sent_at' => now()]);
    $variant->update(['state' => MailshotStateEnum::SENT, 'sent_at' => now()]);

    expect(fn () => SendMailshotAbTestWinner::make()->action($mailshot->refresh(), ['winner_mailshot_id' => $variant->id]))->toThrow(ValidationException::class)
        ->and(GetMailshotAbTest::run($mailshot, true)['can_send_winner'])->toBeFalse();

    $trackingHours = $mailshot->ab_test_tracking_hours;
    $mailshot->update(['sent_at' => now()->subHours($trackingHours + 1), 'start_sending_at' => now()->subHours($trackingHours + 2)]);
    $variant->update(['sent_at' => now()->subHours($trackingHours)->subMinute(), 'start_sending_at' => now()->subHours($trackingHours + 2)]);
    $mailshot->stats->update(['number_deliveries_success' => 10, 'number_delivered_open_success' => 6, 'number_opened_interact_success' => 1]);
    $variant->stats->update(['number_deliveries_success' => 10, 'number_delivered_open_success' => 2, 'number_opened_interact_success' => 3, 'number_purchases' => 1]);

    $abTest = GetMailshotAbTest::run($mailshot->refresh(), true);
    expect($abTest['can_send_winner'])->toBeTrue()
        ->and($abTest['suggested_winner_id'])->toBe($variant->id)
        ->and(array_column(array_column($abTest['versions'], 'stats'), 'placed_orders'))->toBe([0, 1]);

    $mailshot->update(['ab_test_winning_metric' => MailshotAbTestWinningMetricEnum::OPEN_RATE]);
    expect(GetMailshotAbTest::run($mailshot->refresh(), true)['suggested_winner_id'])->toBe($mailshot->id);

    $mailshot->update(['ab_test_winning_metric' => MailshotAbTestWinningMetricEnum::PLACED_ORDER_RATE]);
    expect(GetMailshotAbTest::run($mailshot->refresh(), true)['suggested_winner_id'])->toBe($variant->id);

    SendMailshotAbTestWinner::make()->action($mailshot, ['winner_mailshot_id' => $variant->id]);

    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotAbTestWinnerRecipients::class);
    expect($mailshot->refresh()->ab_test_winner_mailshot_id)->toBe($variant->id)
        ->and($variant->refresh()->state)->toBe(MailshotStateEnum::SENDING)
        ->and(fn () => SendMailshotAbTestWinner::make()->action($mailshot, ['winner_mailshot_id' => $mailshot->id]))->toThrow(ValidationException::class);

    PrepareMailshotAbTestWinnerRecipients::make()->handle($mailshot);

    $winnerCustomerIds = Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessSendMailshot::class && $job->getParameters()[0] === $variant->id)
        ->flatMap(fn ($job) => $job->getParameters()[1])
        ->all();

    expect($winnerCustomerIds)->toContain($untested)
        ->and($winnerCustomerIds)->not->toContain($testedWithA)
        ->and($winnerCustomerIds)->not->toContain($testedWithB);

    $variant->update(['state' => MailshotStateEnum::SENT, 'sent_at' => now()]);

    expect(GetMailshotAbTest::run($mailshot->refresh(), true)['tracking_ends_at'])->toBeNull();
})->depends('outbox seeded when shop created');

test('ab test set to send the winner automatically sends the suggested winner once tracking is over', function (Shop $shop) {
    Queue::fake();

    $mailshot = SetMailshotAbTest::make()->action(createMarketingMailshotWithAbTest($shop, 20), ['auto_send_winner' => true]);
    $variant  = $mailshot->abTestVariant;

    [$testedWithA, $testedWithB] = createMarketingSubscribers($shop, 'ab-auto-winner', 2);
    ProcessSendMailshot::make()->handle($mailshot->id, [$testedWithA]);
    ProcessSendMailshot::make()->handle($variant->id, [$testedWithB]);

    $clickAt = function (Mailshot $version, $clickedAt) {
        $dispatchedEmail = $version->dispatchedEmails()->first();
        $dispatchedEmail->update(['state' => DispatchedEmailStateEnum::CLICKED, 'number_clicks' => 1]);
        $dispatchedEmail->emailTrackingEvents()->create(['type' => EmailTrackingEventTypeEnum::CLICKED, 'data' => [], 'created_at' => $clickedAt]);
    };

    $trackingHours = $mailshot->ab_test_tracking_hours;
    $mailshot->update(['state' => MailshotStateEnum::SENT, 'sent_at' => now()->subHours($trackingHours - 1), 'start_sending_at' => now()->subHours($trackingHours)]);
    $variant->update(['state' => MailshotStateEnum::SENT, 'sent_at' => now()->subHours($trackingHours - 1), 'start_sending_at' => now()->subHours($trackingHours)]);

    RunMailshotAbTestVariants::run();
    expect($mailshot->refresh()->ab_test_winner_sent_at)->toBeNull()
        ->and($mailshot->data)->not->toHaveKey('AB_testing_data');

    $mailshot->update(['sent_at' => now()->subHours($trackingHours + 1)]);
    $variant->update(['sent_at' => now()->subHours($trackingHours + 1)]);
    $clickAt($variant, now()->subHours(2));
    $clickAt($mailshot, now()->subMinutes(30));

    RunMailshotAbTestVariants::run();
    RunMailshotAbTestVariants::run();

    expect(Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === PrepareMailshotAbTestWinnerRecipients::class))->toHaveCount(1)
        ->and($mailshot->refresh()->ab_test_winner_mailshot_id)->toBe($variant->id)
        ->and($mailshot->ab_test_winner_sent_at)->not->toBeNull()
        ->and($variant->refresh()->state)->toBe(MailshotStateEnum::SENDING)
        ->and($mailshot->data['AB_testing_data']['stats']['clicked'])->toBe(0)
        ->and($variant->data['AB_testing_data']['stats']['clicked'])->toBe(1)
        ->and($mailshot->stats->number_opened_interact_success)->toBe(1);

    $variant->stats->update(['number_dispatched_emails' => 40, 'number_opened_interact_success' => 9]);
    $abTest = GetMailshotAbTest::run($mailshot, true);

    expect($abTest['results_tracked_until'])->toBe($mailshot->data['AB_testing_data']['tracked_until'])
        ->and(array_column(array_column($abTest['versions'], 'stats'), 'clicked'))->toBe([0, 1])
        ->and(array_column(array_column($abTest['versions'], 'stats'), 'sent'))->toBe([1, 1])
        ->and(array_column(array_column($abTest['versions'], 'stats'), 'click_rate'))->toBe([0.0, 100.0]);
})->depends('outbox seeded when shop created');

test('ab test version B must be published before sending and cannot be sent on its own', function (Shop $shop) {
    $mailshot = createMarketingMailshotWithAbTest($shop);
    $variant  = $mailshot->abTestVariant;
    $variant->update(['state' => MailshotStateEnum::IN_PROCESS]);

    expect(fn () => SendMailShot::make()->handle($mailshot->refresh()))->toThrow(ValidationException::class)
        ->and(fn () => SendMailShot::make()->handle($variant))->toThrow(HttpException::class)
        ->and($mailshot->refresh()->state)->toBe(MailshotStateEnum::READY);
})->depends('outbox seeded when shop created');

test('ab test comparison lists both versions with their rates, and B uses its own sender name', function (Shop $shop) {
    $mailshot = createMarketingMailshotWithAbTest($shop, 40);
    $variant  = $mailshot->abTestVariant;
    $variant->update(['sender_name' => 'Anna at the shop']);

    $abTest        = GetMailshotAbTest::run($mailshot, true);
    $abTestOnPageB = GetMailshotAbTest::run($variant->refresh(), true);

    expect($abTest['enabled'])->toBeTrue()
        ->and($abTest['can_edit_settings'])->toBeTrue()
        ->and($abTest['size_percentage'])->toBe(40)
        ->and(array_column($abTest['versions'], 'label'))->toBe(['A', 'B'])
        ->and($abTest['versions'][0]['stats'])->toHaveKeys(['opened', 'clicked', 'open_rate', 'click_rate', 'spam_rate', 'unsubscribe_rate', 'bounce_rate'])
        ->and($abTest['versions'][1]['sender_name'])->toBe('Anna at the shop')
        ->and($abTest['versions'][0]['sender_name'])->toBe($shop->name)
        ->and($abTestOnPageB['is_variant'])->toBeTrue()
        ->and($abTestOnPageB['can_edit_settings'])->toBeFalse()
        ->and($abTestOnPageB['versions'][0]['id'])->toBe($mailshot->id);
})->depends('outbox seeded when shop created');

test('ab test lets each version edit its own subject and sender from the comparison', function (Shop $shop) {
    $mailshot = createMarketingMailshotWithAbTest($shop);
    $variant  = $mailshot->abTestVariant;

    $versionB = GetMailshotAbTest::run($mailshot, true)['versions'][1];

    expect($versionB['update_route']['parameters'])->toBe(['mailshot' => $variant->id])
        ->and($versionB['copy']['sender_name'])->toBeNull();

    $this->patch(route($versionB['update_route']['name'], $versionB['update_route']['parameters']), [
        'subject'     => 'Winter offers, B',
        'sender_name' => 'Anna at the shop',
    ])->assertSessionHasNoErrors();

    $versions = GetMailshotAbTest::run($mailshot->refresh(), true)['versions'];

    expect($versions[1]['copy']['subject'])->toBe('Winter offers, B')
        ->and($versions[1]['sender_name'])->toBe('Anna at the shop')
        ->and($versions[0]['subject'])->toBe('Winter offers')
        ->and($versions[0]['sender_name'])->toBe($shop->name);
})->depends('outbox seeded when shop created');

test('ab test review and send from version B goes to version A', function (Shop $shop) {
    $mailshot = createMarketingMailshotWithAbTest($shop);
    $variant  = $mailshot->abTestVariant;

    $reviewsVersionA = fn ($parameters) => collect($parameters)->last() === $mailshot->slug;

    $this->get(route('grp.org.shops.show.marketing.mailshots.workshop', [$shop->organisation->slug, $shop->slug, $variant->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pageHead.actions', fn ($actions) => $reviewsVersionA(collect($actions)->firstWhere('key', 'review')['route']['parameters']))
            ->where('journey', fn ($journey) => $reviewsVersionA(collect($journey)->firstWhere('key', 'review')['route']['parameters'])));

    expect(collect(ShowMailshot::make()->getMailshotJourney($mailshot, 'review'))->firstWhere('key', 'review')['route']['parameters'][2])->toBe($mailshot->slug);
})->depends('outbox seeded when shop created');

test('ab test showcase previews version A and B separately, from either page', function (Shop $shop) {
    $mailshot = createMarketingMailshotWithAbTest($shop);
    $variant  = $mailshot->abTestVariant;
    PublishMailShot::make()->action($variant, [
        'layout'          => ['body' => 'Version B'],
        'compiled_layout' => '<div>Version B {{unsubscribe}}</div>',
    ]);

    $previews        = GetMailshotShowcase::run($mailshot->refresh())['ab_test_previews'];
    $previewsOnPageB = GetMailshotShowcase::run($variant->refresh())['ab_test_previews'];

    expect(array_column($previews, 'label'))->toBe(['A', 'B'])
        ->and(array_column($previews, 'id'))->toBe([$mailshot->id, $variant->id])
        ->and($previews[0]['compiled_layout'])->not->toContain('Version B')
        ->and($previews[1]['compiled_layout'])->toContain('Version B')
        ->and($previewsOnPageB)->toBe($previews);

    SetMailshotAbTest::make()->action($mailshot, ['enabled' => false]);

    expect(GetMailshotShowcase::run($mailshot->refresh())['ab_test_previews'])->toBe([]);
})->depends('outbox seeded when shop created');

test('store mailshot template uses default template data', function (Shop $shop) {
    $defaultTemplate = $shop->group->emailTemplates()
        ->where('builder', EmailTemplateBuilderEnum::BEEFREE->value)
        ->where('slug', 'mailshot')
        ->first();

    $originalRoles = $this->user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($this->user, array_merge($originalRoles, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::MARKETING_CLERK->value, $shop)]));

    request()->setUserResolver(fn () => $this->user);
    $storeAction = StoreMailshotTemplate::make();
    $storeAction->initialisationFromShop($shop, ['name' => 'My new template']);
    $emailTemplate = $storeAction->handle(['name' => 'My new template']);

    expect($emailTemplate->name)->toBe('My new template')
        ->and($emailTemplate->layout)->toBe($defaultTemplate->layout)
        ->and($emailTemplate->shop_id)->toBe($shop->id);

    actingAsUserWithRoles($this->user, $originalRoles);

    return $emailTemplate;
})->depends('outbox seeded when shop created');

test('update mailshot template', function (EmailTemplate $emailTemplate) {
    $emailTemplate = UpdateMailshotTemplate::make()->handle($emailTemplate, [
        'name' => 'Renamed template',
    ]);

    expect($emailTemplate->name)->toBe('Renamed template')
        ->and($emailTemplate->state)->toBe(EmailTemplateStateEnum::ACTIVE);

    return $emailTemplate;
})->depends('store mailshot template uses default template data');

test('store mailshot as new template from existing template', function (EmailTemplate $emailTemplate) {
    $shop = $emailTemplate->shop;
    $originalRoles = $this->user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($this->user, array_merge($originalRoles, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::MARKETING_CLERK->value, $shop)]));

    request()->setUserResolver(fn () => $this->user);
    $action = StoreMailshotAsNewTemplate::make();
    $action->initialisationFromShop($shop, [
        'name'   => 'Cloned template',
        'layout' => ['body' => 'cloned'],
    ]);
    $newTemplate = $action->handle($emailTemplate, [
        'name'   => 'Cloned template',
        'layout' => ['body' => 'cloned'],
    ]);

    expect($newTemplate->name)->toBe('Cloned template')
        ->and($newTemplate->id)->not->toBe($emailTemplate->id);

    actingAsUserWithRoles($this->user, $originalRoles);

    return $newTemplate;
})->depends('update mailshot template');

test('store mailshot as new template from mailshot', function (Mailshot $mailshot) {
    $shop = $mailshot->shop;
    $shop->group->emailTemplates()->create([
        'slug'       => 'mailshot',
        'name'       => 'Mailshot',
        'state'      => EmailTemplateStateEnum::ACTIVE,
        'builder'    => EmailTemplateBuilderEnum::BEEFREE,
        'layout'     => ['body' => 'default'],
        'arguments'  => [],
        'data'       => [],
        'is_seeded'  => true,
        'active_at'  => now(),
    ]);

    $originalRoles = $this->user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($this->user, array_merge($originalRoles, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::MARKETING_CLERK->value, $shop)]));

    request()->setUserResolver(fn () => $this->user);
    $action = StoreMailshotAsNewTemplate::make();
    $action->initialisationFromShop($shop, [
        'name'   => 'From mailshot',
        'layout' => ['body' => 'from mailshot'],
    ]);
    \Illuminate\Support\Facades\Http::fake();
    $newTemplate = $action->handle($mailshot, [
        'name'            => 'From mailshot',
        'layout'          => ['body' => 'from mailshot'],
        'compiled_layout' => '<html><body>from the editor</body></html>',
    ]);

    expect($newTemplate->name)->toBe('From mailshot')
        ->and($newTemplate->shop_id)->toBe($shop->id)
        ->and($newTemplate->language_id)->toBe($shop->language_id)
        ->and($newTemplate->compiled_layout)->toBe('<html><body>from the editor</body></html>');
    \Illuminate\Support\Facades\Http::assertNothingSent();

    actingAsUserWithRoles($this->user, $originalRoles);
})->depends('create mailshot with recipe for filters');

test('convert mailshot to blog copies the published email into the blog without calling Beefree', function (Mailshot $mailshot) {
    \Illuminate\Support\Facades\Http::fake();

    $webpage    = ConvertMailshotToBlog::make()->handle($mailshot->refresh());
    $fieldValue = json_decode(json_encode(data_get($webpage->webBlocks()->first()->layout, 'data.fieldValue')), true);
    $snapshot   = $mailshot->email->liveSnapshot;

    expect($fieldValue['builderType'])->toBe('beefree')
        ->and($fieldValue['beefree']['json']['layout'])->toBe(json_decode(json_encode($snapshot->layout), true))
        ->and($fieldValue['beefree']['html'])->toBe($snapshot->compiled_layout);
    \Illuminate\Support\Facades\Http::assertNothingSent();
})->depends('create mailshot with recipe for filters');

test('marketing staff of another shop read newsletters, mailshots and templates but change nothing, and other staff do not', function (Mailshot $mailshot) {
    $shop          = $mailshot->shop;
    $parameters    = [$shop->organisation->slug, $shop->slug];
    $originalRoles = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    setPermissionsTeamId($this->user->group_id);
    $permissionClass = app(\Spatie\Permission\PermissionRegistrar::class)->getPermissionClass();
    if (!$permissionClass::where('name', 'marketing.999999999.view')->exists()) {
        $permissionClass::where('name', "marketing.$shop->id.view")->firstOrFail()->replicate()->fill(['name' => 'marketing.999999999.view'])->save();
    }

    $actingWithOnly = function (array $permissions) {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncRoles([]);
        $this->user->syncPermissions($permissions);
        \Illuminate\Support\Facades\Cache::tags('auth-user:'.$this->user->id)->flush();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        actingAs($this->user->refresh());
    };

    try {
        $actingWithOnly(['marketing.999999999.view']);

        $index = $this->get(route('grp.org.shops.show.marketing.mailshots.index', $parameters))->assertOk()->viewData('page')['props'];
        expect($index['can_edit'])->toBeFalse();
        $this->get(route('grp.org.shops.show.marketing.newsletters.index', $parameters))->assertOk();
        $this->get(route('grp.org.shops.show.marketing.templates.index', $parameters))->assertOk();
        $workshop = $this->get(route('grp.org.shops.show.marketing.mailshots.workshop', [...$parameters, $mailshot->slug]))->assertOk()->viewData('page')['props'];
        expect($workshop['can_edit'])->toBeFalse();

        $this->get(route('grp.org.shops.show.marketing.traffic_sources.index', $parameters))->assertForbidden();
        $this->post(route('grp.models.shop.mailshot.publish', ['shop' => $shop->id, 'mailshot' => $mailshot->id]), [])->assertForbidden();

        $actingWithOnly(["orders.$shop->id.view"]);
        $this->get(route('grp.org.shops.show.marketing.mailshots.index', $parameters))->assertForbidden();
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
    }
})->depends('create mailshot with recipe for filters');

test('a marketing viewer can open mailshots and the workshop but cannot change or send them', function (Mailshot $mailshot) {
    $shop          = $mailshot->shop;
    $parameters    = [$shop->organisation->slug, $shop->slug];
    $originalRoles = $this->user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($this->user, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::CUSTOMER_SERVICE_VIEWER->value, $shop)]);

    $index = $this->get(route('grp.org.shops.show.marketing.mailshots.index', $parameters))->assertOk()->viewData('page')['props'];
    expect($index['can_edit'])->toBeFalse()
        ->and($index['pageHead']['actions'] ?? [])->toBeEmpty();

    $workshop = $this->get(route('grp.org.shops.show.marketing.mailshots.workshop', [...$parameters, $mailshot->slug]))->assertOk()->viewData('page')['props'];
    expect($workshop['can_edit'])->toBeFalse()
        ->and($workshop['pageHead']['actions'])->toBeEmpty();

    $dashboard = $this->get(route('grp.org.shops.show.marketing.dashboard', $parameters))->assertOk()->viewData('page')['props'];
    expect($dashboard['pageHead']['actions'])->toBeEmpty();

    $this->get(route('grp.org.shops.show.marketing.mailshot_settings', $parameters))->assertForbidden();
    $this->post(route('grp.models.shop.mailshot.publish', ['shop' => $shop->id, 'mailshot' => $mailshot->id]), [])->assertForbidden();
    $this->post(route('grp.models.shop.outboxes.mailshot.send', ['shop' => $shop->id, 'outbox' => $mailshot->outbox_id, 'mailshot' => $mailshot->id]))->assertForbidden();
    $this->delete(route('grp.models.shop.mailshot.delete', ['shop' => $shop->id, 'mailshot' => $mailshot->id]))->assertForbidden();

    actingAsUserWithRoles($this->user, $originalRoles);
})->depends('create mailshot with recipe for filters');

test('shop ppc edits google ads and seo but only views the rest of marketing', function () {
    $shop          = $this->shop;
    $originalRoles = $this->user->roles->pluck('name')->toArray();
    $permissions   = new class () {
        use \App\Actions\Traits\Authorisations\WithShopPpcPermissions;
    };

    actingAsUserWithRoles($this->user, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::SHOP_PPC->value, $shop)]);
    expect($permissions->isShopPpc($this->user, $shop))->toBeTrue()
        ->and($permissions->canEditGoogleAds($this->user, $shop))->toBeTrue()
        ->and($permissions->canEditSeo($this->user, $shop))->toBeTrue()
        ->and($this->user->authTo("marketing.{$shop->id}.edit"))->toBeFalse();
    $this->get(route('grp.org.shops.show.marketing.mailshot_settings', [$shop->organisation->slug, $shop->slug]))->assertForbidden();

    actingAsUserWithRoles($this->user, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::CUSTOMER_SERVICE_VIEWER->value, $shop)]);
    expect($permissions->isShopPpc($this->user, $shop))->toBeFalse()
        ->and($permissions->canEditGoogleAds($this->user, $shop))->toBeFalse();

    actingAsUserWithRoles($this->user, $originalRoles);
});

test('delete mailshot template', function (EmailTemplate $emailTemplate) {
    $result = DeleteMailshotTemplate::make()->handle($emailTemplate);

    expect($result)->toBeTrue();
    $this->assertModelMissing($emailTemplate);
})->depends('store mailshot as new template from existing template');

test('UI create mailshot template', function () {
    $response = $this->get(route('grp.org.shops.show.marketing.templates.create', [$this->organisation, $this->shop]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('CreateModel')
            ->has('title')
            ->has('formData')
            ->has('breadcrumbs');
    });
});

test('one-click create newsletter redirects to workshop', function () {
    $outbox = $this->shop->outboxes()->where('type', OutboxCodeEnum::NEWSLETTER)->first();

    $response = $this->post(route('grp.models.outbox.mailshot.store', [$outbox->id]));

    $mailshot = Mailshot::where('outbox_id', $outbox->id)->latest('id')->first();
    expect($mailshot)->not->toBeNull()
        ->and($mailshot->type)->toBe(MailshotTypeEnum::NEWSLETTER)
        ->and($mailshot->subject)->not->toBeEmpty();

    $response->assertRedirect(route('grp.org.shops.show.marketing.newsletters.workshop', [
        $this->organisation->slug,
        $this->shop->slug,
        $mailshot->slug
    ]));
});

test('UI index mailshot templates', function () {
    $response = $this->get(route('grp.org.shops.show.marketing.templates.index', [$this->organisation, $this->shop]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Comms/Templates')
            ->has('title')
            ->has('data')
            ->has('breadcrumbs');
    });
});

test('UI edit mailshot template', function (EmailTemplate $emailTemplate) {
    $response = $this->get(route('grp.org.shops.show.marketing.templates.edit', [$this->organisation, $this->shop, $emailTemplate->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('EditModel')
            ->has('title')
            ->has('formData')
            ->where('formData.blueprint.0.fields.dynamic_block.type', 'toggle')
            ->has('breadcrumbs');
    });
})->depends('update mailshot template');

test('UI show mailshot template workshop', function (EmailTemplate $emailTemplate) {
    $response = $this->get(route('grp.org.shops.show.marketing.templates.workshop', [$this->organisation, $this->shop, $emailTemplate->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Org/Web/Workshop/Mailshot/MailshotTemplateWorkshop')
            ->has('title')
            ->has('builder')
            ->has('snapshot')
            ->has('mergeTags')
            ->where('imagesUploadRoute.name', 'grp.models.email-templates.images.store')
            ->missing('emailEditor')
            ->has('breadcrumbs');
    });
})->depends('update mailshot template');

test('email workshop offers the shop website theme', function (EmailTemplate $emailTemplate) {
    $shop    = $emailTemplate->shop;
    $website = createWebsite($shop);

    expect(GetEmailWebsiteTheme::run(null))->toBeNull();

    $website->update(['published_layout' => [
        ...($website->published_layout ?? []),
        'theme' => [
            'color'     => ['#A57FBC', '#FFFFFF', '#4B5058', '#FFFFFF', '#A57FBC', '#FFFFFF', '#cccccc', '#957A65'],
            'container' => ['properties' => ['text' => ['fontFamily' => "'Raleway', sans-serif"]]],
        ],
    ]]);

    expect(GetEmailWebsiteTheme::run($shop->refresh()))->toBe([
        'color'      => ['#A57FBC', '#FFFFFF', '#4B5058', '#FFFFFF', '#A57FBC', '#FFFFFF', '#cccccc', '#957A65'],
        'fontFamily' => "'Raleway', sans-serif",
    ]);

    $this->get(route('grp.org.shops.show.marketing.templates.workshop', [$shop->organisation->slug, $shop->slug, $emailTemplate->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('websiteTheme.color.0', '#A57FBC')->etc());
})->depends('update mailshot template');

test('email gallery lists shop logos and catalogue images', function (EmailTemplate $emailTemplate) {
    $shop = $emailTemplate->shop;

    $this->getJson(route('grp.json.shop.gallery.logos', ['shop' => $shop->slug]))
        ->assertSuccessful()
        ->assertJsonStructure(['data', 'meta' => ['total'], 'links']);

    $catalogue = $this->getJson(route('grp.json.shop.gallery.catalogue', ['shop' => $shop->slug]))
        ->assertSuccessful()
        ->assertJsonStructure(['data', 'meta' => ['total'], 'links']);

    $firstImageName = $catalogue->json('data.0.name');
    if ($firstImageName) {
        $search = explode(' ', $firstImageName)[0];
        expect(collect($this->getJson(route('grp.json.shop.gallery.catalogue', ['shop' => $shop->slug, 'filter' => ['global' => $search]]))->json('data'))->pluck('name')->map(fn (string $name) => strtolower($name)))
            ->each->toContain(strtolower($search));
    }

    $this->get(route('grp.org.shops.show.marketing.templates.workshop', [$shop->organisation->slug, $shop->slug, $emailTemplate->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('imageCategories.0.route.name', 'grp.json.shop.gallery.logos')
            ->where('imageCategories.1.route.name', 'grp.json.shop.gallery.catalogue')
            ->etc());
})->depends('update mailshot template');

test('upload images to email template from workshop', function (EmailTemplate $emailTemplate) {
    $uploadRoute = route('grp.models.email-templates.images.store', ['emailTemplate' => $emailTemplate->id]);

    $numberEmailImages = $emailTemplate->shop->images()->wherePivot('scope', 'email')->count();

    $response = postJson($uploadRoute, [
        'images' => [UploadedFile::fake()->image('template-hero.png', 20, 20)],
    ])->assertSuccessful();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.source.original'))->toBeString()->not->toBeEmpty()
        ->and($emailTemplate->shop->images()->wherePivot('scope', 'email')->count())->toBe($numberEmailImages + 1);

    postJson($uploadRoute, [
        'images' => [UploadedFile::fake()->create('brochure.pdf', 10, 'application/pdf')],
    ])->assertUnprocessable();
})->depends('update mailshot template');

test('store email video thumbnail with play button from youtube link', function (EmailTemplate $emailTemplate) {
    $youtubeThumbnail = imagecreatetruecolor(1280, 720);
    imagefill($youtubeThumbnail, 0, 0, imagecolorallocate($youtubeThumbnail, 200, 30, 30));
    ob_start();
    imagejpeg($youtubeThumbnail);
    $youtubeThumbnailJpeg = ob_get_clean();

    Http::fake([
        'i.ytimg.com/vi/mJUeplDOmOU/maxresdefault.jpg' => Http::response($youtubeThumbnailJpeg, 200, ['Content-Type' => 'image/jpeg']),
        '*'                                            => Http::response('', 404),
    ]);

    $route = route('grp.models.email-templates.video-thumbnail.store', ['emailTemplate' => $emailTemplate->id]);
    $payload = [
        'video_url'         => 'https://www.youtube.com/watch?v=mJUeplDOmOU&t=10478s',
        'thumbnail_url'     => null,
        'ratio'             => '16-9',
        'show_play_button'  => true,
        'play_button_size'  => 64,
        'play_button_color' => '#000000',
        'play_icon_color'   => '#ffffff',
    ];

    $response = postJson($route, $payload)->assertSuccessful();

    $media = Media::find($response->json('data.id'));
    expect($response->json('data.source.original'))->toBeString()->not->toBeEmpty()
        ->and($media->width)->toBe(1200)
        ->and($media->height)->toBe(675)
        ->and($emailTemplate->shop->images()->where('media.id', $media->id)->wherePivot('scope', 'email')->exists())->toBeTrue();

    postJson($route, [...$payload, 'thumbnail_url' => 'https://169.254.169.254/latest/meta-data/x.jpg'])->assertUnprocessable();
    postJson($route, [...$payload, 'play_button_color' => 'red'])->assertUnprocessable();
})->depends('update mailshot template');

test('index mailshot from other store templates excludes own shop', function (Shop $shop, Mailshot $mailshot) {
    $mailshot = createMailshotWithPublishedEmail($shop, $mailshot);
    $mailshot->update([
        'state'   => MailshotStateEnum::SENT,
        'sent_at' => now(),
    ]);
    $mailshot->email->liveSnapshot->update(['builder' => \App\Enums\Helpers\Snapshot\SnapshotBuilderEnum::BEEFREE]);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-other-store-templates', []);
    $fakeRoute->name('grp.json.mailshot.other-store-templates');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $otherShopResults = IndexMailshotFromOtherStoreTemplates::make()->handle($shop);

    expect($otherShopResults->pluck('id'))->not->toContain($mailshot->id);
})->depends('outbox seeded when shop created', 'create mailshot with recipe for filters');

test('index previous mailshot templates includes own shop sent mailshots', function (Shop $shop, Mailshot $mailshot) {
    $mailshot->update([
        'state'   => MailshotStateEnum::SENT,
        'sent_at' => now(),
    ]);
    $mailshot->email->liveSnapshot->update(['builder' => \App\Enums\Helpers\Snapshot\SnapshotBuilderEnum::BEEFREE]);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-previous-templates', []);
    $fakeRoute->name('grp.json.mailshot.previous-templates');
    app('request')->setRouteResolver(fn () => $fakeRoute);
    app('request')->merge(['perPage' => 1000]);

    $ownShopResults = IndexPreviousMailshotTemplates::make()->handle($shop);

    expect($ownShopResults->pluck('id'))->toContain($mailshot->id);
})->depends('outbox seeded when shop created', 'create mailshot with recipe for filters');

test('UI show mailshot recipients', function (Mailshot $mailshot) {
    $this->withoutExceptionHandling();

    $response = $this->get(route('grp.org.shops.show.marketing.mailshots.recipients', [$this->organisation, $this->shop, $mailshot->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Comms/MailshotRecipients')
            ->has('title')
            ->has('filtersStructure')
            ->has('filters')
            ->has('estimatedRecipients')
            ->has('breadcrumbs');
    });
})->depends('create mailshot with recipe for filters');

test('UI show mailshot', function (Mailshot $mailshot) {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.shops.show.marketing.mailshots.show', [$this->organisation, $this->shop, $mailshot->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Comms/Mailshot')
            ->has('title')
            ->has('tabs')
            ->has('status')
            ->has('estimatedRecipients')
            ->has('breadcrumbs')
            ->missing('ownShopTemplates')
            ->missing('otherShopTemplates');
    });
})->depends('create mailshot with recipe for filters');

test('index mailshot recipients', function (Mailshot $mailshot) {
    $recipient       = StoreCustomer::make()->action($mailshot->shop, Customer::factory()->definition());
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
        $mailshot,
        $recipient,
        ['email_address' => 'index-recipient@example.com']
    );
    $channel = \App\Actions\Comms\EmailDeliveryChannel\StoreEmailDeliveryChannel::run($mailshot, [
        'state' => \App\Enums\Comms\EmailDeliveryChannel\EmailDeliveryChannelStateEnum::IN_PROCESS->value,
    ]);

    StoreMailshotRecipient::make()->handle($mailshot, [
        'dispatched_email_id' => $dispatchedEmail->id,
        'recipient_type'      => 'Customer',
        'recipient_id'        => $recipient->id,
        'recipient_name'      => $recipient->name,
        'channel'             => $channel->id,
    ]);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-mailshot-recipients', []);
    $fakeRoute->name('grp.json.mailshot.recipients');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $recipients = IndexMailshotRecipients::make()->handle($mailshot);

    expect($recipients->total())->toBeGreaterThanOrEqual(1);
})->depends('create mailshot with recipe for filters');

test('process outbox time series records', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    ProcessOutboxTimeSeriesRecords::run(
        $outbox->id,
        TimeSeriesFrequencyEnum::DAILY,
        now()->subDay()->toDateString(),
        now()->toDateString()
    );

    expect($outbox->timeSeries()->count())->toBeGreaterThanOrEqual(1);
});

test('outbox time series drops a day whose dispatched emails are gone', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
    $day    = now()->subDay()->startOfDay();

    $emailId = DB::table('dispatched_emails')->insertGetId([
        'outbox_id'  => $outbox->id,
        'state'      => 'sent',
        'data'       => '{}',
        'created_at' => $day->copy()->addHours(9),
        'updated_at' => now(),
    ]);

    $process = fn () => ProcessOutboxTimeSeriesRecords::run(
        $outbox->id,
        TimeSeriesFrequencyEnum::DAILY,
        $day->toDateString(),
        $day->toDateString()
    );

    $records = fn () => DB::table('outbox_time_series as ts')
        ->join('outbox_time_series_records as r', 'r.outbox_time_series_id', '=', 'ts.id')
        ->where('ts.outbox_id', $outbox->id)
        ->where('ts.frequency', TimeSeriesFrequencyEnum::DAILY->value)
        ->where('r.period', $day->format('Y-m-d'))
        ->pluck('r.dispatched_emails')
        ->all();

    $process();

    expect($records())->toBe([1]);

    DB::table('dispatched_emails')->where('id', $emailId)->delete();

    $process();

    expect($records())->toBe([]);
});

test('process outbox time series records with bogus outbox id returns early', function () {
    ProcessOutboxTimeSeriesRecords::run(
        30000,
        TimeSeriesFrequencyEnum::DAILY,
        now()->subDay()->toDateString(),
        now()->toDateString()
    );

    expect(true)->toBeTrue();
});

test('outbox weekly time series groups a week that spans new year by its iso year', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
    $daily  = $outbox->timeSeries()->firstOrCreate(['frequency' => TimeSeriesFrequencyEnum::DAILY], []);

    foreach (['2026-12-29' => 3, '2027-01-02' => 4] as $day => $dispatched) {
        $daily->records()->create([
            'period'            => $day,
            'frequency'         => TimeSeriesFrequencyEnum::DAILY->singleLetter(),
            'from'              => Carbon::parse($day)->startOfDay(),
            'to'                => Carbon::parse($day)->endOfDay(),
            'dispatched_emails' => $dispatched,
        ]);
    }

    ProcessOutboxTimeSeriesRecords::run($outbox->id, TimeSeriesFrequencyEnum::WEEKLY, '2026-12-29', '2027-01-02');

    $weekly = $outbox->timeSeries()->where('frequency', TimeSeriesFrequencyEnum::WEEKLY)->firstOrFail()->records()->sole();

    expect($weekly->period)->toBe('2026 W53')
        ->and(Carbon::parse($weekly->from)->toDateString())->toBe('2026-12-28')
        ->and($weekly->dispatched_emails)->toBe(7);
});

test('nightly outbox reprocessing rebuilds last week when its window reaches back into it', function () {
    $outbox  = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
    $sunday  = now()->subWeek()->endOfWeek()->startOfDay();
    $tuesday = $sunday->copy()->addDays(2);

    DB::table('dispatched_emails')->insert([
        'outbox_id'  => $outbox->id,
        'state'      => 'sent',
        'data'       => '{}',
        'created_at' => $sunday->copy()->addHours(9),
        'updated_at' => now(),
    ]);

    RedoDailyInvoiceTimeSeries::run($tuesday->toDateString());

    $lastWeek = $outbox->timeSeries()->where('frequency', TimeSeriesFrequencyEnum::WEEKLY)->firstOrFail()
        ->records()->where('period', $sunday->isoWeekYear.' W'.str_pad($sunday->isoWeek(), 2, '0', STR_PAD_LEFT))->sole();

    expect($lastWeek->dispatched_emails)->toBe(1);
});

test('outbox hydrate time series number records', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $timeSeries = $outbox->timeSeries()->firstOrCreate(
        ['frequency' => TimeSeriesFrequencyEnum::DAILY],
        []
    );

    OutboxHydrateTimeSeriesNumberRecords::run($timeSeries->id);
    $timeSeries->refresh();

    expect($timeSeries->number_records)->toBeGreaterThanOrEqual(0);
});

test('outbox hydrate time series number records with bogus id returns early', function () {
    OutboxHydrateTimeSeriesNumberRecords::run(30000);

    expect(true)->toBeTrue();
});

test('redo outbox time series with no outbox id returns early', function () {
    RedoOutboxTimeSeries::make()->handle(null);

    expect(true)->toBeTrue();
});

test('redo outbox time series with bogus outbox id returns early', function () {
    RedoOutboxTimeSeries::make()->handle(30000);

    expect(true)->toBeTrue();
});

test('redo outbox time series with no dispatched emails returns early', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    RedoOutboxTimeSeries::make()->handle($outbox->id);

    expect(true)->toBeTrue();
});

test('redo outbox time series with explicit range dispatches synchronously', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    RedoOutboxTimeSeries::make()->handle(
        $outbox->id,
        now()->subDay()->toDateString(),
        now()->toDateString()
    );

    expect($outbox->timeSeries()->count())->toBeGreaterThanOrEqual(1);
});

test('store workshop outbox template', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $modelData = [
        'name'   => 'Test Template',
        'layout' => ['body' => 'Test'],
    ];
    $emailTemplate = StoreWorkshopOutboxTemplate::make()->action($outbox, $modelData);

    expect($emailTemplate)->toBeInstanceOf(\App\Models\Comms\EmailTemplate::class)
        ->and($emailTemplate->name)->toBe('Test Template');
});

test('update workshop outbox creates then updates unpublished snapshot', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $outbox = UpdateWorkshopOutbox::make()->handle($outbox, ['layout' => '{"test":1}']);

    expect($outbox)->toBeInstanceOf(Outbox::class)
        ->and($outbox->emailOngoingRun->email->unpublishedSnapshot)->not->toBeNull();

    $outbox = UpdateWorkshopOutbox::make()->handle($outbox, ['layout' => '{"test":2}']);

    expect($outbox)->toBeInstanceOf(Outbox::class);
});

test('get outbox merge tag by outbox for oos in order notification', function () {
    $outbox = $this->shop->outboxes()->where('code', OutboxCode::OOS_IN_ORDER_NOTIFICATION->value)->first();

    $tags = GetOutboxMergeTagByOutbox::run($outbox);

    expect($tags)->toBeArray();
});

test('get outbox merge tag by outbox for review reminder', function () {
    $outbox = $this->shop->outboxes()->where('code', OutboxCode::REVIEW_REMINDER->value)->first();

    $tags = GetOutboxMergeTagByOutbox::run($outbox);

    expect($tags)->toBeArray();
});

test('get outbox merge tag by outbox default branch', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $tags = GetOutboxMergeTagByOutbox::run($outbox);

    expect($tags)->toBeArray();
});

test('get outbox showcase for user notification outbox', function () {
    $orgPostRoom = StoreOrgPostRoom::make()->action($this->group->postRooms()->first(), $this->organisation, []);
    $outbox = StoreOutbox::make()->action(
        $orgPostRoom,
        $this->shop,
        [
            'code'    => OutboxCode::SEND_INVOICE_TO_CUSTOMER,
            'type'    => OutboxTypeEnum::USER_NOTIFICATION,
            'state'   => OutboxStateEnum::ACTIVE,
            'name'    => 'showcase user notification',
            'builder' => \App\Enums\Comms\Outbox\OutboxBuilderEnum::BEEFREE,
        ]
    );

    $showcase = GetOutboxShowcase::run($outbox);

    expect($showcase)->toBeArray()
        ->and($showcase['has_user_subscribers'])->toBeTrue();
});

test('UI outbox workshop', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
    $outbox = UpdateOutbox::make()->action($outbox, ['days_after' => 7]);
    $outbox = PublishOutbox::make()->action($outbox, [
        'layout'          => '{}',
        'compiled_layout' => '<div>test</div>',
    ]);

    $response = $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.workshop', [
        $this->organisation->slug,
        $this->shop->slug,
        $outbox->slug,
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Org/Web/Workshop/Outbox/OutboxWorkshop');
    });
});

test('UI edit outbox in shop for reorder reminder', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $response = $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.edit', [
        $this->organisation->slug,
        $this->shop->slug,
        $outbox->slug,
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('EditModel')
            ->has('formData', fn (AssertableInertia $page) => $page->has('blueprint')->etc());
    });
});

test('UI edit outbox in shop for basket low stock', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::BASKET_LOW_STOCK);

    $response = $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.edit', [
        $this->organisation->slug,
        $this->shop->slug,
        $outbox->slug,
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('EditModel')
            ->has('formData', fn (AssertableInertia $page) => $page->has('blueprint')->etc());
    });
});

test('get outbox users', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $users = GetOutboxUsers::make()->handle($outbox);

    expect($users)->toBeInstanceOf(\Illuminate\Contracts\Pagination\LengthAwarePaginator::class);
});

test('store many outbox has subscriber', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $subscribers = StoreManyOutboxHasSubscriber::make()->handle($outbox, [
        'external_emails' => ['many-subscriber-1@example.com', 'many-subscriber-2@example.com'],
    ]);

    expect($subscribers)->toHaveCount(2);
});

test('index reorder email bulk runs', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-reorder-email-bulk-runs', []);
    $fakeRoute->name('grp.json.outbox.reorder-email-bulk-runs');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $bulkRuns = IndexOutboxEmailBulkRuns::make()->handle($outbox);

    expect($bulkRuns)->toBeInstanceOf(\Illuminate\Contracts\Pagination\LengthAwarePaginator::class);
});

test('UI show outbox email runs tab', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

    $response = $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $outbox->slug,
        'tab' => 'email_runs',
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Comms/Outbox');
    });
});

test('send review reminder email', function () {
    [$orgStocks, $product] = createProduct($this->shop);
    $order = createOrder($this->customer, $product);

    $outbox = $this->shop->outboxes()->where('code', OutboxCode::REVIEW_REMINDER->value)->first();
    $outbox = UpdateOutbox::make()->action($outbox, [
        'days_after'    => 10,
        'is_applicable' => true,
    ]);
    $outbox = PublishOutbox::make()->action($outbox, [
        'layout'          => '{}',
        'compiled_layout' => '<div>test</div>',
    ]);

    $order->update([
        'state'         => OrderStateEnum::DISPATCHED,
        'dispatched_at' => now()->subDays(10)->endOfDay(),
    ]);

    RunReviewReminderEmailBulkRuns::run();
    $outbox->refresh();

    expect($outbox->emailBulkRuns()->count())->toBeGreaterThanOrEqual(1);
});

test('customer unsubscribed from review requests gets no review reminder', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order    = StoreOrder::make()->action($customer, [
        'reference'        => 'REVIEW-'.$customer->id,
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'billing_address'  => new Address(Address::factory()->definition()),
    ]);

    UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_review_reminder' => false]);
    expect($customer->comms->refresh()->review_reminder_unsubscribed_at)->not->toBeNull()
        ->and(collect(CustomerResource::make($customer->refresh())->getArray()['email_subscriptions']['subscriptions'])->pluck('field'))
        ->toContain('is_subscribed_to_review_reminder');

    $outbox = $this->shop->outboxes()->where('code', OutboxCode::REVIEW_REMINDER->value)->first();
    $outbox->update(['days_after' => 10, 'last_sent_at' => null]);
    $order->update([
        'state'         => OrderStateEnum::DISPATCHED,
        'dispatched_at' => now()->subDays(10)->endOfDay(),
    ]);

    PublishOutbox::make()->action($outbox, ['layout' => '{}', 'compiled_layout' => '<div>test</div>']);
    ProcessReviewReminderPerOutbox::run($outbox);

    expect(DB::table('email_bulk_run_recipients')->where('recipient_type', 'Customer')->where('recipient_id', $customer->id)->exists())->toBeFalse();

    UpdateCustomerComms::run($customer->comms, ['is_subscribed_to_review_reminder' => true]);
    $outbox->update(['last_sent_at' => null]);
    ProcessReviewReminderPerOutbox::run($outbox);

    expect(DB::table('email_bulk_run_recipients')->where('recipient_type', 'Customer')->where('recipient_id', $customer->id)->exists())->toBeTrue();
});

test('cannot activate review reminder outbox without days_after', function () {
    $outbox = $this->shop->outboxes()->where('code', OutboxCode::REVIEW_REMINDER->value)->first();
    $outbox->update(['days_after' => null, 'state' => OutboxStateEnum::IN_PROCESS]);

    expect(fn () => UpdateOutbox::make()->action($outbox, [
        'state' => OutboxStateEnum::ACTIVE,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(fn () => PublishOutbox::make()->action($outbox, [
        'layout'          => '{}',
        'compiled_layout' => '<div>test</div>',
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    $outbox = UpdateOutbox::make()->action($outbox, [
        'state'      => OutboxStateEnum::ACTIVE,
        'days_after' => 5,
    ]);
    expect($outbox->state)->toBe(OutboxStateEnum::ACTIVE)
        ->and($outbox->days_after)->toBe(5);
});

test('the outbox state toggle switches it between active and suspended', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::ORDER_CONFIRMATION);

    expect(UpdateOutbox::make()->action($outbox, ['state' => false])->state)->toBe(OutboxStateEnum::SUSPENDED)
        ->and(UpdateOutbox::make()->action($outbox, ['state' => true])->state)->toBe(OutboxStateEnum::ACTIVE);
});

test('outbox showcase returns email funnel stats', function () {
    $outbox = $this->shop->outboxes()->where('code', OutboxCode::REVIEW_REMINDER->value)->first();

    $showcase = GetOutboxShowcase::run($outbox);

    $funnel = $showcase['dashboard_stats']['widgets']['components'][0]['data']['funnel'];
    expect(collect($funnel)->pluck('key')->all())->toBe(['sent', 'delivered', 'opened', 'clicked'])
        ->and($showcase['dashboard_stats']['widgets']['components'][0]['data']['issues'])->toBeArray();
});

test('process review reminder recipients returns early when bulk run not found', function () {
    ProcessReviewReminderRecipients::run(999999999, []);

    expect(true)->toBeTrue();
});

test('process review reminder recipients skips orders that no longer exist', function () {
    expect((new ProcessReviewReminderRecipients())->generateReviewLinks('999999999'))->toBe('');
});

test('run review reminder email bulk runs with no active outboxes', function () {
    RunReviewReminderEmailBulkRuns::run();

    expect(true)->toBeTrue();
});

test('process price change recipients returns early with null bulk run id', function () {
    ProcessPriceChangeRecipients::run(null, []);

    expect(true)->toBeTrue();
});

test('process price change recipients generates product links', function () {
    $links = (new ProcessPriceChangeRecipients())->generateProductLinks('999999999');

    expect($links)->toBeString();
});

test('process price change recipients creates recipient for real customer', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::PRICE_CHANGE_NOTIFICATION);
    if (!$outbox->emailOngoingRun->email?->liveSnapshot?->compiled_layout) {
        PublishOutbox::make()->action($outbox, ['layout' => '{}', 'compiled_layout' => '<div>test</div>']);
        $outbox->refresh();
    }
    [, $product] = createProduct($this->shop);
    $emailBulkRun = StoreEmailBulkRun::make()->action($outbox->emailOngoingRun, [
        'subject' => 'Price change',
        'state'   => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING,
    ], strict: false);

    ProcessPriceChangeRecipients::run($emailBulkRun->id, [
        ['id' => $this->customer->id, 'product_ids' => (string) $product->id],
    ]);

    expect($emailBulkRun->recipients()->count())->toBe(1);
});

test('run price change notification email bulk runs with no active outboxes', function () {
    RunPriceChangeNotificationEmailBulkRuns::run();

    expect(true)->toBeTrue();
});

function createOutboxDirectly(Shop $shop, \App\Enums\Comms\Outbox\OutboxCodeEnum $case): Outbox
{
    $existing = $shop->outboxes()->where('code', $case->value)->first();
    if ($existing) {
        return $existing;
    }

    $postRoom    = \App\Models\Comms\PostRoom::where('code', $case->postRoomCode()->value)->first();
    $orgPostRoom = StoreOrgPostRoom::make()->action($postRoom, $shop->organisation, []);

    $outbox = StoreOutbox::make()->action($orgPostRoom, $shop, [
        'code'       => $case,
        'type'       => $case->type(),
        'state'      => OutboxStateEnum::IN_PROCESS,
        'name'       => $case->label(),
        'model_type' => $case->modelType(),
        'builder'    => \App\Enums\Comms\Outbox\OutboxBuilderEnum::BEEFREE,
    ]);

    (new class () {
        use \App\Actions\Traits\WithOutboxBuilder;
    })->setEmailOngoingRuns($outbox, $case, $shop);

    return $outbox->refresh();
}

test('process price change per outbox returns early when shop is not aiku', function () {
    $this->shop->update(['is_aiku' => false]);
    $outbox = createOutboxDirectly($this->shop, OutboxCode::PRICE_CHANGE_NOTIFICATION);
    $outbox = PublishOutbox::make()->action($outbox, [
        'layout'          => '{}',
        'compiled_layout' => '<div>test</div>',
    ]);

    expect($this->shop->is_aiku)->toBeFalse();

    $before = $outbox->emailBulkRuns()->count();
    ProcessPriceChangePerOutbox::run($outbox);

    expect($outbox->emailBulkRuns()->count())->toBe($before);
});

test('process price change per outbox with is_aiku shop and no recipients', function () {
    $this->shop->update(['is_aiku' => true]);
    $outbox = createOutboxDirectly($this->shop, OutboxCode::PRICE_CHANGE_NOTIFICATION);
    $outbox = PublishOutbox::make()->action($outbox, [
        'layout'          => '{}',
        'compiled_layout' => '<div>test</div>',
    ]);

    $before = $outbox->emailBulkRuns()->count();
    ProcessPriceChangePerOutbox::run($outbox);

    expect($outbox->emailBulkRuns()->count())->toBe($before);

    $this->shop->update(['is_aiku' => false]);
});

test('process out of stock in order recipients returns early with null bulk run id', function () {
    ProcessOutOfStockInOrderRecipients::run(null, []);

    expect(true)->toBeTrue();
});

test('process out of stock in order recipients generates product links', function () {
    $links = (new ProcessOutOfStockInOrderRecipients())->generateProductLinks('999999999');

    expect($links)->toBeString();
});

test('process out of stock in order recipients creates recipient for real customer', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::OOS_IN_ORDER_NOTIFICATION);
    if (!$outbox->emailOngoingRun->email?->liveSnapshot?->compiled_layout) {
        PublishOutbox::make()->action($outbox, ['layout' => '{}', 'compiled_layout' => '<div>test</div>']);
        $outbox->refresh();
    }
    [, $product] = createProduct($this->shop);
    $emailBulkRun = StoreEmailBulkRun::make()->action($outbox->emailOngoingRun, [
        'subject' => 'Out of stock in order',
        'state'   => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING,
    ], strict: false);

    ProcessOutOfStockInOrderRecipients::run($emailBulkRun->id, [
        ['id' => $this->customer->id, 'product_ids' => (string) $product->id],
    ]);

    expect($emailBulkRun->recipients()->count())->toBe(1);
});

test('run out of stock in order email bulk runs with no active outboxes', function () {
    RunOutOfStockInOrderEmailBulkRuns::run();

    expect(true)->toBeTrue();
});

test('process out of stock in order per outbox returns early when shop is not aiku', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::OOS_IN_ORDER_NOTIFICATION);
    $outbox = UpdateOutbox::make()->action($outbox, ['interval' => 24]);
    $outbox = PublishOutbox::make()->action($outbox, [
        'layout'          => '{}',
        'compiled_layout' => '<div>test</div>',
    ]);

    $before = $outbox->emailBulkRuns()->count();
    ProcessOutOfStockInOrderPerOutbox::run($outbox);

    expect($outbox->emailBulkRuns()->count())->toBe($before);
});

test('process basket low stock recipients returns early with null bulk run id', function () {
    ProcessBasketLowStockRecipients::run(null, []);

    expect(true)->toBeTrue();
});

test('process basket low stock recipients generates product links', function () {
    $links = (new ProcessBasketLowStockRecipients())->generateProductLinks('999999999');

    expect($links)->toBeString();
});

test('process basket low stock recipients creates recipient for real customer', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::BASKET_LOW_STOCK);
    if (!$outbox->emailOngoingRun->email?->liveSnapshot?->compiled_layout) {
        PublishOutbox::make()->action($outbox, ['layout' => '{}', 'compiled_layout' => '<div>test</div>']);
        $outbox->refresh();
    }
    [, $product] = createProduct($this->shop);
    $emailBulkRun = StoreEmailBulkRun::make()->action($outbox->emailOngoingRun, [
        'subject' => 'Low stock in basket',
        'state'   => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING,
    ], strict: false);

    ProcessBasketLowStockRecipients::run($emailBulkRun->id, [
        ['id' => $this->customer->id, 'product_ids' => (string) $product->id],
    ]);

    expect($emailBulkRun->recipients()->count())->toBe(1);
});

test('run basket low stock email bulk runs with no active outboxes', function () {
    RunBasketLowStockEmailBulkRuns::run();

    expect(true)->toBeTrue();
});

test('process low stock in basket per outbox returns early when shop is not aiku', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::BASKET_LOW_STOCK);
    $outbox = UpdateOutbox::make()->action($outbox, ['interval' => 24, 'threshold' => 5]);
    $outbox = PublishOutbox::make()->action($outbox, [
        'layout'          => '{}',
        'compiled_layout' => '<div>test</div>',
    ]);

    $before = $outbox->emailBulkRuns()->count();
    ProcessLowStockInBasketPerOutbox::run($outbox);

    expect($outbox->emailBulkRuns()->count())->toBe($before);
});

test('process back in stock recipient returns early with null bulk run id', function () {
    ProcessBackInStockRecipient::run(null, []);

    expect(true)->toBeTrue();
});

test('process back in stock recipient creates recipient for real customer', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::OOS_NOTIFICATION);
    if (!$outbox->emailOngoingRun->email?->liveSnapshot?->compiled_layout) {
        PublishOutbox::make()->action($outbox, ['layout' => '{}', 'compiled_layout' => '<div>test</div>']);
        $outbox->refresh();
    }
    [, $product] = createProduct($this->shop);
    $reminder = \App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder::make()->action($this->customer, $product, [], strict: false);
    $emailBulkRun = StoreEmailBulkRun::make()->action($outbox->emailOngoingRun, [
        'subject' => 'Back in stock',
        'state'   => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING,
    ], strict: false);

    ProcessBackInStockRecipient::run($emailBulkRun->id, [
        ['id' => $this->customer->id, 'product_ids' => (string) $product->id, 'reminder_ids' => (string) $reminder->id],
    ]);

    expect($emailBulkRun->recipients()->count())->toBe(1);
});

test('run back in stock email bulk runs with no active outboxes', function () {
    RunBackInStockEmailBulkRuns::run();

    expect(true)->toBeTrue();
});

test('process back in stock per outbox returns early when shop is not aiku', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::OOS_NOTIFICATION);
    $outbox = PublishOutbox::make()->action($outbox, [
        'layout'          => '{}',
        'compiled_layout' => '<div>test</div>',
    ]);

    $before = $outbox->emailBulkRuns()->count();
    ProcessBackInStockPerOutbox::run($outbox);

    expect($outbox->emailBulkRuns()->count())->toBe($before);
});

test('back in stock email picks products restocked in the last week even after a later run, and leaves older restocks', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $outbox = createOutboxDirectly($this->shop, OutboxCode::OOS_NOTIFICATION);
    $outbox->update(['last_sent_at' => now()]);
    $this->shop->update(['is_aiku' => true]);
    \Illuminate\Support\Facades\DB::table('back_in_stock_reminders')->where('shop_id', $this->shop->id)->delete();

    [, $product] = createProduct($this->shop);
    BackInStockReminder::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'customer_id'     => $this->customer->id,
        'product_id'      => $product->id,
        'created_at'      => now()->subDays(20),
    ]);
    \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)->update(['available_quantity' => 10, 'deleted_at' => null, 'back_in_stock_since' => now()->subDays(10)]);

    ProcessBackInStockPerOutbox::run($outbox->fresh());
    ProcessBackInStockRecipient::assertNotPushed();

    \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)->update(['back_in_stock_since' => now()->subDays(2)]);
    ProcessBackInStockPerOutbox::run($outbox->fresh());
    ProcessBackInStockRecipient::assertPushed(1);

    $this->shop->update(['is_aiku' => false]);
});

test('abandoned cart reminders follow the last change of the basket, in order and once each', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $this->shop->update(['is_aiku' => true]);

    $customer    = StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition());
    [, $product] = createProduct($this->shop);
    $order       = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, []);
    $transaction = \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->currentHistoricProduct, ['quantity_ordered' => 1]);
    $customer->comms()->update(['is_subscribed_to_abandoned_cart' => true]);

    expect($order->id)->not->toBe($customer->id);
    ProcessAbandonedCartReminderRecipients::partialMock()
        ->shouldReceive('generateRecoveryContent')
        ->times(3)
        ->with($order->id)
        ->andReturn('basket lines');

    $start = \Illuminate\Support\Carbon::parse(ProcessAbandonedCartReminderPerOutbox::FRESH_START);
    DB::table('customers')->where('id', $customer->id)->update(['current_order_in_basket_id' => $order->id]);
    DB::table('orders')->where('id', $order->id)->update(['created_at' => $start->copy()->subYear(), 'updated_by_customer_at' => $start]);
    DB::table('transactions')->where('id', $transaction->id)->update(['created_at' => $start->copy()->subYear()]);

    $outboxes = collect([1 => 3, 2 => 24, 3 => 72])->map(function (int $interval, int $number) {
        $outbox = createOutboxDirectly($this->shop, OutboxCode::from("abandoned_cart_reminder_$number"));
        $outbox->update(['state' => OutboxStateEnum::ACTIVE, 'is_applicable' => true, 'interval' => $interval, 'last_sent_at' => now()]);

        return $outbox;
    });

    $isDue = fn (int $number) => ProcessAbandonedCartReminderPerOutbox::make()->recipientsQuery($outboxes[$number]->fresh())->pluck('customers.id')->contains($customer->id);
    $due   = fn () => array_values(array_filter([1, 2, 3], $isDue));
    $send  = function (int $number) use ($outboxes, $customer, $order) {
        ProcessAbandonedCartReminderPerOutbox::run($outboxes[$number]->fresh());
        $emailBulkRunId = $outboxes[$number]->emailBulkRuns()->latest('id')->value('id');
        $recipients     = [['id' => $customer->id, 'order_id' => $order->id]];
        ProcessAbandonedCartReminderRecipients::run($emailBulkRunId, $recipients);
        ProcessAbandonedCartReminderRecipients::run($emailBulkRunId, $recipients);
    };
    $sent = fn (int $number) => $customer->dispatchedEmails()->where('outbox_id', $outboxes[$number]->id)->count();

    $this->travelTo($start->copy()->addHours(2));
    expect($due())->toBe([]);

    $this->travelTo($start->copy()->addDays(5));
    DB::table('orders')->where('id', $order->id)->update(['updated_by_customer_at' => $start->copy()->subSecond()]);
    expect($due())->toBe([]);
    DB::table('orders')->where('id', $order->id)->update(['updated_by_customer_at' => $start]);
    expect($due())->toBe([1]);
    $send(1);
    expect($sent(1))->toBe(1)->and($due())->toBe([]);

    $firstReminder = $customer->dispatchedEmails()->where('outbox_id', $outboxes[1]->id)->first();
    expect(data_get($firstReminder->data, 'additional_data.abandoned_cart_items'))->toBe('basket lines');
    DB::table('dispatched_emails')->where('id', $firstReminder->id)->update(['created_at' => $start->copy()->subDays(3)]);
    expect($due())->toBe([1]);
    $send(1);
    expect($sent(1))->toBe(1);
    DB::table('dispatched_emails')->where('id', $firstReminder->id)->update(['created_at' => now()]);

    $this->travelTo($start->copy()->addDays(5)->addHours(20));
    expect($due())->toBe([]);

    $this->travelTo($start->copy()->addDays(5)->addHours(22));
    expect($due())->toBe([]);

    $changedAt = now();
    DB::table('orders')->where('id', $order->id)->update(['updated_by_customer_at' => $changedAt]);
    $this->travelTo($changedAt->copy()->addHours(25));
    expect($due())->toBe([]);
    $this->travelTo($changedAt->copy()->addHours(27));
    expect($due())->toBe([2]);
    $send(2);
    expect($sent(2))->toBe(1);

    $this->travelTo($changedAt->copy()->addHours(74));
    expect($due())->toBe([]);
    $this->travelTo($changedAt->copy()->addHours(76));
    expect($due())->toBe([3]);
    DB::table('dispatched_emails')->where('id', $firstReminder->id)->update(['created_at' => $start->copy()->subDays(30)]);
    expect($due())->toBe([3]);
    $send(3);
    expect($sent(3))->toBe(1)->and($due())->toBe([]);

    $this->travelTo($start->copy()->addDays(17));
    expect($due())->toBe([]);
    DB::table('orders')->where('id', $order->id)->update(['updated_by_customer_at' => now()->subDay()]);
    expect($due())->toBe([1]);

    DB::table('transactions')->where('id', $transaction->id)->update(['deleted_at' => now()]);
    expect($due())->toBe([]);
    DB::table('transactions')->where('id', $transaction->id)->update(['deleted_at' => null]);

    $customer->comms()->update(['is_subscribed_to_abandoned_cart' => false]);
    expect($due())->toBe([]);
    $customer->comms()->update(['is_subscribed_to_abandoned_cart' => true]);

    DB::table('orders')->where('id', $order->id)->update(['state' => OrderStateEnum::SUBMITTED->value]);
    expect($due())->toBe([]);
    DB::table('orders')->where('id', $order->id)->update(['state' => OrderStateEnum::CREATING->value]);

    DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subHours(5), 'updated_by_customer_at' => now()->subHours(4)]);
    expect($due())->toBe([1]);

    DB::table('orders')->where('id', $order->id)->update(['created_at' => $start->copy()->subYear(), 'updated_by_customer_at' => now()->subDays(20)]);
    expect($due())->toBe([]);

    $this->travelBack();
    ProcessAbandonedCartReminderRecipients::clearFake();
    $this->shop->update(['is_aiku' => false]);
});

test('bulk update back in stock reminder snapshot with empty array is a no-op', function () {
    BulkUpdateBackInStockReminderSnapshot::run([]);

    expect(true)->toBeTrue();
});

test('bulk update back in stock reminder snapshot updates reminder_sent_at', function () {
    [$orgStocks, $product] = createProduct($this->shop);

    $reminder = BackInStockReminder::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'customer_id'     => $this->customer->id,
        'product_id'      => $product->id,
    ]);

    $snapshot = BackInStockReminderSnapshot::create([
        'group_id'                  => $this->group->id,
        'organisation_id'           => $this->organisation->id,
        'shop_id'                   => $this->shop->id,
        'customer_id'               => $this->customer->id,
        'product_id'                => $product->id,
        'back_in_stock_reminder_id' => $reminder->id,
    ]);

    BulkUpdateBackInStockReminderSnapshot::run([$reminder->id]);
    $snapshot->refresh();

    expect($snapshot->reminder_sent_at)->not->toBeNull();

    return $reminder;
});

test('update back in stock reminder snapshot directly', function (BackInStockReminder $reminder) {
    $updated = UpdateBackInStockReminderSnapshot::make()->action($reminder->id, ['reminder_sent_at' => now()]);

    expect($updated)->toBeInstanceOf(BackInStockReminderSnapshot::class)
        ->and($updated->reminder_sent_at)->not->toBeNull();
})->depends('bulk update back in stock reminder snapshot updates reminder_sent_at');

test('bulk delete back in stock reminder with empty array is a no-op', function () {
    BulkDeleteBackInStockReminder::run([]);

    expect(true)->toBeTrue();
});

test('bulk delete back in stock reminder deletes reminder', function () {
    [$orgStocks, $product] = createProduct($this->shop);

    $reminder = BackInStockReminder::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'customer_id'     => $this->customer->id,
        'product_id'      => $product->id,
    ]);

    BulkDeleteBackInStockReminder::run([$reminder->id]);

    expect(BackInStockReminder::find($reminder->id))->toBeNull();
});

test('process credit balance notification does nothing when no credit transactions', function () {
    ProcessCreditBalanceNotification::make()->handle($this->customer);

    expect(true)->toBeTrue();
});

test('credit balance email to customer is only sent when the credit explains itself', function (array $explanation, bool $isSent) {
    Queue::fake();

    \App\Actions\Accounting\CreditTransaction\StoreCreditTransaction::make()->action($this->customer, [
        'amount' => 10,
        'type'   => \App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum::FROM_EXCESS,
        ...$explanation,
    ]);

    if ($isSent) {
        \App\Actions\Comms\Email\SendCreditBalanceEmailToCustomer::assertPushed();
    } else {
        \App\Actions\Comms\Email\SendCreditBalanceEmailToCustomer::assertNotPushed();
    }
    \App\Actions\Comms\Email\SendCreditBalanceEmailToUser::assertPushed();
})->with([
    'unexplained' => [[], false],
    'with notes'  => [['notes' => 'Refund for items not shipped in order X1'], true],
]);

test('credit balance email without a reason gives its note as the reason, so a template with only a reason tag still names the order', function () {
    Queue::fake();

    \App\Actions\Accounting\CreditTransaction\StoreCreditTransaction::make()->action($this->customer, [
        'amount' => 10,
        'type'   => \App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum::PAY_RETURN,
        'notes'  => 'Refund for order #DES123. Money returned as store credit.',
    ]);

    \App\Actions\Comms\Email\SendCreditBalanceEmailToCustomer::assertPushed(function ($action, $arguments) {
        return $arguments[1]['payment_reason'] === 'Refund for order #DES123. Money returned as store credit.';
    });
});

test('credit balance email to customer is not sent when the money is refunded to the original payment', function () {
    Queue::fake();

    \App\Actions\Accounting\CreditTransaction\StoreCreditTransaction::make()->action($this->customer, [
        'amount' => 10,
        'type'   => \App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum::MONEY_BACK,
        'reason' => \App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum::ORDER_CANCELLED,
        'notes'  => 'Order #X1 cancelled. Money to be refunded to the original payment method.',
    ], notifyCustomer: false);

    \App\Actions\Comms\Email\SendCreditBalanceEmailToCustomer::assertNotPushed();
    \App\Actions\Comms\Email\SendCreditBalanceEmailToUser::assertPushed();
});

test('delete outbox has subscriber again is idempotent at handle level', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
    $outboxHasSubscriber = StoreOutboxHasSubscriber::make()->action($outbox, [
        'external_email' => 'second-delete-subscriber@example.com',
    ], strict: false);

    DeleteOutboxHasSubscriber::make()->handle($outboxHasSubscriber);

    expect(OutBoxHasSubscriber::find($outboxHasSubscriber->id))->toBeNull();
});

function ensureOutboxActive(Shop $shop, \App\Enums\Comms\Outbox\OutboxCodeEnum $code): Outbox
{
    $outbox = createOutboxDirectly($shop, $code);
    $outbox->refresh();

    $email = $outbox->emailOngoingRun?->email;

    if (!$email) {
        StoreEmail::make()->action($outbox->emailOngoingRun, null, [
            'subject'               => $code->label(),
            'body'                  => 'Test body',
            'layout'                => ['body' => 'Test body'],
            'compiled_layout'       => '<div>test</div>',
            'state'                 => 'active',
            'builder'               => EmailBuilderEnum::BEEFREE,
            'snapshot_state'        => SnapshotStateEnum::LIVE,
            'snapshot_recyclable'   => true,
            'snapshot_first_commit' => true,
        ], strict: false);
    } elseif (!$email->liveSnapshot?->compiled_layout) {
        $email->liveSnapshot->update(['compiled_layout' => '<div>test</div>']);
    }

    if ($outbox->state !== OutboxStateEnum::ACTIVE) {
        $outbox->update(['state' => OutboxStateEnum::ACTIVE]);
    }

    return $outbox->refresh();
}

test('send chat notification to customer', function () {
    $dispatchedEmail = \App\Actions\Comms\Email\SendChatNotificationToCustomer::run($this->customer);

    expect($dispatchedEmail === null || $dispatchedEmail instanceof DispatchedEmail)->toBeTrue();
});

test('send chat notification to customer dispatches when outbox active', function () {
    ensureOutboxActive($this->shop, OutboxCode::CHAT_NOTIFICATION_TO_CUSTOMER);

    $dispatchedEmail = \App\Actions\Comms\Email\SendChatNotificationToCustomer::run($this->customer);

    expect($dispatchedEmail)->toBeInstanceOf(DispatchedEmail::class);
});

test('send chat notification to external', function () {
    $chatEmailRecipient = StoreChatEmailRecipient::make()->action($this->shop, [
        'name'  => 'External Chat Recipient',
        'email' => 'external-chat@example.com',
    ]);

    $dispatchedEmail = \App\Actions\Comms\Email\SendChatNotificationToExternal::run($chatEmailRecipient, $this->shop);

    expect($dispatchedEmail === null || $dispatchedEmail instanceof DispatchedEmail)->toBeTrue();
});

test('send credit balance email to customer dispatches when outbox active', function () {
    ensureOutboxActive($this->shop, OutboxCode::CREDIT_BALANCE_NOTIFICATION_FOR_CUSTOMER);

    $dispatchedEmail = \App\Actions\Comms\Email\SendCreditBalanceEmailToCustomer::run($this->customer);

    expect($dispatchedEmail)->toBeInstanceOf(DispatchedEmail::class);
});

test('send credit balance email to user', function () {
    ensureOutboxActive($this->shop, OutboxCode::CREDIT_BALANCE_NOTIFICATION_FOR_USER);

    \App\Actions\Comms\Email\SendCreditBalanceEmailToUser::run($this->customer);

    expect(true)->toBeTrue();
});

test('send customer approved email dispatches when outbox active', function () {
    ensureOutboxActive($this->shop, OutboxCode::REGISTRATION_APPROVED);

    $dispatchedEmail = \App\Actions\Comms\Email\SendCustomerApprovedEmail::run($this->customer);

    expect($dispatchedEmail)->toBeInstanceOf(DispatchedEmail::class);
});

test('send customer reject email', function () {
    ensureOutboxActive($this->shop, OutboxCode::REGISTRATION_REJECTED);

    $dispatchedEmail = \App\Actions\Comms\Email\SendCustomerRejectEmail::run($this->customer);

    expect($dispatchedEmail)->toBeInstanceOf(DispatchedEmail::class);
});

test('send new customer notification', function () {
    ensureOutboxActive($this->shop, OutboxCode::NEW_CUSTOMER);

    \App\Actions\Comms\Email\SendNewCustomerNotification::run($this->customer);

    expect(true)->toBeTrue();
});

test('send test email using outbox entity', function () {
    $outbox = ensureOutboxActive($this->shop, OutboxCode::REORDER_REMINDER);

    $dispatchedEmail = \App\Actions\Comms\Email\SendTestEmail::run($outbox, [
        'email'           => 'test-send@example.com',
        'compiled_layout' => '<div>test</div>',
    ]);

    expect($dispatchedEmail === null || $dispatchedEmail instanceof DispatchedEmail)->toBeTrue();
});

test('a test email is mirrored only when the language of the shop is written right to left', function () {
    $outbox = ensureOutboxActive($this->shop, OutboxCode::REORDER_REMINDER);
    $layout = '<html><body><p style="text-align:left">Order 24/7</p></body></html>';
    $sent   = [];
    SendSesEmail::shouldRun()->andReturnUsing(function (string $subject, string $emailHtmlBody, DispatchedEmail $dispatchedEmail) use (&$sent) {
        $sent[] = $emailHtmlBody;

        return $dispatchedEmail;
    });
    $send = function () use ($outbox, $layout, &$sent) {
        \App\Actions\Comms\Email\SendTestEmail::run($outbox->fresh(), ['email' => 'test-send@example.com', 'compiled_layout' => $layout]);

        return array_pop($sent);
    };

    $shopLanguageId = $this->shop->language_id;
    $leftToRight    = $send();

    app()->setLocale('ar');
    $staffInArabic = $send();
    app()->setLocale('en');

    $this->shop->updateQuietly(['language_id' => \App\Models\Helpers\Language::where('code', 'ar')->firstOrFail()->id]);
    $rightToLeft = $send();
    $this->shop->updateQuietly(['language_id' => $shopLanguageId]);

    expect($leftToRight)->toBe($layout)
        ->and($staffInArabic)->toBe($layout)
        ->and($rightToLeft)->toBe('<html dir="rtl"><body><p style="text-align:right">'."\u{200E}Order 24/7\u{200E}".'</p></body></html>');
});

test('send new order email to customer returns null for missing order', function () {
    $dispatchedEmail = \App\Actions\Comms\Email\SendNewOrderEmailToCustomer::run(999999);

    expect($dispatchedEmail)->toBeNull();
});

test('new order email shows the amount off between shipping and total net, HELP-4448', function () {
    [, $product] = createProduct($this->shop);
    $order = createOrder($this->customer, $product);
    $order->updateQuietly(['amount_off' => 7.50, 'shipping_amount' => 7.50]);

    $html = \App\Actions\Comms\Email\SendNewOrderEmailToCustomer::make()->generateOrderDetailsHtml($order->refresh());

    expect($html)->toContain(__('Amount off'))
        ->and($html)->toContain('-'.$order->currency->symbol.'7.50')
        ->and(strpos($html, __('Shipping')))->toBeLessThan(strpos($html, __('Amount off')))
        ->and(strpos($html, __('Amount off')))->toBeLessThan(strpos($html, __('Total net')));

    $order->updateQuietly(['amount_off' => 0]);

    expect(\App\Actions\Comms\Email\SendNewOrderEmailToCustomer::make()->generateOrderDetailsHtml($order->refresh()))->not->toContain(__('Amount off'));
});

test('send new order email to subscribers is a no-op for missing order', function () {
    \App\Actions\Comms\Email\SendNewOrderEmailToSubscribers::run(999999);

    expect(true)->toBeTrue();
});



test('index other store email templates excludes own shop', function () {
    $emailTemplate = $this->shop->group->emailTemplates()->create([
        'shop_id'         => $this->shop->id,
        'organisation_id' => $this->organisation->id,
        'name'            => 'Test email template',
        'builder'         => EmailTemplateBuilderEnum::BEEFREE,
        'state'           => EmailTemplateStateEnum::ACTIVE,
        'layout'          => ['body' => 'Template layout'],
        'arguments'       => [],
        'data'            => [],
        'compiled_layout' => '<div>Template compiled</div>',
        'is_seeded'       => false,
        'active_at'       => now(),
    ]);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-other-store-email-templates', []);
    $fakeRoute->name('grp.json.email-templates.other-store');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $results = \App\Actions\Comms\EmailTemplate\UI\IndexOtherStoreEmailTemplates::make()->handle($this->shop);

    expect($results->pluck('id'))->not->toContain($emailTemplate->id);
});

test('clean provider dispatch id deletes old ses records', function () {
    \App\Actions\Comms\DispatchedEmail\CleanProviderDispatchID::run();

    expect(true)->toBeTrue();
});

test('update dispatched email', function () {
    $outbox          = $this->shop->outboxes()->first();
    $dispatchedEmail = $outbox->dispatchedEmails()->create(['data' => []]);

    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\UpdateDispatchedEmail::make()->handle($dispatchedEmail, [
        'state' => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SENT,
    ]);

    expect($dispatchedEmail->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SENT);

    return $dispatchedEmail;
});

test('show dispatched email', function (DispatchedEmail $dispatchedEmail) {
    $shown = \App\Actions\Comms\DispatchedEmail\UI\ShowDispatchedEmail::make()->handle($dispatchedEmail);

    expect($shown->is($dispatchedEmail))->toBeTrue();
})->depends('update dispatched email');

test('index dispatched emails for outbox', function () {
    $outbox = $this->shop->outboxes()->first();

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-dispatched-emails', []);
    $fakeRoute->name('grp.json.dispatched-emails');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $results = \App\Actions\Comms\DispatchedEmail\UI\IndexDispatchedEmails::make()->handle($outbox);

    expect($results)->toBeInstanceOf(\Illuminate\Contracts\Pagination\LengthAwarePaginator::class);
});

test('dispatched email hydrate prospect returns early for missing dispatched email', function () {
    \App\Actions\Comms\DispatchedEmail\Hydrators\DispatchedEmailHydrateProspect::run(999999999);

    expect(true)->toBeTrue();
});

test('update email bulk run', function () {
    $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
    $emailBulkRun = StoreEmailBulkRun::make()->action($outbox->emailOngoingRun, [
        'subject' => 'Bulk run subject',
        'state'   => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SCHEDULED,
    ], strict: false);

    $emailBulkRun = \App\Actions\Comms\EmailBulkRun\UpdateEmailBulkRun::make()->action($emailBulkRun, [
        'state' => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING,
    ], strict: false);

    expect($emailBulkRun->state)->toBe(\App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING);

    return $emailBulkRun;
});

test('update email bulk run sent state reports processing when recipients not stored', function (EmailBulkRun $emailBulkRun) {
    $emailBulkRun->update(['recipients_stored_at' => null]);

    $result = \App\Actions\Comms\EmailBulkRun\UpdateEmailBulkRunSentState::run($emailBulkRun);

    expect($result['msg'])->toBe('emails still processing');
})->depends('update email bulk run');

test('update email bulk run sent state reports no channels found', function (EmailBulkRun $emailBulkRun) {
    $emailBulkRun->update(['recipients_stored_at' => now()]);
    $emailBulkRun->channels()->delete();

    $result = \App\Actions\Comms\EmailBulkRun\UpdateEmailBulkRunSentState::run($emailBulkRun);

    expect($result['error'])->toBeTrue()
        ->and($result['msg'])->toBe('no channels found');
})->depends('update email bulk run');

test('update email bulk run sent state marks sent when all channels sent', function (EmailBulkRun $emailBulkRun) {
    $emailBulkRun->update(['recipients_stored_at' => now()]);
    $emailBulkRun->channels()->delete();
    $emailBulkRun->channels()->create([
        'state'         => EmailDeliveryChannelStateEnum::SENT,
        'sent_at'       => now(),
        'number_emails' => 1,
    ]);

    $result = \App\Actions\Comms\EmailBulkRun\UpdateEmailBulkRunSentState::run($emailBulkRun);

    expect($result['msg'])->toBe('bulk run sent');
})->depends('update email bulk run');

test('email bulk run hydrate cumulative dispatched emails for sent state', function (EmailBulkRun $emailBulkRun) {
    \App\Actions\Comms\EmailBulkRun\Hydrators\EmailBulkRunHydrateCumulativeDispatchedEmails::run(
        $emailBulkRun,
        \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SENT
    );

    expect($emailBulkRun->stats()->first())->not->toBeNull();
})->depends('update email bulk run');

test('email bulk run hydrate cumulative dispatched emails for ready state delegates', function (EmailBulkRun $emailBulkRun) {
    \App\Actions\Comms\EmailBulkRun\Hydrators\EmailBulkRunHydrateCumulativeDispatchedEmails::run(
        $emailBulkRun,
        \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::READY
    );

    expect(true)->toBeTrue();
})->depends('update email bulk run');

test('email bulk run hydrate cumulative dispatched emails counts opened and clicked emails', function (EmailBulkRun $emailBulkRun) {
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
        $emailBulkRun,
        $this->customer,
        ['email_address' => 'cumulative-opened@example.com']
    );
    $dispatchedEmail->update(['number_reads' => 1, 'number_clicks' => 1]);

    \App\Actions\Comms\EmailBulkRun\Hydrators\EmailBulkRunHydrateCumulativeDispatchedEmails::run(
        $emailBulkRun,
        \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::OPENED
    );
    expect($emailBulkRun->stats()->first()->number_opened_emails)->toBeGreaterThanOrEqual(1);

    \App\Actions\Comms\EmailBulkRun\Hydrators\EmailBulkRunHydrateCumulativeDispatchedEmails::run(
        $emailBulkRun,
        \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::CLICKED
    );
    expect($emailBulkRun->stats()->first()->number_clicked_emails)->toBeGreaterThanOrEqual(1);
})->depends('update email bulk run');

test('store and post process email tracking event', function () {
    $outbox          = $this->shop->outboxes()->first();
    $dispatchedEmail = $outbox->dispatchedEmails()->create(['data' => []]);

    $trackingEvent = \App\Actions\Comms\EmailTrackingEvent\StoreEmailTrackingEvent::make()->action($dispatchedEmail, [
        'type'       => EmailTrackingEventTypeEnum::OPENED,
        'data'       => ['ipAddress' => '127.0.0.1', 'userAgent' => 'Mozilla/5.0'],
        'created_at' => now(),
    ], strict: false);

    expect($trackingEvent->type)->toBe(EmailTrackingEventTypeEnum::OPENED);

    \App\Actions\Comms\EmailTrackingEvent\PostProcessingEmailTrackingEvent::run($trackingEvent->id);
    $trackingEvent->refresh();

    expect($trackingEvent->data)->not->toHaveKey('ipAddress');

    return $trackingEvent;
});

test('update email tracking event', function (\App\Models\Comms\EmailTrackingEvent $trackingEvent) {
    $trackingEvent = \App\Actions\Comms\EmailTrackingEvent\UpdateEmailTrackingEvent::make()->handle($trackingEvent, [
        'ip' => '10.0.0.1',
    ]);

    expect($trackingEvent->ip)->toBe('10.0.0.1');

    $trackingEvent = \App\Actions\Comms\EmailTrackingEvent\UpdateEmailTrackingEvent::make()->action($trackingEvent, [
        'source_id' => 'tracking-source-1',
    ], strict: false);

    expect($trackingEvent->source_id)->toBe('tracking-source-1');
})->depends('store and post process email tracking event');

test('index email tracking events', function (\App\Models\Comms\EmailTrackingEvent $trackingEvent) {
    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-email-tracking-events', []);
    $fakeRoute->name('grp.json.email-tracking-events');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $results = \App\Actions\Comms\EmailTrackingEvent\UI\IndexEmailTrackingEvents::make()->handle($trackingEvent->dispatchedEmail);

    expect($results->total())->toBeGreaterThanOrEqual(1);
})->depends('store and post process email tracking event');

test('scanner burst clicks are reclassified out of click stats', function () {
    $outbox     = $this->shop->outboxes()->first();
    $outboxCode = $outbox->code instanceof \BackedEnum ? $outbox->code->value : $outbox->code;
    config()->set('marketing.attributed_outbox_codes', [$outboxCode]);

    $dispatchedEmail = $outbox->dispatchedEmails()->create([
        'data'  => [],
        'state' => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::CLICKED,
    ]);

    $ip          = '72.153.231.69';
    $campaignRef = \App\Actions\CRM\TrafficSource\RecordEmailClickTouchpoint::OUTBOX_CAMPAIGN_REF_PREFIX.$outboxCode;

    foreach (range(1, 6) as $i) {
        $dispatchedEmail->emailTrackingEvents()->create([
            'type'       => EmailTrackingEventTypeEnum::CLICKED,
            'data'       => ['ipAddress' => $ip, 'l' => 'https://example.com/link-'.$i],
            'created_at' => now(),
        ]);
        \App\Actions\CRM\TrafficSource\RecordTrafficSourceClick::countScannerClick($ip, $campaignRef);
    }

    \App\Actions\Comms\DispatchedEmail\Hydrators\DispatchedEmailHydrateClicks::run($dispatchedEmail);
    expect($dispatchedEmail->refresh()->number_clicks)->toBe(6);

    $firstEvent = $dispatchedEmail->emailTrackingEvents()->first();
    \App\Actions\Comms\EmailTrackingEvent\ReclassifyScannerEmailClicks::run($firstEvent->id);

    $dispatchedEmail->refresh();
    expect($dispatchedEmail->number_clicks)->toBe(0)
        ->and($dispatchedEmail->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::DELIVERED)
        ->and($dispatchedEmail->emailTrackingEvents()->where('is_scanner', true)->count())->toBe(6);
});

test('an ip earns a scanner listing after bursts on three campaigns, then single clicks count as scanner', function () {
    $ip = '135.232.19.45';

    foreach (['mailshot-9001', 'mailshot-9002'] as $ref) {
        foreach (range(1, 5) as $i) {
            \App\Actions\CRM\TrafficSource\RecordTrafficSourceClick::countScannerClick($ip, $ref);
        }
        expect(\App\Actions\CRM\TrafficSource\RecordTrafficSourceClick::isScannerBurst($ip, $ref))->toBeTrue();
    }

    expect(\App\Models\CRM\ScannerIp::isListed($ip))->toBeFalse()
        ->and(\App\Actions\CRM\TrafficSource\RecordTrafficSourceClick::isScannerBurst($ip, 'mailshot-9003'))->toBeFalse();

    foreach (range(1, 5) as $i) {
        \App\Actions\CRM\TrafficSource\RecordTrafficSourceClick::countScannerClick($ip, 'mailshot-9003');
    }
    expect(\App\Actions\CRM\TrafficSource\RecordTrafficSourceClick::isScannerBurst($ip, 'mailshot-9003'))->toBeTrue()
        ->and(\App\Models\CRM\ScannerIp::isListed($ip))->toBeTrue()
        ->and(\App\Actions\CRM\TrafficSource\RecordTrafficSourceClick::isScannerBurst($ip, 'mailshot-9004'))->toBeTrue();
});

test('a listed scanner ip flags a single click with no burst', function () {
    $outbox     = $this->shop->outboxes()->first();
    $outboxCode = $outbox->code instanceof \BackedEnum ? $outbox->code->value : $outbox->code;
    config()->set('marketing.attributed_outbox_codes', [$outboxCode]);

    $ip = '72.153.231.70';
    \App\Models\CRM\ScannerIp::create([
        'ip'            => $ip,
        'campaign_refs' => ['mailshot-1', 'mailshot-2', 'outbox-x'],
        'last_burst_at' => now(),
    ]);

    $dispatchedEmail = $outbox->dispatchedEmails()->create([
        'data'  => [],
        'state' => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::CLICKED,
    ]);
    $event = $dispatchedEmail->emailTrackingEvents()->create([
        'type'       => EmailTrackingEventTypeEnum::CLICKED,
        'data'       => ['ipAddress' => $ip],
        'created_at' => now(),
    ]);

    \App\Actions\Comms\DispatchedEmail\Hydrators\DispatchedEmailHydrateClicks::run($dispatchedEmail);
    \App\Actions\Comms\EmailTrackingEvent\ReclassifyScannerEmailClicks::run($event->id);

    $dispatchedEmail->refresh();
    expect($dispatchedEmail->number_clicks)->toBe(0)
        ->and($event->refresh()->is_scanner)->toBeTrue();
});

test('a stale scanner listing no longer flags clicks', function () {
    $ip = '72.153.231.71';
    \App\Models\CRM\ScannerIp::create([
        'ip'            => $ip,
        'campaign_refs' => ['mailshot-1', 'mailshot-2', 'mailshot-3'],
        'last_burst_at' => now()->subDays(\App\Models\CRM\ScannerIp::LISTING_TTL_DAYS + 1),
    ]);

    expect(\App\Models\CRM\ScannerIp::isListed($ip))->toBeFalse();
});

test('a lone human click survives reclassification', function () {
    $outbox     = $this->shop->outboxes()->first();
    $outboxCode = $outbox->code instanceof \BackedEnum ? $outbox->code->value : $outbox->code;
    config()->set('marketing.attributed_outbox_codes', [$outboxCode]);

    $dispatchedEmail = $outbox->dispatchedEmails()->create([
        'data'  => [],
        'state' => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::CLICKED,
    ]);

    $event = $dispatchedEmail->emailTrackingEvents()->create([
        'type'       => EmailTrackingEventTypeEnum::CLICKED,
        'data'       => ['ipAddress' => '203.0.113.7'],
        'created_at' => now(),
    ]);
    \App\Actions\CRM\TrafficSource\RecordTrafficSourceClick::countScannerClick('203.0.113.7', \App\Actions\CRM\TrafficSource\RecordEmailClickTouchpoint::OUTBOX_CAMPAIGN_REF_PREFIX.$outboxCode);

    \App\Actions\Comms\DispatchedEmail\Hydrators\DispatchedEmailHydrateClicks::run($dispatchedEmail);
    \App\Actions\Comms\EmailTrackingEvent\ReclassifyScannerEmailClicks::run($event->id);

    $dispatchedEmail->refresh();
    expect($dispatchedEmail->number_clicks)->toBe(1)
        ->and($dispatchedEmail->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::CLICKED)
        ->and($event->refresh()->is_scanner)->toBeFalse();
});

test('get email copy returns null when copy missing', function () {
    $outbox          = $this->shop->outboxes()->first();
    $dispatchedEmail = $outbox->dispatchedEmails()->create(['data' => []]);

    $data = GetEmailCopy::run($dispatchedEmail);

    expect($data)->toBeNull();
});

test('send email delivery channel and store email delivery channel for email bulk run', function () {
    $outbox       = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
    $emailBulkRun = StoreEmailBulkRun::make()->action($outbox->emailOngoingRun, [
        'subject' => 'Delivery channel subject',
        'state'   => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING,
    ], strict: false);

    $channel = \App\Actions\Comms\EmailDeliveryChannel\StoreEmailDeliveryChannel::run($emailBulkRun, [
        'state' => EmailDeliveryChannelStateEnum::IN_PROCESS->value,
    ]);

    expect($channel)->toBeInstanceOf(\App\Models\Comms\EmailDeliveryChannel::class);

    \App\Actions\Comms\EmailDeliveryChannel\SendEmailDeliveryChannel::run($channel->id);

    expect(true)->toBeTrue();
});

function sendMailshotChannelToNewCustomers(Shop $shop, int $numberRecipients): array
{
    $outbox   = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = createMailshotWithPublishedEmail($shop, StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'state' => MailshotStateEnum::SENDING]
    ), strict: false));

    $customerIds = collect(range(1, $numberRecipients))->map(fn () => StoreCustomer::make()->action($shop, Customer::factory()->definition())->id)->all();

    Queue::fake();
    ProcessSendMailshot::make()->handle($mailshot->id, $customerIds);
    $channel = $mailshot->channels()->latest('id')->first();

    DB::flushQueryLog();
    DB::enableQueryLog();
    SendEmailDeliveryChannel::run($channel->id);
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();
    DB::flushQueryLog();

    return [$mailshot, $channel->refresh(), $queries];
}

test('sending a mailshot channel no longer reloads the mailshot, shop, email or outbox per recipient', function () {
    [$smallMailshot, , $smallRun] = sendMailshotChannelToNewCustomers($this->shop, 2);
    [$largeMailshot, $largeChannel, $largeRun] = sendMailshotChannelToNewCustomers($this->shop, 6);

    $repeatedLookups = fn (array $queries) => collect($queries)
        ->filter(fn (string $sql) => preg_match('/^select \* from "(mailshots|shops|emails|outboxes)"/', $sql))
        ->count();

    expect($repeatedLookups($largeRun))->toBe($repeatedLookups($smallRun))
        ->and((count($largeRun) - count($smallRun)) / 4)->toBeLessThanOrEqual(5)
        ->and($largeChannel->state)->toBe(EmailDeliveryChannelStateEnum::SENT)
        ->and($largeMailshot->dispatchedEmails()->where('state', \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::READY)->count())->toBe(0)
        ->and($largeMailshot->dispatchedEmails()->count())->toBe(6)
        ->and($smallMailshot->dispatchedEmails()->where('state', \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::READY)->count())->toBe(0);
});

test('a mailshot stopped before its channel sends leaves every recipient unsent', function () {
    $outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot = createMailshotWithPublishedEmail($this->shop, StoreMailshot::make()->action($outbox, array_merge(
        Mailshot::factory()->definition(),
        ['type' => MailshotTypeEnum::MARKETING, 'state' => MailshotStateEnum::SENDING]
    ), strict: false));

    Queue::fake();
    ProcessSendMailshot::make()->handle($mailshot->id, [
        StoreCustomer::make()->action($this->shop, Customer::factory()->definition())->id,
        StoreCustomer::make()->action($this->shop, Customer::factory()->definition())->id,
    ]);
    $channel = $mailshot->channels()->latest('id')->first();
    $mailshot->update(['state' => MailshotStateEnum::STOPPED]);

    SendEmailDeliveryChannel::run($channel->id);

    expect($channel->refresh()->state)->toBe(EmailDeliveryChannelStateEnum::STOPPED)
        ->and($mailshot->dispatchedEmails()->where('state', \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::READY)->count())->toBe(2);
});

test('ses sends reuse the outbox credentials and the client for the same credentials', function () {
    $outbox      = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $sendSes     = \App\Actions\Comms\Ses\SendSesEmail::make();
    $credentials = ['key' => 'key-a', 'secret' => 'secret-a', 'region' => 'eu-west-1', 'level' => 'default'];

    $first = $sendSes->getCredentialCandidates($outbox->id);
    DB::enableQueryLog();
    $second = $sendSes->getCredentialCandidates($outbox->id);
    $queriesForSecond = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($second)->toBe($first)
        ->and($queriesForSecond)->toBe(0)
        ->and($sendSes->getReusableSesClient($credentials))->toBe(\App\Actions\Comms\Ses\SendSesEmail::make()->getReusableSesClient($credentials))
        ->and($sendSes->getReusableSesClient([...$credentials, 'key' => 'key-b']))->not->toBe($sendSes->getReusableSesClient($credentials));
});

test('get ses client from aws client trait', function () {
    $client = (new class () {
        use \App\Actions\Comms\EmailAddress\Traits\AwsClient;
    })->getSesClient();

    expect($client)->toBeInstanceOf(\Aws\Ses\SesClient::class);
});

test('show email address', function () {
    $emailAddress = StoreEmailAddress::run($this->group, 'show-email-address@example.com');

    $shown = \App\Actions\Comms\EmailAddress\UI\ShowEmailAddress::make()->handle($emailAddress);

    expect($shown->is($emailAddress))->toBeTrue();
});

test('delete back in stock reminder', function () {
    [, $product] = createProduct($this->shop);
    $reminder = \App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder::make()->action($this->customer, $product, [], strict: false);

    $deleted = \App\Actions\Comms\BackInStockReminder\DeleteBackInStockReminder::make()->action($reminder);

    expect($deleted->id)->toBe($reminder->id);
    expect(\App\Models\Comms\BackInStockReminder::find($reminder->id))->toBeNull();
});

test('update back in stock reminder', function () {
    [, $product] = createProduct($this->shop);
    $reminder = \App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder::make()->action($this->customer, $product, [], strict: false);

    $reminder = \App\Actions\Comms\BackInStockReminder\UpdateBackInStockReminder::make()->handle($reminder, [
        'source_id' => 'update-source-1',
    ]);

    expect($reminder->source_id)->toBe('update-source-1');
});

test('index customer back in stock reminders', function () {
    [, $product] = createProduct($this->shop);
    \App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder::make()->action($this->customer, $product, [], strict: false);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-customer-back-in-stock', []);
    $fakeRoute->name('grp.json.customer.back-in-stock');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $results = \App\Actions\Comms\BackInStockReminder\UI\IndexCustomerBackInStockReminders::make()->handle($this->customer);

    expect($results->total())->toBeGreaterThanOrEqual(1);
});

test('index retina customer back in stock reminders', function () {
    [, $product] = createProduct($this->shop);
    \App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder::make()->action($this->customer, $product, [], strict: false);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-retina-customer-back-in-stock', []);
    $fakeRoute->name('retina.json.customer.back-in-stock');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $results = \App\Actions\Comms\BackInStockReminder\UI\IndexRetinaCustomerBackInStockReminders::make()->handle($this->customer);

    expect($results->total())->toBeGreaterThanOrEqual(1);
});

test('product has back in stock reminders', function () {
    [, $product] = createProduct($this->shop);
    \App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder::make()->action($this->customer, $product, [], strict: false);

    $fakeRoute = new \Illuminate\Routing\Route('GET', '/fake-product-back-in-stock', []);
    $fakeRoute->name('grp.json.product.back-in-stock');
    app('request')->setRouteResolver(fn () => $fakeRoute);

    $results = \App\Actions\Comms\BackInStockReminder\UI\ProductHasBackInStockReminders::make()->handle($product);

    expect($results->total())->toBeGreaterThanOrEqual(1);
});

test('get post room showcase', function () {
    $postRoom = $this->group->postRooms()->first();

    $showcase = \App\Actions\Comms\PostRoom\UI\GetPostRoomShowcase::run($postRoom);

    expect($showcase)->toHaveKey('postRoom')
        ->and($showcase)->toHaveKey('stats');
});

test('show post room', function () {
    $postRoom = $this->group->postRooms()->first();

    $shown = \App\Actions\Comms\PostRoom\UI\ShowPostRoom::make()->handle($postRoom);

    expect($shown->is($postRoom))->toBeTrue();
});

test('store sender email', function () {
    $senderEmail = \App\Actions\Comms\SenderEmail\StoreSenderEmail::make()->action([
        'email_address' => 'sender-test@example.com',
    ]);

    expect($senderEmail->email_address)->toBe('sender-test@example.com');

    return $senderEmail;
});

test('a shop without a sender email can ask to verify its first one', function () {
    $previousSenderEmailId = $this->shop->sender_email_id;
    $this->shop->update(['sender_email_id' => null]);
    \App\Actions\Helpers\AwsEmail\GetEmailSesVerificationState::shouldRun()->andReturn(\App\Enums\Comms\SenderEmail\SenderEmailStateEnum::PENDING);

    $this->postJson(route('grp.models.shop.sender_email.verify', $this->shop->id), ['sender_email' => 'not-an-email'])->assertJsonValidationErrorFor('sender_email');
    $this->postJson(route('grp.models.shop.sender_email.verify', $this->shop->id), ['sender_email' => 'first-sender@example.com'])->assertSuccessful();

    expect($this->shop->fresh()->senderEmail->email_address)->toBe('first-sender@example.com');

    $this->shop->update(['sender_email_id' => $previousSenderEmailId]);
});

test('update sender email', function (\App\Models\Comms\SenderEmail $senderEmail) {
    $senderEmail = \App\Actions\Comms\SenderEmail\UpdateSenderEmail::make()->handle($senderEmail, [
        'usage_count' => 5,
    ]);

    expect($senderEmail->usage_count)->toBe(5);
})->depends('store sender email');

test('a spam complaint flags the email and takes the customer off newsletters and marketing', function () {
    $outbox          = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot        = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
        $mailshot,
        $this->customer,
        ['email_address' => 'complainer@example.com']
    );
    $dispatchedEmail->update(['ses_id' => $sesId = 'ses-complaint-'.uniqid()]);
    $this->customer->comms->update(['is_subscribed_to_newsletter' => true, 'is_subscribed_to_marketing' => true]);

    $sesNotification = \App\Models\Comms\SesNotification::create([
        'message_id' => $sesId,
        'data'       => ['eventType' => 'Complaint', 'complaint' => ['timestamp' => now()->toIso8601String(), 'complaintFeedbackType' => 'abuse']],
    ]);

    ProcessSesNotification::run($sesNotification);

    $comms = $this->customer->comms->refresh();
    expect($dispatchedEmail->refresh()->mask_as_spam)->toBeTrue()
        ->and($comms->is_subscribed_to_newsletter)->toBeFalse()
        ->and($comms->is_subscribed_to_marketing)->toBeFalse();
});

test('a click after a spam complaint keeps the spam mark', function () {
    $outbox          = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot        = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
        $mailshot,
        $this->customer,
        ['email_address' => 'complainer-clicker@example.com']
    );
    $dispatchedEmail->update(['ses_id' => $sesId = 'ses-click-after-spam-'.uniqid(), 'state' => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SPAM]);

    $sesNotification = \App\Models\Comms\SesNotification::create([
        'message_id' => $sesId,
        'data'       => ['eventType' => 'Click', 'click' => ['timestamp' => now()->toIso8601String(), 'link' => 'https://example.com', 'ipAddress' => '203.0.113.9', 'userAgent' => 'test']],
    ]);

    ProcessSesNotification::run($sesNotification);

    expect($dispatchedEmail->refresh()->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SPAM)
        ->and($dispatchedEmail->emailTrackingEvents()->where('type', 'clicked')->count())->toBe(1);
});

test('process ses notification deletes itself when no matching dispatched email', function () {
    $sesNotification = \App\Models\Comms\SesNotification::create([
        'message_id' => 'no-matching-dispatched-email',
        'data'       => ['eventType' => 'Send'],
    ]);

    $result = \App\Actions\Comms\SesNotification\ProcessSesNotification::run($sesNotification);

    expect($result)->toBe([]);
    expect(\App\Models\Comms\SesNotification::find($sesNotification->id))->toBeNull();
});

test('show unsubscribe from aurora', function () {
    $response = (new \App\Actions\Comms\Unsubscribe\ShowUnsubscribeFromAurora())->htmlResponse();

    expect($response)->toBeInstanceOf(\Inertia\Response::class);
});

test('aurora unsubscribe links resolve locally and need a valid authenticator', function () {
    $outbox          = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot        = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
        $mailshot,
        $this->customer,
        ['email_address' => 'aurora-unsubscribe@example.com']
    );
    $dispatchedEmail->update(['source_id' => $this->organisation->id.':987654']);
    $this->customer->update(['source_id' => $this->organisation->id.':4321']);
    $this->customer->comms->update(['is_subscribed_to_newsletter' => true, 'is_subscribed_to_marketing' => true]);
    config(['app.aurora.unsubscribe_keys.'.$this->organisation->id => 'test-key']);

    $action = \App\Actions\Comms\Unsubscribe\UnsubscribeFromAurora::make();

    expect($action->handle($this->organisation, '987654', hash('sha256', 'other-key4321987654'))['api_response_status'])->toBe(404)
        ->and($action->handle($this->organisation, '987655', hash('sha256', 'test-key4321987655'))['api_response_status'])->toBe(404)
        ->and($this->customer->comms->refresh()->is_subscribed_to_newsletter)->toBeTrue();

    $result = $action->handle($this->organisation, '987654', hash('sha256', 'test-key4321987654'));

    expect($result['api_response_status'])->toBe(200)
        ->and($this->customer->comms->refresh()->is_subscribed_to_newsletter)->toBeFalse()
        ->and($this->customer->comms->is_subscribed_to_marketing)->toBeFalse();

    config(['app.aurora.unsubscribe_keys.'.$this->organisation->id => null]);
    expect($action->handle($this->organisation, '987654', hash('sha256', 'test-key4321987654'))['api_response_status'])->toBe(404);
});

test('show unsubscribe mailshot', function () {
    $response = (new \App\Actions\Comms\Unsubscribe\ShowUnsubscribeMailshot())->htmlResponse();

    expect($response)->toBeInstanceOf(\Inertia\Response::class);
});

test('unsubscribe mailshot updates customer comms', function () {
    $outbox          = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot        = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
        $mailshot,
        $this->customer,
        ['email_address' => 'unsubscribe-target@example.com']
    );

    $actionRequest = \Lorisleiva\Actions\ActionRequest::create('/', 'GET');
    $result        = \App\Actions\Comms\Unsubscribe\UnsubscribeMailshot::make()->handle($dispatchedEmail, $actionRequest);

    expect($result['id'])->toBe($dispatchedEmail->id);
    expect($dispatchedEmail->refresh()->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::UNSUBSCRIBED);
});

test('mail clients unsubscribe with one click on the list unsubscribe link', function () {
    $outbox          = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    $mailshot        = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
    $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
        $mailshot,
        $this->customer,
        ['email_address' => 'one-click-target@example.com']
    );
    $this->customer->comms->update(['is_subscribed_to_newsletter' => true]);

    $this->post(
        route('grp.one_click_unsubscribe', [\Illuminate\Support\Facades\Crypt::encryptString($dispatchedEmail->id), 'tag' => 'customer']),
        ['List-Unsubscribe' => 'One-Click']
    )->assertOk();

    expect($dispatchedEmail->refresh()->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::UNSUBSCRIBED)
        ->and($this->customer->comms->refresh()->is_subscribed_to_newsletter)->toBeFalse();
});

describe('email retention', function () {
    test('mailshot dispatched emails hydrator adds the archived baseline to the live count', function () {
        $outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
        $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());

        $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
            $mailshot,
            $this->customer,
            ['email_address' => 'retention-mailshot@example.com']
        );

        \App\Actions\Comms\Mailshot\Hydrators\MailshotHydrateDispatchedEmails::run($mailshot->id);

        expect($mailshot->stats->refresh()->number_dispatched_emails)->toBe(1);

        $mailshot->stats->update([
            'archived_dispatched_emails' => [
                'number_dispatched_emails'             => 40,
                'number_dispatched_emails_state_ready' => 40,
                'number_delivered_open_success'        => 30,
            ]
        ]);

        DB::table('mailshot_has_dispatched_emails')->where('dispatched_email_id', $dispatchedEmail->id)->delete();
        DB::table('dispatched_emails')->where('id', $dispatchedEmail->id)->delete();

        \App\Actions\Comms\Mailshot\Hydrators\MailshotHydrateDispatchedEmails::run($mailshot->id);

        expect($mailshot->stats->refresh()->number_dispatched_emails)->toBe(40)
            ->and($mailshot->stats->number_dispatched_emails_state_ready)->toBe(40)
            ->and($mailshot->stats->number_delivered_open_success)->toBe(30);
    });

    test('outbox dispatched emails hydrator adds the archived baseline to the live count', function () {
        $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

        \App\Actions\Comms\Outbox\Hydrators\OutboxHydrateDispatchedEmails::run($outbox->id);
        $liveEmails     = $outbox->stats->refresh()->number_dispatched_emails;
        $liveSentEmails = $outbox->stats->number_dispatched_emails_state_sent;

        $emailId = DB::table('dispatched_emails')->insertGetId([
            'outbox_id'  => $outbox->id,
            'state'      => 'sent',
            'data'       => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        \App\Actions\Comms\Outbox\Hydrators\OutboxHydrateDispatchedEmails::run($outbox->id);

        expect($outbox->stats->refresh()->number_dispatched_emails)->toBe($liveEmails + 1);

        $outbox->stats->update([
            'archived_dispatched_emails' => [
                'number_dispatched_emails'            => 40,
                'number_dispatched_emails_state_sent' => 40,
            ]
        ]);

        DB::table('dispatched_emails')->where('id', $emailId)->delete();

        \App\Actions\Comms\Outbox\Hydrators\OutboxHydrateDispatchedEmails::run($outbox->id);

        expect($outbox->stats->refresh()->number_dispatched_emails)->toBe(40 + $liveEmails)
            ->and($outbox->stats->number_dispatched_emails_state_sent)->toBe(40 + $liveSentEmails);
    });

    test('email bulk run cumulative hydrator adds the archived baseline to the live count', function () {
        $outbox       = createOutboxDirectly($this->shop, OutboxCode::PRICE_CHANGE_NOTIFICATION);
        $emailBulkRun = StoreEmailBulkRun::make()->action($outbox->emailOngoingRun, [
            'subject' => 'Retention baseline',
            'state'   => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENDING,
        ], strict: false);

        $emailBulkRun->stats->update([
            'archived_dispatched_emails' => [
                'number_dispatched_emails'  => 40,
                'number_sent_emails'        => 40,
                'number_opened_emails'      => 25,
            ]
        ]);

        \App\Actions\Comms\EmailBulkRun\Hydrators\EmailBulkRunHydrateCumulativeDispatchedEmails::run(
            $emailBulkRun,
            \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SENT
        );

        expect($emailBulkRun->stats->refresh()->number_sent_emails)->toBe(40);

        \App\Actions\Comms\EmailBulkRun\Hydrators\EmailBulkRunHydrateDispatchedEmails::run($emailBulkRun->id);

        expect($emailBulkRun->stats->refresh()->number_dispatched_emails)->toBe(40);
    });

    test('process outbox time series records does not rebuild periods before the retention cutoff', function () {
        $outbox    = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
        $archived  = now()->subDays(config('archive.email_retention_days') + 10)->startOfDay();
        $retained  = now()->subDay()->startOfDay();

        $timeSeries = $outbox->timeSeries()->firstOrCreate(['frequency' => TimeSeriesFrequencyEnum::DAILY], []);
        $timeSeries->records()->create([
            'period'            => $archived->format('Y-m-d'),
            'frequency'         => TimeSeriesFrequencyEnum::DAILY->singleLetter(),
            'from'              => $archived,
            'to'                => $archived->copy()->endOfDay(),
            'dispatched_emails' => 500,
        ]);

        $alreadyDispatchedOnRetained = DB::table('dispatched_emails')
            ->where('outbox_id', $outbox->id)
            ->whereBetween('created_at', [$retained, $retained->copy()->endOfDay()])
            ->count();

        DB::table('dispatched_emails')->insert([
            'outbox_id'  => $outbox->id,
            'state'      => 'sent',
            'data'       => '{}',
            'created_at' => $retained->copy()->addHours(9),
            'updated_at' => now(),
        ]);

        ProcessOutboxTimeSeriesRecords::run(
            $outbox->id,
            TimeSeriesFrequencyEnum::DAILY,
            $archived->toDateString(),
            now()->toDateString()
        );

        $dispatchedOn = fn ($day) => $timeSeries->records()->where('period', $day->format('Y-m-d'))->value('dispatched_emails');

        expect($dispatchedOn($archived))->toBe(500)
            ->and($dispatchedOn($retained))->toBe($alreadyDispatchedOnRetained + 1);
    });

    test('process outbox time series records returns early when the whole window is before the cutoff', function () {
        $outbox   = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
        $archived = now()->subDays(config('archive.email_retention_days') + 10)->startOfDay();

        $timeSeries = $outbox->timeSeries()->firstOrCreate(['frequency' => TimeSeriesFrequencyEnum::DAILY], []);
        $timeSeries->records()->updateOrCreate(
            ['period' => $archived->format('Y-m-d'), 'frequency' => TimeSeriesFrequencyEnum::DAILY->singleLetter()],
            ['from' => $archived, 'to' => $archived->copy()->endOfDay(), 'dispatched_emails' => 500]
        );

        ProcessOutboxTimeSeriesRecords::run(
            $outbox->id,
            TimeSeriesFrequencyEnum::DAILY,
            $archived->toDateString(),
            $archived->toDateString()
        );

        expect($timeSeries->records()->where('period', $archived->format('Y-m-d'))->value('dispatched_emails'))->toBe(500);
    });

    test('archiver moves old dispatched emails to the archive database and banks stats baselines', function () {
        config()->set(
            'database.connections.archive',
            array_merge(config('database.connections.'.config('database.default')), ['search_path' => 'archive'])
        );
        DB::purge('archive');
        DB::statement('create schema if not exists archive');

        $outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
        $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());

        $oldEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
            $mailshot,
            $this->customer,
            ['email_address' => 'archiver-old@example.com']
        );
        $freshEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
            $mailshot,
            $this->customer,
            ['email_address' => 'archiver-fresh@example.com']
        );

        $fullyArchivedMailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
        $fullyArchivedEmail    = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
            $fullyArchivedMailshot,
            $this->customer,
            ['email_address' => 'archiver-only-old@example.com']
        );

        $fullyArchivedBulkRun = StoreEmailBulkRun::make()->action(
            createOutboxDirectly($this->shop, OutboxCode::PRICE_CHANGE_NOTIFICATION)->emailOngoingRun,
            ['subject' => 'Archiver bulk run', 'state' => \App\Enums\Comms\EmailBulkRun\EmailBulkRunStateEnum::SENT],
            strict: false
        );
        DB::table('email_bulk_run_has_dispatched_emails')->insert([
            'email_bulk_run_id'   => $fullyArchivedBulkRun->id,
            'dispatched_email_id' => $fullyArchivedEmail->id,
        ]);

        $oldDate = now()->subDays(config('archive.email_retention_days') + 30);
        DB::table('dispatched_emails')->where('id', $fullyArchivedEmail->id)->update(['created_at' => $oldDate]);
        DB::table('dispatched_emails')->where('id', $oldEmail->id)->update([
            'created_at'   => $oldDate,
            'sent_at'      => $oldDate,
            'state'        => 'opened',
            'number_reads' => 2,
        ]);
        DB::table('email_tracking_events')->insert([
            'dispatched_email_id' => $oldEmail->id,
            'type'                => 'open',
            'data'                => '{}',
            'created_at'          => $oldDate,
        ]);

        \App\Actions\Comms\Mailshot\Hydrators\MailshotHydrateDispatchedEmails::run($mailshot->id);
        expect($mailshot->stats->refresh()->number_dispatched_emails)->toBe(2);

        $archivedCount = \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run();

        expect($archivedCount)->toBeGreaterThanOrEqual(1)
            ->and(DB::table('dispatched_emails')->where('id', $oldEmail->id)->exists())->toBeFalse()
            ->and(DB::table('dispatched_emails')->where('id', $freshEmail->id)->exists())->toBeTrue()
            ->and(DB::table('email_tracking_events')->where('dispatched_email_id', $oldEmail->id)->exists())->toBeFalse()
            ->and(DB::table('mailshot_has_dispatched_emails')->where('dispatched_email_id', $oldEmail->id)->exists())->toBeFalse()
            ->and(DB::connection('archive')->table('dispatched_emails')->where('id', $oldEmail->id)->exists())->toBeTrue()
            ->and(DB::connection('archive')->table('email_tracking_events')->where('dispatched_email_id', $oldEmail->id)->count())->toBe(1)
            ->and(DB::connection('archive')->table('mailshot_has_dispatched_emails')->where('dispatched_email_id', $oldEmail->id)->exists())->toBeTrue();

        $mailshotBaseline = $mailshot->stats->refresh()->archived_dispatched_emails;
        expect($mailshotBaseline['number_dispatched_emails'])->toBe(1)
            ->and($mailshotBaseline['number_dispatched_emails_state_opened'])->toBe(1)
            ->and($mailshotBaseline['number_delivered_open_success'])->toBe(1)
            ->and($outbox->stats->refresh()->archived_dispatched_emails['number_dispatched_emails'])->toBe(2)
            ->and($fullyArchivedMailshot->stats->refresh()->number_dispatched_emails)->toBe(1)
            ->and($fullyArchivedBulkRun->stats->refresh()->number_dispatched_emails)->toBe(1);

        \App\Actions\Comms\Mailshot\Hydrators\MailshotHydrateDispatchedEmails::run($mailshot->id);

        expect($mailshot->stats->refresh()->number_dispatched_emails)->toBe(2)
            ->and($mailshot->stats->number_dispatched_emails_state_opened)->toBe(1);

        $reader = new class () {
            use \App\Actions\Traits\WithDispatchedEmailArchiveRead;

            public function connectionFor(int $mailshotId): ?string
            {
                return $this->dispatchedEmailReadConnection('mailshot_has_dispatched_emails', ['mailshot_id' => $mailshotId]);
            }
        };

        expect($reader->connectionFor($mailshot->id))->toBeNull()
            ->and($reader->connectionFor($fullyArchivedMailshot->id))->toBe('archive')
            ->and(DB::connection('archive')->table('email_addresses')->where('email', 'archiver-only-old@example.com')->exists())->toBeTrue();

        $resolvedFromArchive = (new \App\Models\Comms\DispatchedEmail())->resolveRouteBinding($fullyArchivedEmail->id);
        $resolvedFromLive    = (new \App\Models\Comms\DispatchedEmail())->resolveRouteBinding($freshEmail->id);

        expect($resolvedFromArchive)->not->toBeNull()
            ->and($resolvedFromArchive->getConnectionName())->toBe('archive')
            ->and($resolvedFromLive->getConnectionName())->not->toBe('archive');
    });

    test('archiver range options keep parallel workers on disjoint slices', function () {
        config()->set(
            'database.connections.archive',
            array_merge(config('database.connections.'.config('database.default')), ['search_path' => 'archive'])
        );
        DB::purge('archive');
        DB::statement('create schema if not exists archive');

        $outbox = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);

        $makeEmail = function ($date) use ($outbox) {
            return DB::table('dispatched_emails')->insertGetId([
                'outbox_id'  => $outbox->id,
                'state'      => 'sent',
                'data'       => '{}',
                'created_at' => $date,
                'updated_at' => now(),
            ]);
        };

        $old    = $makeEmail('2015-06-15 10:00:00');
        $middle = $makeEmail('2017-06-15 10:00:00');
        $recent = $makeEmail(now()->subDay());

        \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run(
            from: '2016-01-01',
            until: '2018-01-01'
        );

        expect(DB::table('dispatched_emails')->where('id', $middle)->exists())->toBeFalse()
            ->and(DB::table('dispatched_emails')->where('id', $old)->exists())->toBeTrue()
            ->and(DB::table('dispatched_emails')->where('id', $recent)->exists())->toBeTrue();

        \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run(until: '2016-01-01');

        expect(DB::table('dispatched_emails')->where('id', $old)->exists())->toBeFalse()
            ->and(DB::table('dispatched_emails')->where('id', $recent)->exists())->toBeTrue();

        $wouldArchive = \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run(
            until: now()->addYear()->toDateString(),
            dryRun: true
        );

        expect($wouldArchive)->toBe(
            DB::table('dispatched_emails')->where('created_at', '<', now()->subDays(config('archive.email_retention_days')))->count()
        );
    });

    test('archiver exits cleanly when nothing is older than the retention window', function () {
        config()->set(
            'database.connections.archive',
            array_merge(config('database.connections.'.config('database.default')), ['search_path' => 'archive'])
        );
        DB::purge('archive');
        DB::statement('create schema if not exists archive');
        DB::table('dispatched_emails')->where('created_at', '<', now()->subDays(config('archive.email_retention_days')))->delete();

        $this->artisan('comms:archive_dispatched_emails')
            ->expectsOutputToContain('Nothing older than')
            ->assertSuccessful();

        expect(DB::selectOne('select count(*) as n from pg_locks where locktype = ? and pid = pg_backend_pid()', ['advisory'])->n)->toBe(0);
    });

    test('archiver reconciles archive tables when the live schema has moved on', function () {
        config()->set(
            'database.connections.archive',
            array_merge(config('database.connections.'.config('database.default')), ['search_path' => 'archive'])
        );
        DB::purge('archive');
        DB::statement('create schema if not exists archive');

        $outbox  = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
        $emailId = DB::table('dispatched_emails')->insertGetId([
            'outbox_id'  => $outbox->id,
            'state'      => 'sent',
            'data'       => '{}',
            'created_at' => now()->subDays(config('archive.email_retention_days') + 20),
            'updated_at' => now(),
        ]);

        \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run(limit: 1);

        /*
         * A column dropped from the operational table after the archive was first created, still
         * NOT NULL on the archive side: inserts no longer carry it and used to fail outright.
         */
        DB::statement('alter table archive.dispatched_emails add column legacy_counter integer not null default 0');
        DB::statement('alter table archive.dispatched_emails alter column legacy_counter drop default');

        $secondId = DB::table('dispatched_emails')->insertGetId([
            'outbox_id'  => $outbox->id,
            'state'      => 'sent',
            'data'       => '{}',
            'created_at' => now()->subDays(config('archive.email_retention_days') + 19),
            'updated_at' => now(),
        ]);

        \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run(limit: 1);

        expect(DB::table('dispatched_emails')->where('id', $secondId)->exists())->toBeFalse()
            ->and(DB::connection('archive')->table('dispatched_emails')->where('id', $secondId)->exists())->toBeTrue()
            ->and(DB::connection('archive')->table('dispatched_emails')->where('id', $emailId)->exists())->toBeTrue();
    });

    test('archiver tolerates an email address another worker already archived', function () {
        config()->set(
            'database.connections.archive',
            array_merge(config('database.connections.'.config('database.default')), ['search_path' => 'archive'])
        );
        DB::purge('archive');
        DB::statement('create schema if not exists archive');

        $outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
        $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());

        $email = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
            $mailshot,
            $this->customer,
            ['email_address' => 'shared-across-workers@example.com']
        );
        DB::table('dispatched_emails')->where('id', $email->id)
            ->update(['created_at' => now()->subDays(config('archive.email_retention_days') + 40)]);

        $addressId = DB::table('dispatched_emails')->where('id', $email->id)->value('email_address_id');

        \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run(limit: 1);

        expect(DB::connection('archive')->table('email_addresses')->where('id', $addressId)->exists())->toBeTrue();

        // A second worker meets the same address again: it must not clear it, duplicate it, or fail.
        $second = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::make()->handle(
            $mailshot,
            $this->customer,
            ['email_address' => 'shared-across-workers@example.com']
        );
        DB::table('dispatched_emails')->where('id', $second->id)
            ->update(['created_at' => now()->subDays(config('archive.email_retention_days') + 39)]);

        \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run(limit: 1);

        expect(DB::table('dispatched_emails')->where('id', $second->id)->exists())->toBeFalse()
            ->and(DB::connection('archive')->table('dispatched_emails')->where('id', $second->id)->exists())->toBeTrue()
            ->and(DB::connection('archive')->table('email_addresses')->where('id', $addressId)->count())->toBe(1);
    });

    test('archiver dry run counts but does not move anything', function () {
        $outbox  = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
        $emailId = DB::table('dispatched_emails')->insertGetId([
            'outbox_id'  => $outbox->id,
            'state'      => 'sent',
            'data'       => '{}',
            'created_at' => now()->subDays(config('archive.email_retention_days') + 5),
            'updated_at' => now(),
        ]);

        $wouldArchive = \App\Actions\Comms\DispatchedEmail\ArchiveDispatchedEmails::run(dryRun: true);

        expect($wouldArchive)->toBeGreaterThanOrEqual(1)
            ->and(DB::table('dispatched_emails')->where('id', $emailId)->exists())->toBeTrue();
    });
});

describe('mailshot template gallery previews', function () {
    test('the layout endpoint returns compiled html only when asked for a preview', function () {
        $template = EmailTemplate::where('builder', EmailTemplateBuilderEnum::BEEFREE->value)->first()
            ?? EmailTemplate::first();

        $template->update(['compiled_layout' => '<html><body>Preview me</body></html>']);

        $layout = \App\Actions\Comms\EmailTemplate\GetEmailTemplateLayout::make()
            ->asController($template, new \Lorisleiva\Actions\ActionRequest());

        expect($layout)->toBe($template->layout);

        $preview = \App\Actions\Comms\EmailTemplate\GetEmailTemplateLayout::make()
            ->asController($template, \Lorisleiva\Actions\ActionRequest::create('/', 'GET', ['preview' => 1]));

        expect($preview)->toBe(['html' => '<html><body>Preview me</body></html>']);
    });
});

test('late delivery notification does not overwrite a bounce recorded meanwhile', function () {
    $outbox          = $this->shop->outboxes()->first();
    $dispatchedEmail = $outbox->dispatchedEmails()->create([
        'data'    => [],
        'state'   => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SENT,
        'sent_at' => now(),
    ]);

    $staleCopy = \App\Models\Comms\DispatchedEmail::find($dispatchedEmail->id);
    $dispatchedEmail->update(['state' => \App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SOFT_BOUNCE]);

    $sesNotification = \App\Models\Comms\SesNotification::create([
        'message_id' => 'race-delivery-after-bounce',
        'data'       => ['eventType' => 'Delivery', 'delivery' => ['timestamp' => now()->toIso8601String()]],
    ]);

    $action = \App\Actions\Comms\SesNotification\ProcessSesNotification::partialMock();
    $action->shouldReceive('getDispatchedEmail')->andReturn($staleCopy);
    $action->handle($sesNotification);

    expect($dispatchedEmail->refresh()->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SOFT_BOUNCE)
        ->and($dispatchedEmail->emailTrackingEvents()->where('type', 'delivered')->count())->toBe(1);
});


test('UI Index Whatsapp Campaigns', function () {
    WhatsappCampaign::create([
        'group_id'         => $this->group->id,
        'organisation_id'  => $this->organisation->id,
        'shop_id'          => $this->shop->id,
        'name'             => 'Test Whatsapp Campaign',
        'type'             => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'            => WhatsappCampaignStateEnum::SENT,
        'recipients_count' => 42,
        'sent_at'          => now(),
    ]);

    $response = $this->get(route('grp.org.shops.show.marketing.whatsapp_campaigns.index', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Marketing/WhatsappCampaigns')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Whatsapp Campaigns')
                    ->has('actions', 1)
                    ->etc()
            )
            ->has('data.data', 1)
            ->has(
                'data.data.0',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'Test Whatsapp Campaign')
                    ->where('recipients_count', 42)
                    ->where('state_label', 'Sent')
                    ->where('type_label', 'Newsletter')
                    ->etc()
            );
    });
});

test('UI Whatsapp Campaign Workshop', function () {
    $campaign = WhatsappCampaign::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'name'            => 'Workshop Campaign',
        'type'            => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'           => WhatsappCampaignStateEnum::IN_PROCESS,
    ]);

    $response = $this->get(route('grp.org.shops.show.marketing.whatsapp_campaigns.workshop', [
        $this->organisation->slug,
        $this->shop->slug,
        $campaign->slug,
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Marketing/WhatsappCampaignWorkshop')
            ->has('templates')
            ->has('mergeTags')
            ->where('campaign.name', 'Workshop Campaign')
            ->has('journey', 2)
            ->where('journey.0.key', 'compose')
            ->where('journey.0.current', true)
            ->where('journey.1.key', 'review')
            ->where('journey.1.disabled', true)
            ->where('updateRoute.name', 'grp.org.shops.show.marketing.whatsapp_campaigns.update');
    });
});

test('UI Whatsapp Campaign review step', function () {
    $campaign = WhatsappCampaign::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'name'            => 'Review Campaign',
        'type'            => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'           => WhatsappCampaignStateEnum::IN_PROCESS,
    ]);

    $response = $this->get(route('grp.org.shops.show.marketing.whatsapp_campaigns.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $campaign->slug,
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Marketing/WhatsappCampaign')
            ->where('campaign.name', 'Review Campaign')
            ->where('template', null)
            ->has('journey', 2)
            ->where('journey.1.key', 'review')
            ->where('journey.1.current', true);
    });
});

test('Whatsapp campaign workshop previews the template banner and links to the templates', function () {
    $media = \App\Models\Helpers\Media::create([
        'group_id'              => $this->group->id,
        'model_type'            => 'MetaMessageTemplate',
        'model_id'              => 0,
        'collection_name'       => 'header',
        'ulid'                  => (string) \Illuminate\Support\Str::ulid(),
        'name'                  => 'banner',
        'file_name'             => 'banner.png',
        'mime_type'             => 'image/png',
        'disk'                  => 'public',
        'conversions_disk'      => 'public',
        'size'                  => 10,
        'manipulations'         => [],
        'custom_properties'     => [],
        'generated_conversions' => [],
        'responsive_images'     => [],
    ]);

    $template = \App\Models\Chat\MetaMessageTemplate::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'meta_channel_id' => \App\Models\Chat\MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp'])->id,
        'template_id'     => 'banner'.$this->shop->id,
        'name'            => 'banner_template',
        'status'          => 'APPROVED',
        'category'        => 'MARKETING',
        'header_media_id' => $media->id,
        'data'            => ['components' => [['type' => 'HEADER', 'format' => 'IMAGE']]],
    ]);

    $campaign = WhatsappCampaign::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'name'            => 'Banner Campaign',
        'meta_message_template_id' => $template->id,
        'type'            => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'           => WhatsappCampaignStateEnum::IN_PROCESS,
    ]);

    $shopParameters = [$this->organisation->slug, $this->shop->slug];

    $this->get(route('grp.org.shops.show.marketing.whatsapp_campaigns.workshop', [...$shopParameters, $campaign->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('templates', fn ($templates) => collect($templates)->firstWhere('label', 'banner_template')['mediaPreview'] === $template->headerImageUrl()));

    expect($template->headerImageUrl())->toStartWith('http');

    $this->get(route('grp.org.shops.show.marketing.whatsapp_campaigns.show', [...$shopParameters, $campaign->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('template.mediaPreview', $template->headerImageUrl()));

    $templatesUrl = route('grp.org.shops.show.chat.whatsapp_templates.index', $shopParameters);

    $this->get(route('grp.org.shops.show.marketing.whatsapp_campaigns.index', $shopParameters))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pageHead.subNavigation', fn ($tabs) => collect($tabs)->pluck('route.name')->all() === [
                'grp.org.shops.show.marketing.whatsapp_campaigns.index',
                'grp.org.shops.show.marketing.whatsapp_campaigns.subscribers.index',
                'grp.org.shops.show.chat.whatsapp_templates.index',
            ]));

    $this->get($templatesUrl)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Chat/WhatsappTemplates')
            ->has('pageHead.subNavigation', 3));

    $tabsFor = fn (string $url) => collect($this->get($url)->assertOk()->inertiaProps('pageHead.subNavigation'))->pluck('route.name')->all();

    $originalRoles = $this->user->getRoleNames()->all();

    actingAsUserWithOnlyPermissions($this->user, ["marketing.{$this->shop->id}.view"]);
    expect($tabsFor(route('grp.org.shops.show.marketing.whatsapp_campaigns.index', $shopParameters)))
        ->not->toContain('grp.org.shops.show.chat.whatsapp_templates.index');

    actingAsUserWithOnlyPermissions($this->user, ["chat-m.{$this->shop->id}"]);
    expect($tabsFor($templatesUrl))->toBe(['grp.org.shops.show.chat.whatsapp_templates.index']);

    $this->user->syncPermissions([]);
    actingAsUserWithRoles($this->user, $originalRoles);
});

test('Whatsapp campaign sends run on their own queue lane, apart from email', function () {
    $lane = (new \App\Actions\Comms\WhatsappCampaign\SendWhatsappDeliveryChannel())->jobQueue;

    expect($lane)->toBe('whatsapp-send')
        ->and((new \App\Actions\Comms\WhatsappCampaign\ProcessSendWhatsappCampaign())->jobQueue)->toBe($lane)
        ->and(config("horizon.defaults.$lane.queue"))->toBe([$lane])
        ->and(config("horizon.environments.production.$lane.maxProcesses"))->toBeGreaterThan(0)
        ->and(config("horizon.environments.local.redis.queue"))->toContain($lane)
        ->and(config('horizon.environments.staging.redis.queue'))->toContain($lane);
});

test('Store Whatsapp Campaign redirects into the workshop with defaults', function () {
    $response = $this->post(
        route('grp.org.shops.show.marketing.whatsapp_campaigns.store', [$this->organisation->slug, $this->shop->slug])
    );

    $campaign = WhatsappCampaign::where('shop_id', $this->shop->id)->latest('id')->first();

    expect($campaign)->not->toBeNull()
        ->and($campaign->state)->toBe(WhatsappCampaignStateEnum::IN_PROCESS)
        ->and($campaign->type)->toBe(WhatsappCampaignTypeEnum::NEWSLETTER)
        ->and($campaign->name)->toContain('New campaign by')
        ->and($campaign->slug)->not->toBeEmpty();

    $response->assertRedirect(route('grp.org.shops.show.marketing.whatsapp_campaigns.workshop', [
        $this->organisation->slug,
        $this->shop->slug,
        $campaign->slug,
    ]));
});

test('Store Whatsapp Campaign twice does not collide on the default name', function () {
    $route = route('grp.org.shops.show.marketing.whatsapp_campaigns.store', [$this->organisation->slug, $this->shop->slug]);

    $campaignsBefore = WhatsappCampaign::where('shop_id', $this->shop->id)->count();

    $this->post($route);
    $this->post($route);

    expect(WhatsappCampaign::where('shop_id', $this->shop->id)->count())->toBe($campaignsBefore + 2);
});

test('Update Whatsapp Campaign sets the template and completes the compose step', function () {
    $campaign = WhatsappCampaign::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'name'            => 'Updatable Campaign',
        'type'            => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'           => WhatsappCampaignStateEnum::IN_PROCESS,
    ]);

    $this->patch(
        route('grp.org.shops.show.marketing.whatsapp_campaigns.update', [
            $this->organisation->slug,
            $this->shop->slug,
            $campaign->slug,
        ]),
        ['name' => 'Renamed Campaign']
    );

    expect($campaign->refresh()->name)->toBe('Renamed Campaign');
});

test('a scheduled campaign that came due unsendable is stopped rather than sent', function () {
    $campaign = WhatsappCampaign::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'name'            => 'Unsendable Scheduled Campaign',
        'type'            => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'           => WhatsappCampaignStateEnum::SCHEDULED,
        'scheduled_at'    => now()->subMinute(),
    ]);

    RunWhatsappCampaignScheduled::run();

    $campaign->refresh();

    expect($campaign->state)->toBe(WhatsappCampaignStateEnum::STOPPED)
        ->and($campaign->stopped_at)->not->toBeNull()
        ->and($campaign->start_sending_at)->toBeNull()
        ->and(Arr::get($campaign->data, 'stopped_reason'))->toBe('Choose a template before sending this campaign.');
});

test('a campaign whose channels all stopped does not stay in sending', function () {
    $campaign = WhatsappCampaign::create([
        'group_id'         => $this->group->id,
        'organisation_id'  => $this->organisation->id,
        'shop_id'          => $this->shop->id,
        'name'             => 'Stopped Channels Campaign',
        'type'             => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'            => WhatsappCampaignStateEnum::SENDING,
        'recipients_count' => 2,
        'start_sending_at' => now(),
    ]);

    WhatsappDeliveryChannel::create([
        'whatsapp_campaign_id' => $campaign->id,
        'number_messages'      => 1,
        'state'                => WhatsappDeliveryChannelStateEnum::SENT,
        'sent_at'              => now(),
    ]);

    WhatsappDeliveryChannel::create([
        'whatsapp_campaign_id' => $campaign->id,
        'number_messages'      => 1,
        'state'                => WhatsappDeliveryChannelStateEnum::STOPPED,
    ]);

    UpdateWhatsappCampaignSentState::run($campaign);

    expect($campaign->refresh()->state)->toBe(WhatsappCampaignStateEnum::STOPPED)
        ->and($campaign->stopped_at)->not->toBeNull();
});

test('comms pages need a permission for the shop, marketing staff of other shops read them and cannot open the workshop', function () {
    $shop       = $this->shop;
    $parameters = [$this->organisation->slug, $shop->slug];
    $outbox     = $shop->outboxes()->where('model_type', '!=', 'Mailshot')->whereNotNull('code')->firstOrFail();
    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ['group-reports']);
        $this->get(route('grp.org.shops.show.dashboard.comms.dashboard', $parameters))->assertForbidden();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.show', [...$parameters, $outbox->slug]))->assertForbidden();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.workshop', [...$parameters, $outbox->slug]))->assertForbidden();

        $permissionClass = app(\Spatie\Permission\PermissionRegistrar::class)->getPermissionClass();
        if (!$permissionClass::where('name', 'marketing.999999999.view')->exists()) {
            $permissionClass::where('name', "marketing.$shop->id.view")->firstOrFail()->replicate()->fill(['name' => 'marketing.999999999.view'])->save();
        }
        actingAsUserWithOnlyPermissions($this->user, ['marketing.999999999.view']);
        $this->get(route('grp.org.shops.show.dashboard.comms.dashboard', $parameters))->assertOk();
        $otherShopOutbox = $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.show', [...$parameters, $outbox->slug]))->assertOk()->viewData('page')['props'];
        expect($otherShopOutbox['pageHead']['actions'])->toBeEmpty();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.workshop', [...$parameters, $outbox->slug]))->assertForbidden();

        foreach (["crm.$shop->id.view", "orders.$shop->id.view", "web.$shop->id.view", "marketing.$shop->id.view"] as $permission) {
            actingAsUserWithOnlyPermissions($this->user, [$permission]);
            $this->get(route('grp.org.shops.show.dashboard.comms.dashboard', $parameters))->assertOk();
            $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.show', [...$parameters, $outbox->slug]))->assertOk();
        }
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
});

test('comms has no email bulk run page', function () {
    expect(\Illuminate\Support\Facades\Route::has('grp.org.fulfilments.show.operations.comms.outboxes.show.email-bulk-runs.show'))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Route::has('grp.org.shops.show.dashboard.comms.outboxes.show.email-bulk-runs.show'))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Route::has('grp.org.fulfilments.show.operations.comms.outboxes.show'))->toBeTrue()
        ->and(\Illuminate\Support\Facades\Route::has('grp.org.shops.show.dashboard.comms.outboxes.show'))->toBeTrue();
});

test('outbox emails, their workshop and subscribers are changed only by marketing staff of the shop, INI-076', function () {
    $unguarded = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'grp.models.') && is_string($route->getAction('uses')))
        ->map(fn ($route) => \Illuminate\Support\Str::before($route->getAction('uses'), '@'))
        ->filter(fn (string $action) => (str_starts_with($action, 'App\\Actions\\Comms\\') || str_starts_with($action, 'App\\Actions\\Helpers\\AwsEmail\\')) && !method_exists($action, 'authorize'))
        ->unique()->values()->all();
    expect($unguarded)->toBe([]);

    $shop       = $this->shop;
    $parameters = [$this->organisation->slug, $shop->slug];
    /** @var Outbox $outbox */
    $outbox = $shop->outboxes()->where('model_type', '!=', 'Mailshot')->whereNotNull('code')
        ->where('builder', '!=', \App\Enums\Comms\Outbox\OutboxBuilderEnum::BLADE)
        ->whereHas('emailOngoingRun.email.unpublishedSnapshot')->firstOrFail();
    $snapshot       = $outbox->emailOngoingRun->email->unpublishedSnapshot;
    $originalLayout = $snapshot->layout;
    $outboxName     = $outbox->name;

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    $outboxPage = fn () => $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.show', [...$parameters, $outbox->slug, 'tab' => 'showcase']))->assertOk()->viewData('page')['props'];

    try {
        actingAsUserWithOnlyPermissions($this->user, ["marketing.$shop->id.view", "web.$shop->id.edit", "crm.$shop->id.view"]);
        $this->patch(route('grp.models.shop.outboxes.workshop.update', [$shop->id, $outbox->id]), ['layout' => ['changed' => true]])->assertForbidden();
        $this->post(route('grp.models.shop.outboxes.publish', [$shop->id, $outbox->id]), ['layout' => ['changed' => true], 'compiled_layout' => '<p>x</p>'])->assertForbidden();
        $this->patch(route('grp.models.shop.outboxes.update', [$shop->id, $outbox->id]), ['name' => 'Changed without permission'])->assertForbidden();
        $this->post(route('grp.models.shop.outboxes.workshop.store.template', [$shop->id, $outbox->id]), ['layout' => ['changed' => true]])->assertForbidden();
        $this->post(route('grp.models.outboxes.subscriber.store', [$outbox->slug]), ['external_emails' => ['someone@example.com']])->assertForbidden();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.workshop', [...$parameters, $outbox->slug]))->assertForbidden();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.edit', [...$parameters, $outbox->slug]))->assertForbidden();
        $readOnly = $outboxPage();
        expect($readOnly['pageHead']['actions'])->toBeEmpty()
            ->and($readOnly['showcase']['can_edit'])->toBeFalse()
            ->and($snapshot->refresh()->layout)->toEqual($originalLayout)
            ->and($outbox->refresh()->name)->toBe($outboxName);

        actingAsUserWithOnlyPermissions($this->user, ["marketing.$shop->id.edit"]);
        $editable = $outboxPage();
        expect($editable['pageHead']['actions'])->not->toBeEmpty()
            ->and($editable['showcase']['can_edit'])->toBeTrue();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.workshop', [...$parameters, $outbox->slug]))->assertOk();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.edit', [...$parameters, $outbox->slug]))->assertOk();
        $this->patch(route('grp.models.shop.outboxes.workshop.update', [$shop->id, $outbox->id]), ['layout' => ['changed' => true]])->assertRedirect()->assertSessionHasNoErrors();
        expect($outbox->refresh()->emailOngoingRun->email->unpublishedSnapshot->layout)->toEqual(['changed' => true]);

        $groupTemplate = \App\Models\Comms\EmailTemplate::whereNull('shop_id')->firstOrFail();
        $this->patch(route('grp.models.shop.email-template.update', [$shop->id, $groupTemplate->id]), ['name' => 'Changed without a shop'])->assertForbidden();
        $this->post(route('grp.models.shop.email-template.send-test', [$shop->id, $groupTemplate->id]), ['email' => 'test@example.com', 'compiled_layout' => '<p>x</p>'])->assertNotFound();

        [, , $otherShop] = createOwnShop('comms-permissions-other-shop');
        actingAsUserWithOnlyPermissions($this->user, ["marketing.$otherShop->id.edit"]);
        $this->patch(route('grp.models.shop.outboxes.workshop.update', [$otherShop->id, $outbox->id]), ['layout' => ['changed' => 'elsewhere']])->assertForbidden();
        $this->post(route('grp.models.shop.outboxes.send.test', [$otherShop->id, $outbox->id]), ['email' => 'test@example.com', 'compiled_layout' => '<p>x</p>'])->assertForbidden();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.workshop', [$otherShop->organisation->slug, $otherShop->slug, $outbox->slug]))->assertNotFound();
        $this->get(route('grp.org.shops.show.dashboard.comms.outboxes.show', [$otherShop->organisation->slug, $otherShop->slug, $outbox->slug]))->assertNotFound();
        expect($outbox->refresh()->emailOngoingRun->email->unpublishedSnapshot->layout)->toEqual(['changed' => true]);
    } finally {
        $snapshot->update(['layout' => $originalLayout]);
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
});

test('email copy and outbox users json refuse staff without the shop comms rules', function () {
    $outbox          = createOutboxDirectly($this->shop, OutboxCode::REORDER_REMINDER);
    $dispatchedEmail = $outbox->dispatchedEmails()->create(['data' => []]);
    StoreEmailCopy::make()->action($dispatchedEmail, ['subject' => 'Permission subject', 'body' => 'Permission body']);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.{$this->shop->id}.view"]);
    $this->getJson(route('grp.json.email.dispatched-email.copy', $dispatchedEmail->id))->assertForbidden();
    $this->getJson(route('grp.json.outbox.users.index', $outbox))->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["marketing.{$this->shop->id}.view"]);
    $this->getJson(route('grp.json.outbox.users.index', $outbox))->assertOk();

    actingAsUserWithOnlyPermissions($user, ["crm.{$this->shop->id}.view"]);
    $this->getJson(route('grp.json.email.dispatched-email.copy', $dispatchedEmail->id))->assertOk()->assertJsonPath('subject', 'Permission subject');
});

test('mailshot template and urls json answer the marketing staff of any shop and refuse other staff', function (Mailshot $mailshot) {
    $otherShop = $this->shop;
    expect($otherShop->id)->not->toBe($mailshot->shop_id);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
    $urls = [
        route('grp.json.mailshot.template', $mailshot->id),
        route('grp.json.mailshot.urls', $mailshot->id),
    ];

    actingAsUserWithOnlyPermissions($user, ["products.$mailshot->shop_id.view"]);
    foreach ($urls as $url) {
        $this->getJson($url)->assertForbidden();
    }

    foreach (["marketing.$mailshot->shop_id.view", "marketing.$otherShop->id.view"] as $marketingRule) {
        actingAsUserWithOnlyPermissions($user, [$marketingRule]);
        foreach ($urls as $url) {
            $this->getJson($url)->assertOk();
        }
    }
})->depends('update mailshot');

test('workshop opened with a template keeps the saved draft once it has been edited', function () {
    $outbox   = $this->shop->outboxes()->where('outboxes.code', OutboxCodeEnum::MARKETING)->first();
    $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
    $template = $this->group->emailTemplates()->create([
        'slug'      => 'help-4152-'.$mailshot->id,
        'name'      => 'HELP-4152 template',
        'state'     => EmailTemplateStateEnum::ACTIVE,
        'builder'   => EmailTemplateBuilderEnum::BEEFREE,
        'layout'    => ['body' => 'template content'],
        'arguments' => [],
        'data'      => [],
        'is_seeded' => false,
        'active_at' => now(),
    ]);
    $workshopUrl = route('grp.org.shops.show.marketing.mailshots.workshop', [$this->organisation, $this->shop, $mailshot->slug, 'template' => $template->slug]);

    $this->get($workshopUrl)->assertInertia(fn (AssertableInertia $page) => $page->where('unpublished_layout', ['body' => 'template content'])->etc());

    $this->travel(2)->seconds();
    UpdateWorkshopMailShot::make()->handle($mailshot->refresh(), ['layout' => ['body' => 'translated draft']]);

    $this->get($workshopUrl)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('unpublished_layout', ['body' => 'translated draft'])
        ->where('openTemplateSelector', false)
        ->etc());
});

test('updated products merge tag renders the price change product list', function () {
    $sender = new class () {
        use WithSendBulkEmails;
    };

    $replace = fn (string $tag) => (fn () => $this->replaceMergeTags($tag, new DispatchedEmail(), additionalData: ['products' => '<table>SoyP-01</table>']))->call($sender);

    expect($replace('Updated Products'))->toBe('<table>SoyP-01</table>')
        ->and($replace('Products'))->toBe('<table>SoyP-01</table>');
});

test('emails send AVIF and WebP image links as the uploaded JPEG, both imgproxy and website short links', function () {
    $media = UploadImagesToEmail::run($this->shop, ['images' => [UploadedFile::fake()->image('zcc-display.jpg', 40, 40)]])->first();

    $image           = $media->getImage()->resize(0, 600);
    $avifUrl         = GetImgProxyUrl::run((clone $image)->extension('avif'));
    $webpUrl         = GetImgProxyUrl::run((clone $image)->extension('webp'));
    $jpegUrl         = GetImgProxyUrl::run((clone $image)->extension(null));
    $bannerAvifUrl   = GetImgProxyUrl::run($media->getImage()->resize(1440, 1440)->quality(70)->extension('avif'));
    $bannerJpegUrl   = GetImgProxyUrl::run($media->getImage()->resize(1440, 1440)->quality(70)->extension(null));
    $shortener       = ShortenWebsiteImageUrls::make();
    preg_match($shortener->pattern(), $avifUrl, $avifParts);
    $shortAvifUrl    = $shortener->shortUrl($avifParts, 'https://www.awartisan.test', 'zcc-display');
    $notOurs         = 'https://cdn.example.com/i/abc/AbCdEfGh/360x360.avif';

    $html = ConvertEmailImagesToOriginalFormat::run("<img src=\"$avifUrl\"><img src=\"$webpUrl\"><img src=\"$shortAvifUrl\"><img src=\"$notOurs\"><img src=\"$bannerAvifUrl\">");

    expect($shortAvifUrl)->toEndWith('/zcc-display.avif')
        ->and($jpegUrl)->not->toContain('.avif')
        ->and($bannerAvifUrl)->toContain('/q:70/')
        ->and($html)->toBe("<img src=\"$jpegUrl\"><img src=\"$jpegUrl\"><img src=\"$jpegUrl\"><img src=\"$notOurs\"><img src=\"$bannerJpegUrl\">")
        ->and(ConvertEmailImagesToOriginalFormat::run('<img src="'.$jpegUrl.'">'))->toBe('<img src="'.$jpegUrl.'">');

    $sentHtml = null;
    SendSesEmail::shouldRun()->andReturnUsing(function (string $subject, string $emailHtmlBody, DispatchedEmail $dispatchedEmail) use (&$sentHtml) {
        $sentHtml = $emailHtmlBody;

        return $dispatchedEmail;
    });
    $sender = new class () {
        use WithSendBulkEmails;
    };

    $sender->sendEmailWithMergeTags(new DispatchedEmail(), 'shop@example.com', 'Written in the Stars', "<p>Zodiac\n    fizzers</p>\n<img\nsrc=\"$avifUrl\"\nalt=\"Sun > Moon\nZodiac\"><a\nhref=\"https://shop.test/long/\npath\">Shop</a>");

    expect($sentHtml)->toBe("<p>Zodiac fizzers</p> <img src=\"$jpegUrl\" alt=\"Sun > MoonZodiac\"><a href=\"https://shop.test/long/path\">Shop</a>");
});

test('a merge tag link inside an Outlook only block is filled in too, so the button works in Outlook desktop, HELP-5086', function () {
    $sentHtml = null;
    SendSesEmail::shouldRun()->andReturnUsing(function (string $subject, string $emailHtmlBody, DispatchedEmail $dispatchedEmail) use (&$sentHtml) {
        $sentHtml = $emailHtmlBody;

        return $dispatchedEmail;
    });
    $sender = new class () {
        use WithSendBulkEmails;
    };

    $sender->sendEmailWithMergeTags(
        new DispatchedEmail(),
        'shop@example.com',
        'Your new invoice',
        '<a href="[Invoice_Url]"><!--[if mso]><style>a[href]{}</style><v:roundrect href="[Invoice_Url]"><![endif]--><span>View invoice</span></a>',
        invoiceUrl: 'https://www.aw-fulfilment.test/app/fulfilment/billing/invoices/awfi1'
    );

    expect($sentHtml)->toBe('<a href="https://www.aw-fulfilment.test/app/fulfilment/billing/invoices/awfi1"><!--[if mso]><style>a[href]{}</style><v:roundrect href="https://www.aw-fulfilment.test/app/fulfilment/billing/invoices/awfi1"><![endif]--><span>View invoice</span></a>');
});

function whatsappCampaignBatchFixture(\App\Models\Catalogue\Shop $shop, bool $withHeader, int $numberRecipients): array
{
    $metaChannel = \App\Models\Chat\MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);

    $shop->update(['settings' => array_merge($shop->settings ?? [], [
        'whatsapp' => ['phone_number_id' => 'batch-'.\Illuminate\Support\Str::random(8), 'access_token' => 'batch-token'],
    ])]);

    $components   = [['type' => 'BODY', 'text' => 'Our arts are back in stock']];
    $headerMediaId = null;

    if ($withHeader) {
        $media = \App\Models\Helpers\Media::create([
            'group_id'              => $shop->group_id,
            'model_type'            => 'MetaMessageTemplate',
            'model_id'              => 0,
            'collection_name'       => 'header',
            'ulid'                  => (string) \Illuminate\Support\Str::ulid(),
            'name'                  => 'banner',
            'file_name'             => 'banner.png',
            'mime_type'             => 'image/png',
            'disk'                  => 'media_test',
            'conversions_disk'      => 'media_test',
            'size'                  => 10,
            'manipulations'         => [],
            'custom_properties'     => [],
            'generated_conversions' => [],
            'responsive_images'     => [],
        ]);

        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($media->getPath()));
        file_put_contents($media->getPath(), 'png');

        $headerMediaId = $media->id;
        array_unshift($components, ['type' => 'HEADER', 'format' => 'IMAGE']);
    }

    $template = \App\Models\Chat\MetaMessageTemplate::create([
        'group_id'        => $shop->group_id,
        'organisation_id' => $shop->organisation_id,
        'shop_id'         => $shop->id,
        'meta_channel_id' => $metaChannel->id,
        'template_id'     => 'batch-'.\Illuminate\Support\Str::random(10),
        'name'            => 'batch_'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)),
        'language'        => 'en_GB',
        'status'          => 'APPROVED',
        'category'        => 'MARKETING',
        'header_media_id' => $headerMediaId,
        'data'            => ['components' => $components, 'merge_tags' => ['body' => []]],
    ]);

    $campaign = WhatsappCampaign::create([
        'group_id'                 => $shop->group_id,
        'organisation_id'          => $shop->organisation_id,
        'shop_id'                  => $shop->id,
        'name'                     => 'Batch Campaign '.\Illuminate\Support\Str::random(6),
        'type'                     => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'                    => WhatsappCampaignStateEnum::SENDING,
        'meta_message_template_id' => $template->id,
        'recipients_count'         => $numberRecipients,
        'start_sending_at'         => now(),
    ]);

    $deliveryChannel = WhatsappDeliveryChannel::create([
        'whatsapp_campaign_id' => $campaign->id,
        'number_messages'      => $numberRecipients,
        'state'                => WhatsappDeliveryChannelStateEnum::READY,
    ]);

    $recipients = collect(range(1, $numberRecipients))->map(function (int $index) use ($shop, $metaChannel, $campaign, $deliveryChannel) {
        $phone = '4479'.random_int(10000000, 99999999);

        \App\Models\Chat\MetaChatSession::create([
            'ulid'            => (string) \Illuminate\Support\Str::ulid(),
            'meta_channel_id' => $metaChannel->id,
            'shop_id'         => $shop->id,
            'phone_number'    => '+'.$phone,
            'status'          => \App\Enums\CRM\Livechat\ChatSessionStatusEnum::ACTIVE,
            'language_id'     => 68,
            'priority'        => \App\Enums\CRM\Livechat\ChatPriorityEnum::NORMAL,
        ]);

        return \App\Models\Comms\WhatsappRecipient::create([
            'whatsapp_campaign_id'         => $campaign->id,
            'whatsapp_delivery_channel_id' => $deliveryChannel->id,
            'recipient_type'               => 'Customer',
            'recipient_id'                 => $index,
            'recipient_name'               => 'Contact '.$index,
            'phone'                        => $phone,
            'data'                         => ['merge_tags' => [], 'template_parameters' => [], 'missing_tags' => []],
        ]);
    });

    return [$campaign, $deliveryChannel, $recipients];
}

function whatsappCampaignRecipientMessage(\App\Models\Comms\WhatsappRecipient $recipient): ?\App\Models\Chat\MetaChatMessage
{
    $recipient->refresh();

    return $recipient->meta_chat_message_id
        ? \App\Models\Chat\MetaChatMessage::find($recipient->meta_chat_message_id)
        : null;
}

test('a dropped connection on the header upload fails one contact, the batch finishes and the header is uploaded once per batch', function () {
    [, , $shop] = createOwnShop('whatsapp-campaign-batches');
    [$campaign, $deliveryChannel, $recipients] = whatsappCampaignBatchFixture($shop, true, 3);

    $uploads = 0;
    Http::fake(function ($request) use (&$uploads) {
        if (str_ends_with($request->url(), '/media')) {
            $uploads++;

            return $uploads <= SendWhatsappDeliveryChannel::MEDIA_UPLOAD_ATTEMPTS
                ? Http::failedConnection('cURL error 52: Empty reply from server')
                : Http::response(['id' => 'uploaded-header']);
        }

        return Http::response(['messages' => [['id' => 'wamid.'.\Illuminate\Support\Str::random(8)]]]);
    });

    SendWhatsappDeliveryChannel::run($deliveryChannel->id);

    $failed = whatsappCampaignRecipientMessage($recipients[0]);

    expect($deliveryChannel->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::SENT)
        ->and($campaign->refresh()->state)->toBe(WhatsappCampaignStateEnum::SENT)
        ->and($uploads)->toBe(SendWhatsappDeliveryChannel::MEDIA_UPLOAD_ATTEMPTS + 1)
        ->and($failed->state)->toBe(\App\Enums\CRM\Livechat\ChatMessageStateEnum::FAILED)
        ->and(Arr::get($failed->metadata, 'wa_error.message'))->toContain('cURL error 52')
        ->and(whatsappCampaignRecipientMessage($recipients[1])->state)->toBe(\App\Enums\CRM\Livechat\ChatMessageStateEnum::SENT)
        ->and(whatsappCampaignRecipientMessage($recipients[2])->state)->toBe(\App\Enums\CRM\Livechat\ChatMessageStateEnum::SENT);

    expect(Http::recorded(fn ($request) => str_ends_with($request->url(), '/marketing_messages')))->toHaveCount(2);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/marketing_messages')
        && Arr::get($request->data(), 'template.components.0.parameters.0.image.id') === 'uploaded-header');
});

test('a dropped connection on a campaign send fails that contact without sending it again, and the batch finishes', function () {
    [, , $shop] = createOwnShop('whatsapp-campaign-batches');
    [$campaign, $deliveryChannel, $recipients] = whatsappCampaignBatchFixture($shop, false, 2);

    $sends = 0;
    Http::fake(function () use (&$sends) {
        $sends++;

        return $sends === 1
            ? Http::failedConnection('cURL error 52: Empty reply from server')
            : Http::response(['messages' => [['id' => 'wamid.'.\Illuminate\Support\Str::random(8)]]]);
    });

    SendWhatsappDeliveryChannel::run($deliveryChannel->id);

    expect($sends)->toBe(2)
        ->and(whatsappCampaignRecipientMessage($recipients[0])->state)->toBe(\App\Enums\CRM\Livechat\ChatMessageStateEnum::FAILED)
        ->and(whatsappCampaignRecipientMessage($recipients[1])->state)->toBe(\App\Enums\CRM\Livechat\ChatMessageStateEnum::SENT)
        ->and($deliveryChannel->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::SENT)
        ->and($campaign->refresh()->state)->toBe(WhatsappCampaignStateEnum::SENT);
});

test('a campaign send job that fails stops its channel so the campaign does not stay in sending', function () {
    [, , $shop] = createOwnShop('whatsapp-campaign-batches');
    [$campaign, $deliveryChannel] = whatsappCampaignBatchFixture($shop, false, 1);

    $deliveryChannel->update(['state' => WhatsappDeliveryChannelStateEnum::SENDING]);

    SendWhatsappDeliveryChannel::make()->jobFailed(new \RuntimeException('Worker died'), $deliveryChannel->id);

    expect($deliveryChannel->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::STOPPED)
        ->and($campaign->refresh()->state)->toBe(WhatsappCampaignStateEnum::STOPPED)
        ->and($campaign->stopped_at)->not->toBeNull();
});

test('a campaign channel that another job is sending is not sent twice, it is tried again later', function () {
    [, , $shop] = createOwnShop('whatsapp-campaign-batches');
    [, $deliveryChannel] = whatsappCampaignBatchFixture($shop, false, 1);

    Http::fake();
    Queue::fake();

    $lock = \Illuminate\Support\Facades\Cache::store('redis')->lock(SendWhatsappDeliveryChannel::lockKey($deliveryChannel->id), 60);
    $lock->get();

    try {
        SendWhatsappDeliveryChannel::run($deliveryChannel->id);
    } finally {
        $lock->forceRelease();
    }

    $retries = Queue::pushed(\Lorisleiva\Actions\Decorators\JobDecorator::class)
        ->filter(fn ($job) => $job->getAction() instanceof SendWhatsappDeliveryChannel);

    Http::assertNothingSent();
    expect($deliveryChannel->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::READY)
        ->and($retries)->toHaveCount(1)
        ->and($retries->first()->getParameters()[0])->toBe($deliveryChannel->id);
});

test('staff can stop a sending whatsapp campaign and resume it, which sends only the channels that did not finish', function () {
    $campaign = WhatsappCampaign::create([
        'group_id'         => $this->group->id,
        'organisation_id'  => $this->organisation->id,
        'shop_id'          => $this->shop->id,
        'name'             => 'Stop And Resume Campaign',
        'type'             => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'            => WhatsappCampaignStateEnum::SENDING,
        'recipients_count' => 3,
        'start_sending_at' => now(),
    ]);

    $channel = fn (WhatsappDeliveryChannelStateEnum $state) => WhatsappDeliveryChannel::create([
        'whatsapp_campaign_id' => $campaign->id,
        'number_messages'      => 1,
        'state'                => $state,
        'sent_at'              => $state == WhatsappDeliveryChannelStateEnum::SENT ? now() : null,
    ]);

    $waiting = $channel(WhatsappDeliveryChannelStateEnum::READY);
    $stuck   = $channel(WhatsappDeliveryChannelStateEnum::SENDING);
    $sent    = $channel(WhatsappDeliveryChannelStateEnum::SENT);

    $parameters = [$this->organisation->slug, $this->shop->slug, $campaign->slug];

    $this->postJson(route('grp.org.shops.show.marketing.whatsapp_campaigns.stop', $parameters))->assertOk();

    expect($campaign->refresh()->state)->toBe(WhatsappCampaignStateEnum::STOPPED)
        ->and($campaign->stopped_at)->not->toBeNull()
        ->and($waiting->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::STOPPED)
        ->and($stuck->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::SENDING)
        ->and($sent->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::SENT);

    $this->get(route('grp.org.shops.show.marketing.whatsapp_campaigns.show', $parameters))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canResume', true)
            ->where('resumeRoute.name', 'grp.org.shops.show.marketing.whatsapp_campaigns.resume')
            ->where('stopRoute.name', 'grp.org.shops.show.marketing.whatsapp_campaigns.stop'));

    Queue::fake();

    $this->postJson(route('grp.org.shops.show.marketing.whatsapp_campaigns.resume', $parameters))->assertOk();

    $resumed = Queue::pushed(\Lorisleiva\Actions\Decorators\JobDecorator::class)
        ->filter(fn ($job) => $job->getAction() instanceof SendWhatsappDeliveryChannel)
        ->map(fn ($job) => $job->getParameters()[0])
        ->sort()
        ->values()
        ->all();

    expect($campaign->refresh()->state)->toBe(WhatsappCampaignStateEnum::SENDING)
        ->and($campaign->stopped_at)->toBeNull()
        ->and($waiting->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::READY)
        ->and($stuck->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::READY)
        ->and($sent->refresh()->state)->toBe(WhatsappDeliveryChannelStateEnum::SENT)
        ->and($resumed)->toBe([$waiting->id, $stuck->id]);
});

test('a whatsapp campaign stopped before it ever sent cannot be resumed', function () {
    $campaign = WhatsappCampaign::create([
        'group_id'        => $this->group->id,
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'name'            => 'Never Sent Campaign',
        'type'            => WhatsappCampaignTypeEnum::NEWSLETTER,
        'state'           => WhatsappCampaignStateEnum::STOPPED,
        'stopped_at'      => now(),
    ]);

    $this->postJson(route('grp.org.shops.show.marketing.whatsapp_campaigns.resume', [$this->organisation->slug, $this->shop->slug, $campaign->slug]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('campaign');

    expect($campaign->refresh()->state)->toBe(WhatsappCampaignStateEnum::STOPPED);
});

test('a rejected email counts once as a failed send of its mailshot', function () {
    $outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->firstOrFail();
    $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
    $mailshot->stats()->update([
        'number_dispatched_emails_state_error'                => 1,
        'number_dispatched_emails_state_rejected_by_provider' => 3,
        'number_dispatched_emails_state_delivered'            => 5,
    ]);

    \App\Actions\Comms\Mailshot\Hydrators\MailshotHydrateCumulativeDispatchedEmails::run($mailshot->refresh());

    $stats = $mailshot->stats()->first();

    expect($stats->number_try_send_failure)->toBe(4)
        ->and($stats->number_try_send_success)->toBe(5)
        ->and($stats->number_try_send_total)->toBe(9);
});

describe('an email field that holds several addresses (INI-825)', function () {
    beforeEach(function () {
        $this->sesCalls      = [];
        $this->throttledCall = null;

        $client = new \Aws\Ses\SesClient([
            'region'      => 'eu-west-1',
            'version'     => 'latest',
            'credentials' => ['key' => 'key', 'secret' => 'secret'],
            'handler'     => function (\Aws\CommandInterface $command) {
                $this->sesCalls[] = $command->toArray();

                if (count($this->sesCalls) === $this->throttledCall) {
                    return \GuzzleHttp\Promise\Create::rejectionFor(new \Aws\Ses\Exception\SesException('slow down', $command, ['code' => 'Throttling']));
                }

                return \GuzzleHttp\Promise\Create::promiseFor(new \Aws\Result(['MessageId' => 'ses-'.count($this->sesCalls)]));
            },
        ]);

        $this->send = function (OutboxCodeEnum $code, string $emailAddress) use ($client): DispatchedEmail {
            $outbox          = $this->shop->outboxes()->has('emailOngoingRun')->firstOrFail();
            $dispatchedEmail = \App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail::run($outbox->emailOngoingRun, $this->customer, [
                'outbox_id'     => $outbox->id,
                'email_address' => $emailAddress,
            ])->refresh();
            $dispatchedEmail->outbox->code = $code;

            $sender = \Mockery::mock(\App\Actions\Comms\Ses\SendSesEmail::class)->makePartial();
            $sender->shouldReceive('getReusableSesClient')->andReturn($client);
            $sender->shouldReceive('getCredentialCandidates')->andReturn([['key' => 'key', 'secret' => 'secret', 'region' => 'eu-west-1', 'level' => 'default']]);

            app()->detectEnvironment(fn () => 'production');
            try {
                return $sender->handle('Your invoice', '<p>Invoice</p>', $dispatchedEmail, 'shop@acme.test');
            } finally {
                app()->detectEnvironment(fn () => 'testing');
            }
        };
    });

    test('the first address gets the tracked email and the others a copy', function () {
        $dispatchedEmail = ($this->send)(OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER, 'anna@acme.test / ben@acme.test cleo@acme.test');

        expect($dispatchedEmail->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SENT)
            ->and($dispatchedEmail->ses_id)->toBe('ses-1')
            ->and(array_column($this->sesCalls, 'Destinations'))->toBe([['anna@acme.test'], ['ben@acme.test', 'cleo@acme.test']]);
    });

    test('a copy that SES slows down is sent again', function () {
        $this->throttledCall = 2;
        ($this->send)(OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER, 'anna@acme.test ben@acme.test');

        expect(array_column($this->sesCalls, 'Destinations'))->toBe([['anna@acme.test'], ['ben@acme.test'], ['ben@acme.test']]);
    });

    test('a stray space does not stop the email', function () {
        $dispatchedEmail = ($this->send)(OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER, 'anna @acme.test');

        expect($dispatchedEmail->state)->toBe(\App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum::SENT)
            ->and(array_column($this->sesCalls, 'Destinations'))->toBe([['anna@acme.test']])
            ->and($this->sesCalls[0]['RawMessage']['Data'])->toContain('To: anna@acme.test');
    });

    test('an email with a password or a reset link goes to the first address only', function (OutboxCodeEnum $code) {
        ($this->send)($code, 'anna@acme.test ben@acme.test');

        expect(array_column($this->sesCalls, 'Destinations'))->toBe([['anna@acme.test']])
            ->and($this->sesCalls[0]['RawMessage']['Data'])->not->toContain('ben@acme.test');
    })->with([OutboxCodeEnum::PASSWORD_REMINDER, OutboxCodeEnum::WEB_USER_REGISTRATION]);
});
