<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Actions\Chat\Staff\SendStaffBotMessage;
use App\Models\Chat\VerbaApproval;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Tool;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Keeps one exact tool call without running it and asks its person in their direct message with Aiku. The message only
 * names the tool, as messages are translated and formatted; the card under it shows the kept call itself, as plain text.
 * What cannot be shown whole is refused: nobody can say yes to what they do not see.
 */
class RequestVerbaApproval
{
    use AsObject;

    public const int MAX_SHOWN = 4000;

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>|null  $preview  what aiku itself says the call does
     *
     * @return string what the assistant is told
     */
    public function handle(User $user, Tool $tool, array $arguments, ?array $preview = null): string
    {
        $details = VerbaApproval::shown($arguments, $preview);
        if ($details === null || mb_strlen($details) > self::MAX_SHOWN || preg_match('/[\p{Cf}\x{E000}]/u', $details)) {
            return 'This is too long to show in full, or has hidden characters, so the user cannot approve it here. Nothing was changed. Ask them to do it with their assistant in a normal chat.';
        }
        if (VerbaApproval::where('user_id', $user->id)->where('status', VerbaApproval::STATUS_PENDING)->where('expires_at', '>', now())->count() >= VerbaApproval::MAX_PENDING) {
            return 'Too many changes already wait for this user. Nothing was changed. Do not retry.';
        }

        $approval = DB::transaction(function () use ($user, $tool, $arguments, $preview) {
            $message = SendStaffBotMessage::run(
                $user,
                __('Your assistant asks for your approval'),
                $tool->name()
            );

            return $message ? VerbaApproval::create([
                'group_id'         => $user->group_id,
                'user_id'          => $user->id,
                'staff_message_id' => $message->id,
                'tool'             => $tool->name(),
                'arguments'        => ['call' => $arguments, 'preview' => $preview],
                'status'           => VerbaApproval::STATUS_PENDING,
                'expires_at'       => now()->addMinutes(VerbaApproval::MINUTES),
            ]) : null;
        });

        if (!$approval) {
            return 'The user could not be asked. Nothing was changed.';
        }

        DecideVerbaApproval::announce($approval);
        ExpireVerbaApproval::dispatch($approval)->delay($approval->expires_at->copy()->addMinute());

        return 'Nothing was changed. The user was asked in Verba and has '.VerbaApproval::MINUTES.' minutes to approve exactly this call; aiku then runs it and shows them the result, which you will not see. Do not call it again. Say in your answer that it waits for their approval, never that it is done.';
    }
}
