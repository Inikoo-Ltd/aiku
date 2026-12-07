<?php

/*
 * Author Louis Perez
 * Created on 04-12-2026-11h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Verba;

use App\Actions\Chat\Staff\UI\ShowStaffSlackChannels;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * The V·Desks list of the staff app: the Slack channels the web lists on its V·Desks and Verbs tabs, with the live
 * channels to listen to and the private opt-in, as the web page gets them.
 */
class IndexMobileVerbaSlackChannels
{
    use AsController;

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user): array
    {
        $props = ShowStaffSlackChannels::make()->listProps($user->group, $user);

        return collect($props)->map(fn (mixed $value) => $value instanceof \Closure ? $value() : $value)->all();
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->handle($request->user())]);
    }
}
