<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Which chats a person has as tabs, in order, and which are pinned, the same in every browser (INI-635). Which of them are up stays in each
 * browser, so opening aiku somewhere else never marks a chat as read. Only this key of the settings is written, without
 * model events: it changes with every tab opened or closed and must not break the cached layout.
 */
class StaffChatTabs
{
    use AsAction;

    /** People have no limit; this only bounds one request. The list of chats itself shows 100. */
    public const int MAX = 100;

    private const string SETTING = 'chat_tabs';

    /**
     * @return list<array{ulid: string, pinned: bool}>
     */
    public static function of(User $user): array
    {
        return array_values((array) Arr::get($user->settings, self::SETTING, []));
    }

    /**
     * @param  list<array{ulid: string, pinned: bool}>  $tabs
     *
     * @return list<array{ulid: string, pinned: bool}>
     */
    public function handle(User $user, array $tabs): array
    {
        $own = StaffConversation::whereIn('ulid', array_column($tabs, 'ulid'))
            ->whereHas('participants', fn ($query) => $query->where('users.id', $user->id))
            ->pluck('ulid')
            ->all();
        $tabs = collect($tabs)
            ->filter(fn (array $tab) => in_array($tab['ulid'], $own, true))
            ->map(fn (array $tab) => ['ulid' => $tab['ulid'], 'pinned' => (bool) $tab['pinned']])
            ->values()
            ->all();

        User::whereKey($user->id)->toBase()->update(['settings->'.self::SETTING => $tabs]);

        return $tabs;
    }

    public function rules(): array
    {
        return [
            'tabs'          => ['present', 'list', 'max:'.self::MAX],
            'tabs.*.ulid'   => ['required', 'string', 'ulid', 'distinct'],
            'tabs.*.pinned' => ['required', 'boolean'],
        ];
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['tabs' => self::of($request->user())])->header('Cache-Control', 'no-store, private');
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        return response()->json(['tabs' => $this->handle($request->user(), $request->validated('tabs'))]);
    }
}
