<?php

/*
 * Author: Eka Yudinata <dev@aw-advantage.com>
 * Created: Mon, 07 Dec 2026 12:00:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Models\Chat\SlackChannel;
use App\Models\Web\Website;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    $web = Website::has('shop')->first();
    if (!$web) {
        [$this->organisation, $this->user] = createShop();
    } else {
        $this->organisation = $web->organisation;
        $this->user         = createAdminGuest($this->organisation->group)->getUser();
    }
});

test('the V·Desks imported from Discord are no Slack workspace\'s, yet read like main workspace channels after Discord closed', function () {
    $archived = SlackChannel::create([
        'group_id'      => $this->organisation->group_id,
        'slack_id'      => 'CDISCORD'.random_int(100_000_000, 999_999_999),
        'slack_team_id' => SlackChannel::DISCORD_ARCHIVE_TEAM_ID,
        'name'          => 'discord-general',
        'is_archived'   => true,
        'is_member'     => false,
    ]);

    expect(SlackWorkspace::main()->channels()->whereKey($archived->id)->exists())->toBeFalse()
        ->and(SlackWorkspace::forChannel($archived))->toBeNull()
        ->and(SlackChannel::visibleTo($this->user)->whereKey($archived->id)->exists())->toBe(SlackChannel::userMayReadPublicChannels($this->user));
});
