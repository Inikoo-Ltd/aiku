<?php

/*
 * Author: Wayan Eka Yudinata
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps;

use App\Actions\Chat\Staff\Alert\RaiseStaffAlert;
use App\Actions\Chat\Staff\Alert\ResolveStaffAlert;
use App\Models\Chat\StaffAlert;
use App\Models\SysAdmin\Group;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The one way aiku tells its engineers something broke (INI-623): an alert in the Verba Alerts feed (INI-665),
 * posted by Aiku. Discord, which carried these alerts before, is closed (INI-626).
 */
class SendDeveloperAlert
{
    use AsAction;

    public string $jobQueue = 'default';

    public function handle(string $title, string $body = '', ?Command $command = null, ?string $key = null, ?int $staleMinutes = null): bool
    {
        return $this->toVerba($title, $body, $command, $key, $staleMinutes);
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
                report($e);
                $command?->error('Failed to raise the Verba alert: '.$e->getMessage());
            }
        }

        return $sent;
    }

    /**
     * A monitor whose run finds nothing wrong closes its open alert itself, resolved by Aiku with the note, once the
     * alert has been quiet for $quietMinutes so a problem hovering at the limit does not open and close it every run.
     */
    public static function clear(string $key, string $note, int $quietMinutes = 0): void
    {
        StaffAlert::where('key', $key)
            ->where('status', '<>', StaffAlert::STATUS_RESOLVED)
            ->where('last_seen_at', '<=', now()->subMinutes($quietMinutes))
            ->get()
            ->each(fn (StaffAlert $alert) => ResolveStaffAlert::run($alert, null, $note));
    }
}
