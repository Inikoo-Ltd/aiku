<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-18h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\UI;

use App\Models\Chat\StaffCall;
use App\Models\SysAdmin\User;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MarkStaffCallsSeen
{
    use AsAction;

    public function handle(User $user): void
    {
        User::whereKey($user->id)->toBase()->update(['settings->'.IndexStaffCalls::SEEN_SETTING => Carbon::now()->format('Y-m-d\TH:i:s.uP')]);
    }

    public function authorize(ActionRequest $request): bool
    {
        return StaffCall::isEnabled();
    }

    public function asController(ActionRequest $request): Response
    {
        $this->handle($request->user());

        return response()->noContent();
    }
}
