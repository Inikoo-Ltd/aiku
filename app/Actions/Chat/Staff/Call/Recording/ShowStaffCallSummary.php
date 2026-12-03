<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-15h-45m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call\Recording;

use App\Events\BroadcastCallSummariesUpdate;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffCallRecording;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowStaffCallSummary
{
    use AsAction;

    /**
     * @return Collection<int, StaffCallRecording>
     */
    public function visibleRecordings(StaffCall $call, User $user): Collection
    {
        return $call->recordings()->with(['call.conversation', 'call.meeting', 'startedBy'])->orderBy('started_at')->get()
            ->filter(fn (StaffCallRecording $recording) => $recording->isVisibleTo($user))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function handle(StaffCall $call, User $user): array
    {
        $recordings = $this->visibleRecordings($call, $user);
        abort_if($recordings->isEmpty(), 403);

        if (StaffCallRecording::markReadBy($user, $recordings->pluck('id')->all())) {
            BroadcastCallSummariesUpdate::dispatchFor($user);
        }

        $other = $call->conversation?->type === 'dm' ? $call->conversation->participants()->where('users.id', '!=', $user->id)->first() : null;

        return [
            'call'       => [
                'ulid'       => $call->ulid,
                'title'      => $other?->chatName() ?? $call->conversation?->name ?? $call->meeting?->title ?? __('Meeting'),
                'kind'       => $call->kind,
                'started_at' => $call->started_at->toIso8601ZuluString(),
            ],
            'recordings' => $recordings->map(fn (StaffCallRecording $recording) => ShowStaffCallRecording::make()->handle($recording))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(StaffCall $staffCall, ActionRequest $request): array
    {
        return $this->handle($staffCall, $request->user());
    }
}
