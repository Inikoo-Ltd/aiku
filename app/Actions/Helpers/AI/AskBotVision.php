<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 02-04-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Helpers\AI;

use App\Actions\Helpers\AI\Traits\WithAICreditErrorHandler;
use App\Actions\Helpers\AI\Traits\WithAIGateway;
use App\Actions\Helpers\AI\Traits\WithPromptAI;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\AsController;
use Lorisleiva\Actions\Concerns\WithAttributes;

class AskBotVision
{
    use AsAction;
    use WithAttributes;
    use AsController;
    use WithPromptAI;
    use WithAICreditErrorHandler;
    use WithAIGateway;

    public const string MODEL = 'anthropic/claude-haiku-5.5';

    public const int TIMEOUT_SECONDS = 45;

    public function handle(string $imageUrl, string $prompt): ?JsonResponse
    {
        if (config('askbot-laravel.ai_provider') != 'openai') {
            return null;
        }

        $altPrompt = $this->promptAltImage();
        $isAlt     = $prompt == 'alt';
        $question  = [
            ['type' => 'text', 'text' => $isAlt ? $altPrompt['user'] : 'Describe the image; Output must contain no other URL than the input image url'],
            ['type' => 'image_url', 'image_url' => ['url' => $imageUrl]],
        ];

        $response = $this->aiRequest()
            ->timeout(self::TIMEOUT_SECONDS)
            ->post('chat/completions', [
                'model'    => $this->aiModel(self::MODEL),
                'messages' => [
                    ...($isAlt ? [['role' => 'system', 'content' => $altPrompt['system']]] : []),
                    ['role' => 'user', 'content' => $question],
                ],
            ]);

        $this->guardAICreditResponse($response);
        $response->throw();

        return response()->json([
            'content' => (string) $response->json('choices.0.message.content'),
        ]);
    }

    public function asController(ActionRequest $request): ?JsonResponse
    {
        $this->fillFromRequest($request);
        $modelData = $this->validateAttributes();

        $image    = $modelData['image'] ?? null;
        $imageUrl = $image && $image->isValid()
            ? 'data:'.$image->getMimeType().';base64,'.base64_encode(file_get_contents($image->getRealPath()))
            : $request->input('url');

        return $this->handle($imageUrl, $modelData['prompt']);
    }

    public function rules(): array
    {
        return [
            'url'   => ['required_without:image', 'url'],
            'image' => ['required_without:url', "mimes:jpg,png,jpeg", "max:10240"],
            'prompt' => ['required', 'in:default,alt'],
        ];
    }

    public $commandSignature = 'ask:botvision {url}';

    public function asCommand($command): void
    {
        dd($this->handle($command->argument('url'), 'alt'));

    }
}
