<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Emoji;

use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\SlackEmoji;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The custom emoji staff can pick in Verba: the Slack workspace's own (slack true) and the ones made in Verba, which only
 * Verba shows. Aliases come as their own names with their target's image. Removed ones are left out here; old messages
 * keep showing them through `shown`.
 */
class GetStaffCustomEmojis
{
    use AsAction;

    public const string CACHE_KEY = 'verba-custom-emojis';

    /**
     * @return list<array{name: string, url: string, slack: bool, by: int|null}>
     */
    public function handle(): array
    {
        $version = $this->version();

        return Cache::remember(self::CACHE_KEY.':'.$version, now()->addDay(), function () {
            $emojis  = SlackEmoji::usable()->with('copy')->orderBy('name')->get();
            $images  = $emojis->whereNull('alias_for')->filter(fn (SlackEmoji $emoji) => $emoji->copy)->keyBy('name');
            $listed  = [];
            foreach ($emojis as $emoji) {
                $target = $emoji->alias_for ? $images->get($emoji->alias_for) : $images->get($emoji->name);
                if (!$target) {
                    continue;
                }
                $listed[] = [
                    'name'  => $emoji->name,
                    'url'   => $target->copy->fullResolutionUrls()['original_url'],
                    'slack' => $emoji->is_from_slack,
                    'by'    => $emoji->is_from_slack ? null : $emoji->created_by_user_id,
                ];
            }

            return $listed;
        });
    }

    /**
     * Changes with any row (a few hundred, so this stays cheap): timestamps alone miss two changes in the same second.
     */
    private function version(): string
    {
        return (string) SlackEmoji::query()
            ->selectRaw("md5(coalesce(string_agg(concat_ws('|', id, name, alias_for, media_id, is_from_slack, created_by_user_id, removed_at, removed_in_slack_at), ',' order by id), '')) as v")
            ->value('v');
    }

    /**
     * Every custom name a Verba message may still hold, removed ones included, so old messages and reactions keep their image.
     *
     * @return array<string, string>
     */
    public function shown(): array
    {
        $version = $this->version();

        return Cache::remember(self::CACHE_KEY.':shown:'.$version, now()->addDay(), function () {
            $emojis = SlackEmoji::query()->with('copy')->get();
            $images = $emojis->whereNull('alias_for')->filter(fn (SlackEmoji $emoji) => $emoji->copy)->keyBy('name');
            $shown  = [];
            foreach ($emojis as $emoji) {
                $target = $emoji->alias_for ? $images->get($emoji->alias_for) : $images->get($emoji->name);
                if ($target) {
                    $shown[$emoji->name] = $target->copy->fullResolutionUrls()['original_url'];
                }
            }

            return $shown;
        });
    }

    /**
     * @return array{data: list<array{name: string, url: string, slack: bool, by: int|null}>, removed: array<string, string>, can_add: bool, can_remove_any: bool}
     */
    public function asController(ActionRequest $request): array
    {
        $user   = $request->user();
        $listed = $this->handle();
        $names  = array_flip(array_column($listed, 'name'));

        return [
            'data'           => $listed,
            'removed'        => array_diff_key($this->shown(), $names),
            'can_add'        => StoreStaffCustomEmoji::mayAdd($user),
            'can_remove_any' => (bool) $user->authTo(GroupPermissionsEnum::VERBA_ADMIN->value),
        ];
    }
}
