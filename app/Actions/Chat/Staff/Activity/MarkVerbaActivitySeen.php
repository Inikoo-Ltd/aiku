<?php

/*
 * Author Louis Perez
 * Created on 01-12-2026-10h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Chat\Staff\Activity;

use App\Models\SysAdmin\User;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Remembers when a person last looked at their Verba activity. One JSON key is written, so a setting saved meanwhile is kept.
 */
class MarkVerbaActivitySeen
{
    use AsAction;

    public function handle(User $user): void
    {
        DB::update(
            'UPDATE users SET settings = jsonb_set(jsonb_set(coalesce(settings, \'{}\'::jsonb), ?::text[], to_jsonb(?::text)), ?::text[], \'[]\'::jsonb) WHERE id = ?',
            ['{'.GetVerbaActivity::SEEN_SETTING.'}', Carbon::now()->format('Y-m-d\TH:i:s.uP'), '{'.GetVerbaActivity::READ_SETTING.'}', $user->id]
        );
    }

    public function asController(ActionRequest $request): Response
    {
        $this->handle($request->user());

        return response()->noContent();
    }
}
