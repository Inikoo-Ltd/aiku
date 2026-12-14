<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Whatsapp\Templates;

use App\Actions\Chat\Whatsapp\Templates\Concerns\WithWhatsappTemplateLocalData;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWhatsappTemplateEditAuthorisation;
use App\Models\Catalogue\Shop;
use App\Models\Chat\MetaChannel;
use App\Models\Chat\MetaMessageTemplate;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class SyncWhatsappMessageTemplates extends OrgAction
{
    use WithWhatsappTemplateLocalData;
    use WithWhatsappTemplateEditAuthorisation;

    /**
     * Meta's list is the truth only when it was read whole: a refused or half-read list
     * changes nothing here, so a failed call never retires a template that still exists.
     *
     * @return array{ok: bool, fetched?: int, retired?: int, message?: string}
     */
    public function handle(Shop $shop): array
    {
        $metaChannel = MetaChannel::where('code', 'whatsapp')->firstOrFail();

        $result = GetWhatsappMessageTemplate::run($shop);

        if (!$result['ok']) {
            return ['ok' => false, 'message' => $result['message']];
        }

        $templateIdsOnMeta = [];

        foreach ($result['templates'] as $template) {
            $templateId = (string) Arr::get($template, 'id');

            if ($templateId === '') {
                continue;
            }

            $templateIdsOnMeta[] = $templateId;
            $existing            = MetaMessageTemplate::withTrashed()->where('template_id', $templateId)->first();

            $attributes = [
                'group_id'         => $shop->group_id,
                'organisation_id'  => $shop->organisation_id,
                'shop_id'          => $shop->id,
                'meta_channel_id'  => $metaChannel->id,
                'name'             => Arr::get($template, 'name', ''),
                'parameter_format' => Arr::get($template, 'parameter_format'),
                'language'         => Arr::get($template, 'language'),
                'status'           => Arr::get($template, 'status'),
                'category'         => Arr::get($template, 'category'),
                'data'             => $this->mergeLocalData($template, $existing),
                'synchronize_at'   => now(),
                'delete_comment'   => null,
            ];

            if (!$existing) {
                MetaMessageTemplate::create(['template_id' => $templateId] + $attributes);

                continue;
            }

            if ($existing->trashed()) {
                $existing->restore();
            }

            $existing->update($attributes);
        }

        return [
            'ok'      => true,
            'fetched' => count($templateIdsOnMeta),
            'retired' => $this->retireTemplatesMissingFromMeta($shop, $templateIdsOnMeta),
        ];
    }

    /**
     * @param  array<int, string>  $templateIdsOnMeta
     */
    public function retireTemplatesMissingFromMeta(Shop $shop, array $templateIdsOnMeta, ?string $name = null): int
    {
        return MetaMessageTemplate::where('shop_id', $shop->id)
            ->whereNotNull('template_id')
            ->whereNotIn('template_id', $templateIdsOnMeta)
            ->when($name, fn ($query) => $query->where('name', $name))
            ->update([
                'deleted_at'     => now(),
                'delete_comment' => __('Not on the WhatsApp account of this shop'),
            ]);
    }

    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromShop($shop, $request);

        if (blank(Arr::get($shop->settings, 'whatsapp.waba_id'))) {
            return Redirect::back()->with('notification', [
                'status'      => 'error',
                'title'       => __('WhatsApp not connected'),
                'description' => __('Set the WhatsApp WABA ID in the shop settings before synchronizing templates.'),
            ]);
        }

        $result = $this->handle($shop);

        if (!$result['ok']) {
            return Redirect::back()->with('notification', [
                'status'      => 'error',
                'title'       => __('WhatsApp templates not synchronized'),
                'description' => $result['message'],
            ]);
        }

        return Redirect::back()->with('notification', [
            'status'      => 'success',
            'title'       => __('WhatsApp templates synchronized'),
            'description' => $result['retired'] > 0
                ? __(':count templates fetched from Meta. :retired no longer on the WhatsApp account were removed.', [
                    'count'   => $result['fetched'],
                    'retired' => $result['retired'],
                ])
                : __(':count templates fetched from Meta.', ['count' => $result['fetched']]),
        ]);
    }
}
