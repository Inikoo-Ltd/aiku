<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Whatsapp\Templates;

use App\Actions\Chat\Whatsapp\Concerns\WithWhatsappCredentials;
use App\Models\Catalogue\Shop;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

class GetWhatsappMessageTemplate
{
    use AsAction;
    use WithWhatsappCredentials;

    /**
     * @return array{ok: bool, templates: array<int, array<string, mixed>>, message?: string}
     */
    public function handle(Shop $shop): array
    {
        ['waba_id' => $wabaId, 'access_token' => $accessToken] = $this->whatsappCredentials($shop);

        if ($wabaId === '' || $accessToken === '') {
            Log::warning('WhatsApp WABA ID or access token is not set', ['shop' => $shop->slug]);

            return [
                'ok'        => false,
                'templates' => [],
                'message'   => __('Set the WhatsApp WABA ID and access token before synchronizing templates.'),
            ];
        }

        $url = $this->whatsappEndpoint($wabaId.'/message_templates');

        $templates = [];
        while ($url) {
            $response = Http::withToken($accessToken)->get($url);

            if ($response->failed()) {
                Log::warning('WhatsApp message templates request failed', [
                    'shop'   => $shop->slug,
                    'status' => $response->status(),
                    'body'   => $response->json(),
                ]);

                return [
                    'ok'        => false,
                    'templates' => [],
                    'message'   => Arr::get($response->json(), 'error.error_user_msg')
                        ?: Arr::get($response->json(), 'error.message')
                        ?: __('Meta did not return the templates of this WhatsApp account.'),
                ];
            }

            $templates = array_merge($templates, $response->json('data') ?? []);
            $url       = $response->json('paging.next');
        }

        return ['ok' => true, 'templates' => $templates];
    }

    public function getCommandSignature(): string
    {
        return 'whatsapp:templates {shop : Shop slug}';
    }

    public function asCommand(Command $command): int
    {
        $shop = Shop::where('slug', $command->argument('shop'))->firstOrFail();

        $result = $this->handle($shop);

        if (!$result['ok']) {
            $command->error($result['message']);

            return 1;
        }

        $command->info(count($result['templates']).' templates on Meta');

        return 0;
    }
}
