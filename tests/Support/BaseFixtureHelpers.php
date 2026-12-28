<?php

/*
 * The group, organisation and admin nearly every feature test starts from. Kept apart from Pest.php because
 * build_shop_template.php also creates them, outside of Pest.
 */

use App\Actions\Helpers\Avatars\GetDiceBearAvatar;
use App\Actions\SysAdmin\Group\StoreGroup;
use App\Actions\SysAdmin\Guest\StoreGuest;
use App\Actions\SysAdmin\Organisation\StoreOrganisation;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Guest;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Facades\Storage;

function seedFaker(string $name): void
{
    $seed = crc32($name);
    fake()->seed($seed);
    fake('en_GB')->seed($seed);
}

function createGroup(): Group
{
    // ponytail: ordered, a test creating a second group must not change which one every other test gets
    $group = Group::orderBy('id')->first();
    if (!$group) {
        $group = StoreGroup::make()->action(Group::factory()->definition());
    }

    return $group;
}

/**
 * @throws \Throwable
 */
function createOrganisation(): Organisation
{
    GetDiceBearAvatar::mock()
        ->shouldReceive('handle')
        ->andReturn(Storage::disk('art')->get('icons/shapes.svg'));

    $group = createGroup();

    $organisation = Organisation::where('code', 'acme')->first();
    if (!$organisation) {
        $modelData = Organisation::factory()->definition();
        data_set($modelData, 'code', 'acme');
        data_set($modelData, 'type', OrganisationTypeEnum::SHOP);

        $organisation = StoreOrganisation::make()->action($group, $modelData);
    }

    return $organisation;
}


function createAdminGuest(Group $group): Guest
{
    app()->instance('group', $group);
    setPermissionsTeamId($group->id);

    $guest = Guest::where('group_id', $group->id)->get()->first(fn (Guest $candidate) => $candidate->getUser()?->hasRole('group-admin'));
    if (!$guest) {
        try {
            $guest = StoreGuest::make()
                ->action(
                    $group,
                    array_merge(
                        Guest::factory()->definition(),
                        [
                            'positions' => [
                                [
                                    'slug'   => 'group-admin',
                                    'scopes' => []
                                ]
                            ]
                        ]
                    )
                );
        } catch (Exception|Throwable) {
            //
        }
    }

    if ($guest?->getUser() && !$guest->getUser()->canGiveAccess()) {
        \App\Actions\SysAdmin\User\UpdateUserAccessAdministrator::make()->handle($guest->getUser(), ['gives_access' => true]);
    }

    return $guest;
}
