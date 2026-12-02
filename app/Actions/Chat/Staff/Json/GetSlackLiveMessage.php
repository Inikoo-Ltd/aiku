<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Json;

use App\Events\SlackChannelMessageChanged;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackMessage;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The message an ids-only live update is about (INI-636), in the shape public channels get over the websocket. It is
 * never broadcast: the reader asks for it and their access is checked each time.
 */
class GetSlackLiveMessage
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('slackChannel')->isReadableBy($request->user());
    }

    public function rules(): array
    {
        return ['ts' => ['required', 'string', 'regex:/^\d{1,12}\.\d{1,8}$/']];
    }

    /**
     * @return array<string, mixed>
     */
    public function handle(SlackChannel $slackChannel, string $ts): array
    {
        $message = SlackMessage::withTrashed()->where('slack_channel_id', $slackChannel->id)->where('ts', $ts)->firstOrFail();

        return (new SlackChannelMessageChanged($slackChannel, $message, 'changed'))->broadcastWith();
    }

    public function asController(SlackChannel $slackChannel, ActionRequest $request): JsonResponse
    {
        return response()
            ->json($this->handle($slackChannel, $request->validated('ts')))
            ->header('Cache-Control', 'no-store, private');
    }
}
