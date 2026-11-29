<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Team\Referendum;

use App\Actions\Chat\Staff\Team\DeclareStaffTeamIndependence;
use App\Models\Chat\StaffTeamReferendum;
use App\Models\Chat\StaffTeamReferendumOption;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Closes the V·Team votes whose day of voting is over. Only votes of people who may still vote count; the option with
 * the most votes wins however few voted. A tie, no votes, or "keep as it is" winning changes nothing.
 */
class CloseStaffTeamReferendums
{
    use AsAction;
    use WithStaffTeamReferendum;

    public string $commandSignature = 'verba:close-team-votes';

    public string $commandDescription = 'Count the V·Team votes that ended and apply the winners';

    public function handle(StaffTeamReferendum $referendum): ?string
    {
        return DB::transaction(function () use ($referendum) {
            $referendum = StaffTeamReferendum::whereKey($referendum->id)->lockForUpdate()->first();
            if (!$referendum || $referendum->decided_at || now()->lt($referendum->votes_close_at)) {
                return null;
            }

            $counts = $referendum->votes()
                ->whereIn('user_id', self::voterIds($referendum->team, $referendum->organisation_id))
                ->selectRaw('staff_team_referendum_option_id as option_id, count(*) as votes')
                ->groupBy('staff_team_referendum_option_id')
                ->pluck('votes', 'option_id');

            $top     = $counts->max();
            $leaders = $counts->filter(fn ($votes) => $votes === $top)->keys();
            $winner  = $leaders->count() === 1 ? StaffTeamReferendumOption::find($leaders->first()) : null;

            $outcome = match (true) {
                $counts->isEmpty()  => 'no_votes',
                $winner === null    => 'tie',
                $winner->is_keep    => 'kept',
                default             => $this->apply($referendum, $winner),
            };

            $referendum->update(['decided_at' => now(), 'outcome' => $outcome, 'winning_option_id' => $winner?->id]);

            return $outcome;
        });
    }

    private function apply(StaffTeamReferendum $referendum, StaffTeamReferendumOption $winner): string
    {
        $team = $referendum->team;

        if ($referendum->kind === StaffTeamReferendum::NAME) {
            $team->update(['name' => $winner->name]);
        } elseif ($referendum->kind === StaffTeamReferendum::CREST) {
            $team->update(['crest' => $winner->crest ?? [], 'image_id' => $winner->image_id]);
        } else {
            if (count(self::voterIds($team, $referendum->organisation_id)) < self::MIN_INDEPENDENT_MEMBERS) {
                return 'refused';
            }
            try {
                DeclareStaffTeamIndependence::make()->handle($referendum->proposer, $team, [['region' => $winner->region, 'organisation_ids' => [$referendum->organisation_id]]]);
            } catch (ValidationException) {
                return 'refused';
            }
        }

        return 'won';
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        StaffTeamReferendum::open()->where('votes_close_at', '<=', now())->each(function (StaffTeamReferendum $referendum) use ($command) {
            if ($outcome = $this->handle($referendum)) {
                $command->line("{$referendum->team->name} {$referendum->kind}: $outcome");
            }
        });

        return 0;
    }
}
