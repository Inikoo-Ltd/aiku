<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Call;

use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffMeetingGuest;
use App\Models\SysAdmin\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class IssueStaffCallToken
{
    use AsAction;

    /**
     * A LiveKit access token for one person in one room: join, talk, show camera and screen, hear the others, and send
     * data messages to that room only (the pointer and drawings on a shared screen, INI-495). Nothing else: no room admin,
     * create, list or recording grants, and no changing one's own name or metadata, since marks are labelled with the signed name. It only has to be valid when the browser connects;
     * LiveKit refreshes it for a connected participant.
     */
    public function handle(StaffCall $call, User $user): string
    {
        $row = \Illuminate\Support\Facades\DB::table('staff_call_participants')->where('staff_call_id', $call->id)->where('user_id', $user->id)->first(['mic_blocked_at', 'screen_share_blocked_at']);

        return $this->sign($call, (string) $user->id, $user->chatName(), StaffCallRoom::sourcesFor($row?->mic_blocked_at !== null, $row?->screen_share_blocked_at !== null));
    }

    /** The same room grants for a guest someone let in, under an identity that can never be a user id. */
    public function forGuest(StaffCall $call, StaffMeetingGuest $guest): string
    {
        return $this->sign($call, $guest->identity(), $guest->name, StaffCallRoom::sourcesFor($guest->mic_blocked_at !== null, $guest->screen_share_blocked_at !== null));
    }

    /**
     * @param  list<string>  $sources
     */
    private function sign(StaffCall $call, string $identity, string $name, array $sources = StaffCallRoom::ALL_SOURCES): string
    {
        $now = time();

        return JWT::encode([
            'iss'   => config('services.livekit.api_key'),
            'sub'   => $identity,
            'name'  => $name,
            'jti'   => (string) Str::uuid(),
            'nbf'   => $now - 5,
            'exp'   => $now + StaffCall::TOKEN_TTL_SECONDS,
            'video' => [
                'room'                 => $call->room,
                'roomJoin'             => true,
                'canPublish'           => true,
                'canSubscribe'         => true,
                'canPublishData'       => true,
                'canUpdateOwnMetadata' => false,
                'canPublishSources'    => $sources,
            ],
        ], config('services.livekit.api_secret'), 'HS256');
    }
}
