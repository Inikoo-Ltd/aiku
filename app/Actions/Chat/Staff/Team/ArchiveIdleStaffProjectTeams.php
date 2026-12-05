<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team;

use App\Models\Chat\StaffConversation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A project V·Team with no messages for IDLE_WEEKS is archived (HELP-4934): everyone is taken out and keeps the history
 * up to then, as when an admin archives it. A Verba admin brings it back by unarchiving it, which counts as activity, so it gets another IDLE_WEEKS.
 */
class ArchiveIdleStaffProjectTeams
{
    use AsAction;

    public const int IDLE_WEEKS = 8;

    public string $commandSignature = 'verba:archive-idle-projects';

    public string $commandDescription = 'Archive project V·Teams with no messages for 8 weeks';

    public function handle(): int
    {
        $since = now()->subWeeks(self::IDLE_WEEKS);

        $idle = StaffConversation::liveTeams()
            ->where('team_is_project', true)
            ->where('created_at', '<', $since)
            ->where('updated_at', '<', $since)
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('staff_messages')
                ->whereColumn('staff_messages.staff_conversation_id', 'staff_conversations.id')
                ->where('staff_messages.created_at', '>=', $since))
            ->get();

        $idle->each(function (StaffConversation $team) {
            $team->update(['team_archived_at' => now()]);
            SyncStaffTeamMembers::run($team);
        });

        return $idle->count();
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $command->line('Archived: '.$this->handle());

        return 0;
    }
}
