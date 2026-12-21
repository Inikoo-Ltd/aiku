<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-21h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff;

use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class SetStaffNickname
{
    use AsAction;

    public const string SETTING = 'chat_nicknames';

    public const int MAX_LENGTH = 40;

    public const int MAX_PEOPLE = 300;

    /**
     * The names this person gave colleagues, only ever sent to this person.
     *
     * @return array<int, string> user id => nickname
     */
    public static function of(User $user): array
    {
        $stored = Arr::get($user->settings, self::SETTING);
        if (!is_array($stored)) {
            return [];
        }

        $nicknames = [];
        foreach ($stored as $userId => $nickname) {
            if (ctype_digit((string) $userId) && is_string($nickname) && trim($nickname) !== '') {
                $nicknames[(int) $userId] = $nickname;
            }
        }

        return $nicknames;
    }

    /**
     * The name to show $reader for a person: the nickname they gave them, else $name.
     */
    public static function nameFor(User $reader, ?int $userId, string $name): string
    {
        return $userId ? self::of($reader)[$userId] ?? $name : $name;
    }

    /**
     * @return array<int, string>
     */
    public function handle(User $owner, User $colleague, ?string $nickname): array
    {
        $nicknames = self::of($owner->fresh());
        $nickname  = $nickname !== null ? trim(preg_replace('/\s+/u', ' ', $nickname)) : '';

        unset($nicknames[$colleague->id]);
        if ($nickname !== '') {
            $nicknames[$colleague->id] = mb_substr($nickname, 0, self::MAX_LENGTH);
        }
        $nicknames = array_slice($nicknames, -self::MAX_PEOPLE, null, true);

        DB::update(
            'UPDATE users SET settings = jsonb_set(coalesce(settings, \'{}\'::jsonb), ?::text[], ?::jsonb) WHERE id = ?',
            ['{'.self::SETTING.'}', json_encode((object) $nicknames), $owner->id]
        );

        return $nicknames;
    }

    public function authorize(ActionRequest $request): bool
    {
        $colleague = $request->route('user');

        return $colleague->group_id === $request->user()->group_id && $colleague->id !== $request->user()->id;
    }

    public function rules(): array
    {
        return ['nickname' => ['present', 'nullable', 'string', 'max:'.self::MAX_LENGTH]];
    }

    /**
     * @return array{nicknames: object}
     */
    public function asController(User $user, ActionRequest $request): array
    {
        return ['nicknames' => (object) $this->handle($request->user(), $user, $request->validated('nickname'))];
    }
}
