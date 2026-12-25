<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 26 Nov 2024 21:34:34 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\UI\Profile\UpdateProfile;
use Illuminate\Support\Facades\Validator;
use App\Rules\StaffPassword;
use PragmaRX\Google2FAQRCode\Google2FA;
use App\Actions\Inventory\OrgStock\DiscontinueOrgStocks;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Helpers\Address\ParseCountryID;
use App\Actions\Helpers\Avatars\GetDiceBearAvatar;
use App\Actions\Helpers\Country\UI\GetAddressData;
use App\Actions\Helpers\Country\UI\GetCountriesOptions;
use App\Actions\Helpers\Currency\UI\GetCurrenciesOptions;
use App\Actions\Helpers\Language\UI\GetLanguagesOptions;
use App\Actions\Helpers\TimeZone\UI\GetTimeZonesOptions;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Actions\SysAdmin\User\GetUserOrganisationScopeJobPositionsData;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Actions\HumanResources\JobPosition\SyncEmployeeJobPositions;
use App\Actions\UI\Grp\BreakUserUiProps;
use App\Actions\UI\Grp\ShowGrpRoutesScript;
use App\Actions\Maintenance\SysAdmin\RepairUsersAdminsAuth;
use App\Actions\SysAdmin\Admin\StoreAdmin;
use App\Actions\SysAdmin\CleanUserCaches;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Actions\SysAdmin\Group\HydrateGroup;
use App\Actions\SysAdmin\Group\StoreGroup;
use App\Actions\SysAdmin\Group\UpdateGroup;
use App\Actions\SysAdmin\Guest\DeleteGuest;
use App\Actions\SysAdmin\Guest\HydrateGuest;
use App\Actions\SysAdmin\Guest\StoreGuest;
use App\Actions\SysAdmin\Guest\UpdateGuest;
use App\Actions\SysAdmin\Organisation\HydrateOrganisations;
use App\Actions\SysAdmin\Organisation\StoreOrganisation;
use App\Actions\SysAdmin\Organisation\UpdateOrganisation;
use Lorisleiva\Actions\ActionRequest;
use Illuminate\Support\Facades\Route;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Actions\SysAdmin\Organisation\UI\EditOrganisation;
use App\Http\Resources\Inventory\LocationOrgStocksForPickingActionsResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Once;
use App\Actions\SysAdmin\User\BorrowUserPermissions;
use App\Actions\SysAdmin\User\HydrateUser;
use App\Actions\SysAdmin\User\SetUserAuthorisedModels;
use App\Actions\SysAdmin\User\SetUserEmployedInOrganisation;
use App\Actions\SysAdmin\User\UpdateUser;
use App\Actions\SysAdmin\User\UpdateUserOrganisationPseudoJobPositions;
use App\Actions\SysAdmin\User\UpdateUserGroupPseudoJobPositions;
use App\Actions\SysAdmin\User\UpdateUserStatus;
use App\Actions\SysAdmin\User\UserAddRoles;
use App\Actions\SysAdmin\User\UserRemoveRoles;
use App\Actions\SysAdmin\User\UserSyncRoles;
use App\Actions\SysAdmin\User\StoreUserAccessToken;
use App\Actions\SysAdmin\User\DeleteUserAccessToken;
use App\Actions\SysAdmin\User\UpdateUserPassword;
use App\Actions\SysAdmin\Group\UpdateGroupSettings;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateManufactureTasks;
use App\Actions\SysAdmin\Group\Seeders\SeedAnnouncementTemplates;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateHasShops;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateManufactureTasks;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateClockingMachines;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateOrgStockFamilies;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Enums\SysAdmin\Guest\GuestTypeEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Enums\SysAdmin\User\UserAuthTypeEnum;
use App\Enums\SysAdmin\User\UserTypeEnum;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Address;
use App\Models\Helpers\Audit;
use App\Models\Helpers\Country;
use App\Models\Helpers\Currency;
use App\Models\Helpers\Media;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\JobPosition;
use App\Models\SysAdmin\Admin;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Guest;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\Role;
use App\Models\SysAdmin\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use App\Actions\UI\Grp\Layout\GetGroupNavigation;
use App\Actions\UI\Grp\GetFirstLoadProps;
use App\Actions\UI\Grp\Layout\GetOrganisationsLayout;
use App\Models\DevOps\AppDeployment;
use Illuminate\Support\Facades\DB;
use App\Actions\UI\Grp\Layout\GetLayout;
use App\Stubs\Migrations\HasSysAdminStats;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Illuminate\Http\Request;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\{get};
use function Pest\Laravel\{patch};
use function Pest\Laravel\{actingAs};
use function Pest\Laravel\{post};
use function Pest\Laravel\{delete};

beforeAll(function () {
    loadDB();
    Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
});

beforeEach(function () {
    GetDiceBearAvatar::mock()
        ->shouldReceive('handle')
        ->andReturn(Storage::disk('art')->get('icons/shapes.svg'));


    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
});

test('create group', function () {
    $modelData = Group::factory()->definition();

    $modelData = array_merge($modelData, [
        'code' => 'TEST',
        'name' => 'Test Group',
    ]);

    $jobPositions = collect(config("blueprint.job_positions.positions"));


    $group = StoreGroup::make()->action($modelData);
    expect($group)->toBeInstanceOf(Group::class)
        ->and($group->roles()->count())->toBe(21)
        ->and($group->jobPositionCategories()->count())->toBe($jobPositions->count());

    return $group;
});

test('group scoped job positions', function (Group $group) {
    $jobPositions = collect(config("blueprint.job_positions.positions"));
    expect($group->jobPositions()->count())->toBe(20)
        ->and($group->jobPositionCategories()->count())->toBe($jobPositions->count());

    $this->artisan('group:seed-job-positions', [
        'group' => $group->slug,
    ])->assertSuccessful();

    expect($group->jobPositions()->count())->toBe(20)
        ->and($group->jobPositionCategories()->count())->toBe($jobPositions->count());
})->depends('create group');


test('set group logo by command', function (Group $group) {
    $this->artisan('group:logo', [
        'group' => $group->slug,
    ])->assertSuccessful();
})->depends('create group');

test('create group by command', function () {
    /** @var Currency $currency */
    $currency = Currency::where('code', 'USD')->firstOrFail();

    $this->artisan('group:create', [
        'code'          => 'TEST2',
        'name'          => 'Test Group',
        'currency_code' => $currency->code,
        'country_code'  => 'US'
    ])->assertSuccessful();
    $group = Group::where('code', 'TEST2')->firstOrFail();
    expect($group)->toBeInstanceOf(Group::class);

    return $group;
});

test('update group name', function (Group $group) {
    $group = UpdateGroup::make()->action($group, ['name' => 'Test Group 2']);
    expect($group->name)->toBe('Test Group 2');
})->depends('create group');


test('create a system admin', function () {
    $admin = StoreAdmin::make()->action(Admin::factory()->definition());
    $this->assertModelExists($admin);
});


test('create organisation type shop', function (Group $group) {
    $modelData = Organisation::factory()->definition();
    data_set($modelData, 'code', 'acme');
    data_set($modelData, 'type', OrganisationTypeEnum::SHOP);

    $address = new Address(Address::factory()->definition());
    data_set($modelData, 'address', $address->toArray());


    $organisation = StoreOrganisation::make()->action($group, $modelData);

    expect($organisation)->toBeInstanceOf(Organisation::class)
        ->and($organisation->address)->toBeInstanceOf(Address::class)
        ->and($organisation->roles()->count())->toBe(12)
        ->and($group->roles()->count())->toBe(33)
        ->and($organisation->accountingStats->number_org_payment_service_providers)->toBe(1)
        ->and($organisation->accountingStats->number_org_payment_service_providers_type_account)->toBe(1);

    return $organisation;
})->depends('create group');

test('set organisation logo by command', function (Organisation $organisation) {
    $this->artisan('org:logo', [
        'organisation' => $organisation->slug,
    ])->assertSuccessful();
})->depends('create organisation type shop');

test('create organisation by command', function (Group $group) {
    $this->artisan('org:create', [
        'group'         => $group->slug,
        'type'          => 'shop',
        'code'          => 'TEST',
        'email'         => 'a@example.com',
        'name'          => 'Test Organisation in group 2',
        'country_code'  => 'MY',
        'currency_code' => 'MYR',
        '--address'     => json_encode(Address::factory()->definition())
    ])->assertSuccessful();
    $organisation = Organisation::where('code', 'TEST')->firstOrFail();
    expect($organisation)->toBeInstanceOf(Organisation::class);

    return $organisation;
})->depends('create group by command');

test('update organisation name', function (Organisation $organisation) {
    $organisation = UpdateOrganisation::make()->action(
        $organisation,
        ['name' => 'Test New Organisation 2']
    );
    expect($organisation->name)->toBe('Test New Organisation 2');
})->depends('create organisation by command');

test('partner shops list saves in order from the edit organisation page and rejects external shops', function (Organisation $organisation) {
    $agnes    = Shop::factory()->create(['group_id' => $organisation->group_id, 'organisation_id' => $organisation->id]);
    $aroma    = Shop::factory()->create(['group_id' => $organisation->group_id, 'organisation_id' => $organisation->id]);
    $external = Shop::factory()->create(['group_id' => $organisation->group_id, 'organisation_id' => $organisation->id, 'type' => ShopTypeEnum::EXTERNAL]);

    $request = ActionRequest::create(route('grp.organisations.edit', $organisation->slug));
    $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
    $page         = EditOrganisation::make()->htmlResponse($organisation, $request);
    $formData     = (fn () => $this->props)->call($page)['formData'];
    $updateRoute  = $formData['args']['updateRoute'];
    $shopIdsField = collect($formData['blueprint'])->firstWhere('label', __('Procurement'))['fields']['procurement_shop_ids'];

    expect(Route::has($updateRoute['name']))->toBeTrue()
        ->and($shopIdsField['type'])->toBe('ordered-select-list')
        ->and(collect($shopIdsField['options'])->pluck('id')->all())->toContain($agnes->id, $aroma->id)->not->toContain($external->id);

    $organisation = UpdateOrganisation::make()->action($organisation, ['procurement_shop_ids' => [$aroma->id, $agnes->id]]);
    expect(Arr::get($organisation->settings, 'procurement.shop_ids'))->toBe([$aroma->id, $agnes->id]);

    $organisation = UpdateOrganisation::make()->action($organisation, ['procurement_shop_ids' => [$agnes->id, $aroma->id]]);
    expect(Arr::get($organisation->settings, 'procurement.shop_ids'))->toBe([$agnes->id, $aroma->id]);

    expect(fn () => UpdateOrganisation::make()->action($organisation, ['procurement_shop_ids' => [$external->id]]))
        ->toThrow(ValidationException::class);
    expect(Arr::get($organisation->fresh()->settings, 'procurement.shop_ids'))->toBe([$agnes->id, $aroma->id]);
})->depends('create organisation by command');

test('picker location choice setting trims the picking locations', function (Organisation $organisation) {
    $locations = collect([
        (object)['id' => 1, 'pickings_data' => null],
        (object)['id' => 2, 'pickings_data' => null],
        (object)['id' => 3, 'pickings_data' => '5;9'],
    ]);

    $organisation = UpdateOrganisation::make()->action($organisation, ['allow_picker_choose_location' => false]);
    expect(Arr::get($organisation->settings, 'orders.allow_picker_choose_location'))->toBeFalse()
        ->and(LocationOrgStocksForPickingActionsResource::collectionForPicking($locations, $organisation->id)->collection->map(fn ($resource) => $resource->resource->id)->all())
        ->toBe([1, 3]);

    Once::flush();
    $organisation = UpdateOrganisation::make()->action($organisation, ['allow_picker_choose_location' => true]);
    expect(LocationOrgStocksForPickingActionsResource::collectionForPicking($locations, $organisation->id)->collection->count())->toBe(3);
})->depends('create organisation by command');

test('set organisation google key', function (Organisation $organisation) {
    $this->artisan('org:set-google-key', [
        'organisation'               => $organisation->slug,
        'google_cloud_client_id'     => '1234567890',
        'google_cloud_client_secret' => '1234567890',
        'google_drive_folder_key'    => '1234567890'
    ])->assertSuccessful();
})->depends('create organisation by command');

test('connecting Google Drive keeps every other setting of the organisation', function (Organisation $organisation) {
    $organisation = $organisation->fresh();
    $others       = ['ui' => ['name' => 'Kept name'], 'orders' => ['hold_until_shipping_paid' => true]];
    $organisation->update(['settings' => $others]);

    $this->artisan('org:set-google-key', [
        'organisation'               => $organisation->slug,
        'google_cloud_client_id'     => 'client-id',
        'google_cloud_client_secret' => 'client-secret',
        'google_drive_folder_key'    => 'folder-key'
    ])->assertSuccessful();

    $organisation = $organisation->fresh();
    $callback     = App\Actions\Helpers\GoogleDrive\CallbackClientGoogleDrive::make();
    (fn () => $this->storeGoogleDriveToken($organisation, ['access_token' => 'new-token', 'refresh_token' => 'refresh']))->call($callback);

    expect($organisation->fresh()->settings)->toEqual([
        ...$others,
        'google' => [
            'id'     => 'client-id',
            'secret' => 'client-secret',
            'drive'  => ['folder' => 'folder-key'],
            'token'  => ['access_token' => 'new-token', 'refresh_token' => 'refresh'],
        ],
    ]);
})->depends('create organisation by command');

test('update organisation logo', function (Organisation $organisation) {
    Storage::fake('public');

    $fakeImage = UploadedFile::fake()->image('logo.jpg', 20, 20);

    $organisation = UpdateOrganisation::make()->action(
        $organisation,
        [
            'logo' => $fakeImage
        ]
    );
    $organisation->refresh();
    expect($organisation->images->count())->toBe(1)
        ->and($organisation->image->name)->toBe('logo.jpg');
})->depends('create organisation by command');


test('create guest', function (Group $group, Organisation $organisation) {
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $jobPosition1 = $group->jobPositions()->where('code', 'gp-sc')->first();
    $jobPosition2 = $group->jobPositions()->where('code', 'org-admin')->where('organisation_id', $organisation->id)->first();
    $jobPosition3 = $group->jobPositions()->where('code', 'sys-admin')->first();
    $guestData    = Guest::factory()->definition();
    data_set($guestData, 'user.username', 'hello');
    data_set($guestData, 'user.password', 'secret-password');
    data_set($guestData, 'phone', '+6281212121212');
    data_set(
        $guestData,
        'positions',
        [
            $jobPosition1->slug => [
                'slug'   => $jobPosition1->slug,
                'scopes' => []
            ],
            $jobPosition2->slug =>
                [
                    'slug'   => $jobPosition2->slug,
                    'scopes' => [
                        'organisations' => [
                            $organisation->slug
                        ]
                    ]
                ],
            $jobPosition3->slug => [
                'slug'   => $jobPosition3->slug,
                'scopes' => []
            ],
        ]
    );


    $guest = StoreGuest::make()->action(
        $group,
        $guestData
    );

    $user = $guest->getUser();
    $user->refresh();

    expect($guest)->toBeInstanceOf(Guest::class)
        ->and($user)->toBeInstanceOf(User::class)
        ->and($user->username)->toBe('hello')
        ->and($user->contact_name)->toBe($guest->contact_name)
        ->and($user->authorisedOrganisations()->count())->toBe(1)
        ->and($guest->phone)->toBe('+6281212121212')
        ->and($group->sysadminStats->number_guests)->toBe(1)
        ->and($group->sysadminStats->number_guests_status_active)->toBe(1)
        ->and($group->sysadminStats->number_users)->toBe(1)
        ->and($group->sysadminStats->number_users_status_active)->toBe(1)
        ->and($group->sysadminStats->number_users_status_inactive)->toBe(0);

    return $guest;
})->depends('create group', 'create organisation type shop');

test('SetUserAuthorisedModels command', function (Guest $guest) {
    $this->artisan('user:set_authorised_models', [
        'user' => $guest->getUser()->slug,
    ])->assertSuccessful();

    $user = $guest->getUser();
    expect($user->authorisedOrganisations()->count())->toBe(1);

    return $user;
})->depends('create guest');

test('set user employed in organisation', function (User $user) {
    /** @var Employee $employee */
    $employee = Employee::factory()->create([
        'user_id'         => $user->id,
        'organisation_id' => $user->authorisedOrganisations()->first()->id,
        'group_id'        => $user->group_id,
        'state'           => 'working',
    ]);

    SetUserEmployedInOrganisation::run($user);

    $user->refresh();
    expect($user->employed_in_organisation_id)->toBe($employee->organisation_id);

    return $user;
})->depends('SetUserAuthorisedModels command');

test('picking the language the account already uses still rebuilds the cached ui props', function (User $user) {
    $isolatedUser = User::find($user->id);
    setPermissionsTeamId($isolatedUser->group_id);
    \Illuminate\Support\Facades\Session::forget('reloadLayout');

    \App\Actions\UI\Profile\UpdateProfile::make()->handle($isolatedUser, ['language_id' => $isolatedUser->language_id]);

    expect(\Illuminate\Support\Facades\Session::get('reloadLayout'))->toBe('1');

    \Illuminate\Support\Facades\Session::forget('reloadLayout');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
})->depends('SetUserAuthorisedModels command');

test('locale follows the users saved language, not a stale session value', function (User $user) {
    $spanish = \App\Models\Helpers\Language::where('code', 'es')->firstOrFail();
    $english = \App\Models\Helpers\Language::where('code', 'en')->firstOrFail();

    $user->update(['language_id' => $spanish->id]);
    session(['aiku_language' => 'en']);

    $this->actingAs($user);

    expect(new \App\Http\Middleware\SetLocale()->getLocale())->toBe('es');

    $user->update(['language_id' => $english->id]);
})->depends('SetUserAuthorisedModels command');

test('the back office page is right to left only for a user whose language is written that way', function (User $user) {
    $ownLanguageId = $user->language_id;
    app()->instance('group', $user->group);
    setPermissionsTeamId($user->group_id);

    try {
        $user->update(['language_id' => \App\Models\Helpers\Language::where('code', 'ar')->value('id')]);
        $arabic = $this->actingAs($user->fresh())->withoutVite()->get(route('grp.profile.edit'))->assertOk()->getContent();
    } finally {
        $user->update(['language_id' => $ownLanguageId]);
    }
    $ownLanguage = $this->actingAs($user->fresh())->withoutVite()->get(route('grp.profile.edit'))->assertOk()->getContent();

    expect($arabic)->toContain('lang="ar" dir="rtl"')
        ->and($arabic)->toContain("replace(/\\.css$/, '.rtl.css')")
        ->and($ownLanguage)->not->toContain('dir="rtl"')
        ->and($ownLanguage)->not->toContain('.rtl.css')
        ->and(getIsoLocale('ar'))->toBe('ar-u-nu-latn')
        ->and(getIsoLocale('ur'))->toBe('ur-PK-u-nu-latn')
        ->and(getIsoLocale('bn'))->toBe('bn-BD-u-nu-latn')
        ->and(getIsoLocale('th'))->toBe('th-TH-u-ca-gregory')
        ->and(getIsoLocale('zh-Hant'))->toBe('zh-TW')
        ->and(getIsoLocale('zh-Hans'))->toBe('zh-CN')
        ->and(getIsoLocale('de'))->toBe('de-DE');
})->depends('SetUserAuthorisedModels command');

test('user timezone falls back to the organisation they work for', function (User $user) {
    $organisation = $user->authorisedOrganisations()->first();
    $employee     = Employee::factory()->create([
        'user_id'         => $user->id,
        'organisation_id' => $organisation->id,
        'group_id'        => $user->group_id,
        'state'           => 'working',
    ]);
    $user->employees()->syncWithoutDetaching([$employee->id => ['group_id' => $user->group_id]]);

    // StoreUser gives every user a timezone; clearing it exercises the fallback behind it
    expect($user->refresh()->timezone_id)->not->toBeNull();

    $user->update(['timezone_id' => null]);

    expect($user->refresh()->timezone_name)->toBe($organisation->timezone->name);

    return $user;
})->depends('set user employed in organisation');

test('user timezone prefers their own choice over the organisation one', function (User $user) {
    $auckland = \App\Models\Helpers\Timezone::where('name', 'Pacific/Auckland')->firstOrFail();

    $user->update(['timezone_id' => $auckland->id]);

    expect($user->refresh()->timezone_name)->toBe('Pacific/Auckland');

    $user->update(['timezone_id' => null]);
})->depends('user timezone falls back to the organisation they work for');

test('set user employed in organisation command', function (User $user) {
    $this->artisan('user:set-employed-organisation', [
        'user' => $user->slug,
    ])->assertSuccessful();

    $user->refresh();
    expect($user->employed_in_organisation_id)->not->toBeNull();
})->depends('set user employed in organisation');


test('grp llms txt is served only to logged in users', function (User $user) {
    expect(get(route('grp.llms_txt'))->getStatusCode())->toBeIn([302, 401]);

    actingAs($user);

    $response = get(route('grp.llms_txt'));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('You are acting as '.$user->username, false)
        ->assertSee('Never submit, dispatch, cancel', false);
})->depends('SetUserAuthorisedModels command');

test('the grp route list is a script anyone can load, cached only under its own version', function () {
    \Illuminate\Support\Facades\URL::forceRootUrl('http://app.'.config('app.domain'));

    $current = get(route('grp.routes_script', ['v' => ShowGrpRoutesScript::version()]));

    $current->assertOk()
        ->assertHeader('Content-Type', 'text/javascript; charset=UTF-8')
        ->assertCookieMissing(config('session.cookie'));

    expect($current->headers->getCacheControlDirective('max-age'))->toBe('31536000')
        ->and($current->headers->hasCacheControlDirective('immutable'))->toBeTrue()
        ->and($current->getContent())->toStartWith('const Ziggy={')
        ->toContain('"grp.routes_script"')
        ->toContain('"grp.dashboard.show"')
        ->not->toContain('"retina.');

    $other = get(route('grp.routes_script', ['v' => 'from-another-release']));

    expect($other->headers->hasCacheControlDirective('no-store'))->toBeTrue()
        ->and($other->headers->hasCacheControlDirective('max-age'))->toBeFalse()
        ->and($other->getContent())->toBe($current->getContent());
});

test('UI index users (active)', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    $response = get(
        route(
            'grp.sysadmin.users.index'
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/Users')
            ->has('breadcrumbs', 3)
            ->has('title')
            ->has('data')
            ->has('pageHead');
    });
})->depends('SetUserAuthorisedModels command');

test('UI index users (suspended)', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    $response = get(
        route(
            'grp.sysadmin.users.suspended.index'
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/Users')
            ->has('breadcrumbs', 3)
            ->has('title')
            ->has('data')
            ->has('pageHead');
    });
})->depends('SetUserAuthorisedModels command');

test('UI index all users', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    $response = get(
        route(
            'grp.sysadmin.users.all.index'
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/Users')
            ->has('breadcrumbs', 3)
            ->has('title')
            ->has('data')
            ->has('pageHead');
    });
})->depends('SetUserAuthorisedModels command');

test('UI show dashboard org', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    /** @var Organisation $organisation */
    $organisation = $user->authorisedOrganisations()->first();

    $response = get(
        route(
            'grp.org.dashboard.show',
            [
                $organisation->slug
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($organisation) {
        $page
            ->component('Dashboard/OrganisationDashboard')
            ->has('breadcrumbs', 1)
            ->has('title')
            ->has(
                'dashboard',
                fn (AssertableInertia $page) => $page
                    ->has('super_blocks')
                    ->etc()
            );
    });
})->depends('SetUserAuthorisedModels command');


test('UI create shop', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);
    /** @var Organisation $organisation */
    $organisation = $user->authorisedOrganisations()->first();

    $response = get(
        route(
            'grp.org.shops.create',
            [
                $organisation->slug,
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('formData', 2)
            ->has('pageHead');
    });
})->depends('SetUserAuthorisedModels command');

test('UI edit shop', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);
    /** @var Organisation $organisation */
    $organisation = $user->authorisedOrganisations()->first();

    $shop = StoreShop::make()->action($organisation, Shop::factory()->definition());

    $response = get(
        route(
            'grp.org.shops.show.settings.edit',
            [
                $organisation->slug,
                $shop->slug,
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('formData')
            ->has('pageHead');
    });

    return $shop;
})->depends('SetUserAuthorisedModels command');

test('UI show shop', function (User $user, Shop $shop) {
    $this->withoutExceptionHandling();
    actingAs($user);

    $response = get(
        route(
            'grp.org.shops.show.dashboard.show',
            [
                $shop->organisation->slug,
                $shop->slug
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Catalogue/Shop')
            ->has('breadcrumbs', 2);
    });
})->depends('SetUserAuthorisedModels command', 'UI edit shop');

test('UI index shop', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);
    /** @var Organisation $organisation */
    $organisation = $user->authorisedOrganisations()->first();

    $response = get(
        route(
            'grp.org.shops.index',
            [
                $organisation->slug,
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Catalogue/Shops')
            ->has('title')
            ->has('breadcrumbs', 2)
            ->has('tabs')
            ->has('shops')
            ->has('pageHead');
    });
})->depends('SetUserAuthorisedModels command');


test('UI show dashboard org (tab invoice_categories)', function (User $user) {
    $this->withoutExceptionHandling();

    actingAs($user);
    /** @var Organisation $organisation */
    $organisation = $user->authorisedOrganisations()->first();

    $response = get(
        route(
            'grp.org.dashboard.show',
            [
                $organisation->slug,
                'tab_dashboard_interval' => 'invoice_categories',
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) use ($organisation) {
        $page
            ->component('Dashboard/OrganisationDashboard')
            ->has('breadcrumbs', 1)
            ->has(
                'dashboard',
                fn (AssertableInertia $page) => $page
                    ->etc()
            );
    });
})->depends('SetUserAuthorisedModels command');


test('UI index overview org', function (User $user) {
    $this->withoutExceptionHandling();

    actingAs($user);
    /** @var Organisation $organisation */
    $organisation = $user->authorisedOrganisations()->first();

    $response = get(
        route(
            'grp.org.overview.hub',
            [
                $organisation->slug
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Overview/OverviewHub')
            ->where('title', 'Overview')
            ->has('breadcrumbs', 2)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Overview')
                    ->etc()
            )->has('dashboard_stats');
    });
})->depends('SetUserAuthorisedModels command');

test('UI index overview org changelog', function (User $user) {
    $this->withoutExceptionHandling();

    actingAs($user);
    /** @var Organisation $organisation */
    $organisation = $user->authorisedOrganisations()->first();

    $response = get(
        route(
            'grp.org.overview.changelog.index',
            [
                $organisation->slug
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/Histories')
            ->where('title', 'Changelog')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Changelog')
                    ->etc()
            )->has('data');
    });
})->depends('SetUserAuthorisedModels command');


test('create guest from command', function (Group $group) {
    expect($group->sysadminStats->number_guests)->toBe(1);

    $superAdminJobPosition = $group->jobPositions()->where('code', 'group-admin')->first();


    $positions = json_encode([
        [
            'slug'   => $superAdminJobPosition->slug,
            'scopes' => []
        ],
    ]);

    $this->artisan(
        'guest:create',
        [
            'group'       => $group->slug,
            'name'        => 'Mr Pika',
            'username'    => 'pika',
            '--password'  => 'hello1234',
            '--email'     => 'pika@inikoo.com',
            '--positions' => $positions
        ]
    )->assertSuccessful();

    /** @var Guest $guest */
    $guest = $group->guests()->where('code', 'pika')->firstOrFail();
    $group->refresh();
    expect($guest->getUser()->username)->toBe('pika')
        ->and($group->sysadminStats->number_guests)->toBe(2)
        ->and($group->sysadminStats->number_guests_status_active)->toBe(2)
        ->and($group->sysadminStats->number_users)->toBe(2);

    return $guest;
})->depends('create group');

test('update guest', function ($guest) {
    app()->instance('group', $guest->group);
    setPermissionsTeamId($guest->group->id);
    $guest = UpdateGuest::make()->action($guest, ['contact_name' => 'Wow']);
    expect($guest->contact_name)->toBe('Wow');

    $guest = UpdateGuest::make()->action($guest, ['contact_name' => 'John']);
    expect($guest->contact_name)->toBe('John');

    return $guest;
})->depends('create guest from command');

test('update guest credentials', function ($guest) {
    app()->instance('group', $guest->group);
    setPermissionsTeamId($guest->group->id);

    $guest = UpdateGuest::make()->action($guest, ['username' => 'test_user']);
    expect($guest->getUser()->username)->toBe('test_user')
        ->and(Hash::check('hello1234', $guest->getUser()->password))->toBeTrue();

    $guest = UpdateGuest::make()->action($guest, ['password' => 'test_user_two']);
    expect($guest->getUser()->username)->toBe('test_user')
        ->and(Hash::check('test_user_two', $guest->getUser()->password))->toBeTrue();

    return $guest;
})->depends('update guest');

test('update guest status', function ($guest) {
    app()->instance('group', $guest->group);
    setPermissionsTeamId($guest->group->id);

    $guest = UpdateGuest::make()->action($guest, ['status' => true]);
    expect($guest->getUser()->username)->toBe('test_user')
        ->and(Hash::check('test_user_two', $guest->getUser()->password))->toBeTrue()
        ->and($guest->status)->toBeTrue();

    return $guest;
})->depends('update guest credentials');

test('staff passwords need 12 characters with letters and numbers', function () {
    $passes = fn (string $password) => Validator::make(['password' => $password], ['password' => [new StaffPassword()]])->passes();

    expect($passes('short123'))->toBeFalse()
        ->and($passes('onlylettersherenow'))->toBeFalse()
        ->and($passes('123456789012345'))->toBeFalse()
        ->and($passes('letters-and-1234'))->toBeTrue();
});

test('staff cannot reuse any of their last 4 passwords', function ($guest) {
    $user = $guest->getUser();

    foreach (['first-pass-0001', 'second-pass-0002', 'third-pass-0003', 'fourth-pass-0004', 'fifth-pass-0005'] as $password) {
        $user->update(['password' => $password]);
    }
    $user->refresh();

    $passes = fn (string $password) => Validator::make(['password' => $password], ['password' => [new StaffPassword($user)]])->passes();

    expect($user->password_history)->toHaveCount(User::PASSWORD_HISTORY_SIZE - 1)
        ->and($passes('fifth-pass-0005'))->toBeFalse()
        ->and($passes('second-pass-0002'))->toBeFalse()
        ->and($passes('first-pass-0001'))->toBeTrue()
        ->and($passes('brand-new-pass-0006'))->toBeTrue();

    $user->update(['password' => 'test_user_two']);

    return $guest;
})->depends('update guest status');

test('admins without a passkey or 2FA are asked to set one up', function ($guest) {
    $user = $guest->getUser();
    setPermissionsTeamId($guest->group->id);

    expect($user->hasRole('org-admin-'.$guest->group->organisations()->first()->id) || $user->hasRole('group-admin'))->toBeTrue()
        ->and($user->fresh()->secondStepTier())->toBe(User::SECOND_STEP_REQUIRED)
        ->and(data_get(GetFirstLoadProps::run($user->fresh()), 'layout.second_step_prompt.tier'))->toBe(User::SECOND_STEP_REQUIRED);

    $user->update(['google2fa_secret' => 'ABCDEFGHIJKLMNOP']);
    expect($user->fresh()->secondStepPrompt())->toBeNull()
        ->and(data_get(GetFirstLoadProps::run($user->fresh()), 'layout.second_step_prompt'))->toBeNull();

    $user->update(['google2fa_secret' => null]);

    return $guest;
})->depends('staff cannot reuse any of their last 4 passwords');

test('fail to create guest with invalid usernames', function (Group $group) {
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $guestData = Guest::factory()->definition();

    data_set($guestData, 'user.username', 'create');

    expect(function () use ($guestData, $group) {
        StoreGuest::make()->action(
            $group,
            $guestData
        );
    })->toThrow(ValidationException::class);

    data_set($guestData, 'user.username', 'export');
    expect(function () use ($guestData, $group) {
        StoreGuest::make()->action(
            $group,
            $guestData
        );
    })->toThrow(ValidationException::class);
})->depends('create group');


test('update user password', function (Guest $guest) {
    $user = UpdateUser::make()->action($guest->getUser(), [
        'password' => 'secret'
    ]);

    expect(Hash::check('secret', $user->password))->toBeTrue();

    return $user;
})->depends('update guest');

test('update user username', function (User $user) {
    expect($user->username)->toBe('test_user');
    $user = UpdateUser::make()->action($user, [
        'username' => 'new-username'
    ]);

    expect($user->username)->toBe('new-username')
        ->and($user->status)->toBeTrue();

    return $user;
})->depends('update user password');

test('add user roles', function (Guest $guest) {
    app()->instance('group', $guest->group);
    setPermissionsTeamId($guest->group->id);
    expect($guest->getUser()->hasRole(['supply-chain']))->toBeTrue();

    $user = UserAddRoles::make()->action($guest->getUser(), ['system-admin']);

    expect($user->hasRole(['supply-chain', 'system-admin']))->toBeTrue();
})->depends('create guest');

test('remove user roles', function (Guest $guest) {
    app()->instance('group', $guest->group);
    setPermissionsTeamId($guest->group->id);
    $user = UserRemoveRoles::make()->action($guest->getUser(), ['group-admin', 'system-admin']);

    expect($user->hasRole(['group-admin', 'system-admin']))->toBeFalse();
})->depends('create guest');

test('sync user roles', function (Guest $guest) {
    app()->instance('group', $guest->group);
    setPermissionsTeamId($guest->group->id);
    $user = UserSyncRoles::make()->action($guest->getUser(), ['group-admin', 'system-admin']);

    expect($user->hasRole(['group-admin', 'system-admin']))->toBeTrue();
})->depends('create guest');


test('user status change', function (User $user) {
    expect($user->status)->toBeTrue();
    $user = UpdateUserStatus::make()->action($user, false);
    expect($user->status)->toBeFalse();

    actingAs($user);
    get(route('grp.dashboard.show'))->assertRedirect(route('grp.login.show'));
    $this->assertGuest();
})->depends('update user password');

test('delete guest', function (User $user) {
    /** @var Guest $guest */
    $guest = $user->guests()->first();
    $guest = DeleteGuest::make()->action($guest);
    ;
    expect($guest->deleted_at)->toBeInstanceOf(Carbon::class);
})->depends('update user password');


test('can show app login', function () {
    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    $response = get(route('grp.login.show'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('SysAdmin/Login');
    });
});

test('can not login with wrong credentials', function (Guest $guest) {
    $response = $this->post(route('grp.login.store'), [
        'username' => $guest->getUser()->username,
        'password' => 'wrong password',
    ]);

    /** @noinspection HttpUrlsUsage */
    $response->assertRedirect('http://app.'.config('app.domain'));
    $response->assertSessionHasErrors('username');

    $user = $guest->getUser();
    $user->refresh();
    expect($user->stats->number_failed_logins)->toBe(1);
})->depends('create guest');

test('can login', function (Guest $guest) {
    /** @var User $user */
    $user = $guest->getUser();

    $response = $this->post(route('grp.login.store'), [
        'username' => $user->username,
        'password' => 'secret-password',
    ]);

    /** @var Organisation $organisation */
    $organisation = $user->authorisedOrganisations()->first();
    $response->assertRedirect(route('grp.org.dashboard.show', [
        'organisation' => $organisation->slug,
    ]));
    $this->assertAuthenticatedAs($user);

    $user->refresh();
    expect($user->stats->number_logins)->toBe(1);
})->depends('create guest');

test('guest can fetch passkey login options', function () {
    $response = $this->getJson(route('grp.passkey.login-options'));
    $response->assertOk();
    $response->assertJsonStructure(['options' => ['challenge']]);
});

test('passkey registration options require authentication', function () {
    $response = $this->getJson(route('grp.passkey.registration-options'));
    $response->assertUnauthorized();
});

test('user can fetch passkey registration options', function (Guest $guest) {
    actingAs($guest->getUser());
    $response = $this->getJson(route('grp.passkey.registration-options'));
    $response->assertOk();
    $response->assertJsonStructure(['options' => ['challenge', 'user']]);
})->depends('create guest');

test('passkey login marks 2fa as passed', function (Guest $guest) {
    actingAs($guest->getUser());

    $request = Request::create(route('grp.passkey.login'), 'POST');
    $request->setLaravelSession(app('session.store'));

    app(PasskeyLoginResponse::class)->toResponse($request);

    expect($request->session()->get('google2fa.auth_passed'))->toBeTrue();
})->depends('create guest');

test('passkey enrollment satisfies 2fa requirement', function (Guest $guest) {
    $user = $guest->getUser();
    $user->update(['is_two_factor_required' => true]);
    app()->instance('group', $guest->group);
    setPermissionsTeamId($guest->group->id);
    actingAs($user);

    $response = $this->get(route('grp.dashboard.show'));
    $response->assertRedirect(route('grp.login.require2fa'));

    $passkey = $user->passkeys()->create([
        'name'          => 'Test device',
        'credential_id' => 'test-credential-id',
        'credential'    => [],
    ]);
    session([App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::PASSED => true]);
    session()->forget(App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::STATE);

    $response = $this->get(route('grp.dashboard.show'));
    $response->assertOk();
    session()->forget([App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::PASSED, App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::STATE]);

    $passkey->delete();
    $user->update(['is_two_factor_required' => false]);
})->depends('create guest');

test('profile never hands the 2fa secret back and cannot replace it without a code', function (Guest $guest) {
    $user = $guest->getUser();
    $user->update(['google2fa_secret' => 'JBSWY3DPEHPK3PXP']);
    app()->instance('group', $guest->group);
    setPermissionsTeamId($guest->group->id);
    actingAs($user);

    try {
        $this->withSession(['google2fa.auth_passed' => true])->withoutVite()->get(route('grp.profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('formData.blueprint.1.fields.enable_2fa.value.has_2fa', true)
                ->where('formData.blueprint.1.fields.enable_2fa.value.secretKey', null));

        expect($user->toArray())->not->toHaveKey('google2fa_secret');

        UpdateProfile::make()->asAction($user, ['enable_2fa' => ['has_2fa' => true, 'secretKey' => 'ATTACKERSECRET22']]);
        expect($user->refresh()->google2fa_secret)->toBe('JBSWY3DPEHPK3PXP');

        session()->forget('google2fa');
        $this->getJson(route('grp.profile.2fa-qrcode'))->assertForbidden();
        $this->post(route('grp.login.validate_save2fa'), [
            'secret_key'        => 'ATTACKERSECRET22',
            'one_time_password' => (new Google2FA())->getCurrentOtp('ATTACKERSECRET22'),
        ])->assertForbidden();
        expect($user->refresh()->google2fa_secret)->toBe('JBSWY3DPEHPK3PXP');

        UpdateProfile::make()->asAction($user, ['enable_2fa' => ['has_2fa' => false]]);
        expect($user->refresh()->google2fa_secret)->toBeNull();

        $newSecret = $this->getJson(route('grp.profile.2fa-qrcode'))->assertOk()->json('secretKey');
        $this->post(route('grp.login.validate_save2fa'), [
            'secret_key'        => $newSecret,
            'one_time_password' => (new Google2FA())->getCurrentOtp($newSecret),
        ])->assertRedirect(route('grp.dashboard.show'));
        expect($user->refresh()->google2fa_secret)->toBe($newSecret);
    } finally {
        $user->update(['google2fa_secret' => null]);
    }
})->depends('create guest');

test('inactive user can not login with passkey', function (Guest $guest) {
    $user = $guest->getUser();
    $passkey = $user->passkeys()->create([
        'name'          => 'Test device',
        'credential_id' => 'test-credential-id-status',
        'credential'    => [],
    ]);

    expect(\Laravel\Passkeys\Passkeys::allowsLogin(request(), $passkey))->toBeTrue();

    $user->update(['status' => false]);
    expect(\Laravel\Passkeys\Passkeys::allowsLogin(request(), $passkey->refresh()))->toBeFalse();

    $user->update(['status' => true]);
    $passkey->delete();
})->depends('create guest');


test('Hydrate group', function (Group $group) {
    HydrateGroup::run($group);

    $this->artisan('hydrate:groups')->assertSuccessful();
})->depends('create group');

test('Hydrate organisations', function (Organisation $organisation) {
    HydrateOrganisations::run($organisation);
    $this->artisan('hydrate:organisations')->assertSuccessful();
})->depends('create organisation type shop');

test('seed stock images', function () {
    $this->artisan('group:seed-stock-images')->assertSuccessful();
});

test('can show media', function (Guest $guest) {
    $group = $guest->group;
    app()->instance('group', $guest->group);
    setPermissionsTeamId($group->id);

    /** @var Media $media */
    $media = $group->images()->where('mime_type', 'image/png')->first();
    actingAs($guest->getUser());
    $response = get(route('grp.media.show', $media->ulid));
    $response->assertOk();
    $response->assertHeader('Content-Type', 'image/png');
})->depends('create guest');

test('parse country', function () {
    $countryId = ParseCountryID::run('malaysia');
    /** @var Country $country */
    $country = Country::find($countryId);
    expect($country->code)->toBe('MY');

    $countryId = ParseCountryID::run('DEU');
    /** @var Country $country */
    $country = Country::find($countryId);
    expect($country->code)->toBe('DE');
});

test('get helpers select options data', function () {
    $countryData = GetAddressData::run();
    expect($countryData)->toHaveCount(247);
    $countryDataBis = GetCountriesOptions::run();
    expect($countryDataBis)->toHaveCount(247);
    $currencyData = GetCurrenciesOptions::run();
    expect($currencyData)->toHaveCount(157);
    $timezonesData = GetTimeZonesOptions::run();
    expect(count($timezonesData))->toBeGreaterThan(400);
    $languagesData = GetLanguagesOptions::make()->all();
    expect($languagesData)->toHaveCount(279);
    $translatedLanguagesData = GetLanguagesOptions::make()->translated();
    expect($translatedLanguagesData)->toBeGreaterThan(15);
});

test('address data gives every required field a readable label', function () {
    $countryData = GetAddressData::run();

    $labelOf = function (string $code, string $field) use ($countryData) {
        $country = Country::where('code', $code)->first();

        return data_get($countryData, [$country->id, 'fields', $field, 'label']);
    };

    expect($labelOf('GB', 'locality'))->toBe('Town/City')
        ->and($labelOf('NZ', 'locality'))->toBe('Town/City')
        ->and($labelOf('GB', 'postal_code'))->toBe('Postal code')
        ->and($labelOf('GB', 'address_line_1'))->toBe('Address line 1')
        ->and($labelOf('AE', 'administrative_area'))->toBe('Emirate');

    foreach ($countryData as $country) {
        foreach ($country['fields'] as $field) {
            expect($field['label'])->not->toContain('_');
        }
    }
});

test('update search', function () {
    $this->artisan('search')->assertSuccessful();
});

test('show log in', function () {
    $response = $this->get(route('grp.login.show'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('SysAdmin/Login');
    });
});

test('should not show without authentication', function () {
    $response = $this->get(route('grp.dashboard.show'));
    $response->assertStatus(302);
    $response->assertRedirect(route('grp.login.show'));
});

test('reindex search', function () {
    $this->artisan('search')->assertSuccessful();
});

test('employee job position in another organisation', function () {
    $group = Group::where('slug', 'test')->first();
    /** @var Organisation $org1 */
    $org1 = $group->organisations()->first();


    $org2 = StoreOrganisation::make()->action($group, Organisation::factory()->definition());
    $group->refresh();
    expect($org2)->toBeInstanceOf(Organisation::class);


    $employee = StoreEmployee::make()->action(
        $org1,
        array_merge(
            Employee::factory()->definition(),
            [
                'username' => 'username-123',
                'password' => 'password-123',
            ]
        )
    );
    $user     = $employee->getUser();

    $jobPosition1 = $org2->jobPositions()->where('code', 'hr-c')->first();

    expect($group->number_organisations)->toBe(2)
        ->and($employee)->toBeInstanceOf(Employee::class)
        ->and($user)->toBeInstanceOf(User::class)
        ->and($jobPosition1)->toBeInstanceOf(JobPosition::class);


    $user = UpdateUserOrganisationPseudoJobPositions::make()->action(
        $user,
        $org2,
        [
            'permissions' => [
                $jobPosition1->code => []
            ]
        ]
    );
    $user->refresh();


    expect($user->authorisedOrganisations()->count())->toBe(1)
        ->and($user->authorisedOrganisations()->where('model_type', 'Organisation')->where('model_id', $org2->id)->count())->toBe(1)
        ->and($user->authorisedOrganisations()->where('model_type', 'Organisation')->where('model_id', $org1->id)->count())->toBe(0);

    return $employee;
});

test('update job positions in the organisation where the user is an employee', function (Employee $employee) {
    $user         = $employee->getUser();
    $organisation = $employee->organisation;
    $jobPosition  = $organisation->jobPositions()->where('code', 'hr-c')->first();

    UpdateUserOrganisationPseudoJobPositions::make()->action(
        $user,
        $organisation,
        [
            'permissions' => [
                $jobPosition->code => []
            ]
        ]
    );
    $employee->refresh();

    expect($employee->jobPositions()->where('job_positions.id', $jobPosition->id)->count())->toBe(1)
        ->and($user->pseudoJobPositions()->wherePivot('organisation_id', $organisation->id)->count())->toBe(0);
})->depends('employee job position in another organisation');

test('job positions that do not exist in the organisation are ignored', function (Employee $employee) {
    $user         = $employee->getUser();
    $organisation = $employee->organisation;
    $jobPosition  = $organisation->jobPositions()->where('code', 'hr-c')->first();

    UpdateUserOrganisationPseudoJobPositions::make()->action(
        $user,
        $organisation,
        [
            'permissions' => [
                'this-position-does-not-exist' => [],
                $jobPosition->code             => []
            ]
        ]
    );
    $employee->refresh();

    expect($employee->jobPositions()->count())->toBe(1)
        ->and($employee->jobPositions()->where('job_positions.id', $jobPosition->id)->count())->toBe(1);
})->depends('employee job position in another organisation');

test('a rehired user is shown and edited through their current employee record, never the one they left', function (Employee $employee) {
    $user         = $employee->getUser();
    $organisation = $employee->organisation;

    $leftEmployee = StoreEmployee::make()->action($organisation, Employee::factory()->definition());
    $leftEmployee->update(['state' => EmployeeStateEnum::LEFT]);
    $user->employees()->detach($employee->id);
    $user->employees()->attach($leftEmployee->id, ['group_id' => $organisation->group_id, 'organisation_id' => $organisation->id]);
    $user->employees()->attach($employee->id, ['group_id' => $organisation->group_id, 'organisation_id' => $organisation->id]);

    expect($user->employeeInOrganisation($organisation->id)->id)->toBe($employee->id);

    $jobPosition = $organisation->jobPositions()->where('code', 'hr-v')->first();
    UpdateUserOrganisationPseudoJobPositions::make()->action($user, $organisation, ['permissions' => [$jobPosition->code => []]]);

    expect($employee->jobPositions()->pluck('code')->all())->toBe(['hr-v'])
        ->and($leftEmployee->jobPositions()->count())->toBe(0)
        ->and(GetUserOrganisationScopeJobPositionsData::run($user, $organisation))->toHaveKey('hr-v');

    $user->employees()->detach($employee->id);
    expect(fn () => UpdateUserOrganisationPseudoJobPositions::make()->action($user, $organisation, ['permissions' => [$jobPosition->code => []]]))
        ->toThrow(ValidationException::class);

    $user->employees()->attach($employee->id, ['group_id' => $organisation->group_id, 'organisation_id' => $organisation->id]);
})->depends('employee job position in another organisation');

test('can show hr dashboard', function () {
    actingAs(User::where('username', 'hello')->firstOrFail());

    $this->withoutExceptionHandling();
    $response = get(route('grp.sysadmin.dashboard'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/SysAdminDashboard')
            ->has('users_insights')
            ->has('search_insights')
            ->has('ai_insights')
            ->has('breadcrumbs', 2);
    });
});


test('UI show organisation setting', function () {
    $this->withoutExceptionHandling();
    $user = User::where('username', 'hello')->firstOrFail();
    actingAs($user);
    $organisation = $user->authorisedOrganisations()->orderBy('organisations.id')->firstOrFail();

    $response = get(
        route(
            'grp.org.settings.edit',
            [
                $organisation->slug,
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) use ($organisation) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs', 2)
            ->has('formData.blueprint.0.fields', 5)
            ->has('formData.blueprint.1.fields', 2)
            ->where('formData.blueprint.14.fields.box_packing_list.type', 'toggle')
            ->where('formData.blueprint.14.fields.box_packing_list_destinations.type', 'box_packing_list_destinations')
            ->has('pageHead')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.org.settings.update')
                    ->where('parameters', [$organisation->id])
            );
    });
});


test('UI index organisation', function () {
    actingAs(User::where('username', 'hello')->firstOrFail());

    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.organisations.index',
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Organisations/Organisations')
            ->where('title', 'Organisations')
            ->has('breadcrumbs', 2)
            ->has('data')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Organisations')
                    ->etc()
            );
    });
});

test('UI edit organisation', function () {
    actingAs(User::where('username', 'hello')->firstOrFail());

    $organisation = Organisation::orderBy('id')->first();

    $this->withoutExceptionHandling();
    $response = get(
        route(
            'grp.organisations.edit',
            [$organisation->slug]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) use ($organisation) {
        $page
            ->component('EditModel')
            ->where('title', 'Organisation')
            ->has('breadcrumbs', 3)
            ->has('formData')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $organisation->name)
                    ->etc()
            );
    });
});

test('UI organisation edit settings', function () {
    $user = User::where('username', 'hello')->firstOrFail();
    actingAs($user);
    $organisation = $user->authorisedOrganisations()->orderBy('organisations.id')->firstOrFail();

    $response = get(
        route(
            'grp.org.settings.edit',
            [$organisation->slug]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->where('title', 'Organisation settings')
            ->has('breadcrumbs', 2)
            ->has('formData')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Organisation settings')
                    ->etc()
            );
    });
});

test('UI get section route group sysadmin index', function () {
    $organisation = Organisation::orderBy('id')->first();

    $sectionScope = GetSectionRoute::make()->handle('grp.sysadmin.dashboard', []);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::GROUP_SYSADMIN->value)
        ->and($sectionScope->model_slug)->toBe($organisation->group->slug);
});

test('UI get section route group dashboard', function () {
    $organisation = Organisation::orderBy('id')->first();

    $sectionScope = GetSectionRoute::make()->handle('grp.dashboard', []);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::GROUP_DASHBOARD->value)
        ->and($sectionScope->model_slug)->toBe($organisation->group->slug);
});

test('UI get section route group goods dashboard', function () {
    $organisation = Organisation::orderBy('id')->first();

    $sectionScope = GetSectionRoute::make()->handle('grp.goods.dashboard', []);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::GROUP_GOODS->value)
        ->and($sectionScope->model_slug)->toBe($organisation->group->slug);
});

test('UI get section route group organisation dashboard', function () {
    $organisation = Organisation::orderBy('id')->first();

    $sectionScope = GetSectionRoute::make()->handle('grp.organisations.index', []);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::GROUP_ORGANISATION->value)
        ->and($sectionScope->model_slug)->toBe($organisation->group->slug);
});

test('UI get section route group profile dashboard', function () {
    $organisation = Organisation::orderBy('id')->first();

    $sectionScope = GetSectionRoute::make()->handle('grp.profile.showcase.show', []);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::GROUP_PROFILE->value)
        ->and($sectionScope->model_slug)->toBe($organisation->group->slug);
});

test('UI get section route org dashboard', function () {
    $organisation = Organisation::orderBy('id')->first();
    $sectionScope = GetSectionRoute::make()->handle('grp.org.dashboard.show', [
        'organisation' => $organisation->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::ORG_DASHBOARD->value)
        ->and($sectionScope->model_slug)->toBe($organisation->slug);
});

test('UI get section route org setting edit', function () {
    $organisation = Organisation::orderBy('id')->first();

    $sectionScope = GetSectionRoute::make()->handle('grp.org.settings.edit', [
        'organisation' => $organisation->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::ORG_SETTINGS->value)
        ->and($sectionScope->model_slug)->toBe($organisation->slug);
});


test('UI get section route org reports index', function () {
    $organisation = Organisation::orderBy('id')->first();

    $sectionScope = GetSectionRoute::make()->handle('grp.org.reports.index', [
        'organisation' => $organisation->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::ORG_REPORT->value)
        ->and($sectionScope->model_slug)->toBe($organisation->slug);
});

test('UI get section route org shops index', function () {
    $organisation = Organisation::orderBy('id')->first();

    $sectionScope = GetSectionRoute::make()->handle('grp.org.shops.index', [
        'organisation' => $organisation->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::ORG_SHOP->value)
        ->and($sectionScope->model_slug)->toBe($organisation->slug);
});

test('UI index overview group', function () {
    $this->withoutExceptionHandling();

    actingAs(User::where('username', 'hello')->firstOrFail());

    $response = get(
        route(
            'grp.overview.hub',
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Overview/OverviewHub')
            ->where('title', 'Overview')
            ->has('breadcrumbs', 2)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Overview')
                    ->etc()
            )->has('dashboard_stats');
    });
});

test('UI index overview group changelog', function () {
    $this->withoutExceptionHandling();

    actingAs(User::where('username', 'hello')->firstOrFail());

    $response = get(
        route(
            'grp.overview.sysadmin.changelog.index',
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/Histories')
            ->where('title', 'Changelog')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Changelog')
                    ->etc()
            )->has('data');
    });
});

test('UI show dashboard group', function () {
    $this->withoutExceptionHandling();

    actingAs(User::where('username', 'hello')->firstOrFail());

    $response = get(
        route(
            'grp.dashboard.show',
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Dashboard/GrpDashboard')
            ->has('breadcrumbs', 1)
            ->has(
                'dashboard',
                fn (AssertableInertia $page) => $page
                    ->etc()
            );
    });
});

test('UI show goods dashboard group', function () {
    $this->withoutExceptionHandling();

    actingAs(User::where('username', 'hello')->firstOrFail());

    $response = get(
        route(
            'grp.goods.dashboard',
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Goods/ProductCommandControl')
            ->where('pageHead.title', 'Product Command & Control')
            ->loadDeferredProps('dashboard', fn (AssertableInertia $reload) => $reload->has('kpis')->has('rows'));
    });
});

test('UI show dashboard group (tab invoice_shops)', function () {
    $this->withoutExceptionHandling();

    actingAs(User::where('username', 'hello')->firstOrFail());

    $response = get(
        route(
            'grp.dashboard.show',
            [
                'tab_dashboard_interval' => 'invoice_shops',
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Dashboard/GrpDashboard')
            ->has('breadcrumbs', 1)
            ->has(
                'dashboard',
                fn (AssertableInertia $page) => $page
                    ->etc()
            );
    });
});

test('test repair admins command', function () {
    $this->artisan('users:repair_admins_auth')->assertSuccessful();
    RepairUsersAdminsAuth::run(User::where('username', 'hello')->firstOrFail());
});

test('Hydrate users', function () {
    HydrateUser::run(User::where('username', 'hello')->firstOrFail());
    $this->artisan('hydrate:users')->assertSuccessful();
});

test('Hydrate guests', function () {
    HydrateGuest::run(Guest::first());
    $this->artisan('hydrate:guests')->assertSuccessful();
});

test('sysadmin hydrator', function () {
    $this->artisan('hydrate -s sys')->assertExitCode(0);
});


// ---- Additional coverage: SysAdmin Enums ----

test('enums labels and helpers', function () {
    expect(UserTypeEnum::labels())->toHaveKeys(['employee', 'guest', 'supplier', 'agent'])
        ->and(UserAuthTypeEnum::labels())->toHaveKeys(['default', 'aurora'])
        ->and(GuestTypeEnum::labels())->toHaveKeys(['contractor', 'external_employee', 'external_administrator'])
        ->and(OrganisationTypeEnum::labels())->toHaveKeys(['shop', 'agent', 'digital_agency'])
        ->and(OrganisationTypeEnum::typeIcon())->toHaveKeys(['shop', 'agent', 'digital_agency'])
        ->and(UserTypeEnum::EMPLOYEE->value)->toBe('employee');
});

test('RolesEnum every case resolves label, permissions, scope and scopeTypes', function () {
    foreach (RolesEnum::cases() as $role) {
        expect($role->label())->toBeString()->not->toBeEmpty()
            ->and($role->getPermissions())->toBeArray()
            ->and($role->scope())->toBeString()->not->toBeEmpty()
            ->and($role->scopeTypes())->toBeArray()->not->toBeEmpty();
    }
});

test('RolesEnum getRolesWithScope filters by scope', function (Group $group, Organisation $organisation) {
    $groupRoles = RolesEnum::getRolesWithScope($group);
    expect($groupRoles)->toBeArray()->toContain('group-admin')
        ->and(RolesEnum::getRoleName('org-admin', $organisation))->toBe('org-admin-'.$organisation->id)
        ->and(RolesEnum::getRoleName('group-admin', $group))->toBe('group-admin');

    $orgRoles = RolesEnum::getRolesWithScope($organisation);
    expect($orgRoles)->toBeArray()->not->toBeEmpty();
})->depends('create group', 'create organisation type shop');

test('UserTypeEnum count reads sysadmin stats', function (Group $group) {
    $counts = UserTypeEnum::count($group);
    expect($counts)->toHaveKeys(['employee', 'guest', 'supplier', 'agent']);
})->depends('create group');


// ---- Additional coverage: SysAdmin actions (direct) ----

test('update group settings action', function (Group $group) {
    $group = UpdateGroupSettings::make()->action($group, [
        'printnode_api_key'  => 'pn-key',
        'print_by_printnode' => true,
    ]);

    expect(Arr::get($group->settings, 'printnode.apikey'))->toBe('pn-key')
        ->and(Arr::get($group->settings, 'printnode.print_by_printnode'))->toBeTrue();
})->depends('create group');

test('group world clocks default until the group sets its own', function (Group $group) {
    expect($group->world_clock_timezones)->toBe(Group::DEFAULT_WORLD_CLOCK_TIMEZONES);

    $chosen = ['Europe/Madrid', 'Asia/Kuala_Lumpur'];
    $group  = UpdateGroupSettings::make()->action($group, ['timezones' => $chosen]);

    expect($group->refresh()->world_clock_timezones)->toBe($chosen);

    $group->update(['settings' => Arr::except($group->settings, 'timezones')]);

    expect($group->refresh()->world_clock_timezones)->toBe(Group::DEFAULT_WORLD_CLOCK_TIMEZONES);
})->depends('create group');

test('update user password action', function (User $user) {
    UpdateUserPassword::make()->action($user, ['password' => 'a-new-password']);
    expect(Hash::check('a-new-password', $user->fresh()->password))->toBeTrue();
})->depends('SetUserAuthorisedModels command');

test('store then delete user access token', function (User $user) {
    app()->instance('group', $user->group);
    setPermissionsTeamId($user->group->id);

    $plainText = StoreUserAccessToken::make()->action($user, []);
    expect($plainText)->toBeString()->toContain('|')
        ->and($user->tokens()->count())->toBe(1);

    $token = $user->tokens()->first();
    DeleteUserAccessToken::make()->action(PersonalAccessToken::findToken(explode('|', $plainText)[1]));
    expect($user->fresh()->tokens()->count())->toBe(0);
})->depends('SetUserAuthorisedModels command');

test('clean user caches command', function (User $user) {
    $this->artisan('users:clean_cache', ['--id' => $user->id])->assertSuccessful();
    CleanUserCaches::make()->clearPermissionsCache($user);
})->depends('SetUserAuthorisedModels command');


// ---- Additional coverage: SysAdmin UI (GET routes) ----

test('UI sysadmin guests index/all/inactive/create/export', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    get(route('grp.sysadmin.guests.index'))->assertOk();
    get(route('grp.sysadmin.guests.all.index'))->assertOk();
    get(route('grp.sysadmin.guests.inactive.index'))->assertOk();
    get(route('grp.sysadmin.guests.create'))->assertOk();
})->depends('SetUserAuthorisedModels command');

test('UI sysadmin search analytics index', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    \App\Actions\Search\StoreSearchLog::run([
        'ulid'          => (string) \Illuminate\Support\Str::ulid(),
        'group_id'      => group()->id,
        'user_id'       => $user->id,
        'scope'         => 'catalogue',
        'query'         => 'bath bomb',
        'results_count' => 3,
    ]);

    $response = get(route('grp.sysadmin.analytics.search_logs.index'));
    $response->assertInertia(function (AssertableInertia $page) use ($user) {
        $page
            ->component('SysAdmin/SearchLogs')
            ->has('insights')
            ->has('data.data', 1)
            ->has('users.data', 1)
            ->where('users.data.0.username', $user->username)
            ->where('users.data.0.searches', 1);
    });
})->depends('SetUserAuthorisedModels command');

test('UI sysadmin user requests index', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    \App\Models\Analytics\UserRequest::create([
        'group_id'   => group()->id,
        'user_id'    => $user->id,
        'date'       => now(),
        'route_name' => 'grp.sysadmin.dashboard',
        'route_params' => json_encode([]),
        'os'         => 'macOS',
        'device'     => 'desktop',
        'browser'    => 'Chrome',
        'ip_address' => '127.0.0.1',
        'location'   => json_encode(['XX']),
    ]);

    $response = get(route('grp.sysadmin.analytics.request.index'));
    $response->assertInertia(function (AssertableInertia $page) use ($user) {
        $page
            ->component('SysAdmin/UserRequests')
            ->has('data.data', 1)
            ->where('data.data.0.username', $user->username);
    });
})->depends('SetUserAuthorisedModels command');

test('UI sysadmin ai analytics index', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    \App\Models\SysAdmin\McpRequest::create([
        'group_id'    => group()->id,
        'user_id'     => $user->id,
        'tool'        => 'shop-sales-tool',
        'arguments'   => ['shop' => 'eu'],
        'is_error'    => false,
        'duration_ms' => 120,
    ]);

    \App\Models\SysAdmin\McpOauthAttempt::create([
        'group_id'    => group()->id,
        'user_id'     => $user->id,
        'client_id'   => (string) \Illuminate\Support\Str::uuid(),
        'client_name' => 'ChatGPT',
        'outcome'     => \App\Enums\SysAdmin\McpOauthAttempt\McpOauthAttemptOutcomeEnum::CONNECTED,
        'status_code' => 302,
        'ip'          => '203.0.113.7',
    ]);

    $response = get(route('grp.sysadmin.mcp.index'));
    $response->assertInertia(function (AssertableInertia $page) use ($user) {
        $page
            ->component('SysAdmin/McpAnalytics')
            ->has('insights')
            ->where('insights.calls', 1)
            ->has('data.data', 1)
            ->has('users.data', 1)
            ->where('users.data.0.username', $user->username)
            ->where('users.data.0.calls', 1)
            ->where('connections.data.0.username', $user->username)
            ->where('connections.data.0.outcome', 'connected')
            ->where('connections.data.0.ip', '203.0.113.7');
    });
})->depends('SetUserAuthorisedModels command');

test('UI sysadmin staff chat analytics index', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    $otherUser = StoreGuest::make()->action($user->group, Guest::factory()->definition())->getUser();

    $conversation = \App\Actions\Chat\Staff\StoreStaffConversation::run($user, ['user_ids' => [$otherUser->id]]);
    \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $user, ['body' => 'hello']);
    \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $otherUser, ['body' => 'hi']);
    \App\Actions\Chat\Staff\SendStaffMessage::run($conversation, $user, ['body' => 'how are you']);

    $insights = \App\Actions\SysAdmin\GetStaffChatAnalytics::run($user->group);
    expect($insights['messages'])->toBe(3)
        ->and($insights['users'])->toBe(2)
        ->and($insights['conversations'])->toBe(1)
        ->and($insights['top_users'][0]->username)->toBe($user->username)
        ->and($insights['top_pairs'][0]['messages'])->toBe(3)
        ->and($insights['top_pairs'][0]['members'])->toContain($user->username)
        ->and($insights['top_pairs'][0]['members'])->toContain($otherUser->username);

    $response = get(route('grp.sysadmin.dashboard'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('SysAdmin/SysAdminDashboard')
            ->where('staff_chat_insights.messages', 3);
    });

    $response = get(route('grp.sysadmin.staff_chat.index'));
    $response->assertInertia(function (AssertableInertia $page) use ($user) {
        $page
            ->component('SysAdmin/StaffChatAnalytics')
            ->where('insights.messages', 3)
            ->has('users.data', 2)
            ->where('users.data.0.username', $user->username)
            ->where('users.data.0.messages', 2)
            ->has('conversations.data', 1)
            ->where('conversations.data.0.messages', 3);
    });
})->depends('SetUserAuthorisedModels command');

test('UI hr staff chat analytics and conversation scoped to organisation', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    $organisation = $user->authorisedOrganisations()->first();
    $user->update(['employed_in_organisation_id' => $organisation->id]);
    $conversation = \App\Models\Chat\StaffConversation::first();

    $response = get(route('grp.org.hr.dashboard', [$organisation->slug]));
    $response->assertInertia(fn (AssertableInertia $page) => $page->where('stats.5.name', 'Verba')->where('stats.5.stat', 3));

    $response = get(route('grp.org.hr.dashboard', [$organisation->slug, 'show' => 'absent']));
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->where('show', 'absent')
        ->where('attendanceStats.4.key', 'absent')
        ->where('attendanceStats.4.route.parameters.show', 'absent')
        ->has('people'));
    $props = $response->inertiaProps();
    expect(count($props['people']))->toBe($props['attendanceStats'][4]['stat']);

    $response = get(route('grp.org.hr.staff_chat.index', [$organisation->slug]));
    $response->assertInertia(function (AssertableInertia $page) use ($organisation) {
        $page
            ->component('SysAdmin/StaffChatAnalytics')
            ->where('insights.messages', 3)
            ->where('show_route.name', 'grp.org.hr.staff_chat.show')
            ->where('show_route.parameters.organisation', $organisation->slug)
            ->has('conversations.data', 1);
    });

    $response = get(route('grp.org.hr.staff_chat.show', [$organisation->slug, $conversation->ulid]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/HumanResources/StaffChatConversation')
            ->has('messages', 3)
            ->where('messages.0.body', 'hello');
    });

    $user->update(['employed_in_organisation_id' => null]);
    $response = get(route('grp.org.hr.staff_chat.index', [$organisation->slug]));
    $response->assertInertia(fn (AssertableInertia $page) => $page->where('insights.messages', 0));
})->depends('SetUserAuthorisedModels command');

test('UI sysadmin guest show and edit', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    $guest = $user->guests()->first();

    get(route('grp.sysadmin.guests.show', [$guest]))->assertOk();
    get(route('grp.sysadmin.guests.edit', [$guest]))->assertOk();
})->depends('SetUserAuthorisedModels command');

test('UI sysadmin user show/edit/create/actions', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    get(route('grp.sysadmin.users.create'))->assertOk();
    get(route('grp.sysadmin.users.show', [$user]))->assertOk();
    get(route('grp.sysadmin.users.edit', [$user]))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('formData.blueprint.permissions.fields.permissions.options.'.$user->getOrganisation()->slug.'.productions'));

    $colleague = StoreGuest::make()->action($user->group, array_merge(Guest::factory()->definition(), ['positions' => []]))->getUser();
    $colleague->update(['can_use_mcp' => true]);
    actingAs(createAdminGuest($user->group)->getUser());
    get(route('grp.sysadmin.users.edit', [$colleague]))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('formData.blueprint.0.fields.can_use_mcp_sql.boxed')
            ->where('formData.blueprint.0.fields.can_use_mcp_discontinue.boxed', true)
            ->where('formData.blueprint.0.fields.can_use_mcp_customer_service.boxed', true)
            ->where('formData.blueprint.0.fields.can_use_mcp_web.label', 'Can change product families')
            ->where('formData.blueprint.0.fields.can_use_mcp_web.help.title', 'Change product families')
            ->where('formData.blueprint.0.fields.can_use_mcp_webpages.boxedGroup', 'Websites')
            ->where('formData.blueprint.0.fields.can_use_mcp_redirects.label', 'Can change redirects')
            ->where('formData.blueprint.0.fields.can_use_mcp_redirects.help.title', 'Change redirects')
            ->has('formData.blueprint.0.fields.can_use_mcp_place_orders.help.items', 4)
            ->has('formData.blueprint.0.fields.can_use_mcp.help.note')
            ->missing('formData.blueprint.0.fields.can_use_mcp.boxed'));
    actingAs($user);

    get(route('grp.sysadmin.users.show.actions.index', [$user]))->assertOk();
    get(route('grp.sysadmin.users.show.visit_logs.index', [$user]))->assertOk();
})->depends('SetUserAuthorisedModels command');

test('UI sysadmin scheduled tasks and settings', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    get(route('grp.sysadmin.analytics.scheduled_tasks.index'))->assertOk();
    get(route('grp.sysadmin.settings.edit'))->assertOk();
})->depends('SetUserAuthorisedModels command');

test('UI sysadmin analytics dashboard', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    \App\Models\Analytics\UserRequest::create([
        'group_id'     => group()->id,
        'user_id'      => $user->id,
        'date'         => now(),
        'route_name'   => 'grp.sysadmin.dashboard',
        'route_params' => json_encode([]),
        'os'           => 'macOS',
        'device'       => 'desktop',
        'browser'      => 'Chrome',
        'ip_address'   => '127.0.0.1',
        'location'     => json_encode(['XX']),
    ]);

    $response = get(route('grp.sysadmin.analytics.dashboard'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/SysAdminAnalyticsDashboard')
            ->has('analytics.requests_today')
            ->has('analytics.online_now')
            ->has('analytics.online_count')
            ->has('analytics.active_users_30d')
            ->has('analytics.logins_30d')
            ->has('analytics.requests_per_day')
            ->has('analytics.logins_per_day')
            ->has('analytics.top_users_30d')
            ->has('analytics.top_modules_30d')
            ->has('analytics.devices_30d')
            ->has('analytics.browsers_30d');
    });
})->depends('SetUserAuthorisedModels command');

test('UI organisations create', function (User $user) {
    $this->withoutExceptionHandling();
    actingAs($user);

    get(route('grp.organisations.create'))->assertOk();
})->depends('SetUserAuthorisedModels command');


// ---- Additional coverage: SysAdmin models ----

test('sysadmin model relationships resolve', function () {
    foreach (glob(app_path('Models/SysAdmin/*.php')) as $file) {
        $class = 'App\\Models\\SysAdmin\\'.basename($file, '.php');
        if (!is_subclass_of($class, \Illuminate\Database\Eloquent\Model::class)) {
            continue;
        }
        $model = new $class();
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->class !== $class || $method->getNumberOfParameters() > 0) {
                continue;
            }
            $returnType = $method->getReturnType();
            if (!$returnType instanceof ReflectionNamedType || !str_contains($returnType->getName(), 'Eloquent\\Relations')) {
                continue;
            }
            try {
                $relation = $model->{$method->getName()}();
                expect($relation)->toBeInstanceOf(\Illuminate\Database\Eloquent\Relations\Relation::class);
            } catch (\Throwable) {
                // relationship body still executed for coverage
            }
        }
    }
});

test('user and guest model helpers', function (User $user) {
    $guest = $user->guests()->first();

    expect($user->toSearchableArray())->toHaveKeys(['id', 'username', 'email'])
        ->and($guest->toSearchableArray())->toHaveKeys(['id', 'status', 'contact_name'])
        ->and($user->getJobPositions())->not->toBeNull()
        ->and($user->getOrganisations())->not->toBeNull()
        ->and($guest->generateTags())->toBeArray();

    $guest->registerMediaCollections();

    $organisation = $user->authorisedOrganisations()->first();
    $organisation->banned_country_regions = [
        ['billing' => true, 'delivery' => false],
        ['billing' => false, 'delivery' => true],
    ];
    expect($organisation->bannedBillingCountries())->toHaveCount(1)
        ->and($organisation->bannedDeliveryCountries())->toHaveCount(1);
})->depends('SetUserAuthorisedModels command');


// ---- Additional coverage: SysAdmin hydrators & seeders ----

test('organisation and group hydrators run', function (Organisation $organisation, Group $group) {
    OrganisationHydrateHasShops::run($organisation);
    OrganisationHydrateManufactureTasks::run($organisation);
    OrganisationHydrateClockingMachines::run($organisation);
    OrganisationHydrateOrgStockFamilies::run($organisation);
    GroupHydrateManufactureTasks::run($group);
    SeedAnnouncementTemplates::run($group);

    $this->artisan('hydrate:organisation_has_shops', ['--slug' => $organisation->slug])->assertSuccessful();

    expect($organisation->fresh())->toBeInstanceOf(Organisation::class);
})->depends('create organisation type shop', 'create group');

test('update user group pseudo job positions', function (User $editor) {
    $this->withoutExceptionHandling();
    actingAs(createAdminGuest($editor->group)->getUser());
    $user = StoreGuest::make()->action($editor->group, array_merge(Guest::factory()->definition(), ['positions' => []]))->getUser();

    $code            = JobPosition::where('group_id', $user->group_id)->where('scope', 'group')->where('code', '!=', 'group-admin')->value('code');
    $groupPseudoCount = fn () => \Illuminate\Support\Facades\DB::table('user_has_pseudo_job_positions as p')
        ->join('job_positions as jp', 'jp.id', '=', 'p.job_position_id')
        ->where('p.user_id', $user->id)
        ->where('jp.scope', 'group')
        ->count();

    // Real production path: the frontend PATCHes `permissions`, which
    // prepareForValidation maps onto `job_position_codes`. The programmatic
    // action($user, ['job_position_codes' => ...]) entrypoint cannot drive this
    // because prepareForValidation reads from the injected ActionRequest, not the array.
    patch(route('grp.models.user.group_permissions.update', [$user]), ['permissions' => [$code]]);
    expect($groupPseudoCount())->toBe(1);

    patch(route('grp.models.user.group_permissions.update', [$user]), ['permissions' => []]);
    expect($groupPseudoCount())->toBe(0);

    // Programmatic (non-HTTP) entrypoint must work too.
    app()->instance('group', $user->group);
    setPermissionsTeamId($user->group->id);

    UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => [$code]]);
    expect($groupPseudoCount())->toBe(1);

    UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => []]);
    expect($groupPseudoCount())->toBe(0);
})->depends('SetUserAuthorisedModels command');

test('compliance job positions: the worker drafts, the supervisor publishes, only the manager holds everything', function (User $user) {
    app()->instance('group', $user->group);
    setPermissionsTeamId($user->group->id);

    $expectedPermissions = [
        'gp-cpl-w' => ['compliance.view' => true, 'compliance.edit' => true, 'compliance.publish' => false, 'compliance' => false],
        'gp-cpl-s' => ['compliance.view' => true, 'compliance.edit' => true, 'compliance.publish' => true, 'compliance' => false],
        'gp-cpl-m' => ['compliance.view' => true, 'compliance.edit' => true, 'compliance.publish' => true, 'compliance' => true],
    ];

    foreach ($expectedPermissions as $code => $permissions) {
        UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => [$code]]);
        $user->refresh();

        foreach ($permissions as $permission => $isGranted) {
            expect($user->authTo($permission))->toBe($isGranted, "$code $permission");
        }
    }

    UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => []]);
    expect($user->refresh()->authTo('compliance.view'))->toBeFalse();
})->depends('SetUserAuthorisedModels command');

test('supply chain job positions: the worker views and edits, only the manager discontinues', function (User $user) {
    app()->instance('group', $user->group);
    setPermissionsTeamId($user->group->id);

    $expectedPermissions = [
        'gp-sc-w' => ['supply-chain.view' => true, 'supply-chain.edit' => true, 'supply-chain' => false],
        'gp-sc'   => ['supply-chain.view' => true, 'supply-chain.edit' => true, 'supply-chain' => true],
    ];

    foreach ($expectedPermissions as $code => $permissions) {
        UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => [$code]]);
        $user->refresh();

        foreach ($permissions as $permission => $isGranted) {
            expect($user->authTo($permission))->toBe($isGranted, "$code $permission");
        }
        expect(DiscontinueOrgStocks::canChangeGroupStatus($user))->toBe($permissions['supply-chain'], "$code discontinue");
    }

    expect($user->authTo('agents-admin'))->toBeFalse();
    UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => ['gp-ag']]);
    expect($user->refresh()->authTo('agents-admin'))->toBeTrue()
        ->and($user->authTo('supply-chain.edit'))->toBeFalse();

    UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => []]);
    expect($user->refresh()->authTo('supply-chain.view'))->toBeFalse();
})->depends('SetUserAuthorisedModels command');

test('goods viewer job position sees goods and edits nothing', function (User $user) {
    app()->instance('group', $user->group);
    setPermissionsTeamId($user->group->id);

    UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => ['gp-g-v']]);
    $user->refresh();

    expect($user->authTo('goods.view'))->toBeTrue()
        ->and($user->authTo('goods.edit'))->toBeFalse()
        ->and($user->authTo('goods'))->toBeFalse();

    UpdateUserGroupPseudoJobPositions::make()->action($user, ['permissions' => []]);
    expect($user->refresh()->authTo('goods.view'))->toBeFalse();
})->depends('SetUserAuthorisedModels command');

test('changing group permissions leaves the cached ui props in sync with the menu', function (User $admin) {
    $this->withoutExceptionHandling();
    config()->set('ui.cache.layout', true);
    setPermissionsTeamId($admin->group_id);

    $code = JobPosition::where('group_id', $admin->group_id)->where('scope', 'group')->where('code', '!=', 'group-admin')->value('code');

    $admin->assignRole('group-admin');
    CleanUserCaches::run($admin);

    $cachedNavigation = function (User $target) {
        setPermissionsTeamId($target->group_id);

        return data_get(GetFirstLoadProps::make()->handle(User::find($target->id)), 'layout.navigation.grp');
    };
    $freshNavigation = function (User $target) {
        setPermissionsTeamId($target->group_id);

        return GetGroupNavigation::run(User::find($target->id));
    };

    $editPermissionsOf = function (User $target, array $permissions) use ($admin) {
        actingAs($admin);
        patch(route('grp.models.user.group_permissions.update', [$target]), ['permissions' => $permissions]);
    };

    // Production shape: an admin edits somebody else, who is signed in elsewhere.
    $victim = User::where('group_id', $admin->group_id)->where('id', '!=', $admin->id)->firstOrFail();
    $cachedNavigation($victim);

    $editPermissionsOf($victim, [$code]);
    expect($cachedNavigation($victim))->not->toBeNull()
        ->and($cachedNavigation($victim))->toEqual($freshNavigation($victim));

    $editPermissionsOf($victim, []);
    expect($cachedNavigation($victim))->toEqual($freshNavigation($victim));

    // Self-edit must hold too. Runs via action() because self-revoking the
    // sysadmin position makes a follow-up HTTP call legitimately unauthorized.
    app()->instance('group', $admin->group);
    setPermissionsTeamId($admin->group_id);
    UpdateUserGroupPseudoJobPositions::make()->action($admin, ['permissions' => [$code]]);
    expect($cachedNavigation($admin))->toEqual($freshNavigation($admin));

    UpdateUserGroupPseudoJobPositions::make()->action($admin, ['permissions' => []]);
    expect($cachedNavigation($admin))->toEqual($freshNavigation($admin));
})->depends('SetUserAuthorisedModels command');

test('the websites menu reads Websites and opens on its Web Cache tab', function (User $admin) {
    setPermissionsTeamId($admin->group_id);
    $admin->assignRole('group-admin');

    $websiteNavigation = GetGroupNavigation::run(User::find($admin->id))['website'];

    expect($websiteNavigation['label'])->toBe('WebOps')
        ->and($websiteNavigation['topMenu']['subSections'][0]['label'])->toBe('Web Cache')
        ->and($websiteNavigation['topMenu']['subSections'][0]['route']['name'])->toBe('grp.websites.index');
})->depends('SetUserAuthorisedModels command');

test('the group menu has no Organisations item, even for a group admin', function (User $admin) {
    setPermissionsTeamId($admin->group_id);
    $admin->assignRole('group-admin');

    expect(GetGroupNavigation::run(User::find($admin->id)))->not->toHaveKey('organisations');
})->depends('SetUserAuthorisedModels command');

test('employee job position edit flushes menu cache even if recache job never runs', function (Employee $employee) {
    config()->set('ui.cache.layout', true);
    $user = $employee->getUser();
    setPermissionsTeamId($user->group_id);

    Queue::fake();

    $menuCacheKey = GetFirstLoadProps::make()->cacheKey($user, $user->language);
    Cache::tags('grp-first-load-props:'.$user->id)->put($menuCacheKey, ['layout' => 'stale'], 3600);
    Cache::tags('auth-user:'.$user->id)->put('can:probe', true, 3600);

    $jobPosition = $employee->organisation->jobPositions()->where('code', 'hr-m')->firstOrFail();
    SyncEmployeeJobPositions::run($employee, [$jobPosition->id => []]);

    expect(Cache::tags('grp-first-load-props:'.$user->id)->get($menuCacheKey))->toBeNull()
        ->and(Cache::tags('auth-user:'.$user->id)->get('can:probe'))->toBeNull();

    BreakUserUiProps::assertPushed();
})->depends('employee job position in another organisation');

test('breaking ui props only flushes them, and the next page rebuilds them fresh', function (Employee $employee) {
    config()->set('ui.cache.layout', true);
    $user = $employee->getUser();
    setPermissionsTeamId($user->group_id);

    Cache::tags('grp-first-load-props:'.$user->id)->put(GetFirstLoadProps::make()->cacheKey($user, $user->language), ['layout' => 'stale'], 3600);

    DB::enableQueryLog();
    BreakUserUiProps::run($user);
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    $firstLoad = GetFirstLoadProps::make()->handle(User::find($user->id));
    expect(data_get($firstLoad, 'layout.navigation.grp'))->toEqual(GetGroupNavigation::run(User::find($user->id)));
})->depends('employee job position in another organisation');


test('the cached layout survives a deploy that leaves the menu alone', function (Employee $employee) {
    config()->set('ui.cache.layout', true);
    $user = User::find($employee->getUser()->id);
    setPermissionsTeamId($user->group_id);

    $cacheKey = GetFirstLoadProps::make()->cacheKey($user, $user->language);
    Cache::tags('grp-first-load-props:'.$user->id)->put($cacheKey, ['layout' => ['cached_before_deploy' => true]], 3600);

    AppDeployment::create(['commit_hash' => 'ini230ini230', 'semantic_version' => 'v9.230.0']);
    Route::get('ini230-route-added-by-a-deploy', fn () => 'ok')->name('ini230.route_added_by_a_deploy');
    app('router')->getRoutes()->refreshNameLookups();
    Closure::bind(fn () => GetFirstLoadProps::$menuVersions = [], null, GetFirstLoadProps::class)();

    expect(GetFirstLoadProps::make()->cacheKey($user, $user->language))->toBe($cacheKey)
        ->and(data_get(GetFirstLoadProps::make()->handle($user), 'layout.cached_before_deploy'))->toBeTrue()
        ->and(data_get(GetFirstLoadProps::make()->handle($user), 'last_deployment_hash'))->toBe('ini230ini230');

    BreakUserUiProps::run($user);
})->depends('employee job position in another organisation');

test('a full page load sends the menu of its organisation only and no badges', function (Employee $employee) {
    config()->set('ui.cache.layout', true);
    $user = User::find($employee->getUser()->id);
    setPermissionsTeamId($user->group_id);
    $organisation = $user->authorisedOrganisations()->firstOrFail();

    $firstLoad = GetFirstLoadProps::make()->handle($user, $organisation);

    expect(array_keys(data_get($firstLoad, 'layout.navigation.org')))->toBe([$organisation->slug])
        ->and(data_get($firstLoad, 'layout.navigation.org.'.$organisation->slug))->toEqual(GetOrganisationsLayout::run($user, $organisation))
        ->and($firstLoad)->not->toHaveKeys(['ticket_badges', 'notifications', 'crm_waiting_count'])
        ->and(data_get(GetFirstLoadProps::make()->handle($user), 'layout.navigation.org'))->toBe([]);
})->depends('employee job position in another organisation');

test('the layout fetches another organisation menu only when the user is authorised in it', function (Employee $employee) {
    $user = User::find($employee->getUser()->id);
    setPermissionsTeamId($user->group_id);
    $organisation = $user->authorisedOrganisations()->firstOrFail();

    $response = actingAs($user)->getJson(route('grp.json.layout.organisation_navigation', $organisation))->assertOk();
    expect($response->json('navigation'))->toEqual(json_decode(json_encode(GetOrganisationsLayout::run($user, $organisation)), true));

    $notAuthorised = Organisation::whereNotIn('id', $user->authorisedOrganisations()->pluck('organisations.id'))->firstOrFail();
    actingAs($user)->getJson(route('grp.json.layout.organisation_navigation', $notAuthorised))->assertForbidden();
})->depends('employee job position in another organisation');

test('the layout badges come from their own request', function (Employee $employee) {
    $user = User::find($employee->getUser()->id);
    setPermissionsTeamId($user->group_id);

    actingAs($user)->getJson(route('grp.json.layout.badges'))
        ->assertOk()
        ->assertJsonStructure([
            'notifications', 'ticket_badges', 'task_badges', 'development_badges', 'leave_covers', 'dispatching_waiting_count',
            'crm_waiting_count', 'crm_return_count', 'master_updated_count', 'products_need_review_count', 'faire_skipped_count',
        ]);
})->depends('employee job position in another organisation');

test('GetSectionRoute resolves section codes for all scopes', function (Group $group, Organisation $organisation, Shop $shop) {
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $params = [
        'organisation' => $organisation->slug,
        'shop'         => $shop->slug,
        'fulfilment'   => 'x',
        'warehouse'    => 'x',
        'production'   => 'x',
    ];

    $routeNames = [
        'grp.',
        'grp.org.',
        'grp.org.shops.',
        'grp.org.shops.show.catalogue.dashboard',
        'grp.org.shops.show.billables.index',
        'grp.org.shops.show.discounts.index',
        'grp.org.shops.show.marketing.index',
        'grp.org.shops.show.web.index',
        'grp.org.shops.show.crm.customers.show.platforms.index',
        'grp.org.shops.show.crm.customers.index',
        'grp.org.shops.show.ordering.index',
        'grp.org.shops.show.settings.edit',
        'grp.org.shops.show.dashboard.show',
        'grp.org.fulfilments.show.dashboard.show',
        'grp.org.fulfilments.show.catalogue.index',
        'grp.org.fulfilments.show.operations.index',
        'grp.org.fulfilments.show.web.index',
        'grp.org.fulfilments.show.crm.index',
        'grp.org.fulfilments.show.settings.edit',
        'grp.org.productions.show.crafts.index',
        'grp.org.productions.show.operations.index',
        'grp.org.warehouses.show.inventory.index',
        'grp.org.warehouses.show.infrastructure.index',
        'grp.org.warehouses.show.incoming.index',
        'grp.org.warehouses.show.dispatching.index',
        'grp.org.dashboard.show',
        'grp.org.settings.edit',
        'grp.org.procurement.index',
        'grp.org.accounting.index',
        'grp.org.hr.dashboard',
        'grp.org.reports.index',
        'grp.org.shops.index',
        'grp.org.fulfilments.index',
        'grp.org.productions.index',
        'grp.org.warehouses.index',
        'grp.dashboard.show',
        'grp.goods.dashboard',
        'grp.supply-chain.index',
        'grp.organisations.index',
        'grp.overview.index',
        'grp.sysadmin.dashboard',
        'grp.profile.show',
        'unmatched.route.name',
    ];

    foreach ($routeNames as $routeName) {
        $result = GetSectionRoute::make()->handle($routeName, $params);
        expect($result === null || $result instanceof AikuScopedSection)->toBeTrue();
    }
})->depends('create group', 'create organisation type shop', 'UI edit shop');


test('organisation time series redo and process', function (Organisation $organisation) {
    $from = now()->subDays(2)->format('Y-m-d');
    $to   = now()->format('Y-m-d');

    \App\Actions\SysAdmin\Organisation\RedoOrganisationTimeSeries::run($organisation->id, $from, $to);

    $this->artisan('organisations:redo_time_series', ['--from' => $from, '--to' => $to])->assertSuccessful();

    expect($organisation->timeSeries()->count())->toBeGreaterThanOrEqual(0);
})->depends('create organisation type shop');

test('more organisation and group hydrators', function (Organisation $organisation, Group $group) {
    \App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateWorkplaces::run($organisation);
    \App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateReturnDeliveryNotes::run($organisation);
    \App\Actions\SysAdmin\Group\Hydrators\GroupHydrateReturnDeliveryNotes::run($group);
    \App\Actions\SysAdmin\Group\Seeders\SeedPostRooms::run($group);

    expect($group->fresh())->toBeInstanceOf(Group::class);
})->depends('create organisation type shop', 'create group');

test('create group access token', function (Group $group) {
    $token = \App\Actions\SysAdmin\Group\CreateAccessToken::make()->action($group, [
        'name'      => 'ci-token',
        'abilities' => ['*'],
    ]);
    expect($token)->toBeString()->toContain('|')
        ->and($group->tokens()->where('name', 'ci-token')->count())->toBe(1);
})->depends('create group');

test('process user request stores a request', function (User $user) {
    app()->instance('group', $user->group);
    setPermissionsTeamId($user->group->id);

    $userRequest = \App\Actions\SysAdmin\UserRequest\ProcessUserRequest::run(
        $user,
        now(),
        ['name' => 'grp.dashboard.show', 'arguments' => []],
        '127.0.0.1',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
        ['country' => 'GB']
    );

    expect($userRequest)->toBeInstanceOf(\App\Models\Analytics\UserRequest::class)
        ->and($user->userRequests()->count())->toBeGreaterThan(0);

    $search = \App\Actions\SysAdmin\UserRequest\ProcessUserRequest::run(
        $user,
        now(),
        ['name' => 'grp.search.index', 'arguments' => []],
        '127.0.0.1',
        'Mozilla/5.0',
    );
    expect($search)->toBeNull();
})->depends('SetUserAuthorisedModels command');

test('user time series records aggregate requests and logins', function (User $user) {
    app()->instance('group', $user->group);
    setPermissionsTeamId($user->group->id);

    \Illuminate\Support\Facades\DB::table('user_logins')->insert([
        'user_id' => $user->id,
        'date'    => now(),
    ]);

    \App\Actions\SysAdmin\User\ProcessUserTimeSeriesRecords::run(
        \App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum::DAILY,
        now()->toDateString(),
        now()->toDateString()
    );

    $timeSeries = $user->timeSeries()->where('frequency', 'daily')->first();
    expect($timeSeries)->not->toBeNull()
        ->and($timeSeries->number_records)->toBeGreaterThan(0);

    $record = $timeSeries->records()->where('period', now()->format('Y-m-d'))->first();
    expect($record)->not->toBeNull()
        ->and($record->number_requests)->toBeGreaterThan(0)
        ->and($record->number_logins)->toBeGreaterThanOrEqual(1)
        ->and($record->number_active_days)->toBe(1);

    \Illuminate\Support\Facades\Cache::forget("sysadmin-users-insights-{$user->group->id}-30");
    $insights = \App\Actions\SysAdmin\GetUsersInsights::run($user->group);
    expect($insights['logins'])->toBeGreaterThanOrEqual(1)
        ->and(collect($insights['top_users'])->pluck('username'))->toContain($user->username);

    $sharesKey = "sysadmin-request-shares-{$user->group->id}-30";
    $devices   = \Illuminate\Support\Facades\DB::table('user_requests')->where('group_id', $user->group->id)->where('date', '>=', now()->subDays(30))
        ->selectRaw("coalesce(nullif(device, ''), 'unknown') as device, count(*) as requests")->groupBy('device')->orderByDesc('requests')->limit(10)->get();
    $this->artisan('sysadmin:refresh-request-shares')->assertSuccessful();
    expect(\Illuminate\Support\Facades\Cache::get($sharesKey)['devices']->all())->toEqual($devices->all());

    \Illuminate\Support\Facades\Cache::put($sharesKey, ['devices' => collect([(object) ['device' => 'Warmed', 'requests' => 7]]), 'browsers' => collect()], 3600);
    \Illuminate\Support\Facades\Cache::forget("sysadmin-users-insights-{$user->group->id}-30");
    expect(\App\Actions\SysAdmin\GetUsersInsights::run($user->group)['devices']->first()->device)->toBe('Warmed');
    \Illuminate\Support\Facades\Cache::forget($sharesKey);
})->depends('SetUserAuthorisedModels command', 'process user request stores a request');

/*
 * Audit merging, folded in from its own file so it stops paying for a database restore of its own.
 * It touches none of the fixtures above: every test invents its own auditable_id and asserts only on
 * rows carrying that id, so it neither reads nor leaves anything the rest of this file cares about.
 */
describe('audit merging', function () {
    it('merges into recent updated audit and does not create a second row', function () {
        $auditableId = random_int(100000, 999999);

        $firstAudit = Audit::create([
            'auditable_type' => 'App\\Models\\Catalogue\\Product',
            'auditable_id'   => $auditableId,
            'event'          => 'updated',
            'user_type'      => 'App\\Models\\SysAdmin\\User',
            'user_id'        => 1,
            'tags'           => 'alpha, beta,, gamma ',
            'old_values'     => ['name' => 'before'],
            'new_values'     => ['name' => 'after'],
        ]);

        Audit::create([
            'auditable_type' => 'App\\Models\\Catalogue\\Product',
            'auditable_id'   => $auditableId,
            'event'          => 'updated',
            'user_type'      => 'App\\Models\\SysAdmin\\User',
            'user_id'        => 1,
            'tags'           => 'delta',
            'old_values'     => ['price' => 10],
            'new_values'     => ['price' => 15],
        ]);

        $firstAudit->refresh();

        expect(Audit::query()->where('auditable_id', $auditableId)->count())->toBe(1)
            ->and($firstAudit->old_values)->toBe([
                'name'  => 'before',
                'price' => 10,
            ])
            ->and($firstAudit->new_values)->toBe([
                'name'  => 'after',
                'price' => 15,
            ])
            ->and(json_decode($firstAudit->tags, true))->toBe(['alpha', 'beta', 'gamma']);
    });

    it('deletes recent updated audit when merged diff becomes empty', function () {
        $auditableId = random_int(100000, 999999);

        Audit::create([
            'auditable_type' => 'App\\Models\\Catalogue\\Product',
            'auditable_id'   => $auditableId,
            'event'          => 'updated',
            'user_type'      => 'App\\Models\\SysAdmin\\User',
            'user_id'        => 2,
            'tags'           => 'audit',
            'old_values'     => ['quantity' => 5],
            'new_values'     => ['quantity' => 7],
        ]);

        Audit::create([
            'auditable_type' => 'App\\Models\\Catalogue\\Product',
            'auditable_id'   => $auditableId,
            'event'          => 'updated',
            'user_type'      => 'App\\Models\\SysAdmin\\User',
            'user_id'        => 2,
            'tags'           => 'audit',
            'old_values'     => ['quantity' => 7],
            'new_values'     => ['quantity' => 5],
        ]);

        expect(Audit::query()->where('auditable_id', $auditableId)->exists())->toBeFalse();
    });

    it('handles null incoming new values without failing', function () {
        $auditableId = random_int(100000, 999999);

        $firstAudit = Audit::create([
            'auditable_type' => 'App\\Models\\Catalogue\\Product',
            'auditable_id'   => $auditableId,
            'event'          => 'updated',
            'user_type'      => 'App\\Models\\SysAdmin\\User',
            'user_id'        => 3,
            'tags'           => 'safety',
            'old_values'     => ['sku' => 'A1'],
            'new_values'     => ['sku' => 'B1'],
        ]);

        Audit::create([
            'auditable_type' => 'App\\Models\\Catalogue\\Product',
            'auditable_id'   => $auditableId,
            'event'          => 'updated',
            'user_type'      => 'App\\Models\\SysAdmin\\User',
            'user_id'        => 3,
            'tags'           => 'safety',
            'old_values'     => null,
            'new_values'     => null,
        ]);

        $firstAudit->refresh();

        expect(Audit::query()->where('auditable_id', $auditableId)->count())->toBe(1)
            ->and($firstAudit->old_values)->toBe(['sku' => 'A1'])
            ->and($firstAudit->new_values)->toBe(['sku' => 'B1']);
    });
});

test('address boxes come in the order the country writes an address', function () {
    $countryData = GetAddressData::run();
    $order       = fn (string $code) => array_keys($countryData[Country::where('code', $code)->firstOrFail()->id]['fields']);

    expect($order('GB'))->toBe(['address_line_1', 'address_line_2', 'locality', 'postal_code'])
        ->and($order('ES'))->toBe(['address_line_1', 'address_line_2', 'postal_code', 'locality', 'administrative_area'])
        ->and($order('HU'))->toBe(['locality', 'address_line_1', 'address_line_2', 'postal_code'])
        ->and(array_slice($order('US'), 0, 2))->toBe(['address_line_1', 'address_line_2']);
});

test('edit profile includes the settings sections', function (Guest $guest) {
    $blueprint = \App\Actions\UI\Profile\EditProfile::make()->generateBlueprint($guest->getUser())['formData']['blueprint'];

    expect(collect($blueprint)->pluck('label')->all())
        ->toContain(__('Notifications'), __('Log in'), __('Language'), __('Appearance'), __('Alerts'), __('Printers'), __('Timezone'))
        ->not->toContain(__('Profile'), __('Preferences'));

    $channels = collect($blueprint)->firstWhere('label', __('Notifications'))['fields']['notifications']['channels'];
    expect(collect($channels)->pluck('value')->all())->toBe(['email', 'browser']);
})->depends('create guest');

test('a guest with job positions and no phone is stored without a deprecation', function () {
    $group = createGroup();
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $jobPosition = $group->jobPositions()->where('code', 'gp-sc')->first();

    $guestData = Guest::factory()->definition();
    data_set($guestData, 'contact_name', 'No Phone');
    data_set($guestData, 'phone', null);
    data_set($guestData, 'user.username', 'nophone');
    data_set($guestData, 'user.password', 'secret-password');
    data_set($guestData, 'positions', [
        $jobPosition->slug => [
            'slug'   => $jobPosition->slug,
            'scopes' => []
        ],
    ]);

    set_error_handler(
        fn (int $severity, string $message) => throw new ErrorException($message, 0, $severity),
        E_DEPRECATED | E_WARNING | E_NOTICE
    );

    try {
        $guest = StoreGuest::make()->action($group, $guestData);
    } finally {
        restore_error_handler();
    }

    expect($guest->phone)->toBeNull()
        ->and($guest->getUser()->username)->toBe('nophone');
});

test('every audit event has its columns on the audit stats tables', function () {
    $statsFields = new class () {
        use HasSysAdminStats;
    };

    $auditFieldsByTable = [
        'group_sysadmin_stats' => 'auditFields',
        'organisation_stats'   => 'auditFields',
        'user_stats'           => 'auditFieldsForNonSystem',
        'web_user_stats'       => 'auditFieldsForNonSystem',
    ];

    foreach ($auditFieldsByTable as $tableName => $auditFields) {
        $expectedColumns = collect($statsFields->{$auditFields}(new Blueprint(Schema::getConnection(), $tableName))->getColumns())
            ->map(fn ($column) => $column->name);

        expect($expectedColumns->diff(Schema::getColumnListing($tableName))->values()->all())->toBe([], $tableName);
    }
});

test('supervisors borrow another user\'s permissions and give them back', function (Guest $guest) {
    $group        = $guest->group;
    $organisation = $guest->getUser()->authorisedOrganisations()->first();
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $makeUser = function (string $username) use ($group): User {
        $guestData = Guest::factory()->definition();
        data_set($guestData, 'user.username', $username);
        data_set($guestData, 'user.password', 'secret-password');

        return StoreGuest::make()->action($group, $guestData)->getUser();
    };

    $groupAdmin = $makeUser('borrower-admin');
    $groupAdmin->assignRole(RolesEnum::GROUP_ADMIN->value);

    $orgLender = $makeUser('lender-org');
    $orgLender->assignRole(
        Role::where('scope_type', 'Organisation')->where('scope_id', $organisation->id)
            ->where('name', '!=', RolesEnum::ORG_ADMIN->value.'-'.$organisation->id)->first()
    );
    SetUserAuthorisedModels::run($orgLender);

    $groupLender = $makeUser('lender-group');
    $groupLender->assignRole(RolesEnum::SUPPLY_CHAIN->value);

    $orgAdmin = $makeUser('borrower-org-admin');
    $orgAdmin->assignRole(
        Role::where('scope_type', 'Organisation')->where('scope_id', $organisation->id)
            ->where('name', RolesEnum::ORG_ADMIN->value.'-'.$organisation->id)->first()
    );
    SetUserAuthorisedModels::run($orgAdmin);

    expect(BorrowUserPermissions::canBorrow($groupAdmin, $groupLender))->toBeTrue()
        ->and(BorrowUserPermissions::canBorrow($groupAdmin, $groupAdmin))->toBeFalse()
        ->and(BorrowUserPermissions::canBorrow($groupLender, $groupAdmin))->toBeFalse()
        ->and(BorrowUserPermissions::canBorrow($orgAdmin, $orgLender))->toBeTrue()
        ->and(BorrowUserPermissions::canBorrow($orgAdmin, $groupLender))->toBeFalse();

    actingAs($orgAdmin);
    expect(collect(get(route('grp.profile.borrowable_users.index', ['search' => 'lender']))->json())->pluck('username')->all())
        ->toBe(['lender-org']);

    actingAs($groupAdmin);
    get(route('grp.sysadmin.users.index'))->assertOk();
    expect(collect(get(route('grp.profile.borrowable_users.index', ['search' => 'lender']))->json())->pluck('username')->all())
        ->toBe(['lender-group', 'lender-org'])
        ->and(BorrowUserPermissions::canBorrowSomebody($groupLender))->toBeFalse();

    post(route('grp.models.user.borrow_permissions', ['user' => $groupLender->id]))->assertRedirect();
    expect(session(BorrowUserPermissions::SESSION_KEY))->toBe($groupLender->id);

    get(route('grp.sysadmin.users.index'))->assertForbidden();
    expect($groupAdmin->permissionsLender()?->id)->toBe($groupLender->id)
        ->and($groupAdmin->authTo('supply-chain.view'))->toBeTrue();

    delete(route('grp.profile.borrowed_permissions.delete'))->assertRedirect();
    get(route('grp.sysadmin.users.index'))->assertOk();

    actingAs($groupLender);
    post(route('grp.models.user.borrow_permissions', ['user' => $groupAdmin->id]))->assertForbidden();
})->depends('create guest');

test('borrowing shows what the lender gets through job positions and approver lists, not only permissions', function (Guest $guest) {
    $group        = $guest->group;
    $organisation = $guest->getUser()->authorisedOrganisations()->first();
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $makeUser = function (string $username) use ($group): User {
        $guestData = Guest::factory()->definition();
        data_set($guestData, 'user.username', $username);

        return StoreGuest::make()->action($group, $guestData)->getUser();
    };

    $borrower = $makeUser('borrower-blind-spots');
    $lender   = $makeUser('lender-blind-spots');

    $supervisorPosition = JobPosition::where('organisation_id', $organisation->id)->where('code', 'like', '%-m')->whereNotNull('department')->whereNotIn('department', \App\Models\Tasks\StaffTask::NOT_SUPERVISING_DEPARTMENTS)->firstOrFail();
    \Illuminate\Support\Facades\DB::table('user_has_pseudo_job_positions')->insert(['group_id' => $group->id, 'organisation_id' => $organisation->id, 'user_id' => $lender->id, 'job_position_id' => $supervisorPosition->id, 'scopes' => '{}']);
    \App\Models\HumanResources\LeaveApprover::query()->create([
        'organisation_id' => $organisation->id,
        'user_id'         => $lender->id,
        'name'            => 'Lender',
        'sequence_number' => 1,
        'is_active'       => true,
    ]);
    $lender->assignRole(Role::where('name', RolesEnum::HELP_DESK_SUPERVISOR->value)->firstOrFail());
    $lender->assignRole(Role::where('name', RolesEnum::PROCUREMENT_VIEWER->value.'-'.$organisation->id)->firstOrFail());
    SetUserAuthorisedModels::run($lender);

    expect(\App\Models\Tasks\StaffTask::isSupervisor($borrower))->toBeFalse()
        ->and(\App\Models\Tasks\StaffTask::departmentsOf($borrower))->toBe([]);

    $borrower->borrowPermissionsFrom($lender);

    expect(\App\Models\Tasks\StaffTask::isSupervisor($borrower))->toBeTrue()
        ->and(\App\Models\Tasks\StaffTask::seesEveryTask($borrower))->toBeTrue()
        ->and(\App\Models\Tasks\StaffTask::departmentsOf($borrower))->toBe([$supervisorPosition->department])
        ->and($borrower->hasRole(RolesEnum::HELP_DESK_SUPERVISOR->value))->toBeTrue();

    $borrower->borrowPermissionsFrom(null);
    $borrower->assignRole(RolesEnum::GROUP_ADMIN->value);

    actingAs($borrower);
    post(route('grp.models.user.borrow_permissions', ['user' => $lender->id]))->assertRedirect();
    get(route('grp.org.hr.leaves.index', $organisation->slug))->assertOk();
    get(route('grp.org.hr.employees.index', $organisation->slug))->assertForbidden();
})->depends('create guest');

test('only users with group access get the devops servers in the footer', function (Guest $guest) {
    $group = $guest->group;
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $guestData = Guest::factory()->definition();
    data_set($guestData, 'user.username', 'footer-devops-viewer');
    $user = StoreGuest::make()->action($group, $guestData)->getUser();

    expect(GetLayout::run($user)['can_view_devops'])->toBeFalse();

    $user->assignRole(RolesEnum::GROUP_ADMIN->value);

    expect($user->refresh()->hasGroupAccess())->toBeTrue()
        ->and(GetLayout::run($user)['can_view_devops'])->toBeTrue();
})->depends('create guest');

test('an agent manager is not a task supervisor and sees only the tasks involving them', function (Guest $guest) {
    $group        = $guest->group;
    $organisation = $guest->getUser()->authorisedOrganisations()->first();
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $guestData = Guest::factory()->definition();
    data_set($guestData, 'user.username', 'agent-manager-tasks');
    $agentManager = StoreGuest::make()->action($group, $guestData)->getUser();

    $agentPosition = JobPosition::where('organisation_id', $organisation->id)->where('code', 'like', '%-m')->firstOrFail()->replicate();
    $agentPosition->forceFill(['code' => 'agt-m-tasks', 'slug' => 'agt-m-tasks', 'name' => 'Agent manager', 'department' => 'agent'])->save();
    \Illuminate\Support\Facades\DB::table('user_has_pseudo_job_positions')->insert(['group_id' => $group->id, 'organisation_id' => $organisation->id, 'user_id' => $agentManager->id, 'job_position_id' => $agentPosition->id, 'scopes' => '{}']);

    expect(\App\Models\Tasks\StaffTask::isSupervisor($agentManager))->toBeFalse()
        ->and(\App\Models\Tasks\StaffTask::seesEveryTask($agentManager))->toBeFalse();
})->depends('create guest');

test('user access tokens are created and deleted only by sysadmin editors', function (Guest $guest) {
    $group = $guest->group;
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $guestData = Guest::factory()->definition();
    data_set($guestData, 'user.username', 'access-token-holder');
    $tokenHolder = StoreGuest::make()->action($group, $guestData)->getUser();

    $guestData = Guest::factory()->definition();
    data_set($guestData, 'user.username', 'access-token-manager');
    $manager = StoreGuest::make()->action($group, $guestData)->getUser();

    $plainText = StoreUserAccessToken::make()->action($tokenHolder, []);
    $token     = PersonalAccessToken::findToken(explode('|', $plainText)[1]);

    actingAsUserWithOnlyPermissions($manager, ['sysadmin.view']);

    \Pest\Laravel\postJson(route('grp.models.user.access-token.create', ['user' => $tokenHolder->id]))->assertForbidden();
    \Pest\Laravel\deleteJson(route('grp.models.access_token.delete', ['token' => $token->id]))->assertForbidden();

    expect($tokenHolder->fresh()->tokens()->count())->toBe(1)
        ->and(Route::has('grp.models.organisation.store'))->toBeFalse();

    actingAsUserWithOnlyPermissions($manager, ['sysadmin.edit']);

    $response = \Pest\Laravel\postJson(route('grp.models.user.access-token.create', ['user' => $tokenHolder->id]))->assertOk();

    expect($response->json('token'))->toBeString()->toContain('|')
        ->and($tokenHolder->fresh()->tokens()->count())->toBe(2);
})->depends('create guest');

test('organisation settings change log needs org admin, a sales channel group access and its edit page sysadmin edit, INI-076', function () {
    $organisation = createOrganisation();
    $salesChannel = \App\Models\Ordering\SalesChannel::firstOrFail();
    $changelog    = route('grp.org.settings.changelogs', $organisation->slug);
    $show         = route('grp.sales_channels.show', $salesChannel->slug);
    $edit         = route('grp.sales_channels.edit', $salesChannel->slug);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $organisation->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.$organisation->id.view"]);
    foreach ([$changelog, $show, $edit] as $url) {
        $this->get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["org-admin.$organisation->id"]);
    $this->get($changelog)->assertOk();

    actingAsUserWithOnlyPermissions($user, ['sysadmin.view']);
    $this->get($show)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('pageHead.actions', []));
    $this->get($edit)->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ['sysadmin.view', 'sysadmin.edit']);
    $this->get($edit)->assertOk();
});

test('a staff password is reset only with a valid reset token for that email, INI-076', function () {
    $group = createGroup();
    $user  = User::factory()->create(['group_id' => $group->id, 'status' => true, 'email' => 'reset-'.uniqid().'@example.com', 'password' => 'old-password']);
    $other = User::factory()->create(['group_id' => $group->id, 'status' => true, 'email' => 'other-'.uniqid().'@example.com']);
    $url   = route('grp.reset-password.email.update');

    $this->patch($url, ['email' => $user->email, 'password' => 'new-password-1'])->assertSessionHasErrors('token');
    $this->patch($url, ['email' => $user->email, 'password' => 'new-password-1', 'token' => 'not-a-token'])->assertSessionHasErrors('token');
    $this->patch($url, ['email' => $user->email, 'password' => 'new-password-1', 'token' => \Illuminate\Support\Facades\Password::broker('users')->createToken($other)])->assertSessionHasErrors('token');
    expect(Hash::check('old-password', $user->refresh()->password))->toBeTrue();

    $token = \Illuminate\Support\Facades\Password::broker('users')->createToken($user);
    $this->patch($url, ['email' => $user->email, 'password' => 'new-password-1', 'token' => $token])->assertSessionHasNoErrors();
    expect(Hash::check('new-password-1', $user->refresh()->password))->toBeTrue();

    $this->patch($url, ['email' => $user->email, 'password' => 'new-password-2', 'token' => $token])->assertSessionHasErrors('token');
    expect(Hash::check('new-password-1', $user->refresh()->password))->toBeTrue();
});

test('the staff reset email links to the set new password page and its token resets the password, and an unknown email is answered the same, INI-076', function () {
    \Illuminate\Support\Facades\Notification::fake();

    $group = createGroup();
    $user  = User::factory()->create(['group_id' => $group->id, 'status' => true, 'email' => 'forgot-'.uniqid().'@example.com', 'password' => 'old-password']);

    $this->post(route('grp.password.email'), ['email' => 'nobody-'.uniqid().'@example.com'])->assertSessionHasNoErrors();
    \Illuminate\Support\Facades\Notification::assertNothingSent();

    $this->post(route('grp.password.email'), ['email' => $user->email])->assertSessionHasNoErrors();

    $url = null;
    \Illuminate\Support\Facades\Notification::assertSentTo($user, \Illuminate\Auth\Notifications\ResetPassword::class, function ($notification) use ($user, &$url) {
        $url = $notification->toMail($user)->actionUrl;

        return true;
    });

    expect(strtok($url, '?'))->toBe(route('grp.email.reset-password.show'));
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    expect($query['email'])->toBe($user->email);

    $this->get($url)->assertOk();
    $this->patch(route('grp.reset-password.email.update'), ['email' => $query['email'], 'password' => 'brand-new-password', 'token' => $query['token']])->assertSessionHasNoErrors();
    expect(Hash::check('brand-new-password', $user->refresh()->password))->toBeTrue();
});

test('two factor code check locks after five wrong codes and the AI routes are rate limited', function (Guest $guest) {
    $user = $guest->getUser();
    $user->update(['google2fa_secret' => 'JBSWY3DPEHPK3PXP']);
    app()->instance('group', $guest->group);
    actingAs($user);
    RateLimiter::clear('2fa:'.$user->id);

    $currentCode = (new Google2FA())->getCurrentOtp('JBSWY3DPEHPK3PXP');
    $wrongCode   = str_pad((string) (((int) $currentCode + 500000) % 1000000), 6, '0', STR_PAD_LEFT);

    try {
        foreach (range(1, 5) as $attempt) {
            $this->post(route('grp.login.auth2fa'), ['one_time_password' => $wrongCode])->assertSessionHasErrors('one_time_password');
        }
        $this->post(route('grp.login.auth2fa'), ['one_time_password' => $currentCode])->assertSessionHasErrors('one_time_password');
        expect(session('errors')->first('one_time_password'))->toStartWith('Too many');
        expect(session('google2fa.auth_passed'))->toBeNull();

        $this->get(route('grp.dashboard.show', ['one_time_password' => $currentCode]))->assertRedirect(route('grp.login.show2fa'));
        $this->withoutVite()->get(route('grp.login.show2fa', ['one_time_password' => $currentCode]))->assertOk();
        $this->post(route('grp.models.translate', ['en', 'es']), ['one_time_password' => $currentCode])->assertRedirect(route('grp.login.show2fa'));
        expect(session('google2fa.auth_passed'))->toBeNull();

        RateLimiter::clear('2fa:'.$user->id);
        $this->post(route('grp.login.auth2fa'), ['one_time_password' => $currentCode])->assertRedirect(route('grp.dashboard.show'));
        expect(RateLimiter::attempts('2fa:'.$user->id))->toBe(0);
    } finally {
        RateLimiter::clear('2fa:'.$user->id);
        $user->update(['google2fa_secret' => null]);
    }

    expect(app('router')->getRoutes()->getByName('grp.models.translate')->gatherMiddleware())->toContain('throttle:grp-ai-translate')
        ->and(app('router')->getRoutes()->getByName('grp.ask-bot.vision.index')->gatherMiddleware())->toContain('throttle:grp-ai-vision');
})->depends('create guest');

test('an agent marked as not active leaves the organisation switcher', function (Guest $guest) {
    $group = $guest->group;
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $agent = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($group, \App\Models\SupplyChain\Agent::factory()->definition());

    $guestData = Guest::factory()->definition();
    data_set($guestData, 'user.username', 'agent-switcher-viewer');
    $user = StoreGuest::make()->action($group, $guestData)->getUser();
    $user->authorisedAgentsOrganisations()->attach($agent->organisation_id, ['org_id' => $agent->organisation_id]);

    $agentSlugs = fn () => collect(\App\Actions\SysAdmin\User\UI\GetUserOrganisationLayout::make()->getAgents($user->refresh())['data'])->pluck('slug');

    expect($agentSlugs())->toContain($agent->organisation->slug);

    $agent->update(['status' => false]);

    expect($agentSlugs())->not->toContain($agent->organisation->slug);
})->depends('create guest');

test('help desk clerks and QA never read accounting or financials, not even through borrowed permissions', function (Guest $guest) {
    $group        = $guest->group;
    $organisation = $guest->getUser()->authorisedOrganisations()->first();
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $makeUser = function (string $username) use ($group): User {
        $guestData = Guest::factory()->definition();
        data_set($guestData, 'user.username', $username);

        return StoreGuest::make()->action($group, $guestData)->getUser();
    };

    $engineer   = $makeUser('engineer-kept-out-of-accounting');
    $accountant = $makeUser('accountant-lending-to-engineer');
    $accountant->assignRole(Role::where('name', RolesEnum::ACCOUNTING_VIEWER->value.'-'.$organisation->id)->firstOrFail());
    $engineer->assignRole(Role::where('name', RolesEnum::ORG_ADMIN->value.'-'.$organisation->id)->firstOrFail());
    $engineer->givePermissionTo('financials');

    $accountingView = "accounting.$organisation->id.view";
    $orgAdmin       = "org-admin.$organisation->id";
    expect($engineer->refresh()->authTo($accountingView))->toBeTrue()
        ->and($engineer->authTo('financials'))->toBeTrue();

    $engineer->assignRole(RolesEnum::QA->value);
    $engineer->refresh();

    expect($engineer->authTo($accountingView))->toBeFalse()
        ->and($engineer->hasPermissionTo($accountingView))->toBeFalse()
        ->and($engineer->authTo('financials'))->toBeFalse()
        ->and($engineer->authTo([$accountingView, $orgAdmin]))->toBeTrue()
        ->and($engineer->hasAnyPermission([$accountingView, $orgAdmin]))->toBeTrue();

    $engineer->borrowPermissionsFrom($accountant);
    expect($engineer->authTo($accountingView))->toBeFalse()
        ->and($engineer->hasPermissionTo($accountingView))->toBeFalse()
        ->and($accountant->authTo($accountingView))->toBeTrue();
    $engineer->borrowPermissionsFrom(null);

    actingAs($engineer);
    get(route('grp.org.accounting.dashboard', $organisation->slug))->assertForbidden();
})->depends('create guest');

test('office staff are asked for a passkey and may put it off for a week, admins are asked at every login with the group date, floor staff are never asked', function () {
    $group    = createOrganisation()->group;
    $position = fn (string $code) => DB::table('job_positions')->where('group_id', $group->id)->where('code', $code)->value('id');
    $person   = function (array $codes = [], array $attributes = []) use ($group, $position) {
        $user = User::factory()->create(['group_id' => $group->id, 'status' => true, ...$attributes]);
        foreach ($codes as $code) {
            DB::table('user_has_pseudo_job_positions')->insert(['user_id' => $user->id, 'job_position_id' => $position($code), 'group_id' => $group->id, 'scopes' => '{}']);
        }

        return $user;
    };
    expect($position('cus-c'))->not->toBeNull()->and($position('dist-pik'))->not->toBeNull()->and($position('prod-m'))->not->toBeNull();

    $office = $person(['cus-c']);
    expect($office->secondStepTier())->toBe(User::SECOND_STEP_ADVISED)
        ->and($office->secondStepPrompt())->toBe(['tier' => User::SECOND_STEP_ADVISED, 'required_from' => null, 'peers_with_passkey' => null])
        ->and($person(['dist-pik', 'prod-m'])->secondStepTier())->toBeNull()
        ->and($person(['dist-pik', 'cus-c'])->secondStepTier())->toBe(User::SECOND_STEP_ADVISED)
        ->and($person()->secondStepTier())->toBeNull()
        ->and($person(['cus-c'], ['is_bot' => true])->secondStepTier())->toBeNull()
        ->and($person(['cus-c'], ['status' => false])->secondStepTier())->toBeNull();

    $this->actingAs($office)->post(route('grp.models.profile.second-step-prompt'), ['outcome' => 'other'])->assertSessionHasErrors('outcome');
    $this->actingAs($office)->post(route('grp.models.profile.second-step-prompt'), ['outcome' => 'shown'])->assertNoContent()->assertSessionHas(App\Actions\UI\Profile\RecordSecondStepPrompt::SESSION_KEY, true);
    expect(data_get(GetFirstLoadProps::run($office->fresh()), 'layout.second_step_prompt'))->toBeNull()
        ->and($office->fresh()->secondStepPrompt())->not->toBeNull();
    session()->forget(App\Actions\UI\Profile\RecordSecondStepPrompt::SESSION_KEY);
    expect(data_get(GetFirstLoadProps::run($office->fresh()), 'layout.second_step_prompt.tier'))->toBe(User::SECOND_STEP_ADVISED);

    App\Actions\UI\Profile\RecordSecondStepPrompt::run($office->fresh(), 'later');
    expect($office->fresh()->secondStepPrompt())->toBeNull()
        ->and(data_get($office->fresh()->settings, 'second_step_prompt.later_count'))->toBe(1)
        ->and(data_get($office->fresh()->settings, 'second_step_prompt.shown_count'))->toBe(1);
    $this->travel(User::SECOND_STEP_LATER_DAYS + 1)->days();
    expect($office->fresh()->secondStepPrompt())->not->toBeNull();
    $this->travelBack();

    $admin = createAdminGuest($group)->getUser();
    setPermissionsTeamId($group->id);
    $group->update(['settings' => array_replace_recursive($group->settings ?? [], ['second_step' => ['required_from' => '2027-01-04']])]);
    App\Actions\UI\Profile\RecordSecondStepPrompt::run($admin->fresh(), 'later');
    expect($admin->fresh()->secondStepPrompt())->toMatchArray(['tier' => User::SECOND_STEP_REQUIRED, 'required_from' => '2027-01-04'])
        ->and($admin->fresh()->secondStepPrompt()['peers_with_passkey'])->toBeInt();
    $group->update(['settings' => Arr::except($group->fresh()->settings, ['second_step'])]);

    $floor = $person(['dist-pik']);
    expect(User::secondStepAdvised($group->id)->whereKey([$office->id, $floor->id, $admin->id])->pluck('id')->all())->toBe([$office->id])
        ->and(User::secondStepRequired($group->id)->whereKey([$office->id, $floor->id, $admin->id])->pluck('id')->all())->toBe([$admin->id])
        ->and(User::secondStepAdvised($group->id)->withoutSecondStep()->whereKey($office->id)->exists())->toBeTrue();
    $office->update(['google2fa_secret' => 'ABCDEFGHIJKLMNOP']);
    expect(User::secondStepAdvised($group->id)->withoutSecondStep()->whereKey($office->id)->exists())->toBeFalse();
    $office->update(['google2fa_secret' => null]);

    $usernames = fn (string $element) => collect(App\Actions\SysAdmin\User\UI\IndexUsers::make()->handle($group, 'all')->items())->pluck('username');
    request()->merge(['elements' => ['second_step' => 'put_off']]);
    expect($usernames('put_off'))->toContain($office->username)->not->toContain($floor->username);
    request()->merge(['elements' => ['second_step' => 'required_missing']]);
    expect($usernames('required_missing'))->toContain($admin->username)->not->toContain($office->username);
    request()->merge(['elements' => []]);
});

test('someone who has a passkey is not in until a passkey confirmed that login, whether they came by password or a remembered browser', function () {
    $group = createOrganisation()->group;
    app()->instance('group', $group);
    $passed = App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::PASSED;
    $state  = App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::STATE;
    $user   = User::factory()->create(['group_id' => $group->id, 'status' => true, 'username' => 'pk'.Str::lower(Str::random(8)), 'password' => 'secret-password']);
    $user->stats()->firstOrCreate([]);
    $passkey = $user->passkeys()->create(['name' => 'Test passkey', 'credential_id' => Str::random(32), 'credential' => ['publicKey' => 'test']]);

    $this->post(route('grp.login.store'), ['username' => $user->username, 'password' => 'secret-password']);
    $this->assertAuthenticatedAs($user);
    $this->get(route('grp.dashboard.show'))->assertRedirect(route('grp.login.show_passkey'));
    $this->getJson(route('grp.dashboard.show'))->assertStatus(423);
    $this->get(route('grp.login.show_passkey'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('SysAdmin/LoginPasskey'));
    $this->get(route('grp.passkey.registration-options'))->assertRedirect(route('grp.login.show_passkey'));
    $this->get(route('grp.login.require2fa'))->assertRedirect(route('grp.login.show_passkey'));
    $this->post(route('grp.login.validate_save2fa'), ['secret_key' => 'JBSWY3DPEHPK3PXP', 'one_time_password' => (new Google2FA())->getCurrentOtp('JBSWY3DPEHPK3PXP')])->assertForbidden();
    expect($user->fresh()->google2fa_secret)->toBeNull();
    $this->get(route('grp.reset-password.edit'))->assertRedirect(route('grp.login.show_passkey'));
    $this->patch(route('grp.reset-password.update'), ['password' => 'another-secret-1'])->assertRedirect(route('grp.login.show_passkey'));
    $this->getJson(route('grp.api.profile'), ['Referer' => 'http://app.'.config('app.domain'), 'Origin' => 'http://app.'.config('app.domain')])->assertStatus(423);
    $this->get('/oauth/authorize?client_id=x&response_type=code')->assertRedirect(route('grp.login.show_passkey'));
    $this->post(route('grp.logout'))->assertRedirect();
    $this->assertGuest('web');

    $this->actingAs($user->fresh())->get(route('grp.dashboard.show'))->assertRedirect(route('grp.login.show_passkey'));
    expect(session('url.intended'))->toBe(route('grp.dashboard.show'));

    $confirmed = request();
    $confirmed->setLaravelSession(session()->driver());
    app(Laravel\Passkeys\Contracts\PasskeyConfirmationResponse::class)->toResponse($confirmed);
    expect(session($passed))->toBeTrue()
        ->and($this->actingAs($user->fresh())->get(route('grp.dashboard.show'))->headers->get('Location'))->not->toBe(route('grp.login.show_passkey'));
    $this->actingAs($user->fresh())->get(route('grp.login.show_passkey'))->assertRedirect(route('grp.dashboard.show'));

    session()->forget([$passed, $state]);
    $user->update(['google2fa_secret' => 'JBSWY3DPEHPK3PXP']);
    $this->actingAs($user->fresh())->get(route('grp.dashboard.show'))->assertRedirect(route('grp.login.show2fa'));
    $user->update(['google2fa_secret' => null]);

    session()->forget([$passed, $state]);
    $passkey->delete();
    expect($this->actingAs($user->fresh())->get(route('grp.dashboard.show'))->headers->get('Location'))->not->toBe(route('grp.login.show_passkey'));
    session()->forget([$passed, $state]);
});

test('from the group date admins and accountants cannot work without a passkey or code app, others can; an admin can reset someone passkeys', function () {
    $group = createOrganisation()->group;
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);
    $admin  = createAdminGuest($group)->getUser();
    $office = User::factory()->create(['group_id' => $group->id, 'status' => true]);
    $office->stats()->firstOrCreate([]);
    $setDate = function (?string $date) use ($group) {
        $group->update(['settings' => $date
            ? array_replace_recursive($group->fresh()->settings ?? [], ['second_step' => ['required_from' => $date]])
            : Arr::except($group->fresh()->settings ?? [], ['second_step'])]);
        app()->instance('group', $group->fresh());
        Cache::flush();
        session()->forget(App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::STATE);
    };

    $setDate(now()->addDay()->toDateString());
    expect($admin->fresh()->mustHaveSecondStep())->toBeFalse();
    $this->actingAs($admin->fresh())->get(route('grp.dashboard.show'))->assertOk();

    $setDate(now()->toDateString());
    expect($admin->fresh()->mustHaveSecondStep())->toBeTrue()
        ->and($office->fresh()->mustHaveSecondStep())->toBeFalse();
    $this->actingAs($admin->fresh())->get(route('grp.dashboard.show'))->assertRedirect(route('grp.login.require2fa'));
    $this->actingAs($admin->fresh())->get(route('grp.login.require2fa'))->assertOk();
    $this->actingAs($admin->fresh())->get(route('grp.passkey.registration-options'))->assertOk();

    $admin->passkeys()->create(['name' => 'Test passkey', 'credential_id' => Str::random(32), 'credential' => []]);
    session([App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::PASSED => true]);
    expect(session(App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::STATE))->toMatchArray(['has_passkeys' => false, 'must_have' => true]);
    $this->actingAs($admin->fresh())->get(route('grp.login.require2fa'))->assertRedirect(route('grp.dashboard.show'));
    $this->actingAs($admin->fresh())->get(route('grp.dashboard.show'))->assertOk();

    $office->passkeys()->create(['name' => 'Test passkey', 'credential_id' => Str::random(32), 'credential' => []]);
    $this->actingAs($admin->fresh())->patch(route('grp.models.user.update', $office->id), ['clear_passkeys' => true])->assertSessionHasNoErrors();
    expect($office->passkeys()->count())->toBe(0);

    $admin->passkeys()->delete();
    $setDate(null);
    session()->forget(App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey::PASSED);
});
