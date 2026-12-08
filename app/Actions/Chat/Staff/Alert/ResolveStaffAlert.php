<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Alert;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Tasks\GetAikuAssistant;
use App\Models\Chat\StaffAlert;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Closes an alert, by a member's hand or on its own when the problem clears (no user: shown as resolved by Aiku). The
 * note (what fixed it, the recovery words) is a reply by whoever resolved it, kept as the alert's resolution message so
 * the alert shows it in its own bubble. Resolving twice changes nothing.
 */
class ResolveStaffAlert
{
    use AsAction;
    use WithStaffAlertMember;

    public const int MAX_NOTE_LENGTH = 2000;

    public function handle(StaffAlert $alert, ?User $user = null, string $note = ''): StaffAlert
    {
        return DB::transaction(function () use ($alert, $user, $note) {
            $changed = StaffAlert::whereKey($alert->id)
                ->where('status', '<>', StaffAlert::STATUS_RESOLVED)
                ->update([
                    'status'              => StaffAlert::STATUS_RESOLVED,
                    'resolved_by_user_id' => $user?->id,
                    'resolved_at'         => now(),
                ]);

            $alert->refresh();
            if (!$changed) {
                return $alert;
            }

            if ($note !== '') {
                $message = $alert->message;
                $reply   = SendStaffMessage::run($message->conversation, $user ?? GetAikuAssistant::run($alert->group_id), ['body' => $note, 'parent_id' => $message->id]);
                $alert->update(['resolution_message_id' => $reply->id]);
            }
            RaiseStaffAlert::announce($alert);

            return $alert;
        });
    }

    /**
     * A recovery for a problem that has no open alert (never raised, or already resolved by hand) is dropped.
     */
    public static function byKey(int $groupId, string $key, string $note = ''): ?StaffAlert
    {
        $alert = StaffAlert::where('group_id', $groupId)
            ->where('key', $key)
            ->where('status', '<>', StaffAlert::STATUS_RESOLVED)
            ->first();

        return $alert ? self::run($alert, null, $note) : null;
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::isFeedMember($request->route('staffAlert'), $request->user());
    }

    public function rules(): array
    {
        return [
            'note' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ];
    }

    public function asController(StaffAlert $staffAlert, ActionRequest $request): array
    {
        return $this->handle($staffAlert, $request->user(), trim((string) $request->validated('note')))->load('acknowledgedBy', 'resolvedBy', 'resolutionMessage')->summary();
    }
}
