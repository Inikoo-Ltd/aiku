<?php

/*
 * Author: eka yudinata (https://github.com/ekayudinata)
 * Copyright (c) 2026, eka yudinata
 */

namespace App\Actions\Chat\Whatsapp\Concerns;

use App\Enums\CRM\Livechat\ChatMessageTypeEnum;
use App\Enums\CRM\Livechat\WhatsappMediaTypeEnum;
use App\Models\Chat\MetaMessageTemplate;
use App\Models\Helpers\Media;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/**
 * Builds the `type: template` payload Meta expects, shared by the one-off chat send and
 * the campaign send. Both post the same body to different paths, `/messages` for a chat
 * reply and `/marketing_messages` for a campaign, so only the URL differs.
 *
 * Scoping is by shop id rather than by chat session: a campaign has a shop but no single
 * session to take one from.
 */
trait WithWhatsappTemplatePayload
{
    use WithWhatsappCredentials;

    public const MEDIA_UPLOAD_ATTEMPTS = 3;

    public const MEDIA_UPLOAD_RETRY_MILLISECONDS = 500;

    /**
     * Meta matches the components sent against the ones the template was approved with,
     * and answers `(#132012) Parameter format does not match format in the created
     * template` when they differ. A template with a media header therefore has to carry a
     * header component on every send, not just a body.
     *
     * A sender that messages many contacts with the same template passes back the
     * header_media_id of its first payload, so the header file is uploaded once, not per contact.
     *
     * @return array{ok: bool, payload?: array<string, mixed>, header_media?: Media|null, header_media_id?: string|null, message?: string, code?: int}
     */
    protected function templatePayload(
        ?int $templateId,
        ?int $shopId,
        string $to,
        string $name,
        string $language,
        array $parameters,
        string $phoneNumberId,
        string $accessToken,
        ?string $uploadedHeaderMediaId = null
    ): array {
        $record = $this->findTemplate($templateId, $shopId, $name, $language);

        // Meta pauses or rejects templates on its own, and only an approved one can be
        // sent. Catching it here explains why instead of leaving Meta's error code to.
        if ($record && $record->status !== 'APPROVED') {
            return [
                'ok'      => false,
                'message' => __(':name is :status on WhatsApp and cannot be sent.', [
                    'name'   => $name,
                    'status' => strtolower((string) $record->status),
                ]),
                'code'    => 422,
            ];
        }

        $components    = [];
        $headerMedia   = null;
        $headerMediaId = null;
        $header      = collect(Arr::get($record?->data ?? [], 'components', []))->firstWhere('type', 'HEADER');
        $format      = Arr::get($header ?? [], 'format', 'TEXT');

        if ($header && in_array($format, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
            $headerComponent = $this->mediaHeaderComponent($record, $format, $phoneNumberId, $accessToken, $uploadedHeaderMediaId);

            if (!$headerComponent['ok']) {
                return $headerComponent;
            }

            $components[]  = $headerComponent['component'];
            $headerMedia   = $headerComponent['media'];
            $headerMediaId = $headerComponent['media_id'];
        }

        if ($parameters) {
            $components[] = [
                'type'       => 'body',
                'parameters' => array_map(fn (string $text) => ['type' => 'text', 'text' => $text], $parameters),
            ];
        }

        $template = [
            'name'     => $name,
            'language' => ['code' => $language],
        ];

        if ($components) {
            $template['components'] = $components;
        }

        return [
            'ok'              => true,
            'header_media'    => $headerMedia,
            'header_media_id' => $headerMediaId,
            'payload'      => [
                'messaging_product' => 'whatsapp',
                'to'                => $to,
                'type'              => 'template',
                'template'          => $template,
            ],
        ];
    }

    /**
     * The id is what identifies a template: `name` is not unique, so a shop holding more than
     * one template under the same name and language has no single row the name resolves to.
     * The name lookup stays for requests sent before the id was passed, and keeps its
     * approved-first ordering to pick the likeliest of the candidates.
     */
    protected function findTemplate(?int $templateId, ?int $shopId, ?string $name, ?string $language): ?MetaMessageTemplate
    {
        if ($templateId) {
            return MetaMessageTemplate::find($templateId);
        }

        return MetaMessageTemplate::where('name', $name)
            ->where('language', $language)
            ->whereNotNull('template_id')
            ->when($shopId, fn ($query) => $query->where('shop_id', $shopId))
            ->orderByRaw("CASE WHEN status = 'APPROVED' THEN 0 ELSE 1 END")
            ->first();
    }

    protected function headerMessageType(Media $media): ChatMessageTypeEnum
    {
        return str_starts_with((string) $media->mime_type, 'image/')
            ? ChatMessageTypeEnum::IMAGE
            : ChatMessageTypeEnum::FILE;
    }

    /**
     * The review sample Meta holds cannot be reused for sending, so the file kept in Aiku
     * is uploaded again and referenced by its fresh media id.
     *
     * @return array{ok: bool, component?: array<string, mixed>, media?: Media, media_id?: string, message?: string, code?: int}
     */
    protected function mediaHeaderComponent(?MetaMessageTemplate $record, string $format, string $phoneNumberId, string $accessToken, ?string $uploadedMediaId = null): array
    {
        $media = $record?->headerMedia;

        if (!$media) {
            return [
                'ok'      => false,
                'message' => __('This template shows an image above the message, but no file is set for it. Add one on the template page first.'),
                'code'    => 422,
            ];
        }

        $limitKb = WhatsappMediaTypeEnum::fromHeaderFormat($format)?->maxKilobytes();

        if ($limitKb && $media->size > $limitKb * 1024) {
            return [
                'ok'      => false,
                'message' => __('The :format on this template is :size MB. WhatsApp allows :limit MB, so replace it with a smaller file on the template page.', [
                    'format' => strtolower($format),
                    'size'   => round($media->size / 1048576, 1),
                    'limit'  => round($limitKb / 1024),
                ]),
                'code'    => 422,
            ];
        }

        if ($uploadedMediaId) {
            $mediaId = $uploadedMediaId;
        } else {
            $upload = $this->uploadMediaFromPath($phoneNumberId, $accessToken, $media->getPath(), $media->mime_type, $media->file_name);

            if (!$upload['ok']) {
                return $upload;
            }

            $mediaId = $upload['media_id'];
        }

        $key = strtolower($format);

        return [
            'ok'        => true,
            'media'     => $media,
            'media_id'  => $mediaId,
            'component' => [
                'type'       => 'header',
                'parameters' => [[
                    'type' => $key,
                    $key   => array_filter([
                        'id'       => $mediaId,
                        'filename' => $format === 'DOCUMENT' ? $media->file_name : null,
                    ]),
                ]],
            ],
        ];
    }

    protected function renderTemplateBody(?int $templateId, ?int $shopId, string $name, string $language, array $parameters): string
    {
        $template = $this->findTemplate($templateId, $shopId, $name, $language);

        $body = Arr::get(
            collect(Arr::get($template?->data, 'components', []))->firstWhere('type', 'BODY') ?? [],
            'text',
            $name
        );

        foreach ($parameters as $index => $parameter) {
            $body = str_replace('{{'.($index + 1).'}}', $parameter, $body);
        }

        return $body;
    }

    /**
     * Meta sometimes drops the connection mid upload (cURL 52, empty reply). Uploading again
     * is harmless, so a dropped connection is retried and then answered as a failed upload,
     * never thrown, which would stop whatever was sending halfway through its contacts.
     *
     * @return array{ok: bool, media_id?: string, message?: string, code?: int}
     */
    protected function uploadMediaFromPath(string $phoneNumberId, string $accessToken, string $path, ?string $mimeType, string $fileName): array
    {
        if (!is_readable($path)) {
            return [
                'ok'      => false,
                'message' => __('The file could not be read from storage.'),
                'code'    => 422,
            ];
        }

        try {
            $response = Http::withToken($accessToken)
                ->retry(self::MEDIA_UPLOAD_ATTEMPTS, self::MEDIA_UPLOAD_RETRY_MILLISECONDS, fn (\Throwable $exception) => $exception instanceof ConnectionException, throw: false)
                ->attach('file', file_get_contents($path), $fileName, ['Content-Type' => $mimeType])
                ->post(
                    $this->whatsappEndpoint($phoneNumberId.'/media'),
                    ['messaging_product' => 'whatsapp']
                );
        } catch (ConnectionException $exception) {
            return [
                'ok'      => false,
                'message' => __('WhatsApp could not be reached to upload the header file: :error', ['error' => $exception->getMessage()]),
                'code'    => 503,
            ];
        }

        if ($response->failed() || !$response->json('id')) {
            return [
                'ok'      => false,
                'message' => Arr::get($response->json(), 'error.message') ?: __('Failed to upload media to WhatsApp.'),
                'code'    => 422,
            ];
        }

        return ['ok' => true, 'media_id' => $response->json('id')];
    }
}
