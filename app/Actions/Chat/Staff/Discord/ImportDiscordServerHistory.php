<?php

/*
 * Author: Eka Yudinata <dev@aw-advantage.com>
 * Created: Fri, 04 Dec 2026 10:00:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Discord;

use App\Actions\Chat\Staff\Slack\CopySlackMessageFile;
use App\Actions\Chat\Staff\Slack\StoreSlackMessage;
use App\Enums\CRM\Livechat\SlackFileStateEnum;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackFile;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Symfony\Component\Console\Helper\ProgressBar;
use Throwable;

/**
 * INI-625: brings the history of the Discord server's channels into Verba before the server is closed. Direct messages
 * are out of scope: a bot cannot read them, and user-token scrapers are against Discord's terms.
 *
 * Each Discord text, announcement, forum or media channel becomes its own archived, read-only V·Desk named
 * discord-<name>, kept as Slack ones are (slack_channels / slack_messages / slack_files), so streams, threads, files and
 * search work unchanged. They carry slack_team_id 'discord', which no Slack workspace owns, so no Slack sync reads,
 * hides or writes to them. Discord threads (and forum posts) become Verba threads under their channel; a forum post's
 * title opens its first message. Files are copied at import time, as Discord's links expire, through the same path as
 * Slack files (media library, or the large files disk above its limit).
 *
 * Authors become Slack-like people (slack_users, slack_id UDISCORD<id>) linked to the aiku user whose settings hold that
 * discord_user_id; the link only names the author, it never opens a V·Desk to anyone. Unmatched authors show their
 * Discord name.
 *
 * It is incremental: each channel and thread keeps the last Discord message id read, so running it again, as the last
 * step before the server is deleted, brings only what was posted since, and a stopped run picks up where it was.
 */
class ImportDiscordServerHistory
{
    use AsAction;

    public const string TEAM_ID = 'discord';

    public const string CHANNEL_PREFIX = 'CDISCORD';

    public const string USER_PREFIX = 'UDISCORD';

    public const string FILE_PREFIX = 'FDISCORD';

    public const string EMPTY_IN_DRY_RUN = 'will not be imported: empty (no messages)';

    public const string EMPTY_SKIPPED = 'not imported: empty (no messages)';

    private const string API = 'https://discord.com/api/v10';

    private const int PROGRESS_STEPS = 1000;

    private const int DISCORD_EPOCH_MS = 1420070400000;

    /** Gateway intent flags of the application: message content, and its limited form for unverified bots under 100 servers. */
    private const int MESSAGE_CONTENT_FLAGS = (1 << 18) | (1 << 19);

    /** text, announcement, forum and media channels; voice channels and their chat are left out. */
    private const array CHANNEL_TYPES = [0, 5, 15, 16];

    private const array FORUM_TYPES = [15, 16];

    /** default, reply, slash command and context menu command; joins, pins, boosts and the like are left out. */
    private const array MESSAGE_TYPES = [0, 19, 20, 23];

    private ?PendingRequest $client = null;

    private ?string $botToken = null;

    /** @var array<string, string> Discord channel and thread names by id, for #mentions */
    private array $channelNames = [];

    /** @var array<string, true> ids of the channels that become V·Desks, so a #mention links whatever order they are imported in */
    private array $importableIds = [];

    /** @var array<string, string> role names by id, for @role mentions */
    private array $roleNames = [];

    /** @var array<string, int|null> aiku user ids by Discord user id */
    private array $aikuUsers = [];

    /** @var array<string, true> Discord users already stored in this run */
    private array $knownAuthors = [];

    /**
     * The token saved in Group settings → Verba (encrypted, temporary while the import is needed), else DISCORD_BOT_TOKEN.
     */
    public static function botTokenFor(Group $group): ?string
    {
        return self::savedBotToken($group) ?: (config('services.discord.bot_token') ?: null);
    }

    /**
     * The token saved in Group settings → Verba, decrypted; null when none is saved or it cannot be decrypted.
     */
    public static function savedBotToken(Group $group): ?string
    {
        $saved = Arr::get((array) $group->settings, 'staff_chat.discord_import.bot_token');
        try {
            return $saved ? (Crypt::decryptString((string) $saved) ?: null) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * The server id saved in Group settings → Verba, else DISCORD_GUILD_ID.
     */
    public static function guildIdFor(Group $group): ?string
    {
        return Arr::get((array) $group->settings, 'staff_chat.discord_import.guild_id') ?: (config('services.discord.guild_id') ?: null);
    }

    /**
     * What the bot must have before anything is read: a valid token, membership of the server, and the message content intent.
     *
     * @return array{ok: bool, problems: list<string>, bot: string|null, guild: string|null}
     */
    public function check(Group $group, string $guildId): array
    {
        $problems       = [];
        $this->botToken = self::botTokenFor($group);
        $this->client   = null;
        if (!$this->botToken) {
            $problem = Arr::get((array) $group->settings, 'staff_chat.discord_import.bot_token')
                ? 'The Discord bot token saved in Group settings → Verba cannot be decrypted (APP_KEY changed?): save it again'
                : 'No Discord bot token: set it in Group settings → Verba';

            return ['ok' => false, 'problems' => [$problem], 'bot' => null, 'guild' => null];
        }

        $me  = $this->client()->get('/users/@me');
        $bot = $me->successful() ? (string) $me->json('username') : null;
        if (!$bot) {
            $problems[] = 'Discord refused the bot token (http '.$me->status().')';
        }

        $guild     = $this->request('/guilds/'.$guildId, throw: false);
        $guildName = $guild?->successful() ? (string) $guild->json('name') : null;
        if (!$guildName) {
            $problems[] = 'the bot is not a member of server '.$guildId.' (http '.$guild?->status().')';
        }

        $application = $this->client()->get('/applications/@me');
        if (!$application->successful()) {
            $problems[] = 'could not read the bot application (http '.$application->status().')';
        } elseif ((((int) $application->json('flags')) & self::MESSAGE_CONTENT_FLAGS) === 0) {
            $problems[] = 'the Message Content intent is off: turn it on under Bot → Privileged Gateway Intents in the Discord developer portal';
        }

        return ['ok' => $problems === [], 'problems' => $problems, 'bot' => $bot, 'guild' => $guildName];
    }

    /**
     * @param  list<string>  $only  Discord channel ids or names
     * @return list<array{channel: string, status: string, threads: int, read: int, stored: int, files: int}>
     */
    public function handle(Group $group, string $guildId, array $only = [], bool $dryRun = false, ?Command $command = null): array
    {
        $check = $this->check($group, $guildId);
        if (!$check['ok']) {
            throw new RuntimeException('Discord is not ready: '.implode('; ', $check['problems']));
        }

        $channels   = collect($this->request('/guilds/'.$guildId.'/channels')->json() ?? [])->filter(fn ($channel) => is_array($channel));
        $importable = $channels->filter(fn (array $channel) => in_array($channel['type'] ?? null, self::CHANNEL_TYPES, true))->sortBy('position')->values();
        $selected   = $only ? $importable->filter(fn (array $channel) => self::isPicked($channel, $only))->values() : $importable;
        $threads    = $this->threads($guildId, $selected);

        $this->importableIds = $importable->mapWithKeys(fn (array $channel) => [(string) $channel['id'] => true])->all();
        $this->channelNames  = $channels->merge($threads)->mapWithKeys(fn (array $channel) => [(string) $channel['id'] => (string) ($channel['name'] ?? '')])->all();
        $this->roleNames    = collect($this->request('/guilds/'.$guildId.'/roles', throw: false)?->json() ?? [])
            ->filter(fn ($role) => is_array($role))->mapWithKeys(fn (array $role) => [(string) $role['id'] => (string) $role['name']])->all();
        $this->aikuUsers    = User::where('group_id', $group->id)->whereNotNull('settings->discord_user_id')->get(['id', 'settings'])
            ->mapWithKeys(fn (User $user) => [(string) data_get($user->settings, 'discord_user_id') => $user->id])->all();

        $rows = [];
        foreach ($only as $wanted) {
            if (!$importable->contains(fn (array $channel) => self::isPicked($channel, [$wanted]))) {
                $rows[] = ['channel' => $wanted, 'status' => 'not found: no such text, announcement, forum or media channel the bot can see', 'threads' => 0, 'read' => 0, 'stored' => 0, 'files' => 0];
                $command?->warn($wanted.': not found');
            }
        }

        foreach ($selected->values() as $position => $source) {
            $id = (string) $source['id'];

            $sourceThreads = $threads->where('parent_id', $id)->sortBy('id')->values();
            $isForum       = in_array($source['type'], self::FORUM_TYPES, true);
            $row           = ['channel' => (string) $source['name'], 'status' => $dryRun ? 'to import' : 'imported', 'threads' => $sourceThreads->count(), 'read' => 0, 'stored' => 0, 'files' => 0];
            $label         = $row['channel'].' ('.($position + 1).'/'.$selected->count().')';

            if ($dryRun) {
                if ($sourceThreads->isEmpty() && ($isForum || !$this->hasMessages($id))) {
                    $row['status'] = self::EMPTY_IN_DRY_RUN;
                }
            } else {
                $vdesk = SlackChannel::where('slack_id', self::CHANNEL_PREFIX.$id)->exists() ? $this->vdesk($group, $guildId, $source) : null;
                $open  = function () use (&$vdesk, $group, $guildId, $source): SlackChannel {
                    return $vdesk ??= $this->vdesk($group, $guildId, $source);
                };
                $stages   = ($isForum ? 0 : 1) + $sourceThreads->count();
                $bar      = $this->progressBar($command, $label);
                $progress = function (int $stage, float $fraction) use ($bar, $stages, $label, &$row): void {
                    if (!$bar) {
                        return;
                    }
                    $done = (int) round(self::PROGRESS_STEPS * ($stage + max(0.0, min(1.0, $fraction))) / max(1, $stages));
                    $bar->setMessage($label.' · '.number_format($row['read']).' messages read');
                    $bar->setProgress(max($bar->getProgress(), min(self::PROGRESS_STEPS, $done)));
                };
                try {
                    $stage = 0;
                    if (!$isForum) {
                        $this->importMessages($vdesk, $open, $id, null, null, $row, fn (float $fraction) => $progress($stage, $fraction));
                        $stage++;
                    }
                    foreach ($sourceThreads as $thread) {
                        $this->importMessages($vdesk, $open, (string) $thread['id'], (string) $thread['id'], $isForum ? (string) ($thread['name'] ?? '') : null, $row, fn (float $fraction) => $progress($stage, $fraction));
                        $stage++;
                    }
                    $vdesk?->update(['history_synced_at' => now()]);
                    $bar?->finish();
                } catch (Throwable $exception) {
                    $row['status'] = 'stopped: '.mb_substr($exception->getMessage(), 0, 120);
                }
                $bar?->clear();
                if (!$vdesk && $row['status'] === 'imported') {
                    $row['status'] = self::EMPTY_SKIPPED;
                }
                $row['stored'] = (int) $vdesk?->messages()->count();
            }

            if (in_array($row['status'], [self::EMPTY_IN_DRY_RUN, self::EMPTY_SKIPPED], true)) {
                $command?->warn($row['channel'].': '.$row['status']);
            } else {
                $command?->info($row['channel'].': '.$row['status'].', '.$row['read'].' read');
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * A --channel value picks a channel by its Discord id, or by its name with or without # or discord-, in any case.
     *
     * @param  array<string, mixed>  $channel
     * @param  list<string>  $only
     */
    public static function isPicked(array $channel, array $only): bool
    {
        $name = strtolower((string) ($channel['name'] ?? ''));
        foreach ($only as $wanted) {
            $wanted = strtolower(trim($wanted));
            if ($wanted === (string) $channel['id'] || ($name !== '' && in_array($wanted, [$name, '#'.$name, 'discord-'.$name], true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Active threads come for the whole server; archived ones per channel, public always, private where the bot may read them.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $channels
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function threads(string $guildId, \Illuminate\Support\Collection $channels): \Illuminate\Support\Collection
    {
        $threads = collect((array) $this->request('/guilds/'.$guildId.'/threads/active')->json('threads'));
        foreach ($channels as $channel) {
            foreach (['public', 'private'] as $kind) {
                $before = null;
                do {
                    $response = $this->request('/channels/'.$channel['id'].'/threads/archived/'.$kind, array_filter(['limit' => 100, 'before' => $before]), throw: false);
                    if (!$response?->successful()) {
                        break;
                    }
                    $page    = collect((array) $response->json('threads'));
                    $threads = $threads->merge($page);
                    $before  = $page->last()['thread_metadata']['archive_timestamp'] ?? null;
                } while ($response->json('has_more') && $before);
            }
        }

        return $threads->filter(fn ($thread) => is_array($thread) && isset($thread['id']))->unique('id')->values();
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function vdesk(Group $group, string $guildId, array $source): SlackChannel
    {
        $vdesk = SlackChannel::firstOrCreate(['slack_id' => self::CHANNEL_PREFIX.$source['id']], [
            'group_id'      => $group->id,
            'slack_team_id' => self::TEAM_ID,
            'is_archived'   => true,
            'is_member'     => false,
        ]);
        $vdesk->update([
            'name' => 'discord-'.$source['name'],
            'data' => array_replace((array) $vdesk->data, [
                'purpose' => ['value' => (string) ($source['topic'] ?? '')],
                'discord' => array_replace((array) Arr::get((array) $vdesk->data, 'discord', []), ['id' => (string) $source['id'], 'guild_id' => $guildId, 'type' => $source['type']]),
            ]),
        ]);

        return $vdesk;
    }

    /**
     * Discord gives no message count, so a channel's progress is how much of its timeline has been read (oldest first, from
     * where the last run stopped up to now), with each of its threads one more step; the time left is estimated from that pace.
     */
    private function progressBar(?Command $command, string $label): ?ProgressBar
    {
        if (!$command) {
            return null;
        }
        $bar = $command->getOutput()->createProgressBar(self::PROGRESS_STEPS);
        $bar->setFormat(' %message%'."\n".' [%bar%] %percent:3s%% · %elapsed:6s% elapsed · about %remaining:-6s% left');
        $bar->setMessage($label.' · starting');
        $bar->start();

        return $bar;
    }

    private static function sentAtMs(string $discordId): int
    {
        return (self::snowflake($discordId) >> 22) + self::DISCORD_EPOCH_MS;
    }

    private function hasMessages(string $channelId): bool
    {
        return collect((array) $this->request('/channels/'.$channelId.'/messages', ['limit' => 100])->json())
            ->contains(fn ($message) => is_array($message) && in_array($message['type'] ?? 0, self::MESSAGE_TYPES, true));
    }

    /**
     * Reads one Discord channel or thread oldest first, from where the last run stopped. The V·Desk is opened only when
     * a first message is stored, so an empty channel, or one holding only joins and other notices, never becomes one.
     *
     * @param  \Closure(): SlackChannel  $open
     * @param  array{channel: string, status: string, threads: int, read: int, stored: int, files: int}  $row
     * @param  \Closure(float): void|null  $progress  told the share of the timeline read so far
     */
    private function importMessages(?SlackChannel &$vdesk, \Closure $open, string $sourceId, ?string $threadId, ?string $forumTitle, array &$row, ?\Closure $progress = null): void
    {
        $after  = (string) Arr::get((array) $vdesk?->data, 'discord.after.'.$sourceId, '0');
        $fromMs = self::sentAtMs($after !== '0' ? $after : $sourceId);
        $nowMs  = (int) floor(microtime(true) * 1000);
        while (true) {
            $page = collect((array) $this->request('/channels/'.$sourceId.'/messages', ['limit' => 100, 'after' => $after])->json())
                ->filter(fn ($message) => is_array($message) && isset($message['id']))
                ->sortBy(fn (array $message) => self::snowflake((string) $message['id']))
                ->values();
            if ($page->isEmpty()) {
                $progress?->__invoke(1.0);

                return;
            }

            foreach ($page as $message) {
                $row['read']++;
                if (!in_array($message['type'] ?? 0, self::MESSAGE_TYPES, true)) {
                    continue;
                }
                $isForumStart = $forumTitle !== null && (string) $message['id'] === $threadId;
                $stored       = StoreSlackMessage::make()->store($open(), $this->toSlack($message, $threadId, $isForumStart ? $forumTitle : null));
                if ($stored) {
                    $row['files'] += $this->copyFiles($stored, (array) ($message['attachments'] ?? []));
                }
            }

            $after = (string) $page->last()['id'];
            $progress?->__invoke((self::sentAtMs($after) - $fromMs) / max(1, $nowMs - $fromMs));
            if (!$vdesk) {
                continue;
            }
            $data = (array) $vdesk->fresh()->data;
            Arr::set($data, 'discord.after.'.$sourceId, $after);
            $vdesk->update(['data' => $data]);
        }
    }

    /**
     * A Discord message in the shape of a Slack one, so StoreSlackMessage and the Verba screens take it as they are.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    public function toSlack(array $message, ?string $threadId = null, ?string $forumTitle = null): array
    {
        $author = (array) ($message['author'] ?? []);
        $this->storeAuthor($author, Arr::get($message, 'member.nick'));
        foreach ((array) ($message['mentions'] ?? []) as $mentioned) {
            $this->storeAuthor((array) $mentioned);
        }

        $text = $this->text((string) ($message['content'] ?? ''));
        if ($reference = Arr::get($message, 'referenced_message')) {
            $quoted = mb_strimwidth(str_replace("\n", ' ', (string) Arr::get($reference, 'content', '')), 0, 140, '…');
            $name   = Arr::get($reference, 'author.global_name') ?: Arr::get($reference, 'author.username', '?');
            $text   = '&gt; *'.$this->escape((string) $name).'*: '.$this->text($quoted)."\n".$text;
        }
        if ($forumTitle !== null && $forumTitle !== '') {
            $text = '*'.$this->escape($forumTitle)."*\n".$text;
        }

        $ts = self::ts((string) $message['id']);

        return array_filter([
            'type'        => 'message',
            'ts'          => $ts,
            'thread_ts'   => $threadId !== null ? self::ts($threadId) : null,
            'user'        => isset($author['id']) ? self::USER_PREFIX.$author['id'] : null,
            'text'        => $text,
            'edited'      => ($edited = Arr::get($message, 'edited_timestamp')) ? ['ts' => sprintf('%.6F', Carbon::parse($edited)->getPreciseTimestamp(6) / 1e6)] : null,
            'files'       => array_values(array_map(fn (array $file) => self::fileEntry($file), array_filter((array) ($message['attachments'] ?? []), 'is_array'))) ?: null,
            'attachments' => array_values(array_map(fn (array $embed) => $this->embed($embed), array_filter((array) ($message['embeds'] ?? []), fn ($embed) => is_array($embed) && ($embed['type'] ?? 'rich') === 'rich'))) ?: null,
            'discord'     => ['id' => (string) $message['id'], 'channel_id' => (string) ($message['channel_id'] ?? ''), 'type' => $message['type'] ?? 0],
        ], fn ($value) => $value !== null);
    }

    /**
     * Discord markdown and tokens to Slack's: mentions of people and channels become Slack ones (resolved by Verba),
     * roles, custom emoji and timestamps become text, and everything else is escaped as Slack escapes it.
     */
    public function text(string $content): string
    {
        $pattern = '/<(@!?\d+|@&\d+|#\d+|a?:\w+:\d+|t:-?\d+(?::[tTdDfFR])?|https?:\/\/[^\s<>]+)>/';
        $parts   = preg_split($pattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $text    = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $text .= $this->escape($part);
                continue;
            }
            $text .= match (true) {
                (bool) preg_match('/^@!?(\d+)$/', $part, $match)     => '<@'.self::USER_PREFIX.$match[1].'>',
                (bool) preg_match('/^@&(\d+)$/', $part, $match)      => '@'.$this->escape($this->roleNames[$match[1]] ?? 'role'),
                (bool) preg_match('/^#(\d+)$/', $part, $match)       => isset($this->importableIds[$match[1]]) || SlackChannel::where('slack_id', self::CHANNEL_PREFIX.$match[1])->exists()
                    ? '<#'.self::CHANNEL_PREFIX.$match[1].'>'
                    : '#'.$this->escape($this->channelNames[$match[1]] ?? 'unknown'),
                (bool) preg_match('/^a?:(\w+):\d+$/', $part, $match) => ':'.strtolower($match[1]).':',
                (bool) preg_match('/^t:(-?\d+)/', $part, $match)     => Carbon::createFromTimestamp((int) $match[1])->toDayDateTimeString(),
                default                                              => '<'.str_replace('&', '&amp;', $part).'>',
            };
        }

        $text = (string) preg_replace('/\*\*(.+?)\*\*/s', '*$1*', $text);

        return (string) preg_replace('/~~(.+?)~~/s', '~$1~', $text);
    }

    private function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }

    /**
     * A rich embed (bots, webhooks) as a Slack legacy attachment, which Verba shows as a card.
     *
     * @param  array<string, mixed>  $embed
     * @return array<string, mixed>
     */
    private function embed(array $embed): array
    {
        return array_filter([
            'color'       => isset($embed['color']) ? sprintf('%06x', (int) $embed['color']) : null,
            'author_name' => Arr::get($embed, 'author.name'),
            'title'       => Arr::get($embed, 'title'),
            'title_link'  => Arr::get($embed, 'url'),
            'text'        => isset($embed['description']) ? $this->text((string) $embed['description']) : null,
            'fields'      => array_map(fn ($field) => ['title' => (string) Arr::get((array) $field, 'name'), 'value' => $this->text((string) Arr::get((array) $field, 'value')), 'short' => (bool) Arr::get((array) $field, 'inline')], (array) ($embed['fields'] ?? [])) ?: null,
            'footer'      => Arr::get($embed, 'footer.text'),
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $author
     */
    private function storeAuthor(array $author, ?string $nick = null): void
    {
        $id = (string) ($author['id'] ?? '');
        if ($id === '' || isset($this->knownAuthors[$id])) {
            return;
        }
        $this->knownAuthors[$id] = true;

        SlackUser::updateOrCreate(['slack_id' => self::USER_PREFIX.$id], [
            'name'         => (string) ($author['username'] ?? $id),
            'real_name'    => $author['global_name'] ?? null,
            'display_name' => $nick,
            'avatar_url'   => isset($author['avatar']) ? 'https://cdn.discordapp.com/avatars/'.$id.'/'.$author['avatar'].'.png' : null,
            'is_bot'       => (bool) ($author['bot'] ?? false),
            'is_deleted'   => false,
            'user_id'      => $this->aikuUsers[$id] ?? null,
            'data'         => ['source' => 'discord', 'discord_id' => $id, 'team_id' => self::TEAM_ID],
        ]);
    }

    /**
     * @param  array<string, mixed>  $file  a Discord attachment
     * @return array<string, mixed>
     */
    public static function fileEntry(array $file): array
    {
        $name = (string) ($file['filename'] ?? 'file');

        return array_filter([
            'id'       => self::FILE_PREFIX.$file['id'],
            'name'     => $name,
            'title'    => $name,
            'mimetype' => $file['content_type'] ?? null,
            'filetype' => strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: null,
            'size'     => $file['size'] ?? null,
            'mode'     => 'hosted',
        ], fn ($value) => $value !== null);
    }

    /**
     * Discord file links are signed and expire within a day, so each file is copied while the link is fresh.
     *
     * @param  list<array<string, mixed>>  $attachments
     */
    private function copyFiles(SlackMessage $message, array $attachments): int
    {
        $copied = 0;
        foreach (array_filter($attachments, 'is_array') as $attachment) {
            $entry     = self::fileEntry($attachment);
            $slackFile = SlackFile::firstOrCreate(['slack_id' => $entry['id'], 'is_private' => false], [
                'group_id'         => $message->channel->group_id,
                'slack_message_id' => $message->id,
                'name'             => $entry['name'],
                'mime_type'        => $entry['mimetype'] ?? null,
                'size'             => $entry['size'] ?? null,
                'mode'             => 'hosted',
                'state'            => SlackFileStateEnum::PENDING,
                'data'             => $entry,
            ]);
            if ($slackFile->state === SlackFileStateEnum::COPIED) {
                continue;
            }
            if ((int) ($attachment['size'] ?? 0) > CopySlackMessageFile::maxBytes()) {
                $slackFile->update(['state' => SlackFileStateEnum::SKIPPED, 'reason' => CopySlackMessageFile::tooLargeReason()]);
                continue;
            }

            $path = tempnam(sys_get_temp_dir(), 'discord-file-');
            try {
                $url      = (string) ($attachment['url'] ?? '');
                $response = self::isDiscordFileUrl($url) ? Http::timeout(540)->sink($path)->get($url) : null;
                if (!$response?->successful()) {
                    $slackFile->update(['state' => SlackFileStateEnum::FAILED, 'reason' => $response ? 'http '.$response->status() : 'download link is not on Discord']);
                    continue;
                }
                CopySlackMessageFile::make()->keepFromPath($slackFile, $path);
                $copied++;
            } catch (Throwable $exception) {
                $slackFile->update(['state' => SlackFileStateEnum::FAILED, 'reason' => mb_substr($exception->getMessage(), 0, 250)]);
            } finally {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }

        return $copied;
    }

    private static function isDiscordFileUrl(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'https' && in_array($host, ['cdn.discordapp.com', 'media.discordapp.net'], true);
    }

    /**
     * A Slack-style ts from a Discord id: the second and millisecond it was sent, plus the id's own counter so two messages
     * of the same millisecond keep apart. Ordered like the ids themselves.
     */
    public static function ts(string $discordId): string
    {
        $id = self::snowflake($discordId);
        $ms = ($id >> 22) + self::DISCORD_EPOCH_MS;

        return intdiv($ms, 1000).'.'.sprintf('%03d%03d', $ms % 1000, ($id & 0xFFF) % 1000);
    }

    private static function snowflake(string $id): int
    {
        return (int) $id;
    }

    private function client(): PendingRequest
    {
        return $this->client ??= Http::withToken((string) $this->botToken, 'Bot')->baseUrl(self::API)->acceptJson()->timeout(60);
    }

    /**
     * A GET that waits out Discord's rate limits.
     *
     * @param  array<string, mixed>  $query
     */
    private function request(string $path, array $query = [], bool $throw = true): ?Response
    {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $response = $this->client()->get($path, $query);
            if ($response->status() !== 429) {
                if ($throw && $response->failed()) {
                    throw new RuntimeException('Discord '.$path.': http '.$response->status().' '.$response->json('message', ''));
                }

                return $response;
            }
            Sleep::for((float) $response->json('retry_after', 1) + 0.25)->seconds();
        }

        if ($throw) {
            throw new RuntimeException('Discord '.$path.': still rate limited');
        }

        return null;
    }

    public string $commandSignature = 'discord:import-history
        {--guild= : Discord server id (default: Group settings → Verba, then DISCORD_GUILD_ID)}
        {--channel=* : Only these Discord channels, by id or name}
        {--check : Only check the bot token, server membership and message content access}
        {--dry-run : Only list the channels and threads that would be imported}';

    public string $commandDescription = 'Bring the Discord server channel history into Verba (INI-625, no DMs); run again to bring only what is new';

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $group   = Group::firstOrFail();
        $guildId = (string) ($command->option('guild') ?: self::guildIdFor($group));
        if ($guildId === '') {
            $command->error('No Discord server id: set it in Group settings → Verba, or pass --guild');

            return 1;
        }

        $check = $this->check($group, $guildId);
        $command->line('Bot: '.($check['bot'] ?? '-').', server: '.($check['guild'] ?? '-'));
        foreach ($check['problems'] as $problem) {
            $command->error($problem);
        }
        if (!$check['ok'] || $command->option('check')) {
            return $check['ok'] ? 0 : 1;
        }

        $rows = $this->handle($group, $guildId, array_values((array) $command->option('channel')), (bool) $command->option('dry-run'), $command);
        $command->table(['Channel', 'Status', 'Threads', 'Messages read', 'Stored in aiku', 'Files copied'], $rows);

        return collect($rows)->contains(fn (array $row) => str_starts_with($row['status'], 'stopped') || str_starts_with($row['status'], 'not found')) ? 1 : 0;
    }
}
