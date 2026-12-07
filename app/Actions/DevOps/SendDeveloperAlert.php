<?php

/*
 * Author: Wayan Eka Yudinata
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps;

use App\Actions\Chat\Staff\Alert\RaiseStaffAlert;
use App\Models\SysAdmin\Group;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The one way aiku tells its engineers something broke (INI-623): the Discord alerts channel, and the Verba
 * Alerts feed (INI-665) as Aiku while both run side by side. Each side fails on its own, so a Discord outage
 * never hides an alert in Verba and the other way round.
 */
class SendDeveloperAlert
{
    use AsAction;

    public const string DISCORD_ENGINEERS = '<@&1164019425154969600>';

    private const int DISCORD_MESSAGE_LIMIT = 2000;

    public string $jobQueue = 'default';

    /**
     * @return array{discord: bool, verba: bool}
     */
    public function handle(string $title, string $body = '', bool $pingEngineers = false, ?Command $command = null, ?string $key = null, ?int $staleMinutes = null): array
    {
        return [
            'discord' => $this->toDiscord($title, $body, $pingEngineers, $command),
            'verba'   => $this->toVerba($title, $body, $command, $key, $staleMinutes),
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
     * Raises the alert in every group's Alerts feed (INI-665). A key keeps one open alert per problem, so a monitor
     * that fires again adds to it instead of posting a new card.
     */
    public function toVerba(string $title, string $body = '', ?Command $command = null, ?string $key = null, ?int $staleMinutes = null): bool
    {
        $sent = false;
        foreach (Group::pluck('id') as $groupId) {
            try {
                RaiseStaffAlert::run($groupId, $title, $body, $key, $staleMinutes);
                $sent = true;
            } catch (Throwable $e) {
                $command?->error('Failed to raise the Verba alert: '.$e->getMessage());
            }
        }

        return $sent;
    }
}
