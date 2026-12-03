<?php

/*
 * Author: Wayan Eka Yudinata
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Tasks\GetAikuAssistant;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\Group;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The one way aiku tells its engineers something broke (INI-623): the Discord alerts channel, and the Verba
 * Developer alerts group as Aiku while both run side by side. Each side fails on its own, so a Discord outage
 * never hides an alert in Verba and the other way round.
 */
class SendDeveloperAlert
{
    use AsAction;

    public const string DISCORD_ENGINEERS = '<@&1164019425154969600>';

    private const int DISCORD_MESSAGE_LIMIT = 2000;

    private const int VERBA_MESSAGE_LIMIT = 5000;

    public string $jobQueue = 'default';

    /**
     * @return array{discord: bool, verba: bool}
     */
    public function handle(string $title, string $body = '', bool $pingEngineers = false, ?Command $command = null): array
    {
        return [
            'discord' => $this->toDiscord($title, $body, $pingEngineers, $command),
            'verba'   => $this->toVerba($title, $body, $command),
        ];
    }

    public function toDiscord(string $title, string $body = '', bool $pingEngineers = false, ?Command $command = null): bool
    {
        $webhookUrl = config('services.discord.webhook_url');
        if (!$webhookUrl) {
            $command?->error('Discord webhook URL is not configured');

            return false;
        }

        $heading = $pingEngineers ? $title.'   '.self::DISCORD_ENGINEERS : $title;

        try {
            Http::timeout(10)->post($webhookUrl, [
                'content' => mb_substr(implode("\n\n", array_filter([$heading, $body])), 0, self::DISCORD_MESSAGE_LIMIT),
            ])->throw();
        } catch (Throwable $e) {
            $command?->error('Failed to send Discord notification: '.$e->getMessage());

            return false;
        }

        return true;
    }

    /**
     * Posts into the Verba group each group chose in Sysadmin → Settings → Verba; a group that chose none gets Discord only.
     */
    public function toVerba(string $title, string $body = '', ?Command $command = null): bool
    {
        $text = mb_substr(
            preg_replace('/<(?=\S)/', '< ', str_replace('**', '', implode("\n\n", array_filter([$title, $body])))),
            0,
            self::VERBA_MESSAGE_LIMIT
        );

        $sent = false;
        foreach (Group::whereNotNull('settings->staff_chat->developer_alerts_conversation_id')->get() as $group) {
            $conversationId = (int) Arr::get($group->settings, 'staff_chat.developer_alerts_conversation_id');
            $conversation   = self::conversationsQuery($group)->find($conversationId);
            if (!$conversation) {
                $command?->error("Verba developer alerts group $conversationId of $group->slug is gone, choose another in Sysadmin settings");

                continue;
            }

            try {
                SendStaffMessage::run($conversation, GetAikuAssistant::run($group->id), ['body' => $text]);
                $sent = true;
            } catch (Throwable $e) {
                $command?->error('Failed to send Verba developer alert: '.$e->getMessage());
            }
        }

        return $sent;
    }

    /**
     * The named Verba groups that can take developer alerts: private groups and live V·Teams, never a DM or a task thread.
     *
     * @return Collection<int, StaffConversation>
     */
    public static function conversationsFor(Group $group): Collection
    {
        return self::conversationsQuery($group)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Builder<StaffConversation>
     */
    private static function conversationsQuery(Group $group): Builder
    {
        return StaffConversation::where('group_id', $group->id)
            ->where('type', 'group')
            ->whereNull('context_type')
            ->whereNotNull('name')
            ->whereNull('team_archived_at');
    }
}
