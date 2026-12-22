<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use App\Models\SysAdmin\User;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The dialog after login that asks for a passkey says here that it was shown, and when the person chose Later. Kept on
 * the user (settings.second_step_prompt) so the people page can tell who was asked, who put it off and how often; that
 * someone added a passkey is read from their passkeys. Once shown, the dialog stays away for the rest of that login.
 */
class RecordSecondStepPrompt
{
    use AsAction;

    public const string SESSION_KEY = 'second_step_prompted';

    public const string SHOWN = 'shown';

    public const string LATER = 'later';

    public function handle(User $user, string $outcome): void
    {
        $settings = $user->settings ?? [];
        $prompt   = $settings['second_step_prompt'] ?? [];

        $prompt[$outcome.'_at']    = now()->toIso8601String();
        $prompt[$outcome.'_count'] = (int) ($prompt[$outcome.'_count'] ?? 0) + 1;

        $settings['second_step_prompt'] = $prompt;
        $user->updateQuietly(['settings' => $settings]);
    }

    public function rules(): array
    {
        return [
            'outcome' => ['required', 'string', Rule::in([self::SHOWN, self::LATER])],
        ];
    }

    public function asController(ActionRequest $request): Response
    {
        $this->handle($request->user(), $request->validated('outcome'));
        $request->session()->put(self::SESSION_KEY, true);

        return response()->noContent();
    }
}
