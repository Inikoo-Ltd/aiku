<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-10 08:45
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Chat\Staff\Slack\Write;

use App\Actions\Chat\Staff\SendStaffBotMessage;
use App\Actions\Chat\Staff\Slack\GetSlackDirectGaps;
use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Models\Chat\SlackChannel;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Someone reading a Slack DM asks a colleague whose messages there are still gaps to bring them: Aiku sends the colleague one
 * Verba message pointing to the Slack section of their profile. Once per colleague per workspace a day, whoever asks.
 */
class AskToBringSlackDirectMessages
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        $slackChannel = $request->route('slackChannel');

        return $slackChannel->direct_type !== null && $slackChannel->isDirectVisibleTo($request->user());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer'],
        ];
    }

    public function handle(SlackChannel $slackChannel, User $asker, int $authorId): bool
    {
        $gaps = GetSlackDirectGaps::make()->handle($slackChannel, $asker);
        if (!collect($gaps['others'] ?? [])->contains('user_id', $authorId)) {
            throw ValidationException::withMessages(['user_id' => __('Their messages in this chat are already in Verba.')]);
        }

        $author    = User::findOrFail($authorId);
        $workspace = SlackWorkspace::forChannel($slackChannel);
        if (!Cache::add(GetSlackDirectGaps::askedKey($author, $workspace), true, now()->addHours(GetSlackDirectGaps::ASK_AGAIN_AFTER_HOURS))) {
            return false;
        }

        $authorLocale  = $author->language?->code ?: 'en';
        $workspaceName = $gaps['workspace'] ?? __('Slack', [], $authorLocale);
        SendStaffBotMessage::run(
            $author,
            __(':name would like to read your messages from :workspace in Verba 👋', ['name' => $asker->chatName(), 'workspace' => $workspaceName], $authorLocale),
            __('Your side of your Slack chat with :name in :workspace shows as a gap in Verba. To bring it, open your profile, go to Slack and say yes for :workspace. It is entirely your choice.', ['name' => $asker->chatName(), 'workspace' => $workspaceName], $authorLocale),
            $gaps['bring_url']
        );

        return true;
    }

    public function asController(SlackChannel $slackChannel, ActionRequest $request): JsonResponse
    {
        $this->handle($slackChannel, $request->user(), (int) $request->validated('user_id'));

        return response()->json(['asked' => true]);
    }
}
