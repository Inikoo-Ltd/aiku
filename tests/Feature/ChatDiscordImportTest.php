<?php

/*
 * Author: Eka Yudinata <dev@aw-advantage.com>
 * Created: Fri, 04 Dec 2026 10:00:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Chat\Staff\Discord\ImportDiscordServerHistory;
use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Actions\SysAdmin\Group\UpdateGroupSettings;
use App\Enums\CRM\Livechat\SlackFileStateEnum;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackFile;
use App\Models\Chat\SlackUser;
use App\Models\Web\Website;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $web = Website::has('shop')->first();
    if (!$web) {
        [$this->organisation, $this->user] = createShop();
    } else {
        $this->organisation = $web->organisation;
        $this->user         = createAdminGuest($this->organisation->group)->getUser();
    }
    $this->group = $this->organisation->group;

    Config::set('services.discord.bot_token');
    Config::set('services.discord.guild_id');
    Config::set('filesystems.disks.staff-chat-r2.bucket', 'aiku-staff-chat');
    Storage::fake(config('media-library.disk_name'));
    Storage::fake('staff-chat-r2');

    // Snowflakes one second apart, from a random second so every run has its own ids.
    $base     = random_int(100_000_000, 200_000_000);
    $this->sf = fn (int $second) => (string) ((($base + $second) * 1000) << 22);

    $sf          = $this->sf;
    $this->guild = $sf(0);
    $this->ids   = [
        'general' => $sf(1), 'forum' => $sf(2), 'category' => $sf(3), 'voice' => $sf(7), 'voice_chat' => $sf(16), 'empty' => $sf(8), 'joins' => $sf(9), 'joined' => $sf(17),
        'alice'   => $sf(4), 'bob' => $sf(5), 'role' => $sf(6),
        'hello'   => $sf(10), 'start' => $sf(11), 'join' => $sf(12), 'reply' => $sf(13), 'post' => $sf(14), 'file' => $sf(15),
    ];
    $ids = $this->ids;

    UpdateGroupSettings::make()->action($this->group, ['staff_chat_discord_import_bot_token' => 'discord-test-token', 'staff_chat_discord_import_guild_id' => $this->guild]);
    $this->group->refresh();

    $this->user->update(['settings' => array_merge((array) $this->user->settings, ['discord_user_id' => $ids['alice']])]);

    $alice = ['id' => $ids['alice'], 'username' => 'alice', 'global_name' => 'Alice A'];
    $bob   = ['id' => $ids['bob'], 'username' => 'bob_d', 'global_name' => null];

    $this->messages = [
        $ids['general'] => [
            ['id' => $ids['hello'], 'type' => 0, 'channel_id' => $ids['general'], 'author' => $alice, 'content' => 'hello <@!'.$ids['bob'].'> **bold** <@&'.$ids['role'].'> a<b & <#'.$ids['general'].'>', 'mentions' => [$bob]],
            ['id' => $ids['start'], 'type' => 0, 'channel_id' => $ids['general'], 'author' => $bob, 'content' => 'start of a thread',
                'attachments' => [['id' => $ids['file'], 'filename' => 'photo.png', 'content_type' => 'image/png', 'size' => 9, 'url' => 'https://cdn.discordapp.com/attachments/1/2/photo.png?ex=1&hm=2']]],
            ['id' => $ids['join'], 'type' => 7, 'channel_id' => $ids['general'], 'author' => $bob, 'content' => ''],
        ],
        $ids['start'] => [
            ['id' => $ids['start'], 'type' => 21, 'channel_id' => $ids['start'], 'author' => $bob, 'content' => ''],
            ['id' => $ids['reply'], 'type' => 19, 'channel_id' => $ids['start'], 'author' => $alice, 'content' => 'a reply', 'edited_timestamp' => '2024-01-02T03:04:05.123000+00:00',
                'referenced_message' => ['content' => 'start of a thread', 'author' => $bob]],
        ],
        $ids['post'] => [
            ['id' => $ids['post'], 'type' => 0, 'channel_id' => $ids['post'], 'author' => $alice, 'content' => 'the forum post body'],
        ],
        $ids['joins'] => [
            ['id' => $ids['joined'], 'type' => 7, 'channel_id' => $ids['joins'], 'author' => $bob, 'content' => ''],
        ],
        $ids['voice'] => [
            ['id' => $ids['voice_chat'], 'type' => 0, 'channel_id' => $ids['voice'], 'author' => $alice, 'content' => 'said in a voice channel chat'],
        ],
    ];
    $this->appFlags = 1 << 18;

    Http::fake(function (HttpRequest $request) use ($ids, $alice) {
        $url  = $request->url();
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return match (true) {
            str_starts_with($url, 'https://cdn.discordapp.com/') => Http::response('PNG-bytes', 200, ['Content-Type' => 'image/png']),
            $path === '/api/v10/users/@me'                   => Http::response(['id' => '1', 'username' => 'aiku-bot']),
            $path === '/api/v10/applications/@me'            => Http::response(['id' => '1', 'flags' => $this->appFlags]),
            $path === '/api/v10/guilds/'.$this->guild        => Http::response(['id' => $this->guild, 'name' => 'AW server']),
            $path === '/api/v10/guilds/'.$this->guild.'/channels' => Http::response([
                ['id' => $ids['category'], 'type' => 4, 'name' => 'Text', 'position' => 0],
                ['id' => $ids['general'], 'type' => 0, 'name' => 'general', 'position' => 1, 'topic' => 'Chit chat'],
                ['id' => $ids['forum'], 'type' => 15, 'name' => 'help', 'position' => 2],
                ['id' => $ids['voice'], 'type' => 2, 'name' => 'Lounge', 'position' => 3],
                ['id' => $ids['empty'], 'type' => 0, 'name' => 'quiet', 'position' => 4],
                ['id' => $ids['joins'], 'type' => 0, 'name' => 'welcome', 'position' => 5],
            ]),
            $path === '/api/v10/guilds/'.$this->guild.'/roles' => Http::response([['id' => $ids['role'], 'name' => 'Warehouse']]),
            $path === '/api/v10/guilds/'.$this->guild.'/threads/active' => Http::response(['threads' => [
                ['id' => $ids['start'], 'type' => 11, 'parent_id' => $ids['general'], 'name' => 'start of a thread'],
                ['id' => $ids['post'], 'type' => 11, 'parent_id' => $ids['forum'], 'name' => 'How do I print labels?'],
            ]]),
            str_contains($path, '/threads/archived/') => Http::response(['threads' => [], 'has_more' => false]),
            (bool) preg_match('#/api/v10/channels/(\d+)/messages$#', $path, $match) => Http::response(array_values(array_reverse(array_filter(
                $this->messages[$match[1]] ?? [],
                fn (array $message) => (int) $message['id'] > (int) ($query['after'] ?? 0)
            )))),
            default => Http::response(['message' => 'Unknown'], 404),
        };
    });

    $this->import = fn (array $only = []) => collect(ImportDiscordServerHistory::make()->handle($this->group, $this->guild, $only))->keyBy('channel');
    $this->vdesk  = fn (string $key) => SlackChannel::where('slack_id', ImportDiscordServerHistory::CHANNEL_PREFIX.$ids[$key])->first();
});

afterEach(function () {
    $settings = (array) $this->group->refresh()->settings;
    data_forget($settings, 'staff_chat.discord_import');
    $this->group->update(['settings' => $settings]);
});

test('the bot token and server id are kept in Group settings → Verba, the token encrypted, with the env as fallback', function () {
    $saved = data_get($this->group->settings, 'staff_chat.discord_import');
    expect($saved['guild_id'])->toBe($this->guild)
        ->and($saved['bot_token'])->not->toBe('discord-test-token')
        ->and(Crypt::decryptString($saved['bot_token']))->toBe('discord-test-token')
        ->and(ImportDiscordServerHistory::botTokenFor($this->group))->toBe('discord-test-token')
        ->and(ImportDiscordServerHistory::guildIdFor($this->group))->toBe($this->guild);

    expect(ImportDiscordServerHistory::savedBotToken($this->group))->toBe('discord-test-token');

    UpdateGroupSettings::make()->action($this->group, ['staff_chat_discord_import_bot_token' => '']);
    expect(ImportDiscordServerHistory::savedBotToken($this->group->refresh()))->toBeNull();
    UpdateGroupSettings::make()->action($this->group, ['staff_chat_discord_import_bot_token' => 'discord-test-token']);
    $this->group->refresh();

    $settings = (array) $this->group->settings;
    data_forget($settings, 'staff_chat.discord_import');
    $this->group->update(['settings' => $settings]);
    Config::set('services.discord.bot_token', 'env-token');
    Config::set('services.discord.guild_id', '123456789012345678');
    expect(ImportDiscordServerHistory::botTokenFor($this->group))->toBe('env-token')
        ->and(ImportDiscordServerHistory::guildIdFor($this->group))->toBe('123456789012345678');

    Config::set('services.discord.bot_token');
    expect(ImportDiscordServerHistory::make()->check($this->group, $this->guild)['problems'])->toBe(['No Discord bot token: set it in Group settings → Verba']);

    $this->group->update(['settings' => array_replace_recursive((array) $this->group->settings, ['staff_chat' => ['discord_import' => ['bot_token' => 'not-an-encrypted-value']]])]);
    expect(ImportDiscordServerHistory::make()->check($this->group, $this->guild)['problems'][0])->toContain('cannot be decrypted');
});

test('nothing is read when the bot lacks the message content intent or is not in the server', function () {
    $this->appFlags = 0;
    $check          = ImportDiscordServerHistory::make()->check($this->group, $this->guild);
    expect($check['ok'])->toBeFalse()
        ->and($check['problems'][0])->toContain('Message Content intent')
        ->and(fn () => ($this->import)())->toThrow(RuntimeException::class, 'Discord is not ready');

    $this->appFlags = 1 << 19;
    expect(ImportDiscordServerHistory::make()->check($this->group, $this->guild)['ok'])->toBeTrue()
        ->and(ImportDiscordServerHistory::make()->check($this->group, '42')['problems'][0])->toContain('not a member');
    expect(SlackChannel::where('slack_team_id', ImportDiscordServerHistory::TEAM_ID)->where('slack_id', 'like', '%'.$this->ids['general'])->exists())->toBeFalse();
});

test('each Discord channel becomes an archived V·Desk with its messages, threads, forum posts, authors and files', function () {
    $rows = ($this->import)();

    $general = ($this->vdesk)('general');
    $forum   = ($this->vdesk)('forum');
    expect($rows['general'])->toMatchArray(['status' => 'imported', 'threads' => 1, 'read' => 5, 'stored' => 3, 'files' => 1])
        ->and($rows['help'])->toMatchArray(['status' => 'imported', 'threads' => 1, 'stored' => 1])
        ->and($rows->has('Text'))->toBeFalse()
        ->and($rows->has('Lounge'))->toBeFalse()
        ->and(($this->vdesk)('voice'))->toBeNull()
        ->and($general->only(['name', 'slack_team_id', 'is_archived', 'is_member']))->toMatchArray(['name' => 'discord-general', 'slack_team_id' => 'discord', 'is_archived' => true, 'is_member' => false])
        ->and($general->data['purpose']['value'])->toBe('Chit chat')
        ->and($general->history_synced_at)->not->toBeNull();

    $messages = $general->messages()->orderBy('ts')->get();
    $startTs  = ImportDiscordServerHistory::ts($this->ids['start']);
    expect($messages->pluck('ts')->all())->toBe([ImportDiscordServerHistory::ts($this->ids['hello']), $startTs, ImportDiscordServerHistory::ts($this->ids['reply'])])
        ->and($messages[0]->text)->toBe('hello <@UDISCORD'.$this->ids['bob'].'> *bold* @Warehouse a&lt;b &amp; <#CDISCORD'.$this->ids['general'].'>')
        ->and($messages[0]->user_id)->toBe($this->user->id)
        ->and($messages[0]->sent_at->timestamp)->toBe(intdiv((int) $this->ids['hello'] >> 22, 1000) + 1420070400)
        ->and($messages[1]->thread_ts)->toBe($startTs)
        ->and($messages[1]->user_id)->toBeNull()
        ->and($messages[2]->thread_ts)->toBe($startTs)
        ->and($messages[2]->text)->toBe("&gt; *bob_d*: start of a thread\na reply")
        ->and($messages[2]->edited_at?->timestamp)->toBe(1704164645);

    expect($forum->messages()->sole()->text)->toBe("*How do I print labels?*\nthe forum post body")
        ->and(SlackUser::where('slack_id', 'UDISCORD'.$this->ids['bob'])->sole()->only(['name', 'user_id']))->toMatchArray(['name' => 'bob_d', 'user_id' => null])
        ->and(SlackUser::where('slack_id', 'UDISCORD'.$this->ids['alice'])->value('user_id'))->toBe($this->user->id)
        ->and(SlackFile::where('slack_id', 'FDISCORD'.$this->ids['file'])->sole()->only(['state', 'slack_message_id']))->toMatchArray(['state' => SlackFileStateEnum::COPIED, 'slack_message_id' => $messages[1]->id])
        ->and($messages[1]->data['files'][0])->toMatchArray(['id' => 'FDISCORD'.$this->ids['file'], 'name' => 'photo.png', 'mimetype' => 'image/png']);
    Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'slack.com'));
});

test('running it again brings only what was posted since, and a channel can be picked alone', function () {
    ($this->import)();
    $this->messages[$this->ids['general']][] = ['id' => ($this->sf)(20), 'type' => 0, 'channel_id' => $this->ids['general'], 'author' => ['id' => $this->ids['bob'], 'username' => 'bob_d'], 'content' => 'posted later'];

    $again = ($this->import)(['general']);

    expect($again->keys()->all())->toBe(['general'])
        ->and($again['general'])->toMatchArray(['read' => 1, 'stored' => 4, 'files' => 0])
        ->and(($this->vdesk)('general')->messages()->latest('ts')->value('text'))->toBe('posted later')
        ->and(SlackFile::where('slack_id', 'FDISCORD'.$this->ids['file'])->count())->toBe(1);
});

test('a channel with no messages, or only joins and other notices, never becomes a V·Desk, also in a dry run', function () {
    $dryRun = collect(ImportDiscordServerHistory::make()->handle($this->group, $this->guild, [], true))->keyBy('channel');
    expect($dryRun['quiet']['status'])->toBe(ImportDiscordServerHistory::EMPTY_IN_DRY_RUN)
        ->and($dryRun['welcome']['status'])->toBe(ImportDiscordServerHistory::EMPTY_IN_DRY_RUN)
        ->and($dryRun['general']['status'])->toBe('to import')
        ->and($dryRun['help']['status'])->toBe('to import');

    $rows = ($this->import)();
    expect($rows['quiet'])->toMatchArray(['status' => ImportDiscordServerHistory::EMPTY_SKIPPED, 'stored' => 0])
        ->and($rows['welcome'])->toMatchArray(['status' => ImportDiscordServerHistory::EMPTY_SKIPPED, 'read' => 1, 'stored' => 0])
        ->and(($this->vdesk)('empty'))->toBeNull()
        ->and(($this->vdesk)('joins'))->toBeNull()
        ->and($rows['general']['status'])->toBe('imported');

    $this->messages[$this->ids['empty']] = [['id' => ($this->sf)(30), 'type' => 0, 'channel_id' => $this->ids['empty'], 'author' => ['id' => $this->ids['bob'], 'username' => 'bob_d'], 'content' => 'finally']];
    expect(($this->import)(['quiet'])['quiet'])->toMatchArray(['status' => 'imported', 'stored' => 1])
        ->and(($this->vdesk)('empty')->name)->toBe('discord-quiet');

    $this->artisan('discord:import-history', ['--dry-run' => true, '--channel' => ['welcome']])->expectsOutputToContain('welcome: will not be imported: empty (no messages)')->assertSuccessful();
});

test('one channel at a time: picked by id or name in any form, only its threads are read, and an unknown one is reported', function () {
    $rows = ($this->import)(['Discord-Help', 'nope']);

    expect($rows->keys()->all())->toBe(['nope', 'help'])
        ->and($rows['nope']['status'])->toStartWith('not found')
        ->and($rows['help'])->toMatchArray(['status' => 'imported', 'threads' => 1, 'stored' => 1])
        ->and(($this->vdesk)('general'))->toBeNull()
        ->and(($this->vdesk)('forum')->messages()->count())->toBe(1);
    Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), '/channels/'.$this->ids['general'].'/'));

    expect(($this->import)(['#general'])['general']['status'])->toBe('imported')
        ->and(($this->import)([$this->ids['general']])['general']['read'])->toBe(0)
        ->and(($this->vdesk)('forum')->messages()->count())->toBe(1);

    $this->artisan('discord:import-history', ['--channel' => ['nope']])->expectsOutputToContain('nope: not found')->assertFailed();
});

test('Discord V·Desks are no Slack workspace\'s, so no Slack sync touches them, yet they read like main workspace channels', function () {
    ($this->import)(['general']);
    $general = ($this->vdesk)('general');

    expect(SlackWorkspace::main()->channels()->whereKey($general->id)->exists())->toBeFalse()
        ->and(SlackWorkspace::forChannel($general))->toBeNull()
        ->and($general->name)->toBe('discord-general')
        ->and(SlackChannel::visibleTo($this->user)->whereKey($general->id)->exists())->toBe(SlackChannel::userMayReadPublicChannels($this->user));
});

test('the command shows each channel\'s progress with the time left, then the summary', function () {
    $this->artisan('discord:import-history', ['--channel' => ['general', 'help']])
        ->expectsOutputToContain('general (1/2)')
        ->expectsOutputToContain('left')
        ->expectsOutputToContain('help (2/2)')
        ->expectsOutputToContain('general: imported, 5 read')
        ->assertSuccessful();
});

test('the command checks first and can stop there', function () {
    $this->artisan('discord:import-history', ['--guild' => $this->guild, '--check' => true])->expectsOutputToContain('server: AW server')->assertSuccessful();
    expect(($this->vdesk)('general'))->toBeNull();

    $this->appFlags = 0;
    $this->artisan('discord:import-history', ['--guild' => $this->guild])->assertFailed();

    UpdateGroupSettings::make()->action($this->group, ['staff_chat_discord_import_guild_id' => null]);
    $this->artisan('discord:import-history')->expectsOutputToContain('No Discord server id')->assertFailed();
});
