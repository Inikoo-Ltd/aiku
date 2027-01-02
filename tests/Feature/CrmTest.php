<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 27 Nov 2024 15:22:46 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Enums\CRM\Livechat\ChatMessageTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Models\Chat\ChatMessage;
use App\Models\Chat\ChatSession;
use App\Models\Chat\MetaChannel;
use App\Models\Chat\MetaChatCall;
use App\Models\Chat\MetaChatMessage;
use App\Models\Chat\MetaChatSession;
use App\Models\Chat\MetaTrackingEvent;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use App\Actions\Chat\ChatSession\ArchiveChatMedia;
use App\Actions\Helpers\Media\StoreMediaFromFile;
use App\Enums\CRM\Livechat\ChatAiDraftStatusEnum;
use App\Models\Chat\ChatAiDraft;
use App\Models\Chat\ChatTurnReading;
use App\Actions\Comms\ChatEmailRecipient\StoreChatEmailRecipient;
use App\Models\Comms\DispatchedEmail;
use App\Actions\Chat\ChatSession\HydrateChatReplyExamples;
use App\Actions\Helpers\AI\EmbedTexts;
use App\Enums\CRM\Livechat\ChatActorTypeEnum;
use App\Enums\CRM\Livechat\ChatEventTypeEnum;
use App\Models\Chat\ChatEvent;
use App\Models\Chat\ChatReplyExample;
use App\Models\Chat\MetaChatEvent;
use App\Models\Comms\EmailArchiveMessage;
use App\Models\Comms\WhatsappRecipient;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Helpers\Media;
use Illuminate\Support\Facades\Schema;
use App\Actions\Accounting\CreditTransaction\DecreaseCreditTransactionCustomer;
use App\Actions\Accounting\CreditTransaction\IncreaseCreditTransactionCustomer;
use App\Actions\Catalogue\Shop\External\Shopify\StoreCustomerFromShopify;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Comms\BackInStockReminder\DeleteBackInStockReminder;
use App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder;
use App\Actions\Comms\Mailshot\StoreMailshot;
use App\Actions\Comms\DispatchedEmail\StoreDispatchedEmail;
use App\Actions\Comms\Outbox\DueToReorder\ProcessDueToReorderPerOutbox;
use App\Actions\Comms\Outbox\GoldRewardReminder\ProcessGoldRewardReminderPerOutbox;
use App\Actions\Comms\Outbox\DueToReorder\ProcessDueToReorderRecipients;
use App\Actions\CRM\Customer\AddDeliveryAddressToCustomer;
use App\Actions\CRM\Customer\AnonymiseCustomer;
use App\Actions\Accounting\Invoice\StoreInvoice;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransaction;
use App\Actions\CRM\Customer\GetCustomersQueryByRecipe;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateClv;
use App\Actions\CRM\Customer\DeleteCustomer;
use App\Actions\CRM\Customer\DeleteCustomerDeliveryAddress;
use App\Actions\CRM\Customer\HydrateCustomers;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateBasket;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Http\Resources\CRM\AppointmentResource;
use App\Models\Catalogue\Shop;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Actions\CRM\Customer\SyncCustomersToGoogleAds;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\Ordering\Order\UpdateOrderDeliveryAddress;
use App\Enums\Ordering\Order\OrderHandingTypeEnum;
use App\Actions\CRM\Customer\UI\GetCustomerTimeline;
use App\Actions\CRM\CustomerNote\StoreCustomerNote;
use App\Actions\CRM\Favourite\StoreFavourite;
use App\Actions\CRM\Favourite\UnFavourite;
use App\Actions\Comms\Email\SendAccountErasedEmail;
use App\Actions\Comms\Email\SendWebUserRegistrationEmail;
use App\Actions\Comms\Ses\SendSesEmail;
use App\Actions\Comms\Email\SendAppointmentEmail;
use App\Actions\Comms\Email\SendNewAppointmentEmailToShop;
use App\Actions\CRM\Appointment\AcceptAppointment;
use App\Actions\CRM\Appointment\Json\GetAppointmentActionOptions;
use App\Actions\CRM\Appointment\DeclineAppointment;
use App\Actions\CRM\Appointment\RemindUpcomingAppointments;
use App\Actions\CRM\Appointment\RescheduleAppointment;
use App\Actions\CRM\Appointment\StoreAppointment;
use App\Actions\CRM\Appointment\SyncAppointmentStaffTask;
use App\Actions\CRM\Appointment\UpdateAppointment;
use App\Actions\CRM\Appointment\UI\ShowAppointmentsCalendar;
use App\Actions\Retina\CRM\Appointment\CancelRetinaAppointment;
use App\Actions\Retina\CRM\Appointment\IndexRetinaAppointments;
use App\Actions\Retina\CRM\Appointment\RescheduleRetinaAppointment;
use App\Actions\CRM\AppointmentStaff\StoreAppointmentStaff;
use App\Actions\CRM\AppointmentStaff\UpdateAppointmentStaff;
use App\Actions\CRM\AppointmentType\DeleteAppointmentType;
use App\Actions\CRM\AppointmentType\GetAppointmentTypeAvailableSlots;
use App\Actions\CRM\AppointmentType\StoreAppointmentType;
use App\Actions\CRM\AppointmentType\UpdateAppointmentType;
use App\Actions\CRM\Poll\StorePoll;
use App\Actions\CRM\Poll\UpdatePoll;
use App\Actions\CRM\PollOption\StorePollOption;
use App\Actions\CRM\PollOption\UpdatePollOption;
use App\Actions\CRM\PollReply\StorePollReply;
use App\Actions\CRM\Prospect\StoreProspect;
use App\Actions\CRM\Prospect\UI\CreateProspectFromWebBlock;
use App\Actions\CRM\Prospect\UpdateProspect;
use App\Actions\CRM\Prospect\UpdateProspectEmailClicked;
use App\Actions\CRM\Prospect\UpdateProspectEmailHardBounced;
use App\Actions\CRM\Prospect\UpdateProspectEmailOpened;
use App\Actions\CRM\Prospect\UpdateProspectEmailSent;
use App\Actions\CRM\Prospect\UpdateProspectEmailSoftBounced;
use App\Actions\CRM\Prospect\UpdateProspectEmailUndoUnsubscribed;
use App\Actions\CRM\Prospect\UpdateProspectEmailUnsubscribed;
use App\Actions\Comms\Email\SendResetPasswordEmail;
use App\Actions\CRM\WebUser\Retina\GoogleLoginRetina;
use App\Actions\CRM\WebUser\DeleteWebUser;
use App\Actions\CRM\WebUser\HydrateWebUser;
use App\Actions\CRM\WebUser\Hydrators\WebUserHydrateWebUserRequests;
use App\Actions\CRM\WebUser\StoreWebUser;
use App\Actions\Helpers\TaxNumber\StoreTaxNumber;
use App\Actions\Maintenance\CRM\RepairTaxNumbersGuessedAsAustralia;
use App\Actions\Web\Website\LaunchWebsite;
use App\Actions\Web\Website\UI\DetectWebsiteFromDomain;
use App\Actions\Helpers\TaxNumber\ValidateEuropeanTaxNumber;
use App\Actions\Ordering\Order\ResetCustomerOrdersTaxCategory;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Actions\Web\Website\StoreWebsite;
use App\Enums\Accounting\Invoice\InvoicePayStatusEnum;
use App\Enums\Accounting\CreditTransaction\CreditTransactionReasonEnum;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Enums\Comms\Mailshot\MailshotTypeEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\CRM\Appointment\AppointmentSourceEnum;
use App\Enums\CRM\Appointment\AppointmentStateEnum;
use App\Enums\CRM\AppointmentType\AppointmentTypeMediaEnum;
use App\Enums\CRM\AppointmentType\AppointmentTypeMeetingModeEnum;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Enums\CRM\Poll\PollTypeEnum;
use App\Enums\CRM\Prospect\ProspectContactedStateEnum;
use App\Enums\CRM\Prospect\ProspectFailStatusEnum;
use App\Enums\CRM\Prospect\ProspectStateEnum;
use App\Enums\Helpers\TaxNumber\TaxNumberStatusEnum;
use App\Enums\Helpers\TaxNumber\TaxNumberTypeEnum;
use App\Models\Helpers\TaxNumber;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Enums\Helpers\TaxNumber\TaxNumberValidationTypeEnum;
use App\Models\Accounting\CreditTransaction;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Comms\BackInStockReminder;
use App\Models\Comms\Mailshot;
use App\Models\Comms\Outbox;
use App\Models\Accounting\Invoice;
use App\Models\Helpers\Audit;
use App\Models\Comms\EmailAddress;
use App\Models\SysAdmin\User;
use App\Models\CRM\Customer;
use App\Models\CRM\CustomerNote;
use App\Models\CRM\Favourite;
use App\Models\CRM\Appointment;
use App\Models\CRM\AppointmentType;
use App\Models\CRM\Poll;
use App\Models\CRM\PollOption;
use App\Models\CRM\PollReply;
use App\Models\CRM\Prospect;
use App\Models\CRM\WebUser;
use App\Models\CRM\WebUserLogin;
use App\Models\CRM\WebUserFailedLogin;
use App\Models\Helpers\Address;
use App\Actions\CRM\Customer\UpdateCustomerDeliveryAddress;
use App\Actions\CRM\Customer\UpdateCustomerAddress;
use App\Models\Helpers\Country;
use App\Models\Ordering\Order;
use App\Models\Tasks\StaffTask;
use App\Models\Web\Website;
use App\Models\Web\Webpage;
use App\Notifications\StaffTaskNotification;
use Illuminate\Http\UploadedFile;
use App\Actions\CRM\Appointment\Zoom\SyncAppointmentZoomMeeting;
use App\Actions\CRM\Appointment\Zoom\ZoomClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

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

        list(
            $this->tradeUnit,
            $this->product
        ) = createProduct($this->shop);

        $this->shop = UpdateShop::make()->action($this->shop, ['state' => ShopStateEnum::OPEN]);


        $website = Website::first();
        if (!$website) {
            $storeData = Website::factory()->definition();

            $website = StoreWebsite::make()->action(
                $this->shop,
                $storeData
            );
        }
        $this->website = $website;


        Config::set(
            'inertia.pages.paths',
            [resource_path('js/Pages/Grp')]
        );
        actingAs($this->user);
    }
);


test('create customer', function () {
    $customer = StoreCustomer::make()->action(
        $this->shop,
        Customer::factory()->definition(),
    );
    $customer->refresh();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->reference)->toBe('000001')
        ->and($customer->status)->toBe(CustomerStatusEnum::APPROVED)
        ->and($customer->group->crmStats->number_customers)->toBe(1)
        ->and($customer->organisation->crmStats->number_customers)->toBe(1)
        ->and($customer->shop->crmStats->number_customers)->toBe(1);

    return $customer;
});

test('create other customer', function () {
    $customer = StoreCustomer::make()->action(
        $this->shop,
        Customer::factory()->definition()
    );

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->reference)->toBe('000002')
        ->and($customer->status)->toBe(CustomerStatusEnum::APPROVED);

    return $customer;
});

test('create web user', function (Customer $customer) {
    $webUser = StoreWebUser::make()->action(
        $customer,
        [
            'email'    => 'example@mail.com',
            'username' => 'example',
            'password' => 'password',
        ]
    );


    expect($webUser)->toBeInstanceOf(WebUser::class);

    return $customer;
})->depends('create customer');

test('customer email can not take another web user email', function (Customer $customerWithWebUser) {
    $otherCustomer = StoreCustomer::make()->action(
        $this->shop,
        Customer::factory()->definition(),
    );

    expect(
        fn () => UpdateCustomer::make()->action($otherCustomer, ['email' => 'example@mail.com'])
    )->toThrow(ValidationException::class);
})->depends('create web user');

test('customer email change follows web user with matching email', function (Customer $customer) {
    $matchingWebUser = StoreWebUser::make()->action(
        $customer,
        [
            'email'    => $customer->email,
            'username' => 'matching-web-user',
            'password' => 'password',
            'is_root'  => false,
        ]
    );

    UpdateCustomer::make()->action($customer, ['email' => 'new-email@mail.com']);

    $rootWebUser = $customer->webUsers()->where('is_root', true)->first();

    expect($matchingWebUser->refresh()->email)->toBe('new-email@mail.com')
        ->and($rootWebUser->email)->toBe('example@mail.com');
})->depends('create web user');

test('a customer keeps a Peppol ID only in scheme:number form', function (Customer $customer) {
    UpdateCustomer::make()->action($customer, ['peppol_id' => '0245:2121551498']);
    expect($customer->refresh()->peppol_id)->toBe('0245:2121551498');

    expect(fn () => UpdateCustomer::make()->action($customer, ['peppol_id' => 'SK 2121551498']))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    UpdateCustomer::make()->action($customer, ['peppol_id' => null]);
    expect($customer->refresh()->peppol_id)->toBeNull();
})->depends('create web user');

test('a customer keeps its own setting for money for items not shipped', function (Customer $customer) {
    UpdateCustomer::make()->action($customer, ['excess_refund_mode' => 'refund']);
    expect(Arr::get($customer->refresh()->settings, 'excess_refund_mode'))->toBe('refund')
        ->and(fn () => UpdateCustomer::make()->action($customer, ['excess_refund_mode' => 'anything']))->toThrow(Illuminate\Validation\ValidationException::class);

    UpdateCustomer::make()->action($customer, ['excess_refund_mode' => 'shop']);
    expect(Arr::get($customer->refresh()->settings, 'excess_refund_mode'))->toBe('shop');
})->depends('create web user');

test('customer email change leaves a web user whose email would collide with another web user of the website', function (Customer $customer) {
    $customer->refresh();
    $follower = $customer->webUsers()->where('email', $customer->email)->first()
        ?? StoreWebUser::make()->action($customer, [
            'email'    => $customer->email,
            'username' => 'colliding-follower',
            'password' => 'password',
            'is_root'  => false,
        ]);
    $followerEmail = $follower->email;
    $rootEmail     = $customer->webUsers()->where('is_root', true)->first()->email;

    UpdateCustomer::make()->action($customer, ['email' => $rootEmail]);

    expect($customer->refresh()->email)->toBe($rootEmail)
        ->and($follower->refresh()->email)->toBe($followerEmail);
})->depends('create web user');

test('soft deleted web user does not block its email and username', function (Customer $customer) {
    $webUser = StoreWebUser::make()->action(
        $customer,
        [
            'email'    => 'reusable@mail.com',
            'username' => 'reusable',
            'password' => 'password',
            'is_root'  => false,
        ]
    );

    DeleteWebUser::run($webUser);
    expect($webUser->refresh()->deleted_at)->not->toBeNull();

    $newWebUser = StoreWebUser::make()->action(
        $customer,
        [
            'email'    => 'reusable@mail.com',
            'username' => 'reusable',
            'password' => 'password',
            'is_root'  => false,
        ]
    );

    expect($newWebUser)->toBeInstanceOf(WebUser::class)
        ->and($newWebUser->id)->not->toBe($webUser->id);
})->depends('create web user');


test('web user request stats of a web user deleted before the hydrator ran are skipped', function () {
    expect(fn () => WebUserHydrateWebUserRequests::run((int) WebUser::withTrashed()->max('id') + 1000))->not->toThrow(Throwable::class);
});

test('create prospect', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    data_set($modelData, 'tags', ['seo', 'tag 1', ' hello ', 'Seo']);
    $prospect = StoreProspect::make()->action($shop, $modelData);

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe(1)
        ->and($shop->crmStats->number_prospects_state_no_contacted)->toBe(1)
        ->and($shop->crmStats->number_prospects_state_contacted)->toBe(0)
        ->and($shop->crmStats->number_prospects_state_fail)->toBe(0)
        ->and($shop->crmStats->number_prospects_state_success)->toBe(0)
        ->and($this->organisation->crmStats->number_prospects)->toBe(1)
        ->and($this->organisation->crmStats->number_prospects_state_no_contacted)->toBe(1)
        ->and($this->organisation->crmStats->number_prospects_state_contacted)->toBe(0)
        ->and($this->organisation->crmStats->number_prospects_state_fail)->toBe(0)
        ->and($this->organisation->crmStats->number_prospects_state_success)->toBe(0);


    return $prospect;
});

test('update prospect', function () {
    /** @var Prospect $prospect */
    $prospect  = Prospect::first();
    $modelData = [
        'contact_name' => 'new name',
    ];
    $prospect  = UpdateProspect::make()->action(prospect: $prospect, modelData: $modelData);
    expect($prospect)->toBeInstanceOf(Prospect::class)->and($prospect->contact_name)->toBe('new name');

    return $prospect;
});

test('create 2nd prospect', function () {
    $shop         = $this->shop;
    $organisation = $this->organisation;
    $modelData    = Prospect::factory()->definition();
    $prospect     = StoreProspect::make()->action($shop, $modelData);
    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe(2)
        ->and($shop->crmStats->number_prospects_state_no_contacted)->toBe(2)
        ->and($shop->crmStats->number_prospects_state_contacted)->toBe(0)
        ->and($shop->crmStats->number_prospects_state_fail)->toBe(0)
        ->and($shop->crmStats->number_prospects_state_success)->toBe(0)
        ->and($organisation->crmStats->number_prospects)->toBe(2)
        ->and($organisation->crmStats->number_prospects_state_no_contacted)->toBe(2)
        ->and($organisation->crmStats->number_prospects_state_contacted)->toBe(0)
        ->and($organisation->crmStats->number_prospects_state_fail)->toBe(0)
        ->and($organisation->crmStats->number_prospects_state_success)->toBe(0);

    return $prospect;
});

test('create prospect mailshot', function () {
    $shop   = $this->shop;
    $outbox = Outbox::where('shop_id', $shop->id)->where('code', OutboxCodeEnum::INVITE)->first();
    expect($outbox)->toBeInstanceOf(Outbox::class);
    $dataModel = [
        'subject'           => 'hello',
        'type'              => MailshotTypeEnum::INVITE,
        'state'             => MailshotStateEnum::IN_PROCESS,
        'recipients_recipe' => []

    ];
    $mailshot  = StoreMailshot::make()->action($outbox, $dataModel);
    expect($mailshot)->toBeInstanceOf(Mailshot::class);
});

test('add delivery address to customer', function (Customer $customer) {
    $country  = Country::latest()->first();
    $customer = AddDeliveryAddressToCustomer::make()->action(
        $customer,
        [
            'delivery_address' => [
                'address_line_1'      => fake()->streetAddress,
                'address_line_2'      => fake()->buildingNumber,
                'sorting_code'        => '',
                'postal_code'         => fake()->postcode,
                'locality'            => fake()->city,
                'dependent_locality'  => '',
                'administrative_area' => '',
                'country_id'          => $country->id
            ]
        ]
    );

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->addresses->count())->toBe(2);

    return $customer;
})->depends('create customer');

test('remove delivery address from customer', function (Customer $customer) {
    /** @var \App\Models\Helpers\Address $address */
    $address  = $customer->addresses()->skip(1)->first();
    $customer = DeleteCustomerDeliveryAddress::make()->action($customer, $address);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->addresses->count())->toBe(1);

    return $customer;
})->depends('add delivery address to customer');

test('add favourite to customer', function (Customer $customer) {
    $favourite = StoreFavourite::make()->action(
        $customer,
        $this->product,
        []
    );

    $customer->refresh();
    $this->product->refresh();
    expect($favourite)->toBeInstanceOf(Favourite::class)
        ->and($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->favourites)->not->toBeNull()
        ->and($customer->favourites->count())->toBe(1)
        ->and($customer->stats->number_favourites)->toBe(1)
        ->and($customer->stats->number_unfavourited)->toBe(0)
        ->and($this->product->stats->number_customers_who_favourited)->toBe(1)
        ->and($this->product->stats->number_customers_who_un_favourited)->toBe(0);

    return $favourite;
})->depends('create customer');

test('un-favourite', function (Favourite $favourite) {
    $customer   = $favourite->customer;
    $product    = $favourite->product;
    $unFavorite = UnFavourite::make()->action(
        $favourite,
        [
            'unfavourited_at' => now()
        ]
    );

    $customer->refresh();
    $product->refresh();
    expect($unFavorite)->unfavourited_at->not->toBeNull()
        ->and($customer->stats->number_favourites)->toBe(0)
        ->and($customer->stats->number_unfavourited)->toBe(1)
        ->and($this->product->stats->number_customers_who_favourited)->toBe(0)
        ->and($this->product->stats->number_customers_who_un_favourited)->toBe(1);
})->depends('add favourite to customer');


test('add back in stock reminder to customer', function (Customer $customer) {
    $quantity = $this->product->available_quantity;
    $this->product->update(['available_quantity' => 5]);
    expect(fn () => StoreBackInStockReminder::make()->action($customer, $this->product, []))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($customer->backInStockReminder()->count())->toBe(0);
    $this->product->update(['available_quantity' => $quantity]);

    $reminder = StoreBackInStockReminder::make()->action(
        $customer,
        $this->product,
        []
    );

    $customer->refresh();

    expect($reminder)->toBeInstanceOf(BackInStockReminder::class)
        ->and($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->backInStockReminder)->not->toBeNull()
        ->and($customer->backInStockReminder->count())->toBe(1);

    return $reminder;
})->depends('create customer');


test('delete back in stock reminder', function (BackInStockReminder $reminder) {
    $deletedReminder = DeleteBackInStockReminder::make()->action(
        backInStockReminder: $reminder,
    );

    expect(BackInStockReminder::find($deletedReminder->id))->toBeNull();

    return $deletedReminder;
})->depends('add back in stock reminder to customer');

test('create customer note', function (Customer $customer) {
    $customerNotesCount = $customer->customerNotes()->count();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->customerNotes)->not->toBeNull();

    $note = StoreCustomerNote::make()->action(
        $customer,
        [
            'note' => 'note A1234'
        ]
    );

    $customer->refresh();

    expect($note)->toBeInstanceOf(CustomerNote::class)
        ->and($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->customerNotes)->not->toBeNull()
        ->and($customer->customerNotes->count())->toBe($customerNotesCount + 1);

    return $note;
})->depends('create customer');

test('create customer note with image', function (Customer $customer) {
    Storage::fake('public');

    $image = UploadedFile::fake()->image('note-evidence.jpg', 20, 20);

    $note = StoreCustomerNote::make()->action(
        $customer,
        [
            'note'   => 'note with image',
            'images' => [$image],
        ]
    );

    $note->refresh();

    $mediaIds = Arr::get($note->new_values, 'details.images', []);

    expect($note)->toBeInstanceOf(CustomerNote::class)
        ->and($mediaIds)->toHaveCount(1)
        ->and($customer->fresh()->attachments()->wherePivot('scope', 'CustomerNote')->count())->toBe(1);

    $timeline   = GetCustomerTimeline::run($customer->fresh());
    $noteEvent  = collect($timeline['events'])->firstWhere('id', "audit_{$note->id}");

    expect($noteEvent)->not->toBeNull()
        ->and($noteEvent['type'])->toBe('note')
        ->and($noteEvent['images'])->toHaveCount(1);

    return $note;
})->depends('create customer');

test('hydrate customers', function (Customer $customer) {
    HydrateCustomers::run($customer);
    $this->artisan('hydrate:customers')->assertExitCode(0);
})->depends('create customer');

test('hydrate web user', function (Customer $customer) {
    $webUser = $customer->webUsers->first();
    HydrateWebUser::run($webUser);
    $this->artisan('hydrate:web_users')->assertExitCode(0);
})->depends('create web user');

test('store poll', function () {
    $poll = StorePoll::make()->action(
        $this->shop,
        [
            'name'                     => 'name',
            'label'                    => 'poll label',
            'in_registration'          => false,
            'in_registration_required' => true,
            'in_iris'                  => true,
            'in_iris_required'         => true,
            'type'                     => [
                'type'    => PollTypeEnum::OPTION,
                'options' => [
                    ['label' => 'option 1'],
                    ['label' => 'option 2'],
                ]
            ]
        ]
    );

    $poll->refresh();

    expect($poll)->toBeInstanceOf(Poll::class)
        ->and($poll->name)->toBe('name')
        ->and($poll->label)->toBe('poll label')
        ->and($poll->in_registration)->toBeFalse()
        ->and($poll->in_registration_required)->toBeTrue()
        ->and($poll->in_iris)->toBeTrue()
        ->and($poll->in_iris_required)->toBeTrue()
        ->and($poll->type)->toBe(PollTypeEnum::OPTION);

    return $poll;
});

test('update poll', function (Poll $poll) {
    $poll = UpdatePoll::make()->action(
        $poll,
        [
            'name'                     => 'option poll B',
            'label'                    => 'some option',
            'in_registration'          => true,
            'in_registration_required' => false,
            'in_iris'                  => false,
            'in_iris_required'         => false,
        ]
    );

    $poll->refresh();

    expect($poll)->toBeInstanceOf(Poll::class)
        ->and($poll->name)->toBe('option poll B')
        ->and($poll->label)->toBe('some option')
        ->and($poll->in_registration)->toBeTrue()
        ->and($poll->in_registration_required)->toBeFalse()
        ->and($poll->in_iris)->toBeFalse()
        ->and($poll->in_iris_required)->toBeFalse();

    return $poll;
})->depends('store poll');

test('store appointment type', function () {
    $name = 'Showroom visit '.Str::random(6);
    $date = now()->addDays(10)->toDateString();

    $appointmentType = StoreAppointmentType::make()->action(
        $this->shop,
        [
            'name'             => $name,
            'meeting_mode'     => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
            'location'         => 'Showroom, Sheffield',
            'duration_minutes' => 45,
            'availability'     => [
                'weekly' => [
                    1 => [['from' => '14:00', 'to' => '17:00'], ['from' => '10:00', 'to' => '12:00']],
                    3 => [['from' => '09:00', 'to' => '12:30']],
                ],
                'dates'  => [
                    ['date' => $date, 'hours' => []],
                ],
            ],
        ]
    );

    expect($appointmentType)->toBeInstanceOf(AppointmentType::class)
        ->and($appointmentType->name)->toBe($name)
        ->and($appointmentType->shop_id)->toBe($this->shop->id)
        ->and($appointmentType->meeting_mode)->toBe(AppointmentTypeMeetingModeEnum::STORE_VISIT)
        ->and($appointmentType->duration_minutes)->toBe(45)
        ->and($appointmentType->capacity_per_slot)->toBe(1)
        ->and($appointmentType->is_active)->toBeTrue()
        ->and($appointmentType->weekly_hours[1])->toEqual([['from' => '10:00', 'to' => '12:00'], ['from' => '14:00', 'to' => '17:00']])
        ->and($appointmentType->weekly_hours[2])->toBe([])
        ->and($appointmentType->weekly_hours[3])->toEqual([['from' => '09:00', 'to' => '12:30']])
        ->and($appointmentType->dates()->pluck('date')->map(fn ($date) => $date->toDateString())->all())->toBe([$date])
        ->and($appointmentType->dates()->first()->hours)->toBe([]);

    return $appointmentType;
});

test('appointment type rejects overlapping or reversed hours', function (array $hours) {
    StoreAppointmentType::make()->action(
        $this->shop,
        [
            'name'             => 'Video call '.Str::random(6),
            'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
            'duration_minutes' => 30,
            'availability'     => ['weekly' => [2 => $hours]],
        ]
    );
})->with([
    'overlapping' => [[['from' => '09:00', 'to' => '12:00'], ['from' => '11:30', 'to' => '13:00']]],
    'reversed'    => [[['from' => '15:00', 'to' => '14:00']]],
])->throws(ValidationException::class);

test('update appointment type', function (AppointmentType $appointmentType) {
    $pastDate = now()->subDays(3)->toDateString();
    $appointmentType->dates()->create(['date' => $pastDate, 'hours' => []]);

    $newDate = now()->addDays(20)->toDateString();

    $appointmentType = UpdateAppointmentType::make()->action(
        $appointmentType,
        [
            'duration_minutes'  => 60,
            'capacity_per_slot' => 3,
            'is_active'         => false,
            'availability'      => [
                'weekly' => [
                    6 => [['from' => '11:00', 'to' => '15:00']],
                ],
                'dates'  => [
                    ['date' => $newDate, 'hours' => [['from' => '10:00', 'to' => '13:00']]],
                ],
            ],
        ]
    );

    expect($appointmentType->duration_minutes)->toBe(60)
        ->and($appointmentType->capacity_per_slot)->toBe(3)
        ->and($appointmentType->is_active)->toBeFalse()
        ->and($appointmentType->weekly_hours[1])->toBe([])
        ->and($appointmentType->weekly_hours[6])->toEqual([['from' => '11:00', 'to' => '15:00']])
        ->and($appointmentType->dates()->orderBy('date')->pluck('date')->map(fn ($date) => $date->toDateString())->all())->toBe([$pastDate, $newDate])
        ->and($appointmentType->dates()->where('date', $newDate)->first()->hours)->toEqual([['from' => '10:00', 'to' => '13:00']]);

    return $appointmentType;
})->depends('store appointment type');

test('a video call has a media instead of a location, a store visit the other way round', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Media '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
        'location'         => 'Showroom, Sheffield',
        'duration_minutes' => 30,
    ]);

    expect($appointmentType->location)->toBeNull()
        ->and($appointmentType->media())->toBe(AppointmentTypeMediaEnum::WHATSAPP)
        ->and($appointmentType->data['media'])->toBe('whatsapp');

    $this->get(route('grp.org.shops.show.crm.appointments.types.edit', [$this->organisation->slug, $this->shop->slug, $appointmentType->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formData.blueprint.0.fields.media.value', 'whatsapp')
            ->where('formData.blueprint.0.fields.media.showIf', ['field' => 'meeting_mode', 'value' => 'video_call'])
            ->where('formData.blueprint.0.fields.location.showIf', ['field' => 'meeting_mode', 'value' => 'store_visit'])
            ->where('formData.blueprint.0.fields.meeting_mode.revisit_after_save', true));

    expect(fn () => UpdateAppointmentType::make()->action($appointmentType, ['location' => 'Showroom, Sheffield']))
        ->toThrow(ValidationException::class);

    $appointmentType = UpdateAppointmentType::make()->action($appointmentType, [
        'meeting_mode' => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'location'     => 'Showroom, Sheffield',
    ]);

    expect($appointmentType->location)->toBe('Showroom, Sheffield')
        ->and($appointmentType->media())->toBeNull()
        ->and($appointmentType->data)->not->toHaveKey('media');
});

test('store appointment type from the create form', function () {
    $name = 'Video call '.Str::random(6);

    $this->post(
        route('grp.models.shop.appointment_type.store', ['shop' => $this->shop->id]),
        [
            'name'             => $name,
            'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
            'duration_minutes' => 20,
            'availability'     => [
                'weekly' => [1 => [['from' => '09:00', 'to' => '10:30']], 2 => [], 3 => [], 4 => [], 5 => [], 6 => [], 7 => []],
                'dates'  => [],
            ],
        ]
    )->assertRedirect(route('grp.org.shops.show.crm.appointments.types.index', [$this->organisation->slug, $this->shop->slug]));

    $appointmentType = $this->shop->appointmentTypes()->where('name', $name)->first();

    expect($appointmentType)->not->toBeNull()
        ->and($appointmentType->meeting_mode)->toBe(AppointmentTypeMeetingModeEnum::VIDEO_CALL)
        ->and($appointmentType->weekly_hours[1])->toEqual([['from' => '09:00', 'to' => '10:30']]);
});

test('UI Index appointment types', function (AppointmentType $appointmentType) {
    $this->get(route('grp.org.shops.show.crm.appointments.types.index', [$this->organisation->slug, $this->shop->slug]))
        ->assertInertia(function (AssertableInertia $page) use ($appointmentType) {
            $page
                ->component('Org/Shop/CRM/AppointmentTypes')
                ->has('title')
                ->has('breadcrumbs', 3)
                ->where('pageHead.title', __('Appointment types'))
                ->has('pageHead.subNavigation', 6)
                ->where('data.data', fn ($rows) => collect($rows)->contains('slug', $appointmentType->slug));
        });
})->depends('update appointment type');

test('UI Create appointment type', function () {
    $this->get(route('grp.org.shops.show.crm.appointments.types.create', [$this->organisation->slug, $this->shop->slug]))
        ->assertInertia(function (AssertableInertia $page) {
            $page
                ->component('CreateModel')
                ->has('formData.blueprint', 3)
                ->where('formData.blueprint.0.fields.location.type', 'appointment_location')
                ->where('formData.blueprint.0.fields.location.showIf', ['field' => 'meeting_mode', 'value' => 'store_visit'])
                ->where('formData.blueprint.0.fields.media.showIf', ['field' => 'meeting_mode', 'value' => 'video_call'])
                ->where('formData.blueprint.0.fields.media.value', 'whatsapp')
                ->where('formData.blueprint.0.fields.media.options', AppointmentTypeMediaEnum::valuesWithLabels())
                ->where('formData.blueprint.0.fields.location.value', implode(', ', array_filter(array_map('trim', preg_split('/\R/', (string) $this->shop->address?->formatted_address)))))
                ->where('formData.blueprint.0.fields.location.default_location', implode(', ', array_filter(array_map('trim', preg_split('/\R/', (string) $this->shop->address?->formatted_address)))))
                ->where('formData.blueprint.1.fields.availability.type', 'appointment_availability')
                ->where('formData.blueprint.1.fields.availability.value.dates', [])
                ->has('formData.blueprint.1.fields.availability.value.weekly', 7)
                ->missing('formData.blueprint.2.fields.attendees')
                ->where('formData.route.name', 'grp.models.shop.appointment_type.store');
        });
});

test('UI Edit appointment type', function (AppointmentType $appointmentType) {
    $this->get(route('grp.org.shops.show.crm.appointments.types.edit', [$this->organisation->slug, $this->shop->slug, $appointmentType->slug]))
        ->assertInertia(function (AssertableInertia $page) use ($appointmentType) {
            $page
                ->component('EditModel')
                ->where('pageHead.title', $appointmentType->name)
                ->where('formData.blueprint.2.fields.duration_minutes.value', 60)
                ->where('formData.blueprint.1.fields.availability.value.weekly.6', [['from' => '11:00', 'to' => '15:00']])
                ->has('formData.blueprint.1.fields.availability.value.dates', 1)
                ->where('formData.args.updateRoute.name', 'grp.models.appointment_type.update');
        });
})->depends('update appointment type');

test('add appointment staff', function (AppointmentType $appointmentType) {
    $otherAppointmentType = StoreAppointmentType::make()->action(
        $this->shop,
        [
            'name'             => 'Video call '.Str::random(6),
            'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
            'duration_minutes' => 30,
        ]
    );

    StoreAppointmentStaff::make()->action(
        $this->shop,
        [
            'user_id'       => $this->user->id,
            'meeting_modes' => [AppointmentTypeMeetingModeEnum::STORE_VISIT->value, AppointmentTypeMeetingModeEnum::VIDEO_CALL->value],
        ]
    );

    expect($appointmentType->attendees()->pluck('users.id')->all())->toContain($this->user->id)
        ->and($otherAppointmentType->attendees()->pluck('users.id')->all())->toContain($this->user->id);

    return $otherAppointmentType;
})->depends('update appointment type');

test('change the appointments a staff arranges', function (AppointmentType $otherAppointmentType, AppointmentType $appointmentType) {
    UpdateAppointmentStaff::make()->action(
        $this->shop,
        $this->user,
        ['meeting_modes' => [AppointmentTypeMeetingModeEnum::VIDEO_CALL->value]]
    );

    expect($appointmentType->attendees()->pluck('users.id')->all())->not->toContain($this->user->id)
        ->and($otherAppointmentType->attendees()->pluck('users.id')->all())->toContain($this->user->id);
})->depends('add appointment staff', 'update appointment type');

test('a new appointment type is arranged by the staff of its meeting mode', function (AppointmentType $otherAppointmentType) {
    $videoCall = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Video call '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
        'duration_minutes' => 30,
    ]);
    $storeVisit = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Store visit '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes' => 30,
    ]);

    expect($videoCall->attendees()->pluck('users.id')->all())->toContain($this->user->id)
        ->and($storeVisit->attendees()->pluck('users.id')->all())->not->toContain($this->user->id);

    $storeVisit = UpdateAppointmentType::make()->action($storeVisit, ['meeting_mode' => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value]);

    expect($storeVisit->attendees()->pluck('users.id')->all())->toContain($this->user->id);

    DeleteAppointmentType::make()->action($videoCall);
    DeleteAppointmentType::make()->action($storeVisit);
})->depends('add appointment staff', 'change the appointments a staff arranges');

test('appointment staff must be a user of the group', function (AppointmentType $appointmentType) {
    $otherGroupUserId = DB::table('users')->where('group_id', '!=', $this->shop->group_id)->value('id') ?? 0;

    StoreAppointmentStaff::make()->action(
        $this->shop,
        ['user_id' => $otherGroupUserId, 'meeting_modes' => [$appointmentType->meeting_mode->value]]
    );
})->depends('update appointment type')->throws(ValidationException::class);

test('appointment staff needs at least one appointment', function () {
    StoreAppointmentStaff::make()->action(
        $this->shop,
        ['user_id' => $this->user->id, 'meeting_modes' => []]
    );
})->throws(ValidationException::class);

test('UI Index appointment staff', function () {
    $this->get(route('grp.org.shops.show.crm.appointments.staff.index', [$this->organisation->slug, $this->shop->slug]))
        ->assertInertia(function (AssertableInertia $page) {
            $page
                ->component('Org/Shop/CRM/AppointmentStaff')
                ->has('breadcrumbs', 3)
                ->has('pageHead.subNavigation', 6)
                ->where('data.data', fn ($rows) => collect($rows)->firstWhere('id', $this->user->id)['meeting_modes'] === 'Video call');
        });
})->depends('change the appointments a staff arranges');

test('UI Create appointment staff', function () {
    $this->get(route('grp.org.shops.show.crm.appointments.staff.create', [$this->organisation->slug, $this->shop->slug]))
        ->assertInertia(function (AssertableInertia $page) {
            $page
                ->component('CreateModel')
                ->has('formData.blueprint.0.fields.user_id')
                ->where('formData.blueprint.0.fields.meeting_modes.options', [
                    ['id' => AppointmentTypeMeetingModeEnum::STORE_VISIT->value, 'name' => 'Store visit'],
                    ['id' => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value, 'name' => 'Video call'],
                ])
                ->where('formData.route.name', 'grp.models.shop.appointment_staff.store');
        });
});

test('UI Edit appointment staff', function (AppointmentType $otherAppointmentType) {
    $this->get(route('grp.org.shops.show.crm.appointments.staff.edit', [$this->organisation->slug, $this->shop->slug, $this->user->id]))
        ->assertInertia(function (AssertableInertia $page) use ($otherAppointmentType) {
            $page
                ->component('EditModel')
                ->where('formData.blueprint.0.fields.meeting_modes.value', [$otherAppointmentType->meeting_mode->value])
                ->where('formData.args.updateRoute.name', 'grp.models.shop.appointment_staff.update');
        });
})->depends('add appointment staff');

test('remove appointment staff', function (AppointmentType $otherAppointmentType) {
    $this->delete(route('grp.models.shop.appointment_staff.delete', ['shop' => $this->shop->id, 'user' => $this->user->id]))
        ->assertRedirect(route('grp.org.shops.show.crm.appointments.staff.index', [$this->organisation->slug, $this->shop->slug]));

    expect($otherAppointmentType->attendees()->pluck('users.id')->all())->not->toContain($this->user->id);
})->depends('add appointment staff');

test('book an appointment for a visitor', function () {
    $appointmentType = StoreAppointmentType::make()->action(
        $this->shop,
        [
            'name'             => 'Showroom tour '.Str::random(6),
            'meeting_mode'     => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
            'duration_minutes' => 45,
        ]
    );
    UpdateAppointmentStaff::make()->action($this->shop, $this->user, ['meeting_modes' => [$appointmentType->meeting_mode->value]]);

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $timezone = $this->shop->timezone?->name ?? 'UTC';
    $startsAt = now($timezone)->addDays(2)->setTime(10, 30);

    $appointment = StoreAppointment::make()->action(
        $this->shop,
        [
            'appointment_type_id' => $appointmentType->id,
            'starts_at'           => $startsAt->format('Y-m-d H:i'),
            'user_id'             => $this->user->id,
            'contact_name'        => 'Visitor '.Str::random(4),
            'email'               => strtoupper($customer->email),
            'number_visitors'     => 2,
        ]
    );

    expect($appointment)->toBeInstanceOf(Appointment::class)
        ->and($appointment->state)->toBe(AppointmentStateEnum::ACCEPTED)
        ->and($appointment->source)->toBe(AppointmentSourceEnum::STAFF)
        ->and($appointment->starts_at->equalTo($startsAt))->toBeTrue()
        ->and($appointment->ends_at->equalTo($startsAt->copy()->addMinutes(45)))->toBeTrue()
        ->and($appointment->visitor_type)->toBe('Customer')
        ->and($appointment->visitor_id)->toBe($customer->id)
        ->and($appointment->user_id)->toBe($this->user->id)
        ->and($appointment->number_visitors)->toBe(2);

    return $appointment;
});

test('appointment staff must arrange that type', function (Appointment $appointment) {
    $otherAppointmentType = StoreAppointmentType::make()->action(
        $this->shop,
        [
            'name'             => 'Video call '.Str::random(6),
            'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
            'duration_minutes' => 15,
        ]
    );

    StoreAppointment::make()->action(
        $this->shop,
        [
            'appointment_type_id' => $otherAppointmentType->id,
            'starts_at'           => now()->addDays(3)->format('Y-m-d').' 11:00',
            'user_id'             => $this->user->id,
            'contact_name'        => 'Visitor',
            'phone'               => '+441234567890',
        ]
    );
})->depends('book an appointment for a visitor')->throws(ValidationException::class);

test('cancel and rebook an appointment', function (Appointment $appointment) {
    $appointment = UpdateAppointment::make()->action($appointment, ['state' => AppointmentStateEnum::CANCELLED->value]);

    expect($appointment->state)->toBe(AppointmentStateEnum::CANCELLED)
        ->and($appointment->cancelled_at)->not->toBeNull();

    $appointment = UpdateAppointment::make()->action($appointment, ['state' => AppointmentStateEnum::ACCEPTED->value]);

    expect($appointment->state)->toBe(AppointmentStateEnum::ACCEPTED)
        ->and($appointment->cancelled_at)->toBeNull();

    return $appointment;
})->depends('book an appointment for a visitor');

test('moving an appointment keeps its length', function (Appointment $appointment) {
    $timezone = $this->shop->timezone?->name ?? 'UTC';
    $newStart = now($timezone)->addDays(4)->setTime(14, 0);

    $appointment = UpdateAppointment::make()->action($appointment, ['starts_at' => $newStart->format('Y-m-d H:i')]);

    expect($appointment->starts_at->equalTo($newStart))->toBeTrue()
        ->and($appointment->ends_at->diffInMinutes($appointment->starts_at, true))->toEqual(45);
})->depends('cancel and rebook an appointment');

test('a new visitor becomes a prospect who gets no marketing emails', function (Appointment $appointment) {
    $email = 'visitor-'.Str::lower(Str::random(10)).'@example.com';

    $booked = StoreAppointment::make()->action(
        $this->shop,
        [
            'appointment_type_id' => $appointment->appointment_type_id,
            'starts_at'           => now()->addDays(6)->format('Y-m-d').' 10:00',
            'contact_name'        => 'New visitor',
            'email'               => $email,
        ]
    );

    $prospect = $booked->visitor;

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->shop_id)->toBe($this->shop->id)
        ->and($prospect->email)->toBe($email)
        ->and($prospect->contact_name)->toBe('New visitor')
        ->and($prospect->dont_contact_me)->toBeTrue()
        ->and($prospect->is_opt_in)->toBeFalse()
        ->and($prospect->can_contact_by_email)->toBeFalse()
        ->and(Arr::get($prospect->data, 'source'))->toBe('appointment');

    $bookedAgain = StoreAppointment::make()->action(
        $this->shop,
        [
            'appointment_type_id' => $appointment->appointment_type_id,
            'starts_at'           => now()->addDays(8)->format('Y-m-d').' 10:00',
            'contact_name'        => 'New visitor',
            'email'               => strtoupper($email),
        ]
    );

    expect($bookedAgain->visitor_type)->toBe('Prospect')
        ->and($bookedAgain->visitor_id)->toBe($prospect->id)
        ->and($prospect->appointments()->count())->toBe(2);
})->depends('book an appointment for a visitor');

test('a visitor with no email or phone is not linked', function (Appointment $appointment) {
    $booked = StoreAppointment::make()->action(
        $this->shop,
        [
            'appointment_type_id' => $appointment->appointment_type_id,
            'starts_at'           => now()->addDays(7)->format('Y-m-d').' 10:00',
            'contact_name'        => 'Walk-in',
        ]
    );

    expect($booked->visitor_type)->toBeNull()
        ->and($booked->visitor_id)->toBeNull();
})->depends('book an appointment for a visitor');

test('staff accepts, reschedules and declines an appointment request', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'                => 'Requests '.Str::random(6),
        'meeting_mode'        => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes'    => 60,
        'min_notice_hours'    => 0,
        'booking_window_days' => 14,
        'capacity_per_slot'   => 1,
        'availability'        => ['weekly' => array_fill_keys(range(1, 7), [['from' => '09:00', 'to' => '17:00']])],
    ]);
    $appointmentType->attendees()->detach($this->user->id);

    $slots     = GetAppointmentTypeAvailableSlots::run($appointmentType);
    $date      = array_key_last($slots);
    [$firstTime, $secondTime] = $slots[$date];

    $appointment = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $date.' '.$firstTime,
        'contact_name'        => 'Requesting visitor',
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);

    expect($appointment->state)->toBe(AppointmentStateEnum::REQUESTED)
        ->and(GetAppointmentTypeAvailableSlots::make()->isAvailable($appointmentType, $date, $firstTime))->toBeFalse()
        ->and(fn () => AcceptAppointment::make()->action($appointment, []))->toThrow(ValidationException::class)
        ->and(fn () => AcceptAppointment::make()->action($appointment, ['user_id' => $this->user->id]))->toThrow(ValidationException::class);

    $appointmentType->attendees()->syncWithoutDetaching([$this->user->id]);

    $options = GetAppointmentActionOptions::run($appointment);
    expect(collect($options['staff'])->pluck('id')->all())->toBe([$this->user->id])
        ->and((array) $options['free_slots'])->toHaveKey($date);

    $appointment = AcceptAppointment::make()->action($appointment, ['user_id' => $this->user->id]);

    expect($appointment->state)->toBe(AppointmentStateEnum::ACCEPTED)
        ->and($appointment->accepted_at)->not->toBeNull()
        ->and($appointment->user_id)->toBe($this->user->id)
        ->and(fn () => AcceptAppointment::make()->action($appointment, ['user_id' => $this->user->id]))->toThrow(ValidationException::class);

    $appointment = RescheduleAppointment::make()->action($appointment, ['date' => $date, 'time' => $secondTime]);
    $timezone    = $this->shop->timezone?->name ?? 'UTC';

    expect($appointment->state)->toBe(AppointmentStateEnum::ACCEPTED)
        ->and($appointment->starts_at->copy()->setTimezone($timezone)->format('Y-m-d H:i'))->toBe($date.' '.$secondTime)
        ->and($appointment->ends_at->diffInMinutes($appointment->starts_at, true))->toEqual(60)
        ->and(GetAppointmentTypeAvailableSlots::make()->isAvailable($appointmentType, $date, $firstTime))->toBeTrue()
        ->and(GetAppointmentTypeAvailableSlots::make()->isAvailable($appointmentType, $date, $secondTime))->toBeFalse();

    $appointment = DeclineAppointment::make()->action($appointment, ['reason' => 'Showroom closed for stock take']);

    expect($appointment->state)->toBe(AppointmentStateEnum::DECLINED)
        ->and($appointment->declined_at)->not->toBeNull()
        ->and($appointment->state_reason)->toBe('Showroom closed for stock take')
        ->and(GetAppointmentTypeAvailableSlots::make()->isAvailable($appointmentType, $date, $secondTime))->toBeTrue()
        ->and(fn () => RescheduleAppointment::make()->action($appointment, ['date' => $date, 'time' => $firstTime]))->toThrow(ValidationException::class);
});

test('an appointment cannot be moved to a time that has passed', function (Appointment $appointment) {
    $timezone  = $this->shop->timezone?->name ?? 'UTC';
    $yesterday = now($timezone)->subDay();

    RescheduleAppointment::make()->action($appointment, ['date' => $yesterday->toDateString(), 'time' => '10:00']);
})->depends('cancel and rebook an appointment')->throws(ValidationException::class);

test('staff decline an appointment request from the list', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Decline page '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
        'duration_minutes' => 30,
    ]);
    $appointment = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => now()->addDays(3)->format('Y-m-d').' 10:00',
        'contact_name'        => 'Page visitor',
        'phone'               => '+441234567891',
        'email'               => 'page-visitor@example.com',
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);

    $listUrl = route('grp.org.shops.show.crm.appointments.index', [$this->organisation->slug, $this->shop->slug, 'elements' => ['state' => 'requested']]);

    $this->from($listUrl)
        ->patch(route('grp.models.appointment.decline', ['appointment' => $appointment->id]), ['reason' => 'Fully booked'])
        ->assertRedirect($listUrl);

    $appointment->refresh();

    expect($appointment->state)->toBe(AppointmentStateEnum::DECLINED)
        ->and($appointment->state_reason)->toBe('Fully booked');
});

test('UI Show appointment', function (Appointment $appointment) {
    $this->get(route('grp.org.shops.show.crm.appointments.show', [$this->organisation->slug, $this->shop->slug, $appointment->id]))
        ->assertInertia(function (AssertableInertia $page) use ($appointment) {
            $page
                ->component('Org/Shop/CRM/Appointment')
                ->has('breadcrumbs', 4)
                ->where('pageHead.title', $appointment->contact_name)
                ->where('appointment.id', $appointment->id)
                ->where('appointment.state', AppointmentStateEnum::ACCEPTED->value)
                ->where('appointment.can_accept', false)
                ->where('appointment.can_reschedule', true)
                ->where('canEdit', true);
        });
})->depends('cancel and rebook an appointment');

test('visitors are emailed when their appointment is requested, accepted, moved, declined or cancelled', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'                => 'Emails '.Str::random(6),
        'meeting_mode'        => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'location'            => 'Showroom, Sheffield',
        'duration_minutes'    => 45,
        'min_notice_hours'    => 0,
        'booking_window_days' => 14,
        'availability'        => ['weekly' => array_fill_keys(range(1, 7), [['from' => '09:00', 'to' => '17:00']])],
    ]);
    $appointmentType->attendees()->syncWithoutDetaching([$this->user->id]);

    $slots = GetAppointmentTypeAvailableSlots::run($appointmentType);
    $date  = array_key_last($slots);

    $queuedCodes = function (): array {
        return Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === SendAppointmentEmail::class)
            ->map(fn ($job) => $job->getParameters()[1])
            ->values()
            ->all();
    };

    Queue::fake();

    $appointment = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $date.' '.$slots[$date][0],
        'contact_name'        => 'Emailed visitor',
        'email'               => 'emailed-'.Str::lower(Str::random(8)).'@example.com',
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);
    $appointment = AcceptAppointment::make()->action($appointment, ['user_id' => $this->user->id]);
    $appointment = RescheduleAppointment::make()->action($appointment, ['date' => $date, 'time' => $slots[$date][1]]);
    $appointment = UpdateAppointment::make()->action($appointment, ['notes' => 'Bringing samples']);
    DeclineAppointment::make()->action($appointment, ['reason' => 'Closed for stock take']);

    $cancelled = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $date.' '.$slots[$date][2],
        'contact_name'        => 'Phone visitor',
        'email'               => 'phone-'.Str::lower(Str::random(8)).'@example.com',
    ]);
    UpdateAppointment::make()->action($cancelled, ['state' => AppointmentStateEnum::CANCELLED->value]);

    StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $date.' '.$slots[$date][3],
        'contact_name'        => 'Walk-in without email',
    ]);

    expect($queuedCodes())->toBe([
        OutboxCodeEnum::APPOINTMENT_REQUESTED->value,
        OutboxCodeEnum::APPOINTMENT_ACCEPTED->value,
        OutboxCodeEnum::APPOINTMENT_RESCHEDULED->value,
        OutboxCodeEnum::APPOINTMENT_DECLINED->value,
        OutboxCodeEnum::APPOINTMENT_ACCEPTED->value,
        OutboxCodeEnum::APPOINTMENT_CANCELLED->value,
    ]);

    $rescheduledJob = Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === SendAppointmentEmail::class && $job->getParameters()[1] === OutboxCodeEnum::APPOINTMENT_RESCHEDULED->value)->first();
    expect($rescheduledJob->getParameters()[2])->not->toBeNull();

    $appointment->refresh();
    $sender = SendAppointmentEmail::make();
    $body   = $sender->generateBodyHtml($appointment, OutboxCodeEnum::APPOINTMENT_DECLINED);
    $invite = $sender->calendarInvite($appointment, OutboxCodeEnum::APPOINTMENT_DECLINED);

    expect($body)->toContain('Emailed visitor')
        ->and($body)->toContain('Closed for stock take')
        ->and($invite)->toContain('METHOD:CANCEL')
        ->and($invite)->toContain('UID:appointment-'.$appointment->id.'@')
        ->and($invite)->toContain('LOCATION:Showroom\, Sheffield')
        ->and($sender->calendarInvite($appointment, OutboxCodeEnum::APPOINTMENT_ACCEPTED))->toContain('STATUS:CONFIRMED');
});

test('accepted appointments are reminded by email 12 hours before, once', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'              => 'Reminders '.Str::random(6),
        'meeting_mode'      => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes'  => 30,
        'capacity_per_slot' => 5,
    ]);
    $appointmentType->attendees()->syncWithoutDetaching([$this->user->id]);

    $nextWeek = now($this->shop->timezone?->name ?? 'UTC')->addDays(10)->format('Y-m-d');
    $book     = fn (array $modelData = []) => StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $nextWeek.' 12:00',
        'contact_name'        => 'Reminded visitor '.Str::random(6),
        'email'               => 'reminded-'.Str::lower(Str::random(8)).'@example.com',
        'user_id'             => $this->user->id,
        ...$modelData,
    ]);
    $remindedIds = fn (): array => Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === SendAppointmentEmail::class && $job->getParameters()[1] === OutboxCodeEnum::APPOINTMENT_REMINDER->value)
        ->map(fn ($job) => $job->getParameters()[0])
        ->values()
        ->all();

    Queue::fake();

    $tomorrow     = $book();
    $later        = $book();
    $tonight      = $book();
    $justAccepted = $book();
    $requested    = $book(['state' => AppointmentStateEnum::REQUESTED->value]);

    $insideTheWindow = ['starts_at' => now()->addHours(10), 'ends_at' => now()->addHours(10)->addMinutes(30)];
    Appointment::whereIn('id', [$tomorrow->id, $requested->id])->update([...$insideTheWindow, 'accepted_at' => now()->subDays(3)]);
    Appointment::whereKey($justAccepted->id)->update([...$insideTheWindow, 'accepted_at' => now()->subHour()]);
    Appointment::whereKey($tonight->id)->update(['starts_at' => now()->addHours(20), 'ends_at' => now()->addHours(20)->addMinutes(30), 'accepted_at' => now()->subDays(3)]);

    $this->artisan('appointments:remind')->assertSuccessful();
    $this->artisan('appointments:remind')->assertSuccessful();

    expect($remindedIds())->toBe([$tomorrow->id])
        ->and($tomorrow->refresh()->reminder_sent_at)->not->toBeNull()
        ->and($later->refresh()->reminder_sent_at)->toBeNull()
        ->and($tonight->refresh()->reminder_sent_at)->toBeNull()
        ->and(AppointmentResource::make($tomorrow)->resolve()['reminder_sent_at'])->not->toBeNull();

    $body = SendAppointmentEmail::make()->generateBodyHtml($tomorrow, OutboxCodeEnum::APPOINTMENT_REMINDER);
    expect($body)->toContain('This is a reminder of your appointment')
        ->and($body)->toContain('Reminded visitor');

    $moved = UpdateAppointment::make()->action($tomorrow, ['starts_at' => $nextWeek.' 14:00']);
    expect($moved->refresh()->reminder_sent_at)->toBeNull()
        ->and(RemindUpcomingAppointments::isInsideReminderWindow($moved))->toBeFalse();
});

test('a reminder the shop email cannot send yet is not counted as sent', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'              => 'Unsent reminders '.Str::random(6),
        'meeting_mode'      => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes'  => 30,
        'capacity_per_slot' => 5,
    ]);

    Queue::fake();
    $appointment = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => now($this->shop->timezone?->name ?? 'UTC')->addDays(10)->format('Y-m-d').' 12:00',
        'contact_name'        => 'Unsent reminder '.Str::random(6),
        'email'               => 'unsent-'.Str::lower(Str::random(8)).'@example.com',
    ]);
    $appointment->forceFill(['reminder_sent_at' => now()])->saveQuietly();

    $outbox        = $this->shop->outboxes()->where('code', OutboxCodeEnum::APPOINTMENT_REMINDER->value)->first();
    $previousState = $outbox?->state;
    $outbox?->update(['state' => OutboxStateEnum::SUSPENDED]);

    try {
        expect(SendAppointmentEmail::make()->handle($appointment->id, OutboxCodeEnum::APPOINTMENT_REMINDER->value))->toBeNull()
            ->and($appointment->refresh()->reminder_sent_at)->toBeNull();
    } finally {
        $outbox?->update(['state' => $previousState]);
    }
});

test('an appointment email escapes what the visitor typed', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Escape '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
        'duration_minutes' => 30,
    ]);
    $appointment = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => now()->addDays(2)->format('Y-m-d').' 10:00',
        'contact_name'        => '<script>alert(1)</script>',
        'phone'               => '+441234567892',
        'email'               => 'escape-visitor@example.com',
    ]);

    expect(SendAppointmentEmail::make()->generateBodyHtml($appointment, OutboxCodeEnum::APPOINTMENT_REQUESTED))
        ->not->toContain('<script>')
        ->toContain('&lt;script&gt;');
});

test('a video call needs an email and a WhatsApp number with its country code', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'WhatsApp '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
        'duration_minutes' => 30,
    ]);
    $booking = fn (?string $phone, ?string $email = 'whatsapp-visitor@example.com') => fn () => StoreAppointment::make()->action($this->shop, array_filter([
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => now()->addDays(2)->format('Y-m-d').' 11:00',
        'contact_name'        => 'WhatsApp visitor',
        'phone'               => $phone,
        'email'               => $email,
    ]));

    expect($booking(null))->toThrow(ValidationException::class, 'WhatsApp')
        ->and($booking('07700 900123'))->toThrow(ValidationException::class, 'country code')
        ->and($booking('+44 7700 900123', null))->toThrow(ValidationException::class, 'Video calls need an email');

    $appointment = $booking('+44 7700 900123')();

    expect($appointment->phone)->toBe('+44 7700 900123')
        ->and(AppointmentResource::make($appointment)->resolve()['whatsapp_url'])->toBe('https://wa.me/447700900123')
        ->and(SendAppointmentEmail::make()->generateBodyHtml($appointment, OutboxCodeEnum::APPOINTMENT_ACCEPTED))->toContain('+44 7700 900123');
});

test('book an appointment from the form', function (Appointment $appointment) {
    $contactName = 'Phone visitor '.Str::random(6);

    $this->post(
        route('grp.models.shop.appointment.store', ['shop' => $this->shop->id]),
        [
            'appointment_type_id' => $appointment->appointment_type_id,
            'starts_at'           => now()->addDays(5)->format('Y-m-d').' 09:00',
            'contact_name'        => $contactName,
            'phone'               => '+441234567890',
        ]
    )->assertRedirect(route('grp.org.shops.show.crm.appointments.index', [$this->organisation->slug, $this->shop->slug]));

    $booked = $this->shop->appointments()->where('contact_name', $contactName)->first();

    expect($booked)->not->toBeNull()
        ->and($booked->created_by_user_id)->toBe($this->user->id)
        ->and($booked->user_id)->toBeNull()
        ->and($booked->visitor)->toBeInstanceOf(Prospect::class)
        ->and($booked->visitor->phone)->toBe('+441234567890');
})->depends('book an appointment for a visitor');

test('a phone left at just the country code is not saved', function (Appointment $appointment) {
    $contactName = 'Dial code visitor '.Str::random(6);

    $this->post(
        route('grp.models.shop.appointment.store', ['shop' => $this->shop->id]),
        [
            'appointment_type_id' => $appointment->appointment_type_id,
            'starts_at'           => now()->addDays(6)->format('Y-m-d').' 09:00',
            'contact_name'        => $contactName,
            'phone'               => '+44',
        ]
    )->assertRedirect(route('grp.org.shops.show.crm.appointments.index', [$this->organisation->slug, $this->shop->slug]));

    $booked = $this->shop->appointments()->where('contact_name', $contactName)->first();

    expect($booked)->not->toBeNull()
        ->and($booked->phone)->toBeNull()
        ->and($booked->visitor)->toBeNull();

    $booked = UpdateAppointment::make()->action($booked, ['phone' => '+44 ']);

    expect($booked->phone)->toBeNull();
})->depends('book an appointment for a visitor');

test('an arranged appointment is a task for its staff that follows the appointment', function () {
    Notification::fake();

    $openTask = fn (Appointment $appointment) => StaffTask::open()
        ->where('data->kind', SyncAppointmentStaffTask::TASK_KIND)
        ->where('data->appointment_id', $appointment->id)
        ->first();

    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Tasks '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes' => 30,
    ]);
    UpdateAppointmentStaff::make()->action($this->shop, $this->user, ['meeting_modes' => [$appointmentType->meeting_mode->value]]);

    $timezone    = $this->shop->timezone?->name ?? 'UTC';
    $contactName = 'Task visitor '.Str::random(6);
    $appointment = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => now($timezone)->addDays(4)->format('Y-m-d').' 10:00',
        'contact_name'        => $contactName,
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);

    $requestTask = $openTask($appointment);

    expect($requestTask)->not->toBeNull()
        ->and($requestTask->assignee_id)->toBe($this->user->id)
        ->and($requestTask->subject)->toStartWith('Appointment request')
        ->and($requestTask->subject)->toContain($contactName);
    Notification::assertSentTo($this->user, StaffTaskNotification::class);

    $appointment = AcceptAppointment::make()->action($appointment, ['user_id' => $this->user->id]);
    $task        = $openTask($appointment);

    expect($task)->not->toBeNull()
        ->and($task->id)->toBe($requestTask->id)
        ->and($task->assignee_id)->toBe($this->user->id)
        ->and($task->subject)->not->toStartWith('Appointment request')
        ->and($task->subject)->toContain($contactName)
        ->and($task->description)->toContain(route('grp.org.shops.show.crm.appointments.show', [$this->organisation->slug, $this->shop->slug, $appointment->id]))
        ->and($task->due_at->toDateString())->toBe(now($timezone)->addDays(4)->toDateString());
    Notification::assertSentTo($this->user, StaffTaskNotification::class);

    $appointment = UpdateAppointment::make()->action($appointment, ['starts_at' => now($timezone)->addDays(6)->format('Y-m-d').' 11:00']);
    $movedTask   = $openTask($appointment);

    expect($movedTask->id)->toBe($task->id)
        ->and($movedTask->due_at->toDateString())->toBe(now($timezone)->addDays(6)->toDateString())
        ->and($movedTask->subject)->toContain('11:00');

    $appointment = UpdateAppointment::make()->action($appointment, ['state' => AppointmentStateEnum::CANCELLED->value]);

    expect($openTask($appointment))->toBeNull()
        ->and($task->refresh()->status)->toBe(StaffTaskStatusEnum::CANCELLED);
});

test('a request for a type nobody arranges is no task', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Nobody '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes' => 30,
    ]);
    $appointmentType->attendees()->detach();
    $appointment = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => now($this->shop->timezone?->name ?? 'UTC')->addDays(4)->format('Y-m-d').' 16:00',
        'contact_name'        => 'Unnoticed visitor',
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);

    expect(StaffTask::where('data->kind', SyncAppointmentStaffTask::TASK_KIND)->where('data->appointment_id', $appointment->id)->exists())->toBeFalse();
});

test('staff cannot book a full time, a time that has passed or someone who is at another appointment', function () {
    $openAllWeek = [
        'meeting_mode'        => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes'    => 60,
        'min_notice_hours'    => 0,
        'booking_window_days' => 14,
        'capacity_per_slot'   => 1,
        'availability'        => ['weekly' => array_fill_keys(range(1, 7), [['from' => '09:00', 'to' => '17:00']])],
    ];
    $showroom = StoreAppointmentType::make()->action($this->shop, ['name' => 'Fits showroom '.Str::random(6), ...$openAllWeek]);
    $workshop = StoreAppointmentType::make()->action($this->shop, ['name' => 'Fits workshop '.Str::random(6), ...$openAllWeek]);
    $showroom->attendees()->syncWithoutDetaching([$this->user->id]);
    $workshop->attendees()->syncWithoutDetaching([$this->user->id]);

    $timezone = $this->shop->timezone?->name ?? 'UTC';
    $slots    = GetAppointmentTypeAvailableSlots::run($showroom);
    $date     = array_keys($slots)[5];
    [$firstTime, $secondTime] = $slots[$date];

    $book = fn (AppointmentType $appointmentType, string $startsAt, ?int $userId = null) => fn () => StoreAppointment::make()->action($this->shop, array_filter([
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $startsAt,
        'contact_name'        => 'Fitting visitor',
        'user_id'             => $userId,
    ]));

    $booked = $book($showroom, $date.' '.$firstTime, $this->user->id)();

    expect($book($showroom, $date.' '.$firstTime))->toThrow(ValidationException::class, 'fully booked')
        ->and($book($showroom, now($timezone)->subDay()->format('Y-m-d').' 10:00'))->toThrow(ValidationException::class, 'not passed')
        ->and($book($workshop, $date.' '.$firstTime, $this->user->id))->toThrow(ValidationException::class, 'another appointment')
        ->and(GetAppointmentTypeAvailableSlots::make()->isAvailable($workshop, $date, $firstTime))->toBeFalse()
        ->and(GetAppointmentTypeAvailableSlots::make()->isAvailable($workshop, $date, $secondTime))->toBeTrue();

    $unassigned = $book($workshop, $date.' '.$firstTime)();
    $elsewhere  = $book($workshop, $date.' '.$secondTime, $this->user->id)();

    expect(fn () => UpdateAppointment::make()->action($unassigned, ['user_id' => $this->user->id]))->toThrow(ValidationException::class, 'another appointment')
        ->and(fn () => UpdateAppointment::make()->action($booked, ['starts_at' => $date.' '.$secondTime]))->toThrow(ValidationException::class, 'another appointment')
        ->and(UpdateAppointment::make()->action($booked, ['notes' => 'Wants to see the new range'])->notes)->toBe('Wants to see the new range');

    UpdateAppointment::make()->action($elsewhere, ['state' => AppointmentStateEnum::CANCELLED->value]);

    expect(UpdateAppointment::make()->action($booked, ['starts_at' => $date.' '.$secondTime])->starts_at->copy()->setTimezone($timezone)->format('H:i'))->toBe($secondTime);
});

test('an appointment whose time has passed completes itself and closes its task', function () {
    Notification::fake();

    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Passed '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes' => 30,
        'capacity_per_slot' => 3,
    ]);
    $appointmentType->attendees()->syncWithoutDetaching([$this->user->id]);

    $book = fn (array $modelData) => StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => now($this->shop->timezone?->name ?? 'UTC')->addDays(9)->format('Y-m-d').' 12:00',
        'contact_name'        => 'Passed visitor '.Str::random(6),
        ...$modelData,
    ]);
    $task = fn (Appointment $appointment) => StaffTask::where('data->kind', SyncAppointmentStaffTask::TASK_KIND)
        ->where('data->appointment_id', $appointment->id)
        ->first();

    $visited    = $book(['user_id' => $this->user->id]);
    $unanswered = $book(['state' => AppointmentStateEnum::REQUESTED->value]);
    $stillAhead = $book(['user_id' => $this->user->id]);

    expect($task($visited)->isOpen())->toBeTrue()
        ->and($task($unanswered)->isOpen())->toBeTrue();

    Appointment::whereIn('id', [$visited->id, $unanswered->id])->update(['starts_at' => now()->subHours(2), 'ends_at' => now()->subHour()]);

    $this->artisan('appointments:close-past')->assertSuccessful();

    expect($visited->refresh()->state)->toBe(AppointmentStateEnum::COMPLETED)
        ->and($task($visited)->status)->toBe(StaffTaskStatusEnum::DONE)
        ->and($unanswered->refresh()->state)->toBe(AppointmentStateEnum::REQUESTED)
        ->and($task($unanswered)->status)->toBe(StaffTaskStatusEnum::CANCELLED)
        ->and($stillAhead->refresh()->state)->toBe(AppointmentStateEnum::ACCEPTED)
        ->and($task($stillAhead)->isOpen())->toBeTrue();

    $noShow = UpdateAppointment::make()->action($visited, ['state' => AppointmentStateEnum::NO_SHOW->value]);

    expect($noShow->state)->toBe(AppointmentStateEnum::NO_SHOW);
});

test('an appointment completed or marked no show before its time stays in the past list', function () {
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'              => 'Early outcome '.Str::random(6),
        'meeting_mode'      => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes'  => 30,
        'capacity_per_slot' => 3,
    ]);

    $marker = 'early'.Str::lower(Str::random(8));
    $book   = fn () => StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => now($this->shop->timezone?->name ?? 'UTC')->addDays(6)->format('Y-m-d').' 11:00',
        'contact_name'        => $marker.' visitor',
    ]);

    $completed  = UpdateAppointment::make()->action($book(), ['state' => AppointmentStateEnum::COMPLETED->value]);
    $noShow     = UpdateAppointment::make()->action($book(), ['state' => AppointmentStateEnum::NO_SHOW->value]);
    $stillAhead = $book();

    $rowIds = function (string $state) use ($marker): array {
        $ids = [];
        $this->get(route('grp.org.shops.show.crm.appointments.index', [$this->organisation->slug, $this->shop->slug, 'elements' => ['state' => $state], 'filter' => ['global' => $marker]]))
            ->assertInertia(function (AssertableInertia $page) use (&$ids) {
                $ids = collect($page->toArray()['props']['data']['data'])->pluck('id')->all();
            });

        return $ids;
    };

    expect($completed->ends_at->isFuture())->toBeTrue()
        ->and($rowIds('past'))->toEqualCanonicalizing([$completed->id, $noShow->id])
        ->and($rowIds('upcoming'))->toBe([$stillAhead->id])
        ->and($rowIds('requested'))->toBe([])
        ->and($rowIds('cancelled'))->toBe([]);

    $pastOnDashboard = function (): int {
        $past = 0;
        $this->get(route('grp.org.shops.show.crm.appointments.dashboard', [$this->organisation->slug, $this->shop->slug]))
            ->assertInertia(function (AssertableInertia $page) use (&$past) {
                $past = collect($page->toArray()['props']['dashboard']['states'])->firstWhere('label', 'Past')['value'];
            });

        return $past;
    };

    $pastBefore = $pastOnDashboard();
    UpdateAppointment::make()->action($stillAhead, ['state' => AppointmentStateEnum::COMPLETED->value]);

    expect($pastOnDashboard())->toBe($pastBefore + 1);
});

test('appointment history keeps every reschedule and change of state', function () {
    Appointment::enableAuditing();

    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'History '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes' => 30,
    ]);
    $timezone = $this->shop->timezone?->name ?? 'UTC';
    $day      = now($timezone)->addDays(8)->format('Y-m-d');

    $appointment = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $day.' 10:00',
        'contact_name'        => 'History visitor',
        'created_by_user_id'  => $this->user->id,
    ]);
    $acceptedAt = $appointment->accepted_at;

    expect($acceptedAt)->not->toBeNull();

    $this->travel(5)->minutes();
    $appointment = RescheduleAppointment::make()->action($appointment, ['date' => $day, 'time' => '14:00']);

    expect($appointment->accepted_at->equalTo($acceptedAt))->toBeTrue();

    $this->travel(5)->minutes();
    $appointment = UpdateAppointment::make()->action($appointment, ['state' => AppointmentStateEnum::COMPLETED->value]);
    $this->travel(5)->minutes();
    $appointment = UpdateAppointment::make()->action($appointment, ['state' => AppointmentStateEnum::NO_SHOW->value]);

    $this->get(route('grp.org.shops.show.crm.appointments.show', [$this->organisation->slug, $this->shop->slug, $appointment->id]))
        ->assertInertia(function (AssertableInertia $page) use ($appointment) {
            $history = collect($page->toArray()['props']['history']);
            $staff   = $this->user->chatName();

            expect($history->pluck('text')->all())->toBe([
                'Booked by '.$staff,
                'Rescheduled from '.$appointment->starts_at->copy()->setTime(10, 0)->translatedFormat('D j M Y H:i').' to '.$appointment->starts_at->copy()->setTime(14, 0)->translatedFormat('D j M Y H:i'),
                'Completed',
                'No show',
            ])
                ->and($history->pluck('by')->all())->toBe([null, $staff, $staff, $staff])
                ->and($history->pluck('at')->unique()->count())->toBe(4);
        });
});

test('UI Index appointments', function (Appointment $appointment) {
    $this->get(route('grp.org.shops.show.crm.appointments.index', [$this->organisation->slug, $this->shop->slug]))
        ->assertInertia(function (AssertableInertia $page) use ($appointment) {
            $page
                ->component('Org/Shop/CRM/Appointments')
                ->has('breadcrumbs', 3)
                ->has('pageHead.subNavigation', 6)
                ->missing('tabs')
                ->has('queryBuilderProps.default.elementGroups.state.elements.cancelled')
                ->where('data.data', fn ($rows) => collect($rows)->contains('id', $appointment->id));
        });
})->depends('cancel and rebook an appointment');

test('every appointment in the list shows its state with who set it, cancelled ones included', function () {
    Appointment::enableAuditing();

    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Closed list '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes' => 30,
    ]);
    $day = now()->addDays(5)->format('Y-m-d');

    $cancelled = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $day.' 10:00',
        'contact_name'        => 'Cancelled '.Str::random(6),
    ]);
    UpdateAppointment::make()->action($cancelled, ['state' => AppointmentStateEnum::CANCELLED->value, 'state_reason' => 'Changed plans']);

    $upcoming = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $day.' 12:00',
        'contact_name'        => 'Upcoming '.Str::random(6),
        'created_by_user_id'  => $this->user->id,
    ]);

    $rowsFor = function (array $parameters): \Illuminate\Support\Collection {
        $rows = collect();
        $this->get(route('grp.org.shops.show.crm.appointments.index', [$this->organisation->slug, $this->shop->slug, ...$parameters]))
            ->assertInertia(function (AssertableInertia $page) use (&$rows) {
                $rows = collect($page->toArray()['props']['data']['data']);
            });

        return $rows;
    };

    $all = $rowsFor(['perPage' => 1000]);
    $row = $all->firstWhere('id', $cancelled->id);

    expect($all->pluck('id'))->toContain($cancelled->id, $upcoming->id)
        ->and($row['status']['label'])->toBe('Cancelled')
        ->and($row['status']['by'])->toBe($this->user->chatName())
        ->and($row['status']['reason'])->toBe('Changed plans')
        ->and($all->firstWhere('id', $upcoming->id)['status']['label'])->toBe('Accepted')
        ->and($all->firstWhere('id', $upcoming->id)['status']['by'])->toBe($this->user->chatName())
        ->and($all->firstWhere('id', $upcoming->id)['status']['reason'])->toBeNull();

    $onlyCancelled = $rowsFor(['elements' => ['state' => 'cancelled'], 'perPage' => 1000]);

    expect($onlyCancelled->pluck('id'))->toContain($cancelled->id)
        ->not->toContain($upcoming->id)
        ->and($onlyCancelled->pluck('state')->unique()->values()->all())->toBe(['cancelled']);
});

test('UI Show appointments dashboard', function (Appointment $appointment) {
    $dashboardUrl = route('grp.org.shops.show.crm.appointments.dashboard', [$this->organisation->slug, $this->shop->slug]);
    $statValue    = fn (array $stats, string $key) => collect($stats)->firstWhere('key', $key)['value'];

    $before = null;
    $this->get($dashboardUrl)
        ->assertInertia(function (AssertableInertia $page) use ($appointment, &$before) {
            $page
                ->component('Org/Shop/CRM/AppointmentsDashboard')
                ->has('breadcrumbs', 4)
                ->has('pageHead.subNavigation', 6)
                ->has('dashboard.stats', 4)
                ->has('dashboard.states', 5)
                ->has('dashboard.days', 14)
                ->where('dashboard.days.0.is_today', true)
                ->where('dashboard.total', $this->shop->appointments()->count())
                ->where('dashboard.types', fn ($types) => collect($types)->contains('name', $appointment->appointmentType->name))
                ->where('dashboard.sources', fn ($sources) => collect($sources)->sum('total') === $this->shop->appointments()->count());
            $before = $page->toArray()['props']['dashboard'];
        });

    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'             => 'Dashboard '.Str::random(6),
        'meeting_mode'     => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
        'duration_minutes' => 30,
    ]);
    $timezone = $this->shop->timezone?->name ?? 'UTC';
    $day      = now($timezone)->addDays(3);
    StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $day->format('Y-m-d').' 10:00',
        'contact_name'        => 'Dashboard visitor',
        'phone'               => '+441234567893',
        'email'               => 'dashboard-visitor@example.com',
        'number_visitors'     => 3,
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);

    $this->get($dashboardUrl)
        ->assertInertia(function (AssertableInertia $page) use ($before, $statValue, $appointmentType, $day) {
            $after = $page->toArray()['props']['dashboard'];

            expect($after['total'])->toBe($before['total'] + 1)
                ->and($after['people_expected'])->toBe($before['people_expected'] + 3)
                ->and($statValue($after['stats'], 'requested'))->toBe($statValue($before['stats'], 'requested') + 1)
                ->and($statValue($after['stats'], 'next_seven_days'))->toBe($statValue($before['stats'], 'next_seven_days') + 1)
                ->and($statValue($after['stats'], 'upcoming'))->toBe($statValue($before['stats'], 'upcoming'))
                ->and(collect($after['days'])->firstWhere('date', $day->toDateString())['count'])
                ->toBe(collect($before['days'])->firstWhere('date', $day->toDateString())['count'] + 1)
                ->and(collect($after['types'])->firstWhere('name', $appointmentType->name))
                ->toBe(['name' => $appointmentType->name, 'total' => 1, 'upcoming' => 1]);
        });
})->depends('cancel and rebook an appointment');

test('the appointments dashboard turns the booking widget on and shows its embed code', function () {
    $dashboardUrl = route('grp.org.shops.show.crm.appointments.dashboard', [$this->organisation->slug, $this->shop->slug]);
    $updateUrl    = route('grp.models.org.shop.update', [$this->shop->organisation_id, $this->shop->id]);

    $this->patchJson($updateUrl, ['appointment_widget_enabled' => false])->assertOk();

    $this->get($dashboardUrl)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('widget.enabled', false)
            ->where('widget.embed_code', null)
            ->where('widget.can_toggle', true)
            ->where('widget.update_route.name', 'grp.models.org.shop.update')
            ->etc());

    $this->patchJson($updateUrl, ['appointment_widget_enabled' => true])->assertOk();

    $key = Arr::get($this->shop->refresh()->settings, 'appointments.widget_key');

    expect($key)->toBeString()->toHaveLength(32);

    $this->get($dashboardUrl)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('widget.enabled', true)
            ->where('widget.embed_code', fn (string $code) => str_contains($code, 'appointment-widget/v1.js?k='.$key) && str_contains($code, 'data-aiku-appointments'))
            ->etc());

    $this->patchJson($updateUrl, ['appointment_widget_enabled' => false])->assertOk();
});

test('the appointment settings sit together, appointments first then zoom and google', function () {
    $labels = collect(
        $this->get(route('grp.org.shops.show.settings.edit', [$this->organisation->slug, $this->shop->slug]))
            ->assertOk()
            ->viewData('page')['props']['formData']['blueprint']
    )->pluck('label')->values();

    $appointmentSettings = $labels->search('Appointment settings');

    expect($appointmentSettings)->not->toBeFalse()
        ->and($labels->slice($appointmentSettings, 3)->values()->all())->toBe(['Appointment settings', 'Zoom', 'Google Calendar & Meet'])
        ->and($labels)->not->toContain('Appointment widget')
        ->and($labels)->not->toContain('Appointments calendar');

    $this->get(route('grp.org.shops.show.settings.edit', [$this->organisation->slug, $this->shop->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has("formData.blueprint.$appointmentSettings.fields.appointment_widget_enabled")
            ->has("formData.blueprint.$appointmentSettings.fields.appointment_notify_shop")
            ->has("formData.blueprint.$appointmentSettings.fields.appointment_notify_email")
            ->where('formData.blueprint.'.($appointmentSettings + 2).'.icon', 'fab fa-google')
            ->has('formData.blueprint.'.($appointmentSettings + 2).'.fields.google_calendar')
            ->etc());
});

test('the shop is emailed about website bookings only while its booking emails are on', function () {
    $updateUrl       = route('grp.models.org.shop.update', [$this->shop->organisation_id, $this->shop->id]);
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'                => 'Shop emails '.Str::random(6),
        'meeting_mode'        => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes'    => 30,
        'min_notice_hours'    => 0,
        'booking_window_days' => 14,
        'availability'        => ['weekly' => array_fill_keys(range(1, 7), [['from' => '09:00', 'to' => '17:00']])],
    ]);
    $slots = GetAppointmentTypeAvailableSlots::run($appointmentType);
    $date  = array_key_last($slots);

    $book = fn (string $time, AppointmentSourceEnum $source) => StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $date.' '.$time,
        'contact_name'        => 'Booking visitor',
        'email'               => 'booking-visitor-'.Str::lower(Str::random(8)).'@example.com',
        'notes'               => 'Wants to talk about SEO',
        'source'              => $source->value,
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);
    $queuedShopEmails = fn (): int => Queue::pushed(JobDecorator::class, fn ($job) => $job->displayName() === SendNewAppointmentEmailToShop::class)->count();

    Queue::fake();

    $this->patchJson($updateUrl, ['appointment_notify_shop' => false])->assertOk();
    $book($slots[$date][0], AppointmentSourceEnum::WEBSITE);

    expect($queuedShopEmails())->toBe(0)
        ->and(SendNewAppointmentEmailToShop::recipientEmail($this->shop->refresh()))->toBeNull();

    $this->patchJson($updateUrl, ['appointment_notify_shop' => true, 'appointment_notify_email' => 'bookings@example.com'])->assertOk();

    expect(SendNewAppointmentEmailToShop::recipientEmail($this->shop->refresh()))->toBe('bookings@example.com');

    $appointment = $book($slots[$date][1], AppointmentSourceEnum::WEBSITE);
    $book($slots[$date][2], AppointmentSourceEnum::STAFF);

    expect($queuedShopEmails())->toBe(1)
        ->and(SendNewAppointmentEmailToShop::make()->generateBodyHtml($appointment))
        ->toContain('Booking visitor')
        ->toContain('Wants to talk about SEO')
        ->toContain('It is waiting for you to accept it.')
        ->toContain(route('grp.org.shops.show.crm.appointments.show', [$this->organisation->slug, $this->shop->slug, $appointment->id]));

    $this->patchJson($updateUrl, ['appointment_notify_email' => ''])->assertOk();

    expect(SendNewAppointmentEmailToShop::recipientEmail($this->shop->refresh()))->toBe($this->shop->email);

    $this->patchJson($updateUrl, ['appointment_notify_email' => 'not-an-email'])->assertUnprocessable();
    $this->patchJson($updateUrl, ['appointment_notify_shop' => false])->assertOk();
});

test('zoom credentials are checked with zoom and the secret is stored encrypted', function () {
    Http::fake([
        'zoom.us/oauth/token' => Http::sequence()
            ->push(['error' => 'invalid_client'], 401)
            ->push(['access_token' => 'zoom-token', 'expires_in' => 3600])
            ->whenEmpty(Http::response(['access_token' => 'zoom-token', 'expires_in' => 3600])),
    ]);

    $clientId = 'client-'.Str::random(8);

    expect(fn () => UpdateShop::make()->action($this->shop, [
        'zoom_account_id'    => 'account-1',
        'zoom_client_id'     => $clientId,
        'zoom_client_secret' => 'wrong-secret',
    ]))->toThrow(ValidationException::class);

    $shop = UpdateShop::make()->action($this->shop->refresh(), [
        'zoom_account_id'    => 'account-1',
        'zoom_client_id'     => $clientId,
        'zoom_client_secret' => 'right-secret',
    ]);

    expect(Arr::get($shop->settings, 'zoom.client_secret'))->not->toBe('right-secret')
        ->and(Crypt::decryptString(Arr::get($shop->settings, 'zoom.client_secret')))->toBe('right-secret')
        ->and(ZoomClient::make()->isConfigured($shop))->toBeTrue();

    $shop = UpdateShop::make()->action($shop, ['zoom_client_secret' => '', 'zoom_host_email' => 'host@example.com']);

    expect(ZoomClient::make()->credentials($shop)['client_secret'])->toBe('right-secret')
        ->and(ZoomClient::make()->credentials($shop)['host'])->toBe('host@example.com');
});

test('a zoom appointment gets its own meeting that follows accept, reschedule and cancel', function () {
    Http::fake([
        'zoom.us/oauth/token'             => Http::response(['access_token' => 'zoom-token', 'expires_in' => 3600]),
        'api.zoom.us/v2/users/*/meetings' => Http::response(['id' => 987654321, 'join_url' => 'https://zoom.us/j/987654321'], 201),
        'api.zoom.us/v2/meetings/*'       => Http::response(null, 204),
    ]);

    $settings = $this->shop->settings ?? [];
    unset($settings['zoom']);
    $this->shop->update(['settings' => $settings]);

    $zoomType = [
        'name'                => 'Zoom call '.Str::random(6),
        'meeting_mode'        => AppointmentTypeMeetingModeEnum::VIDEO_CALL->value,
        'media'               => AppointmentTypeMediaEnum::ZOOM->value,
        'duration_minutes'    => 30,
        'min_notice_hours'    => 0,
        'booking_window_days' => 14,
        'availability'        => ['weekly' => array_fill_keys(range(1, 7), [['from' => '09:00', 'to' => '17:00']])],
    ];

    expect(fn () => StoreAppointmentType::make()->action($this->shop, $zoomType))->toThrow(ValidationException::class);

    $shop = UpdateShop::make()->action($this->shop->refresh(), [
        'zoom_account_id'    => 'account-1',
        'zoom_client_id'     => 'client-'.Str::random(8),
        'zoom_client_secret' => 'secret',
    ]);

    $appointmentType = StoreAppointmentType::make()->action($shop, $zoomType);

    expect($appointmentType->isZoomCall())->toBeTrue()
        ->and($appointmentType->requiresPhone())->toBeFalse();

    $slots = GetAppointmentTypeAvailableSlots::run($appointmentType);
    $date  = array_key_last($slots);

    $appointment = StoreAppointment::make()->action($shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $date.' '.$slots[$date][0],
        'contact_name'        => 'Zoom visitor',
        'email'               => 'zoom-visitor-'.Str::lower(Str::random(8)).'@example.com',
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);
    SyncAppointmentZoomMeeting::make()->handle($appointment->id);

    expect($appointment->refresh()->zoomJoinUrl())->toBeNull();

    UpdateAppointment::make()->action($appointment, ['state' => AppointmentStateEnum::ACCEPTED->value]);
    SyncAppointmentZoomMeeting::make()->handle($appointment->id);

    expect($appointment->refresh()->zoomJoinUrl())->toBe('https://zoom.us/j/987654321')
        ->and(Arr::get($appointment->data, 'zoom.meeting_id'))->toBe('987654321');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/users/me/meetings')
        && $request['start_time'] === $appointment->starts_at->copy()->utc()->format('Y-m-d\TH:i:s\Z')
        && $request['duration'] === 30);

    $email = SendAppointmentEmail::make();
    expect($email->generateBodyHtml($appointment, OutboxCodeEnum::APPOINTMENT_ACCEPTED))->toContain('href="https://zoom.us/j/987654321"')
        ->and($email->calendarInvite($appointment, OutboxCodeEnum::APPOINTMENT_ACCEPTED))->toContain('URL:https://zoom.us/j/987654321');

    UpdateAppointment::make()->action($appointment, ['starts_at' => $date.' '.$slots[$date][1]]);
    SyncAppointmentZoomMeeting::make()->handle($appointment->id);

    Http::assertSent(fn ($request) => $request->method() === 'PATCH' && str_ends_with($request->url(), '/meetings/987654321'));

    UpdateAppointment::make()->action($appointment->refresh(), ['state' => AppointmentStateEnum::CANCELLED->value]);
    SyncAppointmentZoomMeeting::make()->handle($appointment->id);

    Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/meetings/987654321'));

    expect($appointment->refresh()->zoomJoinUrl())->toBeNull();
});

test('UI Show appointments calendar', function (Appointment $appointment) {
    $timezone = $this->shop->timezone?->name ?? 'UTC';
    $startsAt = $appointment->refresh()->starts_at->copy()->setTimezone($timezone);
    $cells    = fn (array $calendar) => collect($calendar['weeks'])->flatten(1);

    $this->get(route('grp.org.shops.show.crm.appointments.calendar', [$this->organisation->slug, $this->shop->slug, 'month' => $startsAt->format('Y-m')]))
        ->assertInertia(function (AssertableInertia $page) use ($appointment, $startsAt, $cells) {
            $page
                ->component('Org/Shop/CRM/AppointmentsCalendar')
                ->has('breadcrumbs', 4)
                ->has('pageHead.subNavigation', 6)
                ->has('calendar.weekdays', 7)
                ->where('calendar.month', $startsAt->format('Y-m'))
                ->where('calendar.previous', $startsAt->copy()->startOfMonth()->subMonth()->format('Y-m'))
                ->where('calendar.weeks', function ($weeks) use ($appointment, $startsAt, $cells) {
                    $weeks = collect($weeks)->toArray();
                    $day   = $cells(['weeks' => $weeks])->firstWhere('date', $startsAt->toDateString());

                    return collect($weeks)->every(fn ($week) => count($week) === 7)
                        && $day['in_month']
                        && collect($day['appointments'])->contains(fn ($row) => $row['id'] === $appointment->id && $row['time'] === $startsAt->format('H:i'));
                });
        });

    $declined = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointment->appointment_type_id,
        'starts_at'           => $startsAt->copy()->addDay()->format('Y-m-d').' 16:00',
        'contact_name'        => 'Declined visitor',
        'state'               => AppointmentStateEnum::REQUESTED->value,
    ]);
    DeclineAppointment::make()->action($declined);

    $calendar = ShowAppointmentsCalendar::make()->handle($this->shop, $declined->starts_at->copy()->setTimezone($timezone)->format('Y-m'));

    expect($cells($calendar)->pluck('appointments')->flatten(1)->pluck('id'))->not->toContain($declined->id);

    $this->get(route('grp.org.shops.show.crm.appointments.calendar', [$this->organisation->slug, $this->shop->slug, 'month' => 'October']))
        ->assertSessionHasErrors('month');
})->depends('cancel and rebook an appointment');

test('a customer sees, moves and cancels their appointments in their account', function (Appointment $appointment) {
    $customer        = $appointment->refresh()->visitor;
    $appointmentType = StoreAppointmentType::make()->action($this->shop, [
        'name'                => 'Account visit '.Str::random(6),
        'meeting_mode'        => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
        'duration_minutes'    => 60,
        'min_notice_hours'    => 0,
        'booking_window_days' => 14,
        'capacity_per_slot'   => 1,
        'availability'        => ['weekly' => array_fill_keys(range(1, 7), [['from' => '09:00', 'to' => '17:00']])],
    ]);
    $slots = GetAppointmentTypeAvailableSlots::run($appointmentType);
    $date  = array_keys($slots)[8];
    [$firstTime, $secondTime] = $slots[$date];

    $booked = StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $date.' '.$firstTime,
        'contact_name'        => 'Returning customer',
        'customer_id'         => $customer->id,
    ]);

    $appointments = IndexRetinaAppointments::make()->handle($customer);
    $upcoming     = collect($appointments['upcoming'])->firstWhere('id', $booked->id);
    $webUser      = (new WebUser())->setRelation('customer', $customer);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($upcoming['can_change'])->toBeTrue()
        ->and($appointments['free_slots'][$appointmentType->id][$date])->toContain($secondTime)
        ->and($appointments['free_slots'][$appointmentType->id][$date])->not->toContain($firstTime)
        ->and(IndexRetinaAppointments::navigation($webUser)['route']['name'])->toBe('retina.appointments.index')
        ->and(IndexRetinaAppointments::navigation((new WebUser())->setRelation('customer', null)))->toBeNull();

    $timezone = $this->shop->timezone?->name ?? 'UTC';
    $moved    = RescheduleRetinaAppointment::make()->handle($booked, ['date' => $date, 'time' => $secondTime]);

    expect($moved->starts_at->copy()->setTimezone($timezone)->format('Y-m-d H:i'))->toBe($date.' '.$secondTime)
        ->and($moved->state)->toBe(AppointmentStateEnum::ACCEPTED)
        ->and(fn () => RescheduleRetinaAppointment::make()->handle($moved, ['date' => $date, 'time' => $secondTime]))->toThrow(ValidationException::class, 'just been taken');

    $cancelled = CancelRetinaAppointment::make()->handle($moved, ['reason' => 'Plans changed']);

    expect($cancelled->state)->toBe(AppointmentStateEnum::CANCELLED)
        ->and($cancelled->state_reason)->toContain('Plans changed')
        ->and(fn () => CancelRetinaAppointment::make()->handle($cancelled, []))->toThrow(ValidationException::class, 'no longer be changed');

    $appointments = IndexRetinaAppointments::make()->handle($customer);

    expect(collect($appointments['upcoming'])->pluck('id'))->not->toContain($booked->id)
        ->and(collect($appointments['past'])->firstWhere('id', $booked->id)['can_change'])->toBeFalse();
})->depends('cancel and rebook an appointment');

test('UI Create appointment', function () {
    $this->get(route('grp.org.shops.show.crm.appointments.create', [$this->organisation->slug, $this->shop->slug]))
        ->assertInertia(function (AssertableInertia $page) {
            $page
                ->component('CreateModel')
                ->where('formData.blueprint.0.fields.starts_at.type', 'appointment_slot')
                ->where('formData.blueprint.0.fields.starts_at.slots', function ($slots) {
                    $slots = collect($slots)->toArray();

                    return $this->shop->appointmentTypes()->get()->every(
                        fn (AppointmentType $appointmentType) => collect($slots[$appointmentType->id] ?? [])->toArray() == GetAppointmentTypeAvailableSlots::run($appointmentType)
                    );
                })
                ->where('formData.blueprint.0.fields.user_id.type', 'appointment_staff')
                ->where('formData.blueprint.0.fields.user_id.options', function ($options) {
                    $arranged = DB::table('appointment_type_user')
                        ->join('appointment_types', 'appointment_types.id', '=', 'appointment_type_user.appointment_type_id')
                        ->where('appointment_types.shop_id', $this->shop->id)
                        ->whereNull('appointment_types.deleted_at')
                        ->get()
                        ->groupBy('user_id')
                        ->map(fn ($rows) => $rows->pluck('appointment_type_id')->sort()->values()->all());

                    return $arranged->isNotEmpty()
                        && collect($options)->mapWithKeys(fn ($option) => [$option['id'] => collect($option['appointment_type_ids'])->sort()->values()->all()])->all() === $arranged->all();
                })
                ->has('formData.blueprint.1.fields.contact_name')
                ->where('formData.blueprint.1.fields.email.requiredIf.field', 'appointment_type_id')
                ->where('formData.blueprint.1.fields.email.requiredIf.values', fn ($ids) => collect($ids)->sort()->values()->all() === $this->shop->appointmentTypes()->where('meeting_mode', AppointmentTypeMeetingModeEnum::VIDEO_CALL)->pluck('id')->sort()->values()->all())
                ->where('formData.blueprint.1.fields.phone.requiredIf.values', fn ($ids) => collect($ids)->sort()->values()->all() === $this->shop->appointmentTypes()->get()->filter(fn (AppointmentType $appointmentType) => $appointmentType->requiresPhone())->pluck('id')->sort()->values()->all())
                ->where('formData.blueprint.1.fields.phone.type', 'phone')
                ->where('formData.blueprint.1.fields.phone.options.defaultCountry', $this->shop->country?->code)
                ->where('formData.route.name', 'grp.models.shop.appointment.store');
        });
});

test('UI Edit appointment', function (Appointment $appointment) {
    $this->get(route('grp.org.shops.show.crm.appointments.edit', [$this->organisation->slug, $this->shop->slug, $appointment->id]))
        ->assertInertia(function (AssertableInertia $page) use ($appointment) {
            $page
                ->component('EditModel')
                ->where('pageHead.title', $appointment->contact_name)
                ->where('formData.blueprint.0.fields.state.value', AppointmentStateEnum::ACCEPTED->value)
                ->where('formData.args.updateRoute.name', 'grp.models.appointment.update');
        });
})->depends('cancel and rebook an appointment');

test('free appointment times follow hours, dates, notice, breaks and bookings', function () {
    $appointmentType = StoreAppointmentType::make()->action(
        $this->shop,
        [
            'name'                => 'Slots '.Str::random(6),
            'meeting_mode'        => AppointmentTypeMeetingModeEnum::STORE_VISIT->value,
            'duration_minutes'    => 45,
            'buffer_minutes'      => 15,
            'min_notice_hours'    => 2,
            'booking_window_days' => 14,
            'capacity_per_slot'   => 1,
            'availability'        => [
                'weekly' => [1 => [['from' => '10:00', 'to' => '12:00'], ['from' => '14:00', 'to' => '15:00']]],
            ],
        ]
    );
    $appointmentType->attendees()->detach();

    $timezone = $this->shop->timezone?->name ?? 'UTC';
    $monday   = Carbon::now($timezone)->next(Carbon::MONDAY)->addWeek()->startOfDay();
    $now      = $monday->copy()->subDays(6)->setTime(9, 0);
    $slots    = GetAppointmentTypeAvailableSlots::run($appointmentType, $now);

    expect($slots[$monday->toDateString()])->toBe(['10:00', '11:00', '14:00']);

    $appointmentType->dates()->create(['date' => $monday->toDateString(), 'hours' => []]);
    expect(GetAppointmentTypeAvailableSlots::run($appointmentType, $now))->not->toHaveKey($monday->toDateString());

    $appointmentType->dates()->where('date', $monday->toDateString())->delete();
    StoreAppointment::make()->action($this->shop, [
        'appointment_type_id' => $appointmentType->id,
        'starts_at'           => $monday->toDateString().' 10:00',
        'contact_name'        => 'Booked visitor',
    ]);
    expect(GetAppointmentTypeAvailableSlots::run($appointmentType, $now)[$monday->toDateString()])->toBe(['11:00', '14:00']);

    $sameMorning = $monday->copy()->setTime(9, 30);
    expect(GetAppointmentTypeAvailableSlots::run($appointmentType, $sameMorning)[$monday->toDateString()])->toBe(['14:00']);
});

test('delete appointment type', function (AppointmentType $appointmentType) {
    DeleteAppointmentType::make()->action($appointmentType);

    expect(AppointmentType::find($appointmentType->id))->toBeNull()
        ->and(AppointmentType::withTrashed()->find($appointmentType->id))->not->toBeNull();
})->depends('update appointment type');

test('store poll option', function (Poll $poll) {
    $pollOption = StorePollOption::make()->action(
        $poll,
        [
            'value' => 'value1',
            'label' => '1',
        ]
    );

    $pollOption->refresh();
    $poll->refresh();

    expect($pollOption)->toBeInstanceOf(PollOption::class)
        ->and($pollOption->value)->toBe('value1')
        ->and($pollOption->label)->toBe('1')
        ->and($poll)->toBeInstanceOf(Poll::class)
        ->and($poll->pollOptions->count())->toBe(1);

    return $pollOption;
})->depends('update poll');

test('update poll option', function (PollOption $pollOption) {
    $pollOption = UpdatePollOption::make()->action(
        $pollOption,
        [
            'value' => 'value1x',
            'label' => '1x',
        ]
    );

    $pollOption->refresh();

    expect($pollOption)->toBeInstanceOf(PollOption::class)
        ->and($pollOption->value)->toBe('value1x')
        ->and($pollOption->label)->toBe('1x');

    return $pollOption;
})->depends('store poll option');

test('store open question poll', function () {
    $poll = StorePoll::make()->action(
        $this->shop,
        [
            'name'                     => 'open question',
            'label'                    => 'open label',
            'in_registration'          => false,
            'in_registration_required' => true,
            'in_iris'                  => true,
            'in_iris_required'         => true,
            'type'                     => [
                'type' => PollTypeEnum::OPEN_QUESTION
            ]
        ]
    );

    $poll->refresh();

    expect($poll)->toBeInstanceOf(Poll::class)
        ->and($poll->name)->toBe('open question')
        ->and($poll->label)->toBe('open label')
        ->and($poll->in_registration)->toBeFalse()
        ->and($poll->in_registration_required)->toBeTrue()
        ->and($poll->in_iris)->toBeTrue()
        ->and($poll->in_iris_required)->toBeTrue()
        ->and($poll->type)->toBe(PollTypeEnum::OPEN_QUESTION);

    return $poll;
});

test('store open question poll reply', function (Customer $customer, Poll $poll) {
    $pollReply = StorePollReply::make()->action(
        $poll,
        [
            'customer_id' => $customer->id,
            'value'       => 'Something'
        ]
    );

    $pollReply->refresh();
    $poll->refresh();

    expect($poll)->toBeInstanceOf(Poll::class)
        ->and($poll->pollReplies->count())->toBe(1)
        ->and($pollReply)->toBeInstanceOf(PollReply::class)
        ->and($pollReply->value)->toBe('Something');

    return $pollReply;
})->depends('create customer', 'store open question poll');

test('store option poll reply', function (Customer $customer, PollOption $pollOption) {
    $poll = $pollOption->poll;

    $pollReply = StorePollReply::make()->action(
        $poll,
        [
            'customer_id'    => $customer->id,
            'poll_option_id' => $pollOption->id
        ]
    );

    $pollReply->refresh();
    $poll->refresh();

    expect($poll)->toBeInstanceOf(Poll::class)
        ->and($poll->pollReplies->count())->toBe(1)
        ->and($pollReply)->toBeInstanceOf(PollReply::class)
        ->and($pollReply->poll_option_id)->toBe($pollOption->id);

    return $pollReply;
})->depends('create customer', 'update poll option');

test('customers page shows where the shop customers stand, and the parts add up to all of them', function () {
    $customers = Customer::where('shop_id', $this->shop->id)->count();

    $this->get(route('grp.org.shops.show.crm.customers.index', [$this->organisation->slug, $this->shop->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('customerFlow')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('customerFlow.customers', $customers)
                ->where('customerFlow', fn ($flow) => $flow['new_ordered'] <= $flow['new']
                    && $flow['active_earlier'] + $flow['lapsed'] + $flow['tried'] <= $flow['customers'] - $flow['new'])));
});

test('UI Index customers', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.shops.show.crm.customers.index', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/Customers')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->etc()
            )
            ->where('pageHead.subNavigation', function ($subNavigation) {
                $trafficSources = collect($subNavigation)->last();

                return $trafficSources['route']['name'] === 'grp.org.shops.show.marketing.traffic_sources.index'
                    && $trafficSources['align'] === 'right'
                    && $trafficSources['label'] === '';
            });
    });
});

test('UI create customer', function () {
    $response = get(route('grp.org.shops.show.crm.customers.create', [$this->organisation->slug, $this->shop->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')->has('formData')->has('pageHead')->has('breadcrumbs', 4);
    });
});

test('UI show customer', function () {
    $customer = Customer::first();
    $response = get(route('grp.org.shops.show.crm.customers.show', [$this->organisation->slug, $this->shop->slug, $customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) use ($customer) {
        $page
            ->component('Org/Shop/CRM/Customer')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $customer->name)
                    ->etc()
            )
            ->has('tabs')
            ->has('can_make_custom_product')
            ->missing('custom_product_artefacts');
    });
});

test('UI show customer showcase tab has stats for KPI cards', function () {
    $customer = $this->shop->customers()->first();
    $response = get(route('grp.org.shops.show.crm.customers.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $customer->slug,
        'tab' => 'showcase',
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/Customer')
            ->has('tabs')
            ->has('showcase')
            ->where(
                'showcase.stats',
                fn ($stats) => isset($stats['historic_clv_amount'])
                && isset($stats['average_order_value'])
                && isset($stats['churn_risk_prediction'])
                && isset($stats['number_orders'])
            );
    });
});

test('UI show customer mirrors the dashboard the customer sees in retina', function () {
    $customer = createCustomer($this->shop);
    $response = get(route('grp.org.shops.show.crm.customers.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $customer->slug,
        'tab' => 'retina_dashboard',
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/Customer')
            ->where('tabs.current', 'retina_dashboard')
            ->has('tabs.navigation.retina_dashboard')
            ->has('retina_dashboard.kpis')
            ->has('retina_dashboard.favourites')
            ->has('retina_dashboard.gold_reward')
            ->has('retina_dashboard.regulars')
            ->has('retina_dashboard.recent_orders')
            ->has('retina_dashboard.recommendations');
    });
});

test('UI show customer timeline tab', function () {
    $customer = Customer::first();
    $response = get(route('grp.org.shops.show.crm.customers.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $customer->slug,
        'tab' => 'timeline',
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/Customer')
            ->has('tabs')
            ->has('timeline');
    });
});

test('UI edit customer', function () {
    $customer = Customer::first();
    $response = get(route('grp.org.shops.show.crm.customers.edit', [$this->organisation->slug, $this->shop->slug, $customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) use ($customer) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('pageHead')
            ->has('formData')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.customer.update')
                    ->where('parameters', [$customer->id])
            )
            ->where('formData.blueprint.0.fields.email.value', $customer->email)
            ->has('breadcrumbs', 3);
    });
});

test('external shop customer: edit form is tax number only and update ignores every other field', function () {
    $customer     = Customer::first();
    $originalType = $this->shop->type;
    $originalName = $customer->contact_name;
    $this->shop->update(['type' => ShopTypeEnum::EXTERNAL]);

    get(route('grp.org.shops.show.crm.customers.edit', [$this->organisation->slug, $this->shop->slug, $customer->slug]))
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('EditModel')
                ->has('formData.blueprint', 1)
                ->has('formData.blueprint.0.fields', 1)
                ->has('formData.blueprint.0.fields.tax_number')
        );

    patch(route('grp.models.customer.update', [$customer->id]), [
        'contact_name' => 'Faire does not know this name',
        'tax_number'   => ['number' => 'GB123456789', 'country_code' => 'GB'],
    ])->assertStatus(302);

    $customer->refresh();
    expect($customer->contact_name)->toBe($originalName)
        ->and($customer->taxNumber?->number)->toBe('GB123456789');

    $this->shop->update(['type' => $originalType]);
});

test('UI Index customer web users', function () {
    $customer = Customer::first();
    $response = $this->get(route('grp.org.shops.show.crm.customers.show.web_users.index', [$this->organisation->slug, $this->shop->slug, $customer->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($customer) {
        $page
            ->component('Org/Shop/CRM/WebUsers')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Create customer web users', function () {
    $customer = Customer::first();
    $response = $this->get(route('grp.org.shops.show.crm.customers.show.web_users.create', [$this->organisation->slug, $this->shop->slug, $customer->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Create web user')
                    ->etc()
            )
            ->has('formData');
    });
});

test('customer with orders can not be deleted', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    createOrder($customer, $this->product)->update(['state' => OrderStateEnum::SUBMITTED]);

    expect(DeleteCustomer::canBeDeleted($customer))->toBeFalse()
        ->and($customer->fresh())->not->toBeNull();
});

test('customer without orders can be deleted', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    expect(DeleteCustomer::canBeDeleted($customer))->toBeTrue();

    DeleteCustomer::run($customer);

    expect(Customer::find($customer->id))->toBeNull();
});

test('web user username can not be an email', function (Customer $customer) {
    $response = $this->post(
        route('grp.models.customer.web-user.store', ['customer' => $customer->id]),
        [
            'username' => 'someone@mail.com',
            'email'    => 'someone@mail.com',
            'password' => 'secret-password',
        ]
    );

    $response->assertSessionHasErrors('username');
})->depends('create web user');

test('UI show customer web users', function () {
    $webUser = WebUser::first();

    $response = $this->get(route('grp.org.shops.show.crm.customers.show.web_users.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $webUser->customer->slug,
        $webUser->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) use ($webUser) {
        $page
            ->component('Org/Shop/CRM/WebUser')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $webUser->username)
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show customer web users logins tab', function () {
    $webUser = WebUser::first();

    WebUserLogin::create([
        'date'        => now(),
        'web_user_id' => $webUser->id,
        'source'      => 'A',
    ]);

    $response = $this->get(route('grp.org.shops.show.crm.customers.show.web_users.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $webUser->customer->slug,
        $webUser->slug
    ]).'?tab=logins');

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/WebUser')
            ->has('logins.data', 1);
    });
});

test('UI show customer web users failed logins tab', function () {
    $webUser = WebUser::first();

    WebUserFailedLogin::create([
        'failed_at'   => now(),
        'website_id'  => $webUser->website_id,
        'username'    => $webUser->username,
        'web_user_id' => $webUser->id,
        'source'      => 'A',
    ]);

    $response = $this->get(route('grp.org.shops.show.crm.customers.show.web_users.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $webUser->customer->slug,
        $webUser->slug
    ]).'?tab=failed_logins');

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/WebUser')
            ->has('failed_logins.data', 1);
    });
});

test('UI Edit customer web users', function () {
    $webUser  = WebUser::first();
    $response = $this->get(route('grp.org.shops.show.crm.customers.show.web_users.edit', [
        $this->organisation->slug,
        $this->shop->slug,
        $webUser->customer->slug,
        $webUser->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Edit web user')
                    ->etc()
            )
            ->has('formData');
    });
});

test('UI Index customer orders', function () {
    $this->withoutExceptionHandling();
    /** @var Customer $customer */
    $customer = Customer::first();

    StoreOrder::make()->action(
        $customer,
        []
    );

    $response = $this->get(route('grp.org.shops.show.crm.customers.show.orders.index', [$this->organisation->slug, $this->shop->slug, $customer->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($customer) {
        $page
            ->component('Ordering/Orders')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('orders.data')
            ->missing('data');
    });
});

test('UI show order', function () {
    $this->withoutExceptionHandling();
    $order    = Order::first();
    $customer = $order->customer;
    $response = $this->get(
        route(
            'grp.org.shops.show.crm.customers.show.orders.show',
            [
                $this->organisation->slug,
                $this->shop->slug,
                $customer->slug,
                $order->slug
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($order) {
        $page
            ->component('Org/Ordering/Order')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $order->reference)
                    ->etc()
            )
            ->has('data');
    });
});

test('can show list of mailshots', function () {
    $shop         = $this->shop;
    $organisation = $this->organisation;
    $response     = get(route('grp.org.shops.show.marketing.mailshots.index', [$organisation->slug, $shop->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Comms/Mailshots')
            ->has('title');
    });
});

test('can show list of prospects', function () {
    $shop         = $this->shop;
    $organisation = $this->organisation;
    $response     = get(route('grp.org.shops.show.crm.prospects.index', [$organisation->slug, $shop->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/Prospects')
            ->has('title')
            ->where('upload_spreadsheet.required_fields', array_keys(\App\Imports\CRM\ProspectImport::HEADER_ALIASES))
            ->where('upload_spreadsheet.column_aliases.email', \App\Imports\CRM\ProspectImport::HEADER_ALIASES['email']);
    });
});


test('UI get section route crm dashboard', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.shops.show.crm.customers.index', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::SHOP_CRM->value)
        ->and($sectionScope->model_slug)->toBe($this->shop->slug);
});


test('UI get section route marketing mailshots index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.shops.show.marketing.mailshots.index', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::SHOP_MARKETING->value)
        ->and($sectionScope->model_slug)->toBe($this->shop->slug);
});


test('create 3rd prospect (Email Clicked)', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    $prospect  = StoreProspect::make()->action($shop, $modelData);
    $prospect->refresh();
    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe($shop->prospects()->count());

    $prospect = UpdateProspectEmailClicked::make()->action($prospect, Carbon::now());

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->state)->toBe(ProspectStateEnum::CONTACTED)
        ->and($prospect->contacted_state)->toBe(ProspectContactedStateEnum::CLICKED);

    return $prospect;
});

test('create 4th prospect (Email hard Bounced)', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    $prospect  = StoreProspect::make()->action($shop, $modelData);
    $prospect->refresh();
    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe($shop->prospects()->count());

    $prospect = UpdateProspectEmailHardBounced::make()->action($prospect, Carbon::now());

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->state)->toBe(ProspectStateEnum::FAIL)
        ->and($prospect->fail_status)->toBe(ProspectFailStatusEnum::INVALID)
        ->and($prospect->contacted_state)->toBe(ProspectContactedStateEnum::NA);

    return $prospect;
});

test('create 5th prospect (Email Sent)', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    $prospect  = StoreProspect::make()->action($shop, $modelData);
    $prospect  = UpdateProspect::make()->action($prospect, [
        'contacted_state' => ProspectContactedStateEnum::NA
    ]);
    $prospect->refresh();
    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe($shop->prospects()->count());

    $prospect = UpdateProspectEmailSent::make()->action($prospect);

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->state)->toBe(ProspectStateEnum::CONTACTED)
        ->and($prospect->contacted_state)->toBe(ProspectContactedStateEnum::NEVER_OPEN);

    return $prospect;
});

test('create 6th prospect (Email Opened)', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    $prospect  = StoreProspect::make()->action($shop, $modelData);
    $prospect  = UpdateProspect::make()->action($prospect, [
        'contacted_state' => ProspectContactedStateEnum::NA
    ]);
    $prospect->refresh();
    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe($shop->prospects()->count());

    $prospect = UpdateProspectEmailOpened::make()->action($prospect, Carbon::now());

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->state)->toBe(ProspectStateEnum::CONTACTED)
        ->and($prospect->contacted_state)->toBe(ProspectContactedStateEnum::OPEN);

    return $prospect;
});

test('create 7th prospect (Email Soft Bounced)', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    $prospect  = StoreProspect::make()->action($shop, $modelData);
    $prospect  = UpdateProspect::make()->action($prospect, [
        'state'           => ProspectStateEnum::NO_CONTACTED,
        'contacted_state' => ProspectContactedStateEnum::NA
    ]);
    $prospect->refresh();
    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe($shop->prospects()->count());

    $prospect = UpdateProspectEmailSoftBounced::make()->action($prospect, Carbon::now());

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->state)->toBe(ProspectStateEnum::CONTACTED)
        ->and($prospect->contacted_state)->toBe(ProspectContactedStateEnum::SOFT_BOUNCED);

    return $prospect;
});

test('create 8th prospect (Email Undo Unsubscribed)', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    $prospect  = StoreProspect::make()->action($shop, $modelData);
    $prospect->refresh();

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe($shop->prospects()->count());

    $prospect = UpdateProspectEmailUndoUnsubscribed::make()->action($prospect);

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->state)->toBe(ProspectStateEnum::NO_CONTACTED)
        ->and($prospect->contacted_state)->toBe(ProspectContactedStateEnum::NA)
        ->and($prospect->fail_status)->toBe(ProspectFailStatusEnum::NA);

    return $prospect;
});

test('create 9th prospect (Email Undo Unsubscribed - last_contacted not null)', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    $prospect  = StoreProspect::make()->action($shop, $modelData);
    $prospect  = UpdateProspect::make()->action($prospect, [
        'last_contacted_at' => Carbon::now(),
    ]);
    $prospect->refresh();

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe($shop->prospects()->count());

    $prospect = UpdateProspectEmailUndoUnsubscribed::make()->action($prospect);

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->state)->toBe(ProspectStateEnum::CONTACTED)
        ->and($prospect->contacted_state)->toBe(ProspectContactedStateEnum::NEVER_OPEN)
        ->and($prospect->fail_status)->toBe(ProspectFailStatusEnum::NA);

    return $prospect;
});

test('create 10th prospect (Email Unsubscribed)', function () {
    $shop      = $this->shop;
    $modelData = Prospect::factory()->definition();
    $prospect  = StoreProspect::make()->action($shop, $modelData);
    $prospect->refresh();

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($shop->crmStats->number_prospects)->toBe($shop->prospects()->count());

    $prospect = UpdateProspectEmailUnsubscribed::make()->action($prospect, Carbon::now());

    expect($prospect)->toBeInstanceOf(Prospect::class)
        ->and($prospect->state)->toBe(ProspectStateEnum::FAIL)
        ->and($prospect->contacted_state)->toBe(ProspectContactedStateEnum::NA)
        ->and($prospect->fail_status)->toBe(ProspectFailStatusEnum::UNSUBSCRIBED);

    return $prospect;
});

test('newsletter sign-up stores the phone number on the prospect', function () {
    Queue::fake();

    $subscribe = function (array $payload): Prospect {
        $request = \Lorisleiva\Actions\ActionRequest::create('/', 'POST', $payload);
        $request->merge(['website' => $this->website]);

        return CreateProspectFromWebBlock::make()->asController($request);
    };

    $prospect = $subscribe(['email' => 'dialog.phone@example.com', 'phone' => '+44 7911 123456']);

    expect($prospect->email)->toBe('dialog.phone@example.com')
        ->and($prospect->phone)->toBe('+44 7911 123456')
        ->and($prospect->shop_id)->toBe($this->website->shop_id);

    $prospectWithoutPhone = $subscribe(['email' => 'dialog.nophone@example.com', 'phone' => null]);

    expect($prospectWithoutPhone->phone)->toBeNull();

    $prospectWithPhoneOnly = $subscribe(['email' => null, 'phone' => '+44 7911 654321']);

    expect($prospectWithPhoneOnly->phone)->toBe('+44 7911 654321')
        ->and($prospectWithPhoneOnly->email)->toBeNull();

    expect(fn () => $subscribe(['email' => null, 'phone' => null]))
        ->toThrow(ValidationException::class);

    expect(fn () => $subscribe(['email' => 'dialog.badphone@example.com', 'phone' => 'call me']))
        ->toThrow(ValidationException::class);

    expect(fn () => $subscribe(['email' => 'dialog.samephone@example.com', 'phone' => '+44 7911 123456']))
        ->toThrow(ValidationException::class);
});

test('UI Index polls', function () {
    $response = $this->get(route('grp.org.shops.show.crm.polls.index', [$this->organisation->slug, $this->shop->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/Polls')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->shop->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Show prospects', function (Prospect $prospect) {
    $response = $this->get(route('grp.org.shops.show.crm.prospects.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $prospect->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) use ($prospect) {
        $page
            ->component('Org/Shop/CRM/Prospect')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $prospect->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('tabs');
    });
})->depends('create prospect');

test('inventory  hydrator', function () {
    $this->artisan('hydrate -s crm')->assertExitCode(0);
});

// update balance
test('add balance customer', function (Customer $customer) {
    $creditTransaction = IncreaseCreditTransactionCustomer::make()->action(
        $customer,
        [
            'amount' => 100,
            'type'   => CreditTransactionTypeEnum::ADD_FUNDS_OTHER->value,
            'reason' => CreditTransactionReasonEnum::COMPENSATE_CUSTOMER,
            'notes'  => 'test',
        ]
    );
    $customer->refresh();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and((int)$customer->balance)->toBe(100)
        ->and($creditTransaction)->toBeInstanceOf(CreditTransaction::class)
        ->and((int)$creditTransaction->amount)->toBe(100)
        ->and($creditTransaction->type)->toBe(CreditTransactionTypeEnum::ADD_FUNDS_OTHER)
        ->and($creditTransaction->notes)->toBe('test');

    return $customer;
})->depends('create customer');

test('withdraw balance customer', function (Customer $customer) {
    $creditTransaction = DecreaseCreditTransactionCustomer::make()->action(
        $customer,
        [
            'amount' => -100,
            'type'   => CreditTransactionTypeEnum::MONEY_BACK->value,
            'reason' => CreditTransactionReasonEnum::OTHER
        ]
    );
    $customer->refresh();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and((int)$customer->balance)->toBe(0)
        ->and($creditTransaction)->toBeInstanceOf(CreditTransaction::class)
        ->and((int)$creditTransaction->amount)->toBe(-100)
        ->and($creditTransaction->type)->toBe(CreditTransactionTypeEnum::MONEY_BACK);

    return $customer;
})->depends('add balance customer');

test('Customer basket hydrator', function () {
    $customer = Customer::find(1);

    $basketOrder = $customer->orders()->where('state', OrderStateEnum::CREATING->value)->first()
        ?? StoreOrder::make()->action($customer, []);

    CustomerHydrateBasket::run($customer->id);
    $customer->refresh();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->amount_in_basket)->toEqual($basketOrder->total_amount)
        ->and($customer->current_order_in_basket_id)->toBe($basketOrder->id);
});

test('sync customers to google ads uploads hashed identifiers', function () {
    Config::set('services.google_ads.client_id', 'client-id');
    Config::set('services.google_ads.client_secret', 'client-secret');

    $this->shop->update([
        'settings' => array_merge($this->shop->settings ?? [], [
            'google_ads' => [
                'refresh_token' => 'refresh-token',
                'customer_id'   => '123-456-7890',
                'user_list_id'  => '999',
            ],
        ]),
    ]);

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $customer->update(['email' => 'match@example.com', 'phone' => '+447911123456']);
    $customer->comms()->update(['is_subscribed_to_marketing' => true]);

    $eligibleCustomersCount = $this->shop->customers()
        ->where(fn ($query) => $query->whereNotNull('email')->orWhereNotNull('phone'))
        ->whereHas('comms', fn ($q) => $q->where('is_subscribed_to_marketing', true)->where('is_suspended', false))
        ->count();

    Http::fake([
        'oauth2.googleapis.com/*'             => Http::response(['access_token' => 'fake-access-token']),
        'datamanager.googleapis.com/*'        => Http::response(['requestId' => 'req-1']),
    ]);

    $result = SyncCustomersToGoogleAds::make()->handle($this->shop);

    expect($result['uploaded'])->toBe($eligibleCustomersCount)
        ->and($result['request_ids'])->toContain('req-1');

    Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
        && $request['refresh_token'] === 'refresh-token'
        && $request['grant_type'] === 'refresh_token');

    Http::assertSent(function ($request) {
        if ($request->url() !== 'https://datamanager.googleapis.com/v1/audienceMembers:ingest') {
            return false;
        }

        $destination = $request['destinations'][0];

        $matchedMember = collect($request['audienceMembers'])->first(function ($member) {
            $identifiers = $member['compositeData']['userData']['userIdentifiers'];

            return collect($identifiers)->contains('emailAddress', hash('sha256', 'match@example.com'))
                && collect($identifiers)->contains('phoneNumber', hash('sha256', '+447911123456'));
        });

        return $destination['operatingAccount']['accountType'] === 'GOOGLE_ADS'
            && $destination['operatingAccount']['accountId'] === '1234567890'
            && $destination['productDestinationId'] === '999'
            && $request['encoding'] === 'HEX'
            && $request['termsOfService']['customerMatchTermsOfServiceStatus'] === 'ACCEPTED'
            && $matchedMember !== null;
    });
});

test('sync customers to google ads filters by marketing consent and removes unsubscribed', function () {
    Config::set('services.google_ads.client_id', 'client-id');
    Config::set('services.google_ads.client_secret', 'client-secret');

    $this->shop->update([
        'settings' => array_merge($this->shop->settings ?? [], [
            'google_ads' => [
                'refresh_token' => 'refresh-token',
                'customer_id'   => '123-456-7890',
                'user_list_id'  => '999',
            ],
        ]),
    ]);

    $subscribedCustomer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $subscribedCustomer->update(['email' => 'subscribed@example.com', 'phone' => null]);
    $subscribedCustomer->comms()->update(['is_subscribed_to_marketing' => true]);

    $unsubscribedCustomer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $unsubscribedCustomer->update(['email' => 'unsubscribed@example.com', 'phone' => null]);
    $unsubscribedCustomer->comms()->update(['is_subscribed_to_marketing' => false]);

    $eligibleComms = fn ($q) => $q->where('is_subscribed_to_marketing', true)->where('is_suspended', false);

    $expectedUploaded = $this->shop->customers()
        ->where(fn ($query) => $query->whereNotNull('email')->orWhereNotNull('phone'))
        ->whereHas('comms', $eligibleComms)
        ->count();

    $expectedRemoved = $this->shop->customers()
        ->where(fn ($query) => $query->whereNotNull('email')->orWhereNotNull('phone'))
        ->whereDoesntHave('comms', $eligibleComms)
        ->count();

    Http::fake([
        'oauth2.googleapis.com/*'      => Http::response(['access_token' => 'fake-access-token']),
        'datamanager.googleapis.com/*' => Http::response(['requestId' => 'req-1']),
    ]);

    $result = SyncCustomersToGoogleAds::make()->handle($this->shop);

    expect($result['uploaded'])->toBe($expectedUploaded)->toBeGreaterThan(0)
        ->and($result['removed'])->toBe($expectedRemoved)->toBeGreaterThan(0);

    Http::assertSent(function ($request) {
        if ($request->url() !== 'https://datamanager.googleapis.com/v1/audienceMembers:ingest') {
            return false;
        }

        $identifiers = collect($request['audienceMembers'])->flatMap(fn ($member) => $member['compositeData']['userData']['userIdentifiers']);

        return $identifiers->contains('emailAddress', hash('sha256', 'subscribed@example.com'))
            && !$identifiers->contains('emailAddress', hash('sha256', 'unsubscribed@example.com'));
    });

    Http::assertSent(function ($request) {
        if ($request->url() !== 'https://datamanager.googleapis.com/v1/audienceMembers:remove') {
            return false;
        }

        $identifiers = collect($request['audienceMembers'])->flatMap(fn ($member) => $member['compositeData']['userData']['userIdentifiers']);

        return $identifiers->contains('emailAddress', hash('sha256', 'unsubscribed@example.com'))
            && !$identifiers->contains('emailAddress', hash('sha256', 'subscribed@example.com'))
            && !array_key_exists('termsOfService', $request->data());
    });

    $this->shop->refresh();

    expect(Arr::get($this->shop->settings, 'google_ads.last_sync.uploaded'))->toBe($expectedUploaded)
        ->and(Arr::get($this->shop->settings, 'google_ads.last_sync.removed'))->toBe($expectedRemoved)
        ->and(Arr::get($this->shop->settings, 'google_ads.last_sync.at'))->not->toBeNull();
});

describe('EU VAT re-validation (HELP-2374)', function () {
    beforeEach(function () {
        $this->euCountry = Country::where('code', 'ES')->first();
        $this->euCustomer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    });

    $storeTaxNumber = function (string $number, array $extra = []) {
        return StoreTaxNumber::run($this->euCustomer, array_merge([
            'country_id' => $this->euCountry->id,
            'number'     => $number,
        ], $extra), false);
    };

    test('invalid EU tax number schedules three delayed re-checks', function () use ($storeTaxNumber) {
        Queue::fake();

        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        $taxNumber->update(['valid' => false, 'status' => TaxNumberStatusEnum::INVALID]);

        ValidateEuropeanTaxNumber::make()->scheduleRechecks($taxNumber);

        Queue::assertPushed(JobDecorator::class, 3);
    });

    test('valid EU tax number schedules no re-checks', function () use ($storeTaxNumber) {
        Queue::fake();

        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        $taxNumber->update(['valid' => true, 'status' => TaxNumberStatusEnum::VALID]);

        ValidateEuropeanTaxNumber::make()->scheduleRechecks($taxNumber);

        Queue::assertNothingPushed();
    });

    test('only INVALID_INPUT VIES faults mark a number invalid', function () {
        $action = ValidateEuropeanTaxNumber::make();

        expect($action->isMalformedNumberFault('INVALID_INPUT'))->toBeTrue()
            ->and($action->isMalformedNumberFault('MS_MAX_CONCURRENT_REQ'))->toBeFalse()
            ->and($action->isMalformedNumberFault('MS_UNAVAILABLE'))->toBeFalse()
            ->and($action->isMalformedNumberFault('SERVICE_UNAVAILABLE'))->toBeFalse();
    });

    test('implausible EU tax numbers are not re-checked', function () use ($storeTaxNumber) {
        $action = ValidateEuropeanTaxNumber::make();

        expect($action->isPlausibleEuropeanTaxNumber($storeTaxNumber->call($this, 'B12345678')))->toBeTrue()
            ->and($action->isPlausibleEuropeanTaxNumber($storeTaxNumber->call($this, 'ESB12345678')))->toBeTrue()
            ->and($action->isPlausibleEuropeanTaxNumber($storeTaxNumber->call($this, 'no idea')))->toBeFalse()
            ->and($action->isPlausibleEuropeanTaxNumber($storeTaxNumber->call($this, 'FR12345678901')))->toBeFalse()
            ->and($action->isPlausibleEuropeanTaxNumber($storeTaxNumber->call($this, 'ABCDEFGHI')))->toBeFalse()
            ->and($action->isPlausibleEuropeanTaxNumber($storeTaxNumber->call($this, '12345678901234')))->toBeFalse();
    });

    test('a delayed re-check turning valid re-rates the customer orders', function () use ($storeTaxNumber) {
        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        $taxNumber->update(['valid' => false, 'status' => TaxNumberStatusEnum::INVALID]);

        ResetCustomerOrdersTaxCategory::shouldRun()->once();

        $taxNumber->update(['valid' => true, 'status' => TaxNumberStatusEnum::VALID]);
    });

    test('repeated edits schedule only one round of re-checks per 48 hours', function () use ($storeTaxNumber) {
        Queue::fake();

        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        $taxNumber->update(['valid' => false, 'status' => TaxNumberStatusEnum::INVALID]);

        $action = ValidateEuropeanTaxNumber::make();
        $action->scheduleRechecks($taxNumber);
        $action->scheduleRechecks($taxNumber->refresh());
        $action->scheduleRechecks($taxNumber->refresh());

        Queue::assertPushed(JobDecorator::class, 3);

        $taxNumber->updateQuietly(['rechecks_scheduled_at' => now()->subHours(49)]);
        $action->scheduleRechecks($taxNumber->refresh());

        Queue::assertPushed(JobDecorator::class, 6);
    });

    test('a customer hammering the number gets the check deferred, not dropped', function () use ($storeTaxNumber) {
        Queue::fake();

        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        $action    = ValidateEuropeanTaxNumber::make();

        for ($i = 0; $i < ValidateEuropeanTaxNumber::MAX_CHECKS_PER_HOUR; $i++) {
            RateLimiter::hit($action->rateLimiterKey($taxNumber));
        }

        expect($action->isCustomerDriven())->toBeFalse();

        $customerDrivenAction = Mockery::mock(ValidateEuropeanTaxNumber::class)->makePartial();
        $customerDrivenAction->shouldReceive('isCustomerDriven')->andReturnTrue();
        $customerDrivenAction->handle($taxNumber);

        expect($taxNumber->refresh()->checked_at)->toBeNull();
        Queue::assertPushed(JobDecorator::class, 1);
    });

    test('a delayed re-check is skipped once the number is valid', function () use ($storeTaxNumber) {
        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        $taxNumber->update([
            'valid'           => true,
            'status'          => TaxNumberStatusEnum::VALID,
            'validation_type' => TaxNumberValidationTypeEnum::MANUAL,
            'checked_at'      => null,
        ]);

        ValidateEuropeanTaxNumber::make()->handle($taxNumber, null, false);

        expect($taxNumber->refresh()->valid)->toBeTrue()
            ->and($taxNumber->checked_at)->toBeNull();
    });

    test('the daily re-check also picks EU numbers VIES never answered for', function () use ($storeTaxNumber) {
        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        $taxNumber->update(['valid' => false, 'status' => TaxNumberStatusEnum::UNKNOWN, 'checked_at' => null]);

        $matching = TaxNumber::where('type', TaxNumberTypeEnum::EU_VAT)
            ->whereIn('status', [TaxNumberStatusEnum::INVALID, TaxNumberStatusEnum::UNKNOWN])
            ->where('country_code', 'ES')
            ->count();

        expect($matching)->toBeGreaterThan(0);

        $this->artisan('repair:eu-tax-numbers --country=ES --dry-run')
            ->expectsOutputToContain($matching.' invalid or unchecked EU VAT numbers match')
            ->assertSuccessful();
    });

    test('the re-check can be limited to numbers typed with separators (PRE-167)', function () use ($storeTaxNumber) {
        $storeTaxNumber->call($this, 'B.123.456.78')->update(['valid' => false, 'status' => TaxNumberStatusEnum::INVALID]);
        $storeTaxNumber->call($this, 'B12345678')->update(['valid' => false, 'status' => TaxNumberStatusEnum::INVALID]);

        $matching = TaxNumber::where('type', TaxNumberTypeEnum::EU_VAT)
            ->whereIn('status', [TaxNumberStatusEnum::INVALID, TaxNumberStatusEnum::UNKNOWN])
            ->where('country_code', 'ES')
            ->where('number', '~', '[^A-Za-z0-9]')
            ->count();

        expect($matching)->toBeGreaterThan(0)
            ->and(TaxNumber::where('type', TaxNumberTypeEnum::EU_VAT)->where('country_code', 'ES')->whereIn('status', [TaxNumberStatusEnum::INVALID, TaxNumberStatusEnum::UNKNOWN])->count())->toBeGreaterThan($matching);

        $this->artisan('repair:eu-tax-numbers --country=ES --with-separators --dry-run')
            ->expectsOutputToContain($matching.' invalid or unchecked EU VAT numbers match')
            ->assertSuccessful();
    });

    test('the daily re-check keeps going after a VIES fault', function () use ($storeTaxNumber) {
        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        $taxNumber->update(['valid' => false, 'status' => TaxNumberStatusEnum::UNKNOWN, 'checked_at' => null, 'external_service_failed_at' => null]);

        $viesClient = new class () extends SoapClient {
            public function __construct()
            {
            }

            public function checkVat(array $request): never
            {
                throw new SoapFault('Server', 'MS_MAX_CONCURRENT_REQ');
            }
        };

        $action = new class ($viesClient) extends ValidateEuropeanTaxNumber {
            public function __construct(private readonly SoapClient $viesClient)
            {
                parent::__construct();
            }

            protected function getClient(): SoapClient
            {
                return $this->viesClient;
            }
        };
        Artisan::all();
        app()->instance(ValidateEuropeanTaxNumber::class, $action);

        $this->artisan('repair:eu-tax-numbers --country=ES --limit=1 --sleep=0')
            ->expectsOutputToContain('checked 1, recovered 0, VIES faults 1')
            ->assertSuccessful();

        app()->forgetInstance(ValidateEuropeanTaxNumber::class);
    });

    test('dots, dashes and spaces are stripped before the VIES check (PRE-166)', function () use ($storeTaxNumber) {
        $taxNumber = $storeTaxNumber->call($this, 'ES B.123-456 78');

        $viesClient = new class () extends SoapClient {
            public array $requests = [];

            public function __construct()
            {
            }

            public function checkVat(array $request): object
            {
                $this->requests[] = $request;

                return (object)['valid' => true, 'name' => 'Test', 'address' => 'Somewhere'];
            }
        };

        $action = new class ($viesClient) extends ValidateEuropeanTaxNumber {
            public function __construct(private readonly SoapClient $viesClient)
            {
                parent::__construct();
            }

            protected function getClient(): SoapClient
            {
                return $this->viesClient;
            }
        };

        $action->handle($taxNumber, null, false);

        expect($viesClient->requests)->toBe([['countryCode' => 'ES', 'vatNumber' => 'B12345678']])
            ->and($taxNumber->refresh()->valid)->toBeTrue();
    });

    $fakeVies = function (bool $valid): ValidateEuropeanTaxNumber {
        $viesClient = new class ($valid) extends SoapClient {
            public array $requests = [];

            public function __construct(private readonly bool $valid)
            {
            }

            public function checkVat(array $request): object
            {
                $this->requests[] = $request;

                return (object)['valid' => $this->valid, 'name' => 'NOETIS  Családi Kft', 'address' => 'Budapest'];
            }
        };

        $action = new class ($viesClient) extends ValidateEuropeanTaxNumber {
            public function __construct(public readonly SoapClient $viesClient)
            {
                parent::__construct();
            }

            protected function getClient(): SoapClient
            {
                return $this->viesClient;
            }
        };
        app()->instance(ValidateEuropeanTaxNumber::class, $action);

        return $action;
    };

    test('a Hungarian adószám is looked up in VIES as HU and its first 8 digits, only to offer it (PRE-223)', function () use ($fakeVies) {
        \Illuminate\Support\Facades\Cache::forget('adoszam-eu-vat-number:25338357');
        $action = $fakeVies(true);

        expect(\App\Actions\Helpers\TaxNumber\GetEuVatNumberFromAdoszam::run('HU 25338357-2-42'))->toBe(['vat_number' => 'HU25338357', 'name' => 'NOETIS Családi Kft'])
            ->and(\App\Actions\Helpers\TaxNumber\GetEuVatNumberFromAdoszam::run('HU25338357'))->toBe(['vat_number' => null, 'name' => null])
            ->and($action->viesClient->requests)->toBe([['countryCode' => 'HU', 'vatNumber' => '25338357']]);

        $fakeVies(false);
        expect(\App\Actions\Helpers\TaxNumber\GetEuVatNumberFromAdoszam::run('12345678111'))->toBe(['vat_number' => null, 'name' => null])
            ->and(\App\Actions\Helpers\TaxNumber\GetEuVatNumberFromAdoszam::run('25338357-2-42'))->toBe(['vat_number' => 'HU25338357', 'name' => 'NOETIS Családi Kft']);

        app()->forgetInstance(ValidateEuropeanTaxNumber::class);
    });

    test('a customer who accepts the EU VAT number of its adószám keeps the adószám as its second number (PRE-223)', function () use ($fakeVies, $storeTaxNumber) {
        $storeTaxNumber->call($this, 'HU 25338357-2-42', ['country_id' => Country::where('code', 'HU')->value('id')])->update(['valid' => false]);
        expect(\App\Actions\CRM\Customer\CompanyIdLabels::invalidAdoszamOf($this->euCustomer->refresh()))->toBe('25338357-2-42');

        $fakeVies(true);

        UpdateCustomer::make()->action($this->euCustomer, [
            'tax_number' => ['number' => 'HU25338357', 'country_id' => Country::where('code', 'HU')->value('id'), 'adoszam' => '25338357-2-42'],
        ]);
        $customer = $this->euCustomer->refresh();

        expect($customer->taxNumber->number)->toBe('HU25338357')
            ->and($customer->taxNumber->valid)->toBeTrue()
            ->and($customer->identity_document_number_alt)->toBe('25338357-2-42')
            ->and(\App\Actions\CRM\Customer\CompanyIdLabels::invalidAdoszamOf($customer))->toBeNull();

        UpdateCustomer::make()->action($customer, [
            'tax_number' => ['number' => 'HU25338357', 'country_id' => Country::where('code', 'HU')->value('id'), 'adoszam' => '11111111-2-42'],
        ]);
        expect($customer->refresh()->identity_document_number_alt)->toBe('25338357-2-42');

        $customer->update(['identity_document_number_alt' => null]);
        UpdateCustomer::make()->action($customer, [
            'tax_number' => ['number' => 'HU25338357', 'country_id' => Country::where('code', 'HU')->value('id'), 'adoszam' => '11111111-2-42'],
        ]);
        expect($customer->refresh()->identity_document_number_alt)->toBeNull();

        app()->forgetInstance(ValidateEuropeanTaxNumber::class);
    });

    test('the basket offers the EU VAT number of an adószám only when it would make that basket VAT free (PRE-223)', function () use ($storeTaxNumber) {
        $labels            = \App\Actions\CRM\Customer\CompanyIdLabels::class;
        $hungary           = Country::where('code', 'HU')->first();
        $originalCountryId = $this->organisation->country_id;
        $this->euCustomer->address->update(['country_id' => $hungary->id, 'country_code' => 'HU']);
        $taxNumber = $storeTaxNumber->call($this, 'HU 25338357-2-42', ['country_id' => $hungary->id]);
        $taxNumber->update(['valid' => false, 'status' => TaxNumberStatusEnum::INVALID]);

        try {
            $this->organisation->update(['country_id' => Country::where('code', 'SK')->value('id')]);
            $customer = $this->euCustomer->refresh();
            $order    = StoreOrder::make()->action($customer, []);
            expect($labels::basketEuVatOffer($customer, $order->refresh()))->toBe(['adoszam' => '25338357-2-42'])
                ->and($labels::basketEuVatOffer($customer, null))->toBeNull();

            $this->organisation->update(['country_id' => Country::where('code', 'GB')->value('id')]);
            $order = StoreOrder::make()->action($customer->refresh(), []);
            expect($labels::basketEuVatOffer($customer, $order->refresh()))->toBeNull();

            $taxNumber->update(['number' => 'HU25338357', 'status' => TaxNumberStatusEnum::UNKNOWN]);
            $customer->update(['identity_document_number_alt' => '25338357-2-42']);
            expect($labels::basketEuVatOffer($customer->refresh(), null))->toBe(['checking' => true]);
        } finally {
            $this->organisation->update(['country_id' => $originalCountryId]);
        }
    });

    test('a delayed re-check does not schedule further re-checks', function () use ($storeTaxNumber) {
        Queue::fake();

        $taxNumber = $storeTaxNumber->call($this, 'B12345678');
        ValidateEuropeanTaxNumber::make()->handle($taxNumber, null, false);

        Queue::assertNothingPushed();
    });
});

test('store customer from shopify payload', function () {
    $customer = StoreCustomerFromShopify::make()->handle($this->shop, [
        'id'             => 'gid://shopify/Customer/987654321',
        'email'          => 'shopify-customer@example.com',
        'firstName'      => 'Sho',
        'lastName'       => 'Pify',
        'phone'          => '+15551234567',
        'defaultAddress' => [
            'address1'      => '1 Test St',
            'city'          => 'Testville',
            'zip'           => '12345',
            'provinceCode'  => 'CA',
            'countryCodeV2' => 'US',
            'company'       => 'Acme',
        ],
    ]);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->external_id)->toBe('987654321')
        ->and($customer->contact_name)->toBe('Sho Pify')
        ->and($customer->company_name)->toBe('Acme')
        ->and($customer->email)->toBe('shopify-customer@example.com')
        ->and($customer->address->locality)->toBe('Testville');

    return $customer;
});

test('store customer from shopify dedups on external id', function (Customer $customer) {
    $again = StoreCustomerFromShopify::make()->handle($this->shop, [
        'id'    => 'gid://shopify/Customer/987654321',
        'email' => 'other-email@example.com',
    ]);

    expect($again->id)->toBe($customer->id)
        ->and(
            Customer::where('shop_id', $this->shop->id)->where('external_id', '987654321')->count()
        )->toBe(1);
})->depends('store customer from shopify payload');

test('web registration files the tax number under the contact address country, not the browser guess', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    $italy = Country::where('code', 'IT')->first();

    auth()->logout();
    post(route('retina.register_from_standalone.store'), [
        'contact_name'    => 'Ylenia Test',
        'company_name'    => 'Arcana Test',
        'email'           => 'registration-tax@example.com',
        'password'        => 'password',
        'is_opt_in'                     => true,
        'is_whatsapp_newsletter_opt_in' => false,
        'contact_address'               => array_merge(Address::factory()->definition(), ['country_id' => $italy->id, 'country_code' => 'IT']),
        'tax_number'      => ['number' => '04851400400'],
    ])->assertSessionHasNoErrors();

    $customer = Customer::where('email', 'registration-tax@example.com')->firstOrFail();
    expect($customer->taxNumber->country_code)->toBe('IT')
        ->and($customer->taxNumber->number)->toBe('04851400400');
});

test('a Slovak business registering in a shop of a Slovak company must give its DIČ, which becomes its Peppol ID', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    $slovakia          = Country::where('code', 'SK')->first();
    $organisation      = $this->website->shop->organisation;
    $originalCountryId = $organisation->country_id;
    $organisation->update(['country_id' => $slovakia->id]);
    $registration = fn (array $data) => array_merge([
        'contact_name'                  => 'Slovak Test',
        'company_name'                  => 'Test s.r.o.',
        'password'                      => 'password',
        'is_opt_in'                     => true,
        'is_whatsapp_newsletter_opt_in' => false,
        'contact_address'               => array_merge(Address::factory()->definition(), ['country_id' => $slovakia->id, 'country_code' => 'SK']),
    ], $data);

    try {
        auth()->logout();
        post(route('retina.register_from_standalone.store'), $registration(['email' => 'registration-dic-missing@example.com']))
            ->assertSessionHasErrors('dic');
        post(route('retina.register_from_standalone.store'), $registration(['email' => 'registration-dic-typo@example.com', 'dic' => '2021344161']))
            ->assertSessionHasErrors('dic');
        post(route('retina.register_from_standalone.store'), $registration(['email' => 'registration-dic-letters@example.com', 'dic' => 'abc']))
            ->assertSessionHasErrors('dic');
        post(route('retina.register_from_standalone.store'), $registration(['email' => 'registration-ico-typo@example.com', 'dic' => '2021344160', 'identity_document_number' => '12AB']))
            ->assertSessionHasErrors('identity_document_number');
        post(route('retina.register_from_standalone.store'), $registration(['email' => 'registration-dic@example.com', 'dic' => '2021 344 160', 'identity_document_number' => '54 018 579']))
            ->assertSessionHasNoErrors();

        expect(Customer::where('email', 'registration-dic-missing@example.com')->exists())->toBeFalse()
            ->and(Customer::where('email', 'registration-dic@example.com')->firstOrFail()->peppol_id)->toBe('0245:2021344160')
            ->and(Customer::where('email', 'registration-dic@example.com')->firstOrFail()->identity_document_number)->toBe('54018579');

        auth('retina')->logout();
        post(route('retina.register_from_standalone.store'), $registration(['email' => 'registration-dic-person@example.com', 'company_name' => '']))
            ->assertSessionHasNoErrors();
        expect(Customer::where('email', 'registration-dic-person@example.com')->firstOrFail()->peppol_id)->toBeNull();

        auth('retina')->logout();
        post(route('retina.register_from_standalone.store'), $registration(['email' => 'registration-dic-from-vat@example.com', 'tax_number' => ['number' => 'SK2021965990', 'country_code' => 'SK']]))
            ->assertSessionHasNoErrors();
        expect(Customer::where('email', 'registration-dic-from-vat@example.com')->firstOrFail()->peppol_id)->toBe('0245:2021965990');

        auth('retina')->logout();
        $czechia = Country::where('code', 'CZ')->first();
        post(route('retina.register_from_standalone.store'), $registration([
            'email'           => 'registration-dic-hidden@example.com',
            'dic'             => '1234567890',
            'contact_address' => array_merge(Address::factory()->definition(), ['country_id' => $czechia->id, 'country_code' => 'CZ']),
        ]))->assertSessionHasNoErrors();
        expect(Customer::where('email', 'registration-dic-hidden@example.com')->firstOrFail()->peppol_id)->toBeNull();
    } finally {
        $organisation->update(['country_id' => $originalCountryId]);
    }
});

test('web registration rejects a bare dial code when the shop requires a phone number', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    $originalSettings = $this->shop->settings;
    $this->shop->update(['settings' => data_set($originalSettings, 'registration.require_phone_number', true)]);

    try {
        auth()->logout();
        post(route('retina.register_from_standalone.store'), [
            'contact_name'                  => 'Dial Code Only',
            'email'                         => 'registration-dial-code@example.com',
            'password'                      => 'password',
            'phone'                         => '+46',
            'is_opt_in'                     => true,
            'is_whatsapp_newsletter_opt_in' => false,
            'contact_address'               => Address::factory()->definition(),
        ])->assertSessionHasErrors('phone');

        expect(Customer::where('email', 'registration-dial-code@example.com')->exists())->toBeFalse();
    } finally {
        $this->shop->update(['settings' => $originalSettings]);
    }
});

test('a customer registering on the website is not told a new user was added to their account', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    Queue::fake();

    auth()->logout();
    post(route('retina.register_from_standalone.store'), [
        'contact_name'                  => 'Only Me',
        'email'                         => 'registration-only-me@example.com',
        'phone'                         => '+447700900123',
        'password'                      => 'password',
        'is_opt_in'                     => false,
        'is_whatsapp_newsletter_opt_in' => false,
        'contact_address'               => Address::factory()->definition(),
    ])->assertSessionHasNoErrors();

    expect(Customer::where('email', 'registration-only-me@example.com')->firstOrFail()->webUsers()->sole()->is_root)->toBeTrue();
    SendWebUserRegistrationEmail::assertNotPushed();
});

test('signing up with google keeps the token out of every address', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    Queue::fake();
    Http::preventStrayRequests();
    Config::set('services.google.client_id', 'shop-client-id');
    Http::fake([
        'oauth2.googleapis.com/tokeninfo'       => Http::response(['aud' => 'shop-client-id', 'email_verified' => 'true']),
        'www.googleapis.com/oauth2/v2/userinfo' => Http::response(['id' => '819', 'email' => 'google-sign-up@example.com', 'name' => 'Google Person']),
    ]);
    auth()->logout();

    $oldAddress = '/app/register-from-google?google_access_token=test-token';
    get($oldAddress)->assertRedirect(route('retina.register_from_google'));
    get(route('retina.register_from_google'))->assertRedirect(route('retina.register'));
    Http::assertNothingSent();
    session()->flush();

    $signIn = $this->postJson(route('retina.login_google'), ['google_access_token' => 'test-token'])
        ->assertOk()
        ->assertExactJson(['logged_in' => false, 'google_user' => ['id' => '819', 'email' => 'google-sign-up@example.com', 'name' => 'Google Person']]);
    Http::assertSentCount(2);
    expect(Http::recorded(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token') && !str_contains($request->url(), 'test-token')))->toHaveCount(2);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/tokeninfo') && $request->isForm() && $request->body() === '');
    expect($signIn->getContent().json_encode(session()->all()))->not->toContain('test-token');

    foreach (range(1, 2) as $visit) {
        $page = get(route('retina.register_from_google'))->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('Auth/RegistrationWithGoogle', false)
                ->where('googleData.email', 'google-sign-up@example.com')
                ->where('googleData.name', 'Google Person')
                ->etc()
        );
        expect($page->getContent())->not->toContain('test-token');
    }

    get($oldAddress)->assertRedirect(route('retina.register_from_google'));
    Http::assertSentCount(2);

    post(route('retina.register_from_google.store'), [
        'contact_name'                  => 'Google Person',
        'email'                         => 'google-sign-up@example.com',
        'phone'                         => '+447700900123',
        'is_opt_in'                     => false,
        'is_whatsapp_newsletter_opt_in' => false,
        'contact_address'               => Address::factory()->definition(),
    ])->assertSessionHasNoErrors()->assertSessionMissing(GoogleLoginRetina::REGISTRATION_SESSION_KEY);

    expect(Customer::where('email', 'google-sign-up@example.com')->firstOrFail()->webUsers()->sole()->is_root)->toBeTrue();
});

test('the old shopify sign-in address signs nobody in', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website)
        ->shouldReceive('parseDomain')->andReturn($this->website->domain);
    $webUser = StoreWebUser::make()->action(customerWithoutLogin($this->website), ['username' => 'shopify-'.Str::lower(Str::random(8)), 'is_root' => true, 'password' => 'password'], sendRegistrationEmail: false);
    $key     = Str::random(32);
    ShopifyUser::create(['name' => Str::lower($key).'.myshopify.com', 'password' => $key, 'customer_id' => $webUser->customer_id, 'group_id' => $webUser->group_id, 'organisation_id' => $webUser->organisation_id]);
    auth()->logout();

    get('/app/auth-shopify?shopify='.base64_encode($key));
    expect(auth('retina')->check())->toBeFalse();
});

test('a google answer that is refused or has no email signs nobody in', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    Http::preventStrayRequests();
    Config::set('services.google.client_id', 'shop-client-id');
    Http::fake([
        'oauth2.googleapis.com/tokeninfo'       => Http::response(['aud' => 'shop-client-id', 'email_verified' => 'true']),
        'www.googleapis.com/oauth2/v2/userinfo' => Http::sequence()->push(['id' => '819', 'name' => 'No Email'])->push(['error' => 'invalid'], 401),
    ]);
    $withoutEmail = StoreWebUser::make()->action(customerWithoutLogin($this->website), ['username' => 'no-email-'.Str::lower(Str::random(8)), 'is_root' => true, 'password' => 'password'], sendRegistrationEmail: false);
    $withoutEmail->updateQuietly(['email' => null]);
    auth()->logout();

    foreach (range(1, 2) as $attempt) {
        $this->postJson(route('retina.login_google'), ['google_access_token' => 'test-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('google_access_token');
    }
    expect(auth('retina')->check())->toBeFalse()
        ->and(session()->has(GoogleLoginRetina::REGISTRATION_SESSION_KEY))->toBeFalse();
});

test('google signs in an existing login only when the sign-in is complete', function (?string $clientId, array $tokenInfo, int $status, bool $signsIn) {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    Queue::fake();
    Http::preventStrayRequests();
    Config::set('services.google.client_id', $clientId);
    $email   = 'google-'.Str::lower(Str::random(8)).'@example.com';
    $webUser = StoreWebUser::make()->action(customerWithoutLogin($this->website), ['username' => $email, 'email' => $email, 'is_root' => true, 'password' => 'password'], sendRegistrationEmail: false);
    Http::fake([
        'oauth2.googleapis.com/tokeninfo'       => Http::response($tokenInfo, $status),
        'www.googleapis.com/oauth2/v2/userinfo' => Http::response(['id' => '820', 'email' => $email, 'name' => 'Google Person']),
    ]);
    auth()->logout();

    $response = $this->postJson(route('retina.login_google'), ['google_access_token' => 'test-token']);

    if ($signsIn) {
        $response->assertOk()->assertExactJson(['logged_in' => true]);
        expect(auth('retina')->id())->toBe($webUser->id)
            ->and($webUser->refresh()->google_id)->toBe('820');

        return;
    }

    $response->assertUnprocessable()->assertJsonValidationErrors('google_access_token');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'userinfo'));
    expect(auth('retina')->check())->toBeFalse()
        ->and($webUser->refresh()->google_id)->toBeNull()
        ->and(session()->has(GoogleLoginRetina::REGISTRATION_SESSION_KEY))->toBeFalse();
})->with([
    'complete'               => ['shop-client-id', ['aud' => 'shop-client-id', 'email_verified' => 'true'], 200, true],
    'other audience'         => ['shop-client-id', ['aud' => 'other-client-id', 'email_verified' => 'true'], 200, false],
    'no audience'            => ['shop-client-id', ['email_verified' => 'true'], 200, false],
    'email not verified'     => ['shop-client-id', ['aud' => 'shop-client-id', 'email_verified' => 'false'], 200, false],
    'verification not given' => ['shop-client-id', ['aud' => 'shop-client-id'], 200, false],
    'verified as a boolean'  => ['shop-client-id', ['aud' => 'shop-client-id', 'email_verified' => true], 200, true],
    'refused by google'      => ['shop-client-id', ['error' => 'invalid_token'], 400, false],
    'shop without client id' => [null, ['email_verified' => 'true'], 200, false],
]);

test('google sign in only uses the person google answers with', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    Queue::fake();
    Http::preventStrayRequests();
    Config::set('services.google.client_id', 'shop-client-id');
    $email   = 'google-'.Str::lower(Str::random(8)).'@example.com';
    $webUser = StoreWebUser::make()->action(customerWithoutLogin($this->website), ['username' => $email, 'email' => $email, 'is_root' => true, 'password' => 'password'], sendRegistrationEmail: false);
    Http::fake([
        'oauth2.googleapis.com/tokeninfo'       => fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token')
            ? Http::response(['aud' => 'shop-client-id', 'email_verified' => 'true'])
            : Http::response(['error' => 'invalid_token'], 400),
        'www.googleapis.com/oauth2/v2/userinfo' => Http::response(['id' => '821', 'email' => 'someone-new@example.com', 'name' => 'Someone New']),
    ]);
    auth()->logout();
    $posted = ['id' => '822', 'email' => $email, 'name' => 'Posted Person'];

    foreach (['0', '', null, ['test-token']] as $token) {
        $this->postJson(route('retina.login_google'), ['google_access_token' => $token, 'google_user' => $posted])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('google_access_token');
    }
    expect(session()->has(GoogleLoginRetina::REGISTRATION_SESSION_KEY))->toBeFalse();

    $this->postJson(route('retina.login_google'), ['google_access_token' => 'test-token', 'google_user' => $posted])
        ->assertOk()
        ->assertExactJson(['logged_in' => false, 'google_user' => ['id' => '821', 'email' => 'someone-new@example.com', 'name' => 'Someone New']]);
    expect(auth('retina')->check())->toBeFalse()
        ->and($webUser->refresh()->google_id)->toBeNull();
});

test('error reports never carry the google token', function (string $setting, Closure $makeEvent) {
    $event = $makeEvent();
    $event->setRequest([
        'url'          => 'https://shop.test/app/register-from-google?google_access_token=test-token&ref=5',
        'query_string' => 'google_access_token=test-token&ref=5',
        'data'         => ['google_access_token' => 'test-token', 'tiktok_code' => 'kept'],
    ]);

    expect(call_user_func(config($setting), $event)->getRequest())->toBe([
        'url'          => 'https://shop.test/app/register-from-google?google_access_token=***&ref=5',
        'query_string' => 'google_access_token=***&ref=5',
        'data'         => ['tiktok_code' => 'kept'],
    ]);
})->with([
    'errors' => ['sentry.before_send', fn () => \Sentry\Event::createEvent()],
    'traces' => ['sentry.before_send_transaction', fn () => \Sentry\Event::createTransaction()],
]);

function customerWithoutLogin(Website $website): Customer
{
    $customer = StoreCustomer::make()->action($website->shop, array_merge(Customer::factory()->definition(), [
        'email' => 'claim-'.Str::lower(Str::random(8)).'@example.com',
    ]));
    $customer->update(['status' => CustomerStatusEnum::APPROVED]);

    return $customer->refresh();
}

test('asking for a reset link claims the account of a customer that never had a login', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    SendResetPasswordEmail::mock()->shouldReceive('handle')->once();
    $customer = customerWithoutLogin($this->website);

    auth()->logout();
    post(route('retina.reset-password.send'), ['email' => Str::upper($customer->email)])->assertSessionHasNoErrors();

    $webUser = $customer->webUsers()->sole();
    expect($webUser->website_id)->toBe($this->website->id)
        ->and($webUser->username)->toBe($customer->email)
        ->and($webUser->email)->toBe($customer->email)
        ->and($webUser->is_root)->toBeTrue()
        ->and($webUser->password)->toBeNull();
});

test('a customer whose login was deleted is not given a new one by a reset request', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    SendResetPasswordEmail::mock()->shouldNotReceive('handle');
    $customer = customerWithoutLogin($this->website);
    $webUser  = StoreWebUser::make()->action($customer, ['username' => $customer->email, 'email' => $customer->email, 'is_root' => true], sendRegistrationEmail: false);
    $webUser->delete();

    auth()->logout();
    post(route('retina.reset-password.send'), ['email' => $customer->email])->assertSessionHasNoErrors();

    expect($customer->webUsers()->withTrashed()->count())->toBe(1);
});

test('reset link requests are limited per email and registration per ip', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    SendResetPasswordEmail::mock()->shouldNotReceive('handle');
    $email = 'nobody-'.Str::lower(Str::random(8)).'@example.com';

    auth()->logout();
    foreach (range(1, 5) as $attempt) {
        post(route('retina.reset-password.send'), ['email' => $email])->assertSessionHasNoErrors();
    }
    post(route('retina.reset-password.send'), ['email' => Str::upper($email)])->assertStatus(429);

    $routes = app('router')->getRoutes();
    expect($routes->getByName('retina.register_from_standalone.store')->gatherMiddleware())->toContain('throttle:retina-register')
        ->and($routes->getByName('retina.register_from_google.store')->gatherMiddleware())->toContain('throttle:retina-register');
});

test('registering with the email of an existing customer points to the reset link', function () {
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    DetectWebsiteFromDomain::mock()->shouldReceive('handle')->andReturn($this->website);
    $customer = customerWithoutLogin($this->website);

    auth()->logout();
    post(route('retina.register_from_standalone.store'), [
        'contact_name'                  => 'Already A Customer',
        'email'                         => $customer->email,
        'password'                      => 'password',
        'is_opt_in'                     => true,
        'is_whatsapp_newsletter_opt_in' => false,
        'contact_address'               => Address::factory()->definition(),
    ])->assertSessionHasErrors(['email' => __('This email already has an account with us. Use "Forgot password" to set a password and log in.')]);
});

test('a picked tax number country wins over the customer address country', function () {
    $customer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), [
        'contact_address' => array_merge(Address::factory()->definition(), ['country_id' => Country::where('code', 'IT')->first()->id, 'country_code' => 'IT']),
    ]));

    patch(route('grp.models.customer.update', [$customer->id]), [
        'tax_number' => ['number' => 'FR12345678901', 'country_code' => 'FR'],
    ])->assertStatus(302);

    expect($customer->refresh()->taxNumber->country_code)->toBe('FR');
});

test('posting a tax number with no country and no address country is rejected', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $customer->address->update(['country_id' => null, 'country_code' => null]);

    patch(route('grp.models.customer.update', [$customer->id]), [
        'tax_number' => ['number' => '04851400400'],
    ])->assertSessionHasErrors('tax_number');

    expect($customer->refresh()->taxNumber)->toBeNull();
});

test('repair moves never-validated australian tax numbers to the customer country', function () {
    $italy    = Country::where('code', 'IT')->first();
    $customer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), [
        'contact_address' => array_merge(Address::factory()->definition(), ['country_id' => $italy->id, 'country_code' => 'IT']),
    ]));
    StoreTaxNumber::run($customer, ['number' => '04851400400', 'country_id' => Country::where('code', 'AU')->first()->id], false);
    expect($customer->refresh()->taxNumber->country_code)->toBe('AU');

    $repair = RepairTaxNumbersGuessedAsAustralia::make();
    $row    = $repair->query()->where('tax_numbers.owner_id', $customer->id)->first();
    $repair->handle($row, $row->address_country_id);

    expect($customer->refresh()->taxNumber->country_code)->toBe('IT')
        ->and($customer->taxNumber->status)->not->toBe(TaxNumberStatusEnum::UNKNOWN)
        ->and($repair->query()->where('tax_numbers.owner_id', $customer->id)->exists())->toBeFalse();
});

test('a shop has one partner customer per organisation', function () {
    DB::beginTransaction();
    $partnerCustomers = [
        StoreCustomer::make()->action($this->shop, Customer::factory()->definition())->id,
        StoreCustomer::make()->action($this->shop, Customer::factory()->definition())->id,
    ];
    DB::table('customers')->where('id', $partnerCustomers[0])->update(['as_organisation_id' => $this->organisation->id]);

    expect(fn () => DB::table('customers')->where('id', $partnerCustomers[1])->update(['as_organisation_id' => $this->organisation->id]))
        ->toThrow(UniqueConstraintViolationException::class);

    DB::rollBack();
});

describe('anonymise customer (GDPR erasure)', function () {
    beforeEach(function () {
        $this->erasureEmail    = 'jane.'.uniqid().'@example.com';
        $this->erasureUsername = 'jane-'.uniqid();
        $this->erasureCustomer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), [
            'contact_name' => 'Jane Erasure',
            'email'        => $this->erasureEmail,
            'phone'        => '+441234567890',
        ]));
        $this->erasureWebUser = StoreWebUser::make()->action($this->erasureCustomer, [
            'email'    => $this->erasureEmail,
            'username' => $this->erasureUsername,
            'password' => 'password',
        ]);
        $this->erasureOrder   = StoreOrder::make()->action($this->erasureCustomer, []);
        $this->erasureInvoice = StoreInvoice::make()->action($this->erasureCustomer, Invoice::factory()->definition());
        $this->erasureInvoice->update(['pay_status' => InvoicePayStatusEnum::PAID, 'payment_amount' => $this->erasureInvoice->total_amount]);
        $this->erasureAddressId = $this->erasureCustomer->address_id;

        $this->emailedTo = [];
        SendAccountErasedEmail::mock()->shouldReceive('handle')->andReturnUsing(function (Customer $customer) {
            $this->emailedTo[] = $customer->email;

            return null;
        });

        $this->erasureCustomer = AnonymiseCustomer::make()->action($this->erasureCustomer, 'Erasure request by email', false);
        $this->erasureCustomer->refresh();
    });

    test('personal fields are erased and the customer is soft deleted', function () {
        $customer = $this->erasureCustomer;

        expect($customer->trashed())->toBeTrue()
            ->and($customer->name)->toBe('Anonymised '.$customer->reference)
            ->and($customer->contact_name)->toBeNull()
            ->and($customer->company_name)->toBeNull()
            ->and($customer->email)->toBeNull()
            ->and($customer->phone)->toBeNull()
            ->and($customer->identity_document_number)->toBeNull()
            ->and($customer->contact_website)->toBeNull()
            ->and($customer->address_id)->toBeNull()
            ->and($customer->addresses()->count())->toBe(0)
            ->and($customer->searchable_text)->not->toContain('jane')
            ->and($customer->reference)->not->toBeNull()
            ->and($customer->shop_id)->toBe($this->shop->id)
            ->and(Arr::get($customer->data, 'deleted.cause'))->toBe('anonymised');

        $address = \App\Models\Helpers\Address::find($this->erasureAddressId);
        expect($address->address_line_1)->toBeNull()
            ->and($address->postal_code)->toBeNull()
            ->and($address->country_id)->not->toBeNull();
    });

    test('invoices and orders stay linked and untouched', function () {
        $invoice = Invoice::find($this->erasureInvoice->id);
        $order   = Order::find($this->erasureOrder->id);

        expect($invoice->customer_id)->toBe($this->erasureCustomer->id)
            ->and($invoice->total_amount)->toBe($this->erasureInvoice->total_amount)
            ->and($invoice->deleted_at)->toBeNull()
            ->and($order->customer_id)->toBe($this->erasureCustomer->id)
            ->and($order->deleted_at)->toBeNull()
            ->and($this->erasureCustomer->invoices()->count())->toBe(1);
    });

    test('web user is anonymised, soft deleted and can not log in', function () {
        $webUser = WebUser::withTrashed()->find($this->erasureWebUser->id);

        expect($webUser->trashed())->toBeTrue()
            ->and($webUser->username)->toBe('gdpr-'.$webUser->id)
            ->and($webUser->email)->toBe('anonymised-'.$webUser->id.'@example.invalid')
            ->and($webUser->contact_name)->toBeNull()
            ->and($webUser->password)->toBeNull()
            ->and(Auth::guard('retina')->attempt(['username' => $this->erasureUsername, 'password' => 'password']))->toBeFalse()
            ->and(Auth::guard('retina')->attempt(['username' => $webUser->username, 'password' => 'password']))->toBeFalse();
    });

    test('the old email and username can register again', function () {
        $customer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), [
            'contact_name' => 'Jane Again',
            'email'        => $this->erasureEmail,
        ]));
        $webUser  = StoreWebUser::make()->action($customer, [
            'email'    => $this->erasureEmail,
            'username' => $this->erasureUsername,
            'password' => 'password',
        ]);

        expect($customer->email)->toBe($this->erasureEmail)
            ->and($webUser->username)->toBe($this->erasureUsername);
    });

    test('audit records who, when and why without the erased values', function () {
        $audit = Audit::where('auditable_type', 'Customer')
            ->where('auditable_id', $this->erasureCustomer->id)
            ->where('event', AnonymiseCustomer::AUDIT_EVENT)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->new_values['reason'])->toBe('Erasure request by email')
            ->and(json_encode($audit->old_values).json_encode($audit->new_values))->not->toContain('jane');

        $leakedAudits = Audit::where('auditable_type', 'Customer')
            ->where('auditable_id', $this->erasureCustomer->id)
            ->get()
            ->filter(fn (Audit $audit) => str_contains(json_encode($audit->old_values).json_encode($audit->new_values), 'jane'));
        expect($leakedAudits)->toBeEmpty();
    });

    test('customer is no longer found by search', function () {
        Config::set('scout.driver', 'collection');

        expect(Customer::search($this->erasureEmail)->get())->toBeEmpty()
            ->and(Customer::search('Jane Erasure')->get())->toBeEmpty();
    });

    describe('chats', function () {
        beforeEach(function () {
            $this->chatCustomer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['email' => 'chat.'.uniqid().'@example.com']));
            $this->chatWebUser  = StoreWebUser::make()->action($this->chatCustomer, ['email' => $this->chatCustomer->email, 'username' => 'chat-'.uniqid(), 'password' => 'password']);

            $this->storeChat = fn (array $attributes = []) => ChatSession::create(array_merge([
                'ulid'        => (string) Str::ulid(),
                'status'      => ChatSessionStatusEnum::CLOSED,
                'shop_id'     => $this->shop->id,
                'web_user_id' => $this->chatWebUser->id,
            ], $attributes));
            $this->storeChatMessage = fn (ChatSession $chatSession, string $senderType, array $attributes = []) => ChatMessage::create(array_merge([
                'chat_session_id' => $chatSession->id,
                'message_type'    => ChatMessageTypeEnum::TEXT,
                'sender_type'     => $senderType,
                'message_text'    => 'My secret address',
                'html_body'       => '<p>My secret address</p>',
            ], $attributes));

            $this->whatsappChannel = MetaChannel::firstOrCreate(['code' => 'whatsapp'], ['name' => 'WhatsApp']);
            $this->storeWhatsappChat = fn (?int $customerId, array $attributes = []) => MetaChatSession::create(array_merge([
                'ulid'             => (string) Str::ulid(),
                'meta_channel_id'  => $this->whatsappChannel->id,
                'shop_id'          => $this->shop->id,
                'customer_id'      => $customerId,
                'phone_number'     => '+4400000000',
                'whatsapp_user_id' => 'wa-'.uniqid(),
                'metadata'         => ['name' => 'Jane'],
                'status'           => ChatSessionStatusEnum::CLOSED,
                'language_id'      => 68,
            ], $attributes));
            $this->storeWhatsappMessage = fn (MetaChatSession $metaChatSession, string $senderType, array $attributes = []) => MetaChatMessage::create(array_merge([
                'meta_chat_session_id' => $metaChatSession->id,
                'meta_channel_id'      => $this->whatsappChannel->id,
                'message_type'         => ChatMessageTypeEnum::TEXT,
                'sender_type'          => $senderType,
                'message_text'         => 'My secret address',
                'metadata'             => ['profile_name' => 'Jane'],
            ], $attributes));

            $this->removedFromSearch = [];
            $engine                  = Mockery::mock(Engine::class)->shouldIgnoreMissing();
            $engine->shouldReceive('delete')->andReturnUsing(function ($models) {
                foreach ($models as $model) {
                    $this->removedFromSearch[$model::class][] = $model->getScoutKey();
                }
            });
            app(EngineManager::class)->extend('spy', fn () => $engine);
        });

        test('what the customer wrote in web and email chats is erased and leaves the search index', function () {
            $chat        = ($this->storeChat)();
            $trashedChat = ($this->storeChat)(['deleted_at' => now(), 'metadata' => ['email_from' => 'jane@example.com']]);
            $written     = [
                ($this->storeChatMessage)($chat, 'user'),
                ($this->storeChatMessage)($chat, 'guest'),
                ($this->storeChatMessage)($chat, 'user', ['deleted_at' => now()]),
                ($this->storeChatMessage)($trashedChat, 'user'),
            ];
            $kept = [
                ($this->storeChatMessage)($chat, 'agent'),
                ($this->storeChatMessage)(($this->storeChat)(['web_user_id' => null]), 'guest'),
            ];
            $ids = Arr::pluck($written, 'id');
            Config::set('scout.driver', 'spy');

            AnonymiseCustomer::make()->action($this->chatCustomer, 'Asked to delete');

            expect($this->removedFromSearch[ChatMessage::class])->toEqualCanonicalizing($ids)
                ->and(ChatMessage::withTrashed()->whereIn('id', $ids)->pluck('message_text')->unique()->all())->toBe([AnonymiseCustomer::ERASED])
                ->and(ChatMessage::withTrashed()->whereIn('id', $ids)->whereNotNull('html_body')->exists())->toBeFalse()
                ->and(ChatSession::withTrashed()->find($trashedChat->id)->metadata)->toBeNull()
                ->and(ChatMessage::whereIn('id', Arr::pluck($kept, 'id'))->pluck('message_text')->unique()->all())->toBe(['My secret address']);
        });

        test('what the customer wrote on WhatsApp and their number are erased and leave the search index', function () {
            $chat      = ($this->storeWhatsappChat)($this->chatCustomer->id);
            $binned    = ($this->storeWhatsappChat)($this->chatCustomer->id, ['deleted_at' => now()]);
            $otherChat = ($this->storeWhatsappChat)(null, ['phone_number' => '+4411111111']);
            $written   = [
                ($this->storeWhatsappMessage)($chat, 'guest'),
                ($this->storeWhatsappMessage)($chat, 'guest', ['deleted_at' => now()]),
                ($this->storeWhatsappMessage)($binned, 'guest'),
            ];
            $kept = [($this->storeWhatsappMessage)($chat, 'agent'), ($this->storeWhatsappMessage)($otherChat, 'guest')];
            $ids  = Arr::pluck($written, 'id');
            $written[0]->translations()->create(['target_language_id' => 68, 'translated_text' => 'My secret address']);
            $call  = MetaChatCall::create(['meta_channel_id' => $this->whatsappChannel->id, 'meta_chat_session_id' => $chat->id, 'wa_call_id' => uniqid(), 'direction' => 'user_initiated', 'status' => 'failed', 'phone_number' => '+4400000000', 'metadata' => ['profile_name' => 'Jane']]);
            $event = MetaTrackingEvent::create(['meta_chat_session_id' => $chat->id, 'type' => 'sent', 'data' => ['status' => 'sent', 'recipient_id' => '4400000000', 'recipient_user_id' => 'wa-1'], 'source_id' => uniqid()]);
            Config::set('scout.driver', 'spy');

            AnonymiseCustomer::make()->action($this->chatCustomer, 'Asked to delete');

            expect($this->removedFromSearch[MetaChatMessage::class])->toEqualCanonicalizing($ids)
                ->and(MetaChatMessage::withTrashed()->whereIn('id', $ids)->pluck('message_text')->unique()->all())->toBe([AnonymiseCustomer::ERASED])
                ->and(MetaChatMessage::withTrashed()->whereIn('id', $ids)->whereNotNull('metadata')->exists())->toBeFalse()
                ->and($written[0]->translations()->value('translated_text'))->toBe(AnonymiseCustomer::ERASED)
                ->and(MetaChatMessage::whereIn('id', Arr::pluck($kept, 'id'))->pluck('message_text')->unique()->all())->toBe(['My secret address'])
                ->and($call->refresh()->only(['phone_number', 'metadata']))->toBe(['phone_number' => null, 'metadata' => null])
                ->and($event->refresh()->data)->toBe(['status' => 'sent'])
                ->and($otherChat->refresh()->phone_number)->toBe('+4411111111');

            foreach ([$chat, $binned] as $erasedChat) {
                expect(MetaChatSession::withTrashed()->find($erasedChat->id)->only(['phone_number', 'whatsapp_user_id', 'metadata']))
                    ->toBe(['phone_number' => null, 'whatsapp_user_id' => null, 'metadata' => null]);
            }
        });

        test('files, AI drafts and campaign entries of the customer are erased with their chats', function () {
            $chat         = ($this->storeChat)();
            $whatsappChat = ($this->storeWhatsappChat)($this->chatCustomer->id);
            $storeFile    = function (ChatMessage|MetaChatMessage $message): Media {
                $path = tempnam(sys_get_temp_dir(), 'chat').'.txt';
                file_put_contents($path, 'a picture '.uniqid());
                $file = StoreMediaFromFile::run($message, ['path' => $path, 'originalName' => 'my-passport.txt', 'extension' => 'txt', 'checksum' => md5_file($path)], 'chat_attachments', 'file');
                $message->updateQuietly(['media_id' => $file->id]);

                return $file;
            };
            $written    = ($this->storeChatMessage)($chat, 'user');
            $sentFiles  = [$storeFile($written), $storeFile(($this->storeChatMessage)($chat, 'user')), $storeFile(($this->storeWhatsappMessage)($whatsappChat, 'guest'))];
            $staffFile  = $storeFile(($this->storeChatMessage)($chat, 'agent'));
            $paths      = array_map(fn (Media $file) => $file->getPath(), $sentFiles);
            DB::table('media')->where('id', $sentFiles[1]->id)->update(['model_type' => 'App\\Models\\CRM\\Livechat\\ChatMessage']);

            config(['database.connections.archive' => config('database.connections.'.config('database.default'))]);
            DB::purge('archive');
            DB::connection('archive')->statement('create table if not exists '.ArchiveChatMedia::ARCHIVE_TABLE.' (media_id bigint primary key, contents bytea not null, checksum varchar(32) not null, archived_at timestamptz not null)');
            $archive = fn () => DB::connection('archive')->table(ArchiveChatMedia::ARCHIVE_TABLE)->where('media_id', $sentFiles[0]->id);
            $archive()->insert(['media_id' => $sentFiles[0]->id, 'contents' => 'a picture', 'checksum' => md5('a picture'), 'archived_at' => now()]);

            $scope   = ['group_id' => $this->shop->group_id, 'organisation_id' => $this->shop->organisation_id, 'shop_id' => $this->shop->id];
            $drafts  = [];
            $reading = [];
            foreach ([['chat_session_id' => $chat->id], ['meta_chat_session_id' => $whatsappChat->id]] as $session) {
                $drafts[]  = ChatAiDraft::create($scope + $session + ['topic' => 'order_status', 'facts' => ['mode' => 'assistant', 'user_id' => 1, 'customer_name' => 'Jane'], 'text' => 'Dear Jane', 'status' => ChatAiDraftStatusEnum::PENDING, 'staff_translations' => ['68' => 'Dear Jane']]);
                $reading[] = ChatTurnReading::create($scope + $session + ['customer_wrote' => 'My secret address', 'suggested' => ['Dear Jane'], 'reply' => 'Thank you', 'guides' => 0, 'facts' => false, 'engineer' => false]);
            }
            $drafts[]   = ChatAiDraft::create($scope + ['chat_session_id' => $chat->id, 'topic' => 'order_status', 'facts' => [], 'text' => 'Dear Jane', 'status' => ChatAiDraftStatusEnum::USED]);
            $recipient  = WhatsappRecipient::create(['recipient_type' => 'Customer', 'recipient_id' => $this->chatCustomer->id, 'recipient_name' => 'Jane', 'phone' => '4400000000', 'data' => ['merge_tags' => ['name' => 'Jane']]]);
            $otherEntry = WhatsappRecipient::create(['recipient_type' => 'Customer', 'recipient_id' => $this->erasureCustomer->id, 'recipient_name' => 'Joan', 'phone' => '4411111111']);

            AnonymiseCustomer::make()->action($this->chatCustomer, 'Asked to delete');

            $archivedCopyExists = $archive()->exists();
            Schema::connection('archive')->drop(ArchiveChatMedia::ARCHIVE_TABLE);

            expect(Media::whereIn('id', Arr::pluck($sentFiles, 'id'))->exists())->toBeFalse()
                ->and(array_filter($paths, is_file(...)))->toBe([])
                ->and($archivedCopyExists)->toBeFalse()
                ->and($written->refresh()->media_id)->toBeNull()
                ->and(is_file($staffFile->refresh()->getPath()))->toBeTrue()
                ->and(ChatAiDraft::whereIn('id', Arr::pluck($drafts, 'id'))->pluck('text')->unique()->all())->toBe([AnonymiseCustomer::ERASED])
                ->and($recipient->refresh()->only(['recipient_name', 'phone', 'data']))->toBe(['recipient_name' => null, 'phone' => AnonymiseCustomer::ERASED, 'data' => null])
                ->and($otherEntry->refresh()->phone)->toBe('4411111111')
                ->and($drafts[2]->refresh()->status)->toBe(ChatAiDraftStatusEnum::USED);

            foreach ([0, 1] as $index) {
                expect($drafts[$index]->refresh()->facts)->toEqualCanonicalizing(['mode' => 'assistant', 'user_id' => 1])
                    ->and($drafts[$index]->status)->toBe(ChatAiDraftStatusEnum::SUPERSEDED)
                    ->and($drafts[$index]->staff_translations)->toBeNull()
                    ->and($reading[$index]->refresh()->only(['customer_wrote', 'suggested', 'reply']))->toBe(['customer_wrote' => null, 'suggested' => null, 'reply' => 'Thank you']);
            }
        });

        test('the activity log, the mailbox history and the example answers lose what is about the customer', function () {
            $chat         = ($this->storeChat)(['suggestion_hint' => 'Jane', 'noise_note' => 'Jane asks for a parcel']);
            $whatsappChat = ($this->storeWhatsappChat)($this->chatCustomer->id);
            $question     = ($this->storeChatMessage)($chat, 'user', ['created_at' => now()->subMinute()]);
            $answer       = ($this->storeChatMessage)($chat, 'agent', ['message_text' => 'Dear Jane, it was sent today']);
            $logged       = fn (ChatEventTypeEnum $type, ChatActorTypeEnum $actor, array $payload) => ChatEvent::create(['chat_session_id' => $chat->id, 'event_type' => $type, 'actor_type' => $actor, 'payload' => $payload]);
            $events       = [
                [$logged(ChatEventTypeEnum::OPEN, ChatActorTypeEnum::USER, ['ip_address' => '203.0.113.9', 'user_agent' => 'Browser', 'priority' => 'normal']), ['priority' => 'normal']],
                [$logged(ChatEventTypeEnum::REOPEN, ChatActorTypeEnum::USER, ['name' => 'Jane', 'email' => 'jane@example.com', 'message' => 'My secret address', 'is_offline_message' => true]), ['is_offline_message' => true]],
                [$logged(ChatEventTypeEnum::INTERNAL_NOTE, ChatActorTypeEnum::AI, ['text' => 'Jane moved house', 'requested_by_user_id' => 1]), ['text' => AnonymiseCustomer::ERASED, 'requested_by_user_id' => 1]],
                [$logged(ChatEventTypeEnum::SPAM, ChatActorTypeEnum::SYSTEM, ['note' => 'Jane sells parcels', 'reason' => 'spam']), ['reason' => 'spam']],
                [$logged(ChatEventTypeEnum::FORWARD, ChatActorTypeEnum::AGENT, ['note' => 'Please look', 'also_emailed' => false]), ['note' => 'Please look', 'also_emailed' => false]],
                [MetaChatEvent::create(['meta_channel_id' => $this->whatsappChannel->id, 'meta_chat_session_id' => $whatsappChat->id, 'event_type' => ChatEventTypeEnum::CLOSE, 'actor_type' => ChatActorTypeEnum::SYSTEM, 'payload' => ['phone_number' => '+4400000000', 'session_duration' => 5]]), ['session_duration' => 5]],
            ];
            $otherEvent = ChatEvent::create(['chat_session_id' => ($this->storeChat)(['web_user_id' => null])->id, 'event_type' => ChatEventTypeEnum::OPEN, 'actor_type' => ChatActorTypeEnum::GUEST, 'payload' => ['ip_address' => '203.0.113.10']]);

            $scope      = ['group_id' => $this->shop->group_id, 'organisation_id' => $this->shop->organisation_id, 'shop_id' => $this->shop->id];
            $storeEmail = fn (int $customerId, string $thread, bool $isOutbound) => EmailArchiveMessage::create($scope + [
                'customer_id' => $customerId, 'gmail_message_id' => uniqid('mail'), 'gmail_thread_id' => $thread, 'is_outbound' => $isOutbound,
                'from_address' => 'jane@example.com', 'to_addresses' => ['jane@example.com'], 'counterpart_address' => 'jane@example.com',
                'subject' => 'My parcel', 'text' => 'My secret address', 'sent_at' => $isOutbound ? now() : now()->subHour(),
            ]);
            [$thread, $otherThread] = [uniqid('thread'), uniqid('thread')];
            $emails      = [$storeEmail($this->chatCustomer->id, $thread, false), $storeEmail($this->chatCustomer->id, $thread, true)];
            $otherEmails = [$storeEmail($this->erasureCustomer->id, $otherThread, false), $storeEmail($this->erasureCustomer->id, $otherThread, true)];
            EmbedTexts::mock()->shouldReceive('handle')->andReturn(null);
            HydrateChatReplyExamples::run();
            $examples = fn () => [
                ChatReplyExample::where('source', 'chat')->where('source_id', $answer->id)->exists(),
                ChatReplyExample::where('source', 'email')->where('source_id', $emails[1]->id)->exists(),
                ChatReplyExample::where('source', 'email')->where('source_id', $otherEmails[1]->id)->exists(),
            ];
            expect($examples())->toBe([true, true, true]);

            AnonymiseCustomer::make()->action($this->chatCustomer, 'Asked to delete');

            expect($examples())->toBe([false, false, true]);
            HydrateChatReplyExamples::run();
            expect($examples())->toBe([false, false, true])
                ->and($question->refresh()->message_text)->toBe(AnonymiseCustomer::ERASED)
                ->and($chat->refresh()->only(['suggestion_hint', 'noise_note']))->toBe(['suggestion_hint' => null, 'noise_note' => null])
                ->and($otherEvent->refresh()->payload)->toBe(['ip_address' => '203.0.113.10'])
                ->and($otherEmails[0]->refresh()->text)->toBe('My secret address');

            foreach ($events as [$event, $left]) {
                expect($event->refresh()->payload)->toEqualCanonicalizing($left)->toHaveKeys(array_keys($left));
            }
            foreach ($emails as $email) {
                expect($email->refresh()->only(['from_address', 'to_addresses', 'counterpart_address', 'subject', 'text']))
                    ->toBe(['from_address' => null, 'to_addresses' => null, 'counterpart_address' => null, 'subject' => null, 'text' => null])
                    ->and($email->gmail_message_id)->not->toBeEmpty()
                    ->and($email->learned_at)->not->toBeNull();
            }
        });

        test('the customer is erased from the people emailed from a chat, now or when they were erased earlier', function () {
            ($this->storeChat)(['metadata' => ['email' => 'jane.guest@example.com']]);
            $email      = $this->chatCustomer->email;
            $emailed    = fn (string $email) => StoreChatEmailRecipient::make()->action($this->shop, ['name' => 'Jane', 'email' => $email]);
            $recipients = [$emailed(strtoupper($email)), $emailed('jane.guest@example.com')];
            $other      = $emailed('joan@example.com');

            $customer = AnonymiseCustomer::make()->action($this->chatCustomer, 'Asked to delete');

            foreach ($recipients as $recipient) {
                expect($recipient->refresh()->only(['name', 'email']))->toBe(['name' => null, 'email' => "anonymised-$customer->id-$recipient->id@example.invalid"]);
            }
            expect($other->refresh()->only(['name', 'email']))->toBe(['name' => 'Jane', 'email' => 'joan@example.com']);

            $earlier         = $emailed($email);
            $address         = EmailAddress::create(['group_id' => $this->shop->group_id, 'email' => "anonymised-$customer->id-0@example.invalid"]);
            $dispatchedEmail = DispatchedEmail::create(['email_address_id' => $address->id]);
            $earlier->dispatchedEmails()->attach($dispatchedEmail);

            AnonymiseCustomer::make()->eraseChats($customer);

            expect($earlier->refresh()->only(['name', 'email']))->toBe(['name' => null, 'email' => "anonymised-$customer->id-$earlier->id@example.invalid"])
                ->and($other->refresh()->email)->toBe('joan@example.com');
        });

        test('the chats of a customer erased earlier can be erased on their own', function () {
            $customer = AnonymiseCustomer::make()->action($this->chatCustomer, 'Asked to delete');
            $message  = ($this->storeWhatsappMessage)(($this->storeWhatsappChat)($customer->id), 'guest');
            Config::set('scout.driver', 'spy');

            AnonymiseCustomer::make()->eraseChats($customer);

            expect($message->refresh()->message_text)->toBe(AnonymiseCustomer::ERASED)
                ->and($this->removedFromSearch[MetaChatMessage::class])->toBe([$message->id]);
        });
    });

    test('a second run is a no-op', function () {
        $auditsBefore = Audit::where('auditable_type', 'Customer')->where('auditable_id', $this->erasureCustomer->id)->count();

        $customer = AnonymiseCustomer::make()->action($this->erasureCustomer, 'again', false);

        expect($customer->trashed())->toBeTrue()
            ->and(Audit::where('auditable_type', 'Customer')->where('auditable_id', $this->erasureCustomer->id)->count())->toBe($auditsBefore);
    });

    test('saved cards are removed when the customer is anonymised or closed', function () {
        $paymentAccountShopId = DB::table('payment_account_shop')->value('id');
        $held                 = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['email' => 'card.'.uniqid().'@example.com']));
        $erased               = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['email' => 'card.'.uniqid().'@example.com']));
        foreach ([$held, $erased] as $customer) {
            $customer->mitSavedCard()->create(['group_id' => $customer->group_id, 'organisation_id' => $customer->organisation_id, 'shop_id' => $customer->shop_id, 'payment_account_shop_id' => $paymentAccountShopId, 'token' => 'src_'.uniqid(), 'last_four_digits' => '4242', 'state' => 'success', 'priority' => 1, 'ulid' => (string) \Illuminate\Support\Str::ulid()]);
        }

        AnonymiseCustomer::make()->action($held, 'Asked to delete', false, 'Chargeback');
        AnonymiseCustomer::make()->action($erased, 'Asked to delete');

        expect(\App\Models\Accounting\MitSavedCard::whereIn('customer_id', [$held->id, $erased->id])->count())->toBe(0);
    });

    test('the customer is emailed at the address being erased, before it is erased', function () {
        expect($this->emailedTo)->toBe([$this->erasureEmail]);
    });

    test('every shop has an active account erased outbox', function () {
        $outbox = $this->shop->outboxes()->where('code', OutboxCodeEnum::ACCOUNT_ERASED)->first();

        expect($outbox)->not->toBeNull()
            ->and($outbox->state)->toBe(OutboxStateEnum::ACTIVE)
            ->and((new SendAccountErasedEmail())->generateBodyHtml($this->erasureCustomer))->toContain($this->shop->name);
    });

    test('a suspected fraud is closed with the identity kept and no email', function () {
        $email    = 'fraud.'.uniqid().'@example.com';
        $customer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['email' => $email]));
        $webUser  = StoreWebUser::make()->action($customer, ['email' => $email, 'username' => 'fraud-'.uniqid(), 'password' => 'password']);
        $this->emailedTo = [];

        AnonymiseCustomer::make()->action($customer, 'Asked to delete', false, 'Chargeback on two orders');
        $customer = Customer::withTrashed()->find($customer->id);

        $audit = Audit::where('auditable_type', 'Customer')->where('auditable_id', $customer->id)->where('event', AnonymiseCustomer::HELD_AUDIT_EVENT)->first();

        expect($this->emailedTo)->toBe([])
            ->and($customer->trashed())->toBeTrue()
            ->and(AnonymiseCustomer::isErasureHeld($customer))->toBeTrue()
            ->and(AnonymiseCustomer::isAnonymised($customer))->toBeFalse()
            ->and($customer->email)->toBe($email)
            ->and(WebUser::withTrashed()->find($webUser->id)->trashed())->toBeTrue()
            ->and(WebUser::withTrashed()->find($webUser->id)->email)->toBe($email)
            ->and($audit->new_values['fraud_note'])->toBe('Chargeback on two orders')
            ->and($audit->new_values['hold_reasons'])->toBe(['suspected_fraud']);
    });

    test('a customer who owes money is closed with the identity kept', function () {
        $customer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['email' => 'owes.'.uniqid().'@example.com']));
        StoreInvoice::make()->action($customer, Invoice::factory()->definition());
        $this->emailedTo = [];

        expect(AnonymiseCustomer::erasureHoldReasons($customer))->toBe(['owes_money']);

        AnonymiseCustomer::make()->action($customer, 'Asked to delete');
        $customer = Customer::withTrashed()->find($customer->id);

        expect($this->emailedTo)->toBe([])
            ->and(AnonymiseCustomer::isErasureHeld($customer))->toBeTrue()
            ->and($customer->email)->not->toBeNull();
    });
});

test('erasing a customer sends the account erased email, then erases the address it went to', function () {
    $email    = 'goodbye.'.uniqid().'@example.com';
    $customer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['email' => $email]));
    $sent     = [];
    SendSesEmail::mock()->shouldReceive('handle')->andReturnUsing(function (...$args) use (&$sent) {
        $sent[] = $args;

        return $args['dispatchedEmail'] ?? $args[2];
    });

    AnonymiseCustomer::make()->action($customer, 'Erasure request');

    $dispatchedEmail = Customer::withTrashed()->find($customer->id)->dispatchedEmails()->first();

    expect($sent)->toHaveCount(1)
        ->and($dispatchedEmail->outbox->code)->toBe(OutboxCodeEnum::ACCOUNT_ERASED)
        ->and($dispatchedEmail->emailAddress->email)->not->toBe($email)
        ->and(EmailAddress::where('email', $email)->exists())->toBeFalse();
});

describe('who can erase a customer', function () {
    function userAuthorisedTo(array $permissions): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('authTo')->andReturnUsing(fn (string $permission) => in_array($permission, $permissions));

        return $user;
    }

    test('a crm clerk can erase a customer without orders or invoices', function () {
        $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

        expect(AnonymiseCustomer::canBeAnonymisedBy(userAuthorisedTo(["crm.{$this->shop->id}.edit"]), $customer))->toBeTrue()
            ->and(AnonymiseCustomer::canBeAnonymisedBy(userAuthorisedTo(["crm.{$this->shop->id}.view"]), $customer))->toBeFalse();
    });

    test('only a crm supervisor can erase a customer with invoices', function () {
        $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
        StoreInvoice::make()->action($customer, Invoice::factory()->definition());

        expect(AnonymiseCustomer::confirmationText($customer))->toBe($customer->reference.' with orders');

        expect(AnonymiseCustomer::canBeAnonymisedBy(userAuthorisedTo(["crm.{$this->shop->id}.edit"]), $customer))->toBeFalse()
            ->and(AnonymiseCustomer::canBeAnonymisedBy(userAuthorisedTo(["supervisor-crm.{$this->shop->id}"]), $customer))->toBeTrue();
    });

    test('erase from the customer page needs the confirmation box ticked for a customer without orders', function () {
        $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

        expect(AnonymiseCustomer::confirmationText($customer))->toBeNull();

        $this->post(route('grp.models.customer.anonymise', ['customer' => $customer->id]), ['reason' => 'Erasure request'])
            ->assertSessionHasErrors('confirmed');
        expect(Customer::find($customer->id))->not->toBeNull();

        $this->post(route('grp.models.customer.anonymise', ['customer' => $customer->id]), ['reason' => 'Erasure request', 'confirmed' => true])
            ->assertRedirect();
        expect(Customer::find($customer->id))->toBeNull()
            ->and(AnonymiseCustomer::isAnonymised(Customer::withTrashed()->find($customer->id)))->toBeTrue();
    });
});

test('reorder estimates skip refunds and flag customers and products due to reorder', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    [, $product] = createProduct($this->shop);

    foreach ([90, 60, 30] as $daysAgo) {
        $invoice = StoreInvoice::make()->action($customer, array_merge(Invoice::factory()->definition(), ['in_process' => false]));
        StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
            'date'            => now()->subDays($daysAgo),
            'tax_category_id' => $invoice->tax_category_id,
            'quantity'        => 2,
            'gross_amount'    => 10,
            'net_amount'      => 10,
        ]);
        DB::table('invoices')->where('id', $invoice->id)->update(['created_at' => now()->subDays($daysAgo)]);
    }
    $refund = StoreInvoice::make()->action($customer, array_merge(Invoice::factory()->definition(), ['in_process' => false]));
    DB::table('invoices')->where('id', $refund->id)->update(['type' => 'refund', 'net_amount' => -10]);

    CustomerHydrateClv::run($customer->id);
    $stats = $customer->stats()->first();

    $dueCustomerIds = fn () => GetCustomersQueryByRecipe::run($this->shop->id, ['due_to_reorder' => ['value' => ['value' => true]]], false)->pluck('customers.id');

    expect((int) $stats->average_time_between_orders)->toBe(30)
        ->and(Carbon::parse($stats->expected_date_of_next_order)->isToday())->toBeTrue()
        ->and($dueCustomerIds())->toContain($customer->id);

    get(route('grp.org.shops.show.crm.customers.show', [$this->organisation->slug, $this->shop->slug, $customer->slug, 'tab' => 'reorders']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('reorders.data.0.code', $product->code)
            ->where('reorders.data.0.times_ordered', 3)
            ->where('reorders.data.0.average_days_between', 30)
            ->where('reorders.data.0.is_due', true)
            ->etc());

    $order = StoreOrder::make()->action($customer, []);
    DB::table('orders')->where('id', $order->id)->update(['state' => OrderStateEnum::SUBMITTED->value]);

    expect($dueCustomerIds())->not->toContain($customer->id);
});

test('due to reorder outbox emails a due customer once per order cycle and gives way to gold reward reminders', function () {
    Queue::fake();

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    [, $product] = createProduct($this->shop);

    foreach ([90, 60, 30] as $daysAgo) {
        $invoice = StoreInvoice::make()->action($customer, array_merge(Invoice::factory()->definition(), ['in_process' => false]));
        StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
            'date'            => now()->subDays($daysAgo),
            'tax_category_id' => $invoice->tax_category_id,
            'quantity'        => 2,
            'gross_amount'    => 10,
            'net_amount'      => 10,
        ]);
        DB::table('invoices')->where('id', $invoice->id)->update(['created_at' => now()->subDays($daysAgo)]);
    }
    CustomerHydrateClv::run($customer->id);
    DB::table('customers')->where('id', $customer->id)->update(['last_invoiced_at' => now()->subDays(30)]);

    $outbox = Outbox::where('shop_id', $this->shop->id)->where('code', OutboxCodeEnum::DUE_TO_REORDER)->firstOrFail();
    $outbox->update(['state' => OutboxStateEnum::ACTIVE]);
    $goldRewardReminder = Outbox::where('shop_id', $this->shop->id)->where('code', OutboxCodeEnum::GOLD_REWARD_REMINDER_1)->firstOrFail();
    $goldRewardReminder->update(['state' => OutboxStateEnum::ACTIVE, 'days_after' => 33]);

    $isRecipient = fn () => ProcessDueToReorderPerOutbox::make()->recipientsQuery($outbox->fresh())->pluck('customers.id')->contains($customer->id);
    $emailsSent  = fn () => $customer->dispatchedEmails()->where('outbox_id', $outbox->id)->count();

    expect($isRecipient())->toBeFalse();

    $goldRewardReminder->update(['days_after' => 20]);
    $goldRewardEmail = StoreDispatchedEmail::run($goldRewardReminder->emailOngoingRun, $customer, ['email_address' => $customer->email]);

    expect($isRecipient())->toBeFalse();

    DB::table('dispatched_emails')->where('id', $goldRewardEmail->id)->update(['created_at' => now()->subDays(ProcessDueToReorderPerOutbox::QUIET_DAYS + 1)]);

    expect($isRecipient())->toBeTrue();

    ProcessDueToReorderPerOutbox::run($outbox);
    Queue::assertPushed(JobDecorator::class, fn ($job) => $job->displayName() === ProcessDueToReorderRecipients::class);

    $emailBulkRunId = $outbox->emailBulkRuns()->latest('id')->value('id');
    ProcessDueToReorderRecipients::run($emailBulkRunId, [$customer->id]);
    ProcessDueToReorderRecipients::run($emailBulkRunId, [$customer->id]);

    expect($emailsSent())->toBe(1)
        ->and($isRecipient())->toBeFalse();

    DB::table('customers')->where('id', $customer->id)->update(['last_invoiced_at' => now()->addMinute()]);

    expect($isRecipient())->toBeTrue();

    get(route('grp.org.shops.show.crm.customers.show', [$this->organisation->slug, $this->shop->slug, $customer->slug, 'tab' => 'showcase']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('showcase.customer.email_subscriptions.subscriptions.reorder_reminder.field', 'is_subscribed_to_reorder_reminder')
            ->etc());
});

test('due to reorder email leaves out products whose webpage is not their own', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    [, $product] = createProduct($this->shop);

    foreach ([90, 60, 30] as $daysAgo) {
        $invoice = StoreInvoice::make()->action($customer, array_merge(Invoice::factory()->definition(), ['in_process' => false]));
        StoreInvoiceTransaction::make()->action($invoice, $product->historicAsset, [
            'date'            => now()->subDays($daysAgo),
            'tax_category_id' => $invoice->tax_category_id,
            'quantity'        => 2,
            'gross_amount'    => 10,
            'net_amount'      => 10,
        ]);
        DB::table('invoices')->where('id', $invoice->id)->update(['created_at' => now()->subDays($daysAgo)]);
    }

    $otherModelsWebpageId = Webpage::query()->where(fn ($query) => $query->where('model_type', '!=', 'Product')->orWhereNull('model_type'))->value('id');
    expect($otherModelsWebpageId)->not->toBeNull();
    DB::table('products')->where('id', $product->id)->update(['webpage_id' => $otherModelsWebpageId, 'is_for_sale' => true]);

    expect(ProcessDueToReorderRecipients::make()->reorderProducts($customer))->toBeEmpty()
        ->and(ProcessDueToReorderRecipients::make()->productsContent($customer))->toBe('');

    DB::table('webpages')->where('id', $otherModelsWebpageId)->update(['model_type' => 'Product', 'model_id' => $product->id]);

    expect(ProcessDueToReorderRecipients::make()->reorderProducts($customer)->pluck('id')->all())->toBe([$product->id]);
});

test('customer page opens for normal and dropshipping customers, reorders tab only for normal ones', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    get(route('grp.org.shops.show.crm.customers.show', [$this->organisation->slug, $this->shop->slug, $customer->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('tabs.navigation.reorders')->etc());

    $dropshippingShop = StoreShop::make()->action($this->organisation, array_merge(Shop::factory()->definition(), ['type' => ShopTypeEnum::DROPSHIPPING]));
    $dropshippingCustomer = StoreCustomer::make()->action($dropshippingShop, Customer::factory()->definition());
    get(route('grp.org.shops.show.crm.customers.show', [$this->organisation->slug, $dropshippingShop->slug, $dropshippingCustomer->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('tabs.navigation.reorders')->etc());
});

test('customer showcase sends only the recent timeline, tag route by slug and email templates on demand', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    foreach (range(1, 12) as $daysAgo) {
        DB::table('customer_web_activities')->insert([
            'group_id'        => $customer->group_id,
            'organisation_id' => $customer->organisation_id,
            'shop_id'         => $customer->shop_id,
            'website_id'      => $this->website->id,
            'customer_id'     => $customer->id,
            'activity_type'   => 'page_view',
            'page_url'        => "https://example.test/p{$daysAgo}",
            'page_path'       => "/p{$daysAgo}",
            'activity_date'   => now()->subDays($daysAgo)->toDateString(),
        ]);
    }
    $url = fn (string $tab) => route('grp.org.shops.show.crm.customers.show', [$this->organisation->slug, $this->shop->slug, $customer->slug, 'tab' => $tab]);

    $props    = get($url('showcase'))->assertOk()->viewData('page')['props'];
    $timeline = get($url('timeline'))->assertOk()->viewData('page')['props']['timeline']['events'];
    expect(count($timeline))->toBeGreaterThan(GetCustomerTimeline::SHOWCASE_EVENTS)
        ->and(array_column($props['timeline']['events'], 'id'))->toBe(array_column(array_slice($timeline, 0, GetCustomerTimeline::SHOWCASE_EVENTS), 'id'))
        ->and($props['showcase']['tag_routes']['index_tag']['parameters']['customer'])->toBe($customer->slug)
        ->and($props)->not->toHaveKey('email_templates');
});

test('customers list search finds a customer by postal code prefix and by name', function () {
    $marker   = 'Zq'.strtoupper(substr(uniqid(), -6));
    $customer = StoreCustomer::make()->action($this->shop, array_merge(Customer::factory()->definition(), ['contact_name' => "Ana {$marker}", 'company_name' => '']));
    $customer->address->update(['postal_code' => 'QX9 '.substr($marker, 2, 3)]);
    $search = fn (string $value) => collect(get(route('grp.org.shops.show.crm.customers.index', [$this->organisation->slug, $this->shop->slug, 'filter' => ['global' => $value]]))
        ->assertOk()->viewData('page')['props']['customers']['data'])->pluck('id')->all();

    expect($search('qx9'.substr($marker, 2, 1)))->toContain($customer->id)
        ->and($search($marker))->toBe([$customer->id]);
});

test('bespoke products tab lists the products exclusive to the customer with the cost to make, and no margin while the recipe has a gap', function () {
    [, $product] = createProduct($this->shop);
    $owner       = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $sharedWith  = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $without     = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $page        = fn (Customer $customer) => get(route('grp.org.shops.show.crm.customers.show', [$this->organisation->slug, $this->shop->slug, $customer->slug, 'tab' => 'bespoke_products']))
        ->assertOk()->viewData('page')['props'];

    expect($page($without)['tabs']['navigation'])->not->toHaveKey('bespoke_products');

    $product->updateQuietly(['exclusive_for_customer_id' => $owner->id]);
    $sharedWith->allExclusiveProducts()->attach($product->id);

    foreach ([$owner, $sharedWith] as $customer) {
        $props = $page($customer);
        expect($props['tabs']['navigation']['bespoke_products']['number'])->toBe(1)
            ->and($props['bespoke_products']['data'][0]['code'])->toBe($product->code)
            ->and($props['bespoke_products']['data'][0]['is_made'])->toBeFalse()
            ->and($props['bespoke_products']['data'][0]['margin'])->toBeNull();
    }

    $suffix     = strtoupper(substr(uniqid(), -5));
    $production = \App\Actions\Production\Production\StoreProduction::make()->action($this->organisation, ['code' => 'BP'.$suffix, 'name' => 'Bespoke production']);
    $artefact   = \App\Actions\Production\Artefact\StoreArtefact::make()->action($production, ['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value, 'code' => 'BPA-'.$suffix, 'name' => 'Bespoke artefact']);
    $artefact->updateQuietly(['trade_unit_id' => $product->tradeUnits()->first()->id]);

    $row = $page($owner)['bespoke_products']['data'][0];
    expect($row['is_made'])->toBeTrue()
        ->and($row['cost'])->toBeNull()
        ->and($row['cost_gaps'])->toBe(['The recipe has no materials'])
        ->and($row['margin'])->toBeNull();

    $shopCurrencyId = $this->shop->currency_id;
    $this->shop->update(['currency_id' => $this->organisation->currency_id]);
    $material = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, [
        'type'        => \App\Enums\Production\RawMaterial\RawMaterialTypeEnum::CONSUMABLE->value,
        'state'       => \App\Enums\Production\RawMaterial\RawMaterialStateEnum::ORPHAN->value,
        'code'        => 'BPM-'.$suffix,
        'description' => 'Bespoke material',
        'unit'        => \App\Enums\Production\RawMaterial\RawMaterialUnitEnum::KILOGRAM->value,
        'unit_cost'   => 4,
    ]);
    \App\Models\Production\RecipeStepRawMaterial::create([
        'group_id'                     => $production->group_id,
        'organisation_id'              => $production->organisation_id,
        'artefact_manufacture_task_id' => \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $artefact->id)->value('id'),
        'raw_material_id'              => $material->id,
        'quantity_per_unit'            => 10,
    ]);

    $row = $page($owner)['bespoke_products']['data'][0];
    expect($row['cost'])->toEqual(40 * $product->tradeUnits()->first()->pivot->quantity)
        ->and($row['margin'])->toEqual(round(1 - $row['cost'] / (float) $product->price, 4))
        ->and($row['cost_breakdown']['materials'])->toEqual($row['cost'])
        ->and($row['cost_breakdown']['labour'])->toEqual(0);

    $tradeUnit = $product->tradeUnits()->first();
    $orgStock  = $product->orgStocks()->first();
    $before    = $orgStock->tradeUnits()->pluck('model_has_trade_units.quantity', 'trade_units.id')->all();
    $artefact->updateQuietly(['trade_unit_id' => null, 'org_stock_id' => $orgStock->id]);
    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 6]]);
    expect($page($owner)['bespoke_products']['data'][0]['is_made'])->toBeFalse();

    $orgStock->tradeUnits()->sync([$tradeUnit->id => ['quantity' => 1]]);
    expect($page($owner)['bespoke_products']['data'][0]['cost'])->toEqual($row['cost']);

    $orgStock->tradeUnits()->sync(array_map(fn ($quantity) => ['quantity' => $quantity], $before));
    $artefact->updateQuietly(['org_stock_id' => null]);
    $this->shop->update(['currency_id' => $shopCurrencyId]);
    $product->updateQuietly(['exclusive_for_customer_id' => null]);
    $sharedWith->allExclusiveProducts()->detach($product->id);
});

test('gold reward reminder skips a customer who already submitted an order since the last invoice', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    DB::table('customers')->where('id', $customer->id)->update(['last_invoiced_at' => now()->subDays(27)]);
    DB::table('customer_comms')->where('customer_id', $customer->id)->update(['is_subscribed_to_gold_reward_reminder' => true]);

    $outbox = Outbox::where('shop_id', $this->shop->id)->where('code', OutboxCodeEnum::GOLD_REWARD_REMINDER_1)->firstOrFail();
    $originalDaysAfter = $outbox->days_after;
    $outbox->update(['days_after' => 27]);

    $isRecipient = fn () => ProcessGoldRewardReminderPerOutbox::make()->recipientsQuery($outbox->fresh())->pluck('customers.id')->contains($customer->id);

    expect($isRecipient())->toBeTrue();

    $order = StoreOrder::make()->action($customer, []);
    DB::table('orders')->where('id', $order->id)->update(['state' => OrderStateEnum::SUBMITTED->value, 'submitted_at' => now()->subDays(2)]);

    expect($isRecipient())->toBeFalse();

    DB::table('orders')->where('id', $order->id)->update(['state' => OrderStateEnum::CREATING->value]);

    expect($isRecipient())->toBeTrue();

    DB::table('orders')->where('id', $order->id)->update(['state' => OrderStateEnum::CANCELLED->value]);

    expect($isRecipient())->toBeTrue();

    $outbox->update(['days_after' => $originalDaysAfter]);
});

test('a crm viewer reads customers, polls and prospects and opens an invoice in accounting but changes nothing, and does not see the accounting lists', function () {
    $shop         = $this->shop;
    $organisation = $this->organisation;
    $customer     = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $webUser      = StoreWebUser::make()->action($customer, [
        'email'    => fake()->unique()->safeEmail(),
        'username' => fake()->unique()->userName(),
        'password' => 'password',
    ]);
    $poll         = StorePoll::make()->action($shop, [
        'name'                     => 'viewer poll '.fake()->unique()->numberBetween(1000, 999999),
        'label'                    => 'viewer poll',
        'in_registration'          => false,
        'in_registration_required' => false,
        'in_iris'                  => false,
        'in_iris_required'         => false,
        'type'                     => ['type' => PollTypeEnum::OPEN_QUESTION],
    ]);
    $invoice      = StoreInvoice::make()->action($customer, array_merge(Invoice::factory()->definition(), ['in_process' => false]));

    $originalRoles       = $this->user->roles->pluck('name')->all();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();
    $actingWithOnly      = function (array $permissions) {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncRoles([]);
        $this->user->syncPermissions($permissions);
        \Illuminate\Support\Facades\Cache::tags('auth-user:'.$this->user->id)->flush();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        actingAs($this->user->refresh());
    };

    try {
        $actingWithOnly(["crm.$shop->id.view", "crm.$shop->id.prospects.view"]);

        $page = get(route('grp.org.shops.show.crm.customers.show', [$organisation->slug, $shop->slug, $customer->slug, 'tab' => 'showcase']))
            ->assertOk()->viewData('page')['props'];
        expect($page['permissions'])->each->toBeFalse()
            ->and($page['can_add_order'])->toBeFalse()
            ->and(collect($page['pageHead']['actions'])->pluck('key'))->not->toContain('edit_customer')
            ->and(collect($page['notes']['note_list'])->pluck('editable')->unique()->all())->toBe([false])
            ->and($page['showcase']['store_note_route'])->toBeNull()
            ->and($page['showcase']['editWebUser'])->toBeNull()
            ->and($page['showcase']['address_management']['can_open_address_management'])->toBeFalse();

        post(route('grp.models.customer.note.store', ['customer' => $customer->id]), ['note' => 'viewer note'])->assertForbidden();
        patch(route('grp.models.customer.update', ['customer' => $customer->id]), ['is_gift_opted_out' => true])->assertForbidden();
        patch(route('grp.models.customer.approve', ['customer' => $customer->id]))->assertForbidden();
        patch(route('grp.models.customer.address.update', ['customer' => $customer->id]), [])->assertForbidden();
        patch(route('grp.models.customer.credit-transaction.store', ['customer' => $customer->id]), [])->assertForbidden();
        get(route('grp.org.shops.show.crm.customers.show.web_users.edit', [$organisation->slug, $shop->slug, $customer->slug, $webUser->slug]))->assertForbidden();

        $pollPage = get(route('grp.org.shops.show.crm.polls.show', [$organisation->slug, $shop->slug, $poll->slug]))->assertOk()->viewData('page')['props'];
        expect($pollPage['can_edit'])->toBeFalse()
            ->and($pollPage['pageHead']['actions'])->toBeEmpty();
        $this->delete(route('grp.models.poll.delete', ['poll' => $poll->id]))->assertForbidden();

        get(route('grp.org.shops.show.crm.prospects.mailshots.index', [$organisation->slug, $shop->slug]))->assertOk();
        post(route('grp.models.shop.prospect.mailshot.store', ['shop' => $shop->id]), [])->assertForbidden();
        get(route('grp.org.shops.show.crm.internal_tags.create', [$organisation->slug, $shop->slug]))->assertForbidden();

        get(route('grp.org.accounting.invoices.show', [$organisation->slug, $invoice->slug]))->assertOk();
        get(route('grp.majordomo.redirect_invoice_in_accounting', ['invoice' => $invoice->id]))->assertRedirect();
        get(route('grp.org.accounting.invoices.index', [$organisation->slug]))->assertForbidden();
        get(route('grp.org.accounting.refunds.index', [$organisation->slug]))->assertForbidden();
        post(route('grp.models.refund.create', ['invoice' => $invoice->id]))->assertForbidden();

        $actingWithOnly(["crm.$shop->id.view", "orders.$shop->id.edit"]);
        patch(route('grp.models.customer.update', ['customer' => $customer->id]), ['internal_notes' => 'orders note'])->assertForbidden();
        patch(route('grp.models.customer.update', ['customer' => $customer->id]), ['is_gift_opted_out' => true])->assertSessionHasNoErrors();
        expect(Arr::get($customer->refresh()->settings, 'is_gift_opted_out'))->toBeTrue();

        $actingWithOnly(["crm.$shop->id.view", "crm.$shop->id.edit"]);
        get(route('grp.org.accounting.invoices.show', [$organisation->slug, $invoice->slug]))->assertOk();
        expect(post(route('grp.models.refund.create', ['invoice' => $invoice->id]))->status())->not->toBe(403);

        $actingWithOnly(["accounting.$organisation->id.view"]);
        get(route('grp.org.accounting.invoices.index', [$organisation->slug]))->assertOk();
        $invoicePage = get(route('grp.org.accounting.invoices.show', [$organisation->slug, $invoice->slug]))->assertOk()->viewData('page')['props'];
        expect($invoicePage['invoice_pay']['can_pay'])->toBeFalse()
            ->and($invoicePage['pageHead']['wrapped_actions'])->toBeEmpty();
        post(route('grp.models.refund.create', ['invoice' => $invoice->id]))->assertForbidden();
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
    }
});

test('prospect spreadsheets are uploaded only by crm or prospect editors of the shop', function () {
    $shop = $this->shop;
    $user = User::factory()->create(['group_id' => $shop->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["crm.$shop->id.view", "crm.$shop->id.prospects.view"]);

    post(route('grp.models.shop.prospects.upload', ['shop' => $shop->id]), [
        'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('prospects.csv', "email\nprospect@example.com\n"),
    ])->assertForbidden();

    get(route('grp.org.shops.show.crm.prospects.index', [$this->organisation->slug, $shop->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('upload_spreadsheet', null));

    actingAsUserWithOnlyPermissions($user, ["crm.$shop->id.prospects.view", "crm.$shop->id.prospects.edit"]);

    get(route('grp.org.shops.show.crm.prospects.index', [$this->organisation->slug, $shop->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->whereNot('upload_spreadsheet', null));
});

test('a basket going to the old default delivery address follows the new one; one sent elsewhere, a collection and an audit of the wrong address do not', function () {
    Customer::enableAuditing();
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    expect($customer->address_id)->toBe($customer->delivery_address_id);

    $followingBasket  = StoreOrder::make()->action($customer, []);
    $elsewhereBasket  = StoreOrder::make()->action($customer, []);
    $collectionBasket = StoreOrder::make()->action($customer, []);
    $oneOffAddress    = Address::factory()->definition();
    UpdateOrderDeliveryAddress::make()->action($elsewhereBasket, ['address' => $oneOffAddress, 'update_parent' => false]);
    DB::table('orders')->where('id', $collectionBasket->id)->update(['handing_type' => OrderHandingTypeEnum::COLLECTION->value]);
    $collectionChecksum = $collectionBasket->refresh()->deliveryAddress->getChecksum();

    $firstNewAddress = Address::factory()->definition();
    UpdateCustomer::make()->action($customer, ['delivery_address' => $firstNewAddress]);
    $customer->refresh();

    expect($customer->delivery_address_id)->not->toBe($customer->address_id)
        ->and($followingBasket->refresh()->deliveryAddress->address_line_1)->toBe($firstNewAddress['address_line_1'])
        ->and($elsewhereBasket->refresh()->deliveryAddress->address_line_1)->toBe($oneOffAddress['address_line_1'])
        ->and($collectionBasket->refresh()->deliveryAddress->getChecksum())->toBe($collectionChecksum)
        ->and(Audit::where('auditable_type', 'Customer')->where('auditable_id', $customer->id)->latest('id')->first()->new_values['delivery address address_line_1'] ?? null)
        ->toBe($firstNewAddress['address_line_1']);

    $secondNewAddress = Address::factory()->definition();
    UpdateCustomer::make()->action($customer, ['delivery_address' => $secondNewAddress]);

    expect($followingBasket->refresh()->deliveryAddress->address_line_1)->toBe($secondNewAddress['address_line_1'])
        ->and($elsewhereBasket->refresh()->deliveryAddress->address_line_1)->toBe($oneOffAddress['address_line_1']);
});

test('choosing another saved address as the default delivery address moves the basket going to the old default', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    UpdateCustomer::make()->action($customer, ['delivery_address' => Address::factory()->definition()]);
    $customer->refresh();
    $firstDeliveryAddressId = $customer->delivery_address_id;

    UpdateCustomer::make()->action($customer, ['delivery_address' => Address::factory()->definition()]);
    $customer->refresh();
    $secondDeliveryAddress = $customer->deliveryAddress;

    $basket = StoreOrder::make()->action($customer, []);
    expect($basket->refresh()->deliveryAddress->getChecksum())->toBe($secondDeliveryAddress->getChecksum());

    UpdateCustomer::make()->action($customer, ['delivery_address_id' => $firstDeliveryAddressId]);
    $firstChecksum = Address::find($firstDeliveryAddressId)->getChecksum();
    expect($basket->refresh()->deliveryAddress->getChecksum())->toBe($firstChecksum);

    UpdateCustomerDeliveryAddress::run($customer->refresh(), ['delivery_address_id' => $secondDeliveryAddress->id]);
    expect($basket->refresh()->deliveryAddress->getChecksum())->toBe($secondDeliveryAddress->getChecksum());
});

test('editing an address only touches the customer own addresses, and editing the default delivery one moves the basket', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    UpdateCustomer::make()->action($customer, ['delivery_address' => Address::factory()->definition()]);
    $customer->refresh();
    $basket = StoreOrder::make()->action($customer, []);

    $stranger         = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $strangersAddress = $stranger->address;
    $strangersLine    = $strangersAddress->address_line_1;

    expect(fn () => UpdateCustomerAddress::run($customer, ['address' => ['id' => $strangersAddress->id] + Address::factory()->definition()]))
        ->toThrow(ValidationException::class)
        ->and($strangersAddress->refresh()->address_line_1)->toBe($strangersLine);

    $edited = ['id' => $customer->delivery_address_id] + Address::factory()->definition();
    UpdateCustomerAddress::run($customer, ['address' => $edited]);

    expect($customer->refresh()->deliveryAddress->address_line_1)->toBe($edited['address_line_1'])
        ->and($basket->refresh()->deliveryAddress->address_line_1)->toBe($edited['address_line_1']);
});

test('shop types page shows the coverage of the shop and lists its active customers by shop type', function () {
    $originalShop = DB::table('shops')->where('id', $this->shop->id)->first(['type', 'state']);
    DB::table('shops')->where('id', $this->shop->id)->update(['type' => ShopTypeEnum::B2B->value, 'state' => ShopStateEnum::OPEN->value]);

    try {
        $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
        DB::table('customers')->where('id', $customer->id)->update(['last_invoiced_at' => now(), 'shop_type' => null, 'shop_type_source' => null]);

        $shopTypesPage = function (): array {
            $props = [];
            get(route('grp.org.shops.show.crm.customers.shop_types.index', [
                $this->organisation->slug,
                $this->shop->slug,
                'elements' => ['shop_type' => 'gift_shop'],
            ]))
                ->assertOk()
                ->assertInertia(function (AssertableInertia $page) use (&$props) {
                    $page->component('Org/Shop/CRM/CustomerShopTypes');
                    $props = $page->toArray()['props'];
                });

            return $props;
        };

        $giftShops = fn (array $props): int => collect($props['coverage'])->firstWhere('key', 'gift_shop')['customers'];
        $staffGiftShops = fn (array $props): int => collect($props['coverage'])->firstWhere('key', 'gift_shop')['source_staff'];

        $before = $shopTypesPage();
        expect(collect($before['customers']['data'])->pluck('id'))->not->toContain($customer->id);

        UpdateCustomer::make()->action($customer, ['shop_type' => \App\Enums\CRM\Customer\CustomerShopTypeEnum::GIFT_SHOP->value]);

        $after = $shopTypesPage();
        $row   = collect($after['customers']['data'])->firstWhere('id', $customer->id);

        expect($giftShops($after))->toBe($giftShops($before) + 1)
            ->and($staffGiftShops($after))->toBe($staffGiftShops($before) + 1)
            ->and($row)->not->toBeNull()
            ->and($row['shop_type'])->toBe('gift_shop')
            ->and(collect($after['shopsCoverage'])->firstWhere('is_current', true)['shop_slug'] ?? null)->toBe($this->shop->slug);
    } finally {
        DB::table('shops')->where('id', $this->shop->id)->update(['type' => $originalShop->type, 'state' => $originalShop->state]);
    }
});

test('bulk tagging sets the shop type of the selected customers of the shop and rejects customers of other shops', function () {
    $first  = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $second = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    DB::table('customers')->whereIn('id', [$first->id, $second->id])->update(['shop_type' => null, 'shop_type_source' => null]);

    patch(route('grp.models.shop.customers.shop_type.update', ['shop' => $this->shop->id]), [
        'customers' => [$first->id, $second->id],
        'shop_type' => \App\Enums\CRM\Customer\CustomerShopTypeEnum::MARKET_TRADER->value,
    ])->assertRedirect()->assertSessionHasNoErrors();

    foreach ([$first, $second] as $customer) {
        $customer->refresh();
        expect($customer->shop_type)->toBe(\App\Enums\CRM\Customer\CustomerShopTypeEnum::MARKET_TRADER)
            ->and($customer->shop_type_source)->toBe(\App\Enums\CRM\Customer\CustomerShopTypeSourceEnum::STAFF);
    }

    $untouched = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    DB::table('customers')->where('id', $untouched->id)->update(['shop_type' => null, 'shop_type_source' => null]);

    patch(route('grp.models.shop.customers.shop_type.update', ['shop' => $this->shop->id]), [
        'customers' => [$untouched->id, Customer::max('id') + 1000],
        'shop_type' => \App\Enums\CRM\Customer\CustomerShopTypeEnum::GIFT_SHOP->value,
    ])->assertSessionHasErrors('customers.1');

    expect($untouched->refresh()->shop_type)->toBeNull();
});

test('inferring the shop type saves a confident answer as inferred, records the attempt and never sends the contact name or email', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    DB::table('customers')->where('id', $customer->id)->update([
        'shop_type'        => null,
        'shop_type_source' => null,
        'company_name'     => 'Moonstone Crystals Ltd',
        'contact_website'  => 'https://www.moonstone-crystals.test/about?ref=1',
        'data'             => '{}',
    ]);
    $customer->refresh();

    config(['services.openrouter.api_key' => 'test']);
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => "```json\n{\"shop_type\":\"crystal_new_age\",\"confidence\":0.93}\n```"]]]])]);

    $result = \App\Actions\CRM\Customer\InferCustomerShopType::run($customer);

    $customer->refresh();
    expect($result)->toBe(['shop_type' => 'crystal_new_age', 'confidence' => 0.93, 'saved' => true, 'reason' => 'inferred'])
        ->and($customer->shop_type)->toBe(\App\Enums\CRM\Customer\CustomerShopTypeEnum::CRYSTAL_NEW_AGE)
        ->and($customer->shop_type_source)->toBe(\App\Enums\CRM\Customer\CustomerShopTypeSourceEnum::INFERRED)
        ->and($customer->data['shop_type_inference']['result'])->toBe('crystal_new_age')
        ->and($customer->data['shop_type_inference']['confidence'])->toBe(0.93)
        ->and($customer->data['shop_type_inference']['model'])->toBe(\App\Actions\CRM\Customer\InferCustomerShopType::MODEL);

    Http::assertSent(function (\Illuminate\Http\Client\Request $request) use ($customer) {
        $body = collect($request->data()['messages'] ?? [])->pluck('content')->implode("\n");

        return str_contains($body, 'Moonstone Crystals Ltd')
            && str_contains($body, 'www.moonstone-crystals.test')
            && !str_contains($body, 'ref=1')
            && !str_contains($body, $customer->contact_name)
            && !str_contains($body, $customer->email);
    });

    expect(\App\Actions\CRM\Customer\InferCustomerShopType::run($customer->fresh())['reason'])->toBe('already_set');
});

test('inferring the shop type saves nothing for unknown, low confidence or invented answers and records only real answers', function () {
    $newCustomer = function (string $companyName): Customer {
        $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
        DB::table('customers')->where('id', $customer->id)->update(['shop_type' => null, 'shop_type_source' => null, 'company_name' => $companyName, 'data' => '{}']);

        return $customer->refresh();
    };
    $unknown       = $newCustomer('JK Trading');
    $lowConfidence = $newCustomer('The Willow Tree');
    $invented      = $newCustomer('Petals and Pots');

    config(['services.openrouter.api_key' => 'test']);
    $aiReply = fn (string $content) => ['choices' => [['message' => ['content' => $content]]]];
    Http::fake(['*' => Http::sequence()
        ->push($aiReply('{"shop_type":"unknown","confidence":0.4}'))
        ->push($aiReply('{"shop_type":"gift_shop","confidence":0.55}'))
        ->push($aiReply('{"shop_type":"florist","confidence":0.95}'))]);

    expect(\App\Actions\CRM\Customer\InferCustomerShopType::run($unknown)['reason'])->toBe('unknown')
        ->and(\App\Actions\CRM\Customer\InferCustomerShopType::run($lowConfidence))->toBe(['shop_type' => 'gift_shop', 'confidence' => 0.55, 'saved' => false, 'reason' => 'low_confidence'])
        ->and(\App\Actions\CRM\Customer\InferCustomerShopType::run($invented)['reason'])->toBe('no_reply');

    foreach ([$unknown, $lowConfidence, $invented] as $customer) {
        expect($customer->refresh()->shop_type)->toBeNull();
    }

    expect($unknown->data['shop_type_inference']['result'])->toBe('unknown')
        ->and($lowConfidence->data['shop_type_inference']['result'])->toBe('gift_shop')
        ->and($lowConfidence->data['shop_type_inference']['confidence'])->toBe(0.55)
        ->and($invented->data)->not->toHaveKey('shop_type_inference');
});

test('inferring the shop type does not ask about customers staff already typed or customers with nothing to go on', function () {
    $staffTyped = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    UpdateCustomer::make()->action($staffTyped, ['shop_type' => \App\Enums\CRM\Customer\CustomerShopTypeEnum::SPA_WELLNESS->value]);

    $nothingToGoOn = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    DB::table('customers')->where('id', $nothingToGoOn->id)->update([
        'shop_type'        => null,
        'shop_type_source' => null,
        'company_name'     => $nothingToGoOn->contact_name,
        'contact_website'  => null,
        'data'             => '{}',
    ]);
    DB::table('poll_replies')->where('customer_id', $nothingToGoOn->id)->delete();

    config(['services.openrouter.api_key' => 'test']);
    Http::fake();

    expect(\App\Actions\CRM\Customer\InferCustomerShopType::run($staffTyped->refresh())['reason'])->toBe('already_set')
        ->and(\App\Actions\CRM\Customer\InferCustomerShopType::run($nothingToGoOn->refresh())['reason'])->toBe('no_evidence');

    Http::assertNothingSent();
    expect($staffTyped->refresh()->shop_type)->toBe(\App\Enums\CRM\Customer\CustomerShopTypeEnum::SPA_WELLNESS)
        ->and($staffTyped->shop_type_source)->toBe(\App\Enums\CRM\Customer\CustomerShopTypeSourceEnum::STAFF)
        ->and($nothingToGoOn->refresh()->shop_type)->toBeNull()
        ->and($nothingToGoOn->data['shop_type_inference']['result'])->toBe('no_evidence');
});

test('language reach counts customers by their root web user language, else the shop language, with their invoiced sales', function () {
    $other = \App\Models\Helpers\Language::whereIn('code', ['de', 'fr', 'es'])->where('id', '!=', $this->shop->language_id)->orderBy('code')->first();
    $reach = fn () => collect(\App\Actions\Catalogue\Shop\UI\GetShopLanguageReach::run($this->shop->refresh(), false)['languages'])->keyBy('code');
    $main  = $this->shop->language->code;

    $before = $reach();

    StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

    $speaker = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $webUser = StoreWebUser::make()->action($speaker, ['email' => 'reach-'.$speaker->id.'@mail.com', 'username' => 'reach-'.$speaker->id, 'password' => 'password']);
    $webUser->update(['language_id' => $other->id, 'is_root' => true]);

    $invoice = StoreInvoice::make()->action($speaker, \App\Models\Accounting\Invoice::factory()->definition());
    DB::table('invoices')->where('id', $invoice->id)->update(['type' => 'invoice', 'in_process' => false, 'net_amount' => 120.5, 'date' => now()->subDays(3), 'deleted_at' => null]);

    $after = $reach();

    expect($after[$main]['customers'])->toBe(($before[$main]['customers'] ?? 0) + 1)
        ->and($after[$other->code]['customers'])->toBe(($before[$other->code]['customers'] ?? 0) + 1)
        ->and($after[$other->code]['web_users'])->toBe(($before[$other->code]['web_users'] ?? 0) + 1)
        ->and($after[$other->code]['customers_new_30d'])->toBe(($before[$other->code]['customers_new_30d'] ?? 0) + 1)
        ->and($after[$other->code]['invoices_30d'])->toBe(($before[$other->code]['invoices_30d'] ?? 0) + 1)
        ->and($after[$other->code]['sales_12m'])->toBe(round(($before[$other->code]['sales_12m'] ?? 0) + 120.5, 2))
        ->and($after[$other->code]['customers_route']['parameters']['filter[language]'])->toBe($other->code);
});

test('language reach counts open channels per platform in the shop language while channel languages are off', function () {
    $main     = $this->shop->language->code;
    $channels = fn () => \App\Actions\Catalogue\Shop\UI\GetShopLanguageReach::run($this->shop->refresh(), false)['channels'];
    $before   = $channels();

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $platform = \App\Models\Dropshipping\Platform::where('type', 'manual')->first();
    $channel  = \App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel::make()->action($customer, $platform, ['reference' => 'reach-'.$customer->id]);
    $other    = \App\Models\Helpers\Language::where('id', '!=', $this->shop->language_id)->first();
    DB::table('customer_sales_channels')->where('id', $channel->id)->update(['status' => 'open', 'deleted_at' => null, 'number_portfolios' => 7, 'language_id' => $other->id]);

    $after = $channels();
    $cell  = fn (array $data) => collect($data['matrix'])->first(fn ($row) => $row['type'] === 'manual' && $row['code'] === $main);

    expect(collect($after['by_platform'])->firstWhere('type', 'manual')['channels'])->toBe((collect($before['by_platform'])->firstWhere('type', 'manual')['channels'] ?? 0) + 1)
        ->and($cell($after)['products'])->toBe(($cell($before)['products'] ?? 0) + 7)
        ->and(collect($after['by_language'])->firstWhere('code', $other->code))->toBeNull();
});

test('dropshipping customers list shows the language and open channels of each customer and filters by language', function () {
    $original = DB::table('shops')->where('id', $this->shop->id)->value('type');
    DB::table('shops')->where('id', $this->shop->id)->update(['type' => ShopTypeEnum::DROPSHIPPING->value]);

    try {
        $other   = \App\Models\Helpers\Language::whereIn('code', ['de', 'fr', 'es'])->where('id', '!=', $this->shop->language_id)->orderBy('code')->first();
        $plain   = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
        $speaker = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
        StoreWebUser::make()->action($speaker, ['email' => 'lang-'.$speaker->id.'@mail.com', 'username' => 'lang-'.$speaker->id, 'password' => 'password'])
            ->update(['language_id' => $other->id, 'is_root' => true]);
        $channel = \App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel::make()->action($speaker, \App\Models\Dropshipping\Platform::where('type', 'shopify')->first(), ['reference' => 'lang-'.$speaker->id]);
        DB::table('customer_sales_channels')->where('id', $channel->id)->update(['status' => 'open', 'deleted_at' => null]);

        $rows = function (array $query) {
            $response = $this->get(route('grp.org.shops.show.crm.customers.index', array_merge([$this->organisation->slug, $this->shop->slug], $query)))->assertOk();

            return collect($response->original->getData()['page']['props']['customers']['data'])->keyBy('id');
        };

        $filtered = $rows(['filter' => ['language' => $other->code]]);
        $row      = $filtered[$speaker->id];

        expect($filtered)->not->toHaveKey($plain->id)
            ->and($row['language_code'])->toBe($other->code)
            ->and($row['channel_platforms'][0]['type'])->toBe('shopify')
            ->and($row['channel_platforms'][0]['languages'])->toBe([])
            ->and($row['channel_platforms'][0]['logo'])->not->toBeNull()
            ->and($rows(['filter' => ['language' => $this->shop->language->code]])[$plain->id]['language_code'])->toBe($this->shop->language->code);

        $csv = $this->get(route('grp.org.shops.show.crm.customers.export', [$this->organisation->slug, $this->shop->slug, 'type' => 'csv', 'filter' => ['language' => $other->code]]))
            ->assertOk()->streamedContent();

        expect($csv)->toContain($speaker->reference)
            ->and($csv)->not->toContain($plain->reference);
    } finally {
        DB::table('shops')->where('id', $this->shop->id)->update(['type' => $original]);
    }
});

test('dropshipping shop dashboard loads the language reach only when asked for, and other shops never offer it', function () {
    $original = DB::table('shops')->where('id', $this->shop->id)->value('type');
    $url      = route('grp.org.shops.show.dashboard.show', [$this->organisation->slug, $this->shop->slug]);

    try {
        $page = $this->get($url)->assertOk()->original->getData()['page'];
        expect($page['props']['dashboard']['super_blocks'][0]['language_reach_enabled'] ?? false)->toBeFalse();

        DB::table('shops')->where('id', $this->shop->id)->update(['type' => ShopTypeEnum::DROPSHIPPING->value]);

        $page = $this->get($url)->assertOk()->original->getData()['page'];
        expect($page['props']['dashboard']['super_blocks'][0]['language_reach_enabled'])->toBeTrue()
            ->and($page['props'])->not->toHaveKey('language_reach');

        $reach = $this->get($url, [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => $page['component'],
            'X-Inertia-Partial-Data'      => 'language_reach',
        ])->assertOk()->json('props.language_reach');

        expect(collect($reach['languages'])->firstWhere('is_main', true)['code'])->toBe($this->shop->language->code)
            ->and(collect($reach['channels']['platforms'])->pluck('type')->last())->toBe('manual');
    } finally {
        DB::table('shops')->where('id', $this->shop->id)->update(['type' => $original]);
    }
});

test('the google ads connect callback refuses a state aiku did not issue', function () {
    $this->get(route('google_ads.callback', ['state' => $this->shop->id, 'code' => 'any']))->assertForbidden();

    $expired = \Illuminate\Support\Facades\Crypt::encryptString($this->shop->id.'|'.now()->subMinute()->timestamp);
    $this->get(route('google_ads.callback', ['state' => $expired, 'code' => 'any']))->assertForbidden();

    expect(data_get($this->shop->refresh()->settings, 'google_ads.refresh_token'))->not->toBe('any');
});

test('the google ads connect link carries a state only aiku can issue', function () {
    Config::set('services.google_ads.client_id', 'client-id');
    Config::set('services.google_ads.client_secret', 'client-secret');

    $authUrl = \App\Actions\CRM\Customer\GoogleAds\ConnectShopGoogleAds::make()->handle($this->shop);
    parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $query);

    expect(\Illuminate\Support\Facades\Crypt::decryptString($query['state']))->toStartWith($this->shop->id.'|');

    $userId = auth()->id();
    auth()->forgetGuards();
    $callback = \App\Actions\CRM\Customer\GoogleAds\CallbackShopGoogleAds::make();
    $shop     = (fn () => $this->shopFromGoogleAdsState($query['state']))->call($callback);

    expect($shop->id)->toBe($this->shop->id)
        ->and($userId)->not->toBeNull()
        ->and(auth()->id())->toBe($userId);
});

test('customers won back and new customers are counted per month and the month is locked', function () {
    $refresh  = \App\Actions\CRM\WonBackCustomer\RefreshWonBackCustomers::make();
    $timezone = $this->organisation->timezone->name;
    $customer = fn (array $data = []) => tap(StoreCustomer::make()->action($this->shop, Customer::factory()->definition()), fn (Customer $customer) => $customer->updateQuietly(['is_staff' => false, ...$data]));
    $order    = function (Customer $customer, string $at, float $net, string $state = 'dispatched') use ($timezone): int {
        $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, ['reference' => 'WB'.\Illuminate\Support\Str::random(10)]);
        DB::table('orders')->where('id', $order->id)->update(['submitted_at' => \Illuminate\Support\Carbon::parse($at, $timezone)->utc(), 'state' => $state, 'org_net_amount' => $net]);

        return $order->id;
    };

    $this->travelTo(\Illuminate\Support\Carbon::parse('2031-05-20 12:00', $timezone));

    $wonBack = $customer();
    $order($wonBack, '2030-11-10 10:00', 20);
    $order($wonBack, '2031-04-01 10:00', 300, 'cancelled');
    $counted = $order($wonBack, '2031-05-09 10:00', 150);
    $order($wonBack, '2031-05-11 10:00', 400);

    $tooSoon = $customer();
    $order($tooSoon, '2030-11-11 10:00', 200);
    $order($tooSoon, '2031-05-09 10:00', 200);

    $small = $customer();
    $order($small, '2030-01-01 10:00', 200);
    $order($small, '2031-05-09 10:00', 149.99);

    $staff = $customer(['is_staff' => true]);
    $order($staff, '2030-01-01 10:00', 200);
    $order($staff, '2031-05-09 10:00', 200);

    $new = $customer();
    $order($new, '2031-05-01 00:30', 200);

    $previousMonth = $customer();
    $order($previousMonth, '2031-04-30 23:30', 200);

    $moved = $customer(['email' => 'moved-shopper@example.com']);
    $order($moved, '2031-04-15 10:00', 200);
    $movedTo = $customer();
    DB::table('customers')->where('id', $movedTo->id)->update(['email' => 'Moved-Shopper@example.com']);
    $order($movedTo, '2031-05-09 10:00', 200);

    $refresh->handle($this->organisation, \Illuminate\Support\Carbon::parse('2031-05-01'));

    $month = \App\Models\CRM\WonBackCustomerMonth::where('shop_id', $this->shop->id)->where('month', '2031-05-01')->sole();
    expect($month->customers()->where('is_new', false)->pluck('order_id')->all())->toBe([$counted])
        ->and($month->customers()->where('is_new', false)->sole()->days_since_previous)->toBe(180)
        ->and($month->customers()->where('is_new', true)->pluck('customer_id')->all())->toBe([$new->id])
        ->and([$month->number_won_back, $month->number_new, $month->locked_at])->toBe([1, 1, null]);

    $this->travelTo(\Illuminate\Support\Carbon::parse('2031-06-03 23:59', $timezone));
    $refresh->handle($this->organisation, \Illuminate\Support\Carbon::parse('2031-05-01'));
    expect($month->refresh()->locked_at)->toBeNull();

    $this->travelTo(\Illuminate\Support\Carbon::parse('2031-06-04 00:01', $timezone));
    $refresh->handle($this->organisation, \Illuminate\Support\Carbon::parse('2031-05-01'));
    expect($month->refresh()->locked_at)->not->toBeNull();

    DB::table('orders')->where('id', $counted)->update(['state' => 'cancelled']);
    $refresh->handle($this->organisation, \Illuminate\Support\Carbon::parse('2031-05-01'));
    expect($month->refresh()->number_won_back)->toBe(1)
        ->and($month->customers()->where('is_new', false)->pluck('order_id')->all())->toBe([$counted]);

    DB::table('orders')->where('customer_id', $wonBack->id)->where('org_net_amount', 400)->update(['state' => 'cancelled']);
    $order($wonBack, '2031-06-02 10:00', 500);
    DB::table('orders')->where('customer_id', $new->id)->update(['submitted_at' => \Illuminate\Support\Carbon::parse('2031-06-02 10:00', $timezone)->utc()]);
    $lateReturn = $customer();
    $order($lateReturn, '2030-01-01 10:00', 200);
    $order($lateReturn, '2031-06-02 10:00', 200);
    $refresh->handle($this->organisation, \Illuminate\Support\Carbon::parse('2031-05-01'));
    $june = \App\Models\CRM\WonBackCustomerMonth::where('shop_id', $this->shop->id)->where('month', '2031-06-01')->sole();
    expect($june->customers()->whereIn('customer_id', [$wonBack->id, $new->id, $lateReturn->id])->pluck('customer_id')->all())->toBe([$lateReturn->id]);

    $parameters = [$this->organisation->slug, $this->shop->slug];
    $this->withoutVite();
    $this->get(route('grp.org.shops.show.dashboard.customers_won_back', [...$parameters, 'month' => '2031-05']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Reports/WonBackCustomers')
            ->where('selectedMonth', '2031-05')
            ->where('months', fn ($months) => collect($months)->firstWhere('month', '2031-05')['is_locked'] === true)
            ->has('data.data', 1)
            ->where('data.data.0.days_since_previous', 180));
    $this->get(route('grp.org.reports.customers-won-back', [$this->organisation->slug, 'year' => 2031]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Reports/WonBackCustomersReport')
            ->where('data.data', fn ($shops) => (int) collect($shops)->firstWhere('slug', $this->shop->slug)['month_5'] === 1));

    DB::table('shops')->where('id', $this->shop->id)->update(['state' => 'closed']);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2031-07-04 00:01', $timezone));
    $refresh->handle($this->organisation, \Illuminate\Support\Carbon::parse('2031-05-01'));
    expect($june->refresh()->locked_at)->not->toBeNull();
    DB::table('shops')->where('id', $this->shop->id)->update(['state' => 'open']);

    $outsider = new class () extends \App\Models\SysAdmin\User {
        public bool $seesShop = false;

        public function canSeeShop(\App\Models\Catalogue\Shop $shop): bool
        {
            return $this->seesShop;
        }

        public function authTo(string|array $permission): bool
        {
            return false;
        }
    };
    $page    = \App\Actions\CRM\WonBackCustomer\UI\IndexWonBackCustomers::make();
    $request = \Lorisleiva\Actions\ActionRequest::create('/');
    $request->setUserResolver(fn () => $outsider);
    (function () use ($request, $outsider) {
        $this->shop         = \App\Models\Catalogue\Shop::first();
        $this->organisation = $this->shop->organisation;
        expect($this->authorize($request))->toBeFalse();
        $outsider->seesShop = true;
        expect($this->authorize($request))->toBeTrue()
            ->and($this->canSeeCustomers($request))->toBeFalse();
    })->call($page);

    $this->travelBack();
});
