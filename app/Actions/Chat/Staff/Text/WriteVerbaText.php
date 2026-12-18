<?php

/*
 * Author: Louis Perez <https://github.com/louis-perez>
 * Created: Fri, 18 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Inikoo LTD
 */

namespace App\Actions\Chat\Staff\Text;

use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writing Verba text v1 (.ai/rules/verba-text.md). What a message box sends becomes v1: an @handle naming someone
 * becomes <@id>, people in the conversation first, then anyone of its group, and code is left as typed. Apps installed
 * before v1 get body back with every <@id> as that person's @handle again, which those boxes send and this reads.
 */
class WriteVerbaText
{
    public const int FORMAT = 1;

    private const string CODE = '/(```.*?```|`[^`\n]+`)/s';

    private const string HANDLE = '/(?<![\w@<])@([\pL\pN._-]+)/u';

    private const string TOKEN = '/<@(\d+)>/';

    private const array KEPT_HANDLES = ['aiku', 'here', 'channel', 'everyone'];

    /**
     * @return array{body: string, mentions: list<int>}
     */
    public static function fromTyped(StaffConversation $conversation, string $text): array
    {
        $participants = $conversation->participants;
        $people       = self::peopleNamed($conversation, self::handlesIn($text), $participants);

        $body = self::outsideCode($text, fn (string $prose) => preg_replace_callback(self::HANDLE, function (array $match) use ($people) {
            $name = rtrim($match[1], '.');
            $user = $people->get(mb_strtolower($name));

            return $user ? '<@'.$user->id.'>'.mb_substr($match[1], mb_strlen($name)) : $match[0];
        }, $prose) ?? $prose);

        $participantIds = $participants->modelKeys();
        $mentions       = [];
        if (preg_match_all(self::TOKEN, self::outsideCode($body, fn (string $prose) => $prose, keepCode: false), $found)) {
            foreach ($found[1] as $id) {
                if (in_array((int) $id, $participantIds, true)) {
                    $mentions[(int) $id] = (int) $id;
                }
            }
        }

        return ['body' => $body, 'mentions' => array_values($mentions)];
    }

    public static function fromMarkdown(string $text): string
    {
        return self::outsideCode($text, function (string $prose) {
            $prose = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/s', '*$1*', $prose) ?? $prose;
            $prose = preg_replace('/(?<![\w_])__(?=\S)(.+?)(?<=\S)__(?![\w_])/s', '*$1*', $prose) ?? $prose;

            return preg_replace('/^#{1,6} +(.+?) *#*$/m', '*$1*', $prose) ?? $prose;
        });
    }

    /**
     * @param  array<int|string, string>  $texts
     * @return array<int|string, string>
     */
    public static function forOldApps(array $texts): array
    {
        $ids = [];
        foreach ($texts as $text) {
            if (preg_match_all(self::TOKEN, $text, $found)) {
                foreach ($found[1] as $id) {
                    $ids[(int) $id] = true;
                }
            }
        }
        if ($ids === []) {
            return $texts;
        }

        $handles = User::withTrashed()->whereIn('id', array_keys($ids))->get(['id', 'username', 'nickname'])
            ->mapWithKeys(fn (User $user) => [$user->id => self::handleOf($user)])->all();

        return array_map(fn (string $text) => preg_replace_callback(self::TOKEN, fn (array $match) => isset($handles[(int) $match[1]]) ? '@'.$handles[(int) $match[1]] : $match[0], $text) ?? $text, $texts);
    }

    public static function handleOf(User $user): string
    {
        $nickname = (string) $user->nickname;

        return $nickname !== '' && preg_match('/^[\pL\pN._-]+$/u', $nickname) ? $nickname : (string) $user->username;
    }

    /**
     * @return list<string>
     */
    private static function handlesIn(string $text): array
    {
        $handles = [];
        self::outsideCode($text, function (string $prose) use (&$handles) {
            if (preg_match_all(self::HANDLE, $prose, $found)) {
                foreach ($found[1] as $handle) {
                    $name = mb_strtolower(rtrim($handle, '.'));
                    if ($name !== '' && !in_array($name, self::KEPT_HANDLES, true)) {
                        $handles[$name] = true;
                    }
                }
            }

            return $prose;
        });

        return array_keys($handles);
    }

    /**
     * @param  list<string>  $handles
     * @param  Collection<int, User>  $participants
     * @return Collection<string, User>
     */
    private static function peopleNamed(StaffConversation $conversation, array $handles, Collection $participants): Collection
    {
        if ($handles === []) {
            return collect();
        }

        $named = collect();
        foreach ($participants as $participant) {
            foreach ([$participant->nickname, $participant->username] as $name) {
                $key = mb_strtolower((string) $name);
                if ($key !== '' && in_array($key, $handles, true) && !$named->has($key)) {
                    $named->put($key, $participant);
                }
            }
        }

        $missing = array_values(array_diff($handles, $named->keys()->all()));
        if ($missing !== []) {
            User::where('group_id', $conversation->group_id)
                ->where(fn ($query) => $query->whereIn(DB::raw('lower(username)'), $missing)->orWhereIn(DB::raw('lower(nickname)'), $missing))
                ->orderBy('id')
                ->get(['id', 'username', 'nickname'])
                ->each(function (User $user) use ($named, $missing) {
                    foreach ([$user->nickname, $user->username] as $name) {
                        $key = mb_strtolower((string) $name);
                        if (in_array($key, $missing, true) && !$named->has($key)) {
                            $named->put($key, $user);
                        }
                    }
                });
        }

        return $named;
    }

    private static function outsideCode(string $text, \Closure $change, bool $keepCode = true): string
    {
        $parts = preg_split(self::CODE, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $out   = '';
        foreach ($parts as $index => $part) {
            $out .= $index % 2 === 1 ? ($keepCode ? $part : '') : $change($part);
        }

        return $out;
    }
}
