<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 30 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Api\Group\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Web\SeoSite;
use Lorisleiva\Actions\ActionRequest;

/**
 * The SEO sites without a shop (external sites, and our domains outside Aiku) for the Looker Studio
 * connector (HELP-5402); the sites of our shops come through their shop.
 */
class IndexApiSeoSites extends OrgAction
{
    use WithShopPpcPermissions;

    /**
     * @return array<int, array{id: int, domain: string, ownership: string}>
     */
    public function handle(ActionRequest $request): array
    {
        if (!$this->canViewGroupSeo($request->user())) {
            return [];
        }

        return SeoSite::where('group_id', $this->group->id)
            ->whereNull('shop_id')
            ->orderBy('domain')
            ->get(['id', 'domain', 'ownership'])
            ->map(fn (SeoSite $site) => ['id' => $site->id, 'domain' => $site->domain, 'ownership' => $site->ownership->value])
            ->all();
    }

    public function asController(ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($request);
    }
}
