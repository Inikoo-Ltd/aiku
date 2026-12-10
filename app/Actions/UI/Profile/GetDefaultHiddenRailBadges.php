<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The rail counters a person starts without, until they choose their own with the pencil: the shared queues they never
 * clicked in the last 30 days. Admins hold every permission, so permissions cannot tell David's noise from Annas's work;
 * what each person clicks can. Their own tasks, tickets and notifications are never hidden for them, and someone with
 * fewer than 10 days on the rail sees everything until there is enough to judge.
 */
class GetDefaultHiddenRailBadges
{
    use AsAction;

    public const int DAYS = 30;

    public const int MIN_DAYS_SEEN = 10;

    /** @var array<string, string[]> badge => the rail buttons that open it */
    public const array QUEUE_BUTTONS = [
        'tickets_queue'          => ['tickets_to_fix'],
        'tasks_review'           => ['to_review_publish'],
        'developments'           => ['developments'],
        'dispatching_waiting'    => ['orders_waiting_in_the_warehouse', 'orders_folded'],
        'dispatching_production' => ['items_waiting_for_production', 'orders_folded'],
        'crm_waiting'            => ['orders_waiting_in_crm', 'orders_folded'],
        'crm_return'             => ['orders_with_returns', 'orders_folded'],
        'faire_skipped'          => ['faire_orders_not_imported', 'orders_folded'],
        'master_updated'         => ['prices_not_matching_master', 'catalogue_folded'],
        'products_need_review'   => ['master_text_changed', 'catalogue_folded'],
    ];

    /**
     * @return string[]
     */
    public static function hiddenFor(User $user): array
    {
        $settings = $user->settings ?? [];
        $hidden   = Arr::get($settings, 'rail_badges_chosen') || Arr::exists($settings, 'rail_hidden_badges') ? (Arr::get($settings, 'rail_hidden_badges') ?? []) : self::run($user);

        return array_values(array_intersect($hidden, UpdateProfile::RAIL_BADGES));
    }

    /**
     * @return string[]
     */
    public function handle(User $user): array
    {
        return Cache::remember('rail-default-hidden:'.$user->id.':'.now()->toDateString(), now()->addHours(6), function () use ($user) {
            $usage = DB::table('rail_usage')
                ->where('user_id', $user->id)
                ->where('date', '>=', now()->subDays(self::DAYS)->toDateString())
                ->selectRaw('count(distinct date) as days_seen, array_to_json(array_agg(distinct button) filter (where clicks > 0)) as buttons')
                ->first();

            if (!$usage || $usage->days_seen < self::MIN_DAYS_SEEN) {
                return [];
            }

            $clicked = json_decode($usage->buttons ?? '[]', true) ?? [];

            return array_keys(array_filter(self::QUEUE_BUTTONS, fn (array $buttons) => !array_intersect($buttons, $clicked)));
        });
    }
}
