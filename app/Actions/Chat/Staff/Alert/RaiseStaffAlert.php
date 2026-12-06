<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Alert;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Tasks\GetAikuAssistant;
use App\Events\StaffMessageSent;
use App\Models\Chat\StaffAlert;
use App\Models\Chat\StaffMessage;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Aiku posts an alert in the group's Alerts feed. With a key, a problem that is still open is not posted again: the new
 * words go in as Aiku's reply to it and its count goes up, so the feed keeps one card per problem.
 */
class RaiseStaffAlert
{
    use AsAction;

    public const int MESSAGE_LIMIT = 5000;

    /**
     * By default an open alert that has not fired for this long is over even if nobody pressed Resolve: the next firing
     * is a new incident and gets its own card, unread and push. The slowest repeat is disk-alert.sh's every 6 hours.
     */
    public const int STALE_HOURS = 12;

    /**
     * $staleMinutes: how long the key may stay quiet before the next firing counts as a new incident; about three times
     * how often the caller runs, so a recovery between two runs is never swallowed by the open alert.
     */
    public function handle(int $groupId, string $title, string $body = '', ?string $key = null, ?int $staleMinutes = null): StaffAlert
    {
        $feed = GetStaffAlertsFeed::run($groupId);
        $aiku = GetAikuAssistant::run($groupId);
        $text = self::text($title, $body);

        $staleAfter = now()->subMinutes($staleMinutes ?? self::STALE_HOURS * 60);

        return DB::transaction(function () use ($groupId, $feed, $aiku, $text, $key, $staleAfter) {
            $open = $key === null ? null : StaffAlert::where('group_id', $groupId)
                ->where('key', $key)
                ->where('status', '<>', StaffAlert::STATUS_RESOLVED)
                ->lockForUpdate()
                ->first();

            if ($open && $open->last_seen_at->lt($staleAfter)) {
                $open->update(['status' => StaffAlert::STATUS_RESOLVED, 'resolved_at' => now()]);
                self::announce($open);
                $open = null;
            }

            if ($open) {
                if (self::lastWordsOf($open) !== trim(strip_tags($text))) {
                    SendStaffMessage::run($feed, $aiku, ['body' => $text, 'parent_id' => $open->staff_message_id]);
                }
                $open->update(['occurrences' => $open->occurrences + 1, 'last_seen_at' => now()]);
                self::announce($open);

                return $open;
            }

            $message = SendStaffMessage::run($feed, $aiku, ['body' => $text]);

            return StaffAlert::create([
                'group_id'         => $groupId,
                'staff_message_id' => $message->id,
                'key'              => $key,
                'status'           => StaffAlert::STATUS_OPEN,
                'last_seen_at'     => now(),
            ]);
        });
    }

    /**
     * SendStaffMessage strips tags, so a typed < would take the rest of the alert with it; Verba shows no markdown bold.
     */
    public static function text(string $title, string $body = ''): string
    {
        return mb_substr(
            preg_replace('/<(?=\S)/', '< ', str_replace('**', '', implode("\n\n", array_filter([$title, $body])))),
            0,
            self::MESSAGE_LIMIT
        );
    }

    /**
     * A monitor that finds the same thing every few minutes only counts up; a change (85% to 95% full) is worth a reply.
     */
    private static function lastWordsOf(StaffAlert $alert): ?string
    {
        return StaffMessage::where('user_id', $alert->message->user_id)
            ->where(fn ($query) => $query->whereKey($alert->staff_message_id)->orWhere('parent_id', $alert->staff_message_id))
            ->latest('id')
            ->value('body');
    }

    public static function announce(StaffAlert $alert): void
    {
        $message = $alert->message()->first();
        if ($message) {
            StaffMessageSent::dispatch($message, 'staff-message-updated');
        }
    }
}
