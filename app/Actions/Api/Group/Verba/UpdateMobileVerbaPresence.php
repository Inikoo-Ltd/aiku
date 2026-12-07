<?php

/*
 * Author Louis Perez
 * Created on 04-12-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Verba;

use App\Actions\Chat\Staff\Presence\StaffPresence;
use App\Actions\UI\Profile\UpdateProfile;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * The status, do not disturb and quiet hours the web sets from its status dialog, saved through the same profile
 * update with the same rules, so the person's other tabs and devices hear it at once. Answers what the web reads back
 * as `me` from the coworkers presence refresh.
 */
class UpdateMobileVerbaPresence
{
    use AsController;

    public const array PRESENCE_FIELDS = ['focus_minutes', 'staff_status', 'staff_status.emoji', 'staff_status.text', 'staff_status.until', 'staff_status.clear_after', 'quiet_hours', 'quiet_hours.from', 'quiet_hours.to'];

    /**
     * @param array{focus_minutes?: int, staff_status?: array{emoji?: string|null, text?: string|null, until?: string|null}|null, quiet_hours?: array{from: string, to: string}|null} $modelData
     */
    public function handle(User $user, array $modelData): User
    {
        return UpdateProfile::make()->handle($user, $modelData);
    }

    public function rules(): array
    {
        return Arr::only(UpdateProfile::make()->rules(), self::PRESENCE_FIELDS);
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $user = $this->handle($request->user(), $request->validated());

        return response()->json(['data' => StaffPresence::mine($user->refresh())]);
    }
}
