<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 08 Aug 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\SysAdmin\Guest\StoreGuest;
use App\Actions\SysAdmin\User\UpdateUser;
use App\Actions\UI\Profile\DeleteProfileApiToken;
use App\Actions\UI\Profile\StoreProfileApiToken;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Enums\SysAdmin\Authorisation\ShopPermissionsEnum;
use App\Http\Resources\SysAdmin\User\UserShowcaseResource;
use App\Listeners\ForgetWildcardPermissionIndex;
use App\Models\SysAdmin\Guest;
use App\Models\SysAdmin\McpRequest;
use App\Models\SysAdmin\Permission;
use App\Models\SysAdmin\Role;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    list(
        $this->organisation,
        $this->user,
        $this->shop
    ) = createShop();

    $this->group = $this->organisation->group;
    app()->instance('group', $this->group);
    setPermissionsTeamId($this->group->id);
});

test('a new permission is looked up by its own name, without reading every permission again', function () {
    $attributes = ['name' => 'lookup-check.'.uniqid(), 'scope_type' => 'Group', 'scope_id' => 1, 'guard_name' => 'web'];
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    \Illuminate\Support\Facades\DB::enableQueryLog();
    $permission = Permission::create($attributes);
    $queries    = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query');
    \Illuminate\Support\Facades\DB::disableQueryLog();

    expect($queries)->not->toBeEmpty()
        ->and($queries->filter(fn (string $query) => str_contains($query, 'role_has_permissions')))->toBeEmpty()
        ->and(Permission::findByName($attributes['name'])->id)->toBe($permission->id)
        ->and(fn () => Permission::create($attributes))->toThrow(\Spatie\Permission\Exceptions\PermissionAlreadyExists::class)
        ->and(Permission::where('name', $attributes['name'])->count())->toBe(1);
});

/*
 * Both blocks share one admin user, because createAdminGuest() hands back the existing group-admin
 * rather than a new one. The permission caching block below strips that user's roles and revokes its
 * permissions to prove a revocation cannot linger in the cache, so it runs last and nothing may be
 * appended after it without restoring what it takes away. That is also why these two blocks are here
 * and not appended to SysAdminTest: that file has its own role tests operating on the same
 * group-admin, and neither set of tests would survive the other.
 */

describe('profile api tokens', function () {
    test('user can create an api token', function () {
        $result = StoreProfileApiToken::make()->handle($this->user, 'Claude');

        expect($result['token'])->toBeString()->toContain('|')
            ->and($this->user->tokens()->where('name', 'Claude')->exists())->toBeTrue();
    });

    test('user can revoke own token', function () {
        StoreProfileApiToken::make()->handle($this->user, 'ToRevoke');
        $token = $this->user->tokens()->where('name', 'ToRevoke')->first();

        $deleted = DeleteProfileApiToken::make()->handle($this->user, $token->id);

        expect($deleted)->toBeTrue()
            ->and($this->user->tokens()->whereKey($token->id)->exists())->toBeFalse();
    });

    test('user cannot revoke another users token', function () {
        StoreProfileApiToken::make()->handle($this->user, 'NotYours');
        $token = $this->user->tokens()->where('name', 'NotYours')->first();

        $otherGuest = StoreGuest::make()->action(
            $this->group,
            array_merge(
                Guest::factory()->definition(),
                ['positions' => []]
            )
        );

        $deleted = DeleteProfileApiToken::make()->handle($otherGuest->getUser(), $token->id);

        expect($deleted)->toBeFalse()
            ->and($this->user->tokens()->whereKey($token->id)->exists())->toBeTrue();
    });

    /* The "starts off" half is asserted on a guest made here rather than on the shared admin, whose
       flag any block above could have turned on. */
    test('can_use_mcp can be toggled via UpdateUser', function () {
        $guest = StoreGuest::make()->action(
            $this->group,
            array_merge(
                Guest::factory()->definition(),
                ['positions' => []]
            )
        );
        $user = $guest->getUser();

        expect($user->can_use_mcp)->toBeFalse();

        UpdateUser::make()->action($user, ['can_use_mcp' => true]);

        expect($user->refresh()->can_use_mcp)->toBeTrue();
    });

    test('user showcase reports mcp usage stats', function () {
        $this->user->update(['can_use_mcp' => true]);
        McpRequest::create([
            'group_id'  => $this->group->id,
            'user_id'   => $this->user->id,
            'tool'      => 'shop-sales',
            'arguments' => ['shop' => 'x'],
        ]);

        $showcase = UserShowcaseResource::make($this->user->refresh())->resolve();

        expect($showcase['mcp']['enabled'])->toBeTrue()
            ->and($showcase['mcp']['number_queries'])->toBeGreaterThanOrEqual(1)
            ->and($showcase['mcp']['last_used_at'])->not()->toBeNull();
    });

    test('only group admins switch on what a person\'s AI assistant may do', function () {
        $newUser = fn () => StoreGuest::make()->action(
            $this->group,
            array_merge(Guest::factory()->definition(), ['positions' => []])
        )->getUser();

        $target = $newUser();
        $target->update(['can_use_mcp' => true]);
        $editor = $newUser();

        actingAsUserWithOnlyPermissions($editor, ['sysadmin.view', 'sysadmin.edit']);
        $this->withoutVite();

        patch(route('grp.models.user.update', [$target->id]), ['can_use_mcp_discontinue' => true])->assertForbidden();
        patch(route('grp.models.user.update', [$target->id]), ['contact_name' => 'Renamed by sysadmin'])->assertSessionHasNoErrors();
        get(route('grp.sysadmin.users.edit', [$target]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('formData.blueprint.0.fields.can_use_mcp')
                ->missing('formData.blueprint.0.fields.can_use_mcp_discontinue'));

        expect($target->refresh()->can_use_mcp_discontinue)->toBeFalse()
            ->and($target->contact_name)->toBe('Renamed by sysadmin');

        expect($this->user->hasRole(RolesEnum::GROUP_ADMIN->value))->toBeTrue();
        actingAs($this->user);

        get(route('grp.sysadmin.users.edit', [$target]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('formData.blueprint.0.fields.can_use_mcp_discontinue'));
        patch(route('grp.models.user.update', [$target->id]), ['can_use_mcp_discontinue' => true])->assertSessionHasNoErrors();

        expect($target->refresh()->can_use_mcp_discontinue)->toBeTrue();

        get(route('grp.sysadmin.users.edit', [$target]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('formData.blueprint.0.fields.can_use_mcp_verba_as_me'));
        patch(route('grp.models.user.update', [$target->id]), ['can_use_mcp_verba_as_me' => true])->assertSessionHasNoErrors();
        expect($target->refresh()->can_use_mcp_verba_as_me)->toBeTrue();

        actingAsUserWithOnlyPermissions($editor, ['sysadmin.view', 'sysadmin.edit']);
        patch(route('grp.models.user.update', [$target->id]), ['can_use_mcp_verba_as_me' => false])->assertForbidden();
        expect($target->refresh()->can_use_mcp_verba_as_me)->toBeTrue();
    });

    test('the user history records who switched what a person\'s AI assistant may do', function () {
        $switches = collect(Illuminate\Support\Facades\Schema::getColumnListing('users'))
            ->filter(fn (string $column) => str_starts_with($column, 'can_use_') || str_starts_with($column, 'mcp_'));
        expect($switches->diff((new App\Models\SysAdmin\User())->getAuditInclude())->values()->all())->toBe([]);

        $target = StoreGuest::make()->action(
            $this->group,
            array_merge(Guest::factory()->definition(), ['positions' => []])
        )->getUser();
        $target->update(['can_use_mcp' => true]);

        App\Models\SysAdmin\User::enableAuditing();
        actingAs($this->user);
        $lastChange = fn () => $target->audits()->latest('id')->first();

        patch(route('grp.models.user.update', [$target->id]), ['can_use_mcp_goods' => true])->assertSessionHasNoErrors();
        expect($lastChange()->old_values)->toBe(['can_use_mcp_goods' => false])
            ->and($lastChange()->new_values)->toBe(['can_use_mcp_goods' => true])
            ->and($lastChange()->user_id)->toBe($this->user->id);

        $this->travel(5)->seconds();
        patch(route('grp.models.user.update', [$target->id]), ['can_use_mcp' => false])->assertSessionHasNoErrors();
        expect($lastChange()->new_values)->toEqual(['can_use_mcp' => false, 'can_use_mcp_goods' => false]);
    });
});

describe('permission caching', function () {
    beforeEach(function () {
        $this->permission = ShopPermissionsEnum::getPermissionName(ShopPermissionsEnum::ORDERS_VIEW->value, $this->shop);
        Cache::tags('auth-user:'.$this->user->id)->flush();
    });

    test('changing roles and permissions in one group applies at once and leaves the rows of another group alone', function () {
        $target = StoreGuest::make()->action(
            $this->group,
            array_merge(Guest::factory()->definition(), ['positions' => []])
        )->getUser();

        $ordersView = $this->permission;
        $webEdit    = ShopPermissionsEnum::getPermissionName(ShopPermissionsEnum::WEB_EDIT->value, $this->shop);

        [$ordersRole, $webRole] = collect([$ordersView, $webEdit])->map(function (string $permission) {
            $role = Role::create([
                'name'       => 'other-group-test.'.$permission,
                'guard_name' => 'web',
                'scope_type' => 'Shop',
                'scope_id'   => $this->shop->id,
                'group_id'   => $this->group->id,
            ]);
            $role->givePermissionTo($permission);

            return $role;
        })->all();

        $otherGroupId = $this->group->id + 999;
        $permissionId = Permission::where('name', $ordersView)->value('id');
        $holder       = ['model_type' => 'User', 'model_id' => $target->id];

        $target->syncRoles([$ordersRole]);
        $target->givePermissionTo($ordersView);
        DB::table('model_has_roles')->insert([...$holder, 'role_id' => $ordersRole->id, 'group_id' => $otherGroupId]);
        DB::table('model_has_permissions')->insert([...$holder, 'permission_id' => $permissionId, 'group_id' => $otherGroupId]);

        expect($target->authTo($ordersView))->toBeTrue()
            ->and($target->authTo($webEdit))->toBeFalse();

        $target->syncRoles([$webRole]);

        expect($target->authTo($ordersView))->toBeTrue('the direct permission is still there')
            ->and($target->authTo($webEdit))->toBeTrue('a new role must apply at once');

        $target->revokePermissionTo($ordersView);

        $rolesByGroup = DB::table('model_has_roles')->where($holder)->pluck('role_id', 'group_id')->all();
        $permissionsByGroup = DB::table('model_has_permissions')->where($holder)->where('permission_id', $permissionId)->pluck('group_id')->all();

        expect($target->authTo($ordersView))->toBeFalse('neither the old role nor the rows of another group may grant it')
            ->and($rolesByGroup)->toEqual([$this->group->id => $webRole->id, $otherGroupId => $ordersRole->id])
            ->and($permissionsByGroup)->toBe([$otherGroupId]);

        DB::table('model_has_roles')->where('group_id', $otherGroupId)->delete();
        DB::table('model_has_permissions')->where('group_id', $otherGroupId)->delete();
    });

    test('a granted permission is allowed and cached', function () {
        expect($this->user->authTo($this->permission))->toBeTrue()
            ->and(Cache::tags('auth-user:'.$this->user->id)->get('can:'.$this->permission))->toBeTrue();
    });

    test('a denied permission is never cached', function () {
        $missing = 'orders.999999.view';

        expect($this->user->authTo($missing))->toBeFalse()
            ->and(Cache::tags('auth-user:'.$this->user->id)->get('can:'.$missing))->toBeNull();
    });

    test('a permission granted after a denial takes effect immediately', function () {
        $permission = ShopPermissionsEnum::getPermissionName(ShopPermissionsEnum::WEB_EDIT->value, $this->shop);

        $this->user->revokePermissionTo($permission);
        $this->user->roles()->detach();
        $this->user->unsetRelation('permissions')->unsetRelation('roles');
        Cache::tags('auth-user:'.$this->user->id)->flush();

        expect($this->user->authTo($permission))->toBeFalse();

        $this->user->givePermissionTo($permission);
        $this->user->unsetRelation('permissions')->unsetRelation('roles');

        expect($this->user->authTo($permission))->toBeTrue('a denial must not linger in the cache');
    });

    test('a check with no team bound binds the user group instead of denying', function () {
        setPermissionsTeamId(null);
        $this->user->unsetRelation('permissions')->unsetRelation('roles');

        expect($this->user->authTo($this->permission))->toBeTrue('an unbound request must not deny a granted permission')
            ->and(getPermissionsTeamId())->toBe($this->user->group_id);
    });

    test('a check bound to another group rebinds to the user group', function () {
        setPermissionsTeamId($this->group->id + 999);
        $this->user->hasPermissionTo($this->permission);

        expect($this->user->authTo($this->permission))->toBeTrue('a foreign team must not poison the check')
            ->and(getPermissionsTeamId())->toBe($this->user->group_id);
    });

    test('losing a role drops the cached true', function () {
        expect($this->user->authTo($this->permission))->toBeTrue();

        foreach ($this->user->roles as $role) {
            $this->user->removeRole($role);
        }
        $this->user->revokePermissionTo($this->permission);

        expect(Cache::tags('auth-user:'.$this->user->id)->get('can:'.$this->permission))->toBeNull()
            ->and($this->user->authTo($this->permission))->toBeFalse('a revoked permission must not survive in the cache');
    });

    test('taking a permission off a role drops the cached true of its holders', function () {
        foreach ($this->user->roles as $role) {
            $this->user->removeRole($role);
        }
        $this->user->revokePermissionTo($this->permission);

        $role = Role::create([
            'name'       => 'auth-to-caching-test.'.$this->shop->id,
            'guard_name' => 'web',
            'scope_type' => 'Shop',
            'scope_id'   => $this->shop->id,
            'group_id'   => $this->group->id,
        ]);
        $role->givePermissionTo($this->permission);
        $this->user->assignRole($role);

        expect($this->user->authTo($this->permission))->toBeTrue();

        $role->syncPermissions([]);
        $this->user->unsetRelation('permissions')->unsetRelation('roles');

        expect(Cache::tags('auth-user:'.$this->user->id)->get('can:'.$this->permission))->toBeNull()
            ->and($this->user->authTo($this->permission))->toBeFalse('a role change must not survive in the holders cache');
    });

    test('a permission granted by another octane worker applies from the next request', function () {
        $permission = ShopPermissionsEnum::getPermissionName(ShopPermissionsEnum::WEB_EDIT->value, $this->shop);

        $this->user->revokePermissionTo($permission);
        $this->user->roles()->detach();
        Cache::tags('auth-user:'.$this->user->id)->flush();

        expect(User::find($this->user->id)->authTo($permission))->toBeFalse();

        DB::table('model_has_permissions')->insert([
            'permission_id' => Permission::where('name', $permission)->value('id'),
            'model_type'    => 'User',
            'model_id'      => $this->user->id,
            'group_id'      => $this->group->id,
        ]);

        expect(User::find($this->user->id)->authTo($permission))->toBeFalse('this worker still holds the index built before the grant');

        new ForgetWildcardPermissionIndex()->handle((object)['sandbox' => app()]);

        expect(User::find($this->user->id)->authTo($permission))->toBeTrue('the next request must see the grant');
    });
});
