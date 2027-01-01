<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 04 Dec 2023 16:30:16 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Models\SysAdmin;

use App\Actions\Chat\Staff\Presence\StaffPresence;
use App\Audits\Redactors\PasswordRedactor;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Enums\SysAdmin\Authorisation\OrganisationPermissionsEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Enums\SysAdmin\User\UserAuthTypeEnum;
use App\Models\Analytics\UserRequest;
use App\Models\Catalogue\Shop;
use App\Models\Chat\ChatAgent;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\OutBoxHasSubscriber;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Helpers\Timezone;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\JobPosition;
use App\Models\Inventory\Warehouse;
use App\Models\Production\Production;
use App\Models\Traits\HasEmail;
use App\Models\Traits\HasImage;
use App\Models\Traits\HasRoles;
use App\Models\Traits\HasSearch;
use App\Models\Traits\IsUserable;
use App\Models\Traits\WithPushNotifications;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\PasskeyAuthenticatable;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Sluggable\SlugOptions;

/**
 * @property int $id
 * @property int $group_id
 * @property string $slug
 * @property bool $status
 * @property string $username
 * @property string|null $password
 * @property UserAuthTypeEnum $auth_type
 * @property string|null $contact_name no-normalised depends on parent
 * @property string|null $slack_user_id
 * @property string|null $nickname
 * @property string|null $email
 * @property int $number_models
 * @property int $number_active_models
 * @property int $number_employees
 * @property int $number_active_employees
 * @property int $number_guests
 * @property int $number_active_guests
 * @property int $number_authorised_organisations
 * @property int $number_authorised_shops
 * @property int $number_authorised_fulfilments
 * @property int $number_authorised_warehouses
 * @property int $number_authorised_productions
 * @property string|null $remember_token
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $settings
 * @property bool $reset_password
 * @property int $language_id
 * @property int|null $image_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $fetched_at
 * @property string|null $last_fetched_at
 * @property Carbon|null $deleted_at
 * @property string|null $delete_comment
 * @property string|null $source_id
 * @property array<array-key, mixed> $sources
 * @property string|null $legacy_password source password
 * @property string|null $google2fa_secret
 * @property bool $is_two_factor_required
 * @property array<int, string> $password_history
 * @property array<array-key, mixed> $bookmarks
 * @property int|null $employed_in_organisation_id
 * @property bool $is_bot
 * @property bool $can_use_mcp
 * @property bool $can_use_mcp_sql
 * @property bool $can_use_mcp_discontinue
 * @property bool $can_use_mcp_web
 * @property bool $can_use_mcp_redirects
 * @property bool $can_use_mcp_webpages
 * @property bool $can_use_mcp_mailshots
 * @property bool $can_use_mcp_mailshot_schedule
 * @property-read bool $can_use_mcp_info_websites
 * @property-read bool $can_create_mcp_info_websites
 * @property bool $can_use_mcp_procurement
 * @property bool $can_use_mcp_production
 * @property bool $can_use_mcp_place_orders
 * @property bool $can_use_mcp_prices
 * @property bool $can_use_mcp_offers
 * @property bool $can_use_mcp_costing
 * @property bool $can_use_mcp_customer_service
 * @property bool $can_use_mcp_goods
 * @property bool $can_use_mcp_locations
 * @property bool $can_use_mcp_settings
 * @property bool $can_use_verba_ai
 * @property bool $can_use_mcp_verba_as_me
 * @property bool $verba_full_member
 * @property bool $mcp_sql_unrestricted
 * @property int|null $timezone_id
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\Organisation> $authorisedAgentsOrganisations
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\Organisation> $authorisedDigitalAgencyOrganisations
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Fulfilment> $authorisedFulfilments
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\Organisation> $authorisedOrganisations
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Production> $authorisedProductions
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\Organisation> $authorisedShopOrganisations
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Shop> $authorisedShops
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Warehouse> $authorisedWarehouses
 * @property-read ChatAgent|null $chatAgent
 * @property-read \Illuminate\Database\Eloquent\Collection<int, DispatchedEmail> $dispatchedEmails
 * @property-read \App\Models\SysAdmin\Organisation|null $employedInOrganisation
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Employee> $employees
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Notifications\FcmToken> $fcmTokens
 * @property-read string $timezone_name
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\Guest> $guests
 * @property-read \App\Models\Helpers\Media|null $image
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $images
 * @property-read \App\Models\Helpers\Language $language
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Laravel\Passkeys\Passkey> $passkeys
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Spatie\Permission\Models\Permission> $permissions
 * @property-read \App\Models\SysAdmin\UserHasPseudoJobPositions|null $pivot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, JobPosition> $pseudoJobPositions
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\Role> $roles
 * @property-read \App\Models\Helpers\Media|null $seoImage
 * @property-read \App\Models\SysAdmin\UserStats|null $stats
 * @property-read \Illuminate\Database\Eloquent\Collection<int, OutBoxHasSubscriber> $subscribedOutboxes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\UserTimeSeries> $timeSeries
 * @property-read Timezone|null $timezone
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\UserHasAuthorisedModels> $userAuthorisedModels
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\UserFailedLogIn> $userFailedLogins
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SysAdmin\UserLogin> $userLogins
 * @property-read \Illuminate\Database\Eloquent\Collection<int, UserRequest> $userRequests
 * @method static \Database\Factories\SysAdmin\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User permission($permissions, $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User role($roles, $guard = null, $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutPermission($permissions)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutRole($roles, $guard = null)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutTrashed()
 * @mixin \Eloquent
 */
class User extends Authenticatable implements HasMedia, Auditable, PasskeyUser
{
    use HasEmail;
    use HasRoles;
    use WithPushNotifications;
    use IsUserable;
    use HasImage;
    use HasSearch;
    use PasskeyAuthenticatable;

    protected $guarded = [
    ];

    /**
     * Roles and permissions are all stored under the web guard. Without this,
     * spatie resolves the guard from the active auth driver, so requests
     * authenticated on another guard (mcp, mcp-oauth) match nothing.
     */
    protected $guard_name = 'web';

    protected $hidden = [
        'password',
        'remember_token',
        'google2fa_secret',
        'legacy_password',
        'password_history',
    ];

    protected $casts = [
        'data'                        => 'array',
        'settings'                    => 'array',
        'sources'                     => 'array',
        'bookmarks'                   => 'array',
        'status'                      => 'boolean',
        'verba_full_member'           => 'boolean',
        'auth_type'                   => UserAuthTypeEnum::class,
        'password'                    => 'hashed',
        'employed_in_organisation_id' => 'integer',
        'password_history'            => 'array',
    ];


    protected $attributes = [
        'data'      => '{}',
        'settings'  => '{}',
        'sources'   => '{}',
        'bookmarks' => '{}',
        'password_history' => '[]',
    ];

    public const int PASSWORD_HISTORY_SIZE = 4;

    public const array SIGN_IN_FIELDS = ['username', 'password', 'legacy_password', 'email', 'auth_type', 'reset_password', 'disable_2fa', 'clear_passkeys', 'is_two_factor_required', 'api_token'];

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if (!$user->isDirty('password')) {
                return;
            }

            $previousHash = $user->getOriginal('password');
            if ($previousHash) {
                $user->password_history = array_slice([$previousHash, ...($user->password_history ?? [])], 0, self::PASSWORD_HISTORY_SIZE - 1);
            }
        });
    }

    /**
     * The organisations whose sensitive information this person may read: payments out one by one with who was paid
     * (wages included), what the banks hold, and the invoices received that are not stock. Only what was given to them
     * personally counts: never a role, a leave cover or the permissions they borrow.
     *
     * @return array<int, int>
     */
    public function sensitiveInformationOrganisationIds(): array
    {
        return $this->personalOrganisationPermissionIds(OrganisationPermissionsEnum::SENSITIVE_INFORMATION);
    }

    /**
     * The organisations where a permission was given to this person directly: never through a role, a leave cover or
     * the permissions they borrow.
     *
     * @return array<int, int>
     */
    public function personalOrganisationPermissionIds(OrganisationPermissionsEnum $permission): array
    {
        $this->bindPermissionsTeam();

        return $this->permissions()
            ->where('permissions.scope_type', 'Organisation')
            ->whereRaw("permissions.name = ? || permissions.scope_id", [$permission->value.'.'])
            ->pluck('permissions.scope_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Sensitive information of an organisation is read, on screen and through an AI assistant, only by the people
     * given it one by one, on top of accounting view: no role, job position or SQL access carries it, and a group
     * admin or an engineer has none of it unless given it too. Never a bot, whose login several people use.
     */
    public function canSeeSensitiveInformation(Organisation $organisation): bool
    {
        return $this->status
            && !$this->is_bot
            && $this->authTo("accounting.$organisation->id.view")
            && in_array($organisation->id, $this->sensitiveInformationOrganisationIds(), true);
    }

    /**
     * Access administrators are the people chosen one by one to give access: privileged job positions, the AI
     * assistant switches, sensitive information, and how privileged people sign in. Only the permission given to them
     * directly counts, never a role, a leave cover or the permissions they borrow, and never a bot. System
     * administrators (sysadmin) keep the rest: who is active, names, lists and settings.
     */
    public function canGiveAccess(): bool
    {
        if (!$this->status || $this->is_bot || $this->permissionsLender() !== null) {
            return false;
        }

        $this->bindPermissionsTeam();

        return $this->permissions()->where('permissions.name', GroupPermissionsEnum::ACCESS_ADMINISTRATOR->value)->exists();
    }

    /**
     * Holds, as an employee or directly, a position with privileged permissions: signing in as this person reaches
     * money, staff records or administration.
     */
    public function holdsPositionWithPrivilegedPermissions(): bool
    {
        return $this->pseudoJobPositions()->withPrivilegedPermissions()->exists()
            || JobPosition::withPrivilegedPermissions()->whereIn('job_positions.id', fn ($query) => $query
                ->select('employee_has_job_positions.job_position_id')
                ->from('employee_has_job_positions')
                ->join('user_has_models', fn ($join) => $join
                    ->on('user_has_models.model_id', '=', 'employee_has_job_positions.employee_id')
                    ->where('user_has_models.model_type', 'Employee'))
                ->where('user_has_models.user_id', $this->id))->exists();
    }

    /**
     * Given the group admin position themselves: not through a leave cover or the permissions they borrow, and never
     * a bot.
     */
    public function isGroupAdminThemselves(): bool
    {
        return $this->status
            && !$this->is_bot
            && $this->permissionsLender() === null
            && $this->holdsGroupAdminPosition();
    }

    /**
     * Given the lead engineer position themselves, as isGroupAdminThemselves() means it.
     */
    public function isLeadEngineerThemselves(): bool
    {
        return $this->status
            && !$this->is_bot
            && $this->permissionsLender() === null
            && $this->holdsPositionWithRole(RolesEnum::HELP_DESK_SUPERVISOR);
    }

    private function holdsGroupAdminPosition(): bool
    {
        return $this->holdsPositionWithRole(RolesEnum::GROUP_ADMIN);
    }

    private function holdsPositionWithRole(RolesEnum $role): bool
    {
        return $this->pseudoJobPositions()->whereHas('roles', fn ($query) => $query->where('roles.name', $role->value))->exists();
    }

    /**
     * Whoever signs in as somebody with a privileged position, an access administrator, or somebody who reads wages
     * (on screen or with unrestricted SQL), gets what they have: only they themselves and access administrators change
     * how they sign in, create an API token for them or bring their suspended login back. Suspending stays with system
     * administrators, as a brake. Nothing is refused outside a request of a member of staff.
     *
     * @param iterable<User> $users
     * @param array<string, mixed> $modelData
     */
    public static function refuseSignInTakeover(iterable $users, array $modelData): void
    {
        $editor = request()->user();
        if (!$editor instanceof self || $editor->canGiveAccess()) {
            return;
        }

        $changesSignIn = Arr::hasAny($modelData, self::SIGN_IN_FIELDS);
        foreach ($users as $user) {
            if ($user->id === $editor->id || (!$changesSignIn && !(!$user->status && Arr::get($modelData, 'status')))) {
                continue;
            }

            abort_if(
                $user->mcp_sql_unrestricted || $user->sensitiveInformationOrganisationIds() !== [] || $user->holdsPositionWithPrivilegedPermissions()
                    || $user->permissions()->where('permissions.name', GroupPermissionsEnum::ACCESS_ADMINISTRATOR->value)->exists(),
                403,
                __('Only access administrators can change how this person signs in')
            );
        }
    }

    /**
     * Who is asked for a passkey or a code app, and how firmly. Admins and accountants ('required') can move money and
     * see pay, so they are asked at every login and must have one from the group's date. Everyone else with an office
     * position is 'advised'. People whose positions are all on the warehouse or production floor share tablets, where a
     * passkey protects nothing, and are never asked; nor is an account with no position, or a bot.
     */
    public const string SECOND_STEP_REQUIRED = 'required';

    public const string SECOND_STEP_ADVISED = 'advised';

    public const string SECOND_STEP_REQUIRED_ROLES = '^(group-admin|org-admin-\\d+|accounting-clerk-\\d+|accounting-supervisor-\\d+)$';

    public const string SECOND_STEP_FLOOR_POSITIONS = '^(wah-|gi-|dist-|prod-|ful-wc$)';

    public const int SECOND_STEP_LATER_DAYS = 7;

    public function secondStepTier(): ?string
    {
        if ($this->is_bot || !$this->status) {
            return null;
        }

        $isRequired = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', 'User')
            ->where('model_has_roles.model_id', $this->id)
            ->where('roles.name', '~', self::SECOND_STEP_REQUIRED_ROLES)
            ->exists();
        if ($isRequired) {
            return self::SECOND_STEP_REQUIRED;
        }

        $hasOfficePosition = DB::table('job_positions')
            ->where('code', '!~', self::SECOND_STEP_FLOOR_POSITIONS)
            ->where(fn ($query) => $query
                ->whereIn('id', DB::table('user_has_pseudo_job_positions')->where('user_id', $this->id)->select('job_position_id'))
                ->orWhereIn('id', DB::table('employee_has_job_positions')
                    ->join('user_has_models', fn ($join) => $join->on('user_has_models.model_id', '=', 'employee_has_job_positions.employee_id')->where('user_has_models.model_type', 'Employee'))
                    ->where('user_has_models.user_id', $this->id)
                    ->select('employee_has_job_positions.job_position_id')))
            ->exists();

        return $hasOfficePosition ? self::SECOND_STEP_ADVISED : null;
    }

    /**
     * True when this person may not work without a passkey or a code app: flagged one by one, or an admin or
     * accountant once the group's date (settings second_step.required_from) has come.
     */
    public function mustHaveSecondStep(?Group $group = null): bool
    {
        if ($this->is_two_factor_required) {
            return true;
        }

        $requiredFrom = Arr::get(($group ?? $this->group)->settings, 'second_step.required_from');

        return $requiredFrom && now()->toDateString() >= $requiredFrom && $this->secondStepTier() === self::SECOND_STEP_REQUIRED;
    }

    public function hasSecondStep(): bool
    {
        return $this->google2fa_secret || $this->passkeys()->exists();
    }

    /**
     * What the dialog after login shows, or null when this person is not asked now. An advised person who chose Later is
     * left alone for SECOND_STEP_LATER_DAYS; a required one is asked again at the next login.
     *
     * @return array{tier: string, required_from: string|null, peers_with_passkey: int|null}|null
     */
    public function secondStepPrompt(): ?array
    {
        if ($this->hasSecondStep()) {
            return null;
        }

        $tier = $this->secondStepTier();
        if ($tier === null) {
            return null;
        }

        $laterAt = Arr::get($this->settings, 'second_step_prompt.later_at');
        if ($tier === self::SECOND_STEP_ADVISED && $laterAt && now()->subDays(self::SECOND_STEP_LATER_DAYS)->lt($laterAt)) {
            return null;
        }

        $isRequired = $tier === self::SECOND_STEP_REQUIRED;

        return [
            'tier'              => $tier,
            'required_from'     => $isRequired ? Arr::get($this->group->settings, 'second_step.required_from') : null,
            'peers_with_passkey' => $isRequired ? self::secondStepRequired($this->group_id)->whereHas('passkeys')->count() : null,
        ];
    }

    /**
     * The other office people of a group: an office position, and not an admin or accountant.
     *
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public static function secondStepAdvised(int $groupId): \Illuminate\Database\Eloquent\Builder
    {
        $officePositions = DB::table('job_positions')->where('code', '!~', self::SECOND_STEP_FLOOR_POSITIONS)->select('id');

        return self::where('group_id', $groupId)->where('status', true)->where('is_bot', false)
            ->whereNotIn('id', self::secondStepRequired($groupId)->select('id'))
            ->where(fn ($query) => $query
                ->whereIn('id', DB::table('user_has_pseudo_job_positions')->whereIn('job_position_id', $officePositions)->select('user_id'))
                ->orWhereIn('id', DB::table('user_has_models')
                    ->join('employee_has_job_positions', 'employee_has_job_positions.employee_id', '=', 'user_has_models.model_id')
                    ->where('user_has_models.model_type', 'Employee')
                    ->whereIn('employee_has_job_positions.job_position_id', $officePositions)
                    ->select('user_has_models.user_id')));
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     */
    public function scopeWithoutSecondStep(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereNull('google2fa_secret')->whereDoesntHave('passkeys');
    }

    /**
     * The admins and accountants of a group: the people who must have a passkey or a code app.
     *
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public static function secondStepRequired(int $groupId): \Illuminate\Database\Eloquent\Builder
    {
        return self::where('group_id', $groupId)->where('status', true)->where('is_bot', false)
            ->whereIn('id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', 'User')
                ->where('roles.name', '~', self::SECOND_STEP_REQUIRED_ROLES)
                ->select('model_has_roles.model_id'));
    }

    public function getPasskeyUsername(): string
    {
        return $this->username;
    }

    public function getPasskeyDisplayName(): string
    {
        return $this->contact_name ?? $this->username;
    }

    public function appearance(): string
    {
        $appearance = Arr::get($this->settings, 'appearance');

        return in_array($appearance, ['light', 'dark'], true) ? $appearance : 'system';
    }

    public function chatName(): string
    {
        return $this->nickname ?: ($this->contact_name ?: $this->username);
    }

    /**
     * Focus mode, chosen next to the search, or the person's daily quiet hours: nothing pops up, rings,
     * emails, pushes or messages them on Slack until it ends; the bell and task list still fill.
     */
    public function isFocusing(): bool
    {
        return $this->quietUntil() !== null;
    }

    public function quietUntil(): ?\Carbon\CarbonInterface
    {
        return StaffPresence::quietUntil($this->settings, Arr::get($this->settings, 'quiet_hours') ? $this->timezone_name : 'UTC');
    }

    /**
     * The staff chat screens draw avatars through Image (avif and original, 1x and 2x) and TicketUserAvatar (original),
     * so the webp and png links GetPictureSources also signs are left out: they were half of every coworker and conversation list.
     */
    public static function chatAvatarOf(?array $sources): ?array
    {
        return $sources ? Arr::only($sources, ['original', 'original_2x', 'avif', 'avif_2x']) : null;
    }

    public function searchIndexShouldBeUpdated(): bool
    {
        return $this->wasRecentlyCreated
            || $this->wasChanged([
                'username',
                'email',
                'contact_name',
                'status',
                'created_at',
                'employed_in_organisation_id'
            ]);
    }

    public function toSearchableArray(): array
    {
        return [
            'id'                          => (string)$this->id,
            'username'                    => $this->username,
            'email'                       => (string)$this->email,
            'contact_name'                => (string)$this->contact_name,
            'status'                      => $this->status,
            'employed_in_organisation_id' => $this->employed_in_organisation_id,
            'created_at'                  => is_string($this->created_at) ? Carbon::parse($this->created_at)->timestamp : $this->created_at->timestamp,
        ];
    }

    public function generateTags(): array
    {
        return [
            'sysadmin'
        ];
    }

    protected array $auditInclude = [
        'status',
        'username',
        'password',
        'type',
        'auth_type',
        'contact_name',
        'email',
        'language_id',
        'verba_full_member',
        'can_use_mcp',
        'can_use_mcp_sql',
        'mcp_sql_unrestricted',
        'can_use_mcp_discontinue',
        'can_use_mcp_goods',
        'can_use_mcp_prices',
        'can_use_mcp_offers',
        'can_use_mcp_web',
        'can_use_mcp_redirects',
        'can_use_mcp_webpages',
        'can_use_mcp_mailshots',
        'can_use_mcp_mailshot_schedule',
        'can_use_mcp_procurement',
        'can_use_mcp_place_orders',
        'can_use_mcp_costing',
        'can_use_mcp_locations',
        'can_use_mcp_production',
        'can_use_mcp_customer_service',
        'can_use_mcp_settings',
        'can_use_mcp_verba_as_me',
        'can_use_verba_ai',
    ];

    protected array $attributeModifiers = [
        'password' => PasswordRedactor::class,
    ];

    public ?string $auditReason = null;

    /**
     * @var array<int, bool> isVerbaGuest per permissions holder, for this instance only: Verba asks it many times a request
     */
    private array $verbaGuestMemo = [];

    public function transformAudit(array $data): array
    {
        if ($this->auditReason) {
            $data['comments'] = $this->auditReason;
        }

        return $data;
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function () {
                return head(explode('@', trim($this->username)));
            })
            ->saveSlugsTo('slug')
            ->slugsShouldBeNoLongerThan(128);
    }

    /**
     * Many staff, agent employees among them, have no address on their login, only a work address on their
     * employee record. A personal address is never used.
     */
    public function notificationEmail(): ?string
    {
        return $this->email ?: $this->employees()->whereNotNull('work_email')->where('work_email', '!=', '')->value('work_email');
    }

    public function routeNotificationForMail(Notification $notification): array|string|null
    {
        if (!app()->isProduction()) {
            return config('mail.testing_mail_to');
        }

        return $this->notificationEmail();
    }

    public function routeNotificationForFcm(): array
    {
        return $this->fcmTokens->pluck('fcm_token')->toArray();
    }


    public function teamMembers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_has_team_members', 'user_id', 'member_user_id')->withTimestamps();
    }

    public function employees(): MorphToMany
    {
        return $this->morphedByMany(Employee::class, 'model', 'user_has_models')->withTimestamps();
    }

    /**
     * The employee record of this user in an organisation: the current one when there is one, so someone
     * rehired as a new employee is never shown or edited through the record they left. Falls back to the
     * latest left record when that is all there is.
     */
    public function employeeInOrganisation(int $organisationId): ?Employee
    {
        return $this->employees()
            ->where('employees.organisation_id', $organisationId)
            ->orderByRaw("employees.state = '".EmployeeStateEnum::LEFT->value."'")
            ->orderByDesc('employees.id')
            ->first();
    }

    public function guests(): MorphToMany
    {
        return $this->morphedByMany(Guest::class, 'model', 'user_has_models')->withTimestamps();
    }


    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function employedInOrganisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'employed_in_organisation_id');
    }

    public function timezone(): BelongsTo
    {
        return $this->belongsTo(Timezone::class);
    }

    private ?string $resolvedTimezoneName = null;

    /**
     * Who may read and change the pages and shared parts of info websites through their AI assistant:
     * group administrators and group webmasters.
     */
    public function getCanUseMcpInfoWebsitesAttribute(): bool
    {
        return $this->can_create_mcp_info_websites
            || $this->authTo(GroupPermissionsEnum::GROUP_WEBMASTER_EDIT->value);
    }

    /**
     * Starting a new info website stays with group administrators.
     */
    public function getCanCreateMcpInfoWebsitesAttribute(): bool
    {
        setPermissionsTeamId($this->group_id);

        return $this->hasRole(RolesEnum::GROUP_ADMIN->value);
    }

    /**
     * The timezone this user's clock should be shown in: their own choice when they
     * have made one, otherwise the timezone of the organisation they work for.
     *
     * Resolved rather than stored so users follow their organisation without a backfill.
     */
    public function getTimezoneNameAttribute(): string
    {
        if ($this->timezone_id) {
            return $this->timezone->name;
        }

        // ponytail: memoised per instance only; cache across requests if the join shows up in profiling
        if ($this->resolvedTimezoneName === null) {
            $organisation = $this->employees()
                ->with('organisation.timezone')
                ->orderBy('employees.organisation_id')
                ->first()?->organisation;

            $this->resolvedTimezoneName = $organisation?->timezone?->name ?? config('app.timezone');
        }

        return $this->resolvedTimezoneName;
    }


    public function stats(): HasOne
    {
        return $this->hasOne(UserStats::class);
    }

    public function userRequests(): HasMany
    {
        return $this->hasMany(UserRequest::class);
    }

    public function userLogins(): HasMany
    {
        return $this->hasMany(UserLogin::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(UserPushSubscription::class);
    }

    public function userFailedLogins(): HasMany
    {
        return $this->hasMany(UserFailedLogIn::class);
    }

    public function userAuthorisedModels(): HasMany
    {
        return $this->hasMany(UserHasAuthorisedModels::class);
    }

    public function authorisedOrganisations(): MorphToMany
    {
        return $this->permissionsHolder()->morphedByMany(Organisation::class, 'model', 'user_has_authorised_models')->withTimestamps();
    }

    public function isAuthorisedInOrganisation(int $organisationId): bool
    {
        return $this->authorisedOrganisations()->where('organisations.id', $organisationId)->exists();
    }

    public function authorisedShopOrganisations(): MorphToMany
    {
        return $this->permissionsHolder()->morphedByMany(Organisation::class, 'model', 'user_has_authorised_models')->where('organisations.type', OrganisationTypeEnum::SHOP)->withTimestamps();
    }

    public function authorisedAgentsOrganisations(): MorphToMany
    {
        return $this->permissionsHolder()->morphedByMany(Organisation::class, 'model', 'user_has_authorised_models')->where('organisations.type', OrganisationTypeEnum::AGENT)->withTimestamps();
    }

    public function authorisedDigitalAgencyOrganisations(): MorphToMany
    {
        return $this->permissionsHolder()->morphedByMany(Organisation::class, 'model', 'user_has_authorised_models')->where('organisations.type', OrganisationTypeEnum::DIGITAL_AGENCY)->withTimestamps();
    }

    /**
     * Staff of an agent (china, indo…) only work inside their agent organisation: they never see the group
     * or any organisation other than their own.
     */
    public function worksOnlyForAgents(): bool
    {
        $holder = $this->permissionsHolder();

        return $holder->authorisedAgentsOrganisations()->exists()
            && $holder->authorisedOrganisations()->where('organisations.type', '!=', OrganisationTypeEnum::AGENT)->doesntExist()
            && !$holder->hasAnyPermission(['group-overview', 'sysadmin.view', 'goods.view', 'masters.view', 'supply-chain.view', 'organisations.view']);
    }

    /**
     * The one answer for Verba to staff who only work for agents (INI-724): a Verba admin may make them full members
     * (verba_full_member), with the Verba of any staff member. Everyone else agent-only is a guest: only the chats and
     * V·Desks they were added to, their DMs and the Slack channels their own Slack account is in. Inside Verba only.
     * Group roles count only under the group's permissions team, which queued jobs and commands do not set.
     */
    public function isVerbaGuest(): bool
    {
        if ($this->verba_full_member) {
            return false;
        }
        $key = $this->permissionsHolder()->id;
        if (!array_key_exists($key, $this->verbaGuestMemo)) {
            $this->permissionsHolder()->bindPermissionsTeam();
            $this->verbaGuestMemo[$key] = $this->worksOnlyForAgents();
        }

        return $this->verbaGuestMemo[$key];
    }

    public function hasGroupAccess(): bool
    {
        return $this->authorisedShopOrganisations()->count() > 1
            || $this->authTo(['group-overview', 'sysadmin.view', 'goods.view', 'masters.view', 'supply-chain.view', 'organisations.view']);
    }

    /**
     * Anyone whose work moves sales (masters, procurement, webmasters, shopkeepers,
     * customer service, PPC, SEO, social, marketing, accounting) can see the group sales.
     * Staff who only work for agents never see them through their organisation permissions.
     */
    public function canViewSales(): bool
    {
        $holder = $this->permissionsHolder();

        return Cache::tags('auth-user:'.$holder->id)->remember('can-view-sales', 3600, function () use ($holder) {
            $holder->bindPermissionsTeam();
            $worksOnlyForAgents = $this->worksOnlyForAgents();

            return $holder->getAllPermissions()->contains(
                fn ($permission) => preg_match(
                    '/^(group-overview|masters|group-webmaster|supply-chain|(shops-view|accounting|procurement|ppc|seo|social|shop-admin|products|web|crm|chat|chat-m|orders|discounts|marketing|supervisor-(products|crm|web|orders|discounts|marketing))\.\d+|org-supervisor\.\d+(\.(accounting|procurement|ppc|seo|social))?$)(\.|$)/',
                    $permission->name
                ) && (!$worksOnlyForAgents || !preg_match('/\.\d+(\.|$)/', $permission->name))
            );
        });
    }

    /**
     * Who may open a shop: its dashboard, and what anyone working in it may read there, such as
     * the AI shopping assistant's conversations.
     */
    public function canSeeShop(Shop $shop): bool
    {
        return $this->authTo([
            "org-admin.{$shop->organisation_id}",
            "org-supervisor.{$shop->organisation_id}",
            "accounting.{$shop->organisation_id}.view",
        ]) || $this->authorisedShops()->where('shops.id', $shop->id)->exists();
    }

    public function authorisedShops(): MorphToMany
    {
        return $this->permissionsHolder()->morphedByMany(Shop::class, 'model', 'user_has_authorised_models')->withTimestamps();
    }

    public function authorisedFulfilments(): MorphToMany
    {
        return $this->permissionsHolder()->morphedByMany(Fulfilment::class, 'model', 'user_has_authorised_models')->withTimestamps();
    }

    public function authorisedWarehouses(): MorphToMany
    {
        return $this->permissionsHolder()->morphedByMany(Warehouse::class, 'model', 'user_has_authorised_models')->withTimestamps();
    }

    public function authorisedProductions(): MorphToMany
    {
        return $this->permissionsHolder()->morphedByMany(Production::class, 'model', 'user_has_authorised_models')->withTimestamps();
    }

    public function pseudoJobPositions(): BelongsToMany
    {
        return $this->belongsToMany(JobPosition::class, 'user_has_pseudo_job_positions')->withTimestamps()
            ->using(UserHasPseudoJobPositions::class)->withPivot(['scopes']);
    }

    /*
     * Get all the job positions of the user from the employees (real job positions)
     */
    public function getJobPositions(): \Illuminate\Database\Eloquent\Collection|\Illuminate\Support\Collection
    {
        return $this->employees->map(function ($employee) {
            return $employee->jobPositions;
        })->flatten();
    }

    /*
     * Get all the organisations where user is an employee
     */
    public function getOrganisations(): Collection
    {
        return $this->employees->map(function ($employee) {
            return $employee->organisation;
        })->flatten();
    }

    public function getOrganisation(): ?Organisation
    {
        /** @var Organisation $organisation */
        $organisation = $this->getOrganisations()->first();

        return $organisation;
    }


    public function timeSeries(): HasMany
    {
        return $this->hasMany(UserTimeSeries::class);
    }

    public function subscribedOutboxes(): HasMany
    {
        return $this->hasMany(OutBoxHasSubscriber::class);
    }

    public function chatAgent(): HasOne
    {
        return $this->hasOne(ChatAgent::class);
    }

    public function dispatchedEmails(): BelongsToMany
    {
        return $this->belongsToMany(DispatchedEmail::class, 'user_has_dispatched_emails');
    }


}
