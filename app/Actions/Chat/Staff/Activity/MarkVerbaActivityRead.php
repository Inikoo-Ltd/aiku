<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-19h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Activity;

use App\Models\SysAdmin\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MarkVerbaActivityRead
{
    use AsAction;

    public function handle(User $user, string $key): void
    {
        $keys = array_values(array_filter(GetVerbaActivity::readKeys($user->fresh()), fn (string $read) => $read !== $key));
        $keys = array_slice([...$keys, $key], -GetVerbaActivity::MAX_READ_KEYS);

        DB::update(
            'UPDATE users SET settings = jsonb_set(coalesce(settings, \'{}\'::jsonb), ?::text[], ?::jsonb) WHERE id = ?',
            ['{'.GetVerbaActivity::READ_SETTING.'}', json_encode($keys), $user->id]
        );
    }

    public function rules(): array
    {
        return ['key' => ['required', 'string', 'max:120', 'regex:/^[a-z]+-[a-z]+-\d+$/']];
    }

    public function asController(ActionRequest $request): Response
    {
        $this->handle($request->user(), $request->validated('key'));

        return response()->noContent();
    }
}
