<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 30 Jun 2026 21:07:06 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession;

use App\Models\Catalogue\Shop;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Actions\Helpers\AI\Traits\WithAICreditErrorHandler;
use App\Actions\Helpers\AI\Traits\WithAIGateway;
use App\Actions\Helpers\Images\GetPictureSources;
use App\Events\BroadcastRealtimeChat;
use App\Http\Resources\CRM\Livechat\ChatMessageResource;
use App\Models\Chat\ChatAgent;
use App\Models\Chat\ChatMessage;
use App\Models\Helpers\Media;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class VerifyChatImageMessage
{
    use AsAction;
    use WithChatAgentAuthorisation;
    use WithAICreditErrorHandler;
    use WithAIGateway;


    public const string MODEL = 'anthropic/claude-opus-5.5';

    public const int TIMEOUT_SECONDS = 60;

    public const int CONCURRENT_CHECKS = 10;

    public const int SMALLEST_PHOTO_SIDE = 400;

    private const int NOT_AI_GENERATED_CONFIDENCE_THRESHOLD = 70;

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function handle(ChatMessage $chatMessage): ChatMessage
    {
        if (!$chatMessage->isVerifiableCustomerImage()) {
            throw ValidationException::withMessages([
                'message' => __('Only images uploaded by the customer can be verified'),
            ]);
        }

        $photos       = $this->photosToVerify($chatMessage);
        $verification = collect($this->askWhichImagesAreAiGenerated(
            $photos->map(fn (Media $photo) => GetPictureSources::run($photo->getImage()->resize(1600, 0))['original'])->all()
        ))
            ->map(fn (array $answer, int $index) => $photos->count() === 1 ? $answer : [
                ...$answer,
                'reasoning' => ($photos[$index]->name ?: $photos[$index]->file_name).': '.$answer['reasoning'],
            ])
            ->sortBy(fn (array $answer) => $answer['is_ai_generated'] ? -$answer['confidence'] : $answer['confidence'])
            ->first();

        $isAiGenerated = $verification['is_ai_generated']
            || $verification['confidence'] < self::NOT_AI_GENERATED_CONFIDENCE_THRESHOLD;

        $chatMessage->update([
            'is_ai_generated' => $isAiGenerated,
            'is_validated' => true,
            'metadata' => array_merge($chatMessage->metadata ?? [], [
                'ai_verification' => [
                    'model_verdict' => $verification['is_ai_generated'],
                    'confidence' => $verification['confidence'],
                    'reasoning' => $verification['reasoning'],
                    'photos_checked' => $photos->count(),
                    'verified_at' => now()->toIso8601String(),
                ],
            ]),
        ]);

        $chatMessage->refresh();

        BroadcastRealtimeChat::dispatch($chatMessage);

        return $chatMessage;
    }

    /**
     * @return Collection<int, Media>
     */
    private function photosToVerify(ChatMessage $chatMessage): Collection
    {
        $photos = $chatMessage->attachedFiles()
            ->filter(fn (Media $file) => str_starts_with((string) $file->mime_type, 'image/')
                && $file->mime_type !== 'image/svg+xml'
                && ($file->width === null || min($file->width, $file->height) >= self::SMALLEST_PHOTO_SIDE))
            ->unique(fn (Media $file) => $file->checksum ?: $file->id)
            ->values();

        return $photos->isEmpty() ? collect([$chatMessage->attachment]) : $photos;
    }

    /**
     * @param array<int, string> $imageUrls
     *
     * @return array<int, array{is_ai_generated: bool, confidence: int, reasoning: string}>
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function askWhichImagesAreAiGenerated(array $imageUrls): array
    {
        $instructions =
            'You are an image forensics assistant. Analyse the given image and judge whether AI tooling ' .
            'played any meaningful part in producing it, as opposed to being an unedited real photograph ' .
            'or an untouched screenshot. Flag it as AI-generated (is_ai_generated: true) for ANY of these: ' .
            '(1) fully synthetic imagery from a generator such as Midjourney, DALL-E, Stable Diffusion, ' .
            'Gemini/Imagen — look for unnatural textures, inconsistent lighting or shadows, warped ' .
            'hands/text/patterns, overly smooth "airbrushed" surfaces, generator watermarks; ' .
            '(2) AI-assisted composites or mockups, e.g. a real photo or screenshot combined with an ' .
            'AI-generated background, decorative frame, floating device mockup, staged product scene, or ' .
            'AI-added/removed objects — look for a real element pasted onto a synthetic background, ' .
            'inconsistent shadow/perspective between layers, or overly polished marketing-style staging ' .
            'that would not occur in an organic photo or plain screenshot. ' .
            'Only judge it as NOT AI-generated when the whole image looks like an ordinary, unstaged ' .
            'photograph or a plain, unedited screenshot with no added synthetic elements. ' .
            'The image may have been compressed or re-encoded, which hides some artefacts and lowers ' .
            'certainty — reflect that honestly in the confidence score instead of defaulting to ' .
            '"not AI-generated" when the evidence is inconclusive. ' .
            'Respond with strict JSON only, no markdown fences, in this exact shape: ' .
            '{"is_ai_generated": true|false, "confidence": 0-100, "reasoning": "one concise sentence ' .
            'naming which part (if any) looks AI-made"}.';

        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $imageUrl) => $this->aiRequest(request: $pool->newRequest())
                ->timeout(self::TIMEOUT_SECONDS)
                ->post('chat/completions', [
                    'model'           => $this->aiModel(self::MODEL),
                    'messages'        => [
                        ['role' => 'system', 'content' => $instructions],
                        ['role' => 'user', 'content' => [
                            [
                                'type' => 'text',
                                'text' => 'Did AI tooling play any part in producing this image (fully generated, or a real photo/' .
                                    'screenshot composited with AI-made elements)? Respond with the JSON object described in ' .
                                    'your instructions.',
                            ],
                            ['type' => 'image_url', 'image_url' => ['url' => $imageUrl]],
                        ]],
                    ],
                    'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'chat_image_check', 'strict' => true, 'schema' => [
                        'type'                 => 'object',
                        'properties'           => [
                            'is_ai_generated' => ['type' => 'boolean'],
                            'confidence'      => ['type' => 'integer'],
                            'reasoning'       => ['type' => 'string'],
                        ],
                        'required'             => ['is_ai_generated', 'confidence', 'reasoning'],
                        'additionalProperties' => false,
                    ]]],
                ]),
            $imageUrls
        ), self::CONCURRENT_CHECKS);

        return array_map($this->readVerdict(...), $responses);
    }

    /**
     * @return array{is_ai_generated: bool, confidence: int, reasoning: string}
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function readVerdict(Response|Throwable $response): array
    {
        if ($response instanceof Throwable) {
            throw $response;
        }

        $this->guardAICreditResponse($response);
        $response->throw();

        $answer  = trim((string) $response->json('choices.0.message.content'));
        $decoded = json_decode(trim((string) preg_replace('/^```(?:json)?|```$/m', '', $answer)), true);

        if (!is_array($decoded) || !array_key_exists('is_ai_generated', $decoded)) {
            throw ValidationException::withMessages(['message' => __('That did not work. Try again.')]);
        }

        return [
            'is_ai_generated' => (bool) $decoded['is_ai_generated'],
            'confidence' => max(0, min(100, (int) ($decoded['confidence'] ?? 0))),
            'reasoning' => (string) ($decoded['reasoning'] ?? ''),
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        $shop = $request->route('chatMessage')?->chatSession?->shop;

        return $shop instanceof Shop && $this->userCanActOnChatOnShop($request->user(), $shop);
    }

    public function asController(string $organisation, ChatMessage $chatMessage): JsonResponse
    {
        $user = Auth::user();
        $agent = $user ? ChatAgent::where('user_id', $user->id)->first() : null;

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => __('Only agents can verify images'),
            ], 403);
        }

        try {
            $chatMessage = $this->handle($chatMessage);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => __('Image verification complete'),
            'data' => new ChatMessageResource($chatMessage),
        ]);
    }
}
